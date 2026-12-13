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
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <script>try{if(localStorage.getItem('ischool-home-theme')==='dark')document.documentElement.dataset.theme='dark'}catch(e){}</script>
    <link rel="stylesheet" href="assets/css/homepage-signin.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/homepage-signin.css') ?>">
    <script defer src="assets/js/vendor/qrcode.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/vendor/qrcode.js') ?>"></script>
    <script defer src="assets/js/homepage-signin.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/homepage-signin.js') ?>"></script>
</head>
<body class="homepage-signin-page">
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
