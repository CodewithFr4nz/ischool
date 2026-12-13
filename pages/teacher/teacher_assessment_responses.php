<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/learner_assessment_delivery.php';
$user = require_login();
if (($user['role'] ?? '') !== 'teacher') redirect('dashboard.php');
$pdo = db();
$assessmentId = filter_var($_GET['assessment'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$assessmentId = $assessmentId === false ? 0 : (int)$assessmentId;
$notice = '';
$error = '';
$assessmentQuery = $pdo->prepare('SELECT a.id, a.title, a.total_points, lp.subject, lp.topic FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.id = ? AND a.teacher_id = ? LIMIT 1');
$assessmentQuery->execute([$assessmentId, (int)$user['id']]);
$assessment = $assessmentQuery->fetch(PDO::FETCH_ASSOC);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    verify_csrf();
    try {
        if (!$assessment || (string)($_POST['action'] ?? '') !== 'grade_assessment_attempt') throw new DomainException('Choose a valid learner response to score.');
        $attemptId = filter_var($_POST['attempt_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_FLOAT);
        $remarksInput = $_POST['remarks'] ?? '';
        if (!is_string($remarksInput)) throw new DomainException('Enter feedback as plain text.');
        $remarks = trim($remarksInput);
        $attemptCheck = $pdo->prepare("SELECT att.learner_user_id, att.attempt_status FROM learner_assessment_attempts att JOIN assessments a ON a.id = att.assessment_id WHERE att.id = ? AND a.id = ? AND a.teacher_id = ? LIMIT 1");
        $attemptCheck->execute([$attemptId === false ? 0 : (int)$attemptId, $assessmentId, (int)$user['id']]);
        $attemptForGrade = $attemptCheck->fetch(PDO::FETCH_ASSOC);
        if (!$attemptForGrade || (string)$attemptForGrade['attempt_status'] !== 'submitted' || $score === false || $score < 0 || $score > (float)$assessment['total_points'] || mb_strlen($remarks, 'UTF-8') > 500) throw new DomainException('Enter a score within the assessment total and feedback up to 500 characters.');
        $saveGrade = $pdo->prepare('INSERT INTO assessment_scores (assessment_id, learner_user_id, score, remarks, recorded_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), remarks = VALUES(remarks), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
        $saveGrade->execute([$assessmentId, (int)$attemptForGrade['learner_user_id'], $score, $remarks !== '' ? $remarks : null, (int)$user['id']]);
        redirect(tab_url('teacher_assessment_responses.php?assessment=' . $assessmentId . '&saved=score'));
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    }
}
if ((string)($_GET['saved'] ?? '') === 'score') $notice = 'Learner score saved to the Class Record.';
$attempts = [];
if ($assessment && learner_assessment_delivery_schema_ready($pdo)) {
    $attemptQuery = $pdo->prepare("SELECT att.id, att.learner_user_id, att.attempt_status, att.auto_score, att.submitted_at, att.updated_at, u.full_name,
            scored.score recorded_score, scored.remarks score_remarks
        FROM learner_assessment_attempts att JOIN users u ON u.id = att.learner_user_id
        LEFT JOIN assessment_scores scored ON scored.assessment_id = att.assessment_id AND scored.learner_user_id = att.learner_user_id
        WHERE att.assessment_id = ? ORDER BY att.attempt_status = 'submitted' DESC, u.full_name");
    $attemptQuery->execute([$assessmentId]);
    $attempts = $attemptQuery->fetchAll(PDO::FETCH_ASSOC);
    $answersQuery = $pdo->prepare('SELECT i.item_order, i.prompt, a.response_text FROM learner_assessment_answers a JOIN assessment_items i ON i.id = a.item_id WHERE a.attempt_id = ? ORDER BY i.item_order, i.id');
    foreach ($attempts as &$attempt) {
        $answersQuery->execute([(int)$attempt['id']]);
        $attempt['answers'] = $answersQuery->fetchAll(PDO::FETCH_ASSOC);
    }
    unset($attempt);
}
$pageTitle = $assessment ? 'Responses · ' . (string)$assessment['title'] : 'Assessment responses';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<main class="dashboard-page teacher-portal-page">
    <div class="wrap teacher-dashboard-wrap">
        <a class="back-link" href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>">← <span>Back to assessments</span></a>
        <div class="teacher-tool-page-heading"><p class="eyebrow">LEARNER RESPONSES</p><h1><?= e($assessment ? (string)$assessment['title'] : 'Assessment responses') ?></h1><p><?= $assessment ? e($assessment['subject'] . ' · ' . $assessment['topic']) : 'Review answers submitted by learners in your assigned classes.' ?></p></div>
        <?php if ($notice !== ''): ?><div class="inline-hint" role="status"><?= e($notice) ?></div><?php endif; ?><?php if ($error !== ''): ?><div class="inline-hint" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$assessment): ?><section class="dash-panel"><h2>Assessment not found</h2><p>This assessment is not available in your account.</p></section>
        <?php elseif (!learner_assessment_delivery_schema_ready($pdo)): ?><section class="dash-panel"><div class="inline-hint">Apply <code>database/migrate_learner_assessment_delivery.sql</code> to enable online response review.</div></section>
        <?php elseif (!$attempts): ?><section class="dash-panel"><div class="empty-state"><b>No learner responses yet</b><p>Responses will appear after a learner saves or submits an assigned assessment.</p></div></section>
        <?php else: ?><section class="dash-panel"><div class="panel-heading"><div><p class="eyebrow">CLASS RESPONSES</p><h2>Attempts</h2></div><span class="panel-count"><?= count($attempts) ?></span></div><div class="learner-response-list">
            <?php foreach ($attempts as $attempt): ?><details class="learner-response-card"><summary><span><b><?= e($attempt['full_name']) ?></b><small><?= $attempt['attempt_status'] === 'submitted' ? 'Submitted ' . e(date('M j, Y g:i A', strtotime((string)$attempt['submitted_at']))) : 'Draft saved ' . e(date('M j, Y g:i A', strtotime((string)$attempt['updated_at']))) ?></small></span><span class="learner-assessment-status<?= $attempt['attempt_status'] === 'submitted' ? ' is-submitted' : ' is-draft' ?>"><?= e(ucfirst((string)$attempt['attempt_status'])) ?><?= $attempt['recorded_score'] !== null ? ' · ' . e((string)$attempt['recorded_score']) . ' / ' . e((string)$assessment['total_points']) : '' ?></span></summary><div class="learner-response-answers"><?php if (!$attempt['answers']): ?><p>No answers saved.</p><?php else: ?><?php foreach ($attempt['answers'] as $index => $answer): ?><article><b><?= (int)$answer['item_order'] ?>. <?= e((string)$answer['prompt']) ?></b><p><?= nl2br(e((string)$answer['response_text'])) ?></p></article><?php endforeach; ?><?php endif; ?><?php if ($attempt['attempt_status'] === 'submitted'): ?><form method="post" class="learner-response-grade-form"><?= csrf_field() ?><input type="hidden" name="action" value="grade_assessment_attempt"><input type="hidden" name="assessment_id" value="<?= (int)$assessmentId ?>"><input type="hidden" name="attempt_id" value="<?= (int)$attempt['id'] ?>"><label>Score<input type="number" name="score" min="0" max="<?= e((string)$assessment['total_points']) ?>" step="0.01" required value="<?= e((string)($attempt['recorded_score'] ?? $attempt['auto_score'] ?? '')) ?>"></label><label>Feedback <span class="optional">Optional, up to 500 characters</span><textarea name="remarks" maxlength="500" rows="2"><?= e((string)($attempt['score_remarks'] ?? '')) ?></textarea></label><button class="button button-primary" type="submit">Save score to Class Record</button></form><?php endif; ?></div></details><?php endforeach; ?>
        </div></section><?php endif; ?>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
