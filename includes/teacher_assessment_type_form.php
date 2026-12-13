<section class="dash-panel form-panel subject-type-panel subject-setup-panel" id="assessment-types">
<div class="tool-form scorebook-setup-card subject-form-card" data-assessment-filter-group>
<div class="subject-form-heading">
<span class="subject-form-icon" aria-hidden="true">
<svg viewBox="0 0 24 24">
<path d="M7 4h10a2 2 0 0 1 2 2v13H5V6a2 2 0 0 1 2-2Z"/>
<path d="M9 8h6M9 12h6M9 16h3M8 2v4M16 2v4"/>
</svg>
</span>
<span class="subject-form-title">
<small>01</small>
<b>Choose a class and subject</b>
<span>Set the class context for this assessment.</span>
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
<option value="<?= (int)$teacherSubject['id'] ?>" data-sections="<?= e(json_encode(array_keys($teacherSubjectSections[(int)$teacherSubject['id']] ?? []), JSON_THROW_ON_ERROR)) ?>" <?= ($_POST['action'] ?? '') === 'add_score_type' && (int)($_POST['subject_id'] ?? 0) === (int)$teacherSubject['id'] ? 'selected' : '' ?>>
<?= e($teacherSubject['subject_name']) ?>
</option>
<?php endforeach; ?>
</select>
</label>
<small><?= !$teacherSubjects ? 'Add a subject on the <a href="' . e(tab_url('teacher_subjects.php')) . '">Subject Setup page</a> before creating assessments.' : 'Choose a class, then select the subject for this assessment.' ?></small>
<label class="assessment-lesson-field"><span>Connected lesson plan</span><small>Select the lesson this assessment will follow.</small><select name="lesson_plan_id" form="assessment-builder-form" required <?= !$lessons ? 'disabled' : '' ?>><option value="">Choose a lesson</option><?php foreach ($lessons as $lesson): ?><option value="<?= (int)$lesson['id'] ?>" <?= ($_POST['action'] ?? '') === 'add_assessment' && (int)($_POST['lesson_plan_id'] ?? 0) === (int)$lesson['id'] ? 'selected' : '' ?>><?= e($lesson['subject'] . ' — ' . $lesson['topic']) ?></option><?php endforeach; ?></select></label>
</div>
</section>
