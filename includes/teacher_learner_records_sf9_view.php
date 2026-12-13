<article class="learner-records-sheet" aria-label="SF9 learner progress report working copy">
    <header class="learner-records-sheet-header">
        <p>Republic of the Philippines</p><p><strong>Department of Education</strong></p>
        <h3><?= e(strtoupper((string)($recordSchoolProfile['school_name'] ?: 'School name not recorded'))) ?></h3>
        <h2>LEARNER'S PROGRESS REPORT CARD</h2>
        <p>School Year <?= e($recordSchoolYear) ?> <span class="learner-records-form-code">SCHOOL FORM 9 (SF9) · <?= e($recordStage) ?></span></p>
    </header>
    <div class="learner-records-identity-grid">
        <div><span>Learner's name</span><b><?= e($recordLearner['full_name']) ?></b></div>
        <div><span>Learner reference number (LRN)</span><b><?= e($recordDisplayValue($recordLearner['learner_reference'] ?? null)) ?></b></div>
        <div><span>Grade &amp; section</span><b><?= e($recordGradeLabel . ' · ' . $recordClass['section_name']) ?></b></div>
        <div><span>Sex</span><b><?= e(ucfirst($recordDisplayValue($recordLearner['gender'] ?? null))) ?></b></div>
        <div><span>Date of birth</span><b><?= e($recordDisplayValue($recordLearner['birth_date'] ?? null)) ?></b></div>
        <div><span>Age as of 1st Friday of June</span><b><?= e($recordDisplayValue($recordLearner['age_as_of_june'] ?? null)) ?></b></div>
        <div><span>School ID</span><b><?= e($recordDisplayValue($recordSchoolProfile['school_id'] ?? null)) ?></b></div>
        <div><span>District / Division / Region</span><b><?= e(implode(' / ', array_filter([$recordSchoolProfile['district'] ?? '', $recordSchoolProfile['division'] ?? '', $recordSchoolProfile['region'] ?? ''])) ?: 'Not recorded') ?></b></div>
    </div>
    <h4 class="learner-records-section-title">Learning areas and ratings</h4>
    <?php if ($recordCurrentGroup && $recordCurrentGroup['rows']): ?>
        <div class="table-wrap"><table class="learner-records-table learner-records-grade-table">
            <thead><tr><th>Learning area</th><?php foreach ($recordCurrentGroup['period_columns'] as $periodColumn): ?><th><?= e($periodColumn) ?></th><?php endforeach; ?><th>Final rating</th><th>Remarks</th></tr></thead>
            <tbody>
                <?php foreach ($recordCurrentGroup['rows'] as $gradeRow): ?><tr><td><?= e($gradeRow['subject']) ?></td><?php foreach ($recordCurrentGroup['period_columns'] as $periodColumn): ?><td><?= array_key_exists($periodColumn, $gradeRow['periods']) ? e(number_format($gradeRow['periods'][$periodColumn], 0)) : '—' ?></td><?php endforeach; ?><td><b><?= $gradeRow['final_rating'] !== null ? e(number_format($gradeRow['final_rating'], 0)) : '—' ?></b></td><td><?= e($gradeRow['remarks'] ?: '—') ?></td></tr><?php endforeach; ?>
                <tr class="learner-records-summary-row"><th colspan="<?= count($recordCurrentGroup['period_columns']) + 1 ?>">General average</th><td colspan="2"><b>Not recorded</b></td></tr>
            </tbody>
        </table></div>
    <?php else: ?><div class="learner-records-empty-note">No saved grades were found for this learner in <?= e($recordSchoolYear) ?>. This preview does not calculate ratings from Class Record components.</div><?php endif; ?>
    <?php if ($recordCurrentGroup && $recordCurrentGroup['unmapped']): ?>
        <h4 class="learner-records-section-title">Other saved grade periods</h4>
        <div class="table-wrap"><table class="learner-records-table"><thead><tr><th>Learning area</th><th>Saved period</th><th>Grade</th><th>Remarks</th></tr></thead><tbody><?php foreach ($recordCurrentGroup['unmapped'] as $grade): ?><tr><td><?= e($grade['subject']) ?></td><td><?= e($grade['term']) ?></td><td><b><?= e(number_format((float)$grade['grade'], 0)) ?></b></td><td><?= e($grade['remarks'] ?: '—') ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
    <section class="learner-records-attendance">
        <h4>Attendance recorded in this portal</h4>
        <?php if ($recordAttendanceSummary): ?>
            <div class="learner-records-attendance-grid"><span>Finalized sessions <b><?= (int)$recordAttendanceSummary['total_sessions'] ?></b></span><span>Present or late <b><?= (int)$recordAttendanceSummary['attended'] ?></b></span><span>Absent <b><?= (int)$recordAttendanceSummary['absent'] ?></b></span><span>Excused <b><?= (int)$recordAttendanceSummary['excused'] ?></b></span></div>
            <small><?= e($recordStartDate) ?> to <?= e($recordEndDate) ?></small>
        <?php else: ?><p>Choose a date range above to summarize finalized class-session entries. Official monthly school days and attendance totals are not stored in this preview.</p><?php endif; ?>
    </section>
    <div class="learner-records-signatures"><div><span>Class adviser / teacher</span><i></i><b><?= e($user['full_name']) ?></b></div><div><span>Parent / guardian signature</span><i></i></div></div>
    <p class="learner-records-sheet-disclaimer">Internal portal working copy. Validate missing fields and all ratings against school records; use the current official LIS form for any official report card.</p>
</article>
