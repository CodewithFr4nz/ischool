<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_classroom_tasks.php';
require_once dirname(__DIR__, 2) . '/includes/learner_assessment_delivery.php';

$pageContext = learner_page_context('learner_assignments.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'] ?: flash('notice');
$error = $pageContext['error'];
$taskSchemaReady = teacher_classroom_tasks_schema_ready($pdo);
$assessmentSchemaReady = learner_assessment_delivery_schema_ready($pdo);
$tasks = $taskSchemaReady ? teacher_classroom_tasks_learner_list($pdo, (int)$user['id']) : [];
$assessments = $assessmentSchemaReady ? learner_assessment_list($pdo, (int)$user['id']) : [];
$taskNotifications = $taskSchemaReady ? teacher_classroom_tasks_notifications_for_learner($pdo, (int)$user['id']) : [];
if ($taskNotifications) teacher_classroom_tasks_mark_notifications_read($pdo, (int)$user['id']);

$taskFilterLabels = ['active' => 'Active', 'overdue' => 'Overdue', 'completed' => 'Completed'];
$taskFilter = (string)($_GET['filter'] ?? 'active');
if (!isset($taskFilterLabels[$taskFilter])) $taskFilter = 'active';
$now = teacher_classroom_tasks_now();
$workItems = [];

foreach ($tasks as $taskItem) {
    $status = (string)($taskItem['submission_status'] ?? '');
    $isClosed = (string)$taskItem['task_status'] === 'closed';
    $isCompleted = $isClosed || in_array($status, ['submitted', 'graded'], true);
    $dueDate = !empty($taskItem['due_at']) ? new DateTimeImmutable((string)$taskItem['due_at'], new DateTimeZone('Asia/Manila')) : null;
    $isOverdue = !$isCompleted && $dueDate !== null && $dueDate < $now;
    $workItems[] = [
        'kind' => 'classwork',
        'filter' => $isCompleted ? 'completed' : ($isOverdue ? 'overdue' : 'active'),
        'title' => (string)$taskItem['title'],
        'subject' => (string)($taskItem['subject_name'] ?: 'Classwork'),
        'grade' => (string)$taskItem['grade_level'],
        'class' => (string)$taskItem['section_name'],
        'due' => $dueDate,
        'url' => tab_url('learner_assignment.php?' . http_build_query(['task_id' => (int)$taskItem['task_id'], 'class_id' => (int)$taskItem['class_id']])),
        'task_type' => (string)$taskItem['task_type'],
    ];
}

foreach ($assessments as $assessment) {
    $attemptStatus = (string)($assessment['attempt_status'] ?? '');
    $isCompleted = $attemptStatus === 'submitted';
    $dueDate = !empty($assessment['due_date'])
        ? new DateTimeImmutable((string)$assessment['due_date'] . ' 23:59:59', new DateTimeZone('Asia/Manila'))
        : null;
    $isOverdue = !$isCompleted && $dueDate !== null && $dueDate < $now;
    $workItems[] = [
        'kind' => 'assessment',
        'filter' => $isCompleted ? 'completed' : ($isOverdue ? 'overdue' : 'active'),
        'title' => (string)$assessment['title'],
        'subject' => (string)$assessment['subject'],
        'grade' => (string)($assessment['grade_level'] ?? ''),
        'class' => (string)$assessment['class_name'],
        'due' => $dueDate,
        'url' => tab_url('learner_assessment.php?assessment=' . (int)$assessment['id']),
        'assessment_id' => (int)$assessment['id'],
        'assessment_phase' => (string)$assessment['assessment_phase'],
        'attempt_status' => $attemptStatus,
        'recorded_score' => $assessment['recorded_score'],
        'total_points' => $assessment['total_points'],
    ];
}

$visibleItems = array_values(array_filter($workItems, static fn(array $item): bool => $item['filter'] === $taskFilter));
usort($visibleItems, static function (array $left, array $right): int {
    $leftDue = $left['due'] instanceof DateTimeImmutable ? $left['due']->getTimestamp() : PHP_INT_MAX;
    $rightDue = $right['due'] instanceof DateTimeImmutable ? $right['due']->getTimestamp() : PHP_INT_MAX;
    return ($leftDue <=> $rightDue) ?: strcmp($left['title'], $right['title']);
});

