<section class="dash-panel form-panel subject-type-panel subject-setup-panel" id="assessment-types">
    <form method="post" class="tool-form scorebook-setup-card subject-form-card">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_score_type">
        <div class="subject-form-heading">
            <span class="subject-form-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <path d="M7 4h10a2 2 0 0 1 2 2v13H5V6a2 2 0 0 1 2-2Z"/>
                    <path d="M9 8h6M9 12h6M9 16h3M8 2v4M16 2v4"/>
                </svg>
            </span>
            <span class="subject-form-title">
                <small>01</small>
                <b>Add an assessment type</b>
                <span>Customize the activities you use in each quarter.</span>
            </span>
        </div>
        <?php if (!$teacherAssessmentSectionsReady): ?><div class="teacher-scorebook-migration-note">Run <code>database/migrate_assessment_type_sections.sql</code> to enable class selection.</div><?php endif; ?>
        <label>Class<select name="assessment_section" data-assessment-class required <?= !$teacherAssessmentSectionsReady || !$teacherSubjectSectionOptions ? 'disabled' : '' ?>>
            <option value="">Choose grade and section</option>
            <?php foreach ($teacherSubjectSectionOptions as $sectionKey => $sectionOption): ?><option value="<?= e($sectionKey) ?>" <?= ($_POST['action'] ?? '') === 'add_score_type' && ($_POST['assessment_section'] ?? '') === $sectionKey ? 'selected' : '' ?>><?= e(teacher_subject_section_label($sectionOption['grade_level'], $sectionOption['section_name'])) ?></option><?php endforeach; ?>
        </select></label>
        <label>Subject<select name="subject_id" data-assessment-subject required <?= !$teacherAssessmentSectionsReady || !$teacherSubjects ? 'disabled' : '' ?>>
            <option value="">Choose a class first</option>
            <?php foreach ($teacherSubjects as $teacherSubject): ?>
                <option value="<?= (int)$teacherSubject['id'] ?>" data-sections="<?= e(json_encode(array_keys($teacherSubjectSections[(int)$teacherSubject['id']] ?? []), JSON_THROW_ON_ERROR)) ?>" <?= ($_POST['action'] ?? '') === 'add_score_type' && (int)($_POST['subject_id'] ?? 0) === (int)$teacherSubject['id'] ? 'selected' : '' ?>><?= e($teacherSubject['subject_name']) ?></option>
            <?php endforeach; ?>
        </select></label>
        <small><?= !$teacherSubjects ? 'Add a subject on the <a href="' . e(tab_url('teacher_subjects.php')) . '">Subject Setup page</a> before adding its assessment types.' : 'Choose a class, then a subject. Subjects without a section assignment will be assigned to the selected class when you save.' ?></small>
        <label>New assessment type<input name="type_name" required maxlength="80" placeholder="e.g. Recitation" value="<?= ($_POST['action'] ?? '') === 'add_score_type' ? e((string)($_POST['type_name'] ?? '')) : '' ?>"></label>
        <button class="button button-primary subject-setup-button" data-assessment-submit type="submit" <?= !$teacherAssessmentSectionsReady || !$teacherSubjects ? 'disabled' : '' ?>><span aria-hidden="true">+</span>Add assessment type</button>
    </form>
</section>
