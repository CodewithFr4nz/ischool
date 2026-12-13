<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_report_data.php';

$pageContext = learner_page_context('learner_academic_grades.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$reportData = learner_report_data($pdo, (int)$user['id']);
$gradeRows = $reportData['grade_rows'];
$pageTitle = 'Academic Grades';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="academic-grades">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY REPORTS</p><h2>Academic grades</h2><p>Official grades shared by your teachers for each marking period.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <section class="dash-panel grade-record-panel" id="learner-grades">
                    <div class="panel-heading"><div><p class="eyebrow">OFFICIAL MARKING PERIODS</p><h2>Academic grades</h2></div><span class="read-only-tag"><i aria-hidden="true">&#9673;</i> View only</span></div>
                    <?php if (!$gradeRows): ?>
                        <div class="empty-state"><span class="empty-state-icon" aria-hidden="true">&#10033;</span><b>No academic grades recorded yet</b><p>Term grades shared by your teacher will appear here.</p></div>
                    <?php else: ?>
                        <div class="table-wrap"><table><thead><tr><th>Subject</th><th>Grade level</th><th>School year</th><th>Term</th><th>Grade</th><th>Remarks</th></tr></thead><tbody><?php foreach ($gradeRows as $gradeRow): ?><tr><td data-label="Subject"><?= e($gradeRow['subject']) ?></td><td data-label="Grade level"><?= e($gradeRow['grade_level']) ?></td><td data-label="School year"><?= e($gradeRow['school_year']) ?></td><td data-label="Term"><?= e($gradeRow['term']) ?></td><td data-label="Grade"><b><?= e(number_format((float)$gradeRow['grade'], 2)) ?></b></td><td data-label="Remarks"><?= e($gradeRow['remarks'] ?? '—') ?></td></tr><?php endforeach; ?></tbody></table></div>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
