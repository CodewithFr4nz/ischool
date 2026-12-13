<?php
$recordSchemaReady = !empty($sf1ClassesSchemaReady);
$recordClasses = [];
$recordSchoolProfile = ['school_id' => '', 'school_name' => '', 'district' => '', 'division' => '', 'region' => ''];
if ($recordSchemaReady) {
    $recordClassesQuery = $pdo->prepare('SELECT id, class_name, grade_level, section_name, school_year FROM teacher_classes WHERE teacher_id = ? ORDER BY school_year DESC, grade_level, section_name');
    $recordClassesQuery->execute([(int)$user['id']]);
    $recordClasses = $recordClassesQuery->fetchAll();
    $recordSchoolProfile = teacher_sf1_school_profile($pdo, (int)$user['id']);
}
$recordClassId = max(0, (int)($_GET['class_id'] ?? 0));
$recordClass = null;
foreach ($recordClasses as $candidateClass) if ((int)$candidateClass['id'] === $recordClassId) { $recordClass = $candidateClass; break; }
if (!$recordClass && $recordClasses) { $recordClass = $recordClasses[0]; $recordClassId = (int)$recordClass['id']; }
$recordLearners = [];
$recordLearnerId = max(0, (int)($_GET['learner_id'] ?? 0));
$recordLearner = null;
$recordGrades = [];
$recordAttendanceSummary = null;
$recordStartDate = trim((string)($_GET['start_date'] ?? ''));
$recordEndDate = trim((string)($_GET['end_date'] ?? ''));
$recordMode = (string)($_GET['record'] ?? 'sf9') === 'sf10' ? 'sf10' : 'sf9';
if ($recordClass) {
    $recordRosterQuery = $pdo->prepare("SELECT u.id, u.full_name, u.gender, lp.learner_reference, lp.birth_date, lp.age_as_of_june FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE cl.class_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active' ORDER BY u.full_name");
    $recordRosterQuery->execute([$recordClassId]);
    $recordLearners = $recordRosterQuery->fetchAll();
    foreach ($recordLearners as $candidateLearner) if ((int)$candidateLearner['id'] === $recordLearnerId) { $recordLearner = $candidateLearner; break; }
    if (!$recordLearner && $recordLearners) { $recordLearner = $recordLearners[0]; $recordLearnerId = (int)$recordLearner['id']; }
}
if ($recordLearner) {
    if ($recordMode === 'sf9') {
        $gradeQuery = $pdo->prepare('SELECT subject, grade_level, school_year, term, grade, remarks, updated_at FROM academic_grades WHERE learner_user_id = ? AND school_year = ? ORDER BY subject, term');
        $gradeQuery->execute([$recordLearnerId, (string)$recordClass['school_year']]);
    } else {
        $gradeQuery = $pdo->prepare('SELECT subject, grade_level, school_year, term, grade, remarks, updated_at FROM academic_grades WHERE learner_user_id = ? ORDER BY school_year DESC, subject, term');
        $gradeQuery->execute([$recordLearnerId]);
    }
    $recordGrades = $gradeQuery->fetchAll();
    if ($recordMode === 'sf9' && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $recordStartDate) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $recordEndDate) && $recordStartDate <= $recordEndDate) {
        $attendanceQuery = $pdo->prepare("SELECT COUNT(*) AS total_sessions, SUM(a.status IN ('present','late')) AS attended, SUM(a.status = 'absent') AS absent, SUM(a.status = 'excused') AS excused FROM attendance a JOIN teacher_attendance_sessions s ON s.id = a.session_id WHERE s.class_id = ? AND s.session_state = 'finalized' AND a.learner_user_id = ? AND s.session_date BETWEEN ? AND ?");
        $attendanceQuery->execute([$recordClassId, $recordLearnerId, $recordStartDate, $recordEndDate]);
        $recordAttendanceSummary = $attendanceQuery->fetch() ?: null;
    }
}
$recordSchoolYear = (string)($recordClass['school_year'] ?? '');
$recordGradeLabel = (string)($recordClass['grade_level'] ?? '');
$recordStage = preg_match('/\b(11|12)\b/', $recordGradeLabel) ? 'Senior High School' : (preg_match('/\b([7-9]|10)\b/', $recordGradeLabel) ? 'Junior High School' : 'Elementary School');
$recordStageCode = $recordStage === 'Senior High School' ? 'SF10-SHS' : ($recordStage === 'Junior High School' ? 'SF10-JHS' : 'SF10-ES');
$recordNormalizePeriod = static function (string $period): string {
    $period = preg_replace('/\s+/', ' ', trim($period)) ?? trim($period);
    $period = str_ireplace(['first', 'second', 'third', 'fourth'], ['1', '2', '3', '4'], $period);
    if (preg_match('/\A(?:(?:term|t)\s*([1-3])|([1-3])(?:st|nd|rd)?\s*term)\z/i', $period, $match)) return 'Term ' . ($match[1] ?: $match[2]);
    if (preg_match('/\A(?:(?:quarter|qtr|q)\s*([1-4])|([1-4])(?:st|nd|rd|th)?\s*quarter)\z/i', $period, $match)) return 'Quarter ' . ($match[1] ?: $match[2]);
    if (preg_match('/\Afinal(?:\s+(?:grade|rating))?\z/i', $period)) return 'Final';
    return $period;
};
$recordPeriodColumnsFor = static function (string $schoolYear, array $grades) use ($recordNormalizePeriod): array {
    $hasTerms = false;
    foreach ($grades as $grade) {
        if (str_starts_with($recordNormalizePeriod((string)$grade['term']), 'Term ')) { $hasTerms = true; break; }
    }
    return ((int)substr($schoolYear, 0, 4) >= 2026 || $hasTerms)
        ? ['Term 1', 'Term 2', 'Term 3']
        : ['Quarter 1', 'Quarter 2', 'Quarter 3', 'Quarter 4'];
};
$recordBuildGradeRows = static function (array $grades, array $periodColumns) use ($recordNormalizePeriod): array {
    $rows = [];
    $unmapped = [];
    foreach ($grades as $grade) {
        $subject = (string)$grade['subject'];
        if (!isset($rows[$subject])) $rows[$subject] = ['subject' => $subject, 'periods' => [], 'saved_final' => null, 'remarks' => ''];
        $period = $recordNormalizePeriod((string)$grade['term']);
        if ($period === 'Final') {
            $rows[$subject]['saved_final'] = (float)$grade['grade'];
            if (trim((string)($grade['remarks'] ?? '')) !== '') $rows[$subject]['remarks'] = trim((string)$grade['remarks']);
        } elseif (in_array($period, $periodColumns, true)) {
            $rows[$subject]['periods'][$period] = (float)$grade['grade'];
            if (trim((string)($grade['remarks'] ?? '')) !== '') $rows[$subject]['remarks'] = trim((string)$grade['remarks']);
        } else {
            $unmapped[] = $grade;
        }
    }
    foreach ($rows as &$row) {
        // Do not manufacture a report-card final rating from period entries here.
        // The authorized grading workflow owns the calculation and saved final rating.
        $row['final_rating'] = $row['saved_final'];
    }
    unset($row);
    ksort($rows, SORT_NATURAL | SORT_FLAG_CASE);
    return [array_values($rows), $unmapped];
};
$recordHistoryGroups = [];
foreach ($recordGrades as $grade) {
    $groupKey = (string)$grade['school_year'] . '|' . (string)$grade['grade_level'];
    $recordHistoryGroups[$groupKey] ??= ['school_year' => (string)$grade['school_year'], 'grade_level' => (string)$grade['grade_level'], 'grades' => []];
    $recordHistoryGroups[$groupKey]['grades'][] = $grade;
}
foreach ($recordHistoryGroups as &$historyGroup) {
    $historyGroup['period_columns'] = $recordPeriodColumnsFor($historyGroup['school_year'], $historyGroup['grades']);
    [$historyGroup['rows'], $historyGroup['unmapped']] = $recordBuildGradeRows($historyGroup['grades'], $historyGroup['period_columns']);
}
unset($historyGroup);
$recordCurrentGroup = $recordHistoryGroups[$recordSchoolYear . '|' . $recordGradeLabel] ?? null;
$recordStageFor = static function (string $gradeLevel): string {
    return preg_match('/\b(11|12)\b/', $gradeLevel) ? 'Senior High School' : (preg_match('/\b([7-9]|10)\b/', $gradeLevel) ? 'Junior High School' : 'Elementary School');
};
$recordStageCodeFor = static fn(string $gradeLevel): string => $recordStageFor($gradeLevel) === 'Senior High School' ? 'SF10-SHS' : ($recordStageFor($gradeLevel) === 'Junior High School' ? 'SF10-JHS' : 'SF10-ES');
$recordDisplayValue = static fn($value): string => $value === null || $value === '' ? 'Not recorded' : (string)$value;
?>
<section class="dash-panel learner-records-page" aria-labelledby="learner-records-title">
    <header class="teacher-program-heading"><div><p class="eyebrow">LEARNER RECORDS</p><h2 id="learner-records-title">SF9 &amp; SF10 working copies</h2><p>Review saved learner grades and session attendance before preparing school records.</p></div><span class="learner-records-readonly">Roster-limited access</span></header>
    <div class="learner-records-policy-note"><b>Internal working copies</b><p>This portal preview shows saved grades only. Class Record component scores are not converted automatically. Check grades against the Class Record and use the school-authorized LIS forms for official SF9/SF10 records. Monthly school-day attendance, promotion data, and other fields not stored here must be verified in LIS. SF10 is limited to learners in your class roster.</p></div>
    <?php if (!$recordSchemaReady): ?><div class="teacher-program-notice"><b>Learner records are not ready yet</b><p>Apply the class and roster setup migrations first. Once your SF1 classes are available, this page will show records only for learners in your classes.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster</a></div>
    <?php elseif (!$recordClasses): ?><div class="teacher-program-empty"><b>No class rosters are available</b><p>Set up a class and learner roster from Import SF1 roster to prepare learner records.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster</a></div>
    <?php else: ?>
        <form class="learner-records-filters" method="get" action="<?= e(tab_url('teacher_learner_records.php')) ?>">
            <?= tab_field() ?>
            <label>Class<select name="class_id" required><?php foreach ($recordClasses as $class): ?><option value="<?= (int)$class['id'] ?>" <?= (int)$class['id'] === $recordClassId ? 'selected' : '' ?>><?= e($class['grade_level'] . ' · ' . $class['section_name'] . ' · ' . $class['school_year']) ?></option><?php endforeach; ?></select></label>
            <label>Learner<select name="learner_id" required <?= !$recordLearners ? 'disabled' : '' ?>><?php if (!$recordLearners): ?><option value="">No active learners in this class</option><?php endif; ?><?php foreach ($recordLearners as $learner): ?><option value="<?= (int)$learner['id'] ?>" <?= (int)$learner['id'] === $recordLearnerId ? 'selected' : '' ?>><?= e($learner['full_name']) ?></option><?php endforeach; ?></select></label>
            <label>Record<select name="record"><option value="sf9" <?= $recordMode === 'sf9' ? 'selected' : '' ?>>SF9 · Progress report</option><option value="sf10" <?= $recordMode === 'sf10' ? 'selected' : '' ?>>SF10 · Permanent record</option></select></label>
            <?php if ($recordMode === 'sf9'): ?><label>Attendance from<input type="date" name="start_date" value="<?= e($recordStartDate) ?>"></label><label>to<input type="date" name="end_date" value="<?= e($recordEndDate) ?>"></label><?php endif; ?>
            <button class="button button-primary" type="submit">Open record</button>
        </form>
        <?php if (!$recordLearner): ?><div class="teacher-program-empty"><b>No active learners in this roster</b><p>Add learners to the selected class before preparing a working copy.</p></div>
        <?php else: ?>
            <div class="learner-records-toolbar"><div><span class="eyebrow"><?= $recordMode === 'sf9' ? 'SF9 · LEARNER PROGRESS REPORT' : 'SF10 · LEARNER PERMANENT ACADEMIC RECORD' ?></span><h3><?= e($recordLearner['full_name']) ?></h3><p><?= e($recordGradeLabel . ' · ' . $recordClass['section_name'] . ' · S.Y. ' . $recordSchoolYear) ?><?php if (!empty($recordSchoolProfile['school_name'])): ?> · <?= e($recordSchoolProfile['school_name']) ?><?php endif; ?></p></div><div class="learner-records-actions"><a class="button button-quiet" href="<?= e(tab_url('teacher_subject_scorebook.php?' . http_build_query(['class_id' => $recordClassId]))) ?>">Open Class Record</a><button class="button button-quiet" type="button" onclick="window.print()">Print working copy</button></div></div>
            <?php if ($recordMode === 'sf9'): ?>
                <?php include __DIR__ . '/teacher_learner_records_sf9_view.php'; ?>
            <?php else: ?>
                <?php include __DIR__ . '/teacher_learner_records_sf10_view.php'; ?>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</section>
