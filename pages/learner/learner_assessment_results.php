<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_report_data.php';

$pageContext = learner_page_context('learner_assessment_results.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$reportData = learner_report_data($pdo, (int)$user['id']);
$scoreRows = $reportData['score_rows'];
$pageTitle = 'Assessment Results';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="assessment-results">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY REPORTS</p><h2>Assessment results</h2><p>Review scores from your quizzes, exams, and classroom activities.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <section class="dash-panel" id="learner-scores">
                    <div class="panel-heading"><div><p class="eyebrow">RECENT SCORES</p><h2>Subject and assessment scores</h2></div><span class="panel-count"><?= count($scoreRows) ?> recent scores</span></div>
                    <?php if (!$scoreRows): ?>
                        <div class="empty-state"><span class="empty-state-icon" aria-hidden="true">&#10033;</span><b>Your results will show up here</b><p>Scores from quizzes, exams, and other subject activities appear here.</p></div>
                    <?php else: ?>
                        <div class="result-list"><?php foreach ($scoreRows as $row): $pct = (float)$row['total_points'] > 0 ? ((float)$row['score'] / (float)$row['total_points']) * 100 : 0; ?><article class="result-row"><span class="result-mark <?= $pct >= 75 ? 'result-good' : 'result-calm' ?>" aria-hidden="true"><?= $pct >= 75 ? '&#8599;' : '&#8226;' ?></span><div class="result-main"><b><?= e($row['title']) ?></b><small><?= e($row['subject']) ?> &middot; <?= e(ucfirst($row['assessment_type'])) ?></small></div><span class="result-score"><?= e((string)$row['score']) ?><small>/ <?= e((string)$row['total_points']) ?></small></span></article><?php endforeach; ?></div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
