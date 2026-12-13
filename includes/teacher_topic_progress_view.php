<?php
$topicProgressReady = teacher_lesson_plan_progress_schema_ready($pdo);
$topicProgressApprovalReady = teacher_lesson_plan_progress_approval_ready($pdo);
$topicProgressPlans = $topicProgressReady && $topicProgressApprovalReady ? teacher_lesson_plan_progress_plans($pdo, (int)$user['id']) : [];
$topicProgressSummary = $topicProgressReady && $topicProgressApprovalReady ? teacher_lesson_plan_progress_summary($pdo, (int)$user['id']) : [
    'total_topics' => 0,
    'discussed_topics' => 0,
    'in_progress_topics' => 0,
    'percent' => null,
];
$topicProgressError = (string)($_SESSION['teacher_topic_progress_error'] ?? '');
unset($_SESSION['teacher_topic_progress_error']);
$topicSavedAction = (string)($_GET['saved'] ?? '');
$topicSavedMessages = [
    'topic-added' => 'Topic added to the lesson plan.',
    'topic-updated' => 'Topic updated.',
    'topic-deleted' => 'Topic removed from the lesson plan.',
    'discussed' => 'Topic marked as discussed.',
    'reopened' => 'Topic returned to in progress.',
];
$topicFilterLabels = ['all' => 'All topics', 'in_progress' => 'In progress', 'discussed' => 'Discussed'];
$topicFilter = (string)($_GET['topic_status'] ?? 'all');
if (!isset($topicFilterLabels[$topicFilter])) $topicFilter = 'all';
$topicTotal = (int)$topicProgressSummary['total_topics'];
$topicDiscussed = (int)$topicProgressSummary['discussed_topics'];
$topicInProgress = (int)$topicProgressSummary['in_progress_topics'];
$topicOverallPercent = $topicProgressSummary['percent'] === null ? 0 : (float)$topicProgressSummary['percent'];
$topicVisiblePlans = [];
foreach ($topicProgressPlans as $plan) {
    $visibleTopics = array_values(array_filter($plan['topics'], static function (array $topic) use ($topicFilter): bool {
        if ($topicFilter === 'all') return true;
        $isDiscussed = !empty($topic['discussed_on']);
        return $topicFilter === 'discussed' ? $isDiscussed : !$isDiscussed;
    }));
    if ($visibleTopics || $topicFilter === 'all') {
        $plan['visible_topics'] = $visibleTopics;
        $topicVisiblePlans[] = $plan;
    }
}
$topicVisibleSubjectGroups = [];
foreach ($topicVisiblePlans as $plan) {
    $subjectName = trim((string)$plan['subject']) ?: 'Other subjects';
    $topicVisibleSubjectGroups[$subjectName][] = $plan;
}
?>
<section class="topic-plan-progress-page" aria-labelledby="topic-progress-title" data-topic-progress-page data-topic-save-url="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" data-topic-filter="<?= e($topicFilter) ?>">
    <header class="topic-progress-hero">
        <span class="topic-progress-hero-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 8 4-8 4-8-4 8-4Z"/><path d="m4 11 8 4 8-4M4 15l8 4 8-4"/></svg></span>
        <div><p class="eyebrow">TEACHING COVERAGE</p><h1 id="topic-progress-title">Topic progress</h1><p>Track topics in lesson plans reviewed by your subject coordinator and approved by the school head.</p></div>
    </header>

    <?php if ($topicProgressError !== ''): ?><div class="inline-hint" role="alert"><?= e($topicProgressError) ?></div><?php endif; ?>
    <?php if (isset($topicSavedMessages[$topicSavedAction])): ?><div class="inline-hint topic-progress-success" role="status"><?= e($topicSavedMessages[$topicSavedAction]) ?></div><?php endif; ?>
    <div class="topic-progress-live-message" data-topic-live-message role="status" aria-live="polite" hidden></div>

    <?php if (!$topicProgressReady): ?>
        <section class="dash-panel topic-progress-unavailable"><span class="topic-progress-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><div><h2>Topic progress needs a database update</h2><p>Apply or rerun <code>database/migrate_teacher_topic_progress.sql</code> to track lesson plan topics.</p></div></section>
    <?php elseif (!$topicProgressApprovalReady): ?>
        <section class="dash-panel topic-progress-unavailable"><span class="topic-progress-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><div><h2>Lesson-plan approval needs a database update</h2><p>Apply <code>database/migrate_lesson_plan_approval_workflow.sql</code> so Topic Progress can identify plans reviewed by a coordinator and finally approved by the school head.</p></div></section>
    <?php else: ?>
        <section class="topic-progress-overview" aria-label="Lesson topic progress summary">
            <article class="topic-progress-stat-card topic-progress-stat-total">
                <span class="topic-progress-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="3.5" width="14" height="18" rx="2"/><path d="M9 3.5v3h6v-3M8.5 11h7m-7 4h7"/></svg></span>
                <span class="topic-progress-stat-copy"><small>Total topics</small><strong data-topic-stat="total"><?= $topicTotal ?></strong><span>across approved lesson plans</span></span>
            </article>
            <article class="topic-progress-stat-card topic-progress-stat-discussed">
                <span class="topic-progress-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m5 12.5 4.4 4.2L19 7"/></svg></span>
                <span class="topic-progress-stat-copy"><small>Discussed</small><strong data-topic-stat="discussed"><?= $topicDiscussed ?></strong><span>topics completed</span></span>
            </article>
            <article class="topic-progress-stat-card topic-progress-stat-active">
                <span class="topic-progress-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20 11.5a8 8 0 1 1-2.35-5.65"/><path d="M20 4v5h-5"/></svg></span>
                <span class="topic-progress-stat-copy"><small>In progress</small><strong data-topic-stat="in-progress"><?= $topicInProgress ?></strong><span>topics still to teach</span></span>
            </article>
            <article class="topic-progress-overall-card">
                <div class="topic-progress-overall-heading"><span><small>Overall topic coverage</small><strong data-topic-overall-percent><?= e(number_format($topicOverallPercent, 0)) ?>%</strong></span><span data-topic-overall-ratio><?= $topicDiscussed ?> of <?= $topicTotal ?> topics</span></div>
                <div class="topic-progress-overall-track" role="progressbar" aria-label="Overall topic discussion progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string)$topicOverallPercent) ?>" data-topic-overall-track><span style="width: <?= e((string)$topicOverallPercent) ?>%" data-topic-overall-fill></span></div>
            </article>
        </section>

        <section class="topic-progress-topics-panel" aria-labelledby="lesson-topics-title">
            <header class="topic-progress-topics-heading">
                <span class="topic-progress-list-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span>
                <div class="topic-progress-topics-title"><h2 id="lesson-topics-title">Lesson plans and topics</h2><p>Each plan starts with its saved topic. Add as many more topics as your lesson calls for.</p></div>
                <div class="topic-progress-topics-tools">
                    <form method="get" class="topic-progress-filter-form">
                        <?php if (isset($_GET['section'])): ?><input type="hidden" name="section" value="<?= e((string)$_GET['section']) ?>"><?php endif; ?>
                        <label class="visually-hidden" for="topic-progress-filter">Filter lesson topics</label>
                        <select id="topic-progress-filter" name="topic_status"><?php foreach ($topicFilterLabels as $filterValue => $filterLabel): ?><option value="<?= e($filterValue) ?>" <?= $topicFilter === $filterValue ? 'selected' : '' ?>><?= e($filterLabel) ?></option><?php endforeach; ?></select>
                        <button type="submit" class="button button-quiet">Filter</button>
                    </form>
                </div>
            </header>

            <?php if (!$topicProgressPlans): ?>
                <div class="topic-progress-empty-state"><span class="topic-progress-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><b>No approved lesson plans to track yet</b><p>Only plans reviewed by the subject coordinator and approved by the school head appear here.</p><a class="button button-primary" href="<?= e(tab_url('teacher_lessons.php')) ?>">View lesson plans</a></div>
            <?php elseif (!$topicVisiblePlans): ?>
                <div class="topic-progress-empty-state"><b>No <?= e(strtolower($topicFilterLabels[$topicFilter])) ?> topics</b><p>Choose another filter to view the rest of your lesson topics.</p></div>
            <?php else: ?>
                <?php if ($topicFilter !== 'all'): ?><div class="topic-progress-empty-state" data-topic-filter-empty hidden><b>No <?= e(strtolower($topicFilterLabels[$topicFilter])) ?> topics</b><p>Choose another filter to view the rest of your lesson topics.</p></div><?php endif; ?>
                <div class="topic-subject-groups">
                <?php foreach ($topicVisibleSubjectGroups as $subjectName => $subjectPlans): ?>
                    <section class="topic-subject-group" data-subject-group>
                        <header class="topic-subject-group-heading"><h3><?= e($subjectName) ?></h3><span><?= count($subjectPlans) ?> lesson plan<?= count($subjectPlans) === 1 ? '' : 's' ?></span></header>
                        <div class="topic-plan-progress-list">
                    <?php foreach ($subjectPlans as $plan):
                        $lessonDate = !empty($plan['lesson_date']) ? date('M j, Y', strtotime((string)$plan['lesson_date'])) : 'Date not set';
                        $planTopicCount = count($plan['topics']);
                        $planDiscussedCount = count(array_filter($plan['topics'], static fn(array $topic): bool => !empty($topic['discussed_on'])));
                        $planPercent = $planTopicCount > 0 ? round($planDiscussedCount * 100 / $planTopicCount, 1) : 0;
                        $topicNumberById = [];
                        foreach ($plan['topics'] as $topicIndex => $allPlanTopic) $topicNumberById[(int)$allPlanTopic['id']] = $topicIndex + 1;
                    ?>
                        <article class="topic-plan-progress-card" data-plan-card data-plan-id="<?= (int)$plan['id'] ?>">
                            <div class="topic-plan-card-heading">
                                <span class="topic-plan-progress-topic-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>
                                <div class="topic-plan-card-title">
                                    <p class="topic-plan-progress-meta"><?= e($plan['subject']) ?> <span aria-hidden="true">·</span> Grade <?= e($plan['grade_level']) ?> <span aria-hidden="true">·</span> <?= e($lessonDate) ?></p>
                                    <h3><?= e($plan['title']) ?></h3>
                                    <?php if (trim($plan['topic']) !== ''): ?><p class="topic-plan-parent-topic">Lesson plan focus: <?= e($plan['topic']) ?></p><?php endif; ?>
                                </div>
                                <div class="topic-plan-coverage">
                                    <div class="topic-plan-coverage-label"><strong data-plan-topic-ratio><?= $planTopicCount > 0 ? $planDiscussedCount . ' of ' . $planTopicCount : 'No topics yet' ?></strong><small><?= $planTopicCount > 0 ? 'topics discussed' : 'for this lesson plan' ?></small></div>
                                    <div class="topic-plan-coverage-track" role="progressbar" aria-label="<?= e($plan['title']) ?> topic coverage" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string)$planPercent) ?>" data-plan-topic-track><span style="width: <?= e((string)$planPercent) ?>%" data-plan-topic-fill></span></div>
                                </div>
                            </div>

                            <div class="topic-plan-topic-list">
                                <?php if (!$plan['visible_topics']): ?><div class="topic-plan-empty-topics">No topics are attached to this lesson plan yet. Add one below to start tracking progress.</div><?php endif; ?>
                                <?php foreach ($plan['visible_topics'] as $index => $topic):
                                    $isDiscussed = !empty($topic['discussed_on']);
                                    $discussedDate = $isDiscussed ? date('M j, Y', strtotime((string)$topic['discussed_on'])) : '';
                                    $topicNumber = $topicNumberById[(int)$topic['id']] ?? ($index + 1);
                                ?>
                                    <article class="topic-plan-topic-row<?= $isDiscussed ? ' is-discussed' : '' ?>" data-topic-row data-topic-id="<?= (int)$topic['id'] ?>" data-topic-discussed="<?= $isDiscussed ? '1' : '0' ?>">
                                        <div class="topic-plan-topic-main">
                                            <span class="topic-plan-topic-number">Topic <?= $topicNumber ?></span>
                                            <h4 data-topic-name><?= e($topic['topic']) ?></h4>
                                            <small data-topic-date><?= $isDiscussed ? 'Discussed on ' . e($discussedDate) : 'Not marked as discussed yet' ?></small>
                                        </div>
                                        <span class="topic-plan-progress-status<?= $isDiscussed ? ' is-discussed' : ' is-in-progress' ?>" data-topic-status><span aria-hidden="true"><?= $isDiscussed ? '✓' : '◷' ?></span><?= $isDiscussed ? 'Discussed' : 'In progress' ?></span>
                                        <div class="topic-plan-topic-actions">
                                            <form method="post" action="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" data-topic-status-form>
                                                <?= csrf_field() ?><input type="hidden" name="topic_id" value="<?= (int)$topic['id'] ?>"><input type="hidden" name="action" value="<?= $isDiscussed ? 'undo_discussed' : 'mark_discussed' ?>">
                                                <button class="button <?= $isDiscussed ? 'button-quiet' : 'button-primary' ?>" type="submit" data-topic-status-button><?= $isDiscussed ? 'Reopen topic' : 'Mark discussed' ?></button>
                                            </form>
                                            <details class="topic-plan-edit-details">
                                                <summary>Edit</summary>
                                                <form method="post" action="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" class="topic-plan-edit-form">
                                                    <?= csrf_field() ?><input type="hidden" name="action" value="update_topic"><input type="hidden" name="topic_id" value="<?= (int)$topic['id'] ?>">
                                                    <label><span class="visually-hidden">Topic name</span><input type="text" name="topic_text" maxlength="180" required value="<?= e($topic['topic']) ?>"></label>
                                                    <button class="button button-quiet" type="submit">Save</button>
                                                </form>
                                            </details>
                                            <form method="post" action="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" onsubmit="return confirm('Delete this topic from the lesson plan?')" data-topic-delete-form>
                                                <?= csrf_field() ?><input type="hidden" name="action" value="delete_topic"><input type="hidden" name="topic_id" value="<?= (int)$topic['id'] ?>"><button class="button button-quiet topic-plan-delete-button" type="submit">Delete</button>
                                            </form>
                                        </div>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <div class="topic-plan-presentation-link">
                                <div><strong><?= !empty($plan['presentation_filename']) ? 'Slide deck saved' : 'No slide deck yet' ?></strong><small><?= !empty($plan['presentation_filename']) ? (!empty($plan['presentation_reviewed_at']) ? 'Reviewed ' . e(date('M j, Y', strtotime((string)$plan['presentation_reviewed_at']))) . ' · Topic generation is ready on the deck review page.' : 'Review the saved slides to unlock topic generation on the deck review page.') : 'Create and save a deck first. Then review it to unlock topic generation.' ?></small></div>
                                <a class="button <?= !empty($plan['presentation_filename']) ? 'button-quiet' : 'button-primary' ?>" href="<?= e(tab_url('teacher_lesson_presentation.php?lesson_plan_id=' . (int)$plan['id'] . (!empty($plan['presentation_filename']) ? '&mode=review' : '') . '&return_to=topic_progress')) ?>"><?= !empty($plan['presentation_filename']) ? 'Review slide deck' : 'Create slide deck' ?></a>
                            </div>

                            <details class="topic-plan-add-details">
                                <summary><span aria-hidden="true">＋</span> Add topic to this lesson plan</summary>
                                <form method="post" action="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" class="topic-plan-add-form">
                                    <?= csrf_field() ?><input type="hidden" name="action" value="add_topic"><input type="hidden" name="lesson_plan_id" value="<?= (int)$plan['id'] ?>">
                                    <label><span>Topic name</span><input type="text" name="topic_text" maxlength="180" required placeholder="Enter another topic for this plan"></label>
                                    <button class="button button-primary" type="submit">Add topic</button>
                                </form>
                            </details>
                        </article>
                    <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <dialog class="topic-delete-dialog" data-topic-delete-dialog aria-labelledby="topic-delete-title" aria-describedby="topic-delete-description">
            <div class="topic-delete-dialog-content">
                <span class="topic-delete-dialog-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6m4-6v6M5.5 7l1 13h11l1-13M9 7V4h6v3"/></svg></span>
                <p class="eyebrow">DELETE TOPIC</p>
                <h2 id="topic-delete-title">Delete this topic?</h2>
                <p id="topic-delete-description">This will remove <strong data-topic-delete-name>this topic</strong> from the lesson plan. This action cannot be undone.</p>
                <div class="topic-delete-dialog-actions">
                    <button class="button button-quiet" type="button" data-topic-delete-cancel>Cancel</button>
                    <button class="button topic-delete-confirm" type="button" data-topic-delete-confirm>Delete Topic</button>
                </div>
            </div>
        </dialog>
        <script src="assets/js/topic-progress.js?v=<?= filemtime(__DIR__ . '/../assets/js/topic-progress.js') ?>" defer></script>
    <?php endif; ?>
</section>
