<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';
$user = require_login();
if (($user['role'] ?? '') !== 'gate_guard') redirect('dashboard.php');
$pdo = db();
$guardQuery = $pdo->prepare("SELECT id, full_name, school_id, school_name, status FROM users WHERE id = ? AND role = 'gate_guard' LIMIT 1");
$guardQuery->execute([(int)$user['id']]);
$guard = $guardQuery->fetch();
if (!$guard || $guard['status'] !== 'active' || trim((string)$guard['school_id']) === '') {
    logout_current_tab();
    redirect('login.php');
}
$schemaReady = qr_attendance_schema_ready($pdo) && qr_attendance_visit_schema_ready($pdo);
$timezone = teacher_attendance_timezone();
$filters = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? $_POST : $_GET;
$requestedWeek = trim((string)($filters['week'] ?? ''));
$weekDate = teacher_attendance_valid_date($requestedWeek)
    ? new DateTimeImmutable($requestedWeek, $timezone)
    : teacher_attendance_now();
$weekStart = $weekDate->modify('monday this week')->setTime(0, 0);
$weekEnd = $weekStart->modify('+7 days');
$weekValue = $weekStart->format('Y-m-d');
$grade = mb_substr(trim((string)($filters['grade'] ?? '')), 0, 40);
$section = mb_substr(trim((string)($filters['section'] ?? '')), 0, 80);
$search = mb_substr(trim((string)($filters['search'] ?? '')), 0, 100);
$notice = flash('guard_attendance_notice');
$error = null;
$schoolId = (string)$guard['school_id'];

$returnUrl = static function () use ($weekValue, $grade, $section, $search): string {
    return tab_url('guard_attendance.php?' . http_build_query(['week' => $weekValue, 'grade' => $grade, 'section' => $section, 'search' => $search]));
};

if ($schemaReady && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        verify_csrf();
        if ((string)($_POST['action'] ?? '') !== 'guard_checkout_correction') throw new DomainException('Choose a check-out correction to save.');
        $eventId = filter_var($_POST['event_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $reason = trim((string)($_POST['reason'] ?? ''));
        $localValue = trim((string)($_POST['checked_out_at'] ?? ''));
        if ($eventId < 1 || mb_strlen($reason) < 8 || mb_strlen($reason) > 500) throw new DomainException('Enter a reason with at least 8 characters.');
        $departure = DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $localValue, $timezone);
        $parseErrors = DateTimeImmutable::getLastErrors();
        if (!$departure || ($parseErrors && ($parseErrors['warning_count'] || $parseErrors['error_count'])) || $departure->format('Y-m-d\\TH:i') !== $localValue) {
            throw new DomainException('Enter a valid check-out date and time.');
        }

        $pdo->beginTransaction();
        $eventQuery = $pdo->prepare('SELECT e.id, e.scanned_at, e.checked_out_at, e.visit_state FROM gate_attendance_events e WHERE e.id = ? AND e.school_id = ? LIMIT 1 FOR UPDATE');
        $eventQuery->execute([$eventId, $schoolId]);
        $event = $eventQuery->fetch();
        if (!$event) throw new DomainException('This attendance visit is no longer available in your school records.');
        $arrival = new DateTimeImmutable((string)$event['scanned_at'], $timezone);
        $now = teacher_attendance_now();
        if ($departure < $arrival || $departure > $now) throw new DomainException('The check-out time must be after check-in and cannot be in the future.');
        $newValue = $departure->format('Y-m-d H:i:s');
        $audit = $pdo->prepare('INSERT INTO gate_attendance_event_audit (event_id, previous_checked_out_at, new_checked_out_at, reason, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, ?)');
        $audit->execute([$eventId, $event['checked_out_at'], $newValue, $reason, (int)$user['id'], $now->format('Y-m-d H:i:s')]);
        $update = $pdo->prepare("UPDATE gate_attendance_events SET visit_state = 'closed', checked_out_at = ?, checked_out_by = ?, checkout_source = 'correction', checkout_reason = ? WHERE id = ?");
        $update->execute([$newValue, (int)$user['id'], $reason, $eventId]);
        $pdo->commit();
        flash('guard_attendance_notice', 'Check-out time saved. The previous time and correction reason remain in the audit history.');
        redirect($returnUrl());
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
    } catch (Throwable) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'The check-out correction could not be saved. Please reload and try again.';
    }
}

