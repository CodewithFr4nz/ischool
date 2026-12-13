<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';

$requestedPortal = (string)($_GET['portal'] ?? $_POST['portal'] ?? '');
$portalModes = ['student', 'subject-coordinator', 'school-head'];
$portalMode = in_array($requestedPortal, $portalModes, true) ? $requestedPortal : '';
$flowRequested = (string)($_GET['flow'] ?? $_POST['flow'] ?? '') === 'teacher-qr';
$teacherQrLoginFlow = $requestedPortal === 'teacher-qr' || $flowRequested;
$portalSigninPage = $portalMode !== '';
$mobileHomepageSignin = (string)($_POST['homepage_mobile_signin'] ?? '') === '1';
$portalDetails = [
    'student' => [
        'class' => 'student', 'eyebrow' => 'STUDENT ACCESS', 'title' => 'Student Portal Sign In',
        'copy' => 'Sign in to access your classes, activities, learning resources, and student services on mobile.',
        'label' => 'Student email or LRN', 'placeholder' => 'Enter your student email or LRN', 'input_type' => 'text',
        'button' => 'Continue to Student Portal', 'note' => 'Student Portal features are mobile ready for learners.',
        'note_kind' => 'phone', 'expected_role' => 'learner',
        'mismatch' => 'Use the learner account registered with this student portal.', 'title_id' => 'student-portal-signin-title',
    ],
    'subject-coordinator' => [
        'class' => 'coordinator', 'eyebrow' => 'SUBJECT COORDINATOR ACCESS', 'title' => 'Subject Coordinator Portal',
        'copy' => 'Sign in to review subject monitoring, coordination updates, and consolidated reports. Mobile access is limited.',
        'label' => 'Coordinator email', 'placeholder' => 'name@school.edu.ph', 'input_type' => 'email',
        'button' => 'Continue to Portal', 'note' => 'For the full Subject Coordinator Dashboard, please sign in on desktop only.',
        'note_kind' => 'laptop', 'expected_role' => 'subject_coordinator',
        'mismatch' => 'Use an active subject coordinator account to access this portal.', 'title_id' => 'coordinator-portal-signin-title',
    ],
    'school-head' => [
        'class' => 'school-head', 'eyebrow' => 'SCHOOL HEAD ACCESS', 'title' => 'School Head Portal',
        'copy' => 'Sign in to access school records, reports, and administrative tools. Mobile access is limited.',
        'label' => 'Official email', 'placeholder' => 'name@school.edu.ph', 'input_type' => 'email',
        'button' => 'Continue to Portal', 'note' => 'For the full School Head Dashboard, please sign in on desktop only.',
        'note_kind' => 'laptop', 'expected_role' => 'school_head',
        'mismatch' => 'Use an active school head account to access this portal.', 'title_id' => 'school-head-portal-signin-title',
    ],
];
$portal = $portalSigninPage ? $portalDetails[$portalMode] : null;
$qrScannerSessionId = filter_var($_GET['session_id'] ?? $_POST['session_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$qrScannerSessionId = max(0, $qrScannerSessionId);
$homeSigninParams = [];
if ($mobileHomepageSignin) $homeSigninParams['mobile_signin'] = '1';
if ($teacherQrLoginFlow) $homeSigninParams['flow'] = 'teacher-qr';
if ($qrScannerSessionId > 0) $homeSigninParams['session_id'] = $qrScannerSessionId;
if (($_GET['notice'] ?? '') === 'accounts-managed-by-school-head') {
    $homeSigninParams['notice'] = 'accounts-managed-by-school-head';
}
if ($teacherQrLoginFlow && in_array($_GET['reason'] ?? '', ['teacher-only', 'account-unavailable'], true)) {
    $homeSigninParams['reason'] = $_GET['reason'];
}
$homeSigninUrl = 'index.php' . ($homeSigninParams ? '?' . http_build_query($homeSigninParams) : '') . '#home-signin';
if ($teacherQrLoginFlow && $_SERVER['REQUEST_METHOD'] !== 'POST') redirect($homeSigninUrl);

$signedInUser = current_user();
$adminOpeningSignin = !$portalSigninPage && $_SERVER['REQUEST_METHOD'] !== 'POST' && current_portal_admin();
if ($signedInUser || $adminOpeningSignin) {
    if (($teacherQrLoginFlow || $mobileHomepageSignin) && ($signedInUser['role'] ?? '') === 'teacher') {
        $scannerDestination = 'teacher_qr_scanner.php';
        if ($qrScannerSessionId > 0) $scannerDestination .= '?' . http_build_query(['session_id' => $qrScannerSessionId]);
        redirect($scannerDestination);
    }
    if ($teacherQrLoginFlow) redirect('login_transition.php');
    // Give this sign-in attempt its own tab context instead of reusing an
    // already-authenticated tab's dashboard session.
    $loginParams = $portalSigninPage ? ['portal' => $portalMode] : $homeSigninParams;
    $loginParams['tab'] = bin2hex(random_bytes(16));
    $loginPage = $portalSigninPage ? 'login.php' : 'index.php';
    header('Location: ' . $loginPage . '?' . http_build_query($loginParams) . ($portalSigninPage ? '' : '#home-signin'));
    exit;
}
if (!$portalSigninPage && $_SERVER['REQUEST_METHOD'] !== 'POST') redirect($homeSigninUrl);

$error = '';
$identifier = '';
$mustChangeUserSelect = app_user_must_change_password_schema_ready() ? 'must_change_password' : '0 AS must_change_password';
$mustChangeLearnerSelect = app_user_must_change_password_schema_ready() ? 'u.must_change_password' : '0 AS must_change_password';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if ($identifier === '' || $password === '') {
        $error = $teacherQrLoginFlow
            ? 'Enter your teacher email and password to continue.'
            : ($portalSigninPage
                ? 'Enter your ' . strtolower($portal['label']) . ' and password to continue.'
                : 'Enter your LRN, staff email address, or administrator username and password to continue.');
    } elseif ($portalSigninPage && $portalMode !== 'student' && !filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter the email address registered to this portal account.';
    } else {
        try {
            if (!$portalSigninPage && !$teacherQrLoginFlow && !filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                $adminRecord = null;
                try {
                    $adminQuery = db()->prepare('SELECT id, username, password_hash, is_active, must_change_password FROM portal_admins WHERE username = ? LIMIT 1');
                    $adminQuery->execute([strtolower($identifier)]);
                    $adminRecord = $adminQuery->fetch() ?: null;
                } catch (Throwable) {
                    // Existing installations can still sign in before the admin migration is applied.
                }
                if ($adminRecord && (bool)$adminRecord['is_active'] && password_verify($password, (string)$adminRecord['password_hash'])) {
                    session_regenerate_id(true);
                    set_current_portal_admin($adminRecord);
                    redirect('admin_dashboard.php');
                }
            }
            if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
                $stmt = db()->prepare("SELECT id, full_name, gender, email, school_id, school_name, password_hash, {$mustChangeUserSelect}, role, status FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([strtolower($identifier)]);
            } else {
                $stmt = db()->prepare("SELECT u.id, u.full_name, u.email, u.school_id, u.school_name, u.password_hash, {$mustChangeLearnerSelect}, u.role, u.status FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.role = 'learner' AND lp.learner_reference = ? LIMIT 1");
                $stmt->execute([$identifier]);
            }
            $record = $stmt->fetch();
            if (!$record || !password_verify($password, $record['password_hash'])) {
                $error = 'Those sign-in details did not match. Check your account ID and password, then try again.';
            } elseif ($portalSigninPage && $record['role'] !== $portal['expected_role']) {
                $error = $portal['mismatch'];
            } elseif ($teacherQrLoginFlow && $record['role'] !== 'teacher') {
                $error = 'The QR scanner is available to teacher accounts only. Sign in with an active teacher account.';
            } elseif (!in_array($record['role'], ['learner', 'teacher', 'school_head', 'subject_coordinator', 'gate_guard'], true)) {
                $error = 'Parents use the learner’s account. Sign in with the learner’s registered LRN and password.';
            } elseif ($record['status'] !== 'active') {
                $error = $record['status'] === 'pending' ? ($record['role'] === 'learner' ? 'Your account is waiting for teacher approval. You can sign in once it is approved.' : 'Your account is waiting for school head approval. You can sign in once it is approved.') : 'This account is currently unavailable. Please contact your school administrator.';
            } else {
                session_regenerate_id(true);
                set_current_user(['id' => (int)$record['id'], 'full_name' => $record['full_name'], 'gender' => $record['gender'] ?? null, 'email' => $record['email'], 'school_id' => $record['school_id'] ?? null, 'school_name' => $record['school_name'] ?? null, 'must_change_password' => (int)($record['must_change_password'] ?? 0), 'role' => $record['role']]);
                if ($teacherQrLoginFlow || ($mobileHomepageSignin && $record['role'] === 'teacher')) {
                    $scannerDestination = 'teacher_qr_scanner.php';
                    if ($qrScannerSessionId > 0) $scannerDestination .= '?' . http_build_query(['session_id' => $qrScannerSessionId]);
                    redirect($scannerDestination);
                }
                redirect('login_transition.php');
            }
        } catch (Throwable $e) { $error = 'The portal could not connect to the database. Follow the setup steps in README.md, then try again.'; }
    }
}
if (!$portalSigninPage || $teacherQrLoginFlow || ($_POST['return_to'] ?? '') === 'homepage') {
    flash('homepage_login_error', $error);
    flash('homepage_login_identifier', $identifier);
    redirect($homeSigninUrl);
}
define('ISCHOOL_PORTAL_SIGNIN_PAGE', true);
$pageTitle = $portal['title'] . ' | DepEd iSchool';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<main class="portal-signin-page portal-signin-<?= e($portal['class']) ?>">
    <div class="portal-signin-stage">
        <a class="portal-signin-back" href="<?= e(tab_url('index.php#home-signin')) ?>"><span aria-hidden="true">&#8592;</span> Back to Portal</a>
        <section class="portal-signin-card" aria-labelledby="<?= e($portal['title_id']) ?>">
            <div class="portal-signin-topline">
                <div class="portal-signin-role-icon" aria-hidden="true">
                    <?php if ($portalMode === 'student'): ?><svg viewBox="0 0 64 64"><path d="m32 7 27 14-27 14L5 21 32 7Z"/><path d="M14 29v15c10 9 26 9 36 0V29M56 22v18M23 49v7l9 5 9-5v-7"/></svg>
                    <?php elseif ($portalMode === 'subject-coordinator'): ?><svg viewBox="0 0 64 64"><path d="m32 7 26 14-26 14L6 21 32 7Z"/><path d="m8 33 24 13 24-13M8 44l24 13 24-13"/></svg>
                    <?php else: ?><svg viewBox="0 0 64 64"><path d="M7 57h50M12 56V27l20-11 20 11v29M24 56V41h16v15"/><path d="M23 32h.1M32 32h.1M41 32h.1M32 16V7m0 0 9 4-9 4"/></svg><?php endif; ?>
                </div>
            </div>
            <div class="portal-signin-heading">
                <p class="portal-signin-eyebrow"><?= e($portal['eyebrow']) ?></p>
                <h1 id="<?= e($portal['title_id']) ?>"><?= e($portal['title']) ?></h1>
                <p class="portal-signin-copy"><?= e($portal['copy']) ?></p>
            </div>
            <div class="portal-signin-form-area">
                <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <form method="post" action="login.php" class="portal-signin-form">
                    <?= csrf_field() ?><input type="hidden" name="portal" value="<?= e($portalMode) ?>">
                    <?php if ($teacherQrLoginFlow): ?><input type="hidden" name="flow" value="teacher-qr"><?php endif; ?>
                    <?php if ($qrScannerSessionId > 0): ?><input type="hidden" name="session_id" value="<?= (int)$qrScannerSessionId ?>"><?php endif; ?>
                    <label for="portal-identifier"><?= e($portal['label']) ?></label>
                    <input id="portal-identifier" type="<?= e($portal['input_type']) ?>" name="identifier" value="<?= e($identifier) ?>" autocomplete="username" required placeholder="<?= e($portal['placeholder']) ?>">
                    <label for="portal-password">Password</label>
                    <div class="portal-password-wrap"><input id="portal-password" type="password" name="password" autocomplete="current-password" required placeholder="Enter your password"><button class="portal-password-toggle" type="button" data-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="portal-password"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/></svg></button></div>
                    <button class="portal-signin-submit" type="submit"><?= e($portal['button']) ?><span aria-hidden="true">&#8594;</span></button>
                </form>
                <aside class="portal-signin-note">
                    <span class="portal-signin-note-icon" aria-hidden="true">
                        <?php if ($portal['note_kind'] === 'phone'): ?><svg viewBox="0 0 48 48"><rect x="12" y="4" width="24" height="40" rx="4"/><path d="M17 9h14v25H17zM21 39h6"/></svg>
                        <?php else: ?><svg viewBox="0 0 48 48"><rect x="6" y="8" width="36" height="26" rx="3"/><path d="M3 39h42l-4-5H7l-4 5Z"/><path d="M17 39h14"/></svg><?php endif; ?>
                    </span>
                    <span class="portal-signin-note-divider" aria-hidden="true"></span>
                    <p><?= e($portal['note']) ?></p>
                </aside>
            </div>
        </section>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
