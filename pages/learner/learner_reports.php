<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_report_data.php';

$pageContext = learner_page_context('learner_reports.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$reportData = learner_report_data($pdo, (int)$user['id']);
$attendanceRows = $reportData['attendance_rows'];
$scoreRows = $reportData['score_rows'];
$gradeRows = $reportData['grade_rows'];
$pageTitle = 'Reports';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="reports">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY LEARNING</p><h2>Reports</h2><p>Choose a report to review your school records and results.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <section class="learner-report-grid" aria-label="Learner reports">
                    <a class="learner-report-card" href="<?= e(tab_url('learner_attendance.php')) ?>">
                        <span class="learner-report-icon attendance-report-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3m-3 3h7"/></svg></span>
                        <span class="learner-report-copy"><small>ATTENDANCE</small><b><?= $reportData['attendance_pct'] === null ? 'No records yet' : $reportData['attendance_pct'] . '% attendance rate' ?></b><span><?= count($attendanceRows) ?> recent entries available</span></span><span class="learner-report-arrow" aria-hidden="true">&#8599;</span>
                    </a>
                    <a class="learner-report-card" href="<?= e(tab_url('learner_assessment_results.php')) ?>">
                        <span class="learner-report-icon assessment-report-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4.5" width="14" height="17" rx="2"/><path d="M9 4.5v-2h6v2M8.5 12l2 2 5-5M8.5 17h7"/></svg></span>
                        <span class="learner-report-copy"><small>ASSESSMENT RESULTS</small><b><?= count($scoreRows) ?> recent <?= count($scoreRows) === 1 ? 'result' : 'results' ?></b><span>Review quizzes and class activities</span></span><span class="learner-report-arrow" aria-hidden="true">&#8599;</span>
                    </a>
                    <a class="learner-report-card" href="<?= e(tab_url('learner_academic_grades.php')) ?>">
                        <span class="learner-report-icon grades-report-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 5.5c3-1.5 6-.8 9 1v14c-3-1.8-6-2.5-9-1V5.5ZM21 5.5c-3-1.5-6-.8-9 1v14c3-1.8 6-2.5 9-1V5.5Z"/><path d="M6 10h3m-3 3h3m6-3h3m-3 3h3"/></svg></span>
                        <span class="learner-report-copy"><small>ACADEMIC GRADES</small><b><?= count($gradeRows) ?> recent <?= count($gradeRows) === 1 ? 'grade' : 'grades' ?></b><span>View official marking-period grades</span></span><span class="learner-report-arrow" aria-hidden="true">&#8599;</span>
                    </a>
                </section>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
