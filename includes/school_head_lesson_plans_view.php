<?php
$openSchoolHeadPlan = null;
$openSchoolHeadPlanContent = null;
$openSchoolHeadPlanReviews = [];
if ($ilawWorkflowSchemaReady && $schoolHeadSchoolId !== '') {
    $openSchoolHeadPlanId = (int)($_GET['open_plan'] ?? 0);
    if ($openSchoolHeadPlanId > 0) {
        $openPlanQuery = $pdo->prepare("SELECT lp.id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.ilaw_content, u.full_name AS teacher_name FROM lesson_plans lp JOIN users u ON u.id = lp.teacher_id WHERE lp.id = ? AND lp.workflow_status = 'school_head_review' AND lp.ilaw_content IS NOT NULL AND u.school_id = ? LIMIT 1");
        $openPlanQuery->execute([$openSchoolHeadPlanId, $schoolHeadSchoolId]);
        $openSchoolHeadPlan = $openPlanQuery->fetch() ?: null;
        if ($openSchoolHeadPlan) {
            $openSchoolHeadPlanContent = json_decode((string)$openSchoolHeadPlan['ilaw_content'], true);
            $reviewHistoryQuery = $pdo->prepare('SELECT r.action, r.comment, r.created_at, u.full_name, u.role FROM lesson_plan_reviews r JOIN users u ON u.id = r.reviewer_id WHERE r.lesson_plan_id = ? ORDER BY r.id DESC LIMIT 12');
            $reviewHistoryQuery->execute([$openSchoolHeadPlanId]);
            $openSchoolHeadPlanReviews = $reviewHistoryQuery->fetchAll();
        }
    }
}
?>
<div class="lesson-workflow-layout">
    <section class="dash-panel lesson-workflow-panel" aria-labelledby="school-head-review-queue-title">
        <div class="panel-heading"><div><p class="eyebrow">FINAL REVIEW</p><h2 id="school-head-review-queue-title">Plans awaiting your approval</h2><p>These plans from your school were approved by their subject coordinator and need your decision.</p></div><span class="panel-count"><?= count($lessonPlanQueue) ?> waiting</span></div>
        <?php if (!$ilawWorkflowSchemaReady): ?><div class="empty-state"><b>Review queue unavailable</b><p>Apply the lesson-plan workflow database migration to open the queue.</p></div>
        <?php elseif ($schoolHeadSchoolId === ''): ?><div class="empty-state"><b>School assignment required</b><p>Add a school ID to this school-head account to load its approval queue.</p></div>
        <?php elseif (!$lessonPlanQueue): ?><div class="empty-state"><span class="empty-state-icon">&#10003;</span><b>No plans are waiting for final review</b><p>Coordinator-approved lesson plans will appear here.</p></div>
        <?php else: ?><div class="table-wrap"><table><thead><tr><th>Lesson plan</th><th>Teacher</th><th>Subject / grade</th><th>Updated</th><th></th></tr></thead><tbody><?php foreach ($lessonPlanQueue as $queuePlan): ?><tr><td><b><?= e($queuePlan['title']) ?></b><small class="table-subtitle"><?= e($queuePlan['topic']) ?></small></td><td><?= e($queuePlan['teacher_name']) ?></td><td><?= e($queuePlan['subject']) ?><small class="table-subtitle"><?= e($queuePlan['grade_level']) ?></small></td><td><?= e(date('M j, Y g:i A', strtotime($queuePlan['updated_at']))) ?></td><td><a class="button button-quiet" href="<?= e(tab_url('school_head_lesson_plans.php?open_plan=' . (int)$queuePlan['id'])) ?>">Review</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

    <?php if ($openSchoolHeadPlan): ?>
    <section class="dash-panel lesson-workflow-panel lesson-review-detail" aria-labelledby="school-head-plan-detail-title">
        <div class="panel-heading"><div><p class="eyebrow">SCHOOL HEAD FINAL DECISION</p><h2 id="school-head-plan-detail-title"><?= e($openSchoolHeadPlan['title']) ?></h2><p><?= e((string)($openSchoolHeadPlanContent['meta']['formatLabel'] ?? 'ILAW Lesson Plan')) ?> · <?= e($openSchoolHeadPlan['teacher_name']) ?> · <?= e($openSchoolHeadPlan['subject']) ?> · <?= e($openSchoolHeadPlan['grade_level']) ?> · <?= e($openSchoolHeadPlan['topic']) ?></p></div></div>
        <?php $lessonAiDeclaration = $openSchoolHeadPlanContent['meta']['aiUseDeclaration'] ?? null; include __DIR__ . '/lesson_ai_declaration_review.php'; ?><?php if ($openSchoolHeadPlanReviews): ?><div class="lesson-review-history"><h3>Review history</h3><?php foreach ($openSchoolHeadPlanReviews as $review): ?><article><b><?= e(role_label((string)$review['role'])) ?> · <?= e(str_replace('_', ' ', ucfirst((string)$review['action']))) ?></b><small><?= e($review['full_name']) ?> · <?= e(date('M j, Y g:i A', strtotime($review['created_at']))) ?></small><?php if (!empty($review['comment'])): ?><p><?= nl2br(e($review['comment'])) ?></p><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?>
        <?php if (is_array($openSchoolHeadPlanContent) && is_array($openSchoolHeadPlanContent['sessions'] ?? null)): ?>
            <div class="lesson-review-session-grid"><?php foreach ($openSchoolHeadPlanContent['sessions'] as $index => $session): ?><article class="lesson-review-session"><h3>Session <?= (int)($session['number'] ?? ($index + 1)) ?> · <?= e((string)($session['duration'] ?? '')) ?></h3><?php foreach (ilaw_lesson_plan_session_field_labels((string)($openSchoolHeadPlanContent['meta']['formatType'] ?? 'ilaw')) as $field => $label): $value = $session[$field] ?? ''; ?><div><b><?= e($label) ?></b><?php if (is_array($value)): ?><ul><?php foreach ($value as $line): ?><li><?= e((string)$line) ?></li><?php endforeach; ?></ul><?php else: ?><p><?= nl2br(e((string)$value)) ?></p><?php endif; ?></div><?php endforeach; ?></article><?php endforeach; ?></div>
            <div class="lesson-review-decision"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review_ilaw_final"><input type="hidden" name="lesson_plan_id" value="<?= (int)$openSchoolHeadPlan['id'] ?>"><input type="hidden" name="decision" value="approve"><button type="submit" class="button button-primary">Approve lesson plan</button></form><form method="post" class="tool-form lesson-return-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_ilaw_final"><input type="hidden" name="lesson_plan_id" value="<?= (int)$openSchoolHeadPlan['id'] ?>"><input type="hidden" name="decision" value="return"><label>Revision note to teacher<textarea name="comment" rows="3" maxlength="4000" required placeholder="Explain what the teacher should revise."></textarea></label><button type="submit" class="button button-quiet">Return for revision</button></form></div>
        <?php else: ?><div class="inline-hint">The saved lesson plan content could not be read. Close this item and refresh the queue.</div><?php endif; ?>
    </section>
    <?php elseif ((int)($_GET['open_plan'] ?? 0) > 0): ?><div class="inline-hint">That plan is no longer waiting for final review or is not assigned to your school.</div><?php endif; ?>
</div>
<?php if ($lessonPlanFinalApprovalSuccess): ?>
<dialog class="school-head-lesson-approved-dialog" data-school-head-lesson-approved-dialog aria-labelledby="school-head-lesson-approved-title" aria-describedby="school-head-lesson-approved-message">
    <div class="school-head-lesson-approved-content">
        <span class="school-head-lesson-approved-icon" aria-hidden="true">&#10003;</span>
        <p class="eyebrow">FINAL APPROVAL COMPLETE</p>
        <h2 id="school-head-lesson-approved-title">Lesson plan approved</h2>
        <p id="school-head-lesson-approved-message"><?= e($lessonPlanFinalApprovalSuccess) ?></p>
        <button class="button button-primary" type="button" data-school-head-lesson-approved-close>Continue</button>
    </div>
</dialog>
<?php endif; ?>