$grades = [];
$sections = [];
$students = [];
$visits = [];
$days = [];
for ($day = $weekStart; $day < $weekEnd; $day = $day->modify('+1 day')) {
    if ((int)$day->format('N') <= 5) $days[] = $day;
}
if ($schemaReady) {
    $filterQuery = $pdo->prepare("SELECT DISTINCT lp.grade_level, lp.section_name FROM learner_profiles lp JOIN users u ON u.id = lp.user_id WHERE u.role = 'learner' AND (u.school_id = ? OR EXISTS (SELECT 1 FROM gate_attendance_events ge WHERE ge.learner_user_id = u.id AND ge.school_id = ?)) ORDER BY lp.grade_level, lp.section_name");
    $filterQuery->execute([$schoolId, $schoolId]);
    foreach ($filterQuery->fetchAll() as $option) {
        if (trim((string)$option['grade_level']) !== '') $grades[(string)$option['grade_level']] = (string)$option['grade_level'];
        if (trim((string)$option['section_name']) !== '') $sections[(string)$option['section_name']] = (string)$option['section_name'];
    }

    $todayValue = teacher_attendance_now()->format('Y-m-d');
    $includeCurrentOpenVisits = $todayValue >= $weekValue && $todayValue < $weekEnd->format('Y-m-d');
    $studentSql = "SELECT u.id, u.full_name, lp.grade_level, lp.section_name, u.status FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.role = 'learner' AND ((u.school_id = ? AND u.status = 'active') OR EXISTS (SELECT 1 FROM gate_attendance_events ge WHERE ge.learner_user_id = u.id AND ge.school_id = ? AND (((ge.attendance_date >= ? AND ge.attendance_date < ?) OR (ge.checked_out_at >= ? AND ge.checked_out_at < ?)) OR (ge.visit_state = 'open' AND ? = 1))))";
    $studentParams = [$schoolId, $schoolId, $weekValue, $weekEnd->format('Y-m-d'), $weekValue, $weekEnd->format('Y-m-d'), $includeCurrentOpenVisits ? 1 : 0];
    if ($grade !== '') { $studentSql .= ' AND lp.grade_level = ?'; $studentParams[] = $grade; }
    if ($section !== '') { $studentSql .= ' AND lp.section_name = ?'; $studentParams[] = $section; }
    if ($search !== '') { $studentSql .= ' AND u.full_name LIKE ?'; $studentParams[] = '%' . $search . '%'; }
    $studentSql .= ' ORDER BY u.full_name';
    $studentQuery = $pdo->prepare($studentSql);
    $studentQuery->execute($studentParams);
    $students = $studentQuery->fetchAll();

    $visitSql = "SELECT e.id, e.learner_user_id, e.attendance_date, e.scanned_at, e.checked_out_at, e.visit_state, e.source, e.checkout_source, e.exception_reason, e.checkout_reason FROM gate_attendance_events e JOIN users u ON u.id = e.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE e.school_id = ? AND (((e.attendance_date >= ? AND e.attendance_date < ?) OR (e.checked_out_at >= ? AND e.checked_out_at < ?)) OR (e.visit_state = 'open' AND ? = 1))";
    $visitParams = [$schoolId, $weekValue, $weekEnd->format('Y-m-d'), $weekValue, $weekEnd->format('Y-m-d'), $includeCurrentOpenVisits ? 1 : 0];
    if ($grade !== '') { $visitSql .= ' AND lp.grade_level = ?'; $visitParams[] = $grade; }
    if ($section !== '') { $visitSql .= ' AND lp.section_name = ?'; $visitParams[] = $section; }
    if ($search !== '') { $visitSql .= ' AND u.full_name LIKE ?'; $visitParams[] = '%' . $search . '%'; }
    $visitSql .= ' ORDER BY e.scanned_at, e.id';
    $visitQuery = $pdo->prepare($visitSql);
    $visitQuery->execute($visitParams);
    $visits = $visitQuery->fetchAll();
}

