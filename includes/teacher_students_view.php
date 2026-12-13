<?php
$teacherStudentReturnValues = array_filter([
    'roster_page' => 'students',
    'q' => $teacherStudentSearch,
    'grade' => $teacherStudentGradeFilter,
    'section' => $teacherStudentSectionFilter,
    'page' => $teacherStudentPage > 1 ? $teacherStudentPage : '',
], static fn($value) => $value !== '');
$teacherStudentPageValues = $teacherStudentReturnValues;
unset($teacherStudentPageValues['page']);
$teacherStudentBaseUrl = tab_url('teacher_sf1_import.php' . ($teacherStudentPageValues ? '?' . http_build_query($teacherStudentPageValues) : ''));
$teacherStudentFieldGroups = [
    'Learner details' => [
        ['lrn', 'LRN', 'text', 12], ['full_name', 'Learner name (Last, First, Middle)', 'text', 120],
        ['gender', 'Sex', 'select', 0], ['birth_date', 'Birth date', 'date', 0],
        ['age_as_of_june', 'Age as of 1st Friday of June', 'text', 20], ['birth_place', 'Birth place (Province)', 'text', 120],
    ],
    'Personal and cultural details' => [
        ['mother_tongue', 'Mother tongue', 'text', 120], ['ip_group', 'IP / Ethnic group', 'text', 120], ['religion', 'Religion', 'text', 120],
    ],
    'Address' => [
        ['house_street_sitio_purok', 'House # / Street / Sitio / Purok', 'text', 255], ['barangay', 'Barangay', 'text', 120],
        ['municipality_city', 'Municipality / City', 'text', 120], ['province', 'Province', 'text', 120],
    ],
    'Parents and guardian' => [
        ['father_name', 'Father’s name (Last, First, Middle)', 'text', 180], ['mother_maiden_name', 'Mother’s maiden name (Last, First, Middle)', 'text', 180],
        ['guardian_name', 'Guardian name (if not a parent)', 'text', 180], ['guardian_relationship', 'Guardian relationship', 'text', 120],
        ['parent_guardian_contact', 'Parent / guardian contact number', 'text', 50],
    ],
    'Remarks' => [['sf1_remarks', 'SF1 remarks', 'textarea', 5000]],
];
$teacherStudentSubmittedJson = $teacherStudentFormValues ? json_encode($teacherStudentFormValues, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : '';
?>
<section class="dash-panel teacher-students-page" aria-labelledby="teacher-students-title">
    <?php require __DIR__ . '/teacher_qr_print_cards.php'; ?>
    <?php if ($teacherStudentLoadError !== ''): ?><div class="teacher-students-load-notice" role="status"><?= e($teacherStudentLoadError) ?></div><?php endif; ?>
    <?php if ($teacherStudentLoadError === '' && !$teacherStudentQrReady): ?><div class="teacher-students-load-notice" role="status">QR card controls are not ready yet. Ask your school administrator to finish the QR attendance and class roster setup.</div><?php endif; ?>
    <div class="teacher-students-heading">
        <div>
            <p class="eyebrow">LEARNER ACCOUNTS</p>
            <h2 id="teacher-students-title">Student accounts</h2>
            <p>Browse active student accounts by grade and section. Select a name to view or edit its SF1 details.</p>
        </div>
        <aside class="teacher-students-login-note" aria-label="Student login information">
            <b>Student login</b>
            <p>Use the learner’s LRN as the login ID. Newly imported accounts start with the default password <code><?= e(SF1_DEFAULT_LEARNER_PASSWORD) ?></code>. Share it privately.</p>
        </aside>
        <a class="button button-primary" href="<?= e(tab_url('teacher_sf1_import.php' . ($sf1SelectedClass ? '?' . http_build_query(['class_id' => (int)$sf1SelectedClass['id']]) : ''))) ?>">Back to class roster <span aria-hidden="true">&#8599;</span></a>
    </div>

    <div class="teacher-students-tools">
        <span class="teacher-students-count"><?= number_format($teacherStudentCount) ?> active student<?= $teacherStudentCount === 1 ? '' : 's' ?></span>
        <form class="teacher-students-search" method="get" action="<?= e(tab_url('teacher_sf1_import.php')) ?>" role="search">
            <?= tab_field() ?>
            <input type="hidden" name="roster_page" value="students">
            <label class="sr-only" for="teacher-student-search">Search students</label>
            <input id="teacher-student-search" type="search" name="q" maxlength="100" value="<?= e($teacherStudentSearch) ?>" placeholder="Search name or LRN">
            <label class="sr-only" for="teacher-student-grade">Filter by grade</label>
            <select id="teacher-student-grade" name="grade"><option value="">All grades</option><?php foreach ($teacherStudentGradeOptions as $gradeOption): ?><option value="<?= e($gradeOption) ?>" <?= $teacherStudentGradeFilter === $gradeOption ? 'selected' : '' ?>><?= e($gradeOption) ?></option><?php endforeach; ?></select>
            <label class="sr-only" for="teacher-student-section">Filter by section</label>
            <select id="teacher-student-section" name="section"><option value="">All sections</option><?php foreach ($teacherStudentSectionOptions as $sectionOption): ?><option value="<?= e($sectionOption) ?>" <?= $teacherStudentSectionFilter === $sectionOption ? 'selected' : '' ?>><?= e($sectionOption) ?></option><?php endforeach; ?></select>
            <button class="button button-quiet" type="submit">Filter</button>
            <?php if ($teacherStudentSearch !== '' || $teacherStudentGradeFilter !== '' || $teacherStudentSectionFilter !== ''): ?><a href="<?= e(tab_url('teacher_sf1_import.php?roster_page=students')) ?>">Clear</a><?php endif; ?>
        </form>
    </div>

    <?php if ($teacherStudents): ?>
    <div class="table-wrap teacher-students-table-wrap">
        <table class="teacher-students-table">
            <thead><tr><th>Student</th><th>LRN</th><th>Sex</th><th>Grade</th><th>Section</th><th>Account created</th><?php if ($teacherStudentQrReady): ?><th>QR card</th><?php endif; ?></tr></thead>
            <tbody>
                <?php $lastStudentGroup = null; foreach ($teacherStudents as $student):
                    $gradeName = trim((string)($student['grade_level'] ?? '')) ?: 'Grade not set';
                    $sectionName = trim((string)($student['section_name'] ?? '')) ?: 'Section not set';
                    $studentGroup = $gradeName . "\0" . $sectionName;
                    if ($lastStudentGroup !== $studentGroup): $lastStudentGroup = $studentGroup; ?>
                <tr class="teacher-students-section-heading"><th colspan="<?= $teacherStudentQrReady ? '7' : '6' ?>"><?= e($gradeName) ?> <span aria-hidden="true">&middot;</span> <?= e($sectionName) ?></th></tr>
                <?php endif;
                    $studentDetails = json_encode($student, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                ?>
                <tr>
                    <td><?php if ($teacherStudentLoadError === ''): ?><button class="teacher-student-name" type="button" aria-haspopup="dialog" data-student-details="<?= e($studentDetails ?: '{}') ?>"><?= e($student['full_name']) ?></button><?php else: ?><?= e($student['full_name']) ?><?php endif; ?></td>
                    <td><?= e($student['learner_reference'] ?: '—') ?></td>
                    <td><?= e($student['gender'] ? ucfirst($student['gender']) : '—') ?></td>
                    <td><?= e($student['grade_level'] ?: '—') ?></td>
                    <td><?= e($student['section_name'] ?: '—') ?></td>
                    <td><?= e(date('M j, Y', strtotime($student['created_at']))) ?></td>
                    <?php if ($teacherStudentQrReady): ?><td><?php if ((int)$student['has_teacher_roster'] === 1): ?><form method="post" class="qr-student-action"<?= (int)$student['qr_active'] === 1 ? ' data-qr-reissue-form' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= (int)$student['qr_active'] === 1 ? 'reissue_learner_qr' : 'issue_learner_qr' ?>"><input type="hidden" name="learner_user_id" value="<?= (int)$student['id'] ?>"><input type="hidden" name="return_q" value="<?= e($teacherStudentSearch) ?>"><input type="hidden" name="return_grade" value="<?= e($teacherStudentGradeFilter) ?>"><input type="hidden" name="return_section" value="<?= e($teacherStudentSectionFilter) ?>"><input type="hidden" name="return_page" value="<?= (int)$teacherStudentPage ?>"><button class="button button-quiet" type="submit"><?= (int)$student['qr_active'] === 1 ? 'Reissue card' : 'Issue QR card' ?></button></form><?php else: ?><span class="qr-card-unavailable">Not on your class roster</span><?php endif; ?></td><?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="teacher-students-empty">
        <b><?= $teacherStudentLoadError !== '' ? 'Student accounts are temporarily unavailable' : (($teacherStudentSearch !== '' || $teacherStudentGradeFilter !== '' || $teacherStudentSectionFilter !== '') ? 'No students match these filters' : 'No active student accounts yet') ?></b>
        <p><?= $teacherStudentLoadError !== '' ? 'Ask your administrator to check the learner profile database setup, then reload this page.' : (($teacherStudentSearch !== '' || $teacherStudentGradeFilter !== '' || $teacherStudentSectionFilter !== '') ? 'Change the search or choose another grade or section.' : 'Import an SF1 roster to create student accounts.') ?></p>
        <?php if ($teacherStudentSearch === '' && $teacherStudentGradeFilter === '' && $teacherStudentSectionFilter === ''): ?><a class="button button-primary" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open class roster</a><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($teacherStudentPages > 1): ?>
    <nav class="teacher-students-pagination" aria-label="Student list pages">
        <?php if ($teacherStudentPage > 1): ?><a class="button button-quiet" href="<?= e($teacherStudentBaseUrl . '&page=' . ($teacherStudentPage - 1)) ?>">Previous</a><?php else: ?><span class="button button-quiet" aria-disabled="true">Previous</span><?php endif; ?>
        <span>Page <?= (int)$teacherStudentPage ?> of <?= (int)$teacherStudentPages ?></span>
        <?php if ($teacherStudentPage < $teacherStudentPages): ?><a class="button button-quiet" href="<?= e($teacherStudentBaseUrl . '&page=' . ($teacherStudentPage + 1)) ?>">Next</a><?php else: ?><span class="button button-quiet" aria-disabled="true">Next</span><?php endif; ?>
    </nav>
    <?php endif; ?>

    <dialog class="teacher-student-dialog" aria-labelledby="teacher-student-dialog-title" data-open-student-id="<?= (int)$teacherStudentOpenId ?>" data-submitted-values="<?= e($teacherStudentSubmittedJson) ?>">
        <form method="post" class="teacher-student-edit-form" data-teacher-student-edit-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_learner_profile">
            <input type="hidden" name="student_id" value="">
            <input type="hidden" name="return_roster_page" value="students">
            <?php foreach (['q' => $teacherStudentSearch, 'grade' => $teacherStudentGradeFilter, 'section' => $teacherStudentSectionFilter, 'page' => $teacherStudentPage > 1 ? $teacherStudentPage : ''] as $returnKey => $returnValue): ?><input type="hidden" name="return_<?= e($returnKey) ?>" value="<?= e($returnValue) ?>"><?php endforeach; ?>
            <header class="teacher-student-dialog-heading"><div><p class="eyebrow">SF1 STUDENT RECORD</p><h2 id="teacher-student-dialog-title">Student details</h2><p>Review and update the learner information from the imported School Form 1.</p></div><button class="teacher-student-dialog-close" type="button" data-close-student-dialog aria-label="Close student details">&times;</button></header>
            <nav class="teacher-student-pagination" aria-label="Student details pages">
                <button class="is-current" type="button" data-student-page-target="details" aria-current="page" aria-controls="teacher-student-details-page"><span>1</span>Student details</button>
                <button type="button" data-student-page-target="qr" aria-controls="teacher-student-qr-page"><span>2</span>QR card</button>
            </nav>
            <section id="teacher-student-details-page" class="teacher-student-details-page" data-student-details-page aria-label="Student details page">
                <?php if ($error !== ''): ?><p class="teacher-student-edit-error" role="alert"><?= e($error) ?></p><?php endif; ?>
                <div class="teacher-student-placement-fields">
                    <label>Grade level<input name="student[grade_level]" maxlength="40" required></label>
                    <label>Section (optional)<input name="student[section]" maxlength="80"></label>
                </div>
                <div class="teacher-student-dialog-fields">
                    <?php foreach ($teacherStudentFieldGroups as $groupName => $fields): ?>
                    <fieldset><legend><?= e($groupName) ?></legend><div class="teacher-student-field-grid">
                        <?php foreach ($fields as [$fieldName, $fieldLabel, $fieldType, $fieldLimit]): ?>
                        <label class="teacher-student-field<?= $fieldType === 'textarea' ? ' teacher-student-field-wide' : '' ?>">
                            <span><?= e($fieldLabel) ?></span>
                            <?php if ($fieldType === 'select'): ?><select name="student[<?= e($fieldName) ?>]" required><option value="">Choose sex</option><option value="male">Male</option><option value="female">Female</option></select>
                            <?php elseif ($fieldType === 'textarea'): ?><textarea name="student[<?= e($fieldName) ?>]" maxlength="<?= (int)$fieldLimit ?>" rows="3"></textarea>
                            <?php else: ?><input name="student[<?= e($fieldName) ?>]" type="<?= e($fieldType) ?>"<?= $fieldLimit ? ' maxlength="' . (int)$fieldLimit . '"' : '' ?><?= in_array($fieldName, ['lrn', 'full_name'], true) ? ' required' : '' ?>><?php endif; ?>
                        </label>
                        <?php endforeach; ?>
                    </div></fieldset>
                    <?php endforeach; ?>
                </div>
            </section>
            <section id="teacher-student-qr-page" class="teacher-student-qr-page" data-student-qr-page aria-label="QR card page" hidden>
                <section class="teacher-student-qr-panel" data-student-qr-panel hidden aria-label="Learner QR card">
                    <div class="teacher-student-qr-heading"><div><p class="eyebrow">LEARNER ID CARD</p><h3>Active QR card</h3></div><span>Valid until reissued</span></div>
                    <article class="qr-learner-card teacher-student-qr-card" data-student-qr-card hidden>
                        <canvas width="180" height="180" data-student-qr-canvas aria-label="Learner QR code"></canvas>
                        <div class="teacher-student-qr-copy"><b data-student-qr-name></b><small data-student-qr-placement></small><em>LEARNER ID · QR ATTENDANCE</em></div>
                    </article>
                    <p class="teacher-student-qr-empty" data-student-qr-empty hidden></p>
                </section>
                <p class="teacher-student-qr-unavailable" data-student-qr-unavailable hidden>This learner is not linked to one of your class rosters, so no QR card is available here.</p>
            </section>
            <footer class="teacher-student-dialog-actions">
                <div class="teacher-student-page-actions" data-student-details-actions><button class="button button-quiet" type="button" data-close-student-dialog>Cancel</button><button class="button button-quiet" type="button" data-student-next-page>Next: QR card <span aria-hidden="true">&#8594;</span></button><button class="button button-primary" type="submit">Save student details</button></div>
                <div class="teacher-student-page-actions" data-student-qr-actions hidden><button class="button button-quiet" type="button" data-student-previous-page><span aria-hidden="true">&#8592;</span> Student details</button><button class="button button-primary" type="button" data-close-student-dialog>Close</button></div>
            </footer>
        </form>
    </dialog>

    <dialog class="qr-reissue-dialog" data-qr-reissue-dialog aria-labelledby="qr-reissue-dialog-title" aria-describedby="qr-reissue-dialog-description">
        <div class="qr-reissue-dialog-content">
            <span class="qr-reissue-dialog-icon" aria-hidden="true">!</span>
            <p class="eyebrow">REISSUE LEARNER CARD</p>
            <h2 id="qr-reissue-dialog-title">Replace this learner card?</h2>
            <p id="qr-reissue-dialog-description">Reissuing this learner card revokes the current QR immediately. Continue?</p>
            <div class="qr-reissue-dialog-actions">
                <button class="button button-quiet" type="button" data-qr-reissue-cancel>Cancel</button>
                <button class="button button-primary" type="button" data-qr-reissue-confirm>Continue</button>
            </div>
        </div>
    </dialog>
</section>
