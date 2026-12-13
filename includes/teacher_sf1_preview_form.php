<div class="sf1-preview-summary">
    <b><?= count($activeSf1Preview['rows']) ?> learners ready to import</b>
    <span>Review and edit each learner's SF1 details. Existing LRNs will be skipped.</span>
    <span>Each new learner account starts with the default password <code><?= e(SF1_DEFAULT_LEARNER_PASSWORD) ?></code>. Share it privately with the learner.</span>
    <span data-sf1-local-status aria-live="polite"><?php if ($sf1DraftsSchemaReady): ?>Edits are saved on this device. Choose Save draft to keep this preview in your account.<?php else: ?>Edits are saved on this device. Account drafts are not available yet.<?php endif; ?></span>
</div>
<form method="post" id="sf1-preview-edit-form" class="tool-form sf1-preview-edit-form" data-sf1-teacher-id="<?= (int)$user['id'] ?>" data-sf1-draft-id="<?= (int)($activeSf1Preview['draft_id'] ?? 0) ?>" data-sf1-preview-token="<?= e($sf1PreviewToken) ?>" data-sf1-preview-created-at="<?= (int)($activeSf1Preview['created_at'] ?? 0) ?>" data-sf1-completed-preview="<?= e((string)($_GET['sf1_completed_preview'] ?? '')) ?>" data-sf1-saved-preview="<?= e((string)($_GET['sf1_saved_preview'] ?? '')) ?>" data-sf1-restored-local="<?= e((string)($_GET['sf1_restored_local'] ?? '')) ?>" data-sf1-class-id="<?= (int)($activeSf1Preview['class_id'] ?? 0) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="preview_token" value="<?= e($sf1PreviewToken) ?>">
    <input type="hidden" name="preview_page" value="<?= (int)$sf1CurrentPreviewPage ?>" data-sf1-current-page>
    <input type="hidden" name="class_id" value="<?= (int)($activeSf1Preview['class_id'] ?? 0) ?>">
    <div class="sf1-preview-toolbar">
        <nav class="sf1-preview-pagination" aria-label="Student preview pages" hidden><button class="button button-quiet" type="button" data-sf1-previous>Previous learner</button><span data-sf1-page-status aria-live="polite"></span><button class="button button-quiet" type="button" data-sf1-next>Next learner</button></nav>
        <div class="form-row sf1-detail-row">
            <label class="sf1-detail-field"><span><b>Grade level</b></span><input name="grade_level" maxlength="40" required value="<?= e($activeSf1Preview['grade_level']) ?>" <?= (int)($activeSf1Preview['class_id'] ?? 0) > 0 ? 'readonly' : '' ?>></label>
            <label class="sf1-detail-field"><span><b>Section</b> <small>(optional)</small></span><input name="section" maxlength="80" value="<?= e($activeSf1Preview['section']) ?>" <?= (int)($activeSf1Preview['class_id'] ?? 0) > 0 ? 'readonly' : '' ?>></label>
        </div>
    </div>
    <div class="sf1-preview-students">
        <?php foreach ($activeSf1Preview['rows'] as $rowIndex => $sf1Learner): ?>
        <article class="sf1-preview-student" data-sf1-student-page data-sf1-source-row="<?= (int)$sf1Learner['row'] ?>">
            <header class="sf1-preview-student-heading"><span class="sf1-preview-row-number">SF1 row <?= (int)$sf1Learner['row'] ?></span><h3><?= e($sf1Learner['full_name'] !== '' ? $sf1Learner['full_name'] : 'Learner details') ?></h3></header>
            <?php foreach ($sf1PreviewFieldGroups as $groupName => $groupFields): ?><fieldset class="sf1-preview-field-group"><legend><?= e($groupName) ?></legend><div class="sf1-preview-fields-grid">
                <?php foreach ($groupFields as [$fieldName, $fieldLabel, $fieldType, $fieldMaxLength]): $fieldValue = (string)($sf1Learner[$fieldName] ?? ''); ?>
                <label class="sf1-preview-field<?= $fieldName === 'full_name' ? ' sf1-preview-field-wide' : '' ?>"><span><?= e($fieldLabel) ?></span>
                    <?php if ($fieldType === 'select'): ?><select name="rows[<?= (int)$rowIndex ?>][<?= e($fieldName) ?>]" required><option value="">Choose sex</option><option value="male" <?= ($sf1Learner[$fieldName] ?? '') === 'male' ? 'selected' : '' ?>>Male</option><option value="female" <?= ($sf1Learner[$fieldName] ?? '') === 'female' ? 'selected' : '' ?>>Female</option></select>
                    <?php else: ?><input type="text" name="rows[<?= (int)$rowIndex ?>][<?= e($fieldName) ?>]" value="<?= e($fieldValue) ?>" maxlength="<?= (int)$fieldMaxLength ?>" <?= $fieldName === 'lrn' ? 'inputmode="numeric" pattern="[0-9]{12}" required' : '' ?> <?= $fieldName === 'full_name' ? 'minlength="2" required' : '' ?> <?= $fieldName === 'birth_date' ? 'placeholder="MM/DD/YYYY or YYYY-MM-DD" inputmode="numeric"' : '' ?>><?php endif; ?>
                </label><?php endforeach; ?>
            </div></fieldset><?php endforeach; ?>
            <fieldset class="sf1-preview-field-group"><legend>Remarks</legend><label class="sf1-preview-field"><span>SF1 remarks</span><textarea name="rows[<?= (int)$rowIndex ?>][sf1_remarks]" rows="2" maxlength="5000"><?= e((string)($sf1Learner['sf1_remarks'] ?? '')) ?></textarea></label></fieldset>
        </article>
        <?php endforeach; ?>
        <nav class="sf1-preview-pagination sf1-preview-pagination-bottom" aria-label="Student preview pages" hidden><button class="button button-quiet" type="button" data-sf1-previous>Previous learner</button><span data-sf1-page-status aria-live="polite"></span><button class="button button-quiet" type="button" data-sf1-next>Next learner</button></nav>
    </div>
    <div class="sf1-action-row"><button class="button button-primary" type="submit" name="action" value="confirm_sf1_import">Import <?= count($activeSf1Preview['rows']) ?> learner accounts <span>&#8599;</span></button><button class="button button-quiet sf1-save-draft-button" type="submit" name="action" value="save_sf1_draft" <?= !$sf1DraftsSchemaReady ? 'disabled title="Account drafts are not available yet."' : '' ?>>Save draft</button><button class="button button-quiet" type="submit" name="action" value="cancel_sf1_preview">Cancel preview</button></div>
</form>