$dayCells = [];
$visibleDayKeys = array_map(static fn(DateTimeImmutable $day): string => $day->format('Y-m-d'), $days);
foreach ($visits as $visit) {
    $learnerId = (int)$visit['learner_user_id'];
    $checkInDate = substr((string)$visit['scanned_at'], 0, 10);
    $dayCells[$learnerId][$checkInDate][] = ['label' => 'IN', 'time' => (string)$visit['scanned_at'], 'state' => 'check-in'];
    if (!empty($visit['checked_out_at'])) {
        $checkOutDate = substr((string)$visit['checked_out_at'], 0, 10);
        $dayCells[$learnerId][$checkOutDate][] = ['label' => 'OUT', 'time' => (string)$visit['checked_out_at'], 'state' => 'check-out'];
    } elseif ((string)$visit['visit_state'] === 'open') {
        $todayKey = teacher_attendance_now()->format('Y-m-d');
        if (in_array($checkInDate, $visibleDayKeys, true) && $checkInDate !== $todayKey) {
            $dayCells[$learnerId][$checkInDate][] = ['label' => 'Check-out not recorded', 'time' => '', 'state' => 'unknown'];
        }
        if (in_array($todayKey, $visibleDayKeys, true)) $dayCells[$learnerId][$todayKey][] = ['label' => 'Still inside', 'time' => '', 'state' => 'open'];
    } else {
        $dayCells[$learnerId][$checkInDate][] = ['label' => 'Check-out not recorded', 'time' => '', 'state' => 'unknown'];
    }
}
foreach ($dayCells as &$learnerCells) foreach ($learnerCells as &$items) usort($items, static fn($left, $right) => strcmp((string)$left['time'], (string)$right['time']));
unset($learnerCells, $items);
$visitsByLearner = [];
foreach ($visits as $visit) $visitsByLearner[(int)$visit['learner_user_id']][] = $visit;

$previousWeek = $weekStart->modify('-7 days')->format('Y-m-d');
$nextWeek = $weekStart->modify('+7 days')->format('Y-m-d');
$weekLabel = $weekStart->format('M j') . ' – ' . $weekStart->modify('+4 days')->format('M j, Y');
$schoolName = trim((string)$guard['school_name']) ?: 'School gate';
$exportRequested = (string)($_GET['export'] ?? '') === 'excel';
if ($schemaReady && $exportRequested) {
    $fileName = 'gate-attendance-week-' . $weekStart->format('Y-m-d') . '.csv';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    $output = fopen('php://output', 'wb');
    if ($output === false) throw new RuntimeException('Could not create the attendance export.');
    fwrite($output, "\xEF\xBB\xBF");
    fputcsv($output, ['School', 'Week (Monday to Friday)', 'Learner', 'Grade', 'Section', 'Check-in date', 'Check-in time', 'Check-out date', 'Check-out time', 'Visit status', 'Check-in method', 'Check-out method', 'Check-in note', 'Check-out note'], ',', '"', '');
    $csvCell = static function (mixed $value): string {
        $text = (string)$value;
        return preg_match('/\A\s*[=+@-]/u', $text) ? "'" . $text : $text;
    };
    foreach ($students as $student) {
        $learnerId = (int)$student['id'];
        $learnerVisits = $visitsByLearner[$learnerId] ?? [];
        if (!$learnerVisits) {
            fputcsv($output, array_map($csvCell, [$schoolName, $weekLabel, $student['full_name'], $student['grade_level'] ?? '', $student['section_name'] ?? '', '', '', '', '', 'No record', '', '', '', '']), ',', '"', '');
            continue;
        }
        foreach ($learnerVisits as $visit) {
            $checkIn = strtotime((string)$visit['scanned_at']);
            $checkOut = !empty($visit['checked_out_at']) ? strtotime((string)$visit['checked_out_at']) : false;
            $status = $checkOut !== false ? 'Checked out' : ((string)$visit['visit_state'] === 'open' ? 'Still inside' : 'Check-out not recorded');
            $row = [
                $schoolName, $weekLabel, $student['full_name'], $student['grade_level'] ?? '', $student['section_name'] ?? '',
                $checkIn !== false ? date('Y-m-d', $checkIn) : '', $checkIn !== false ? date('g:i A', $checkIn) : '',
                $checkOut !== false ? date('Y-m-d', $checkOut) : '', $checkOut !== false ? date('g:i A', $checkOut) : '', $status,
                $visit['source'] ?? '', $visit['checkout_source'] ?? '', $visit['exception_reason'] ?? '', $visit['checkout_reason'] ?? '',
            ];
            fputcsv($output, array_map($csvCell, $row), ',', '"', '');
        }
    }
    fclose($output);
    exit;
}
$pageTitle = 'Weekly attendance | DepEd Portal';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f4f7fb">
    <meta name="description" content="Review school gate check-in and check-out times by week">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/brand.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/brand.css') ?>">
    <link rel="stylesheet" href="assets/css/qr-attendance.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/qr-attendance.css') ?>">
    <link rel="stylesheet" href="assets/css/guard-dashboard-mobile.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/guard-dashboard-mobile.css') ?>">
    <link rel="stylesheet" href="assets/css/guard-attendance.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/guard-attendance.css') ?>">
    <link rel="stylesheet" href="assets/css/dashboard-viewport-scale.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/dashboard-viewport-scale.css') ?>">
