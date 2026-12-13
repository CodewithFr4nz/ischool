<?php
$teacherScorebookHasSection = $teacherScoreGradeFilter !== '' && $teacherScoreSectionFilter !== '';
$teacherScorebookHasSubjects = (bool)$teacherScorebookSubjects;
$teacherScorebookSubjectNames = array_fill_keys(array_map(static fn(array $subject): string => mb_strtolower((string)$subject['subject_name']), $teacherScorebookSubjects), true);
$teacherScorebookContext = $teacherScorebookHasSection ? $teacherScoreGradeFilter . ' · ' . $teacherScoreSectionFilter : '';
$teacherScorebookOngoingAssessments = array_values(array_filter($assessments, static function (array $assessment) use ($today, $teacherScoreLegacyMode, $teacherScoreQuarterFilter, $teacherScoreTermFilter, $teacherScoreSchoolYear, $teacherAssessmentStatusSchemaReady, $teacherScorebookSubjectNames): bool {
    if (!empty($assessment['due_date']) && $assessment['due_date'] < $today) return false;
    if ($teacherAssessmentStatusSchemaReady && (string)($assessment['assessment_status'] ?? 'published') !== 'published') return false;
    if (!isset($teacherScorebookSubjectNames[mb_strtolower((string)$assessment['subject'])])) return false;
    if ($teacherScoreLegacyMode) return $teacherScoreQuarterFilter === 0 && empty($assessment['term_number']);
    return (int)($assessment['term_number'] ?? 0) === $teacherScoreTermFilter && (string)($assessment['school_year'] ?? '') === $teacherScoreSchoolYear;
}));
$teacherScorebookTosByAssessment = [];
$teacherScorebookTosIds = [];
foreach ($teacherScorebookMatrixActivities as $matrixActivity) {
    if (($matrixActivity['score_source'] ?? 'activity') !== 'classroom') continue;
    $linkedTosId = (int)($matrixActivity['teacher_term_tos_id'] ?? 0);
    if ($linkedTosId > 0) $teacherScorebookTosIds[(int)$matrixActivity['id']] = $linkedTosId;
}
if ($teacherScorebookTosIds && $teacherAssessmentBuilderSchemaReady && function_exists('teacher_term_tos_schema_ready') && teacher_term_tos_schema_ready($pdo)) {
    $tosIds = array_values(array_unique(array_values($teacherScorebookTosIds)));
    $tosMarks = implode(',', array_fill(0, count($tosIds), '?'));
    $tosQuery = $pdo->prepare("SELECT id, tos_json FROM teacher_term_tos WHERE teacher_id = ? AND id IN ($tosMarks)");
    $tosQuery->execute([(int)$user['id'], ...$tosIds]);
    $tosRowsById = [];
    foreach ($tosQuery->fetchAll(PDO::FETCH_ASSOC) as $tosRow) {
        $tosPayload = json_decode((string)$tosRow['tos_json'], true);
        if (!is_array($tosPayload)) continue;
        $tosRowsById[(int)$tosRow['id']] = [
            'id' => (int)$tosRow['id'],
            'title' => trim((string)($tosPayload['testTitle'] ?? 'Untitled TOS')),
            'term' => trim((string)($tosPayload['quarter'] ?? 'Term')),
            'school_year' => trim((string)($tosPayload['schoolYear'] ?? '')),
        ];
    }
    foreach ($teacherScorebookTosIds as $assessmentId => $linkedTosId) {
        if (isset($tosRowsById[$linkedTosId])) $teacherScorebookTosByAssessment[$assessmentId] = $tosRowsById[$linkedTosId];
    }
}
$teacherClassRecordProfiles = teacher_class_record_profiles();
$teacherClassRecordYearOptions = [$teacherScoreSchoolYear];
if (!empty($sf1ClassesSchemaReady)) {
    $schoolYearQuery = $pdo->prepare("SELECT DISTINCT school_year FROM teacher_classes WHERE teacher_id = ? AND school_year IS NOT NULL AND school_year <> '' ORDER BY school_year DESC");
    $schoolYearQuery->execute([(int)$user['id']]);
    $teacherClassRecordYearOptions = array_values(array_unique(array_merge(array_map('strval', $schoolYearQuery->fetchAll(PDO::FETCH_COLUMN)), [$teacherScoreSchoolYear])));
}
$teacherClassRecordSavedWeights = $teacherClassRecordSchemaReady && $teacherScoreGradeFilter !== ''
    ? teacher_class_record_weights($pdo, (int)$user['id'], $teacherScoreSchoolYear, $teacherScoreGradeFilter, $teacherScorebookSubjects)
    : [];
$teacherClassRecordSelectedSubjectProfile = $teacherScoreSubjectFilter > 0
    ? (string)($teacherClassRecordSavedWeights[$teacherScoreSubjectFilter]['profile_key'] ?? '')
    : '';
