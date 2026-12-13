<?php
$schoolWorkDocumentReady = school_work_document_schema_ready($pdo);
$schoolWorkDocumentInbox = $schoolWorkDocumentReady ? school_work_document_inbox($pdo, $user) : [];
?>
<section class="research-workspace school-work-document-inbox" data-school-work-document-inbox>
    <?php if ($notice ?? null): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error ?? ''): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$schoolWorkDocumentReady): ?>
        <section class="dash-panel research-setup-card"><span class="research-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/></svg></span><div><p class="eyebrow">ONE-TIME SETUP</p><h2>Document submissions are ready to enable</h2><p>Apply <code>database/migrate_teacher_school_work_documents.sql</code> to create the routed document inbox.</p></div></section>
    <?php else: ?>
        <div class="research-review-intro"><div><p class="eyebrow">SCHOOL WORK</p><h2>Teacher document submissions</h2><p>Read the school documents teachers at your school send directly to your account, then mark each one as reviewed.</p></div><span class="research-review-count"><b><?= count(array_filter($schoolWorkDocumentInbox, static fn(array $item): bool => $item['status'] === 'submitted')) ?></b><small>awaiting review</small></span></div>
        <section class="dash-panel research-list-panel" id="school-work-document-inbox-list" aria-labelledby="school-work-document-inbox-title">
            <div class="research-panel-heading"><div><p class="eyebrow">YOUR INBOX</p><h2 id="school-work-document-inbox-title">Submitted documents</h2><p>Open a document to read its purpose, context, and complete editable draft.</p></div><span class="panel-count"><?= count($schoolWorkDocumentInbox) ?> total</span></div>
            <?php if (!$schoolWorkDocumentInbox): ?>
                <div class="research-empty"><span class="research-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><path d="M8 8h4"/></svg></span><div><b>Your document inbox is clear</b><p>New submissions addressed to you will appear here.</p></div></div>
            <?php else: ?>
                <div class="school-work-document-list">
                    <?php foreach ($schoolWorkDocumentInbox as $submission): ?>
                        <article class="school-work-document-row school-work-document-inbox-row">
                            <span class="research-document-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
                            <div class="school-work-document-copy">
                                <div class="research-row-top"><span class="research-type-pill"><?= e($submission['document_type']) ?></span><span class="school-work-document-status<?= $submission['status'] === 'reviewed' ? ' is-reviewed' : '' ?>"><?= $submission['status'] === 'reviewed' ? 'Reviewed' : 'New submission' ?></span></div>
                                <h3><?= e($submission['title']) ?></h3>
                                <p>From <?= e($submission['teacher_name']) ?> · <?= e(date('M j, Y g:i A', strtotime((string)$submission['created_at']))) ?></p>
                                <details class="school-work-document-details"><summary>Open document</summary>
                                    <div class="school-work-document-context"><b>Purpose and context</b><p><?= nl2br(e((string)$submission['purpose_context'])) ?></p></div>
                                    <?php if (trim((string)$submission['details_text']) !== ''): ?><div class="school-work-document-context"><b>Details provided</b><p><?= nl2br(e((string)$submission['details_text'])) ?></p></div><?php endif; ?>
                                    <pre class="school-work-document-body"><?= e((string)$submission['document_body']) ?></pre>
                                </details>
                                <?php if ($submission['status'] === 'submitted'): ?><form method="post" class="school-work-document-review-form"><?= csrf_field() ?><input type="hidden" name="action" value="mark_school_work_document_reviewed"><input type="hidden" name="document_id" value="<?= (int)$submission['id'] ?>"><button class="button button-quiet" type="submit">Mark as reviewed</button></form><?php else: ?><small class="school-work-document-reviewed-at">Reviewed <?= e(date('M j, Y g:i A', strtotime((string)$submission['reviewed_at']))) ?></small><?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>
