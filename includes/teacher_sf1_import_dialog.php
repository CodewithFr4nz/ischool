<?php
$sf1AutoOpenImport = !$activeSf1Preview
    && !preg_match('/\A[a-f0-9]{32}\z/i', $sf1PreviewToken)
    && !isset($_GET['sf1_completed_preview'])
    && ((string)($_GET['import'] ?? '') === '1'
        || ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview_sf1' && $error !== ''));
$sf1ImportDestination = $sf1SelectedClass
    ? $sf1SelectedClass['grade_level'] . ' · ' . $sf1SelectedClass['section_name'] . ' · ' . ($sf1SelectedClass['school_year'] ?: 'School year not set')
    : '';
?>
<dialog class="sf1-class-dialog sf1-import-dialog" id="sf1-import-dialog" aria-labelledby="sf1-import-title"<?= $sf1AutoOpenImport ? ' data-sf1-auto-open' : '' ?>>
    <section class="dash-panel form-panel sf1-import-panel" id="sf1-import">
        <div class="sf1-import-dialog-scroll">
            <div class="sf1-import-dialog-heading">
                <div><p class="eyebrow">CLASS ROSTER</p><h2 id="sf1-import-title">Import SF1 school register</h2><p>Upload your completed School Form 1 workbook to review the learner list before saving.</p></div>
                <button class="sf1-dialog-close" type="button" data-sf1-close-dialog aria-label="Close SF1 import dialog">&times;</button>
            </div>
            <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'preview_sf1' && $error !== ''): ?><div class="sf1-import-error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <details class="sf1-import-data-details">
                <summary>What will be imported?</summary>
                <p>LRN, learner name, sex, birth date, age, birth place, mother tongue, IP or ethnic group, religion, address, parent and guardian details, contact number, remarks, grade level, and section from the School Form 1.</p>
            </details>
            <div class="sf1-privacy-note sf1-import-privacy-note"><span aria-hidden="true">&#128274;</span> Learner information is personal data. Share and use it only for authorized school purposes.</div>
            <form method="post" enctype="multipart/form-data" class="tool-form sf1-import-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="preview_sf1"><input type="hidden" name="class_id" value="<?= (int)($sf1SelectedClass['id'] ?? 0) ?>">
                <div class="sf1-upload-field">
                    <div class="sf1-upload-title"><span class="sf1-detail-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4v13H6z"></path><path d="M14 3.5v4h4M9 12h6M9 16h6"></path></svg></span><label for="sf1-workbook">SF1 workbook (.xlsx)</label></div>
                    <label class="sf1-upload-zone" data-sf1-dropzone for="sf1-workbook">
                        <input class="sf1-file-input" type="file" name="sf1_file" id="sf1-workbook" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required data-sf1-file-input aria-describedby="sf1-file-help sf1-file-meta">
                        <span class="sf1-upload-cloud" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V4m0 0L8 8m4-4 4 4"></path><path d="M5 14v5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5"></path></svg></span>
                        <span class="sf1-upload-instructions">Drag and drop your completed SF1 workbook here</span><span class="sf1-upload-choice">or <span class="sf1-browse-link">browse to select a file</span></span><span class="sf1-upload-filename" data-sf1-file-name>No file selected</span><small id="sf1-file-meta">Accepted format: Excel workbook (.xlsx)</small>
                    </label>
                    <p class="sf1-workbook-note" id="sf1-file-help">Use the School Form 1 worksheet. The importer reads learner rows 10-27.</p>
                </div>
                <?php if ($sf1SelectedClass): ?>
                    <div class="sf1-import-destination"><span>Importing into</span><b><?= e($sf1SelectedClass['class_name']) ?></b><small><?= e($sf1ImportDestination) ?></small></div>
                    <input type="hidden" name="grade_level" value="<?= e((string)$sf1SelectedClass['grade_level']) ?>"><input type="hidden" name="section" value="<?= e((string)$sf1SelectedClass['section_name']) ?>">
                <?php else: ?>
                    <div class="form-row sf1-detail-row"><label class="sf1-detail-field"><span><b>Grade level</b> <small>(Enter the grade level in SF1.)</small></span><input name="grade_level" maxlength="40" placeholder="e.g. Grade 8"></label><label class="sf1-detail-field"><span><b>Section</b> <small>(Optional)</small></span><input name="section" maxlength="80" placeholder="e.g. Sampaguita"></label></div>
                <?php endif; ?>
                <div class="sf1-import-dialog-actions"><button class="button button-quiet" type="button" data-sf1-close-dialog>Cancel</button><button class="button button-primary sf1-preview-button" type="submit"><span class="sf1-preview-arrow" aria-hidden="true">&#8594;</span>Review learner list</button></div>
            </form>
        </div>
    </section>
</dialog>
