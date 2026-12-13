<?php
require_once __DIR__ . '/teacher_research_projects.php';
$researchReady = teacher_research_schema_ready($pdo);
$researchNotice = flash('notice');
$researchDocuments = $researchReady ? teacher_research_list_documents($pdo, $user) : [];
$researchClasses = teacher_research_teacher_classes($pdo, (int)$user['id']);
$researchClassLearners = teacher_research_teacher_class_learners($pdo, (int)$user['id']);
$researchRecipientSharingReady = teacher_research_document_recipients_ready($pdo);
$researchIdentity = teacher_research_identity($pdo, $user);
?>
<section class="research-workspace" data-research-workspace data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>">
    <?php if ($researchNotice): ?><div class="portal-flash" role="status"><?= e($researchNotice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$researchReady): ?>
        <section class="dash-panel research-setup-card">
            <span class="research-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
            <div><p class="eyebrow">ONE-TIME SETUP</p><h2>School documents are ready to add</h2><p>Apply <code>database/migrate_teacher_research_projects.sql</code> to enable the document library and secure uploads.</p></div>
        </section>
    <?php else: ?>
        <section class="dash-panel research-list-panel research-documents-card" aria-label="Learning resources">
            <div class="research-workspace-top">
                <div><h2>Share learning materials</h2><p>Upload lesson files, reading materials, and references, then share them directly with one of your classes.</p></div>
                <div class="research-primary-actions"><button type="button" class="button button-primary" data-open-document-form><span aria-hidden="true">+</span> Share learning material</button></div>
            </div>
            <div class="research-audience-note"><span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 4.5 6v5.3c0 4.7 3.2 7.8 7.5 9.7 4.3-1.9 7.5-5 7.5-9.7V6L12 3Z"/><path d="m9 12 2 2 4-4"/></svg></span><p><b>Choose a class to send a material to learners.</b> Every active student in that class can access it from the learner dashboard.</p></div>
            <section class="research-resource-library" aria-labelledby="research-documents-title">
            <div class="research-panel-heading"><div><p class="eyebrow">YOUR MATERIALS</p><h2 id="research-documents-title">Learning resource library</h2><p>Review the materials you’ve shared with learners or kept for staff use.</p></div><span class="panel-count"><?= count($researchDocuments) ?> total</span></div>
            <?php if (!$researchDocuments): ?>
                <div class="research-empty"><span class="research-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/></svg></span><div><b>No learning materials yet</b><p>Upload a file and choose one of your classes to make it available to learners.</p></div></div>
            <?php else: ?>
                <div class="research-document-list">
                    <?php foreach ($researchDocuments as $document):
                        $audienceLabel = $document['audience'] === 'class' ? 'Learner resource · ' . (string)$document['class_name'] : ($document['audience'] === 'staff' ? 'Staff shared' : 'Only me');
                    ?>
                        <article class="research-document-row">
                            <span class="research-document-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
                            <div class="research-document-main">
                                <div class="research-row-top"><span class="research-category-pill"><?= e($document['category']) ?></span><span class="research-audience-pill audience-<?= e($document['audience']) ?>"><?= e($audienceLabel) ?></span></div>
                                <h3><?= e($document['title']) ?></h3>
                                <p><?= e($document['original_filename']) ?> · <?= e(teacher_research_format_size((int)$document['file_size'])) ?> · <?= e(date('M j, Y', strtotime((string)$document['created_at']))) ?></p>
                                <?php if ($document['description']): ?><small><?= e($document['description']) ?></small><?php endif; ?>
                                <?php if ($document['owner_name'] !== $user['full_name']): ?><small class="research-shared-by">Shared by <?= e($document['owner_name']) ?></small><?php endif; ?>
                            </div>
                            <div class="research-document-actions">
                                <a class="button button-quiet" href="<?= e(tab_url('teacher_research_file.php?document=' . (int)$document['id'])) ?>">Download</a>
                                <?php if ((int)$document['owner_id'] === (int)$user['id']): ?>
                                    <form method="post" data-confirm="Remove this file from the school library? The stored file will be deleted."><?= csrf_field() ?><input type="hidden" name="action" value="delete_teacher_school_document"><input type="hidden" name="document_id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="confirm_delete" value="1"><button class="research-icon-button research-delete-button" type="submit" aria-label="Delete <?= e($document['title']) ?>" title="Delete document"><svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5"/></svg></button></form>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            </section>
        </section>
    <?php endif; ?>
