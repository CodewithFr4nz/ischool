<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_streaks.php';
require_once dirname(__DIR__, 2) . '/includes/learner_daily_quests.php';

$pageContext = learner_page_context('learner_streak.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$streakSchemaReady = learner_streak_schema_ready($pdo);
$currentStreakDays = 0;
$streakClassrooms = [];
$streakRankings = [];
$learnerDailyQuestContext = ['ready' => false];
$pageTitle = 'Daily Streak';

if ($streakSchemaReady) {
    try {
        $currentStreakDays = learner_streak_current_days($pdo, (int)$user['id']);
        $streakClassrooms = learner_streak_classrooms_for_learner($pdo, (int)$user['id']);
        foreach ($streakClassrooms as $classroom) {
            $streakRankings[(int)$classroom['id']] = learner_streak_classroom_rankings($pdo, (int)$classroom['id'], (int)$user['id']);
        }
    } catch (Throwable) {
        $streakSchemaReady = false;
        $error = 'Your streak details could not be loaded right now. Please try again later.';
    }
}
try {
    $learnerDailyQuestContext = learner_daily_quest_context($pdo, (int)$user['id']);
} catch (Throwable) {
    $learnerDailyQuestContext = ['ready' => false];
}

include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page learner-streak-page" data-learner-page="streak">
    <div class="wrap teacher-dashboard-wrap">
        <div class="learner-streak-heading">
            <p class="eyebrow">YOUR LEARNING MOMENTUM</p>
            <h1>Daily Streak</h1>
            <p>Complete classwork, open a learning resource, or visit your dashboard each day. If you miss a stretch, today’s quest can help restore your streak.</p>
        </div>

        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>

                <?php if (!$streakSchemaReady): ?>
                    <div class="learner-streak-setup-note" role="status">
                        <b>Streak tracking is not set up yet.</b>
                        <span>Apply <code>database/migrate_learner_streak_engagement.sql</code> after the learner streak, assessment delivery, classroom task, and daily quest updates to enable activity-based streaks.</span>
                    </div>
                <?php endif; ?>

                <section class="learner-streak-hero" aria-label="Current learner streak">
                    <span class="learner-streak-flame" aria-hidden="true"><svg viewBox="0 0 40 48"><path d="M23.1 2.5c1.4 8.2-2.8 10.4-5.7 14.8-2.1-2.1-3-4.7-2.5-7.8C8.8 14.2 4.8 21.1 5.2 28.2 5.7 38 12.3 45 21.1 45c8.1 0 13.7-5.9 13.7-14.3 0-7.9-4.3-14.8-11.7-28.2Z" fill="#ff6947"/><path d="M21.5 19.1c.7 4.2-3.2 6.2-4.2 9.4-1.2 3.8.8 8.1 4.5 8.1 3.1 0 5.3-2.6 5.3-6.3 0-3.6-1.8-6.8-5.6-11.2Z" fill="#ffc33e"/></svg></span>
                    <div class="learner-streak-hero-copy">
                        <p class="eyebrow">CURRENT STREAK</p>
                        <h2><b data-learner-streak-count><?= $streakSchemaReady ? $currentStreakDays : '—' ?></b> <span data-learner-streak-unit><?= $currentStreakDays === 1 ? 'day' : 'days' ?></span></h2>
                        <p>Complete classwork, open a learning resource, or visit your dashboard to earn today’s activity day.</p>
                    </div>
                    <span class="learner-streak-unlimited">No day limit</span>
                </section>

                <div class="learner-streak-panels">
                    <?php $learnerDailyQuestVariant = 'page'; include dirname(__DIR__, 2) . '/includes/learner_daily_quest_view.php'; ?>

                    <section class="learner-streak-rankings" aria-labelledby="learner-streak-rankings-title">
                        <div class="learner-streak-section-heading">
                            <div><p class="eyebrow">CLASSROOM LEADERBOARD</p><h2 id="learner-streak-rankings-title">Streak rankings</h2></div>
                            <span class="learner-streak-live-label"><i aria-hidden="true"></i> Current</span>
                        </div>
                        <?php if (!$streakClassrooms): ?>
                            <div class="learner-streak-empty"><b>No classroom rankings yet</b><p>Rankings will appear here when your teacher adds you to a classroom.</p></div>
                        <?php else: ?>
                            <div class="learner-streak-class-list">
                                <?php foreach ($streakClassrooms as $classroom): $classId = (int)$classroom['id']; $classRows = $streakRankings[$classId] ?? []; ?>
                                    <section class="learner-streak-class-card" aria-labelledby="learner-streak-class-<?= $classId ?>">
                                        <header class="learner-streak-class-heading">
                                            <div><p class="eyebrow"><?= e((string)$classroom['grade_level']) ?> · <?= e((string)$classroom['section_name']) ?></p><h3 id="learner-streak-class-<?= $classId ?>"><?= e((string)$classroom['class_name']) ?></h3></div>
                                            <span><?= count($classRows) ?> <?= count($classRows) === 1 ? 'learner' : 'learners' ?></span>
                                        </header>
                                        <?php if (!$classRows): ?>
                                            <p class="learner-streak-empty-inline">No active learners are listed in this classroom yet.</p>
                                        <?php else: ?>
                                            <ol class="learner-streak-rank-list">
                                                <?php foreach ($classRows as $row): ?>
                                                    <li class="learner-streak-rank-row<?= !empty($row['is_current_learner']) ? ' is-you' : '' ?>">
                                                        <span class="learner-streak-rank-number" aria-label="Rank <?= (int)$row['rank'] ?>"><?= (int)$row['rank'] ?></span>
                                                        <span class="learner-streak-rank-avatar" aria-hidden="true"><?= e(initials((string)$row['full_name'])) ?></span>
                                                        <span class="learner-streak-rank-name"><b><?= e((string)$row['full_name']) ?></b><?php if (!empty($row['is_current_learner'])): ?><small>You</small><?php endif; ?></span>
                                                        <span class="learner-streak-rank-days"><b><?= (int)$row['streak_days'] ?></b><small><?= (int)$row['streak_days'] === 1 ? 'day' : 'days' ?></small></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ol>
                                        <?php endif; ?>
                                    </section>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
