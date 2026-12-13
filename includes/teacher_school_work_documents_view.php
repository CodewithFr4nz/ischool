<?php
$schoolWorkDocumentReady = school_work_document_schema_ready($pdo);
$schoolWorkDocumentRecipients = $schoolWorkDocumentReady ? school_work_document_recipients($pdo, $user) : [];
$schoolWorkDocumentOutbox = $schoolWorkDocumentReady ? school_work_document_teacher_outbox($pdo, (int)$user['id']) : [];
$schoolWorkDocumentNotice = $notice ?? flash('notice');
?>
<section class="research-workspace school-work-document-page" data-research-workspace data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>">
    <?php if ($schoolWorkDocumentNotice): ?><div class="portal-flash" role="status"><?= e($schoolWorkDocumentNotice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <div class="research-workspace-top school-work-document-intro">
        <div><p class="eyebrow">SCHOOL WORK</p><h2>Send a school document</h2><p>Prepare a memorandum, report, meeting record, intervention plan, or other teaching document and send it to your subject coordinator or school head.</p></div>
        <?php if ($schoolWorkDocumentReady): ?><div class="research-primary-actions"><button type="button" class="button button-primary" data-open-document-authoring><span aria-hidden="true">+</span> Create and send a document</button></div><?php endif; ?>
    </div>

    <?php if (!$schoolWorkDocumentReady): ?>
        <section class="dash-panel research-setup-card"><span class="research-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/></svg></span><div><p class="eyebrow">ONE-TIME SETUP</p><h2>Document submissions are ready to enable</h2><p>Apply <code>database/migrate_teacher_school_work_documents.sql</code> to create the routed document inbox.</p></div></section>
    <?php elseif (!$schoolWorkDocumentRecipients): ?>
        <div class="research-form-hint">No active subject coordinator or school head is currently linked to your school. Ask the school head to check staff accounts and school identity.</div>
    <?php endif; ?>

    <?php if ($schoolWorkDocumentReady): ?>
        <section class="dash-panel research-list-panel school-work-document-outbox" aria-labelledby="school-work-document-outbox-title">
            <div class="research-panel-heading"><div><p class="eyebrow">SENT DOCUMENTS</p><h2 id="school-work-document-outbox-title">Your submissions</h2><p>Track which documents are waiting for review and which have been marked reviewed.</p></div><span class="panel-count"><?= count($schoolWorkDocumentOutbox) ?> sent</span></div>
            <?php if (!$schoolWorkDocumentOutbox): ?>
                <div class="research-empty"><span class="research-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><path d="M8 8h4"/></svg></span><div><b>No documents sent yet</b><p>Your sent documents and review status will appear here.</p></div></div>
            <?php else: ?>
                <div class="school-work-document-list">
                    <?php foreach ($schoolWorkDocumentOutbox as $submission): ?>
                        <article class="school-work-document-row">
                            <span class="research-document-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
                            <div class="school-work-document-copy"><div class="research-row-top"><span class="research-type-pill"><?= e($submission['document_type']) ?></span><span class="school-work-document-status<?= $submission['status'] === 'reviewed' ? ' is-reviewed' : '' ?>"><?= $submission['status'] === 'reviewed' ? 'Reviewed ' . date('M j', strtotime((string)$submission['reviewed_at'])) : 'Waiting for review' ?></span></div><h3><?= e($submission['title']) ?></h3><p>Sent to <?= e($submission['recipient_role'] === 'subject_coordinator' ? 'Subject Coordinator' : 'School Head') ?> <?= e($submission['recipient_name']) ?> · <?= e(date('M j, Y g:i A', strtotime((string)$submission['created_at']))) ?></p><details class="school-work-document-details"><summary>View sent document</summary><div class="school-work-document-context"><b>Purpose and context</b><p><?= nl2br(e((string)$submission['purpose_context'])) ?></p></div><?php if (trim((string)$submission['details_text']) !== ''): ?><div class="school-work-document-context"><b>Details provided</b><p><?= nl2br(e((string)$submission['details_text'])) ?></p></div><?php endif; ?><pre class="school-work-document-body"><?= e((string)$submission['document_body']) ?></pre></details></div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>

<?php if ($schoolWorkDocumentReady): ?>
<dialog class="research-dialog research-form-dialog" data-document-authoring-dialog aria-labelledby="document-authoring-title">
    <form method="post" class="research-modal-form document-authoring-form" data-confirm="Send this document to the selected school reviewer? Review the title and full draft first.">
        <?= csrf_field() ?><input type="hidden" name="action" value="send_teacher_school_work_document">
        <div class="research-dialog-head"><div><p class="eyebrow">SCHOOL WORK &middot; DOCUMENT SUBMISSION</p><h2 id="document-authoring-title">Create and send a document</h2><p>Review the completed draft before sending it directly to your school reviewer.</p></div><button class="research-dialog-close" type="button" data-close-dialog aria-label="Close">&times;</button></div>
        <div class="research-form-grid">
            <label>Document type<select name="document_type" data-generated-document-type required><?php foreach (school_work_document_types() as $documentType): ?><option><?= e($documentType) ?></option><?php endforeach; ?></select></label>
            <label>Working title<input name="title" data-generated-document-title required maxlength="180" placeholder="Enter a clear document title"></label>
            <label class="research-wide">Send to<select name="recipient_user_id" data-school-work-document-recipient required <?= !$schoolWorkDocumentRecipients ? 'disabled' : '' ?>><option value="">Choose a subject coordinator or school head</option><?php foreach ($schoolWorkDocumentRecipients as $recipient): $roleLabel = $recipient['role'] === 'subject_coordinator' ? 'Subject Coordinator' : 'School Head'; $subjectLabel = $recipient['subjects'] ? ' · ' . implode(', ', $recipient['subjects']) : ''; ?><option value="<?= (int)$recipient['id'] ?>"><?= e($roleLabel . ' · ' . $recipient['full_name'] . $subjectLabel) ?></option><?php endforeach; ?></select><?php if (!$schoolWorkDocumentRecipients): ?><small>There are no active coordinators or school heads linked to your school yet.</small><?php endif; ?></label>
            <label class="research-wide">Purpose and context<textarea name="purpose_context" data-generated-document-context rows="3" maxlength="3000" placeholder="What is this document for? Add verified facts and the intended audience."></textarea></label>
            <label class="research-wide">Details to include<textarea name="details_text" data-generated-document-notes rows="4" maxlength="6000" placeholder="Add dates, actions, decisions, evidence, or other facts the draft must use. Avoid learner names and sensitive information."></textarea></label>
            <label class="research-wide">Editable document draft<textarea name="document_body" data-generated-document-output rows="12" maxlength="16000" required placeholder="Write the document here, or use Draft with selected AI. Review every detail before sending."></textarea></label>
        </div>
        <fieldset class="teacher-ai-picker" data-ai-model-picker><legend>Choose AI provider and model</legend><label>Provider<select data-ai-picker-provider disabled><option>Loading connections…</option></select></label><label>Model<select data-ai-picker-model disabled><option>Loading models…</option></select></label><p data-ai-picker-status role="status" aria-live="polite">Loading your connected providers.</p><a class="teacher-ai-picker-manage" href="<?= e(tab_url('account_settings.php?section=ai')) ?>">Manage AI connections ↗</a></fieldset>
        <div class="document-authoring-notice">AI drafts are working drafts, not approved policies, official DepEd forms, or verified records. Check all facts and replace placeholders before sending.</div>
        <div class="research-ai-draft-tools document-authoring-actions school-work-document-actions">
            <button class="button button-primary" type="button" data-generate-school-document>Draft with selected AI</button>
            <button class="button button-quiet" type="button" data-download-school-document disabled>Download editable RTF</button>
            <button class="button button-quiet" type="button" data-print-school-document disabled>Print / Save as PDF</button>
            <button class="button button-primary" type="submit" data-send-school-document disabled>Send to reviewer</button>
            <span class="research-ai-draft-status" data-school-document-status role="status" aria-live="polite"></span>
        </div>
        <article class="document-authoring-preview" data-generated-document-preview hidden><h1 data-generated-document-preview-title></h1><pre data-generated-document-preview-body></pre></article>
    </form>
</dialog>
<?php endif; ?>

<dialog class="research-confirm-dialog" data-confirm-dialog aria-labelledby="research-confirm-title"><div class="research-confirm-content"><span class="research-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 3.5 19h17L12 3Z"/><path d="M12 9v4m0 3h.01"/></svg></span><p class="eyebrow">PLEASE CONFIRM</p><h2 id="research-confirm-title">Send this document?</h2><p data-confirm-message>Review the document before sending it to your school reviewer.</p><div class="research-modal-actions"><button type="button" class="button button-quiet" data-confirm-cancel>Cancel</button><button type="button" class="button button-primary" data-confirm-submit>Continue</button></div></div></dialog>
