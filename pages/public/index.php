<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';

$pageTitle = 'DepEd iSchool | Every learner. Every possibility.';
$loginError = flash('homepage_login_error');
$homeSigninReason = match ((string)($_GET['reason'] ?? '')) {
    'teacher-only' => 'The QR scanner is available to teacher accounts only. Sign in with an active teacher account.',
    'account-unavailable' => 'This teacher account is no longer active. Contact your school administrator.',
    default => null,
};
$loginError ??= $homeSigninReason;
$loginIdentifier = flash('homepage_login_identifier') ?? '';
$homeUser = current_user();
$homeAdmin = current_portal_admin();
$mobileSigninRequested = (string)($_GET['mobile_signin'] ?? '') === '1';
$homeQrSessionId = filter_var($_GET['session_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$homeQrSessionId = max(0, $homeQrSessionId);
if ((string)($_GET['flow'] ?? '') === 'teacher-qr' && ($homeUser || $homeAdmin)) {
    if (($homeUser['role'] ?? '') === 'teacher') {
        $scannerUrl = 'teacher_qr_scanner.php';
        if ($homeQrSessionId > 0) $scannerUrl .= '?' . http_build_query(['session_id' => $homeQrSessionId]);
        redirect($scannerUrl);
    }
    redirect($homeAdmin ? 'admin_dashboard.php' : 'login_transition.php');
}
$legacySignupNotice = (string)($_GET['notice'] ?? '') === 'accounts-managed-by-school-head';
$homeQrConfig = [];
$homeQrConfigFile = dirname(__DIR__, 2) . '/private/config.php';
if (is_file($homeQrConfigFile)) {
    $homePrivateConfig = require $homeQrConfigFile;
    if (is_array($homePrivateConfig) && is_array($homePrivateConfig['qr_attendance'] ?? null)) $homeQrConfig = $homePrivateConfig['qr_attendance'];
}
$homeQrBaseUrl = getenv('ISCHOOL_APP_BASE_URL');
$homeQrBaseUrl = $homeQrBaseUrl !== false && trim($homeQrBaseUrl) !== '' ? trim($homeQrBaseUrl) : trim((string)($homeQrConfig['base_url'] ?? ''));
$teacherQrLoginUrl = 'index.php?flow=teacher-qr#home-signin';
$homeQrScheme = strtolower((string)parse_url($homeQrBaseUrl, PHP_URL_SCHEME));
if (filter_var($homeQrBaseUrl, FILTER_VALIDATE_URL) && in_array($homeQrScheme, ['https', 'http'], true)) {
    $teacherQrLoginUrl = rtrim($homeQrBaseUrl, '/') . '/index.php?flow=teacher-qr#home-signin';
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff">
<meta name="description" content="Connecting schools, communities, and opportunity through school management, teaching, and learner progress tools.">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/deped-southern-leyte-favicon.svg">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/ischool-180.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script>try{if(localStorage.getItem('ischool-home-theme')==='dark')document.documentElement.dataset.theme='dark'}catch(e){}</script>
    <link rel="stylesheet" href="assets/css/homepage-signin.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/homepage-signin.css') ?>">
    <script defer src="assets/js/homepage-install.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/homepage-install.js') ?>"></script>
    <script defer src="assets/js/vendor/qrcode.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/vendor/qrcode.js') ?>"></script>
    <script defer src="assets/js/homepage-signin.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/homepage-signin.js') ?>"></script>
</head>
<body class="homepage-signin-page">
<button class="home-install" id="home-install" type="button" aria-label="Install iSchool App" hidden>
    <span class="home-install-label">Install <span class="home-install-brand">iSchool </span>App</span>
    <span class="home-install-thumb" aria-hidden="true">
        <svg viewBox="0 0 24 24"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
    </span>
</button>
<dialog class="home-install-help" id="home-install-help" aria-labelledby="home-install-title">
    <h2 id="home-install-title">Install iSchool App</h2>
    <p data-install-ios hidden>In Safari, tap <strong>Share</strong>, then <strong>Add to Home Screen</strong>. Turn on <strong>Open as Web App</strong> if shown, then tap <strong>Add</strong>.</p>
    <p data-install-android hidden>Open Chrome’s menu and tap <strong>Add to Home screen</strong> or <strong>Install app</strong>. Follow the steps to add iSchool.</p>
    <form method="dialog"><button type="submit">Close</button></form>
</dialog>
<button class="theme-toggle" type="button" data-home-theme-toggle aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode">
    <span class="theme-toggle-label theme-toggle-light-label">LIGHT MODE</span>
    <span class="theme-toggle-label theme-toggle-dark-label">DARK MODE</span>
    <span class="theme-toggle-thumb" aria-hidden="true">
        <svg class="theme-toggle-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
        <svg class="theme-toggle-moon" viewBox="0 0 24 24"><path d="M20.2 15.3A8.5 8.5 0 0 1 8.7 3.8 8.6 8.6 0 1 0 20.2 15.3Z"/><path d="m16.9 4.3.5 1.5 1.5.5-1.5.5-.5 1.5-.5-1.5-1.5-.5 1.5-.5.5-1.5Z"/></svg>
    </span>
</button>
<main class="homepage-layout">
    <section class="home-visual" aria-labelledby="home-title">
        <div class="home-division-brand" aria-label="Schools Division of Southern Leyte">
            <svg class="home-division-mark" viewBox="0 0 72 54" aria-hidden="true" focusable="false">
                <path class="home-division-leaf" d="M35 22C22 21 17 14 17 5c12 0 18 5 18 17Zm2-2C38 8 45 3 57 3c0 11-6 18-20 19Z"/>
                <path class="home-division-stem" d="M36 20v13"/>
                <path class="home-division-page" d="M36 32c-8-7-18-9-30-7v19c12-2 22 0 30 7V32Z"/>
                <path class="home-division-page" d="M36 32c8-7 18-9 30-7v19c-12-2-22 0-30 7V32Z"/>
                <path class="home-division-book-accent" d="M7 47c11-2 21 0 29 5 8-5 18-7 29-5"/>
            </svg>
            <span class="home-division-divider" aria-hidden="true"></span>
            <span class="home-division-name">Schools Division of Southern Leyte</span>
        </div>
        <div class="home-copy">
            <h1 id="home-title"><span>Every learner.</span> <em>Every possibility.</em></h1>
            <div class="home-supporting-line"><span class="home-color-bars" aria-hidden="true"><i></i><i></i></span><p>Connecting schools, communities, and opportunity.</p></div>
        </div>

        <div class="globe-stage" aria-label="Learning opportunities across the Philippines">
            <div class="globe-frame">
                <img class="home-contour-waves" src="assets/images/homepage-contour-waves.svg?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/images/homepage-contour-waves.svg') ?>" width="724" height="219" alt="" aria-hidden="true">
                <svg class="globe-orbit globe-orbit-one" viewBox="0 0 1000 1000" aria-hidden="true"><ellipse cx="500" cy="500" rx="560" ry="520" transform="rotate(-18 500 500)"/></svg>
                <svg class="globe-orbit globe-orbit-two" viewBox="0 0 1000 1000" aria-hidden="true"><ellipse cx="500" cy="500" rx="540" ry="570" transform="rotate(24 500 500)"/></svg>
                <span class="globe-orbit-marker orbit-marker-top orbit-marker-blue" aria-hidden="true"></span>
                <span class="globe-orbit-marker orbit-marker-left orbit-marker-red" aria-hidden="true"></span>
                <span class="globe-orbit-marker orbit-marker-right orbit-marker-blue" aria-hidden="true"></span>
                <span class="globe-orbit-marker orbit-marker-lower-left orbit-marker-blue" aria-hidden="true"></span>
                <span class="globe-orbit-marker orbit-marker-lower-right orbit-marker-red" aria-hidden="true"></span>
                <div class="globe-sphere" role="img" aria-label="Blue globe with the Philippines, latitude and longitude lines, and school photographs">
                    <img class="globe-reference-art" src="assets/images/homepage-globe-reference-sphere.jpg" alt="" fetchpriority="high">
                </div>

                <article class="benefit-card benefit-quality"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 8C12 5 7.5 5 3.5 6v19c4.2-1.1 8.5-.7 12.5 2 4-2.7 8.3-3.1 12.5-2V6c-4-1-8.5-1-12.5 2Z"/><path d="M16 8v19"/></svg><span>Quality Learning</span></article>
                <article class="benefit-card benefit-schools"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M4 27h24M7 27V12l9-5 9 5v15M12 27v-7h8v7M10.5 15h.1M16 15h.1M21.5 15h.1"/><path d="M16 7V3m0 0 4 2-4 2"/></svg><span>Stronger Schools</span></article>
                <article class="benefit-card benefit-inclusive"><svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="10" cy="9" r="4"/><circle cx="22" cy="9" r="4"/><path d="M2.5 26v-2a7.5 7.5 0 0 1 15 0v2M14.5 26v-2a7.5 7.5 0 0 1 15 0v2"/></svg><span>Inclusive Education</span></article>
                <article class="benefit-card benefit-digital"><svg viewBox="0 0 32 32" aria-hidden="true"><rect x="5" y="5" width="22" height="17" rx="1.5"/><path d="M2.5 27h27l-2.5-4H5zM12 27h8"/></svg><span>Digital Opportunities</span></article>
                <article class="benefit-card benefit-lifelong"><svg viewBox="0 0 32 32" aria-hidden="true"><path d="M16 28V13M16 18c-1-7-5-10-11-10 0 7 4 11 11 11M16 15c1-6 5-9 11-9 0 6-4 10-11 10M16 13V7"/></svg><span>Lifelong Possibilities</span></article>
            </div>
        </div>
    </section>

    <a class="workflow-scroll-widget" href="#school-workflow" aria-label="Scroll to explore how iSchool works">
        <svg class="workflow-scroll-icon" viewBox="0 0 34 40" aria-hidden="true" focusable="false">
            <rect x="9" y="1.5" width="16" height="25" rx="8" />
            <path class="workflow-scroll-wheel" d="M17 7v6" />
            <path class="workflow-scroll-arrow" d="M12 29l5 5 5-5M17 22v12" />
        </svg>
        <span class="workflow-scroll-copy"><strong>SCROLL TO EXPLORE</strong><small>See how iSchool works</small></span>
        <span class="workflow-scroll-hint" aria-hidden="true">&#8595;</span>
    </a>

    <button class="mobile-login-launch" type="button" data-home-mobile-login-open aria-controls="home-signin" aria-expanded="false">Get Started <span aria-hidden="true">&#8594;</span></button>

    <section class="signin-column" id="home-signin" aria-labelledby="signin-title">
        <div class="signin-card">
            <img class="signin-emblem" src="assets/images/southern-leyte-division-seal.jpg" width="100" height="100" alt="Department of Education Schools Division of Southern Leyte seal" fetchpriority="high">

            <?php if ($homeUser || $homeAdmin): ?>
                <div class="signin-heading signed-in-heading">
                    <p class="signin-eyebrow">WELCOME BACK</p>
                    <h2 id="signin-title">You’re signed in</h2>
                    <p><?= e((string)($homeUser['full_name'] ?? $homeAdmin['username'] ?? '')) ?></p>
                </div>
                <a class="signin-submit signed-in-submit" href="<?= e(tab_url($homeAdmin ? 'admin_dashboard.php' : 'dashboard.php')) ?>">Open your dashboard <span aria-hidden="true">&#8594;</span></a>
                <a class="signed-in-signout" href="<?= e(tab_url($homeAdmin ? 'admin_logout.php' : 'logout.php')) ?>">Sign out</a>
            <?php else: ?>
                <div class="signin-heading">
                    <p class="signin-eyebrow">WELCOME BACK</p>
                    <h2 id="signin-title" data-home-signin-title>DepEd iSchool</h2>
                    <p data-home-signin-copy>Sign in to your account</p>
                </div>

                <?php if ($legacySignupNotice): ?><p class="signin-message" role="status">Teacher and subject-coordinator accounts are created by the school head. Learner accounts are provided by teachers through SF1 import.</p><?php endif; ?>
                <?php if (is_string($loginError) && $loginError !== ''): ?><p class="signin-message signin-message-error" role="alert"><?= e($loginError) ?></p><?php endif; ?>

                <form class="signin-form" method="post" action="login.php" data-home-signin-form>
                    <?= csrf_field() ?>
                    <input type="hidden" name="return_to" value="homepage">
                    <input type="hidden" name="homepage_mobile_signin" value="<?= $mobileSigninRequested ? '1' : '0' ?>" data-home-mobile-signin>
                    <?php if ($homeQrSessionId > 0): ?><input type="hidden" name="session_id" value="<?= $homeQrSessionId ?>"><?php endif; ?>
                    <input type="hidden" name="flow" value="teacher-qr" data-home-qr-flow disabled>
                    <div class="signin-field">
                        <label for="homepage-identifier" data-home-identifier-label>Email or username</label>
                        <div class="signin-input-wrap">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.4"/><path d="M5 20v-1.2a7 7 0 0 1 14 0V20z"/></svg>
                            <input id="homepage-identifier" name="identifier" type="text" value="<?= e($loginIdentifier) ?>" autocomplete="username" placeholder="Enter your email or username" data-home-identifier required>
                        </div>
                    </div>
                    <div class="signin-field">
                        <label for="homepage-password">Password</label>
                        <div class="signin-input-wrap">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/></svg>
                            <input id="homepage-password" name="password" type="password" autocomplete="current-password" placeholder="Enter your password" required>
                            <button class="password-toggle" type="button" data-home-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="homepage-password"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.2 12s3.5-6.3 9.8-6.3 9.8 6.3 9.8 6.3-3.5 6.3-9.8 6.3S2.2 12 2.2 12Z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                    <div class="signin-forgot-row"><a href="#password-help" data-password-help-open>Forgot password?</a></div>
                    <button class="signin-submit" type="submit" data-home-submit-label>Sign in</button>
                </form>
                <div class="signin-divider" aria-hidden="true"></div>
                <p class="signin-help">
                    <span data-home-default-help>Need help signing in? <a href="#password-help" data-password-help-open>Contact your school administrator.</a></span>
                    <span data-home-teacher-help hidden>Teacher QR Attendance is for active teacher accounts. <button class="signin-mode-back" type="button" data-home-qr-mode-close>Return to regular sign-in</button></span>
                </p>
            <?php endif; ?>
        </div>
    </section>
</main>

<section class="homepage-workflow" id="school-workflow" aria-labelledby="workflow-title" data-homepage-workflow>
    <div class="homepage-workflow-inner">
        <header class="workflow-editorial-header">
            <div class="workflow-editorial-copy">
                <p class="workflow-eyebrow"><span aria-hidden="true"></span> A closer look at iSchool</p>
                <h2 id="workflow-title">One school.<br>Every role moves. <mark>Abante Southern Leyte.</mark></h2>
                <p class="workflow-intro">From setting up a school account to a learner checking today’s work, iSchool connects the people and decisions behind the school day.</p>
            </div>
            <aside class="workflow-route-widget" aria-label="Lesson plan review route: teacher submits, subject coordinator is first reviewer, then school head makes the final decision">
                <div class="route-widget-top"><span>THE REVIEW ROUTE</span><i aria-hidden="true">↗</i></div>
                <p>Subject coordinator first. School head final.</p>
                <div class="route-widget-roles"><span>Teacher</span><b aria-hidden="true">→</b><span>Subject coordinator</span><b aria-hidden="true">→</b><span>School head</span></div>
                <div class="route-widget-progress"><span></span></div>
                <small>Review, feedback, final decision</small>
                <i class="route-widget-orbit" aria-hidden="true"></i>
            </aside>
        </header>

        <div class="workflow-section-label">
            <span><i aria-hidden="true"></i> THE SCHOOL WORKFLOW</span>
            <small>Six connected stages · with separate school paths</small>
        </div>

        <ol class="workflow-steps" aria-label="Six stages in the iSchool workflow">
            <li class="workflow-step" data-workflow-reveal>
                <div class="workflow-step-top"><span class="workflow-number">01</span><span class="workflow-step-mark" aria-hidden="true">↗</span></div>
                <p class="workflow-kicker">ACCESS &amp; PEOPLE</p>
                <h3>Set up school access</h3>
                <p>The portal administrator provisions school-head access. From Staff Accounts, the school head creates the people who will use the school workspace and manages their access.</p>
                <ul class="workflow-detail-list"><li>Create teacher and subject-coordinator accounts, and separate gate-guard accounts for arrival check-in</li><li>Assign learning areas to subject coordinators so lesson plans enter the correct review queue</li><li>Staff sign in with their temporary password and change it at first sign-in</li></ul>
                <div class="workflow-roles"><span>Portal admin</span><span>School head</span></div>
            </li>
            <li class="workflow-step" data-workflow-reveal>
                <div class="workflow-step-top"><span class="workflow-number">02</span><span class="workflow-step-mark" aria-hidden="true">↗</span></div>
                <p class="workflow-kicker">CLASSES &amp; ROSTER</p>
                <h3>Build the class foundation</h3>
                <p>Teachers use Class Roster and Subject Setup to organize active learners by school year, grade, section, and learning area.</p>
                <ul class="workflow-detail-list"><li>Create classes, import their SF1 learner lists, and update active roster records</li><li>Assign the learning areas taught to each class and create learner sign-in access from its roster</li><li>Give learners their LRN and initial password; issue or reissue a personal QR card from Student Accounts</li></ul>
                <div class="workflow-roles"><span>Teacher</span><span>Learner</span></div>
            </li>
            <li class="workflow-step" data-workflow-reveal>
                <div class="workflow-step-top"><span class="workflow-number">03</span><span class="workflow-step-mark" aria-hidden="true">↗</span></div>
                <p class="workflow-kicker">PREPARE LEARNING</p>
                <h3>Plan lessons and class work</h3>
                <p>Teachers use Lesson Plans, Assignments &amp; Projects, and Learning Resources to prepare instruction and classroom work.</p>
                <ul class="workflow-detail-list"><li>Generate lesson plans in five formats with subject, grade, competency, and session details; keep editable templates as drafts</li><li>Before submitting a completed plan, declare AI use and confirm authorship</li><li>Create assessments and assignments, share lesson files, review learner submissions, return feedback, and post class announcements</li></ul>
                <div class="workflow-roles"><span>Teacher</span><span>Classroom</span></div>
            </li>
            <li class="workflow-step workflow-step-review" data-workflow-reveal>
                <div class="workflow-step-top"><span class="workflow-number">04</span><span class="workflow-step-mark" aria-hidden="true">↗</span></div>
                <p class="workflow-kicker">REVIEW &amp; APPROVAL</p>
                <h3>Move plans through review</h3>
                <p>A completed lesson plan enters the review queue for its learning area. The subject coordinator reviews it first; approval moves it to the school head for the final decision.</p>
                <ul class="workflow-detail-list"><li>The coordinator responsible for the plan’s learning area checks it and its AI-use declaration, then approves it onward or returns it with a revision note</li><li>A returned plan goes back to the teacher to edit and resubmit to coordinator review</li><li>The school head reviews coordinator-approved plans and gives final approval or returns the plan to the teacher</li></ul>
                <div class="workflow-roles"><span>Teacher</span><span>Subject coordinator</span><span>School head</span></div>
                <span class="workflow-loop"><span aria-hidden="true">↶</span> Feedback sends the plan back to its author</span>
            </li>
            <li class="workflow-step" data-workflow-reveal>
                <div class="workflow-step-top"><span class="workflow-number">05</span><span class="workflow-step-mark" aria-hidden="true">↗</span></div>
                <p class="workflow-kicker">TEACH &amp; RECORD</p>
                <h3>Record learning and attendance</h3>
                <p>Teachers track topic coverage, assessment results, grades, and class attendance. School heads follow teaching progress and consolidate school attendance in SF4.</p>
                <ul class="workflow-detail-list"><li>Mark lesson-plan topics as discussed; use approved plans to build a Table of Specifications and enter term-based assessment scores in Class Record</li><li>Use Test Item Analysis to review end-term results by item and competency; keep academic grades separate and prepare internal SF9/SF10 working copies</li><li>Take and finalize scheduled class attendance, or scan learner QR cards against the open session roster</li><li>Gate guards use the same learner QR card for arrival and check-out, with manual attendance available</li></ul>
                <div class="workflow-roles"><span>Teacher</span><span>Gate guard</span><span>School head</span></div>
            </li>
            <li class="workflow-step" data-workflow-reveal>
                <div class="workflow-step-top"><span class="workflow-number">06</span><span class="workflow-step-mark" aria-hidden="true">↗</span></div>
                <p class="workflow-kicker">LEARNER EXPERIENCE</p>
                <h3>Put progress in the learner’s hands</h3>
                <p>The learner dashboard brings daily streaks, assigned subjects, classroom activity, and upcoming work into a mobile-first home screen.</p>
                <ul class="workflow-detail-list"><li>Track a daily streak; open assigned subjects and classrooms, modules, assignments, projects, and shared resources</li><li>Review assessment results, academic grades, attendance, and learner reports; show a personal QR card for class or gate attendance</li><li>Read teacher announcements and messages, and see records linked to the learner’s own account</li></ul>
                <div class="workflow-roles"><span>Learner</span><span>Mobile dashboard</span></div>
            </li>
        </ol>

        <section class="workflow-approval-panel" aria-labelledby="approval-route-title" data-workflow-reveal>
            <div class="approval-panel-copy">
                <p class="workflow-eyebrow"><span aria-hidden="true"></span> The approval loop</p>
                <h3 id="approval-route-title">A clear decision at each handoff.</h3>
                <p>The subject coordinator is the first reviewer for a teacher’s submitted plan. If approved, it moves to the school head for final review. A return includes feedback for the teacher, who revises and resubmits it through the review route.</p>
                <div class="approval-panel-note"><span aria-hidden="true">↶</span><span><b>Returned for revision</b><small>The teacher updates the plan and resubmits it for coordinator review.</small></span></div>
            </div>
            <ol class="approval-route" aria-label="Teacher submits a lesson plan, the subject coordinator reviews first, then the school head makes the final decision">
                <li><span class="approval-route-number">01</span><b>Teacher submits</b><small>Completed plan + AI-use and authorship confirmations</small></li>
                <li><span class="approval-route-number">02</span><b>Subject coordinator reviews first</b><small>Approve to school head or return with notes</small></li>
                <li><span class="approval-route-number">03</span><b>School head reviews last</b><small>Final approval or return for revision</small></li>
            </ol>
            <div class="approval-final-state"><span aria-hidden="true">✓</span><span><b>Approved plans</b><small>Ready for teacher export and approved-plan tools</small></span></div>
        </section>

        <section class="workflow-showcase" aria-labelledby="workflow-showcase-title">
            <div class="workflow-showcase-heading">
                <div>
                    <p class="workflow-eyebrow"><span aria-hidden="true"></span> The real workspaces</p>
                    <h3 id="workflow-showcase-title">See each role at work.</h3>
                    <p>These are captures of the iSchool dashboards you shared, arranged to show how each workspace supports the steps above.</p>
                </div>
                <span class="workflow-preview-note"><span aria-hidden="true">✳</span> Supplied dashboard views</span>
            </div>

            <div class="workflow-showcase-grid">
                <article class="dashboard-preview workflow-dashboard-card workflow-dashboard-card-teacher" aria-labelledby="workflow-teacher-title" data-workflow-reveal>
                    <header class="workflow-dashboard-heading"><div><p class="workflow-kicker">01 / TEACHER</p><h4 id="workflow-teacher-title">Classroom overview</h4><p>Lesson-plan, assessment, Class Record, and attendance actions with weekly class totals.</p></div><span class="dashboard-role-badge">DESKTOP</span></header>
                    <figure class="dashboard-shot dashboard-shot-desktop dashboard-shot-teacher">
                        <img src="assets/images/workflow-previews/teacher-dashboard.png" alt="Teacher dashboard capture showing the classroom tools sidebar, quick actions, lesson and assessment totals, class performance chart, and upcoming schedule." loading="lazy" width="1920" height="1080">
                        <span class="shot-mask shot-mask-initials" aria-hidden="true">T</span><span class="shot-mask shot-mask-profile" aria-hidden="true">Teacher</span><span class="shot-mask shot-mask-greeting" aria-hidden="true">Welcome back!</span>
                    </figure>
                    <div class="dashboard-card-foot"><span>LESSON PLANS</span><span>ASSESSMENTS</span><span>CLASS RECORD</span><span>ATTENDANCE</span></div>
                </article>

                <article class="dashboard-preview workflow-dashboard-card workflow-dashboard-card-learner" aria-labelledby="workflow-learner-title" data-workflow-reveal>
                    <header class="workflow-dashboard-heading"><div><p class="workflow-kicker">02 / LEARNER</p><h4 id="workflow-learner-title">Learning, in their hands</h4><p>Daily streak, subjects, upcoming work, and learner navigation.</p></div><span class="dashboard-role-badge">MOBILE</span></header>
                    <div class="learner-dashboard-stage">
                        <figure class="dashboard-shot dashboard-shot-mobile">
                            <img src="assets/images/workflow-previews/learner-mobile-dashboard.png" alt="Learner mobile dashboard capture showing the learner home banner, daily streak, subjects, upcoming work, and Home, Classrooms, Modules, Grades, and Tasks navigation." loading="lazy" width="398" height="859">
                            <span class="shot-mask shot-mask-learner" aria-hidden="true">Good evening!</span>
                        </figure>
                        <aside class="learner-progress-widget" aria-label="Learner workspace preview: subjects, modules, grades, and tasks">
                            <span class="learner-widget-icon" aria-hidden="true">↗</span><small>LEARNING AT A GLANCE</small><b>One place to keep moving.</b><span class="learner-widget-chips"><i>Subjects</i><i>Tasks</i><i>Grades</i></span>
                        </aside>
                    </div>
                    <p class="dashboard-card-caption">Home · Classrooms · Modules · Grades · Tasks</p>
                </article>

                <article class="dashboard-preview workflow-dashboard-card workflow-dashboard-card-coordinator" aria-labelledby="workflow-coordinator-title" data-workflow-reveal>
                    <header class="workflow-dashboard-heading"><div><p class="workflow-kicker">03 / SUBJECT COORDINATOR</p><h4 id="workflow-coordinator-title">Review queue</h4><p>Learning-area lesson-plan reviews, proposal first review, documents, and decision history.</p></div><span class="dashboard-role-badge">DESKTOP</span></header>
                    <figure class="dashboard-shot dashboard-shot-desktop dashboard-shot-coordinator">
                        <img src="assets/images/workflow-previews/coordinator-dashboard.png" alt="Subject coordinator dashboard capture showing the review queue actions, waiting and completed review summaries, the approval route, and next action." loading="lazy" width="1920" height="1080">
                        <span class="shot-mask shot-mask-initials" aria-hidden="true">C</span><span class="shot-mask shot-mask-profile" aria-hidden="true">Coordinator</span><span class="shot-mask shot-mask-greeting" aria-hidden="true">Welcome back!</span>
                    </figure>
                    <p class="dashboard-card-caption">Teacher submits → subject coordinator is first reviewer → school head makes the final decision</p>
                </article>

                <article class="dashboard-preview workflow-dashboard-card workflow-dashboard-card-schoolhead" aria-labelledby="workflow-schoolhead-title" data-workflow-reveal>
                    <header class="workflow-dashboard-heading"><div><p class="workflow-kicker">04 / SCHOOL HEAD</p><h4 id="workflow-schoolhead-title">School overview</h4><p>Staff and gate-guard accounts, final reviews, teaching progress, SF4, document review, and finance.</p></div><span class="dashboard-role-badge">DESKTOP</span></header>
                    <figure class="dashboard-shot dashboard-shot-desktop dashboard-shot-schoolhead">
                        <img src="assets/images/workflow-previews/school-head-dashboard.png" alt="School-head dashboard capture showing staff and school management navigation, proposal and SF4 actions, budget allocation, and topic progress by teacher." loading="lazy" width="1920" height="1080">
                        <span class="shot-mask shot-mask-initials" aria-hidden="true">H</span><span class="shot-mask shot-mask-profile" aria-hidden="true">School head</span><span class="shot-mask shot-mask-greeting" aria-hidden="true">Welcome back!</span>
                    </figure>
                    <p class="dashboard-card-caption">Staff access · final reviews · teaching progress · SF4 · budgets and expenses</p>
                </article>

                <article class="dashboard-preview workflow-dashboard-card workflow-dashboard-card-gate" aria-labelledby="workflow-gate-title" data-workflow-reveal>
                    <header class="workflow-dashboard-heading"><div><p class="workflow-kicker">05 / GATE ATTENDANCE</p><h4 id="workflow-gate-title">Arrival check-in</h4><p>Check learners in or out by QR scan, review recent activity, or enter attendance manually.</p></div><span class="dashboard-role-badge">DESKTOP</span></header>
                    <figure class="dashboard-shot dashboard-shot-desktop dashboard-shot-gate">
                        <img src="assets/images/workflow-previews/gate-dashboard.png" alt="Gate attendance dashboard capture showing the learner QR scanner, check-in and check-out controls, recent activity, and manual attendance option." loading="lazy" width="1920" height="1080">
                        <span class="shot-mask shot-mask-gate-user" aria-hidden="true">Gate staff</span>
                    </figure>
                    <p class="dashboard-card-caption">Arrival records · check-in / check-out · recent activity · weekly attendance</p>
                </article>
            </div>
            <p class="workflow-privacy-caption"><span aria-hidden="true">✳</span> Dashboard previews keep the original layouts; account names are covered for this public sign-in page.</p>
        </section>

        <section class="workflow-branches" aria-labelledby="workflow-branches-title">
            <div class="workflow-branches-heading"><div><p class="workflow-eyebrow"><span aria-hidden="true"></span> Connected paths</p><h3 id="workflow-branches-title">The school has more than one workflow.</h3></div><p>These activities support the core teaching and learner journey while following their own review or daily routine.</p></div>
            <div class="workflow-branch-grid">
                <article class="workflow-branch" data-workflow-reveal><span class="branch-index">A</span><div><h4>Teacher’s Program</h4><p>Teachers build a weekly subject load by adding day-and-time slots for teaching, advisory, preparation, or ancillary assignments, with class, learning area, activity, and room details. The school head approves the program or returns it with a review note.</p></div><div class="branch-route"><span>Teacher</span><i aria-hidden="true">→</i><span>School head</span></div></article>
                <article class="workflow-branch" data-workflow-reveal><span class="branch-index">B</span><div><h4>Research &amp; proposals</h4><p>Teachers draft a research or project proposal, complete its required sections, and attach supporting files. The subject coordinator reviews first and can approve it for school-head review or return it with a note. The school head can endorse, return with a note, or decline it; endorsed work can be tracked through in-progress and completed.</p></div><div class="branch-route"><span>Teacher</span><i aria-hidden="true">→</i><span>Coordinator → school head</span></div></article>
                <article class="workflow-branch" data-workflow-reveal><span class="branch-index">C</span><div><h4>School communication</h4><p>School heads publish school-wide announcements for active teachers and subject coordinators. Teachers share class announcements with their learners; staff can follow unread updates in the dashboard.</p></div><div class="branch-route"><span>School head</span><i aria-hidden="true">→</i><span>Staff / learners</span></div></article>
                <article class="workflow-branch" data-workflow-reveal><span class="branch-index">D</span><div><h4>Document submissions</h4><p>Teachers prepare school-work documents and send them to a subject coordinator or directly to the school head. The recipient reviews the submission and marks it as reviewed so the teacher can see that it was received.</p></div><div class="branch-route"><span>Teacher</span><i aria-hidden="true">→</i><span>Coordinator / school head</span></div></article>
                <article class="workflow-branch" data-workflow-reveal><span class="branch-index">E</span><div><h4>Daily oversight</h4><p>School heads manage staff and gate-guard accounts; complete final lesson-plan, proposal, and teacher-program reviews; monitor teacher-confirmed topic coverage; consolidate monthly SF4 attendance and learner movement; and manage budget allocations and recorded expenses.</p></div><div class="branch-route"><span>School records</span><i aria-hidden="true">→</i><span>School head</span></div></article>
            </div>
        </section>

        <div class="workflow-signin-cta">
            <span class="workflow-cta-icon" aria-hidden="true">↗</span>
            <span><b>Your school workspace is ready when you are.</b><small>Use the account details provided by your school to sign in.</small></span>
            <a href="#home-signin">Go to sign in <span aria-hidden="true">↗</span></a>
        </div>
    </div>
</section>
<aside class="teacher-qr-card" aria-label="Teacher QR attendance access">
    <p class="teacher-qr-eyebrow">TEACHER QR ATTENDANCE</p>
    <div class="teacher-qr-code-wrap">
        <canvas width="148" height="148" data-home-teacher-qr data-qr-url="<?= e($teacherQrLoginUrl) ?>" aria-label="QR code to open Teacher QR Attendance sign in"></canvas>
        <span class="teacher-qr-error" data-home-teacher-qr-error hidden>QR code unavailable. Use the link below.</span>
    </div>
    <p class="teacher-qr-help">Scan with your phone camera</p>
    <a href="<?= e($teacherQrLoginUrl) ?>" data-home-qr-mode-open>Open on this device <span aria-hidden="true">↗</span></a>
</aside>

<nav class="homepage-footer-links" aria-label="Footer links">
    <a href="#home-title">About</a>
    <span aria-hidden="true">&middot;</span>
    <a href="mailto:southernleyte.division@deped.gov.ph?subject=DepEd%20iSchool%20developer%20inquiry" title="Contact the Division about the iSchool developer">Developer</a>
    <span aria-hidden="true">&middot;</span>
    <a href="https://www.deped.gov.ph/about-deped/data-privacy-notice/">Privacy notice</a>
    <span aria-hidden="true">&middot;</span>
    <a href="mailto:southernleyte.division@deped.gov.ph">Contact</a>
    <span aria-hidden="true">&middot;</span>
    <a href="#password-help" data-password-help-open>Sign-in help</a>
    <span class="teacher-qr-footer-separator" aria-hidden="true">&middot;</span>
    <a class="teacher-qr-mobile-link" href="<?= e($teacherQrLoginUrl) ?>" data-home-qr-mode-open>Teacher QR Attendance</a>
    <span aria-hidden="true">&middot;</span>
    <span class="homepage-footer-copyright">&copy; <?= date('Y') ?> iSchool DepEd Division</span>
</nav>

<dialog class="password-help-dialog" id="password-help" aria-labelledby="password-help-title">
    <div class="password-help-content">
        <button class="password-help-close" type="button" data-password-help-close aria-label="Close">&times;</button>
        <p class="signin-eyebrow">ACCOUNT SUPPORT</p>
        <h2 id="password-help-title">Need a password reset?</h2>
        <p>Contact your school administrator. They can reset your account password and provide a temporary one to use at your next sign-in.</p>
        <button class="signin-submit" type="button" data-password-help-close>Got it</button>
    </div>
</dialog>
</body>
</html>