$pageTitle = 'Assignments & Projects';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner"><span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="assignments">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY LEARNING</p><h2>Assignments &amp; projects</h2><p>See your classwork and assessments together, download lesson slides, submit your work, and review teacher feedback.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main classroom-task-learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if (!$taskSchemaReady && !$assessmentSchemaReady): ?>
                    <section class="dash-panel classroom-task-setup-note"><div class="classroom-task-setup-icon" aria-hidden="true">&#128218;</div><div><h3>Classwork is not enabled yet</h3><p>Assignments, projects, and assessments from your teachers will appear here after the school portal updates are applied.</p></div></section>
                <?php elseif (!$workItems): ?>
                    <section class="dash-panel classroom-task-empty-state"><span class="classroom-task-empty-icon" aria-hidden="true">&#10003;</span><h3>You’re all caught up</h3><p>New assignments, projects, and assessments from your active classes will appear here when they open.</p></section>
                <?php else: ?>
                    <?php if (!$assessmentSchemaReady): ?><p class="classroom-task-assessment-setup-note">Online assessments will appear alongside classwork after the learner assessment update is applied.</p><?php endif; ?>
                    <nav class="classroom-task-filter-bar" aria-label="Filter assignments, projects, and assessments">
                        <?php foreach ($taskFilterLabels as $filterKey => $filterLabel): ?><a class="classroom-task-filter<?= $taskFilter === $filterKey ? ' is-active' : '' ?>" href="<?= e(tab_url('learner_assignments.php?filter=' . $filterKey)) ?>"<?= $taskFilter === $filterKey ? ' aria-current="page"' : '' ?>><?= e($filterLabel) ?></a><?php endforeach; ?>
                    </nav>
                    <?php if (!$visibleItems): ?>
                        <div class="dash-panel classroom-task-filter-empty"><b>No <?= e(strtolower($taskFilterLabels[$taskFilter])) ?> assignments, projects, or assessments right now.</b></div>
                    <?php else: ?>
                    <?php foreach ($visibleItems as $item):
                        $dueDateTime = $item['due'];
                        $dueDateAriaLabel = $dueDateTime !== null ? 'Due ' . $dueDateTime->format('F j, Y') : 'No due date';
                        $itemKindLabel = $item['kind'] === 'assessment' ? ucfirst($item['assessment_phase']) . ' assessment' : ucfirst($item['task_type']);
                    ?>
                        <article class="dash-panel classroom-learner-task-list-card<?= $item['kind'] === 'assessment' ? ' is-online-assessment' : '' ?>">
                            <a class="classroom-learner-task-link" href="<?= e($item['url']) ?>">
                                <time class="classroom-learner-task-date<?= $dueDateTime === null ? ' is-undated' : '' ?>"<?= $dueDateTime !== null ? ' datetime="' . e($dueDateTime->format('Y-m-d')) . '"' : '' ?> aria-label="<?= e($dueDateAriaLabel) ?>">
                                    <small><?= $dueDateTime !== null ? e(strtoupper($dueDateTime->format('M'))) : 'NO' ?></small>
                                    <b><?= $dueDateTime !== null ? e($dueDateTime->format('j')) : 'DATE' ?></b>
                                </time>
                                <div class="classroom-learner-task-copy">
                                    <small class="classroom-learner-task-kind"><?= e($itemKindLabel) ?></small>
                                    <h3><?= e($item['title']) ?></h3>
                                    <p><?= e($item['subject']) ?><?= $item['grade'] !== '' ? ' · Grade ' . e($item['grade']) : '' ?> · <?= e($item['class']) ?></p>
                                    <?php if ($item['kind'] === 'assessment'): ?><small class="classroom-learner-assessment-status"><?= $item['attempt_status'] === 'submitted' ? 'Submitted' . ($item['recorded_score'] !== null ? ' · ' . e((string)$item['recorded_score']) . ' / ' . e((string)$item['total_points']) : '') : ($item['attempt_status'] === 'draft' ? 'Draft saved' : 'Not started') ?></small><?php endif; ?>
                                </div>
                            </a>
                            <?php if ($item['kind'] === 'assessment'): ?><div class="classroom-learner-assessment-actions"><a class="button button-primary" href="<?= e($item['url']) ?>"><?= $item['attempt_status'] === 'submitted' ? 'View submission' : ($item['attempt_status'] === 'draft' ? 'Continue' : 'Start assessment') ?></a><a class="button button-quiet" href="<?= e(tab_url('learner_assessment_resource.php?assessment=' . (int)$item['assessment_id'])) ?>">Download slides</a></div><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