if ($teacherClassRecordSelectedSubjectProfile === '') {
    foreach ($teacherScorebookSubjects as $teacherSubject) if ((int)$teacherSubject['id'] === $teacherScoreSubjectFilter) $teacherClassRecordSelectedSubjectProfile = teacher_class_record_default_profile($teacherScoreGradeFilter, (string)$teacherSubject['subject_name']);
}
$teacherClassRecordWeightPreview = $teacherClassRecordProfiles[$teacherClassRecordSelectedSubjectProfile] ?? $teacherClassRecordProfiles['core'];
$teacherClassRecordSelectedSubjectName = '';
foreach ($teacherScorebookSubjects as $teacherSubject) if ((int)$teacherSubject['id'] === $teacherScoreSubjectFilter) $teacherClassRecordSelectedSubjectName = (string)$teacherSubject['subject_name'];
$teacherClassRecordExportPeriod = $teacherScoreLegacyMode
    ? ($teacherScoreQuarterFilter > 0 ? 'Legacy Q' . $teacherScoreQuarterFilter : 'Legacy')
    : (($teacherScoreTermLabels[$teacherScoreTermFilter] ?? 'Term') . ' ' . $teacherScoreSchoolYear);
$teacherScorebookAssessmentClassKeys = [];
foreach ($teacherScorebookOngoingAssessments as $classroomAssessment) {
    $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomAssessment['assessment_type']);
    $assessmentClassKeys = [];
    $assessmentHasMatchingType = false;
    $assessmentTypeIsShared = false;
    foreach ($teacherScoreTypes as $candidateType) {
        if (strcasecmp((string)$candidateType['subject_name'], (string)$classroomAssessment['subject']) !== 0 || strcasecmp((string)$candidateType['type_name'], $assessmentTypeLabel) !== 0) continue;
        $assessmentHasMatchingType = true;
        $candidateSections = array_keys($teacherAssessmentTypeSections[(int)$candidateType['id']] ?? []);
        if (!$candidateSections) $assessmentTypeIsShared = true;
        $assessmentClassKeys = array_merge($assessmentClassKeys, $candidateSections);
    }
    $teacherScorebookAssessmentClassKeys[(int)$classroomAssessment['id']] = !$assessmentHasMatchingType || $assessmentTypeIsShared ? [] : array_values(array_unique($assessmentClassKeys));
}
?>
<section class="dash-panel teacher-scorebook-page" aria-labelledby="teacher-scorebook-title" data-export-grade="<?= e($teacherScoreGradeFilter) ?>" data-export-section="<?= e($teacherScoreSectionFilter) ?>" data-export-subject="<?= e($teacherClassRecordSelectedSubjectName) ?>" data-export-period="<?= e($teacherClassRecordExportPeriod) ?>">
    <header class="teacher-scorebook-heading">
        <div>
            <p class="eyebrow">TEACHER CLASS RECORD</p>
            <h2 id="teacher-scorebook-title">Record and review scores</h2>
            <p>Manage term grades by learning area. Scores stay linked to their Classroom Tools assessment and any saved TOS blueprint.</p>
        </div>
        <div class="teacher-class-record-tools"><button class="button button-quiet" type="button" data-class-record-weights-open>Learning areas &amp; weights</button><button class="button button-quiet" type="button" data-class-record-export>Export for Excel (CSV)</button><button class="button button-quiet" type="button" data-class-record-print>Print</button></div>
    </header>

    <p class="teacher-scorebook-internal-note"><b>Internal teacher scorebook</b><span>Use this to record and review class scores. It is not a DepEd electronic class record template or an official school form. Verify grading rules and transfer validated results to the current school-authorized record.</span></p>
    <?php if (!$teacherClassRecordSchemaReady): ?><div class="teacher-scorebook-migration-note"><b>Term-based Class Record is not enabled yet.</b><span>Run <code>database/migrate_teacher_class_record.sql</code> once. Existing quarter records are preserved and remain available below as legacy records.</span></div><?php endif; ?>
    <div class="teacher-scorebook-guidance"><b>One class record, three grading terms</b><span>New scores are assigned to Term 1, Term 2, or Term 3 and categorized as Written Work, Performance Task, or Examination. Older quarter entries remain in Legacy records.</span></div>

    <form class="teacher-scorebook-section-picker teacher-class-record-filters" method="get" action="<?= e(tab_url('teacher_subject_scorebook.php')) ?>" data-scorebook-section-picker>
        <?= tab_field() ?>
        <label>Grade<select name="grade" required data-scorebook-grade-filter><option value="">Choose grade</option><?php foreach ($teacherScoreGradeOptions as $gradeOption): ?><option value="<?= e($gradeOption) ?>" <?= $teacherScoreGradeFilter === $gradeOption ? 'selected' : '' ?>><?= e($gradeOption) ?></option><?php endforeach; ?></select></label>
        <label>Section<select name="section" required data-scorebook-section-filter><option value="">Choose section</option><?php foreach ($teacherScoreClassOptions as $classOption): ?><option value="<?= e($classOption['section_name']) ?>" data-grade="<?= e($classOption['grade_level']) ?>" <?= $teacherScoreGradeFilter === $classOption['grade_level'] && $teacherScoreSectionFilter === $classOption['section_name'] ? 'selected' : '' ?>><?= e($classOption['section_name']) ?></option><?php endforeach; ?></select></label>
        <label>Subject<select name="subject"><option value="">Choose subject</option><?php foreach ($teacherScorebookSubjects as $teacherSubject): ?><option value="<?= (int)$teacherSubject['id'] ?>" <?= $teacherScoreSubjectFilter === (int)$teacherSubject['id'] ? 'selected' : '' ?>><?= e($teacherSubject['subject_name']) ?></option><?php endforeach; ?></select></label>
        <label>School year<select name="school_year"><?php foreach ($teacherClassRecordYearOptions as $schoolYearOption): ?><option value="<?= e($schoolYearOption) ?>" <?= $teacherScoreSchoolYear === $schoolYearOption ? 'selected' : '' ?>><?= e($schoolYearOption) ?></option><?php endforeach; ?></select></label>
        <label>Grading period<select name="period"><option value="1" <?= !$teacherScoreLegacyMode && $teacherScoreTermFilter === 1 ? 'selected' : '' ?>>Term 1</option><option value="2" <?= !$teacherScoreLegacyMode && $teacherScoreTermFilter === 2 ? 'selected' : '' ?>>Term 2</option><option value="3" <?= !$teacherScoreLegacyMode && $teacherScoreTermFilter === 3 ? 'selected' : '' ?>>Term 3</option><option value="legacy" <?= $teacherScoreLegacyMode && $teacherScoreQuarterFilter === 0 ? 'selected' : '' ?>>Legacy records</option><?php foreach ($teacherScoreQuarterLabels as $quarterNumber => $quarterLabel): ?><option value="legacy-<?= (int)$quarterNumber ?>" <?= $teacherScoreLegacyMode && $teacherScoreQuarterFilter === (int)$quarterNumber ? 'selected' : '' ?>>Legacy · <?= e($quarterLabel) ?></option><?php endforeach; ?></select></label>
        <button class="button button-primary" type="submit">Open section</button>
        <?php if ($teacherScorebookHasSection): ?><a href="<?= e(tab_url('teacher_subject_scorebook.php')) ?>">Clear</a><?php endif; ?>
    </form>

    <dialog class="teacher-class-record-weights" data-class-record-weights-dialog aria-labelledby="class-record-weights-title">
        <form method="post" class="teacher-class-record-weights-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_class_record_weights"><input type="hidden" name="scorebook_grade" value="<?= e($teacherScoreGradeFilter) ?>"><input type="hidden" name="scorebook_section" value="<?= e($teacherScoreSectionFilter) ?>"><input type="hidden" name="scorebook_subject" value="<?= (int)$teacherScoreSubjectFilter ?>"><input type="hidden" name="scorebook_period" value="<?= e($teacherScorePeriodValue !== '' ? $teacherScorePeriodValue : (string)$teacherScoreTermFilter) ?>"><input type="hidden" name="scorebook_school_year" value="<?= e($teacherScoreSchoolYear) ?>">
            <header><div><p class="eyebrow">CLASS RECORD SETTINGS</p><h3 id="class-record-weights-title">Learning areas &amp; component weights</h3><p>Subjects are managed in Subject setup. Choose the component-weight profile for each learning area in this grade and school year.</p></div><button type="button" class="button button-quiet" data-class-record-weights-close>Close</button></header>
            <?php if (!$teacherClassRecordSchemaReady): ?><div class="teacher-scorebook-migration-note"><b>Apply the Class Record database update first.</b><span>Run <code>database/migrate_teacher_class_record.sql</code>.</span></div><?php elseif (!$teacherScorebookSubjects): ?><div class="teacher-scorebook-empty"><b>No learning areas are assigned to this class</b><p>Assign subjects in this class directory before setting component weights.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_subjects.php')) ?>">Open Subject setup</a></div><?php else: ?>
                <?php if ($teacherScoreGradeFilter === ''): ?><div class="teacher-scorebook-migration-note"><b>Choose a grade first.</b><span>Weight profiles are saved by grade, learning area, and school year. Pick a class above before saving.</span></div><?php endif; ?>
                <div class="teacher-class-record-weight-list">
                    <?php foreach ($teacherScorebookSubjects as $teacherSubject): $subjectId = (int)$teacherSubject['id']; $selectedProfile = (string)($teacherClassRecordSavedWeights[$subjectId]['profile_key'] ?? teacher_class_record_default_profile($teacherScoreGradeFilter, (string)$teacherSubject['subject_name'])); ?>
                        <label><span><?= e($teacherSubject['subject_name']) ?></span><select name="weight_profile[<?= $subjectId ?>]" required><?php foreach ($teacherClassRecordProfiles as $profileKey => $profile): ?><option value="<?= e($profileKey) ?>" <?= $selectedProfile === $profileKey ? 'selected' : '' ?>><?= e($profile['label']) ?></option><?php endforeach; ?></select></label>
                    <?php endforeach; ?>
                </div>
                <p class="teacher-class-record-weight-note">Weights are saved per grade, learning area, and school year. New assessments should be tagged to a component when they are created.</p>
                <footer><a class="button button-quiet" href="<?= e(tab_url('teacher_subjects.php')) ?>">Manage learning areas</a><button class="button button-primary" type="submit" <?= $teacherScoreGradeFilter === '' ? 'disabled' : '' ?>>Save weights</button></footer>
            <?php endif; ?>
        </form>
    </dialog>

    <?php if (!$teacherScoreGradeOptions): ?>
        <div class="teacher-scorebook-empty"><b>No student sections are available yet</b><p>Import an SF1 roster with grade and section details before entering subject scores.</p><a class="button button-primary" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import SF1 roster</a></div>
    <?php elseif (!$teacherScorebookHasSection): ?>
        <div class="teacher-scorebook-empty"><b>Choose a class section to begin</b><p>Select its grade and section above. Scores entered here will be checked against that roster.</p></div>
    <?php elseif (!$teacherScoreFilteredLearners): ?>
        <div class="teacher-scorebook-empty"><b>No active learners found in <?= e($teacherScorebookContext) ?></b><p>Check the learner grade and section details on the Students page.</p><a href="<?= e(tab_url('teacher_students.php')) ?>">Open Students</a></div>
    <?php else: ?>
        <div class="teacher-scorebook-class-context"><div><small>SELECTED CLASS · <?= e($teacherScoreSchoolYear) ?> · <?= $teacherScoreLegacyMode ? 'Legacy quarter records' : e($teacherScoreTermLabels[$teacherScoreTermFilter]) ?></small><b><?= e($teacherScorebookContext) ?></b></div><div class="teacher-scorebook-class-context-actions"><span><?= count($teacherScoreFilteredLearners) ?> active learner<?= count($teacherScoreFilteredLearners) === 1 ? '' : 's' ?></span><button class="button button-primary" type="button" data-scorebook-entry-open aria-haspopup="dialog" aria-controls="teacher-scorebook-entry-dialog"><span aria-hidden="true">＋</span>Quick entry for one learner</button></div></div>

        <section class="teacher-scorebook-matrix" id="class-record" aria-labelledby="teacher-scorebook-matrix-title">
            <div class="teacher-scorebook-matrix-heading">
                <div><p class="eyebrow">CLASS RECORD</p><h3 id="teacher-scorebook-matrix-title">Learner score grid</h3><p>Enter marks across the roster and save them together. Blank cells mean not graded; enter 0 for a zero score.</p></div>
                <?php if ($teacherScoreSubjectFilter > 0 && $teacherScorebookMatrixActivities): ?><div class="teacher-scorebook-matrix-summary"><b><?= count($teacherScorebookMatrixActivities) ?> activities</b><span><?= $teacherScoreLegacyMode ? e($teacherScoreQuarterFilter > 0 ? $teacherScoreQuarterLabels[$teacherScoreQuarterFilter] : 'Legacy records') : e($teacherScoreTermLabels[$teacherScoreTermFilter]) ?></span></div><?php endif; ?>
            </div>
            <?php if ($teacherScoreSubjectFilter < 1): ?>
                <div class="teacher-scorebook-empty teacher-scorebook-empty-compact"><b>Choose a subject to open its class record</b><p>The grid will show every active learner in <?= e($teacherScorebookContext) ?> and the scores for that subject.</p></div>
            <?php elseif (!$teacherScorebookMatrixActivities): ?>
                <div class="teacher-scorebook-empty teacher-scorebook-empty-compact"><b>No assessments are linked to this subject and term yet</b><p>Create or publish an assessment in Assignments &amp; Projects, connect it to a lesson for this learning area, then return here to enter class scores.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>">Open Assessments</a></div>
            <?php else:
                $teacherScorebookActivityStats = [];
                $teacherScorebookClassEarned = 0.0;
                $teacherScorebookClassPossible = 0.0;
                $teacherScorebookGradedCells = 0;
                foreach ($teacherScorebookMatrixActivities as $activity) {
                    $activityKey = (string)($activity['score_source'] ?? 'activity') . ':' . (int)$activity['id'];
                    $teacherScorebookActivityStats[$activityKey] = ['earned' => 0.0, 'possible' => 0.0, 'graded' => 0];
                }
                foreach ($teacherScoreFilteredLearners as $learner) {
                    foreach ($teacherScorebookMatrixActivities as $activity) {
                        $activityId = (int)$activity['id'];
                        $learnerId = (int)$learner['id'];
                        $activitySource = (string)($activity['score_source'] ?? 'activity');
                        $activityKey = $activitySource . ':' . $activityId;
                        if (!array_key_exists($learnerId, $teacherScorebookMatrixScores[$activitySource][$activityId] ?? [])) continue;
                        $scoreValue = (float)$teacherScorebookMatrixScores[$activitySource][$activityId][$learnerId];
                        $pointsValue = (float)$activity['total_points'];
                        $teacherScorebookActivityStats[$activityKey]['earned'] += $scoreValue;
                        $teacherScorebookActivityStats[$activityKey]['possible'] += $pointsValue;
                        $teacherScorebookActivityStats[$activityKey]['graded']++;
                        $teacherScorebookClassEarned += $scoreValue;
                        $teacherScorebookClassPossible += $pointsValue;
                        $teacherScorebookGradedCells++;
                    }
                }
                $teacherScorebookCellCount = count($teacherScoreFilteredLearners) * count($teacherScorebookMatrixActivities);
                $teacherScorebookWeightedGrades = [];
                $teacherScorebookWeightedSum = 0.0;
                $teacherScorebookWeightedCount = 0;
                $teacherScorebookExpectedByComponent = ['WW' => 0, 'PT' => 0, 'EX' => 0];
                foreach ($teacherScorebookMatrixActivities as $activity) {
                    $component = (string)($activity['grade_component'] ?? '');
                    if (isset($teacherScorebookExpectedByComponent[$component])) $teacherScorebookExpectedByComponent[$component]++;
                }
                foreach ($teacherScoreFilteredLearners as $learner) {
                    $learnerId = (int)$learner['id'];
                    $componentTotals = ['WW' => ['earned' => 0.0, 'possible' => 0.0, 'count' => 0], 'PT' => ['earned' => 0.0, 'possible' => 0.0, 'count' => 0], 'EX' => ['earned' => 0.0, 'possible' => 0.0, 'count' => 0]];
                    foreach ($teacherScorebookMatrixActivities as $activity) {
                        $component = (string)($activity['grade_component'] ?? '');
                        if (!isset($componentTotals[$component])) continue;
                        $activityId = (int)$activity['id'];
                        $source = (string)($activity['score_source'] ?? 'activity');
                        if (!array_key_exists($learnerId, $teacherScorebookMatrixScores[$source][$activityId] ?? [])) continue;
                        $componentTotals[$component]['earned'] += (float)$teacherScorebookMatrixScores[$source][$activityId][$learnerId];
                        $componentTotals[$component]['possible'] += (float)$activity['total_points'];
                        $componentTotals[$component]['count']++;
                    }
                    $weighted = 0.0;
                    $complete = !$teacherScoreLegacyMode && $teacherClassRecordSchemaReady;
                    foreach (['WW' => 'ww', 'PT' => 'pt', 'EX' => 'ex'] as $component => $weightKey) {
                        $weight = (float)$teacherClassRecordWeightPreview[$weightKey];
                        if ($weight <= 0) continue;
                        $totals = $componentTotals[$component];
                        if ($teacherScorebookExpectedByComponent[$component] < 1 || $totals['possible'] <= 0 || $totals['count'] !== $teacherScorebookExpectedByComponent[$component]) { $complete = false; continue; }
                        $weighted += ($totals['earned'] / $totals['possible']) * $weight;
                    }
                    $teacherScorebookWeightedGrades[$learnerId] = $complete ? $weighted : null;
                    if ($complete) { $teacherScorebookWeightedSum += $weighted; $teacherScorebookWeightedCount++; }
                }
            ?>
                <div class="teacher-scorebook-grid-summary"><span><b><?= $teacherScorebookGradedCells ?></b> of <?= $teacherScorebookCellCount ?> cells graded</span><span>Class raw points: <b><?= e(number_format($teacherScorebookClassEarned, 2)) ?> / <?= e(number_format($teacherScorebookClassPossible, 2)) ?></b><?php if ($teacherScorebookClassPossible > 0): ?> · <?= e(number_format(($teacherScorebookClassEarned / $teacherScorebookClassPossible) * 100, 1)) ?>%<?php endif; ?></span><?php if (!$teacherScoreLegacyMode): ?><span>Weights: <b><?= e($teacherScorebookWeightPreview['label']) ?></b></span><small>Weighted score is an initial component score; complete every weighted component before using it for reporting.</small><?php else: ?><small>Legacy scores are shown unchanged. They are not remapped to the three-term calendar.</small><?php endif; ?></div>
                <form method="post" class="teacher-scorebook-grid-form" data-scorebook-matrix-form>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_scorebook_matrix">
                    <input type="hidden" name="scorebook_grade" value="<?= e($teacherScoreGradeFilter) ?>">
                    <input type="hidden" name="scorebook_section" value="<?= e($teacherScoreSectionFilter) ?>">
                    <input type="hidden" name="scorebook_subject" value="<?= (int)$teacherScoreSubjectFilter ?>">
                    <input type="hidden" name="scorebook_period" value="<?= e($teacherScorePeriodValue !== '' ? $teacherScorePeriodValue : (string)$teacherScoreTermFilter) ?>">
                    <input type="hidden" name="scorebook_school_year" value="<?= e($teacherScoreSchoolYear) ?>">
                    <input type="hidden" name="matrix_json" value="">
                    <div class="table-wrap teacher-scorebook-grid-wrap">
                        <table class="teacher-scorebook-grid">
                            <thead><tr><th class="teacher-scorebook-student-col">Learner</th><?php foreach ($teacherScorebookMatrixActivities as $activity): $activityPeriod = $teacherScoreLegacyMode ? ($teacherScoreQuarterLabels[(int)($activity['quarter_number'] ?? 0)] ?? 'Legacy') : ($teacherScoreTermLabels[(int)($activity['term_number'] ?? $teacherScoreTermFilter)] ?? 'Term'); $activityId = (int)$activity['id']; $activityTos = $teacherScorebookTosByAssessment[$activityId] ?? null; ?><th class="teacher-scorebook-activity-col"><span><?= e($activity['type_name']) ?> · <?= e($activity['grade_component'] ?? 'Uncategorized') ?> · <?= e($activityPeriod) ?></span><b><?= e($activity['title']) ?></b><small>Out of <?= e(number_format((float)$activity['total_points'], 2)) ?></small><?php if ($activityTos): ?><small class="teacher-scorebook-activity-tos"><a href="<?= e(tab_url('teacher_tos.php?tos_id=' . (int)$activityTos['id'])) ?>">TOS · <?= e($activityTos['title']) ?></a></small><?php endif; ?></th><?php endforeach; ?><th>Total points</th><th>Raw %</th><th>Graded</th><?php if (!$teacherScoreLegacyMode): ?><th>Weighted score</th><?php endif; ?></tr></thead>
                            <tbody><?php foreach ($teacherScoreFilteredLearners as $learner): $rowEarned = 0.0; $rowPossible = 0.0; $rowGraded = 0; ?><tr>
                                <th scope="row" class="teacher-scorebook-student-col"><span><?= e($learner['full_name']) ?></span><small><?= e($teacherScorebookContext) ?></small></th>
                                <?php foreach ($teacherScorebookMatrixActivities as $activity): $activityId = (int)$activity['id']; $activitySource = (string)($activity['score_source'] ?? 'activity'); $learnerId = (int)$learner['id']; $hasScore = array_key_exists($learnerId, $teacherScorebookMatrixScores[$activitySource][$activityId] ?? []); $cellScore = $hasScore ? (float)$teacherScorebookMatrixScores[$activitySource][$activityId][$learnerId] : null; if ($hasScore) { $rowEarned += $cellScore; $rowPossible += (float)$activity['total_points']; $rowGraded++; } ?><td class="teacher-scorebook-score-cell"><input type="number" min="0" max="<?= e((string)$activity['total_points']) ?>" step="0.01" inputmode="decimal" data-scorebook-matrix-score data-score-source="<?= e($activitySource) ?>" data-activity-id="<?= $activityId ?>" data-learner-id="<?= $learnerId ?>" value="<?= $hasScore ? e((string)$cellScore) : '' ?>" aria-label="<?= e($learner['full_name'] . ' score for ' . $activity['title']) ?>"></td><?php endforeach; ?>
                                <td class="teacher-scorebook-total-cell"><b><?= e(number_format($rowEarned, 2)) ?> / <?= e(number_format($rowPossible, 2)) ?></b></td><td><?= $rowPossible > 0 ? e(number_format(($rowEarned / $rowPossible) * 100, 1)) . '%' : '—' ?></td><td><?= $rowGraded ?> / <?= count($teacherScorebookMatrixActivities) ?></td><?php if (!$teacherScoreLegacyMode): ?><td class="teacher-scorebook-weighted-cell"><?= $teacherScorebookWeightedGrades[$learnerId] === null ? 'In progress' : e(number_format((float)$teacherScorebookWeightedGrades[$learnerId], 2) . '%') ?></td><?php endif; ?>
                            </tr><?php endforeach; ?></tbody>
                            <tfoot><tr><th class="teacher-scorebook-student-col">Class average</th><?php foreach ($teacherScorebookMatrixActivities as $activity): $activityKey = (string)($activity['score_source'] ?? 'activity') . ':' . (int)$activity['id']; $activityStats = $teacherScorebookActivityStats[$activityKey]; ?><td><?php if ($activityStats['possible'] > 0): ?><?= e(number_format(($activityStats['earned'] / $activityStats['possible']) * 100, 1)) ?>%<small><?= $activityStats['graded'] ?> graded</small><?php else: ?>—<?php endif; ?></td><?php endforeach; ?><td><?= e(number_format($teacherScorebookClassEarned, 2)) ?> / <?= e(number_format($teacherScorebookClassPossible, 2)) ?></td><td><?= $teacherScorebookClassPossible > 0 ? e(number_format(($teacherScorebookClassEarned / $teacherScorebookClassPossible) * 100, 1)) . '%' : '—' ?></td><td><?= $teacherScorebookGradedCells ?> / <?= $teacherScorebookCellCount ?></td><?php if (!$teacherScoreLegacyMode): ?><td class="teacher-scorebook-weighted-cell"><?= $teacherScorebookWeightedCount > 0 ? e(number_format($teacherScorebookWeightedSum / $teacherScorebookWeightedCount, 2) . '%') : '—' ?><small><?= $teacherScorebookWeightedCount ?> complete</small></td><?php endif; ?></tr></tfoot>
                        </table>
                    </div>
                    <div class="teacher-scorebook-grid-actions"><small>Save updates the marks shown above. Clearing a saved score and saving removes that mark.</small><button class="button button-primary" type="submit">Save class scores</button></div>
                </form>
            <?php endif; ?>
        </section>

        <dialog class="teacher-class-record-entry" id="teacher-scorebook-entry-dialog" data-scorebook-entry-dialog aria-labelledby="teacher-scorebook-entry-title">
            <div class="teacher-class-record-entry-content">
                <header>
                    <div><p class="eyebrow">RECORD A RESULT</p><h3 id="teacher-scorebook-entry-title">Quick entry for one learner</h3><p>Choose a class, assessment, and learner, then enter the score.</p></div>
                    <button type="button" class="teacher-class-record-entry-close" data-scorebook-entry-close aria-label="Close quick entry">&times;</button>
                </header>
                <section class="teacher-scorebook-card">
                <form method="post" class="teacher-scorebook-form" data-scorebook-entry-form>
                    <?= csrf_field() ?><input type="hidden" name="action" value="save_scorebook_result"><input type="hidden" name="scorebook_grade" value="<?= e($teacherScoreGradeFilter) ?>" data-scorebook-entry-grade><input type="hidden" name="scorebook_section" value="<?= e($teacherScoreSectionFilter) ?>" data-scorebook-entry-section><input type="hidden" name="scorebook_period" value="<?= e($teacherScorePeriodValue !== '' ? $teacherScorePeriodValue : (string)$teacherScoreTermFilter) ?>"><input type="hidden" name="scorebook_school_year" value="<?= e($teacherScoreSchoolYear) ?>"><input type="hidden" name="scorebook_subject" value="<?= (int)$teacherScoreSubjectFilter ?>">
                        <label>Class<select data-scorebook-entry-class required autofocus><option value="">Choose grade and section</option><?php foreach ($teacherScoreClassOptions as $classKey => $classOption): ?><option value="<?= e($classKey) ?>" data-grade="<?= e($classOption['grade_level']) ?>" data-section="<?= e($classOption['section_name']) ?>" <?= $teacherScoreGradeFilter === $classOption['grade_level'] && $teacherScoreSectionFilter === $classOption['section_name'] ? 'selected' : '' ?>><?= e(teacher_subject_section_label($classOption['grade_level'], $classOption['section_name'])) ?></option><?php endforeach; ?></select></label>
                    <label>Assessment or activity<select name="score_target" data-score-item data-scorebook-entry-target required><option value="">Choose an assessment or activity</option>
                        <optgroup label="Classroom Tools assessments"><?php foreach ($teacherScorebookOngoingAssessments as $classroomAssessment): $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomAssessment['assessment_type']); $assessmentDueLabel = !empty($classroomAssessment['due_date']) ? 'Due ' . date('M j, Y', strtotime($classroomAssessment['due_date'])) : 'No due date'; ?><option value="assessment:<?= (int)$classroomAssessment['id'] ?>" data-target-kind="assessment" data-grade="<?= e((string)$classroomAssessment['grade_level']) ?>" data-section-keys="<?= e(json_encode($teacherScorebookAssessmentClassKeys[(int)$classroomAssessment['id']] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>" data-total-points="<?= e((string)$classroomAssessment['total_points']) ?>"><?= e($assessmentTypeLabel . ' · ' . $classroomAssessment['title'] . ' · ' . $classroomAssessment['subject'] . ' · ' . $assessmentDueLabel . ' · ' . $classroomAssessment['total_points'] . ' pts') ?></option><?php endforeach; ?></optgroup>
                        <optgroup label="Subject scorebook activities"><?php foreach ($teacherScoreItems as $scoreItem): $quarterLabel = !empty($scoreItem['term_number']) ? (($teacherScoreTermLabels[(int)$scoreItem['term_number']] ?? 'Term') . ' · ' . (string)$scoreItem['school_year']) : ($teacherScoreQuarterLabels[(int)($scoreItem['quarter_number'] ?? 0)] ?? 'Legacy'); $legacyType = in_array((string)$scoreItem['type_name'], ['Exam', 'Other'], true) ? ' (legacy)' : ''; $itemSectionKeys = array_keys($teacherAssessmentTypeSections[(int)$scoreItem['score_type_id']] ?? []); ?><option value="activity:<?= (int)$scoreItem['id'] ?>" data-target-kind="activity" data-grade="" data-section-keys="<?= e(json_encode($itemSectionKeys, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>" data-total-points="<?= e((string)$scoreItem['total_points']) ?>"><?= e($scoreItem['subject_name'] . ' · ' . $quarterLabel . ' · ' . $scoreItem['type_name'] . $legacyType . ' · ' . $scoreItem['title'] . ' (' . $scoreItem['total_points'] . ' pts)') ?></option><?php endforeach; ?></optgroup>
                    </select></label>
                    <label>Learner<select name="learner_user_id" data-scorebook-entry-learner required><option value="">Choose a learner</option><?php foreach ($learners as $learner): ?><option value="<?= (int)$learner['id'] ?>" data-grade="<?= e((string)($learner['grade_level'] ?? '')) ?>" data-section="<?= e((string)($learner['section_name'] ?? '')) ?>"><?= e($learner['full_name']) ?></option><?php endforeach; ?></select></label>
                    <div class="teacher-scorebook-form-row"><label>Score<input name="score" data-score-value type="number" min="0" max="10000" step="0.01" required placeholder="Enter score"></label><label>Remarks <span class="optional">Optional</span><input name="remarks" maxlength="500" placeholder="Add brief feedback"></label></div>
                    <button class="button button-primary" type="submit" data-scorebook-entry-submit <?= (!$teacherScoreItems && !$teacherScorebookOngoingAssessments) ? 'disabled' : '' ?>>Save score</button>
                </form>
                <section class="teacher-scorebook-ongoing" aria-labelledby="teacher-scorebook-ongoing-title">
                    <div><p class="eyebrow">CLASSROOM TOOLS</p><h4 id="teacher-scorebook-ongoing-title">Ongoing assessments</h4><small>Filtered by the lesson grade and any class assignment configured for that assessment type.</small></div>
                    <?php if (!$teacherScorebookOngoingAssessments): ?><p class="teacher-scorebook-ongoing-empty" data-scorebook-assessments-empty>No ongoing Classroom Tools assessments.</p>
                    <?php else: ?><ul data-scorebook-ongoing-assessments><?php foreach ($teacherScorebookOngoingAssessments as $classroomAssessment): $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomAssessment['assessment_type']); $assessmentDueLabel = !empty($classroomAssessment['due_date']) ? 'Due ' . date('M j, Y', strtotime($classroomAssessment['due_date'])) : 'No due date'; ?><li data-scorebook-ongoing-assessment data-grade="<?= e((string)$classroomAssessment['grade_level']) ?>" data-section-keys="<?= e(json_encode($teacherScorebookAssessmentClassKeys[(int)$classroomAssessment['id']] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"><span class="teacher-scorebook-ongoing-type"><?= e($assessmentTypeLabel) ?></span><span class="teacher-scorebook-ongoing-details"><b><?= e($classroomAssessment['title']) ?></b><small><?= e($classroomAssessment['subject'] . ' · ' . $assessmentDueLabel) ?></small></span><span class="teacher-scorebook-ongoing-points"><?= e((string)$classroomAssessment['total_points']) ?> pts</span></li><?php endforeach; ?></ul><p class="teacher-scorebook-ongoing-empty" data-scorebook-assessments-empty hidden>No ongoing assessments are available for this class.</p><?php endif; ?>
                </section>
                </section>
            </div>
        </dialog>

        <section class="teacher-scorebook-recent" aria-labelledby="teacher-scorebook-recent-title">
            <div class="teacher-scorebook-recent-heading"><div><p class="eyebrow">LATEST RESULTS · <?= e($teacherScorebookContext) ?></p><h3 id="teacher-scorebook-recent-title">Recent subject scores</h3></div><span><?= count($subjectScoreRecords) ?> shown</span></div>
            <?php if (!$subjectScoreRecords): ?><div class="teacher-scorebook-empty teacher-scorebook-empty-compact"><b>No scores recorded for this section yet</b><p>Scores you enter for learners in this section will appear here.</p></div>
            <?php else: ?><div class="table-wrap teacher-scorebook-table-wrap"><table><thead><tr><th>Learner</th><th>Term / period</th><th>Subject</th><th>Activity</th><th>Score</th><th>Updated</th></tr></thead><tbody><?php foreach ($subjectScoreRecords as $scoreRecord): $recordPeriod = !empty($scoreRecord['term_number']) ? (($teacherScoreTermLabels[(int)$scoreRecord['term_number']] ?? 'Term') . ' · ' . (string)$scoreRecord['school_year']) : ($teacherScoreQuarterLabels[(int)($scoreRecord['quarter_number'] ?? 0)] ?? 'Legacy'); $legacyType = ($scoreRecord['score_source'] ?? '') !== 'classroom' && in_array((string)$scoreRecord['type_name'], ['Exam', 'Other'], true) ? ' (legacy)' : ''; $typeDisplay = (string)$scoreRecord['type_name'] . $legacyType . (($scoreRecord['score_source'] ?? '') === 'classroom' ? ' · Classroom Tools' : ''); ?><tr><td><?= e($scoreRecord['full_name']) ?></td><td><?= e($recordPeriod) ?></td><td><?= e($scoreRecord['subject_name']) ?></td><td><b><?= e($scoreRecord['title']) ?></b><small class="table-subtitle"><?= e($typeDisplay) ?></small></td><td><?= e((string)$scoreRecord['score']) ?> / <?= e((string)$scoreRecord['total_points']) ?></td><td><?= e(date('M j, Y', strtotime($scoreRecord['updated_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        </section>
    <?php endif; ?>
</section>
