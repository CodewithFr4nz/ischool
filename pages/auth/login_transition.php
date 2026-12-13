<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';

$isSignedOutTransition = (string)($_GET['state'] ?? '') === 'signed-out'
    && flash('logout_transition') === '1';

if ($isSignedOutTransition) {
    $transitionHeading = 'You’re signed out';
    $transitionMessage = 'Thanks for visiting the DepEd Portal. Taking you home.';
    $transitionCaption = 'Returning to the portal home…';
    $transitionAriaLabel = 'Signed out successfully';
    $dashboardUrl = tab_url('index.php');
    $pageTitle = 'Signed out | DepEd Portal';
} else {
    $user = require_login();
    if (!in_array((string)($user['role'] ?? ''), ['learner', 'teacher', 'school_head', 'subject_coordinator', 'gate_guard'], true)) {
        logout_current_tab();
        redirect('login.php');
    }

    $transitionHeading = 'Welcome, ' . (string)($user['full_name'] ?? 'learner');
    $transitionMessage = 'We’re preparing your dashboard.';
    $transitionCaption = 'Opening your learning space…';
    $transitionAriaLabel = 'Sign-in successful';
    $dashboardUrl = tab_url(($user['role'] ?? '') === 'gate_guard' ? 'guard_dashboard.php' : 'dashboard.php');
    $pageTitle = 'Preparing your dashboard | DepEd Portal';
}

