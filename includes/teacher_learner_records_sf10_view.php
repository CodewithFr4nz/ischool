<article class="learner-records-sheet learner-records-sf10-sheet" aria-label="SF10 permanent academic record working copy">
    <header class="learner-records-sheet-header">
        <p>Republic of the Philippines</p><p><strong>Department of Education</strong></p>
        <h3><?= e(strtoupper((string)($recordSchoolProfile['school_name'] ?: 'School name not recorded'))) ?></h3>
        <h2>LEARNER'S PERMANENT ACADEMIC RECORD</h2>
        <p>Portal working copy · historical grades currently available in this system</p>
    </header>
    <div class="learner-records-identity-grid">
        <div><span>Learner's name</span><b><?= e($recordLearner['full_name']) ?></b></div>
        <div><span>Learner reference number (LRN)</span><b><?= e($recordDisplayValue($recordLearner['learner_reference'] ?? null)) ?></b></div>
        <div><span>Current grade &amp; section</span><b><?= e($recordGradeLabel . ' · ' . $recordClass['section_name']) ?></b></div>
        <div><span>Sex</span><b><?= e(ucfirst($recordDisplayValue($recordLearner['gender'] ?? null))) ?></b></div>
        <div><span>Date of birth</span><b><?= e($recordDisplayValue($recordLearner['birth_date'] ?? null)) ?></b></div>
        <div><span>School ID</span><b><?= e($recordDisplayValue($recordSchoolProfile['school_id'] ?? null)) ?></b></div>
        <div><span>District / Division / Region</span><b><?= e(implode(' / ', array_filter([$recordSchoolProfile['district'] ?? '', $recordSchoolProfile['division'] ?? '', $recordSchoolProfile['region'] ?? ''])) ?: 'Not recorded') ?></b></div>
        <div><span>Current grade-level form</span><b><?= e($recordStageCode) ?></b></div>
    </div>
    <?php if ($recordHistoryGroups): ?>
        <?php foreach ($recordHistoryGroups as $historyGroup): ?>
            <section class="learner-records-history-year">
                <header><div><span><?= e($recordStageCodeFor($historyGroup['grade_level'])) ?></span><h4><?= e($historyGroup['grade_level']) ?> · School Year <?= e($historyGroup['school_year']) ?></h4></div><small>Saved academic grades</small></header>
                <?php if ($historyGroup['rows']): ?>
                    <div class="table-wrap"><table class="learner-records-table learner-records-grade-table">
                        <thead><tr><th>Learning area</th><th>Final rating</th><th>Remarks</th></tr></thead>
                        <tbody><?php foreach ($historyGroup['rows'] as $gradeRow): ?><tr><td><?= e($gradeRow['subject']) ?></td><td><b><?= $gradeRow['final_rating'] !== null ? e(number_format($gradeRow['final_rating'], 0)) : 'Not recorded' ?></b></td><td><?= e($gradeRow['remarks'] ?: '—') ?></td></tr><?php endforeach; ?>
                            <tr class="learner-records-summary-row"><th>General average</th><td colspan="2"><b>Not recorded</b></td></tr>
                        </tbody>
                    </table></div>
                <?php endif; ?>
                <details class="learner-records-other-periods" open><summary>Saved term / quarter grades (preview detail)</summary><div class="table-wrap"><table class="learner-records-table"><thead><tr><th>Learning area</th><th>Saved period</th><th>Grade</th><th>Remarks</th></tr></thead><tbody><?php foreach ($historyGroup['rows'] as $gradeRow): foreach ($gradeRow['periods'] as $periodLabel => $periodGrade): ?><tr><td><?= e($gradeRow['subject']) ?></td><td><?= e($periodLabel) ?></td><td><b><?= e(number_format($periodGrade, 0)) ?></b></td><td><?= e($gradeRow['remarks'] ?: '—') ?></td></tr><?php endforeach; endforeach; ?><?php foreach ($historyGroup['unmapped'] as $grade): ?><tr><td><?= e($grade['subject']) ?></td><td><?= e($grade['term']) ?></td><td><b><?= e(number_format((float)$grade['grade'], 0)) ?></b></td><td><?= e($grade['remarks'] ?: '—') ?></td></tr><?php endforeach; ?></tbody></table></div></details>
            </section>
        <?php endforeach; ?>
    <?php else: ?><div class="teacher-program-empty"><b>No academic history is saved for this learner</b><p>Only grades already entered in this portal can appear here. Confirm prior-school history with the records custodian.</p></div><?php endif; ?>
    <p class="learner-records-sheet-disclaimer">Internal portal working copy. This system does not contain a complete permanent record, including all prior-school data, promotion details, or official sign-offs. Verify with the records custodian and use the correct current SF10 file from LIS.</p>
</article>
