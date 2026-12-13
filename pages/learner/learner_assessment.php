<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_assessment_delivery.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_work_resources.php';

$context = learner_page_context('learner_assessment.php', ['save_assessment_draft', 'submit_assessment']);
$pdo = $context['pdo'];
$user = $context['user'];
$assessmentId = filter_var($_GET['assessment'] ?? $_POST['assessment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$assignment = $assessmentId === false ? null : learner_assessment_assignment($pdo, (int)$user['id'], (int)$assessmentId);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!$assignment) throw new DomainException('This assessment is no longer available for your class.');
        $action = (string)($_POST['action'] ?? '');
        if (!in_array($action, ['save_assessment_draft', 'submit_assessment'], true)) throw new DomainException('Choose whether to save a draft or submit this assessment.');
        $answersJson = (string)($_POST['answers'] ?? '');
        $answers = $answersJson !== '' ? json_decode($answersJson, true) : null;
        if (!is_array($answers)) {
            $answers = [];
            foreach ($_POST as $key => $value) {
                if (preg_match('/\Aanswer_([1-9][0-9]*)\z/', (string)$key, $match) === 1 && is_scalar($value)) $answers[$match[1]] = (string)$value;
            }
        }
        if (!is_array($answers)) throw new DomainException('The answer draft could not be read.');
        $submit = $action === 'submit_assessment';
        $result = learner_assessment_save_answers($pdo, $assignment, (int)$user['id'], $answers, $submit);
        if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
            flash('notice', $submit ? 'Assessment submitted.' : 'Draft saved.');
            redirect(tab_url('learner_assessment.php?assessment=' . (int)$assignment['id']));
        }
        echo json_encode(['ok' => true, 'message' => $submit ? 'Assessment submitted.' : 'Draft saved to your account.', 'attempt' => $result]);
    } catch (DomainException $exception) {
        if (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) !== 'xmlhttprequest') {
            flash('notice', $exception->getMessage());
            redirect(tab_url('learner_assessment.php?assessment=' . (int)($assessmentId === false ? 0 : $assessmentId)));
        }
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => $exception->getMessage()]);
    } catch (Throwable) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Your answers could not be saved. They remain on this device; try again when the connection is stable.']);
    }
    exit;
}

