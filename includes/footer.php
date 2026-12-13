<?php $user = current_user(); $isPublicFooter = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php'; $isTeacherFooter = $user && ($user['role'] ?? '') === 'teacher'; $isSchoolHeadFooter = !empty($schoolHeadDashboardShell) && $user && ($user['role'] ?? '') === 'school_head'; $isSubjectCoordinatorFooter = !empty($subjectCoordinatorDashboardShell) && $user && ($user['role'] ?? '') === 'subject_coordinator'; $isLearnerDashboardFooter = $user && ($user['role'] ?? '') === 'learner' && in_array(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')), ['dashboard.php', 'learner_subjects.php', 'learner_assignment.php', 'learner_assignments.php', 'learner_assessments.php', 'learner_assessment.php', 'learner_reports.php', 'learner_attendance.php', 'learner_qr_card.php', 'learner_streak.php', 'learner_assessment_results.php', 'learner_academic_grades.php', 'learner_account_settings.php', 'account_settings.php', 'learner_announcements.php', 'staff_messages.php'], true); $isDashboardFooter = $isTeacherFooter || $isSchoolHeadFooter || $isSubjectCoordinatorFooter || $isLearnerDashboardFooter; ?>
<footer class="site-footer division-site-footer<?= $isDashboardFooter && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'index.php' ? ' teacher-site-footer' : '' ?>">
    <div class="wrap footer-main">
        <div class="footer-brand">
            <div class="footer-division-brand" aria-label="Department of Education, Schools Division of Southern Leyte">
                <span class="footer-seal"><img src="assets/images/deped-southern-leyte-favicon.svg" alt="DepEd Southern Leyte division seal"></span>
                <span class="footer-division-copy">
                    <b>Department of Education</b>
                    <b>Schools Division of Southern Leyte</b>
                    <em>Abante Southern Leyte!</em>
                </span>
            </div>
        </div>

        <nav class="footer-column footer-quick-links" aria-label="Quick links">
            <b>Quick links</b>
            <a href="<?= e(tab_url('index.php')) ?>">Home</a>
            <?php if ($isPublicFooter): ?>
                <a href="<?= e(tab_url('index.php#portals')) ?>">Portals</a>
                <a href="<?= e(tab_url('index.php#feature-band')) ?>">Our Approach</a>
                <a href="<?= e(tab_url('index.php#roles-overview')) ?>">For Schools</a>
            <?php else: ?>
                <a href="<?= e(tab_url('index.php#portals')) ?>">System Overview</a>
                <a href="<?= e(tab_url('index.php#about')) ?>">How it works</a>
                <a href="https://www.deped.gov.ph/about-deped/data-privacy-notice/">Privacy notice</a>
            <?php endif; ?>
            <a href="<?= e(tab_url('login.php')) ?>">Sign in</a>
        </nav>

        <div class="footer-contact">
            <b>Contact us</b>
            <div class="footer-contact-item">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.2"/></svg>
                <span>R. Kangleon St., Mantahan, Maasin,<br><?= $isPublicFooter ? 'Southern Leyte, 6600' : 'Philippines, 6600' ?></span>
            </div>
            <a class="footer-contact-item" href="mailto:southernleyte.division@deped.gov.ph">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
                <span>southernleyte.division@deped.gov.ph</span>
            </a>
            <a class="footer-contact-item" href="tel:+63538621234">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3H4a1 1 0 0 0-1 1c0 9.4 7.6 17 17 17a1 1 0 0 0 1-1v-3l-5-2-2 3a14 14 0 0 1-7-7l3-2-2-5Z"/></svg>
                <span>(053) 862-1234</span>
            </a>
        </div>

        <div class="footer-note" aria-label="Quality Education for a Greater Southern Leyte">
            <svg class="footer-leyte-mark" viewBox="0 0 90 110" aria-hidden="true"><path d="m49 4 25 8-5 18 15 12-12 17-11 4-5 19-13 22-16-9-3-18-17-7 7-19-9-13 14-14 2-16 21-4Z"/></svg>
            <p>Quality Education<br>for a Greater Southern<br>Leyte</p>
        </div>
    </div>

    <div class="wrap footer-bottom">
        <span>&copy; <?= date('Y') ?> Department of Education &middot; Southern Leyte</span>
        <span><?= $isPublicFooter ? 'DepEd iSchool | School Information System' : 'Centralized Database and Automated Validation System' ?></span>
    </div>
</footer>
