<?php
$schoolHeadTopicProgress = teacher_topic_progress_school_summary($pdo, (string)($user['school_id'] ?? ''));
$topicProgressTeacherId = filter_var($_GET['teacher_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$topicProgressTeacherId = $topicProgressTeacherId === false ? 0 : (int)$topicProgressTeacherId;
$selectedTopicTeacher = null;
$selectedTopicPlans = [];
if ($topicProgressTeacherId > 0 && !empty($schoolHeadTopicProgress['ready'])) {
    foreach ($schoolHeadTopicProgress['teachers'] as $teacherRow) {
        if ((int)$teacherRow['teacher_id'] === $topicProgressTeacherId) {
            $selectedTopicTeacher = $teacherRow;
            break;
        }
    }
    if ($selectedTopicTeacher) $selectedTopicPlans = teacher_lesson_plan_progress_plans($pdo, $topicProgressTeacherId);
}
?>
<section class="dash-panel school-topic-progress-page" aria-labelledby="school-topic-progress-page-title">
    <div class="panel-heading">
        <div><p class="eyebrow">TEACHING COVERAGE</p><h2 id="school-topic-progress-page-title">Topic progress by teacher</h2><p>Coverage includes topics from lesson plans reviewed by a subject coordinator and approved by the school head. It does not measure learner mastery.</p></div>
        <?php if ($selectedTopicTeacher): ?><a class="button button-quiet" href="<?= e(tab_url($schoolHeadPages['teaching-progress']['file'])) ?>">All teachers</a><?php endif; ?>
    </div>
    <?php if (empty($schoolHeadTopicProgress['ready'])): ?>
        <div class="inline-hint"><b>Teaching progress is unavailable.</b><p>Confirm this school-head account has a school ID, then apply <code>database/migrate_teacher_topic_progress.sql</code> and <code>database/migrate_lesson_plan_approval_workflow.sql</code>.</p></div>
    <?php elseif ($selectedTopicTeacher): ?>
        <div class="school-topic-teacher-summary"><div><p class="eyebrow">TEACHER</p><h3><?= e($selectedTopicTeacher['teacher_name']) ?></h3></div><div class="school-topic-metrics"><span><b><?= (int)$selectedTopicTeacher['total_topics'] ?></b><small>topics tracked</small></span><span><b><?= (int)$selectedTopicTeacher['discussed_topics'] ?>/<?= (int)$selectedTopicTeacher['total_topics'] ?></b><small>topics discussed</small></span><span><b><?= $selectedTopicTeacher['percent'] === null ? '—' : e(number_format((float)$selectedTopicTeacher['percent'], 0) . '%') ?></b><small>coverage</small></span></div></div>
        <?php if (!$selectedTopicPlans): ?><div class="empty-state compact-empty"><b>No approved lesson plans yet</b><p>Only plans reviewed by the subject coordinator and approved by the school head appear here.</p></div><?php else: ?>
            <div class="school-topic-plan-list">
                <?php foreach ($selectedTopicPlans as $plan):
                    $lessonDate = !empty($plan['lesson_date']) ? date('M j, Y', strtotime((string)$plan['lesson_date'])) : 'Date not set';
                    $planTotal = count($plan['topics']);
                    $planDiscussed = count(array_filter($plan['topics'], static fn(array $topic): bool => !empty($topic['discussed_on'])));
                    $planPercent = $planTotal > 0 ? round($planDiscussed * 100 / $planTotal, 1) : 0;
                ?>
                    <article class="topic-progress-card school-topic-plan-card">
                        <div class="topic-progress-card-head"><div><p class="eyebrow"><?= e($plan['subject']) ?> · Grade <?= e($plan['grade_level']) ?> · <?= e($lessonDate) ?></p><h3><?= e($plan['title']) ?></h3><?php if (trim($plan['topic']) !== ''): ?><p class="topic-progress-meta">Lesson plan focus: <?= e($plan['topic']) ?></p><?php endif; ?></div><span class="topic-progress-count"><?= $planDiscussed ?>/<?= $planTotal ?> topics</span></div>
                        <div class="topic-progress-track" role="progressbar" aria-label="<?= e($plan['title']) ?> topic coverage" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string)$planPercent) ?>"><span style="width: <?= e((string)$planPercent) ?>%"></span></div>
                        <ul class="school-topic-plan-topics">
                            <?php foreach ($plan['topics'] as $topic): $isDiscussed = !empty($topic['discussed_on']); ?>
                                <li><span><?= e($topic['topic']) ?></span><small class="topic-plan-progress-status<?= $isDiscussed ? ' is-discussed' : ' is-in-progress' ?>"><?= $isDiscussed ? 'Discussed' : 'In progress' ?><?= $isDiscussed ? ' · ' . e(date('M j, Y', strtotime((string)$topic['discussed_on']))) : '' ?></small></li>
                            <?php endforeach; ?>
                        </ul>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php elseif (!$schoolHeadTopicProgress['teachers']): ?>
        <div class="empty-state compact-empty"><b>No active teachers found</b><p>Teacher coverage will appear here when lesson plans are approved by the school head.</p></div>
    <?php else: ?>
        <div class="table-wrap"><table class="school-topic-progress-table"><thead><tr><th>Teacher</th><th>Topics</th><th>Topics discussed</th><th>Coverage</th><th>Last discussion</th></tr></thead><tbody>
            <?php foreach ($schoolHeadTopicProgress['teachers'] as $teacherRow): ?><tr><td><a class="school-topic-teacher-link" href="<?= e(tab_url($schoolHeadPages['teaching-progress']['file'] . '?teacher_id=' . (int)$teacherRow['teacher_id'])) ?>"><?= e($teacherRow['teacher_name']) ?></a></td><td><?= (int)$teacherRow['total_topics'] ?></td><td><?= (int)$teacherRow['discussed_topics'] ?> / <?= (int)$teacherRow['total_topics'] ?></td><td><?php if ($teacherRow['percent'] === null): ?><span class="topic-progress-not-started">No topics yet</span><?php else: ?><div class="school-topic-progress-cell"><strong><?= e(number_format((float)$teacherRow['percent'], 0)) ?>%</strong><div class="topic-progress-track"><span style="width: <?= e((string)$teacherRow['percent']) ?>%"></span></div></div><?php endif; ?></td><td><?= $teacherRow['last_discussed'] ? e(date('M j, Y', strtotime((string)$teacherRow['last_discussed']))) : '—' ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</section>