$pageTitle = $assignment ? (string)$assignment['title'] : 'Assessment unavailable';
$items = $assignment ? learner_assessment_items($pdo, (int)$assignment['id']) : [];
$savedAnswers = $assignment ? learner_assessment_answers($pdo, (int)($assignment['attempt_id'] ?? 0)) : [];
$learnerWorkResources = $assignment ? teacher_work_resources_list($pdo, 'assessment', (int)$assignment['id']) : [];
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<main class="dashboard-page teacher-portal-page" data-learner-page="online-assessment">
    <div class="wrap teacher-dashboard-wrap learner-assessment-page">
        <a class="back-link" href="<?= e(tab_url('learner_assignments.php')) ?>">← <span>Assignments &amp; projects</span></a>
        <?php if (!$assignment): ?><section class="dash-panel"><h1>Assessment unavailable</h1><p>This assessment may have closed or may no longer be assigned to your class.</p><a class="button button-primary" href="<?= e(tab_url('learner_assignments.php')) ?>">Back to assignments &amp; projects</a></section>
        <?php elseif ((string)($assignment['attempt_status'] ?? '') === 'submitted'): ?><section class="dash-panel learner-assessment-confirmation"><p class="eyebrow">ASSESSMENT SUBMITTED</p><h1><?= e($assignment['title']) ?></h1><p>Your responses have been submitted to <?= e($assignment['teacher_name']) ?>.</p><?php if ($assignment['recorded_score'] !== null): $scoreWasAuto = $assignment['auto_score'] !== null && (float)$assignment['recorded_score'] === (float)$assignment['auto_score']; ?><p><b><?= $scoreWasAuto ? 'Automatically scored:' : 'Teacher score:' ?></b> <?= e((string)$assignment['recorded_score']) ?> / <?= e((string)$assignment['total_points']) ?> points</p><?php if (trim((string)($assignment['score_remarks'] ?? '')) !== ''): ?><p><?= e((string)$assignment['score_remarks']) ?></p><?php endif; ?><?php else: ?><p>Written responses may be reviewed by your teacher.</p><?php endif; ?><a class="button button-quiet" href="<?= e(tab_url('learner_assessment_resource.php?assessment=' . (int)$assignment['id'])) ?>">Download lesson slides</a></section>
            <?php require dirname(__DIR__, 2) . '/includes/learner_work_resources_view.php'; ?>
        <?php else: ?>
            <section class="dash-panel"><div class="panel-heading"><div><p class="eyebrow"><?= e(ucfirst((string)$assignment['assessment_phase'])) ?> · <?= e($assignment['subject']) ?></p><h1><?= e($assignment['title']) ?></h1><p><?= e($assignment['topic']) ?> · <?= e($assignment['class_name']) ?> · <?= e($assignment['teacher_name']) ?></p></div><span class="panel-count"><?= e((string)$assignment['total_points']) ?> points</span></div>
                <?php if (trim((string)$assignment['description']) !== ''): ?><div class="learner-assessment-instructions"><?= e((string)$assignment['description']) ?></div><?php endif; ?>
                <div class="learner-assessment-offline-note"><b>For offline use:</b> download the slide deck while connected. Your answers save on this device while this assessment page is open, and sync to your account when the connection returns.</div>
                <a class="button button-quiet" href="<?= e(tab_url('learner_assessment_resource.php?assessment=' . (int)$assignment['id'])) ?>">Download lesson slides (.pptx)</a>
            </section>
            <?php require dirname(__DIR__, 2) . '/includes/learner_work_resources_view.php'; ?>
            <section class="dash-panel" data-learner-assessment data-assessment-id="<?= (int)$assignment['id'] ?>" data-learner-id="<?= (int)$user['id'] ?>" data-save-url="<?= e(tab_url('learner_assessment.php?assessment=' . (int)$assignment['id'])) ?>" data-csrf-tab="<?= e(current_tab_id()) ?>" data-csrf-token="<?= e(csrf_token()) ?>" data-server-updated="<?= e((string)($assignment['attempt_updated_at'] ?? '')) ?>">
                <?php if (!empty($context['notice'])): ?><div class="inline-hint" role="status"><?= e($context['notice']) ?></div><?php endif; ?>
                <div class="panel-heading"><div><p class="eyebrow">YOUR ANSWERS</p><h2>Assessment questions</h2></div><span class="panel-count"><?= count($items) ?> questions</span></div>
                <?php if (!$items): ?><div class="inline-hint">This assessment has no saved questions. Contact your teacher.</div><?php else: ?>
                    <p class="learner-assessment-statusline" data-assessment-save-status role="status" aria-live="polite">Your answers are saved on this device as you work.</p>
                    <form method="post" action="<?= e(tab_url('learner_assessment.php?assessment=' . (int)$assignment['id'])) ?>" data-assessment-answer-form><?= csrf_field() ?><input type="hidden" name="assessment_id" value="<?= (int)$assignment['id'] ?>"><input type="hidden" name="action" value="submit_assessment">
                        <?php foreach ($items as $index => $item): $itemId = (int)$item['id']; $questionType = (string)$item['question_type']; $choices = json_decode((string)($item['choices_json'] ?? ''), true); if (!is_array($choices)) $choices = []; $choices = array_values($choices); $response = (string)($savedAnswers[$itemId] ?? ''); ?>
                            <fieldset class="learner-assessment-question" data-assessment-question="<?= $itemId ?>"><legend><?= $index + 1 ?>. <?= e((string)$item['prompt']) ?> <small><?= e((string)$item['points']) ?> pt<?= (float)$item['points'] === 1.0 ? '' : 's' ?></small></legend>
                                <?php if ($questionType === 'multiple_choice'): ?><div class="learner-assessment-choices"><?php foreach ($choices as $choiceIndex => $choice): ?><label class="learner-assessment-choice"><input type="radio" name="answer_<?= $itemId ?>" value="<?= e((string)$choice) ?>" <?= $response === (string)$choice ? 'checked' : '' ?>><span class="learner-assessment-choice-letter"><?= e(chr(65 + (int)$choiceIndex)) ?>.</span><span class="learner-assessment-choice-text"><?= e((string)$choice) ?></span></label><?php endforeach; ?></div>
                                <?php elseif ($questionType === 'true_false'): ?><div class="learner-assessment-choices"><?php foreach (['True','False'] as $choice): ?><label class="learner-assessment-choice"><input type="radio" name="answer_<?= $itemId ?>" value="<?= e($choice) ?>" <?= $response === $choice ? 'checked' : '' ?>><span><?= e($choice) ?></span></label><?php endforeach; ?></div>
                                <?php else: ?><label class="visually-hidden" for="answer-<?= $itemId ?>">Your answer to question <?= $index + 1 ?></label><textarea id="answer-<?= $itemId ?>" name="answer_<?= $itemId ?>" maxlength="20000" rows="<?= $questionType === 'essay' ? '7' : '3' ?>" placeholder="Type your answer here"><?= e($response) ?></textarea><?php if ($questionType === 'matching' && $choices): ?><div class="learner-assessment-choices"><?php foreach ($choices as $choice): ?><p><?= e((string)$choice) ?></p><?php endforeach; ?></div><?php endif; ?><?php endif; ?>
                            </fieldset>
                        <?php endforeach; ?>
                        <div class="learner-assessment-actions"><span>Answers save as a draft until you submit.</span><div><button class="button button-quiet" type="button" data-assessment-save-draft>Save draft</button><button class="button button-primary" type="submit" data-assessment-submit>Submit assessment</button></div></div>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
