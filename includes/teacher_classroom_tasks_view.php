<?php
$taskData = teacher_classroom_tasks_workspace($pdo, (int)$user['id'], (int)($_GET['task_id'] ?? 0), (int)($_GET['class_id'] ?? 0));
$taskEditor = $taskData['selected_task'] && $taskData['selected_task']['status'] === 'draft' ? $taskData['selected_task'] : null;
$taskEditorClassIds = $taskEditor ? array_map(static fn(array $row): int => (int)$row['id'], $taskData['task_classes']) : [];
$workResourceEditorType = 'task';
$workResourceEditorId = (int)($taskEditor['id'] ?? 0);
$taskFormatDatetime = static fn($value): string => teacher_classroom_tasks_format_datetime($value ? (string)$value : null, 'Y-m-d\TH:i');
$taskNotificationsReady = teacher_classroom_tasks_notification_schema_ready($pdo);
$reviewSummary = ['not_submitted' => 0, 'submitted' => 0, 'returned' => 0, 'graded' => 0];
foreach ($taskData['submissions'] as $reviewRow) {
    $reviewStatus = (string)($reviewRow['status'] ?? 'draft');
    if ($reviewStatus === 'draft' || !isset($reviewSummary[$reviewStatus])) $reviewStatus = 'not_submitted';
    $reviewSummary[$reviewStatus]++;
}
$teacherTaskCounts = ['all' => count($taskData['tasks']), 'draft' => 0, 'published' => 0, 'closed' => 0];
foreach ($taskData['tasks'] as $taskItem) {
    $taskStatus = (string)$taskItem['status'];
    if (isset($teacherTaskCounts[$taskStatus])) $teacherTaskCounts[$taskStatus]++;
}
$teacherTaskNeedsReview = array_sum(array_map(static fn(array $taskItem): int => (int)$taskItem['awaiting_review_count'], $taskData['tasks']));
require __DIR__ . '/teacher_assessment_workspace_data.php';
$isIntegratedAssessmentWorkspace = true;
$teacherWorkFilterLabels = ['all' => 'All work', 'assignment' => 'Assignments', 'project' => 'Projects', 'assessment' => 'Assessments'];
$teacherWorkFilter = (string)($_GET['work_type'] ?? 'all');
if (!isset($teacherWorkFilterLabels[$teacherWorkFilter])) $teacherWorkFilter = 'all';
$teacherWorkCounts = array_fill_keys(array_keys($teacherWorkFilterLabels), 0);
$teacherWorkItems = [];
foreach ($taskData['tasks'] as $taskItem) {
    $workType = in_array((string)$taskItem['task_type'], ['assignment', 'project'], true) ? (string)$taskItem['task_type'] : 'assignment';
    $teacherWorkCounts[$workType]++;
    $teacherWorkItems[] = ['type' => $workType, 'id' => (int)$taskItem['id'], 'sort_at' => (string)($taskItem['updated_at'] ?? $taskItem['created_at'] ?? ''), 'item' => $taskItem];
}
foreach ($assessments as $assessmentItem) {
    $assessmentStatus = (string)($assessmentItem['assessment_status'] ?? 'published');
    if (!in_array($assessmentStatus, ['draft', 'published'], true)) $assessmentStatus = 'draft';
    if (isset($teacherTaskCounts[$assessmentStatus])) $teacherTaskCounts[$assessmentStatus]++;
    $teacherWorkCounts['assessment']++;
    $teacherWorkItems[] = ['type' => 'assessment', 'id' => (int)$assessmentItem['id'], 'sort_at' => (string)($assessmentItem['updated_at'] ?? $assessmentItem['created_at'] ?? ''), 'item' => $assessmentItem];
}
$teacherWorkCounts['all'] = count($teacherWorkItems);
$teacherTaskCounts['all'] = $teacherWorkCounts['all'];
usort($teacherWorkItems, static function (array $left, array $right): int {
    $dateOrder = strcmp((string)$right['sort_at'], (string)$left['sort_at']);
    return $dateOrder !== 0 ? $dateOrder : ((int)$right['id'] <=> (int)$left['id']);
});
$teacherVisibleWorkItems = array_values(array_filter($teacherWorkItems, static fn(array $workRow): bool => $teacherWorkFilter === 'all' || $workRow['type'] === $teacherWorkFilter));
$teacherAssessmentBuilderTosOptionsById = [];
foreach ($assessmentWorkspaceTosOptions as $tosOption) $teacherAssessmentBuilderTosOptionsById[(int)$tosOption['id']] = $tosOption;
$teacherAssessmentDeliverySchemaReady = learner_assessment_delivery_schema_ready($pdo);
if ($teacherAssessmentDeliverySchemaReady) {
    $assessmentReviewQuery = $pdo->prepare("SELECT COUNT(DISTINCT attempt.id)
        FROM learner_assessment_attempts attempt
        JOIN assessments a ON a.id = attempt.assessment_id AND a.teacher_id = ? AND a.assessment_status = 'published'
        JOIN assessment_class_targets target ON target.assessment_id = a.id AND target.teacher_id = a.teacher_id
        JOIN teacher_classes class ON class.id = target.class_id AND class.teacher_id = a.teacher_id
        JOIN teacher_class_learners roster ON roster.class_id = class.id AND roster.learner_user_id = attempt.learner_user_id AND roster.is_active = 1
        JOIN users learner ON learner.id = roster.learner_user_id AND learner.role = 'learner' AND learner.status = 'active'
        WHERE attempt.attempt_status = 'submitted'
          AND NOT EXISTS (SELECT 1 FROM assessment_scores score WHERE score.assessment_id = a.id AND score.learner_user_id = attempt.learner_user_id)");
    $assessmentReviewQuery->execute([(int)$user['id']]);
    $teacherTaskNeedsReview += (int)$assessmentReviewQuery->fetchColumn();
}
$assessmentWorkspaceComposerOpen = $assessmentWorkspaceEdit !== null
    || ($isAssessmentWorkspace && $assessmentWorkspacePane !== 'library')
    || $assessmentWorkspaceSelectedTosId > 0
    || (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') === 'save_assessment_builder');
?>
<div class="classroom-tasks-page" data-classroom-tasks-page>
    <?php if (!$taskData['ready']): ?>
        <section class="dash-panel classroom-task-setup-note"><div class="classroom-task-setup-icon" aria-hidden="true">&#10003;</div><div><p class="eyebrow">ONE-TIME SETUP</p><h3>Assignments and projects are ready to enable</h3><p>Apply <code>database/migrate_teacher_classroom_tasks.sql</code> in phpMyAdmin after the teacher class roster migration. Existing assessments and school project proposals are not changed.</p></div></section>
        <div class="classroom-assessment-fallback">
            <?php require __DIR__ . '/teacher_assessment_embedded_composer_view.php'; ?>
            <?php require __DIR__ . '/teacher_assessment_library_view.php'; ?>
        </div>
    <?php elseif (!$taskData['classes']): ?>
        <section class="dash-panel classroom-task-setup-note"><div class="classroom-task-setup-icon" aria-hidden="true">&#128218;</div><div><h3>Set up a class roster first</h3><p>Create a class and add active learners from <a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Class roster</a>. Assignments can only be shared with your own classes.</p></div></section>
        <div class="classroom-assessment-fallback">
            <?php require __DIR__ . '/teacher_assessment_embedded_composer_view.php'; ?>
            <?php require __DIR__ . '/teacher_assessment_library_view.php'; ?>
        </div>
    <?php else: ?>
        <section class="classroom-task-layout" aria-label="Classroom assignments, projects, and assessments">
            <?php if (!$taskNotificationsReady): ?><div class="classroom-task-alert-setup" role="status"><b>Assignment alerts need one setup step.</b><span>Apply <code>database/migrate_teacher_task_notifications.sql</code> after the classroom tasks migration before publishing or returning work.</span></div><?php endif; ?>
            <section class="classroom-task-overview" aria-label="Classroom work summary">
                <div class="classroom-task-overview-heading"><div><p class="eyebrow">TEACHER WORKSPACE</p><h2>Assignments, projects &amp; assessments</h2><p>Create assignments, projects, and assessments; review learner work in one place.</p></div></div>
                <div class="classroom-task-overview-side">
                    <span class="classroom-task-overview-art" aria-hidden="true"></span>
                    <div class="classroom-task-overview-stats"><div><b><?= (int)$teacherTaskCounts['published'] ?></b><span>Published</span></div><div><b><?= (int)$teacherTaskNeedsReview ?></b><span>Awaiting review</span></div><div><b><?= (int)$teacherTaskCounts['draft'] ?></b><span>Drafts</span></div></div>
                </div>
            </section>
            <details class="classroom-task-composer dash-panel" id="task-composer"<?= $taskEditor ? ' open' : '' ?>>
                <summary class="classroom-task-create-summary"><span class="classroom-task-create-icon" aria-hidden="true">&#43;</span><span><b><?= $taskEditor ? 'Edit task draft' : 'Create an assignment or project' ?></b><small><?= $taskEditor ? 'Update your draft details below.' : 'Set the instructions, classes, due date, and response type.' ?></small></span><span class="classroom-task-create-toggle"><span class="classroom-task-create-open">Open</span><span class="classroom-task-create-close">Close</span></span></summary>
                <div class="classroom-task-composer-content">
                <p class="classroom-task-intro">Publish a task to your active classes, then review learner submissions here.</p>
                <form method="post" enctype="multipart/form-data" class="classroom-task-form" data-classroom-task-composer>
                    <?= csrf_field() ?><input type="hidden" name="action" value="save_teacher_task"><input type="hidden" name="task_id" value="<?= (int)($taskEditor['id'] ?? 0) ?>">
                    <label>Task type<select name="task_type"><option value="assignment"<?= (($taskEditor['task_type'] ?? '') === 'assignment' ? ' selected' : '') ?>>Assignment</option><option value="project"<?= (($taskEditor['task_type'] ?? '') === 'project' ? ' selected' : '') ?>>Project</option></select></label>
                    <label>Title<input name="title" maxlength="180" required value="<?= e((string)($taskEditor['title'] ?? '')) ?>" placeholder="e.g. Build a local food web model"></label>
                    <label>Subject <span class="optional">Optional</span><input name="subject_name" maxlength="120" value="<?= e((string)($taskEditor['subject_name'] ?? '')) ?>" placeholder="e.g. Science"></label>
                    <label>Directions<textarea name="instructions" rows="5" maxlength="30000" required placeholder="Explain the task, what learners should create, and how to submit it."><?= e((string)($taskEditor['instructions'] ?? '')) ?></textarea></label>
                    <fieldset class="classroom-task-class-picker"><legend>Assign to classes</legend><p>Only active learners in the selected classes can see this task.</p><div class="classroom-task-class-options">
                        <?php foreach ($taskData['classes'] as $class): $classId = (int)$class['id']; ?>
                            <label class="classroom-task-class-option"><input type="checkbox" name="class_ids[]" value="<?= $classId ?>"<?= in_array($classId, $taskEditorClassIds, true) ? ' checked' : '' ?>><span><b><?= e('Grade ' . $class['grade_level'] . ' · ' . $class['section_name']) ?></b><small><?= (int)$class['learner_count'] ?> active learners</small></span></label>
                        <?php endforeach; ?>
                    </div></fieldset>
                    <label>What learners can submit<select name="response_mode"><option value="any"<?= (($taskEditor['response_mode'] ?? 'any') === 'any' ? ' selected' : '') ?>>Written response, link, or file</option><option value="text"<?= (($taskEditor['response_mode'] ?? '') === 'text' ? ' selected' : '') ?>>Written response</option><option value="link"<?= (($taskEditor['response_mode'] ?? '') === 'link' ? ' selected' : '') ?>>Web link</option><option value="file"<?= (($taskEditor['response_mode'] ?? '') === 'file' ? ' selected' : '') ?>>File upload</option></select></label>
                    <div class="classroom-task-form-row"><label>Opens <span class="optional">Optional</span><input type="datetime-local" name="available_from" value="<?= e($taskFormatDatetime($taskEditor['available_from'] ?? null)) ?>"></label><label>Due date <span class="optional">Optional</span><input type="datetime-local" name="due_at" value="<?= e($taskFormatDatetime($taskEditor['due_at'] ?? null)) ?>"></label></div>
                    <div class="classroom-task-form-row"><label>Points <span class="optional">Optional</span><input type="number" name="max_points" min="0.01" max="10000" step="0.01" value="<?= e((string)($taskEditor['max_points'] ?? '')) ?>" placeholder="e.g. 20"></label><span class="classroom-task-form-hint">Scores and feedback are saved here. They are not added to the Class Record automatically.</span></div>
                    <div class="classroom-task-policy-options"><label><input type="checkbox" name="allow_late" value="1"<?= (!$taskEditor || (int)$taskEditor['allow_late'] === 1) ? ' checked' : '' ?>><span>Accept late submissions</span></label><label><input type="checkbox" name="allow_resubmit" value="1"<?= (!$taskEditor || (int)$taskEditor['allow_resubmit'] === 1) ? ' checked' : '' ?>><span>Allow resubmission before grading</span></label></div>
                    <?php require __DIR__ . '/teacher_work_resource_editor.php'; ?>
                    <div class="classroom-task-form-actions"><button class="button button-quiet" type="submit" name="task_save_intent" value="draft">Save draft</button><button class="button button-primary" type="submit" name="task_save_intent" value="publish"<?= !$taskNotificationsReady ? ' disabled title="Apply the assignment alerts migration before publishing."' : '' ?>>Save &amp; publish</button><?php if ($taskEditor): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php')) ?>">Cancel edit</a><?php endif; ?></div>
                </form>
                </div>
            </details>

            <?php require __DIR__ . '/teacher_assessment_embedded_composer_view.php'; ?>

            <section class="classroom-task-list-column" aria-label="Your classwork">
                <div class="dash-panel classroom-task-list-panel">
                    <div class="classroom-task-panel-heading"><div><p class="eyebrow">YOUR CLASSWORK</p><h3>Assignments, projects, and assessments</h3></div><span class="panel-count"><?= count($teacherWorkItems) ?> total</span></div>
                    <nav class="classroom-task-filter-bar classroom-task-teacher-filter-bar" aria-label="Filter classwork by type">
                        <?php foreach ($teacherWorkFilterLabels as $filterKey => $filterLabel): ?><a class="classroom-task-filter<?= $teacherWorkFilter === $filterKey ? ' is-active' : '' ?>" href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['work_type' => $filterKey]))) ?>"<?= $teacherWorkFilter === $filterKey ? ' aria-current="page"' : '' ?>><span><?= e($filterLabel) ?></span><b><?= (int)$teacherWorkCounts[$filterKey] ?></b></a><?php endforeach; ?>
                    </nav>
                    <?php if (!$teacherVisibleWorkItems): ?><div class="classroom-task-empty"><b><?= $teacherWorkFilter === 'all' ? 'No classwork yet' : 'No ' . e(strtolower($teacherWorkFilterLabels[$teacherWorkFilter])) . ' yet' ?></b><p><?= $teacherWorkFilter === 'all' ? 'Create an assignment, project, or assessment above and it will appear here.' : 'Choose another type or create new classwork above.' ?></p></div>
                    <?php else: ?><div class="classroom-task-list">
                        <?php foreach ($teacherVisibleWorkItems as $workRow): $workType = (string)$workRow['type']; $workItem = $workRow['item']; if ($workType === 'assessment'):
                            $savedAssessmentId = (int)$workItem['id'];
                            $savedStatus = (string)($workItem['assessment_status'] ?? 'published');
                            if (!in_array($savedStatus, ['draft', 'published'], true)) $savedStatus = 'draft';
                            $savedTosId = (int)($workItem['teacher_term_tos_id'] ?? 0);
                            $savedTosOption = $teacherAssessmentBuilderTosOptionsById[$savedTosId] ?? null;
                            $savedSubjectId = 0;
                            foreach ($teacherSubjects as $teacherSubjectOption) if (strcasecmp((string)$teacherSubjectOption['subject_name'], (string)$workItem['subject']) === 0) { $savedSubjectId = (int)$teacherSubjectOption['id']; break; }
                            $savedClassRecordUrl = $savedSubjectId > 0 ? tab_url('teacher_subject_scorebook.php?' . http_build_query(array_filter(['grade' => (string)$workItem['grade_level'], 'subject' => $savedSubjectId, 'school_year' => (string)($workItem['school_year'] ?? ''), 'period' => (string)($workItem['term_number'] ?? '')], static fn($value): bool => $value !== ''))) : '';
                            $savedDeliveryTargets = $teacherAssessmentDeliverySchemaReady ? teacher_assessment_target_class_ids($pdo, $savedAssessmentId, (int)$user['id']) : [];
                            $savedQuestionCount = count($assessmentItems[$savedAssessmentId] ?? []);
                        ?>
                            <article class="classroom-task-list-item assessment-library-item">
                                <div class="classroom-task-item-top"><span class="classroom-task-type-badge assessment-kind-badge">Assessment</span><span class="classroom-task-status status-<?= e($savedStatus) ?>"><?= e(ucfirst($savedStatus)) ?></span></div>
                                <h4><?= e((string)$workItem['title']) ?></h4>
                                <p><?= e(teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$workItem['assessment_type'])) ?> · <?= e((string)$workItem['subject'] . ' · Grade ' . (string)$workItem['grade_level']) ?><?php if (trim((string)$workItem['topic']) !== ''): ?> · <?= e((string)$workItem['topic']) ?><?php endif; ?></p>
                                <div class="classroom-task-item-meta"><span><?= e((string)$workItem['total_points']) ?> points</span><span><?= $savedQuestionCount ?> <?= $savedQuestionCount === 1 ? 'question' : 'questions' ?></span><?php if (!empty($workItem['due_date'])): ?><span>Due <?= e(date('M j, Y', strtotime((string)$workItem['due_date']))) ?></span><?php endif; ?></div>
                                <?php if ($savedTosOption): ?><small class="assessment-saved-tos-link">Linked TOS: <a href="<?= e(tab_url('teacher_tos.php?tos_id=' . $savedTosId)) ?>"><?= e($savedTosOption['title']) ?></a> · <?= e($savedTosOption['term'] . ' ' . $savedTosOption['school_year']) ?></small><?php endif; ?>
                                <div class="classroom-task-item-actions assessment-library-actions">
                                    <a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $savedAssessmentId]))) ?>">Print learner copy</a>
                                    <?php if ($teacherAssessmentBuilderSchemaReady): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $savedAssessmentId, 'key' => 1]))) ?>">Print answer key</a><?php endif; ?>
                                    <a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['assessment_id' => $savedAssessmentId]) . '#assessment-composer')) ?>">Edit</a>
                                    <?php if ($savedDeliveryTargets): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_responses.php?assessment=' . $savedAssessmentId)) ?>">Learner responses</a><?php endif; ?>
                                    <?php if ($savedStatus === 'published' && $savedClassRecordUrl !== ''): ?><a class="button button-quiet" href="<?= e($savedClassRecordUrl) ?>">Open Class Record</a><?php endif; ?>
                                    <?php if ($savedStatus === 'draft' && $savedQuestionCount > 0): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="publish_assessment_builder"><input type="hidden" name="assessment_id" value="<?= $savedAssessmentId ?>"><button class="button button-primary" type="submit" <?= !$teacherAssessmentBuilderSchemaReady ? 'disabled' : '' ?>>Publish</button></form><?php endif; ?>
                                </div>
                            </article>
                        <?php else: $task = $workItem; $taskSelected = (int)($taskData['selected_task']['id'] ?? 0) === (int)$task['id']; ?>
                            <article class="classroom-task-list-item<?= $taskSelected ? ' is-selected' : '' ?>">
                                <div class="classroom-task-item-top"><span class="classroom-task-type-badge task-type-<?= e($task['task_type']) ?>"><?= e(ucfirst((string)$task['task_type'])) ?></span><span class="classroom-task-status status-<?= e($task['status']) ?>"><?= e(ucfirst((string)$task['status'])) ?></span></div>
                                <h4><?= e($task['title']) ?></h4><p><?= e((string)($task['subject_name'] ?: 'Classroom task')) ?><?= $task['class_labels'] ? ' · ' . e((string)$task['class_labels']) : '' ?></p>
                                <div class="classroom-task-item-meta"><span><?= (int)$task['learner_count'] ?> learners</span><span><?= (int)$task['submission_count'] ?> with work</span><span><?= (int)$task['awaiting_review_count'] ?> awaiting review</span><?php if ($task['due_at']): ?><span>Due <?= e(teacher_classroom_tasks_format_datetime((string)$task['due_at'], 'M j, Y · g:i A')) ?></span><?php endif; ?></div>
                                <div class="classroom-task-item-actions"><a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?task_id=' . (int)$task['id'])) ?>"><?= $taskSelected ? 'Open review' : 'View task' ?></a>
                                    <?php if ($task['status'] === 'draft'):
                                        $opensSummary = !empty($task['available_from']) ? teacher_classroom_tasks_format_datetime((string)$task['available_from'], 'M j, Y · g:i A') : 'as soon as it is published';
                                        $dueSummary = !empty($task['due_at']) ? teacher_classroom_tasks_format_datetime((string)$task['due_at'], 'M j, Y · g:i A') : 'no due date';
                                        $responseLabels = ['any' => 'written response, link, or file', 'text' => 'written response', 'link' => 'web link', 'file' => 'file upload'];
                                        $publishSummary = 'Publish "' . (string)$task['title'] . '" (' . (string)$task['task_type'] . ') to ' . (string)($task['class_labels'] ?: 'the selected classes') . ' (' . (int)$task['learner_count'] . ' active learners)?';
                                        $publishSummary .= "\n\nLearners can start " . $opensSummary . '. Due: ' . $dueSummary . '. They can submit ' . ($responseLabels[(string)$task['response_mode']] ?? 'a response') . '. Late work is ' . ((int)$task['allow_late'] === 1 ? 'accepted' : 'not accepted') . '; resubmissions are ' . ((int)$task['allow_resubmit'] === 1 ? 'allowed before grading' : 'not allowed') . '.';
                                    ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?task_id=' . (int)$task['id'] . '#task-composer')) ?>">Edit</a><form method="post" data-classroom-task-publish data-publish-summary="<?= e($publishSummary) ?>" data-publish-title="<?= e((string)$task['title']) ?>" data-publish-type="<?= e(ucfirst((string)$task['task_type'])) ?>" data-publish-classes="<?= e((string)($task['class_labels'] ?: 'Selected classes')) ?>" data-publish-learners="<?= (int)$task['learner_count'] ?>" data-publish-opens="<?= e($opensSummary) ?>" data-publish-due="<?= e($dueSummary) ?>" data-publish-response="<?= e($responseLabels[(string)$task['response_mode']] ?? 'a response') ?>" data-publish-late="<?= (int)$task['allow_late'] === 1 ? 'Accepted' : 'Not accepted' ?>" data-publish-resubmit="<?= (int)$task['allow_resubmit'] === 1 ? 'Allowed before grading' : 'Not allowed' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="publish_teacher_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="button button-primary" type="submit"<?= !$taskNotificationsReady ? ' disabled title="Apply the assignment alerts migration before publishing."' : '' ?>>Publish</button></form>
                                    <?php elseif ($task['status'] === 'published'): ?><form method="post" data-classroom-task-close data-close-task-title="<?= e((string)$task['title']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="close_teacher_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="button button-quiet" type="submit">Close task</button></form><?php endif; ?>
                                </div>
                            </article>
                        <?php endif; endforeach; ?>
                    </div><?php endif; ?>
                </div>

                <?php if ($taskData['selected_task']): $activeTask = $taskData['selected_task']; ?>
                    <dialog class="classroom-task-view-dialog" data-classroom-task-view-dialog aria-labelledby="task-review-title">
                    <div class="classroom-task-view-scroll">
                    <section class="dash-panel classroom-task-review-panel" id="task-review">
                        <div class="classroom-task-panel-heading"><div><p class="eyebrow">SUBMISSIONS AND FEEDBACK</p><h3 id="task-review-title"><?= e($activeTask['title']) ?></h3><p><?= e((string)($activeTask['instructions'] ?? '')) ?></p></div><div class="classroom-task-view-heading-actions"><span class="classroom-task-status status-<?= e($activeTask['status']) ?>"><?= e(ucfirst((string)$activeTask['status'])) ?></span><button class="button button-quiet" type="button" data-task-view-close>Close</button></div></div>
                        <?php if ($taskData['task_classes']): ?>
                            <nav class="classroom-task-class-tabs" aria-label="Review class submissions">
                                <?php foreach ($taskData['task_classes'] as $taskClass): $classId = (int)$taskClass['id']; ?><a class="<?= $classId === (int)$taskData['selected_class_id'] ? 'is-active' : '' ?>" href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['task_id' => (int)$activeTask['id'], 'class_id' => $classId]) . '#task-review')) ?>"><?= e('Grade ' . $taskClass['grade_level'] . ' · ' . $taskClass['section_name']) ?><small><?= (int)$taskClass['learner_count'] ?> learners</small></a><?php endforeach; ?>
                            </nav>
                            <div class="classroom-task-review-summary" aria-label="Selected class submission counts"><span><b><?= (int)$reviewSummary['not_submitted'] ?></b><small>Not submitted</small></span><span><b><?= (int)$reviewSummary['submitted'] ?></b><small>Awaiting review</small></span><span><b><?= (int)$reviewSummary['returned'] ?></b><small>Returned</small></span><span><b><?= (int)$reviewSummary['graded'] ?></b><small>Graded</small></span></div>
                        <?php endif; ?>
                        <?php if (!$taskData['submissions']): ?><div class="classroom-task-empty"><b>No active learners in this class</b><p>Submission status will appear here for learners currently enrolled in the selected class.</p></div>
                        <?php else: ?><div class="classroom-task-submission-list">
                            <?php foreach ($taskData['submissions'] as $submission):
                                $submissionStatus = (string)($submission['status'] ?: 'draft');
                                $hasSubmittedResponse = in_array($submissionStatus, ['submitted', 'returned', 'graded'], true);
                            ?>
                                <article class="classroom-task-submission-card">
                                    <div class="classroom-task-submission-head"><div><h4><?= e($submission['learner_name']) ?></h4><small><?= $submission['last_submitted_at'] ? 'Last submitted ' . e(teacher_classroom_tasks_format_datetime((string)$submission['last_submitted_at'], 'M j, Y · g:i A')) : 'Has not submitted this task' ?><?php if ((int)($submission['version_number'] ?? 0) > 1): ?> · Version <?= (int)$submission['version_number'] ?><?php endif; ?></small></div><span class="classroom-task-status status-<?= e($submissionStatus) ?>"><?= e($submissionStatus === 'draft' ? 'Not submitted' : ucfirst($submissionStatus)) ?></span></div>
                                    <?php if ($hasSubmittedResponse): ?>
                                        <div class="classroom-task-submission-review-action"><button class="button button-quiet" type="button" data-task-learner-review-open>Review submission</button></div>
                                        <template data-task-learner-review-template>
                                            <div class="classroom-learner-review-response">
                                                <?php if (trim((string)($submission['response_text'] ?? '')) !== ''): ?><div class="classroom-task-response-text"><?= nl2br(e((string)$submission['response_text'])) ?></div><?php endif; ?>
                                                <?php if (trim((string)($submission['response_url'] ?? '')) !== ''): ?><p class="classroom-task-response-link"><a href="<?= e((string)$submission['response_url']) ?>" target="_blank" rel="noopener noreferrer">Open learner link <span aria-hidden="true">&#8599;</span></a></p><?php endif; ?>
                                                <?php if (!empty($submission['storage_filename'])): ?><p class="classroom-task-response-file"><a href="<?= e(tab_url('task_submission_file.php?version=' . (int)$submission['version_id'])) ?>">Download <?= e((string)$submission['original_filename']) ?></a><?php if ($submission['file_size']): ?><small><?= e(number_format((int)$submission['file_size'] / 1048576, 2)) ?> MB</small><?php endif; ?></p><?php endif; ?>
                                                <?php if (trim((string)($submission['response_text'] ?? '')) === '' && trim((string)($submission['response_url'] ?? '')) === '' && empty($submission['storage_filename'])): ?><p class="classroom-task-draft-note">No written response, link, or file was attached.</p><?php endif; ?>
                                                <form method="post" class="classroom-task-review-form" id="submission-<?= (int)$submission['id'] ?>"><?= csrf_field() ?><input type="hidden" name="action" value="review_teacher_task_submission"><input type="hidden" name="task_id" value="<?= (int)$activeTask['id'] ?>"><input type="hidden" name="class_id" value="<?= (int)$taskData['selected_class_id'] ?>"><input type="hidden" name="submission_id" value="<?= (int)$submission['id'] ?>">
                                                    <label>Feedback<textarea name="feedback" rows="3" maxlength="10000" placeholder="Give useful feedback the learner can act on."><?= e((string)($submission['feedback'] ?? '')) ?></textarea></label>
                                                    <div class="classroom-task-review-actions"><label>Score<?php if ($activeTask['max_points'] !== null): ?><small> / <?= e((string)$activeTask['max_points']) ?></small><?php endif; ?><input type="number" name="score" min="0" max="<?= e((string)($activeTask['max_points'] ?? 10000)) ?>" step="0.01" value="<?= $submission['score'] !== null ? e((string)$submission['score']) : '' ?>" placeholder="Optional"></label><button class="button button-primary" type="submit" name="review_action" value="graded">Save grade</button><button class="button button-quiet" type="submit" name="review_action" value="returned"<?= !$taskNotificationsReady ? ' disabled title="Apply the assignment alerts migration before returning work."' : '' ?>>Return for revision</button></div>
                                                </form>
                                            </div>
                                        </template>
                                    <?php else: ?><p class="classroom-task-draft-note">This learner has not submitted a response yet.</p><?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div><?php endif; ?>
                    </section>
                    </div>
                    </dialog>
                    <dialog class="classroom-learner-review-dialog" data-classroom-learner-review-dialog data-task-title="<?= e((string)$activeTask['title']) ?>" aria-labelledby="classroom-learner-review-title" aria-describedby="classroom-learner-review-meta">
                        <div class="classroom-learner-review-shell">
                            <header class="classroom-learner-review-heading"><div><p class="eyebrow">LEARNER SUBMISSION</p><h2 id="classroom-learner-review-title" data-classroom-learner-review-title></h2><p id="classroom-learner-review-meta" data-classroom-learner-review-meta></p></div><button class="button button-quiet" type="button" data-classroom-learner-review-close>Close</button></header>
                            <div class="classroom-learner-review-body" data-classroom-learner-review-body></div>
                        </div>
                    </dialog>
                <?php endif; ?>

            </section>
        </section>
    <?php endif; ?>
    <?php if ($taskData['ready'] && $taskData['classes']): ?>
        <dialog class="classroom-task-publish-dialog" data-classroom-task-publish-dialog aria-labelledby="classroom-task-publish-title" aria-describedby="classroom-task-publish-description">
            <div class="classroom-task-publish-content">
                <div class="classroom-task-publish-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5"/><path d="M5 13v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5"/></svg></div>
                <p class="eyebrow">REVIEW BEFORE SHARING</p>
                <h2 id="classroom-task-publish-title">Publish this task?</h2>
                <p class="classroom-task-publish-description" id="classroom-task-publish-description">Check who will receive it and what learners can submit.</p>
                <div class="classroom-task-publish-name"><span data-publish-type>Assignment</span><b data-publish-title></b></div>
                <dl class="classroom-task-publish-details">
                    <div><dt>Classes</dt><dd data-publish-classes></dd></div>
                    <div><dt>Active learners</dt><dd data-publish-learners></dd></div>
                    <div><dt>Opens</dt><dd data-publish-opens></dd></div>
                    <div><dt>Due</dt><dd data-publish-due></dd></div>
                    <div><dt>Submission</dt><dd data-publish-response></dd></div>
                    <div><dt>Late work</dt><dd data-publish-late></dd></div>
                    <div><dt>Resubmission</dt><dd data-publish-resubmit></dd></div>
                </dl>
                <p class="classroom-task-publish-note">Publishing sends an in-app alert to the active learners in these classes. If the task has a future opening date, learners can open it on that date.</p>
                <div class="classroom-task-publish-actions"><button class="button button-quiet" type="button" data-publish-cancel>Go back</button><button class="button button-primary" type="button" data-publish-confirm>Publish assignment</button></div>
            </div>
        </dialog>
        <dialog class="classroom-task-publish-dialog classroom-task-close-dialog" data-classroom-task-close-dialog aria-labelledby="classroom-task-close-title" aria-describedby="classroom-task-close-description">
            <div class="classroom-task-publish-content">
                <div class="classroom-task-close-mark" aria-hidden="true">!</div>
                <p class="eyebrow">CONFIRM CLOSURE</p>
                <h2 id="classroom-task-close-title">Close this task?</h2>
                <p class="classroom-task-publish-description" id="classroom-task-close-description">Learners will keep the task history, but they will no longer be able to submit new work.</p>
                <div class="classroom-task-publish-name"><span>Task</span><b data-close-task-title></b></div>
                <div class="classroom-task-publish-actions"><button class="button button-quiet" type="button" data-close-task-cancel>Keep task open</button><button class="button button-primary" type="button" data-close-task-confirm>Close task</button></div>
            </div>
        </dialog>
    <?php endif; ?>
</div>