</section>

<dialog class="research-dialog research-form-dialog" data-document-dialog aria-labelledby="document-form-title">
    <form method="post" enctype="multipart/form-data" class="research-modal-form" data-document-form>
        <?= csrf_field() ?><input type="hidden" name="action" value="upload_teacher_school_document">
        <div class="research-dialog-head"><div><p class="eyebrow">LEARNING RESOURCES</p><h2 id="document-form-title">Share a learning material</h2><p>Choose a class to publish this material to its learners.</p></div><button class="research-dialog-close" type="button" data-close-dialog aria-label="Close">&times;</button></div>
        <div class="research-form-grid">
            <label>Resource title<input name="title" required maxlength="180" placeholder="e.g. Reading intervention guide"></label>
            <label>Resource type<select name="category" required><option>Lesson notes</option><option>Worksheets and activities</option><option>Reading materials</option><option>Presentations</option><option>Reference materials</option><option>Other learning material</option></select></label>
            <label class="research-wide">Description <span class="optional">Optional</span><textarea name="description" rows="2" maxlength="1000" placeholder="Add a short note about this file"></textarea></label>
            <label>Share with<select name="recipient" data-document-recipient data-individual-sharing-enabled="<?= $researchRecipientSharingReady ? '1' : '0' ?>" required><option value="all" selected>All learners in the selected class</option><optgroup label="Students in selected class" data-document-learner-group></optgroup></select><input type="hidden" name="audience" value="class"><?php if (!$researchRecipientSharingReady): ?><small>Apply database/migrate_teacher_research_document_recipients.sql to enable sharing with one learner.</small><?php endif; ?></label>
            <label data-document-class-wrap>Class<select name="class_id" data-document-class required><option value="">Choose a class</option><?php foreach ($researchClasses as $class): ?><?php $classId = (int)$class['id']; $classLearnersJson = json_encode($researchClassLearners[$classId] ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?><option value="<?= $classId ?>" data-learners="<?= e($classLearnersJson !== false ? $classLearnersJson : '[]') ?>"><?= e('Grade ' . $class['grade_level'] . ' · ' . ($class['section_name'] ?: $class['class_name']) . ($class['school_year'] ? ' · ' . $class['school_year'] : '')) ?></option><?php endforeach; ?></select><?php if (!$researchClasses): ?><small>Set up a class roster to share materials with learners.</small><?php endif; ?></label>
            <label class="research-wide">Learning material file<input type="file" name="school_document" required accept=".pdf,.rtf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png"><small>PDF, Word, RTF, Excel, PowerPoint, JPG, or PNG · up to 12 MB</small></label>
        </div>
        <div class="research-modal-actions"><button class="button button-quiet" type="button" data-close-dialog>Cancel</button><button class="button button-primary" type="submit">Upload and share <span aria-hidden="true">&#8599;</span></button></div>
    </form>
</dialog>

<dialog class="research-confirm-dialog" data-confirm-dialog aria-labelledby="research-confirm-title"><div class="research-confirm-content"><span class="research-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 3.5 19h17L12 3Z"/><path d="M12 9v4m0 3h.01"/></svg></span><p class="eyebrow">PLEASE CONFIRM</p><h2 id="research-confirm-title">Continue with this action?</h2><p data-confirm-message>This action will update the document library.</p><div class="research-modal-actions"><button type="button" class="button button-quiet" data-confirm-cancel>Cancel</button><button type="button" class="button button-primary" data-confirm-submit>Continue</button></div></div></dialog>
