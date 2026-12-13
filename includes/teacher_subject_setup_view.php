<?php if (!empty($teacherSubjectDirectoryReady)): require __DIR__ . '/teacher_subject_directory_view.php'; return; endif; ?>
<section class="dash-panel form-panel subject-setup-panel" id="subject-scorebook">
<div class="panel-heading subject-setup-heading">
<div>
<p class="eyebrow">GRADEBOOK SETUP</p>
<h2>Subject setup</h2>
</div>
<span class="subject-setup-step">
<b>03</b>
<small>Add the subjects you teach and assign them to your sections</small>
</span>
</div>
<div class="subject-setup-intro">
<span class="subject-setup-info-icon" aria-hidden="true">
<svg viewBox="0 0 24 24">
<circle cx="12" cy="12" r="9"/>
<path d="M12 11v5M12 7.5h.01"/>
</svg>
</span>
<span>
<b>Organize your subjects.</b> Add the subjects you teach and assign each one to its sections. Edit or remove subjects below; subjects with saved records or class links are protected from deletion.</span>
</div>
<?php if ($teacherSubjectSetupReady): ?><div class="teacher-scorebook-migration-note subject-directory-migration-note"><b>Class directories are not enabled yet.</b><span>Apply <code>database/migrate_teacher_subject_directory.sql</code> after the class roster, attendance, and subject-section migrations to organize subjects by created class and school year. The current subject list is still available below.</span></div><?php endif; ?>
<?php if (!$teacherScoreQuarterSchemaReady): ?>
<div class="teacher-scorebook-migration-note">
<b>Quarter tracking needs a database update.</b>
<span>Run <code>database/migrate_teacher_score_quarters.sql</code> to organize new assessment activities by quarter.</span>
</div>
<?php endif; ?>
<?php if (!$teacherSubjectSetupReady): ?>
<div class="teacher-scorebook-migration-note"><b>Subject details need a database update.</b><span>Run <code>database/migrate_teacher_subject_sections.sql</code> to enable descriptions and section assignments.</span></div>
<?php elseif (!$teacherSubjectSectionOptions): ?>
<div class="inline-hint">No sections are available yet. <a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import an SF1 roster</a> with grade and section details, or create a class in Attendance.</div>
<?php endif; ?>
<div class="scorebook-setup-grid subject-only-setup-grid">
<form method="post" class="tool-form scorebook-setup-card subject-form-card">
<?= csrf_field() ?>
<input type="hidden" name="action" value="add_subject">
<div class="subject-form-heading">
<span class="subject-form-icon" aria-hidden="true">
<svg viewBox="0 0 24 24">
<path d="M4 5.5c2.8-1.1 5.5-.6 8 1v14c-2.5-1.6-5.2-2.1-8-1v-14ZM20 5.5c-2.8-1.1-5.5-.6-8 1v14c2.5-1.6 5.2-2.1 8-1v-14Z"/>
</svg>
</span>
<span class="subject-form-title">
<small>01</small>
<b>Add a subject</b>
<span>Create a space for lesson plans and scores.</span>
</span>
</div>
<label>New subject<input name="subject_name" required maxlength="100" placeholder="e.g. Mathematics" value="<?= ($_POST['action'] ?? '') === 'add_subject' ? e((string)($_POST['subject_name'] ?? '')) : '' ?>">
</label>
<label>Section<select name="subject_sections[]" required <?= !$teacherSubjectSetupReady || !$teacherSubjectSectionOptions ? 'disabled' : '' ?>>
<option value="">Choose grade and section</option>
<?php foreach ($teacherSubjectSectionOptions as $sectionKey => $sectionOption): ?><option value="<?= e($sectionKey) ?>" <?= ($_POST['action'] ?? '') === 'add_subject' && in_array($sectionKey, (array)($_POST['subject_sections'] ?? []), true) ? 'selected' : '' ?>><?= e(teacher_subject_section_label($sectionOption['grade_level'], $sectionOption['section_name'])) ?></option><?php endforeach; ?>
</select></label>
<label>Description <span class="optional">Optional</span><textarea name="description" rows="3" maxlength="2000" placeholder="What will learners study in this subject?" <?= !$teacherSubjectSetupReady ? 'disabled' : '' ?>><?= ($_POST['action'] ?? '') === 'add_subject' ? e(is_string($_POST['description'] ?? null) ? $_POST['description'] : '') : '' ?></textarea></label>
<button class="button button-primary subject-setup-button" type="submit" <?= !$teacherSubjectSetupReady || !$teacherSubjectSectionOptions ? 'disabled' : '' ?>>
<span aria-hidden="true">+</span>Add subject</button>
</form>

