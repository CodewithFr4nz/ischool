<?php
require_once __DIR__ . '/teacher_research_projects.php';
$researchReady = teacher_research_review_workflow_ready($pdo);
$researchQueue = $researchReady ? teacher_research_list_proposals($pdo, $user) : [];
$researchNotice = flash('notice');
$schoolResearchIdentity = teacher_research_identity($pdo, $user);
$researchTemplates = teacher_research_template_definitions();
?>
<section class="research-workspace research-review-workspace">
    <?php if ($researchNotice): ?><div class="portal-flash" role="status"><?= e($researchNotice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$researchReady): ?>
        <section class="dash-panel research-setup-card"><span class="research-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span><div><p class="eyebrow">DATABASE SETUP</p><h2>Proposal approval is ready to enable</h2><p>Apply <code>database/migrate_teacher_research_projects.sql</code>, <code>database/migrate_teacher_research_template_ai.sql</code>, and <code>database/migrate_teacher_research_review_workflow.sql</code> to enable the coordinator-first queue.</p></div></section>
    <?php else: ?>
        <div class="research-review-intro"><div><p class="eyebrow">FINAL SCHOOL REVIEW</p><h2>Approve teacher proposals</h2><p>Coordinator-approved proposals arrive here for school-head approval. Record the school’s decision and return clear revision notes when needed.</p></div><span class="research-review-count"><b><?= count($researchQueue) ?></b><small>waiting for approval</small></span></div>
        <?php if ($schoolResearchIdentity['school_id'] === '' && $schoolResearchIdentity['school_name'] === ''): ?><div class="research-form-hint research-identity-hint">This account has no school identity. Add school details to your account so the review queue can match proposals to your school.</div><?php endif; ?>
        <section class="dash-panel research-list-panel" aria-labelledby="research-review-queue-title">
            <div class="research-panel-heading"><div><p class="eyebrow">REVIEW QUEUE</p><h2 id="research-review-queue-title">Submitted proposals</h2><p>Open a submission to review its complete template, attachments, and version history.</p></div><span class="panel-count"><?= count($researchQueue) ?> waiting</span></div>
            <?php if (!$researchQueue): ?><div class="research-empty"><span class="research-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/><path d="M21 12a9 9 0 1 1-2.6-6.4"/></svg></span><div><b>The review queue is clear</b><p>New teacher submissions for this school will appear here.</p></div></div>
            <?php else: ?><div class="research-proposal-list">
                <?php foreach ($researchQueue as $proposal):
                    $proposalDetail = teacher_research_get_proposal($pdo, $user, (int)$proposal['id']);
                    if (!$proposalDetail) continue;
                    $templateType = (string)$proposalDetail['template_type'];
                    $template = $researchTemplates[$templateType] ?? null;
                    $templateLabel = teacher_research_template_label($templateType);
                ?>
                    <article class="research-proposal-row">
                        <span class="research-proposal-icon <?= $templateType === 'project_innovation' ? 'is-project' : '' ?>" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
                        <div class="research-proposal-main"><div class="research-row-top"><span class="research-type-pill"><?= e($templateLabel) ?></span><span class="research-status-badge status-submitted">Coordinator approved · awaiting you</span></div><h3><?= e($proposal['title']) ?></h3><p><?= e(mb_strimwidth((string)$proposal['summary'], 0, 180, '…', 'UTF-8')) ?></p><div class="research-proposal-meta"><span>From <?= e($proposal['teacher_name']) ?></span><span>Submitted <?= e(date('M j, Y', strtotime((string)$proposal['submitted_at']))) ?></span><span>Version <?= (int)$proposal['version_number'] ?></span><span><?= (int)$proposal['attachment_count'] ?> attachment<?= (int)$proposal['attachment_count'] === 1 ? '' : 's' ?></span></div></div>
                        <button class="button button-primary research-open-button" type="button" data-open-detail="school-proposal-detail-<?= (int)$proposal['id'] ?>">Review <span aria-hidden="true">&#8599;</span></button>
                    </article>
                    <dialog class="research-dialog research-detail-dialog" id="school-proposal-detail-<?= (int)$proposal['id'] ?>" aria-labelledby="school-proposal-title-<?= (int)$proposal['id'] ?>">
                        <div class="research-dialog-head"><div><span class="research-type-pill"><?= e($templateLabel) ?></span><h2 id="school-proposal-title-<?= (int)$proposal['id'] ?>"><?= e($proposal['title']) ?></h2><p>Submitted by <?= e($proposal['teacher_name']) ?> · Version <?= (int)$proposal['version_number'] ?></p></div><button class="research-dialog-close" type="button" data-close-dialog aria-label="Close">&times;</button></div>
                        <div class="research-detail-grid">
                            <div class="research-detail-main research-template-detail">
                                <?php foreach (($template['sections'] ?? []) as $section): $sectionValues = $proposalDetail['template_content']['sections'][$section['id']] ?? []; ?>
                                    <section><h3><?= e($section['title']) ?></h3>
                                        <?php foreach ($section['fields'] ?? [] as $field): $value = trim((string)($sectionValues[$field['id']] ?? '')); if ($value !== ''): ?><p><b><?= e($field['label']) ?></b><br><?= nl2br(e($value)) ?></p><?php endif; endforeach; ?>
                                        <?php if (isset($section['table'])): $rows = $sectionValues['rows'] ?? []; if ($rows): ?><div class="research-table-scroll"><table><thead><tr><?php foreach ($section['table']['columns'] as $column): ?><th><?= e($column['label']) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($section['table']['columns'] as $column): ?><td><?= nl2br(e((string)($row[$column['id']] ?? ''))) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="research-muted">No rows added.</p><?php endif; endif; ?>
                                    </section>
                                <?php endforeach; ?>
                                <?php if ($templateType === 'project_innovation'): ?>
                                    <section class="research-regional-checklist"><h3>Region VIII submission reminders</h3><ul><li>Attach the Anti-Plagiarism Declaration (Annex B).</li><li>Attach the Absence of Conflict of Interest Declaration (Annex C).</li><li>Route through the Schools Division Office’s designated Secretariat before Innovation Review Committee evaluation.</li><li>Endorsement requires the memorandum’s minimum 75% rating and prescribed requirements; authorized reviewers make that decision.</li></ul></section>
                                <?php endif; ?>
                                <section class="research-detail-files"><h3>Supporting attachments</h3><?php if (!$proposalDetail['files']): ?><p class="research-muted">No attachments submitted.</p><?php else: ?><ul><?php foreach ($proposalDetail['files'] as $proposalFile): ?><li><span><b><?= e($proposalFile['title']) ?></b><small><?= e($proposalFile['original_filename']) ?> · <?= e(teacher_research_format_size((int)$proposalFile['file_size'])) ?></small></span><a class="button button-quiet" href="<?= e(tab_url('teacher_research_file.php?document=' . (int)$proposalFile['id'])) ?>">Download</a></li><?php endforeach; ?></ul><?php endif; ?></section>
                                <section class="research-history"><h3>Submission history</h3><ol><?php foreach ($proposalDetail['events'] as $event): ?><li><span class="research-history-dot"></span><div><b><?= e(teacher_research_event_label((string)$event['event_type'])) ?></b><small><?= e($event['actor_name'] ?: 'System') ?> · <?= e(date('M j, Y g:i A', strtotime((string)$event['created_at']))) ?></small><?php if ($event['comment']): ?><p><?= nl2br(e((string)$event['comment'])) ?></p><?php endif; ?></div></li><?php endforeach; ?></ol></section>
                            </div>
                            <aside class="research-detail-side"><p class="eyebrow">SCHOOL-HEAD DECISION</p><p>Approve this proposal at school level, or return it to the teacher with a revision note. Official division or regional review may still follow.</p><form method="post" class="research-review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_teacher_research_proposal"><input type="hidden" name="proposal_id" value="<?= (int)$proposal['id'] ?>"><label>Review note<textarea name="comment" rows="5" maxlength="4000" required placeholder="Provide clear feedback or the reason for this decision"></textarea></label><button class="button button-primary" type="submit" name="decision" value="endorse" data-confirm="Approve this proposal at school level?">Approve at school level</button><button class="button button-quiet" type="submit" name="decision" value="return" data-confirm="Return this proposal to the teacher with your revision note?">Return for revision</button><button class="research-text-button" type="submit" name="decision" value="decline" data-confirm="Decline this proposal at school level? The teacher will see your note.">Decline proposal</button></form></aside>
                        </div>
                    </dialog>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </section>
    <?php endif; ?>
</section>
<dialog class="research-confirm-dialog" data-confirm-dialog aria-labelledby="research-confirm-title"><div class="research-confirm-content"><span class="research-confirm-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 3.5 19h17L12 3Z"/><path d="M12 9v4m0 3h.01"/></svg></span><p class="eyebrow">PLEASE CONFIRM</p><h2 id="research-confirm-title">Continue with this review?</h2><p data-confirm-message>This action will update the proposal status.</p><div class="research-modal-actions"><button type="button" class="button button-quiet" data-confirm-cancel>Cancel</button><button type="button" class="button button-primary" data-confirm-submit>Continue</button></div></div></dialog>
