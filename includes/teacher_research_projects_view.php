<?php
require_once __DIR__ . '/teacher_research_projects.php';
$researchReady = teacher_research_schema_ready($pdo);
$researchReviewWorkflowReady = $researchReady && teacher_research_review_workflow_ready($pdo);
$researchNotice = flash('notice');
$researchProposals = $researchReady ? teacher_research_list_proposals($pdo, $user) : [];
$researchIdentity = teacher_research_identity($pdo, $user);
$researchTemplates = teacher_research_template_definitions();
$researchTemplateJson = json_encode($researchTemplates, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$researchProposalCounts = ['coordinator_review' => 0, 'submitted' => 0, 'endorsed' => 0];
foreach ($researchProposals as $researchProposal) {
    $proposalStatus = (string)$researchProposal['status'];
    if (isset($researchProposalCounts[$proposalStatus])) $researchProposalCounts[$proposalStatus]++;
}
?>
<section class="research-workspace research-proposal-workspace" data-research-workspace data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>" data-template-definitions="<?= e($researchTemplateJson ?: '{}') ?>" data-tab="<?= e(current_tab_id()) ?>">
    <?php if ($researchNotice): ?><div class="portal-flash" role="status"><?= e($researchNotice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($researchReady && !$researchReviewWorkflowReady): ?><div class="research-form-hint research-identity-hint">Coordinator-first submission is ready after applying <code>database/migrate_teacher_research_review_workflow.sql</code>. Drafts can still be edited and saved.</div><?php endif; ?>
    <?php if (!$researchReady): ?>
        <section class="dash-panel research-setup-card">
            <span class="research-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
            <div><p class="eyebrow">DATABASE SETUP</p><h2>Proposal templates are ready to enable</h2><p>Apply <code>database/migrate_teacher_research_projects.sql</code>, <code>database/migrate_teacher_research_template_ai.sql</code>, and <code>database/migrate_teacher_research_review_workflow.sql</code>. Proposal files remain in the protected <code>private/research_documents</code> folder.</p></div>
        </section>
    <?php else: ?>
        <div class="research-workspace-top">
            <div><h2>Turn your idea into a proposal</h2><p>Choose a template, describe your idea, and let your selected AI model prepare a proposal you can preview, edit, and print.</p></div>
        </div>
        <fieldset class="teacher-ai-picker" data-ai-model-picker><legend>Choose AI provider and model</legend><label>Provider<select data-ai-picker-provider disabled><option>Loading connections…</option></select></label><label>Model<select data-ai-picker-model disabled><option>Loading models…</option></select></label><p data-ai-picker-status role="status" aria-live="polite">Loading your connected providers.</p><a class="teacher-ai-picker-manage" href="<?= e(tab_url('account_settings.php?section=ai')) ?>">Manage AI connections ↗</a></fieldset>
        <?php if ($researchIdentity['school_id'] === '' && $researchIdentity['school_name'] === ''): ?><div class="research-form-hint research-identity-hint">Your school identity is not set. Drafts can be saved, but proposals cannot be routed for coordinator review until your account has a school name or ID.</div><?php endif; ?>

        <section class="research-template-picker" aria-labelledby="research-template-title">
            <div class="research-panel-heading"><div><p class="eyebrow">START WITH A TEMPLATE</p><h2 id="research-template-title">What are you preparing?</h2><p>Each workspace follows its own template and section order.</p></div></div>
            <div class="research-template-cards">
                <?php foreach ($researchTemplates as $templateType => $template): ?>
                    <article class="research-template-card template-<?= e($templateType) ?>">
                        <span class="research-template-mark" aria-hidden="true">✦</span>
                        <p class="research-template-count"><?= count($template['sections']) ?> guided sections</p>
                        <h3><?= e($template['label']) ?></h3>
                        <p><?= e($template['description']) ?></p>
                        <div class="research-template-card-actions"><button class="button <?= $templateType === 'basic_research' ? 'button-primary' : 'button-quiet' ?>" type="button" data-open-template-form data-template-type="<?= e($templateType) ?>">Create proposal <span aria-hidden="true">&#8594;</span></button><button class="button button-quiet research-example-button" type="button" data-open-template-example data-template-type="<?= e($templateType) ?>">Try example</button></div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="research-stat-grid" aria-label="Proposal summary">
            <article class="research-stat-card"><span class="research-stat-icon research-stat-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span><div><small>My proposals</small><strong><?= count($researchProposals) ?></strong></div></article>
            <article class="research-stat-card"><span class="research-stat-icon research-stat-amber" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><div><small>In review</small><strong><?= $researchProposalCounts['coordinator_review'] + $researchProposalCounts['submitted'] ?></strong></div></article>
            <article class="research-stat-card"><span class="research-stat-icon research-stat-purple" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/><path d="M21 12a9 9 0 1 1-2.6-6.4"/></svg></span><div><small>Approved by school head</small><strong><?= $researchProposalCounts['endorsed'] ?></strong></div></article>
        </div>

        <section class="dash-panel research-list-panel" aria-labelledby="research-list-title">
            <div class="research-panel-heading"><div><p class="eyebrow">DRAFTS &amp; SUBMISSIONS</p><h2 id="research-list-title">Your proposals</h2><p>After you submit, the subject coordinator reviews it first. If approved, it moves to the school head for approval.</p></div><span class="panel-count"><?= count($researchProposals) ?> total</span></div>
            <?php if (!$researchProposals): ?>
                <div class="research-empty"><span class="research-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/></svg></span><div><b>Your proposal workspace starts here</b><p>Choose Basic Research, Action Research, or Project Innovation to open its guided editor.</p></div></div>
            <?php else: ?>
                <div class="research-proposal-list">
                    <?php foreach ($researchProposals as $proposal):
                        $proposalDetail = teacher_research_get_proposal($pdo, $user, (int)$proposal['id']);
                        if (!$proposalDetail) continue;
                        $templateType = (string)$proposalDetail['template_type'];
                        $templateLabel = teacher_research_template_label($templateType);
                        $proposalPayload = [];
                        foreach (['id','proposal_type','template_type','template_content','title','summary','problem_statement','objectives','research_type','research_theme','methodology','project_priority','work_plan','budget_amount','funding_source'] as $payloadKey) $proposalPayload[$payloadKey] = $proposalDetail[$payloadKey] ?? null;
                        $payloadJson = json_encode($proposalPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                    ?>
                        <article class="research-proposal-row">
                            <span class="research-proposal-icon <?= $templateType === 'project_innovation' ? 'is-project' : '' ?>" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
                            <div class="research-proposal-main"><div class="research-row-top"><span class="research-type-pill"><?= e($templateLabel) ?></span><span class="research-status-badge status-<?= e($proposal['status']) ?>"><?= e(teacher_research_status_label((string)$proposal['status'])) ?></span></div><h3><?= e($proposal['title']) ?></h3><p><?= e($proposal['summary'] !== '' ? mb_strimwidth((string)$proposal['summary'], 0, 180, '…', 'UTF-8') : 'Add a short overview to explain the proposed work.') ?></p><div class="research-proposal-meta"><span>Updated <?= e(date('M j, Y', strtotime((string)$proposal['updated_at']))) ?></span><span><?= (int)$proposal['attachment_count'] ?> attachment<?= (int)$proposal['attachment_count'] === 1 ? '' : 's' ?></span><?php if ((int)$proposal['version_number'] > 0): ?><span>Version <?= (int)$proposal['version_number'] ?></span><?php endif; ?></div></div>
                            <button class="button button-quiet research-open-button" type="button" data-open-detail="proposal-detail-<?= (int)$proposal['id'] ?>">Open <span aria-hidden="true">&#8599;</span></button>
                        </article>
                        <dialog class="research-dialog research-detail-dialog" id="proposal-detail-<?= (int)$proposal['id'] ?>" aria-labelledby="proposal-detail-title-<?= (int)$proposal['id'] ?>">
                            <div class="research-dialog-head"><div><span class="research-type-pill"><?= e($templateLabel) ?></span><h2 id="proposal-detail-title-<?= (int)$proposal['id'] ?>"><?= e($proposal['title']) ?></h2><span class="research-status-badge status-<?= e($proposal['status']) ?>"><?= e(teacher_research_status_label((string)$proposal['status'])) ?></span></div><button class="research-dialog-close" type="button" data-close-dialog aria-label="Close">&times;</button></div>
                            <div class="research-detail-grid">
                                <div class="research-detail-main research-template-detail">
                                    <?php foreach ($researchTemplates[$templateType]['sections'] as $section): $sectionValues = $proposalDetail['template_content']['sections'][$section['id']] ?? []; ?>
                                        <section><h3><?= e($section['title']) ?></h3>
                                            <?php foreach ($section['fields'] ?? [] as $field): $value = trim((string)($sectionValues[$field['id']] ?? '')); if ($value !== ''): ?><p><b><?= e($field['label']) ?></b><br><?= nl2br(e($value)) ?></p><?php endif; endforeach; ?>
                                            <?php if (isset($section['table'])): $rows = $sectionValues['rows'] ?? []; if ($rows): ?><div class="research-table-scroll"><table><thead><tr><?php foreach ($section['table']['columns'] as $column): ?><th><?= e($column['label']) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($section['table']['columns'] as $column): ?><td><?= nl2br(e((string)($row[$column['id']] ?? ''))) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="research-muted">No rows added yet.</p><?php endif; endif; ?>
                                        </section>
                                    <?php endforeach; ?>
                                    <?php if ($templateType === 'project_innovation'): ?><section class="research-regional-checklist"><h3>Region VIII submission reminders</h3><ul><li>Attach the Anti-Plagiarism Declaration (Annex B).</li><li>Attach the Absence of Conflict of Interest Declaration (Annex C).</li><li>Route through the Schools Division Office’s designated Secretariat before Innovation Review Committee evaluation.</li><li>Endorsement requires the memorandum’s minimum 75% rating and prescribed requirements; authorized reviewers make that decision.</li></ul></section><?php endif; ?>
                                    <?php if ($proposalDetail['review_comment']): ?><aside class="research-review-note"><b><?= ($proposalDetail['status'] === 'returned' && ($proposalDetail['reviewed_by'] ?? null)) ? 'Review note from ' . (($proposalDetail['reviewer_role'] ?? '') === 'subject_coordinator' ? 'subject coordinator' : 'school head') : 'Latest review note' ?></b><p><?= nl2br(e((string)$proposalDetail['review_comment'])) ?></p></aside><?php endif; ?>
                                    <section class="research-detail-files"><div class="research-detail-section-head"><div><h3>Attachments</h3><p>Files remain private to your proposal and authorized school reviewers.</p></div></div>
                                        <?php if (!$proposalDetail['files']): ?><p class="research-muted">No proposal attachments yet.</p><?php else: ?><ul><?php foreach ($proposalDetail['files'] as $proposalFile): ?><li><span><b><?= e($proposalFile['title']) ?></b><small><?= e($proposalFile['original_filename']) ?> · <?= e(teacher_research_format_size((int)$proposalFile['file_size'])) ?></small></span><a class="button button-quiet" href="<?= e(tab_url('teacher_research_file.php?document=' . (int)$proposalFile['id'])) ?>">Download</a></li><?php endforeach; ?></ul><?php endif; ?>
                                    </section>
                                    <?php if (in_array((string)$proposal['status'], ['draft','returned'], true)): ?><form class="research-attachment-form" method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="attach_teacher_research_files"><input type="hidden" name="proposal_id" value="<?= (int)$proposal['id'] ?>"><label>Add attachments<input type="file" name="attachments[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png"><small>PDF, Word, Excel, PowerPoint, JPG, or PNG · up to 12 MB each · five at a time</small></label><button class="button button-quiet" type="submit">Upload files</button></form><?php endif; ?>
                                    <section class="research-history"><h3>Activity</h3><ol><?php foreach ($proposalDetail['events'] as $event): ?><li><span class="research-history-dot"></span><div><b><?= e(teacher_research_event_label((string)$event['event_type'])) ?></b><small><?= e($event['actor_name'] ?: 'System') ?> · <?= e(date('M j, Y g:i A', strtotime((string)$event['created_at']))) ?></small><?php if ($event['comment']): ?><p><?= nl2br(e((string)$event['comment'])) ?></p><?php endif; ?></div></li><?php endforeach; ?></ol></section>
                                </div>
                                <aside class="research-detail-side"><p class="eyebrow">NEXT STEP</p><a class="button button-primary" target="_blank" rel="opener" data-preserve-tab-context href="<?= e(tab_url('teacher_research_proposal_export.php?proposal=' . (int)$proposal['id'] . '&print=1')) ?>">Print proposal</a><a class="button button-quiet" href="<?= e(tab_url('teacher_research_proposal_export.php?proposal=' . (int)$proposal['id'])) ?>">Download editable review copy</a><?php if (in_array((string)$proposal['status'], ['draft','returned'], true)): ?><p>Review every section, attach supporting files, then submit it to your subject coordinator. If approved, it goes to the school head.</p><button type="button" class="button button-primary" data-edit-template-proposal="<?= e($payloadJson ?: '{}') ?>">Continue editing</button><form method="post" class="research-side-action" data-confirm="Submit this proposal to the subject coordinator for review? If approved, it will go to the school head."><?= csrf_field() ?><input type="hidden" name="action" value="submit_teacher_research_proposal"><input type="hidden" name="proposal_id" value="<?= (int)$proposal['id'] ?>"><button class="button button-quiet" type="submit">Submit for review</button></form><form method="post" class="research-side-action" data-confirm="Delete this draft and its attached files? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="action" value="delete_teacher_research_proposal"><input type="hidden" name="proposal_id" value="<?= (int)$proposal['id'] ?>"><input type="hidden" name="confirm_delete" value="1"><button class="research-text-button" type="submit">Delete draft</button></form><?php elseif ($proposal['status'] === 'coordinator_review'): ?><p>Your subject coordinator is reviewing this version. You’ll see a decision and any note here.</p><?php elseif ($proposal['status'] === 'submitted'): ?><p>The subject coordinator approved this proposal. It is now waiting for the school head’s approval.</p><?php elseif ($proposal['status'] === 'endorsed'): ?><p>The school head approved this proposal. Follow the official SDO call and funding process for any division or regional submission.</p><form method="post" class="research-progress-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_teacher_research_progress"><input type="hidden" name="proposal_id" value="<?= (int)$proposal['id'] ?>"><input type="hidden" name="next_status" value="in_progress"><label>Progress note <span class="optional">Optional</span><textarea name="comment" rows="3" maxlength="4000" placeholder="Add a short implementation note"></textarea></label><button class="button button-primary" type="submit">Start implementation</button></form><?php elseif ($proposal['status'] === 'in_progress'): ?><p>Record the work as complete when planned activities and deliverables are finished.</p><form method="post" class="research-progress-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_teacher_research_progress"><input type="hidden" name="proposal_id" value="<?= (int)$proposal['id'] ?>"><input type="hidden" name="next_status" value="completed"><label>Completion note <span class="optional">Optional</span><textarea name="comment" rows="3" maxlength="4000" placeholder="Summarize completed outputs"></textarea></label><button class="button button-primary" type="submit">Mark completed</button></form><?php else: ?><p>This proposal is closed. Start a new draft if you want to develop a new submission.</p><?php endif; ?></aside>
                            </div>
                        </dialog>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>

<?php if ($researchReady): ?>
<dialog class="research-dialog research-form-dialog research-editor-dialog" data-proposal-dialog aria-labelledby="proposal-form-title">
    <form method="post" class="research-modal-form" data-proposal-form>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_teacher_research_proposal">
        <input type="hidden" name="proposal_id" value="">
        <input type="hidden" name="proposal_type" value="research">
        <input type="hidden" name="template_type" value="basic_research">
        <input type="hidden" name="summary" value=""><input type="hidden" name="problem_statement" value=""><input type="hidden" name="objectives" value="">
        <input type="hidden" name="research_type" value="basic"><input type="hidden" name="research_theme" value=""><input type="hidden" name="methodology" value=""><input type="hidden" name="project_priority" value=""><input type="hidden" name="work_plan" value=""><input type="hidden" name="budget_amount" value=""><input type="hidden" name="funding_source" value="">
        <textarea name="template_content_json" data-template-content-json hidden></textarea>
        <div class="research-dialog-head research-editor-head"><div><p class="eyebrow" data-editor-kicker>GUIDED PROPOSAL WORKSPACE</p><h2 id="proposal-form-title">New proposal</h2><p data-editor-description>Complete the sections in order. You can save at any time and continue later.</p></div><button class="research-dialog-close" type="button" data-close-dialog aria-label="Close">&times;</button></div>
        <div class="research-editor-title"><label>Working title<input name="title" required maxlength="180" placeholder="Give your proposal a clear, specific title"></label><span class="research-save-state" data-save-status role="status" aria-live="polite">Draft not saved yet</span></div>
        <ol class="research-creation-steps" aria-label="Proposal workflow"><li data-proposal-step="prompt">1. Describe your idea</li><li data-proposal-step="preview">2. Preview proposal</li><li data-proposal-step="edit">3. Edit sections</li></ol>
        <section class="research-brief-panel" data-proposal-brief-panel>
            <label class="research-editor-field"><span class="research-editor-field-label">What proposal would you like to create?</span><textarea data-proposal-brief rows="7" maxlength="12000" placeholder="Describe the problem, your goal, and what you want to do. Include the grade level or beneficiaries, available time and resources, and any verified evidence or sources you want used."></textarea></label>
            <p class="research-brief-help">Write your idea once. Your selected model will organize it into the selected official template, including methods, timelines, costs, and references. Missing facts will be marked for you to complete.</p>
            <p class="research-brief-disclosure">Generating sends your brief to the selected AI provider. Use group descriptions instead of learner names, LRNs, or individual records. Review the generated proposal before submitting.</p>
            <div class="research-brief-actions"><button class="button button-primary" type="button" data-generate-proposal>Generate proposal with selected AI</button><button class="button button-quiet" type="button" data-proposal-show="edit">Write sections myself</button></div>
            <div class="research-ai-status research-generation-status" data-generate-status role="status" aria-live="polite"></div>
        </section>
        <div class="research-preview-actions" data-proposal-preview-actions><button class="button button-primary" type="button" data-proposal-show="edit">Edit sections</button><button class="button button-quiet" type="button" data-proposal-show="prompt">Adjust prompt</button></div>
        <aside class="research-example-notice" data-example-notice hidden><b>Synthetic example.</b> This brief contains no real school or learner data. Generate a proposal to try the preview, section editor, and print layout. Replace sample details with verified information before using it.</aside>
        <aside class="research-ai-info-panel"><div><b>Revise with selected AI</b><p>Clicking a section’s <b>Revise with selected AI</b> button sends proposal notes to your selected provider through the iSchool server. Proponent contact details are excluded. Do not include learner names, LRNs, individual scores, or sensitive participant information. Revisions save automatically; review generated text, evidence, and references before submission.</p></div><div class="research-ai-actions"><span class="research-ai-status" data-proposal-ai-status role="status" aria-live="polite"></span></div></aside>
        <div class="research-editor-grid">
            <nav class="research-section-nav" aria-label="Proposal sections" data-section-nav></nav>
            <div class="research-section-panel"><div class="research-section-content" data-section-content></div><div class="research-section-footer"><button type="button" class="button button-quiet" data-section-prev>Previous section</button><span data-section-position aria-live="polite"></span><button type="button" class="button button-quiet" data-section-next>Next section</button></div></div>
            <aside class="research-live-preview" aria-label="Live proposal preview"><div class="research-preview-top"><p class="eyebrow">LIVE PREVIEW</p><span data-preview-completion></span></div><h3 data-preview-title>Untitled proposal</h3><div data-live-preview-content></div></aside>
        </div>
        <div class="research-editor-footer"><span data-save-footer-status role="status" aria-live="polite">Changes and generated proposals save automatically.</span><div class="research-modal-actions"><button class="button button-quiet" type="button" data-close-dialog>Close</button><button class="button button-quiet" type="button" data-proposal-show="preview" data-preview-button>Preview</button><button class="button button-quiet" type="button" data-print-proposal>Print proposal</button><button class="button button-primary" type="button" data-manual-save>Save draft</button></div></div>
    </form>
</dialog>
<?php endif; ?>

<dialog class="research-confirm-dialog" data-confirm-dialog aria-labelledby="research-confirm-title"><div class="research-confirm-content"><span class="research-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 3.5 19h17L12 3Z"/><path d="M12 9v4m0 3h.01"/></svg></span><p class="eyebrow">PLEASE CONFIRM</p><h2 id="research-confirm-title">Continue with this proposal action?</h2><p data-confirm-message>This action will update your proposal.</p><div class="research-modal-actions"><button type="button" class="button button-quiet" data-confirm-cancel>Cancel</button><button type="button" class="button button-primary" data-confirm-submit>Continue</button></div></div></dialog>
