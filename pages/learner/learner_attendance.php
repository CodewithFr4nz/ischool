<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_report_data.php';

$pageContext = learner_page_context('learner_attendance.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$reportData = learner_report_data($pdo, (int)$user['id']);
$attendanceRows = $reportData['attendance_rows'];
$gateArrivalRows = $reportData['gate_arrival_rows'];
$classAttendanceRows = $reportData['class_attendance_rows'];
$legacyAttendanceRows = $reportData['legacy_attendance_rows'];
$pageTitle = 'Attendance';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="attendance">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY REPORTS</p><h2>Attendance</h2><p><?= $reportData['attendance_pct'] === null ? 'Attendance records shared by your school will appear here.' : $reportData['attendance_pct'] . '% of recorded days show you present or late.' ?></p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <div class="learner-attendance-groups" id="learner-attendance">
                    <section class="dash-panel learner-attendance-panel" aria-labelledby="learner-gate-arrival-title">
                        <div class="panel-heading"><div><p class="eyebrow">SCHOOL GATE</p><h2 id="learner-gate-arrival-title">School arrival</h2></div><span class="panel-count"><?= count($gateArrivalRows) ?> recent</span></div>
                        <?php if (!$gateArrivalRows): ?><div class="empty-state compact-empty"><span class="empty-state-icon" aria-hidden="true">&#9711;</span><b>No school-arrival records yet</b><p>Your school’s gate check-ins will appear here.</p></div><?php else: ?><div class="qr-arrival-list learner-attendance-list"><?php foreach ($gateArrivalRows as $arrival): ?><article class="qr-arrival-row learner-attendance-entry"><span class="qr-arrival-check" aria-hidden="true">✓</span><div class="qr-arrival-person"><b><?= e(date('l, M j, Y', strtotime((string)$arrival['attendance_date']))) ?></b><small><?= $arrival['source'] === 'manual' ? 'School-recorded arrival' : 'QR school check-in' ?></small></div><span class="qr-arrival-time"><?= e(date('g:i A', strtotime((string)$arrival['scanned_at']))) ?><small>Arrived</small></span></article><?php endforeach; ?></div><?php endif; ?>
                    </section>
                    <section class="dash-panel learner-attendance-panel" aria-labelledby="learner-class-attendance-title">
                        <div class="panel-heading"><div><p class="eyebrow">SUBJECT SESSIONS</p><h2 id="learner-class-attendance-title">Class attendance</h2></div><span class="panel-count"><?= count($classAttendanceRows) ?> recent</span></div>
                        <?php if (!$classAttendanceRows): ?><div class="empty-state compact-empty"><span class="empty-state-icon" aria-hidden="true">&#9711;</span><b>No class-session records yet</b><p>Attendance recorded for your subject sessions will appear here separately from gate arrival.</p></div><?php else: ?><div class="learner-class-attendance-list"><?php foreach ($classAttendanceRows as $row): $status = (string)($row['status'] ?? 'not recorded'); ?><article class="learner-attendance-entry learner-class-entry"><div class="learner-class-entry-main"><b><?= e($row['subject_name'] ?: $row['session_name'] ?: 'Class session') ?></b><small><?= e(trim((string)($row['class_name'] ?? 'Class') . ' · ' . (string)($row['session_name'] ?? ''))) ?></small></div><div class="learner-class-entry-date"><b><?= e(date('M j, Y', strtotime((string)$row['attendance_date']))) ?></b><small><?= $row['recorded_at'] ? e(date('g:i A', strtotime((string)$row['recorded_at']))) : 'Time not recorded' ?> · <?= ($row['source_system'] ?? '') === 'qr' ? 'QR scan' : 'Teacher record' ?></small></div><span class="record-status <?= e($status) ?>"><?= e(ucfirst($status)) ?></span></article><?php endforeach; ?></div><?php endif; ?>
                    </section>
                    <?php if ($legacyAttendanceRows): ?><section class="dash-panel learner-attendance-panel" aria-labelledby="learner-other-attendance-title"><div class="panel-heading"><div><p class="eyebrow">SCHOOL RECORDS</p><h2 id="learner-other-attendance-title">Other attendance records</h2></div><span class="panel-count"><?= count($legacyAttendanceRows) ?> recent</span></div><div class="learner-class-attendance-list"><?php foreach ($legacyAttendanceRows as $row): ?><article class="learner-attendance-entry learner-class-entry"><div class="learner-class-entry-main"><b>School attendance</b><small>General attendance record</small></div><div class="learner-class-entry-date"><b><?= e(date('M j, Y', strtotime((string)$row['attendance_date']))) ?></b><small><?= $row['recorded_at'] ? e(date('g:i A', strtotime((string)$row['recorded_at']))) : 'Time not recorded' ?></small></div><span class="record-status <?= e((string)$row['status']) ?>"><?= e(ucfirst((string)$row['status'])) ?></span></article><?php endforeach; ?></div></section><?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