</div>
<?php if (!$teacherSubjects): ?>
<div class="scorebook-empty-state">
<span class="scorebook-empty-icon" aria-hidden="true">
<svg viewBox="0 0 24 24">
<path d="M4 5.5c2.8-1.1 5.5-.6 8 1v14c-2.5-1.6-5.2-2.1-8-1v-14ZM20 5.5c-2.8-1.1-5.5-.6-8 1v14c2.5-1.6 5.2-2.1 8-1v-14Z"/>
</svg>
</span>
<span>
<b>No subjects added yet</b>
<small>Add a subject to get started. Quiz, Midterm Exam, Final Exam, and Oral Presentation types will appear automatically.</small>
</span>
</div>
<?php else: ?>
<div class="scorebook-subject-list">
<?php foreach ($teacherSubjects as $scoreSubject): ?>
<article class="scorebook-subject-row">
<div class="scorebook-subject-main">
<b>
<?= e($scoreSubject['subject_name']) ?>
</b>
<?php if (!empty($scoreSubject['description'])): ?><p class="subject-description"><?= nl2br(e($scoreSubject['description'])) ?></p><?php endif; ?>
<div class="score-type-tags"><?php foreach ($teacherSubjectSections[(int)$scoreSubject['id']] ?? [] as $sectionRow): ?><span><?= e(teacher_subject_section_label($sectionRow['grade_level'], $sectionRow['section_name'])) ?></span><?php endforeach; ?></div>
<?php if (empty($teacherSubjectSections[(int)$scoreSubject['id']])): ?><small>No sections assigned yet</small><?php endif; ?>
<small class="subject-assessment-types-label">Assessment types</small>
<div class="score-type-tags">
<?php foreach ($teacherScoreTypesBySubject[(int)$scoreSubject['id']] ?? [] as $scoreType): ?>
<span>
<?= e($scoreType['type_name'] . ((int)$scoreType['is_legacy'] === 1 ? ' (legacy)' : '')) ?>
<?php if (!empty($teacherAssessmentTypeSections[(int)$scoreType['id']])): ?> · <?= e(implode(', ', array_map(static fn($row) => teacher_subject_section_label($row['grade_level'], $row['section_name']), array_values($teacherAssessmentTypeSections[(int)$scoreType['id']])))) ?><?php endif; ?>
</span>
<?php endforeach; ?>
</div>
</div>
<div class="scorebook-subject-actions">
<details class="subject-edit-details">
<summary>Edit</summary>
<form method="post" class="subject-inline-edit-form">
<?= csrf_field() ?>
<input type="hidden" name="action" value="update_subject">
<input type="hidden" name="subject_id" value="<?= (int)$scoreSubject['id'] ?>">
<label>Subject name<input name="subject_name" required maxlength="100" value="<?= e($scoreSubject['subject_name']) ?>">
</label>
<label>Sections<select name="subject_sections[]" multiple required size="4" <?= !$teacherSubjectSetupReady ? 'disabled' : '' ?>><?php foreach ($teacherSubjectSectionOptions as $sectionKey => $sectionOption): ?><option value="<?= e($sectionKey) ?>" <?= isset($teacherSubjectSections[(int)$scoreSubject['id']][$sectionKey]) ? 'selected' : '' ?>><?= e(teacher_subject_section_label($sectionOption['grade_level'], $sectionOption['section_name'])) ?></option><?php endforeach; ?></select><small>Hold Ctrl (Windows) or Command (Mac) to select more than one section.</small></label>
<label>Description <span class="optional">Optional</span><textarea name="description" rows="3" maxlength="2000" <?= !$teacherSubjectSetupReady ? 'disabled' : '' ?>><?= e($scoreSubject['description'] ?? '') ?></textarea></label>
<button class="button button-primary" type="submit" <?= !$teacherSubjectSetupReady || !$teacherSubjectSectionOptions ? 'disabled' : '' ?>>Save changes</button>
</form>
</details>
<form method="post" class="subject-delete-form">
<?= csrf_field() ?>
<input type="hidden" name="action" value="delete_subject">
<input type="hidden" name="subject_id" value="<?= (int)$scoreSubject['id'] ?>">
<button class="button button-quiet subject-delete-button" type="submit" data-confirm-subject-delete>Delete</button>
</form>
</div>
</article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<dialog class="assessment-option-confirm subject-delete-confirm" data-subject-delete-dialog aria-labelledby="subject-delete-title" aria-describedby="subject-delete-message">
    <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
    <h3 id="subject-delete-title">Delete this subject?</h3>
    <p id="subject-delete-message">Delete <strong data-subject-delete-name>this subject</strong>? Subjects with saved records or class links cannot be deleted.</p>
    <div class="assessment-option-confirm-actions"><button class="assessment-option-confirm-cancel" type="button" data-subject-delete-cancel>Cancel</button><button class="assessment-option-confirm-remove" type="button" data-subject-delete-confirm>Delete subject</button></div>
</dialog>
</section>