</head>
<body class="qr-gate-interface guard-weekly-page">
<div class="qr-gate-app-shell">
    <header class="qr-gate-header"><a class="qr-gate-brand" href="<?= e(tab_url('guard_dashboard.php')) ?>"><img src="assets/images/deped-southern-leyte-favicon.svg" alt=""><span><b>DepEd Portal</b><small>GATE ATTENDANCE</small></span></a><nav class="qr-gate-nav" aria-label="Guard pages"><a href="<?= e(tab_url('guard_dashboard.php')) ?>">Scanner</a><a href="<?= e(tab_url('guard_attendance.php')) ?>" aria-current="page">Weekly attendance</a></nav><div class="qr-gate-account"><span><?= e($user['full_name']) ?></span><a href="<?= e(tab_url('logout.php')) ?>">Sign out</a></div></header>
    <main class="qr-gate-main guard-attendance-main">
        <div class="qr-gate-intro"><div><p class="eyebrow">SCHOOL GATE · <?= e($schoolName) ?></p><h1>Weekly attendance</h1><p>Review each learner’s recorded arrivals and departures from Monday to Friday.</p></div><div class="qr-gate-date"><b><?= e($weekLabel) ?></b><span>Times shown in school local time</span></div></div>
        <?php if ($notice): ?><div class="guard-attendance-notice" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="guard-attendance-notice is-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$schemaReady): ?>
            <section class="qr-migration-note"><b>Weekly attendance needs a database update</b><p>Apply <code>database/migrate_gate_attendance_visits.sql</code> after the QR attendance migration. Existing teacher and gate records will be kept.</p></section>
        <?php else: ?>
            <section class="guard-weekly-card" aria-label="Filter weekly attendance">
                <form method="get" action="<?= e(tab_url('guard_attendance.php')) ?>" class="guard-attendance-filters">
                    <?= tab_field() ?>
                    <label>Week starting Monday<input type="date" name="week" value="<?= e($weekValue) ?>"></label>
                    <label>Grade<select name="grade"><option value="">All grades</option><?php foreach ($grades as $gradeOption): ?><option value="<?= e($gradeOption) ?>" <?= $gradeOption === $grade ? 'selected' : '' ?>><?= e($gradeOption) ?></option><?php endforeach; ?></select></label>
                    <label>Section<select name="section"><option value="">All sections</option><?php foreach ($sections as $sectionOption): ?><option value="<?= e($sectionOption) ?>" <?= $sectionOption === $section ? 'selected' : '' ?>><?= e($sectionOption) ?></option><?php endforeach; ?></select></label>
                    <label class="guard-attendance-search">Search learner<input type="search" name="search" value="<?= e($search) ?>" placeholder="First or last name"></label>
                    <button type="submit" class="qr-button qr-button-primary">Apply filters</button>
                    <a class="qr-button qr-button-secondary" href="<?= e(tab_url('guard_attendance.php?week=' . rawurlencode($weekValue))) ?>">Reset filters</a>
                </form>
                <div class="guard-week-nav"><a href="<?= e(tab_url('guard_attendance.php?' . http_build_query(['week' => $previousWeek, 'grade' => $grade, 'section' => $section, 'search' => $search]))) ?>">← Previous week</a><a href="<?= e(tab_url('guard_attendance.php?' . http_build_query(['week' => $nextWeek, 'grade' => $grade, 'section' => $section, 'search' => $search]))) ?>">Next week →</a></div>
            </section>
            <section class="guard-weekly-card guard-attendance-sheet" aria-labelledby="guard-attendance-title">
                <div class="guard-sheet-heading"><div><p class="eyebrow"><?= count($students) ?> LEARNERS</p><h2 id="guard-attendance-title">Check-in and check-out record</h2><p>Repeated scans do not create a new check-in. An open visit must be checked out first.</p></div><div class="guard-sheet-actions"><span class="guard-week-badge"><?= e($weekStart->format('M j')) ?> – <?= e($weekStart->modify('+4 days')->format('M j')) ?></span><a class="qr-button qr-button-secondary guard-export-button" href="<?= e(tab_url('guard_attendance.php?' . http_build_query(['week' => $weekValue, 'grade' => $grade, 'section' => $section, 'search' => $search, 'export' => 'excel']))) ?>">Export for Excel (.csv)</a></div></div>
                <div class="guard-attendance-table-wrap"><table class="guard-attendance-table"><thead><tr><th scope="col">Student</th><?php foreach ($days as $day): ?><th scope="col"><span><?= e($day->format('D')) ?></span><small><?= e($day->format('M j')) ?></small></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php if (!$students): ?><tr class="guard-empty-row"><td colspan="<?= count($days) + 1 ?>"><div class="guard-attendance-empty"><b>No learners match these filters</b><span>Try another grade, section, name, or week.</span></div></td></tr>
                    <?php else: foreach ($students as $student): $learnerId = (int)$student['id']; ?>
                        <tr><th scope="row"><b><?= e($student['full_name']) ?></b><small><?= e((string)($student['grade_level'] ?: 'Grade not set')) ?> · Section: <?= e((string)($student['section_name'] ?: 'Section not set')) ?></small><?php if ((string)$student['status'] !== 'active'): ?><span class="guard-archived-tag">Archived learner · history retained</span><?php endif; ?><details class="guard-visit-details"><summary>Visit details (<?= count($visitsByLearner[$learnerId] ?? []) ?>)</summary><?php foreach (($visitsByLearner[$learnerId] ?? []) as $visit): ?><div class="guard-visit-item"><p><b><?= e(date('D, M j', strtotime((string)$visit['scanned_at']))) ?></b><span>In <?= e(date('g:i A', strtotime((string)$visit['scanned_at']))) ?></span><?php if (!empty($visit['checked_out_at'])): ?><span>Out <?= e(date('D, M j, g:i A', strtotime((string)$visit['checked_out_at']))) ?></span><?php else: ?><span class="guard-unknown-out"><?= $visit['visit_state'] === 'open' ? 'Still inside · no check-out yet' : 'Check-out not recorded' ?></span><?php endif; ?></p><form method="post" action="<?= e(tab_url('guard_attendance.php')) ?>" class="guard-correction-form"><?= csrf_field() ?><input type="hidden" name="action" value="guard_checkout_correction"><input type="hidden" name="event_id" value="<?= (int)$visit['id'] ?>"><input type="hidden" name="week" value="<?= e($weekValue) ?>"><input type="hidden" name="grade" value="<?= e($grade) ?>"><input type="hidden" name="section" value="<?= e($section) ?>"><input type="hidden" name="search" value="<?= e($search) ?>"><label>Actual check-out time<input type="datetime-local" name="checked_out_at" value="<?= !empty($visit['checked_out_at']) ? e(date('Y-m-d\TH:i', strtotime((string)$visit['checked_out_at']))) : '' ?>" required></label><label>Correction reason<input type="text" name="reason" maxlength="500" minlength="8" placeholder="Why is this time being added or corrected?" required></label><button type="submit" class="qr-button qr-button-secondary">Save correction</button></form></div><?php endforeach; ?></details></th>
                            <?php foreach ($days as $day): $dateKey = $day->format('Y-m-d'); $cell = $dayCells[$learnerId][$dateKey] ?? []; ?><td data-day-label="<?= e($day->format('l, M j')) ?>"><div class="guard-day-events"><?php if (!$cell): ?><span class="guard-no-record">No record</span><?php else: foreach ($cell as $item): ?><span class="guard-day-event is-<?= e($item['state']) ?>"><?php if ($item['time'] !== ''): ?><b><?= e($item['label']) ?></b><time><?= e(date('g:i A', strtotime($item['time']))) ?></time><?php else: ?><b><?= e($item['label']) ?></b><?php endif; ?></span><?php endforeach; endif; ?></div></td><?php endforeach; ?>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table></div>
                <p class="guard-attendance-footnote">“No record” means the system has no scan for that day; it does not automatically mark the student absent. Earlier rows stay in attendance history even when an account is archived.</p>
            </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