$dashboardUrlJson = json_encode($dashboardUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f5f8fd">
    <meta http-equiv="refresh" content="3;url=<?= e($dashboardUrl) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/deped-southern-leyte-favicon.svg?v=2">
    <style>
        :root {
            color-scheme: light;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-synthesis: none;
            text-rendering: optimizeLegibility;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        * { box-sizing: border-box; }

        html, body { min-width: 320px; min-height: 100%; margin: 0; }

        body {
            color: #102f70;
            background:
                radial-gradient(ellipse at 50% 47%, rgba(255, 255, 255, .98) 0, rgba(255, 255, 255, .86) 36%, transparent 72%),
                linear-gradient(135deg, #e6f0ff 0%, #f7f9fd 52%, #eaf2ff 100%);
        }

        .login-transition {
            position: relative;
            isolation: isolate;
            display: grid;
            min-height: 100vh;
            min-height: 100svh;
            overflow: hidden;
            place-items: center;
            padding: max(32px, env(safe-area-inset-top)) 24px max(32px, env(safe-area-inset-bottom));
        }

        .transition-waves {
            position: absolute;
            z-index: -1;
            inset: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
        }

        .transition-card {
            position: relative;
            top: 3vh;
            width: min(100%, 950px);
            padding: 0;
            text-align: center;
            animation: card-arrive 420ms cubic-bezier(.2, .7, .2, 1) both;
        }

        .transition-seal {
            display: block;
            width: clamp(120px, 11vw, 180px);
            aspect-ratio: 1;
            height: auto;
            margin: 0 auto 18px;
            border-radius: 50%;
            object-fit: cover;
            object-position: 2.7% center;
            animation: seal-breathe 1.8s ease-in-out infinite alternate;
        }

        .portal-name {
            display: inline-flex;
            align-items: baseline;
            color: #102e59;
            font-size: clamp(42px, 4.1vw, 56px);
            font-weight: 850;
            letter-spacing: -2.8px;
            line-height: 1.05;
        }

        .portal-name span { margin-left: .08em; color: #1681ed; }

        .transition-card h1 {
            margin: 30px 0 10px;
            color: #102e59;
            font-size: clamp(25px, 2.2vw, 34px);
            font-weight: 750;
            letter-spacing: -.8px;
            line-height: 1.17;
        }

        .transition-card > p {
            margin: 0;
            color: #687d9e;
            font-size: clamp(17px, 1.45vw, 21px);
            font-weight: 450;
            line-height: 1.4;
        }

        .transition-progress {
            width: min(556px, 82vw);
            height: 12px;
            overflow: hidden;
            margin: 35px auto 26px;
            border-radius: 999px;
            background: #dfe6f1;
            box-shadow: inset 0 1px 2px rgba(30, 58, 112, .05);
        }

        .transition-progress span {
            display: block;
            width: 0;
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #1687f5, #0645db);
            box-shadow: 0 2px 8px rgba(29, 91, 241, .2);
            animation: progress-fill 3s cubic-bezier(.35, .05, .35, 1) forwards;
        }

        .transition-caption {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 17px;
            color: #687d9e;
            font-size: clamp(15px, 1.25vw, 18px);
            font-weight: 500;
            line-height: 1.35;
        }

        .transition-spinner {
            width: 26px;
            height: 26px;
            flex: 0 0 26px;
            border: 3px solid #b9d7ff;
            border-right-color: #0867ef;
            border-bottom-color: #0867ef;
            border-radius: 50%;
            animation: seal-spin .9s linear infinite;
        }

        @keyframes seal-spin { to { transform: rotate(360deg); } }
        @keyframes seal-breathe { from { transform: scale(.985); } to { transform: scale(1); } }
        @keyframes progress-fill { to { width: 100%; } }
        @keyframes card-arrive {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 640px) {
            .login-transition { padding-inline: 22px; }
            .portal-name { letter-spacing: -2.4px; }
            .transition-card h1 { margin-top: 24px; margin-bottom: 9px; letter-spacing: -.7px; }
            .transition-progress { height: 10px; margin: 28px auto 24px; }
            .transition-caption { gap: 12px; }
            .transition-spinner { width: 24px; height: 24px; flex-basis: 24px; border-width: 3px; }
        }

        @media (max-height: 700px) and (min-width: 641px) {
            .transition-seal { width: 110px; margin-bottom: 4px; }
            .transition-card { top: 0; }
            .transition-card h1 { margin-top: 20px; }
            .transition-progress { margin: 24px auto; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; }
        }
    </style>
</head>
<body>
    <main class="login-transition" role="status" aria-live="polite" aria-label="<?= e($transitionAriaLabel) ?>">
        <svg class="transition-waves" viewBox="0 0 1680 945" preserveAspectRatio="none" aria-hidden="true">
            <defs>
                <linearGradient id="top-wave" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#dceaff"/><stop offset=".48" stop-color="#7eb4f4"/><stop offset="1" stop-color="#1762b5"/></linearGradient>
                <linearGradient id="bottom-wave" x1="1" y1="1" x2="0" y2="0"><stop stop-color="#175aab"/><stop offset=".48" stop-color="#80b3f0"/><stop offset="1" stop-color="#e0ecff"/></linearGradient>
            </defs>
            <path fill="url(#top-wave)" d="M0 0h265C202 68 182 142 95 205 64 227 31 242 0 249Z"/>
            <path fill="#83b5f3" opacity=".38" d="M0 0h185C131 65 101 117 0 166Z"/>
            <path fill="#d5e5fb" d="M0 0h137C101 44 66 79 0 112Z"/>
            <path d="M0 237C111 193 179 121 234 34 250 9 264-6 277-12" stroke="#fff" stroke-opacity=".9" stroke-width="2" fill="none"/>
            <path d="M0 267C104 223 189 154 246 71 267 41 286 17 308 0" stroke="#fff" stroke-opacity=".75" stroke-width="2" fill="none"/>
            <path fill="url(#bottom-wave)" d="M1680 945h-316c81-63 136-132 219-179 33-18 66-30 97-38Z"/>
            <path fill="#83b5f3" opacity=".4" d="M1680 945h-197c73-55 119-106 197-147Z"/>
            <path fill="#d9e8fc" d="M1680 945h-141c51-37 91-75 141-106Z"/>
            <path d="M1680 711c-119 38-185 89-258 155-35 32-70 63-116 91" stroke="#fff" stroke-opacity=".88" stroke-width="2" fill="none"/>
            <path d="M1680 678c-129 43-204 98-279 165-40 36-78 69-127 102" stroke="#fff" stroke-opacity=".75" stroke-width="2" fill="none"/>
        </svg>
        <section class="transition-card">
            <img class="transition-seal" src="assets/images/southern-leyte-division-seal.jpg" alt="" aria-hidden="true">
            <div class="portal-name" aria-label="DepEd Portal">DepEd<span>Portal</span></div>
            <h1><?= e($transitionHeading) ?></h1>
            <p><?= e($transitionMessage) ?></p>
            <div class="transition-progress" aria-hidden="true"><span></span></div>
            <div class="transition-caption"><span class="transition-spinner" aria-hidden="true"></span><span><?= e($transitionCaption) ?></span></div>
        </section>
    </main>
    <script>
        window.setTimeout(function () {
            window.location.replace(<?= $dashboardUrlJson ?: '"index.php"' ?>);
        }, 3000);
    </script>
</body>
</html>
