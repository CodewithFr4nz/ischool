<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_classroom_tasks.php';
require_once dirname(__DIR__, 2) . '/includes/learner_streaks.php';

$pageContext = learner_page_context('learner_assignment.php', ['save_learner_task_submission', 'submit_learner_task_submission']);
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$taskId = filter_var($_GET['task_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$classId = filter_var($_GET['class_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
$schemaReady = teacher_classroom_tasks_schema_ready($pdo);
$formValues = ['response_text' => '', 'response_url' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['action'] ?? ''), ['save_learner_task_submission', 'submit_learner_task_submission'], true)) {
    try {
        $result = teacher_classroom_tasks_submit($pdo, (int)$user['id'], $_POST, $_FILES, (string)$_POST['action'] === 'submit_learner_task_submission');
        try {
            learner_streak_record_activity($pdo, (int)$user['id']);
        } catch (Throwable $e) {
            error_log('Learner task streak activity could not be recorded: ' . $e->getMessage());
        }
        flash('notice', $result['message']);
        redirect(tab_url('learner_assignment.php?' . http_build_query(['task_id' => (int)($_POST['task_id'] ?? 0), 'class_id' => (int)($_POST['class_id'] ?? 0)])));
    } catch (DomainException $e) {
        $error = $e->getMessage();
        $taskId = filter_var($_POST['task_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $classId = filter_var($_POST['class_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $formValues = [
            'response_text' => (string)($_POST['response_text'] ?? ''),
            'response_url' => (string)($_POST['response_url'] ?? ''),
        ];
    } catch (Throwable $e) {
        error_log('Learner task submission failed: ' . $e->getMessage());
        $error = 'Your response could not be saved. Refresh the page and try again.';
        $taskId = filter_var($_POST['task_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $classId = filter_var($_POST['class_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $formValues = [
            'response_text' => (string)($_POST['response_text'] ?? ''),
            'response_url' => (string)($_POST['response_url'] ?? ''),
        ];
    }
}

$task = null;
if ($schemaReady && $taskId > 0 && $classId > 0) {
    foreach (teacher_classroom_tasks_learner_list($pdo, (int)$user['id']) as $taskRow) {
        if ((int)$taskRow['task_id'] === $taskId && (int)$taskRow['class_id'] === $classId) {
            $task = $taskRow;
            break;
        }
    }
}
$notice = $notice ?: flash('notice');
if ($schemaReady && !$task) http_response_code(404);
$pageTitle = $task ? (string)$task['title'] : 'Assignment details';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner"><span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="assignment-detail">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY LEARNING</p><h2>Assignments &amp; projects</h2><p>Open a task to read the directions, submit your work, and see teacher feedback.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main classroom-task-detail-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if (!$schemaReady): ?>
                    <section class="dash-panel classroom-task-empty-state"><span class="classroom-task-empty-icon" aria-hidden="true">&#128218;</span><h3>Class assignments are not enabled yet</h3><p>Your assignment from your teacher will appear here after the school portal update is applied.</p></section>
                <?php elseif (!$task): ?>
                    <section class="dash-panel classroom-task-empty-state"><span class="classroom-task-empty-icon" aria-hidden="true">&#63;</span><h3>We couldn’t find this assignment</h3><p>It may have been closed, removed, or assigned to another class.</p><a class="button button-primary" href="<?= e(tab_url('learner_assignments.php')) ?>">Return to assignments</a></section>
                <?php else:
                    $submissionStatus = (string)($task['submission_status'] ?? '');
                    $learnerWorkResources = teacher_work_resources_list($pdo, 'task', (int)$task['task_id']);
                    $closed = (string)$task['task_status'] === 'closed';
                    $graded = $submissionStatus === 'graded';
                    $dueDateTime = !empty($task['due_at']) ? new DateTimeImmutable((string)$task['due_at'], new DateTimeZone('Asia/Manila')) : null;
                    $isPastDue = $dueDateTime !== null && $dueDateTime < teacher_classroom_tasks_now();
                    $lateClosed = $isPastDue && !(int)$task['allow_late'] && !$graded;
                    $overdue = $isPastDue && !in_array($submissionStatus, ['submitted', 'returned', 'graded'], true);
                    $canResubmit = $submissionStatus === 'returned' || ($submissionStatus === 'submitted' && (int)$task['allow_resubmit'] === 1);
                    $canSubmit = !$closed && !$lateClosed && !$graded && (!in_array($submissionStatus, ['submitted', 'returned'], true) || $canResubmit);
                    $responseFormMode = (string)$task['response_mode'];
                    $statusLabel = $closed ? 'Closed' : ($submissionStatus !== '' ? ucfirst($submissionStatus) : ($overdue ? 'Overdue' : 'To do'));
                ?>
                    <section class="classroom-task-detail-hero">
                        <div class="classroom-task-detail-eyebrow"><a href="<?= e(tab_url('learner_assignments.php')) ?>">Assignments &amp; projects</a><span aria-hidden="true">/</span><span><?= e(ucfirst((string)$task['task_type'])) ?></span></div>
                        <div class="classroom-task-detail-title-row"><div><div class="classroom-task-item-top"><span class="classroom-task-type-badge task-type-<?= e((string)$task['task_type']) ?>"><?= e(ucfirst((string)$task['task_type'])) ?></span><span class="classroom-task-status status-<?= e($closed ? 'closed' : ($submissionStatus !== '' ? $submissionStatus : ($overdue ? 'overdue' : 'todo'))) ?>"><?= e($statusLabel) ?></span></div><h1><?= e((string)$task['title']) ?></h1><p><?= e((string)($task['subject_name'] ?: 'Classwork')) ?> <span aria-hidden="true">·</span> Grade <?= e((string)$task['grade_level']) ?> <?= e((string)$task['section_name']) ?></p></div><div class="classroom-task-detail-mark" aria-hidden="true">&#128221;</div></div>
                        <div class="classroom-task-detail-facts"><div><small>Assigned by</small><b><?= e((string)$task['teacher_name']) ?></b></div><div><small>Due date</small><b><?= $dueDateTime ? e($dueDateTime->format('M j, Y · g:i A')) : 'No due date' ?></b></div><?php if ($task['max_points'] !== null): ?><div><small>Points</small><b><?= e((string)$task['max_points']) ?> pts</b></div><?php endif; ?></div>
                    </section>
                    <?php require dirname(__DIR__, 2) . '/includes/learner_work_resources_view.php'; ?>
                    <div class="classroom-task-detail-grid">
                        <div class="classroom-task-detail-main-column">
                            <details class="dash-panel classroom-task-detail-card classroom-task-instructions-disclosure">
                                <summary class="classroom-task-detail-section-heading"><span>01</span><div><p class="eyebrow">READ CAREFULLY</p><h2>Task instructions</h2></div><div class="classroom-task-instructions-chevron" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg></div></summary>
                                <div class="classroom-learner-task-instructions"><?= nl2br(e((string)$task['instructions'])) ?></div>
                            </details>
                            <?php if ($submissionStatus !== '' || !empty($task['feedback']) || !empty($task['response_text']) || !empty($task['response_url']) || !empty($task['storage_filename'])): ?>
                                <article class="dash-panel classroom-task-detail-card classroom-task-detail-history">
                                    <div class="classroom-task-detail-section-heading"><span>02</span><div><p class="eyebrow">YOUR PROGRESS</p><h2>Submission and feedback</h2></div></div>
                                    <?php if ($task['last_submitted_at']): ?><p class="classroom-task-detail-last-submitted">Last submitted <?= e(teacher_classroom_tasks_format_datetime((string)$task['last_submitted_at'], 'M j, Y · g:i A')) ?><?php if ((int)($task['version_number'] ?? 0) > 1): ?> · Version <?= (int)$task['version_number'] ?><?php endif; ?></p><?php endif; ?>
                                    <?php if (!empty($task['response_text'])): ?><div class="classroom-learner-previous-response"><b>Your written response</b><p><?= nl2br(e((string)$task['response_text'])) ?></p></div><?php endif; ?>
                                    <?php if (!empty($task['response_url'])): ?><p class="classroom-task-response-link"><a href="<?= e((string)$task['response_url']) ?>" target="_blank" rel="noopener noreferrer">Open your submitted link <span aria-hidden="true">&#8599;</span></a></p><?php endif; ?>
                                    <?php if (!empty($task['storage_filename']) && !empty($task['version_id'])): ?><p class="classroom-task-response-file"><a href="<?= e(tab_url('task_submission_file.php?version=' . (int)$task['version_id'])) ?>">Download your submitted file: <?= e((string)$task['original_filename']) ?></a></p><?php endif; ?>
                                    <?php if ($task['feedback'] !== null && trim((string)$task['feedback']) !== ''): ?><div class="classroom-learner-feedback"><b><?= $graded ? 'Teacher feedback' : 'Previous teacher feedback' ?></b><p><?= nl2br(e((string)$task['feedback'])) ?></p><?php if ($task['score'] !== null): ?><strong><?= e((string)$task['score']) ?><?= $task['max_points'] !== null ? ' / ' . e((string)$task['max_points']) : '' ?></strong><?php endif; ?></div><?php elseif ($graded && $task['score'] !== null): ?><div class="classroom-learner-feedback"><b>Score</b><strong><?= e((string)$task['score']) ?><?= $task['max_points'] !== null ? ' / ' . e((string)$task['max_points']) : '' ?></strong></div><?php endif; ?>
                                </article>
                            <?php endif; ?>
                        </div>
                        <aside class="dash-panel classroom-task-detail-submit-card" aria-labelledby="classroom-task-submit-title">
                            <?php if ($canSubmit): ?>
                                <form method="post" enctype="multipart/form-data" class="classroom-learner-response-form classroom-learner-response-form-collapsible">
                                    <?= csrf_field() ?><input type="hidden" name="task_id" value="<?= (int)$task['task_id'] ?>"><input type="hidden" name="class_id" value="<?= (int)$task['class_id'] ?>">
                                    <details class="classroom-task-work-disclosure"<?= $error !== '' ? ' open' : '' ?>>
                                        <summary class="classroom-task-work-summary"><span><span class="eyebrow">YOUR WORK</span><h2 id="classroom-task-submit-title"><?= $submissionStatus === 'returned' ? 'Revise your response' : ($submissionStatus === 'submitted' ? 'Submission received' : ($graded ? 'Work graded' : 'Submit your work')) ?></h2></span><span class="classroom-task-work-chevron" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg></span></summary>
                                        <?php if ($submissionStatus === 'returned' && !empty($task['feedback'])): ?><p class="classroom-task-detail-guidance">Your teacher returned this work with feedback. Review it, then submit an updated response.</p><?php else: ?><p class="classroom-task-detail-guidance">Choose the response format requested by your teacher and submit it here.</p><?php endif; ?>
                                        <div class="classroom-task-work-fields">
                                            <?php if (in_array($responseFormMode, ['text', 'any'], true)): ?><label>Your response<textarea name="response_text" rows="7" maxlength="12000" placeholder="Write your response here."><?= e((string)($formValues['response_text'] !== '' ? $formValues['response_text'] : ($task['response_text'] ?? ''))) ?></textarea></label><?php endif; ?>
                                            <?php if (in_array($responseFormMode, ['link', 'any'], true)): ?><label>Web link<input type="url" name="response_url" maxlength="2048" value="<?= e((string)($formValues['response_url'] !== '' ? $formValues['response_url'] : ($task['response_url'] ?? ''))) ?>" placeholder="https://..."></label><?php endif; ?>
                                            <?php if (in_array($responseFormMode, ['file', 'any'], true)): ?><label>Attach a file<input type="file" name="response_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.jpg,.jpeg,.png,.txt"><small>PDF, Word, PowerPoint, Excel, JPG, PNG, or TXT · up to 12 MB. Upload again to replace your previous file.</small></label><?php endif; ?>
                                        </div>
                                        <div class="classroom-learner-response-actions"><?php if ($submissionStatus !== 'submitted'): ?><button class="button button-quiet" type="submit" name="action" value="save_learner_task_submission">Save draft</button><?php endif; ?><button class="button button-primary" type="submit" name="action" value="submit_learner_task_submission"><?= $submissionStatus === 'returned' || $submissionStatus === 'submitted' ? 'Resubmit work' : 'Submit work' ?></button></div>
                                    </details>
                                </form>
                            <?php else: ?>
                                <p class="eyebrow">YOUR WORK</p><h2 id="classroom-task-submit-title"><?= $submissionStatus === 'returned' ? 'Revise your response' : ($submissionStatus === 'submitted' ? 'Submission received' : ($graded ? 'Work graded' : 'Submit your work')) ?></h2>
                                <?php if ($closed): ?><p class="classroom-task-readonly-note">This task is closed. Your work and feedback are still available to review.</p>
                                <?php elseif ($lateClosed): ?><p class="classroom-task-readonly-note">The due date has passed and late submissions are not enabled.</p>
                                <?php elseif ($graded): ?><p class="classroom-task-readonly-note">Your teacher has graded this work. You can review the feedback and score on this page.</p>
                                <?php elseif ($submissionStatus === 'submitted'): ?><p class="classroom-task-readonly-note">Your submission has been received and resubmission is not enabled.</p><?php endif; ?>
                            <?php endif; ?>
                        </aside>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
