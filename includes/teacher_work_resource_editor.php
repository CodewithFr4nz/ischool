<?php
$workResourceEditorReady = teacher_work_resources_schema_ready($pdo);
$workResourceRows = [];
$workResourceVideo = null;
$workResourceFiles = [];
if ($workResourceEditorReady && $workResourceEditorId > 0) {
    foreach (teacher_work_resources_list($pdo, $workResourceEditorType, $workResourceEditorId, (int)$user['id']) as $resourceRow) {
        if ($resourceRow['resource_type'] === 'video') $workResourceVideo = $resourceRow;
        elseif ($resourceRow['resource_type'] === 'link') $workResourceRows[] = ['title' => (string)$resourceRow['title'], 'url' => (string)$resourceRow['resource_url']];
        elseif ($resourceRow['resource_type'] === 'file') $workResourceFiles[] = $resourceRow;
    }
}
$workResourcePostAction = $workResourceEditorType === 'task' ? 'save_teacher_task' : 'save_assessment_builder';
$workResourcePostFailed = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') === $workResourcePostAction && trim((string)($error ?? '')) !== '';
if ($workResourcePostFailed) {
    $postedRows = is_array($_POST['resources'] ?? null) ? $_POST['resources'] : [];
    $workResourceRows = [];
    foreach ($postedRows as $postedRow) if (is_array($postedRow)) $workResourceRows[] = ['title' => (string)($postedRow['title'] ?? ''), 'url' => (string)($postedRow['url'] ?? '')];
    if (!$workResourceRows) $workResourceRows[] = ['title' => '', 'url' => ''];
}
if (!$workResourceRows) $workResourceRows[] = ['title' => '', 'url' => ''];
$workResourceVideoToken = $workResourcePostFailed ? (string)($_POST['video_upload_token'] ?? '') : '';
$workResourceRemoveVideo = $workResourcePostFailed && (int)($_POST['remove_video'] ?? 0) === 1;
$workResourceRemoveFileIds = $workResourcePostFailed && is_array($_POST['remove_resource_ids'] ?? null) ? array_map('intval', $_POST['remove_resource_ids']) : [];
?>
<section class="teacher-work-resource-editor" data-teacher-work-resource-editor
    data-work-type="<?= e($workResourceEditorType) ?>"
    data-work-id="<?= (int)$workResourceEditorId ?>"
    data-upload-api="<?= e(tab_url('teacher_work_video_upload.php')) ?>"
    data-max-bytes="<?= teacher_work_video_max_bytes() ?>">
    <div class="teacher-work-resource-heading"><div><b>Learning resources</b><p>Add videos, files, or web links learners can open with this work.</p></div></div>
    <?php if (!$workResourceEditorReady): ?>
        <p class="inline-hint">Apply <code>database/migrate_teacher_work_resources.sql</code> to enable video uploads and links.</p>
    <?php else: ?>
        <div class="teacher-work-resource-links" data-resource-links>
            <?php foreach ($workResourceRows as $index => $row): ?>
                <div class="teacher-work-resource-link-row" data-resource-link-row>
                    <label>Link title<input name="resources[<?= (int)$index ?>][title]" maxlength="160" value="<?= e($row['title']) ?>" placeholder="e.g. Watch the lesson video"></label>
                    <label>HTTPS link<input type="url" name="resources[<?= (int)$index ?>][url]" maxlength="2048" value="<?= e($row['url']) ?>" placeholder="https://..."></label>
                    <button type="button" class="button button-quiet" data-resource-remove-link aria-label="Remove link">Remove</button>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="button button-quiet teacher-work-resource-add-link" data-resource-add-link>Add a link</button>
        <template data-resource-link-template>
            <div class="teacher-work-resource-link-row" data-resource-link-row>
                <label>Link title<input maxlength="160" placeholder="e.g. Watch the lesson video"></label>
                <label>HTTPS link<input type="url" maxlength="2048" placeholder="https://..."></label>
                <button type="button" class="button button-quiet" data-resource-remove-link aria-label="Remove link">Remove</button>
            </div>
        </template>
        <div class="teacher-work-attachment-section">
            <div class="teacher-work-attachment-heading"><b>Attach files</b><span>PowerPoint, Word, PDF, or images · up to <?= e(number_format(teacher_work_attachment_max_bytes() / 1048576, 0)) ?> MB each · <?= e(number_format(teacher_work_attachment_total_max_bytes() / 1048576, 0)) ?> MB total · 5 files max</span></div>
            <?php if (!teacher_work_attachments_schema_ready($pdo)): ?>
                <p class="inline-hint">Apply <code>database/migrate_teacher_work_attachments.sql</code> to enable PowerPoint, Word, PDF, and image attachments.</p>
            <?php else: ?>
                <?php if ($workResourceFiles): ?><div class="teacher-work-current-files">
                    <?php foreach ($workResourceFiles as $resourceFile): $resourceFileId = (int)$resourceFile['id']; ?>
                        <div class="teacher-work-current-file"><div><b><?= e((string)$resourceFile['original_filename']) ?></b><span><?= e(number_format((int)$resourceFile['file_size'] / 1048576, 1)) ?> MB</span></div><label><input type="checkbox" name="remove_resource_ids[]" value="<?= $resourceFileId ?>"<?= in_array($resourceFileId, $workResourceRemoveFileIds, true) ? ' checked' : '' ?>> Remove</label></div>
                    <?php endforeach; ?>
                </div><?php endif; ?>
                <label class="teacher-work-attachment-input">Choose files<input type="file" name="resource_files[]" multiple accept=".ppt,.pptx,.doc,.docx,.pdf,.png,.jpg,.jpeg,.gif,.webp"><small>Files are shared with learners after you save or publish this work. Images and PDFs can preview in the learner dashboard; Word and PowerPoint files can be downloaded.</small></label>
            <?php endif; ?>
        </div>
        <?php if ($workResourceVideo): ?>
            <div class="teacher-work-current-video">
                <div><b>Current video</b><span><?= e((string)$workResourceVideo['title']) ?> · <?= e((string)$workResourceVideo['original_filename']) ?> · <?= e(number_format((int)$workResourceVideo['file_size'] / 1048576, 1)) ?> MB</span></div>
                <a href="<?= e(tab_url('teacher_work_video.php?resource=' . (int)$workResourceVideo['id'])) ?>" target="_blank" rel="noopener noreferrer">Preview</a>
            </div>
            <label class="teacher-work-remove-video"><input type="checkbox" name="remove_video" value="1"<?= $workResourceRemoveVideo ? ' checked' : '' ?>> Remove current video when saving</label>
        <?php else: ?><input type="hidden" name="remove_video" value="0"><?php endif; ?>
        <input type="hidden" name="video_upload_token" value="<?= e($workResourceVideoToken) ?>" data-video-upload-token>
        <div class="teacher-work-video-upload" data-video-upload>
            <div class="teacher-work-video-upload-heading"><b>Upload a video</b><span>MP4 preferred, or WebM · up to <?= e(number_format(teacher_work_video_max_bytes() / 1073741824, 2)) ?> GB</span></div>
            <div class="teacher-work-video-upload-fields">
                <label>Video title<input type="text" maxlength="160" data-video-title placeholder="e.g. Introduction to ecosystems" value="<?= e($workResourceVideoToken !== '' ? (string)($_POST['video_title'] ?? '') : '') ?>"></label>
                <label>Select video file<input type="file" accept=".mp4,.webm,video/mp4,video/webm" data-video-file><small>MP4 with H.264 is recommended for broad device support. Large files transfer in chunks; if interrupted, start the upload again.</small></label>
            </div>
            <button type="button" class="button button-quiet" data-video-upload-button>Upload selected video</button>
            <progress max="100" value="0" data-video-progress hidden></progress>
            <p class="teacher-work-video-upload-status" data-video-status role="status" aria-live="polite"><?= $workResourceVideoToken !== '' ? 'Uploaded video is ready to attach. Save the work item to finish.' : 'Choose a file, then upload it. Save the work item after the upload completes.' ?></p>
        </div>
    <?php endif; ?>
</section>
