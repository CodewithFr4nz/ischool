<?php
$directoryClasses = $teacherSubjectDirectoryData['classes'] ?? [];
$directorySubjectsByClass = $teacherSubjectDirectoryData['subjects_by_class'] ?? [];
$directoryAssignmentsBySubject = $teacherSubjectDirectoryData['class_assignments_by_subject'] ?? [];
$directoryRequestedClassId = max(0, (int)($_GET['directory_class'] ?? $_POST['directory_class_id'] ?? 0));
$directorySelectedClass = null;
foreach ($directoryClasses as $directoryClass) {
    if ((int)$directoryClass['id'] === $directoryRequestedClassId) {
        $directorySelectedClass = $directoryClass;
        break;
    }
}
$directoryViewAll = (string)($_GET['directory_view'] ?? '') === 'all' && !$directorySelectedClass;
$directorySearch = trim(mb_substr((string)($_GET['directory_search'] ?? ''), 0, 100));
$directoryYearOptions = [];
foreach ($directoryClasses as $directoryClass) {
    $year = trim((string)($directoryClass['school_year'] ?? ''));
    if ($year !== '') $directoryYearOptions[$year] = $year;
}
$directoryYearOptions = array_values($directoryYearOptions);
$directorySelectedYear = trim((string)($_GET['directory_year'] ?? ''));
if ($directorySelectedYear !== '' && !in_array($directorySelectedYear, $directoryYearOptions, true)) $directorySelectedYear = '';
$directoryFilteredClasses = array_values(array_filter($directoryClasses, static function (array $class) use ($directorySelectedYear, $directorySearch, $directorySubjectsByClass): bool {
    $year = trim((string)($class['school_year'] ?? ''));
    if ($directorySelectedYear !== '' && $year !== $directorySelectedYear) return false;
    if ($directorySearch === '') return true;
    $haystack = implode(' ', [
        (string)$class['class_name'], (string)$class['grade_level'], (string)$class['section_name'], $year,
        implode(' ', array_map(static fn(array $subject): string => (string)$subject['subject_name'], $directorySubjectsByClass[(int)$class['id']] ?? [])),
    ]);
    return mb_stripos($haystack, $directorySearch) !== false;
}));
$directoryGroups = [];
foreach ($directoryFilteredClasses as $directoryClass) {
    $yearLabel = trim((string)($directoryClass['school_year'] ?? '')) ?: 'School year not set';
    $directoryGroups[$yearLabel][(string)$directoryClass['grade_level']][] = $directoryClass;
}
foreach ($directoryGroups as &$gradeGroups) {
    uksort($gradeGroups, static fn(string $left, string $right): int => strnatcasecmp($left, $right));
    foreach ($gradeGroups as &$gradeClasses) {
        usort($gradeClasses, static fn(array $left, array $right): int => strnatcasecmp((string)$left['section_name'], (string)$right['section_name']) ?: ((int)$left['id'] <=> (int)$right['id']));
    }
    unset($gradeClasses);
}
unset($gradeGroups);
$selectedDirectorySubjects = $directorySelectedClass ? ($directorySubjectsByClass[(int)$directorySelectedClass['id']] ?? []) : [];
$selectedDirectorySubjectIds = array_fill_keys(array_map(static fn(array $subject): int => (int)$subject['id'], $selectedDirectorySubjects), true);
$availableDirectorySubjects = array_values(array_filter($teacherSubjects, static fn(array $subject): bool => !isset($selectedDirectorySubjectIds[(int)$subject['id']])));
$selectedClassHasLegacyAssignments = (bool)array_filter($selectedDirectorySubjects, static fn(array $subject): bool => !empty($subject['is_legacy']));
$allFilteredSubjects = array_values(array_filter($teacherSubjects, static function (array $subject) use ($directorySearch, $directoryAssignmentsBySubject, $directoryClasses, $teacherSubjectSections): bool {
    if ($directorySearch === '') return true;
    $subjectId = (int)$subject['id'];
    $labels = [];
    foreach (array_keys($directoryAssignmentsBySubject[$subjectId] ?? []) as $classId) {
        foreach ($directoryClasses as $class) {
            if ((int)$class['id'] !== (int)$classId) continue;
            $labels[] = (string)$class['class_name'] . ' ' . (string)($class['school_year'] ?? '');
            break;
        }
    }
    $labels = array_merge($labels, array_map(static fn(array $section): string => teacher_subject_section_label((string)$section['grade_level'], (string)$section['section_name']), array_values($teacherSubjectSections[$subjectId] ?? [])));
    return mb_stripos((string)$subject['subject_name'] . ' ' . (string)($subject['description'] ?? '') . ' ' . implode(' ', $labels), $directorySearch) !== false;
}));
?>
<section class="dash-panel subject-directory-panel<?= $directorySelectedClass ? ' subject-directory-panel--class' : '' ?>" aria-labelledby="subject-directory-title">
    <?php if ($directorySelectedClass): ?>
        <?php $selectedClassId = (int)$directorySelectedClass['id']; $selectedClassConfigured = (int)$directorySelectedClass['directory_configured'] === 1; ?>
        <div class="subject-directory-breadcrumbs"><a href="<?= e(tab_url('teacher_subjects.php')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7"/><path d="M5 9v12h14V9"/><path d="M9 21v-7h6v7"/></svg><span>Subjects</span></a><span aria-hidden="true">/</span><span><?= e((string)($directorySelectedClass['school_year'] ?: 'School year not set')) ?></span><span aria-hidden="true">/</span><b><?= e(teacher_subject_section_label((string)$directorySelectedClass['grade_level'], (string)$directorySelectedClass['section_name'])) ?></b></div>
        <header class="subject-directory-heading subject-directory-class-heading">
            <div class="subject-directory-class-title"><span class="subject-directory-class-title-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 5.5A3.5 3.5 0 0 1 6.5 2H21v17H6.5A3.5 3.5 0 0 0 3 22V5.5Z"/><path d="M3 6v14m5-13h9m-9 4h9m-9 4h6"/></svg></span><div><p class="eyebrow">CLASS DIRECTORY</p><h2 id="subject-directory-title"><?= e(teacher_subject_section_label((string)$directorySelectedClass['grade_level'], (string)$directorySelectedClass['section_name'])) ?></h2><p class="subject-directory-class-summary"><span><?= e((string)($directorySelectedClass['school_year'] ?: 'School year not set')) ?></span><span aria-hidden="true">·</span><span><?= (int)$directorySelectedClass['learner_count'] ?> active learners</span><span aria-hidden="true">·</span><span><?= count($selectedDirectorySubjects) ?> subjects</span></p></div></div>
            <a class="button button-quiet subject-directory-sections-link" href="<?= e(tab_url('teacher_subjects.php')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg>All sections</a>
        </header>
        <?php if (!$selectedClassConfigured): ?>
            <div class="subject-directory-legacy-note"><div><b><?= $selectedClassHasLegacyAssignments ? 'This section still uses older grade and section assignments.' : 'This section directory is not set up yet.' ?></b><p><?php if ($selectedClassHasLegacyAssignments): ?>Set up this directory to make assignments specific to this class and school year. Its current subjects will be copied first.<?php if ((int)($directorySelectedClass['matching_section_count'] ?? 0) > 1): ?> The older mapping does not store a school year, so this action copies subjects into this directory only; other same-named sections remain unchanged until reviewed.<?php endif; ?><?php else: ?>Set up this directory so subjects added here belong specifically to this class and school year.<?php endif; ?></p></div><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="subject_directory_initialize"><input type="hidden" name="directory_class_id" value="<?= $selectedClassId ?>"><button class="button button-primary" type="submit">Set up this directory</button></form></div>
        <?php endif; ?>

        <div class="subject-directory-workspace">
            <div class="subject-directory-create-column">
            <form method="post" class="subject-directory-action-card subject-directory-create-card"><?= csrf_field() ?><input type="hidden" name="action" value="subject_directory_create"><input type="hidden" name="directory_class_id" value="<?= $selectedClassId ?>"><div class="subject-directory-action-heading"><span class="subject-directory-action-icon is-green" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></span><div><h3>Create a new subject</h3><p>Add a new subject specifically for this section.</p></div></div><div class="subject-directory-create-fields"><label for="directory-new-subject">Subject name</label><input id="directory-new-subject" name="subject_name" maxlength="100" required placeholder="e.g. Mathematics" value="<?= ($_POST['action'] ?? '') === 'subject_directory_create' ? e((string)($_POST['subject_name'] ?? '')) : '' ?>"><label for="directory-new-description">Description (optional)</label><textarea id="directory-new-description" name="description" maxlength="2000" rows="2" placeholder="Add a short description of the subject..."><?= ($_POST['action'] ?? '') === 'subject_directory_create' ? e((string)($_POST['description'] ?? '')) : '' ?></textarea></div><button class="button button-primary" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>Create in this section</button><small class="subject-directory-action-help"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg>New subjects start with Quiz, Midterm Exam, Final Exam, and Oral Presentation types.</small></form>
            </div>
            <div class="subject-directory-list-column">
                <div class="subject-directory-list-heading"><h3>Subjects in this section</h3><span><?= count($selectedDirectorySubjects) ?> <?= count($selectedDirectorySubjects) === 1 ? 'subject' : 'subjects' ?></span></div>

                <form method="get" class="subject-directory-search subject-directory-section-search" action="<?= e(tab_url('teacher_subjects.php')) ?>"><input type="hidden" name="directory_class" value="<?= $selectedClassId ?>"><label for="directory-section-search"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg><span>Search this section</span></label><div class="subject-directory-search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg><input id="directory-section-search" type="search" name="directory_search" value="<?= e($directorySearch) ?>" placeholder="Search subject names or descriptions"></div><button class="button button-quiet subject-directory-search-submit" type="submit">Search</button><?php if ($directorySearch !== ''): ?><a href="<?= e(tab_url('teacher_subjects.php?directory_class=' . $selectedClassId)) ?>">Clear</a><?php endif; ?></form>

        <?php $visibleSectionSubjects = array_values(array_filter($selectedDirectorySubjects, static fn(array $subject): bool => $directorySearch === '' || mb_stripos((string)$subject['subject_name'] . ' ' . (string)$subject['description'], $directorySearch) !== false)); ?>
        <?php if (!$visibleSectionSubjects): ?><?php if ($directorySearch === ''): ?><div class="subject-directory-empty subject-directory-empty--subjects"><svg class="subject-directory-books-illustration" viewBox="0 0 120 100" aria-hidden="true"><circle cx="55" cy="55" r="43" fill="#e8f0ff"/><path d="M19 65h76v13H19z" fill="#eaf2ff" stroke="#2868d8" stroke-width="3"/><path d="M19 61c0-5 4-9 9-9h67v13H28c-5 0-9 4-9 9z" fill="#fff" stroke="#2868d8" stroke-width="3"/><path d="M29 78h76v13H29z" fill="#dbf5e7" stroke="#0a9b55" stroke-width="3"/><path d="M29 74c0-5 4-9 9-9h67v13H38c-5 0-9 4-9 9z" fill="#fff" stroke="#0a9b55" stroke-width="3"/><path d="M78 66v10l7-4 7 4V66" fill="#0a9b55"/><path d="m101 30 3-8m8 11 6-4m-15-8-1-8" fill="none" stroke="#0a9b55" stroke-linecap="round" stroke-width="3"/></svg><b>No subjects in this section yet</b><p>Create a subject with the form to start organizing this section.</p></div><?php else: ?><div class="subject-directory-empty"><b>No subjects match that search</b><p>Try another name or clear the search.</p></div><?php endif; ?>
        <?php else: ?>
            <div class="subject-directory-subject-grid">
                <?php foreach ($visibleSectionSubjects as $subject): $subjectId = (int)$subject['id']; $subjectTypes = $teacherScoreTypesBySubject[$subjectId] ?? []; $subjectClassRecordUrl = tab_url('teacher_subject_scorebook.php?' . http_build_query(['grade' => (string)$directorySelectedClass['grade_level'], 'section' => (string)$directorySelectedClass['section_name'], 'school_year' => (string)($directorySelectedClass['school_year'] ?: $teacherScoreSchoolYear), 'subject' => $subjectId])); ?>
                    <article class="subject-directory-subject-card">
                        <div class="subject-directory-subject-card-head"><span class="subject-directory-book-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><div><h3><?= e((string)$subject['subject_name']) ?></h3><?php if (!empty($subject['is_legacy'])): ?><span class="subject-directory-legacy-badge">Legacy assignment</span><?php endif; ?></div><details class="subject-directory-subject-menu"><summary aria-label="Manage <?= e((string)$subject['subject_name']) ?>">•••</summary><div><a href="<?= e($subjectClassRecordUrl) ?>">Open Class Record</a><a href="<?= e(tab_url('teacher_tos.php')) ?>">Table of Specifications</a></div></details></div>
                        <?php if (trim((string)$subject['description']) !== ''): ?><p class="subject-directory-subject-description"><?= nl2br(e((string)$subject['description'])) ?></p><?php else: ?><p class="subject-directory-subject-description is-empty">No description added.</p><?php endif; ?>
                        <div class="subject-directory-type-heading"><span>Assessment types</span><b><?= count($subjectTypes) ?></b></div>
                        <div class="subject-directory-type-list"><?php if ($subjectTypes): foreach ($subjectTypes as $type): ?><span><?= e((string)$type['type_name']) ?></span><?php endforeach; else: ?><small>No assessment types yet.</small><?php endif; ?></div>
                        <form method="post" class="subject-directory-unassign-form"><?= csrf_field() ?><input type="hidden" name="action" value="subject_directory_unassign"><input type="hidden" name="directory_class_id" value="<?= $selectedClassId ?>"><input type="hidden" name="subject_id" value="<?= $subjectId ?>"><button type="submit">Remove from this section</button></form>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
            </div>
        </div>

    <?php elseif ($directoryViewAll): ?>
        <div class="subject-directory-breadcrumbs"><a href="<?= e(tab_url('teacher_subjects.php')) ?>">Subjects</a><span aria-hidden="true">/</span><b>All subjects</b></div>
        <header class="subject-directory-heading"><div><p class="eyebrow">SUBJECT INVENTORY</p><h2 id="subject-directory-title">All subjects</h2><p>Manage each learning area once, then place it in one or more class directories.</p></div><a class="button button-quiet" href="<?= e(tab_url('teacher_subjects.php')) ?>">Back to sections</a></header>
        <form method="get" class="subject-directory-search" action="<?= e(tab_url('teacher_subjects.php')) ?>"><input type="hidden" name="directory_view" value="all"><label for="directory-all-search">Search subjects and assigned classes</label><input id="directory-all-search" type="search" name="directory_search" value="<?= e($directorySearch) ?>" placeholder="Search subject, section, or school year"><button class="button button-quiet" type="submit">Search</button><?php if ($directorySearch !== ''): ?><a href="<?= e(tab_url('teacher_subjects.php?directory_view=all')) ?>">Clear</a><?php endif; ?></form>
        <?php if (!$allFilteredSubjects): ?><div class="subject-directory-empty"><b><?= $teacherSubjects ? 'No subjects match that search' : 'No subjects in your inventory yet' ?></b><p><?= $teacherSubjects ? 'Try another name or clear the search.' : 'Open a class directory to create your first subject.' ?></p></div>
        <?php else: ?>
            <div class="subject-directory-inventory">
                <?php foreach ($allFilteredSubjects as $subject): $subjectId = (int)$subject['id']; $exactClassIds = array_keys($directoryAssignmentsBySubject[$subjectId] ?? []); $legacySections = array_values($teacherSubjectSections[$subjectId] ?? []); ?>
                    <article class="subject-directory-inventory-row">
                        <div class="subject-directory-inventory-main"><h3><?= e((string)$subject['subject_name']) ?></h3><?php if (trim((string)($subject['description'] ?? '')) !== ''): ?><p><?= nl2br(e((string)$subject['description'])) ?></p><?php endif; ?><div class="subject-directory-chip-list"><?php foreach ($exactClassIds as $classId): $linkedClass = null; foreach ($directoryClasses as $candidateClass) if ((int)$candidateClass['id'] === (int)$classId) { $linkedClass = $candidateClass; break; } if ($linkedClass): ?><a href="<?= e(tab_url('teacher_subjects.php?directory_class=' . (int)$classId)) ?>"><?= e(teacher_subject_section_label((string)$linkedClass['grade_level'], (string)$linkedClass['section_name'])) ?><?= !empty($linkedClass['school_year']) ? ' · ' . e((string)$linkedClass['school_year']) : '' ?></a><?php endif; endforeach; ?><?php foreach ($legacySections as $legacySection): ?><span class="is-legacy"><?= e(teacher_subject_section_label((string)$legacySection['grade_level'], (string)$legacySection['section_name'])) ?> · legacy</span><?php endforeach; ?><?php if (!$exactClassIds && !$legacySections): ?><small>Not assigned to a section</small><?php endif; ?></div></div>
                        <div class="subject-directory-inventory-actions"><details class="subject-edit-details"><summary>Edit details</summary><form method="post" class="subject-inline-edit-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_subject"><input type="hidden" name="subject_id" value="<?= $subjectId ?>"><label>Subject name<input name="subject_name" required maxlength="100" value="<?= e((string)$subject['subject_name']) ?>"></label><label>Description <span class="optional">Optional</span><textarea name="description" rows="3" maxlength="2000"><?= e((string)($subject['description'] ?? '')) ?></textarea></label><button class="button button-primary" type="submit">Save details</button></form></details><form method="post" class="subject-delete-form"><?= csrf_field() ?><input type="hidden" name="action" value="delete_subject"><input type="hidden" name="subject_id" value="<?= $subjectId ?>"><button class="button button-quiet subject-delete-button" type="submit" data-confirm-subject-delete>Delete subject</button></form></div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <header class="subject-directory-heading subject-directory-root-heading"><div><p class="eyebrow">GRADEBOOK SETUP</p><h2 id="subject-directory-title">Your class directories</h2><p>Open a class to manage its subjects. Each class keeps its own list for the selected school year.</p></div><div class="subject-directory-root-actions"><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Manage classes</a></div></header>
        <form method="get" class="subject-directory-search subject-directory-root-search" action="<?= e(tab_url('teacher_subjects.php')) ?>"><label for="directory-search">Find a class or subject</label><input id="directory-search" type="search" name="directory_search" value="<?= e($directorySearch) ?>" placeholder="Search Grade 3, Section A, Mathematics..."><label class="subject-directory-year-filter" for="directory-year">School year<select id="directory-year" name="directory_year"><option value="">All school years</option><?php foreach ($directoryYearOptions as $year): ?><option value="<?= e($year) ?>" <?= $directorySelectedYear === $year ? 'selected' : '' ?>><?= e($year) ?></option><?php endforeach; ?></select></label><button class="button button-primary" type="submit">Search</button><?php if ($directorySearch !== '' || $directorySelectedYear !== ''): ?><a href="<?= e(tab_url('teacher_subjects.php')) ?>">Clear</a><?php endif; ?></form>
        <?php if (!$directoryClasses): ?><div class="subject-directory-empty"><span class="subject-directory-empty-icon" aria-hidden="true">⌂</span><b>No class directories yet</b><p>Create a class and section from the roster page. It will appear here automatically.</p><a class="button button-primary" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster</a></div>
        <?php elseif (!$directoryFilteredClasses): ?><div class="subject-directory-empty"><b>No classes match those filters</b><p>Try another search or choose all school years.</p></div>
        <?php else: ?>
            <?php foreach ($directoryGroups as $yearLabel => $gradeGroups): ?>
                <section class="subject-directory-year-group"><div class="subject-directory-year-heading"><h3><?= e($yearLabel) ?></h3><span><?= count(array_merge(...array_values($gradeGroups))) ?> <?= count(array_merge(...array_values($gradeGroups))) === 1 ? 'class' : 'classes' ?></span></div>
                    <?php foreach ($gradeGroups as $gradeLabel => $gradeClasses): ?>
                        <div class="subject-directory-grade-group"><h4><?= e(ctype_digit((string)$gradeLabel) ? 'Grade ' . $gradeLabel : (string)$gradeLabel) ?></h4><div class="subject-directory-class-grid">
                            <?php foreach ($gradeClasses as $class): $classId = (int)$class['id']; $classSubjects = $directorySubjectsByClass[$classId] ?? []; $previewNames = array_slice(array_map(static fn(array $subject): string => (string)$subject['subject_name'], $classSubjects), 0, 3); ?>
                                <a class="subject-directory-class-card<?= (int)$class['directory_configured'] === 0 && $classSubjects ? ' has-legacy' : '' ?>" href="<?= e(tab_url('teacher_subjects.php?directory_class=' . $classId)) ?>"><span class="subject-directory-class-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><span class="subject-directory-class-content"><b><?= e((string)$class['section_name']) ?></b><small><?= e(teacher_subject_section_label((string)$class['grade_level'], (string)$class['section_name'])) ?> <span aria-hidden="true">·</span> <?= (int)$class['learner_count'] ?> learners</small><span class="subject-directory-class-preview"><?php if ($previewNames): ?><?= e(implode(' · ', $previewNames)) ?><?= count($classSubjects) > 3 ? ' · +' . (count($classSubjects) - 3) . ' more' : '' ?><?php else: ?>No subjects assigned yet<?php endif; ?></span></span><span class="subject-directory-class-count"><b><?= count($classSubjects) ?></b><small><?= count($classSubjects) === 1 ? 'subject' : 'subjects' ?></small></span><span class="subject-directory-card-arrow" aria-hidden="true">→</span></a>
                            <?php endforeach; ?>
                        </div></div>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>
    <dialog class="assessment-option-confirm subject-delete-confirm" data-subject-delete-dialog aria-labelledby="subject-delete-title" aria-describedby="subject-delete-message">
        <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
        <h3 id="subject-delete-title">Delete this subject?</h3>
        <p id="subject-delete-message">Delete <strong data-subject-delete-name>this subject</strong>? Subjects with saved records or class links cannot be deleted.</p>
        <div class="assessment-option-confirm-actions"><button class="assessment-option-confirm-cancel" type="button" data-subject-delete-cancel>Cancel</button><button class="assessment-option-confirm-remove" type="button" data-subject-delete-confirm>Delete subject</button></div>
    </dialog>
</section>
