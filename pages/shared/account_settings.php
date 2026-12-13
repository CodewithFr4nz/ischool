<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/profile_photo.php';

$user = require_login();
$pdo = db();
$mustChangeUserSelect = app_user_must_change_password_schema_ready() ? 'must_change_password' : '0 AS must_change_password';
$accountQuery = $pdo->prepare("SELECT id, full_name, gender, email, school_id, school_name, password_hash, {$mustChangeUserSelect}, role, status, profile_photo FROM users WHERE id = ? LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$account = $accountQuery->fetch(PDO::FETCH_ASSOC);
$allowedRoles = ['learner', 'teacher', 'school_head', 'subject_coordinator'];
if (!$account || $account['status'] !== 'active' || !in_array((string)$account['role'], $allowedRoles, true)) {
    logout_current_tab();
    redirect('login.php');
}

$role = (string)$account['role'];
$mustChangePassword = (bool)($account['must_change_password'] ?? false);
$isSchoolStaff = in_array($role, ['teacher', 'school_head', 'subject_coordinator'], true);
$hasTeacherAiSettings = $role === 'teacher';
$hasSchoolHeadGeminiSettings = $role === 'school_head';
if ($hasTeacherAiSettings) {
    require_once dirname(__DIR__, 2) . '/includes/teacher_ai.php';
    $teacherAiSchemaReady = teacher_ai_schema_ready($pdo);
    $teacherAiCancellationSchemaReady = teacher_ai_cancellation_schema_ready($pdo);
    $teacherAiEmergencyGeminiAvailable = teacher_ai_emergency_gemini_available();
}
$schoolIdentityValues = [
    'school_id' => (string)($account['school_id'] ?? ''),
    'school_name' => (string)($account['school_name'] ?? ''),
];
$accountSettingsPages = [];
if ($isSchoolStaff) $accountSettingsPages['school'] = 'School information';
$accountSettingsPages['profile'] = 'Profile';
$accountSettingsPages['security'] = 'Password';
if ($hasTeacherAiSettings) $accountSettingsPages['ai'] = 'AI connections';
if ($hasSchoolHeadGeminiSettings) $accountSettingsPages['gemini'] = 'Gemini connection';
$accountSettingsPageKeys = array_keys($accountSettingsPages);
$accountSettingsSection = (string)($_POST['settings_section'] ?? $_GET['section'] ?? $accountSettingsPageKeys[0]);
if (!isset($accountSettingsPages[$accountSettingsSection])) $accountSettingsSection = $accountSettingsPageKeys[0];
if ($mustChangePassword && $accountSettingsSection !== 'security') redirect('account_settings.php?section=security&force=1');
$accountSettingsPageIndex = (int)array_search($accountSettingsSection, $accountSettingsPageKeys, true);
$user = array_merge($user, [
    'id' => (int)$account['id'],
    'full_name' => (string)$account['full_name'],
    'gender' => $account['gender'] ?? null,
    'email' => $account['email'] ?? null,
    'school_id' => $account['school_id'] ?? null,
    'school_name' => $account['school_name'] ?? null,
    'must_change_password' => (int)($account['must_change_password'] ?? 0),
    'role' => $role,
    'profile_photo' => $account['profile_photo'] ?? null,
]);
set_current_user($user);

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $requestedAction = (string)($_POST['action'] ?? '');
        if ($mustChangePassword && $requestedAction !== 'change_password') {
            throw new DomainException('Change your temporary password before using the rest of the portal.');
        }
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'upload_profile_photo') {
            flash('notice', save_profile_photo($pdo, $user));
            redirect('account_settings.php?section=' . rawurlencode($accountSettingsSection));
        }
        if (in_array($action, ['save_gemini_server_key', 'remove_gemini_server_key'], true)) {
            if (!$hasSchoolHeadGeminiSettings || $accountSettingsSection !== 'gemini') {
                throw new DomainException('Open Gemini connection from School Head account settings to manage the server key.');
            }
            if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$account['password_hash'])) {
                throw new DomainException('Enter your current school-head password to change the Gemini server key.');
            }
            $geminiSettings = app_gemini_api_key_settings();
            if (in_array((string)$geminiSettings['source'], ['environment', 'config'], true)) {
                throw new DomainException('The active Gemini key is managed by the server environment or protected configuration and cannot be changed here.');
            }
            if ($action === 'save_gemini_server_key') {
                app_save_website_gemini_api_key((string)($_POST['gemini_api_key'] ?? ''));
                flash('notice', 'The protected Gemini server key was saved.');
            } else {
                app_remove_website_gemini_api_key();
                flash('notice', 'The website-managed Gemini key was removed.');
            }
            redirect('account_settings.php?section=gemini');
        }
        if ($action === 'update_school_identity') {
            $schoolIdentityValues = [
                'school_id' => trim((string)($_POST['school_id'] ?? '')),
                'school_name' => trim((string)($_POST['school_name'] ?? '')),
            ];
        }
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $currentHash = (string)$account['password_hash'];
        if (!password_verify($currentPassword, $currentHash)) {
            throw new DomainException('Your current password is incorrect.');
        }

        if ($action === 'update_name') {
            $newName = trim((string)($_POST['full_name'] ?? ''));
            if ($newName === '' || !mb_check_encoding($newName, 'UTF-8') || mb_strlen($newName, 'UTF-8') > 120 || preg_match('/[\x00-\x1F\x7F]/u', $newName)) {
                throw new DomainException('Enter a name of 1 to 120 characters without control characters.');
            }
            if ($newName === (string)$account['full_name']) {
                throw new DomainException('That is already your current name.');
            }

            $update = $pdo->prepare("UPDATE users SET full_name = ? WHERE id = ? AND role = ? AND status = 'active' AND password_hash = ?");
            $update->execute([$newName, (int)$account['id'], $role, $currentHash]);
            if ($update->rowCount() !== 1) {
                throw new DomainException('Your name could not be updated. Refresh the page and try again.');
            }

            $user['full_name'] = $newName;
            set_current_user($user);
            flash('notice', 'Your name has been updated.');
            redirect('account_settings.php?section=profile');
        }

        if ($action === 'update_school_identity') {
            if (!$isSchoolStaff) {
                throw new DomainException('School information is available for staff accounts only.');
            }
            $schoolId = $schoolIdentityValues['school_id'];
            $schoolName = $schoolIdentityValues['school_name'];
            if ($schoolId === '' || !mb_check_encoding($schoolId, 'UTF-8') || mb_strlen($schoolId, 'UTF-8') > 30 || preg_match('/[\x00-\x1F\x7F]/u', $schoolId)) {
                throw new DomainException('Enter a School ID of 1 to 30 characters without control characters.');
            }
            if ($schoolName === '' || !mb_check_encoding($schoolName, 'UTF-8') || mb_strlen($schoolName, 'UTF-8') > 180 || preg_match('/[\x00-\x1F\x7F]/u', $schoolName)) {
                throw new DomainException('Enter a school name of 1 to 180 characters without control characters.');
            }
            if ($schoolId === (string)($account['school_id'] ?? '') && $schoolName === (string)($account['school_name'] ?? '')) {
                throw new DomainException('Your school information is already up to date.');
            }

            $pdo->beginTransaction();
            try {
                $update = $pdo->prepare("UPDATE users SET school_id = ?, school_name = ? WHERE id = ? AND role = ? AND status = 'active' AND password_hash = ?");
                $update->execute([$schoolId, $schoolName, (int)$account['id'], $role, $currentHash]);
                if ($update->rowCount() !== 1) {
                    throw new DomainException('Your school information could not be updated. Refresh the page and try again.');
                }

                if ($role === 'teacher') {
                    $profileTable = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_school_profiles'");
                    $profileTable->execute();
                    if ((int)$profileTable->fetchColumn() > 0) {
                        $profile = $pdo->prepare('INSERT INTO teacher_school_profiles (teacher_id, school_id, school_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE school_id = VALUES(school_id), school_name = VALUES(school_name)');
                        $profile->execute([(int)$account['id'], $schoolId, $schoolName]);
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }

            $account['school_id'] = $schoolId;
            $account['school_name'] = $schoolName;
            $user['school_id'] = $schoolId;
            $user['school_name'] = $schoolName;
            set_current_user($user);
            flash('notice', 'Your school information has been updated.');
            redirect('account_settings.php?section=school');
        }

        if ($action === 'change_password') {
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['confirm_password'] ?? '');
            if (strlen($newPassword) < 10 || strlen($newPassword) > 200) {
                throw new DomainException('Choose a new password between 10 and 200 characters.');
            }
            if ($newPassword !== $confirmPassword) {
                throw new DomainException('The new passwords do not match.');
            }
            if (password_verify($newPassword, $currentHash)) {
                throw new DomainException('Choose a password different from your current one.');
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if (app_user_must_change_password_schema_ready()) {
                $update = $pdo->prepare("UPDATE users SET password_hash = ?, must_change_password = 0, password_changed_at = NOW() WHERE id = ? AND role = ? AND status = 'active' AND password_hash = ?");
                $update->execute([$newHash, (int)$account['id'], $role, $currentHash]);
            } else {
                $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role = ? AND status = 'active' AND password_hash = ?");
                $update->execute([$newHash, (int)$account['id'], $role, $currentHash]);
            }
            if ($update->rowCount() !== 1) {
                throw new DomainException('Your password could not be updated. Refresh the page and try again.');
            }

            $account['must_change_password'] = 0;
            $user['must_change_password'] = 0;
            set_current_user($user);
            flash('notice', $mustChangePassword ? 'Your temporary password has been changed. You can now use your portal.' : 'Your password has been updated.');
            if ($mustChangePassword) redirect('login_transition.php');
            redirect('account_settings.php?section=security');
        }

        throw new DomainException('Choose an account action and try again.');
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        $error = 'Your account could not be updated. Please try again.';
    }
}

$notice = flash('notice');
$pageTitle = 'Account settings';
$schoolHeadDashboardShell = $role === 'school_head';
$subjectCoordinatorDashboardShell = $role === 'subject_coordinator';
$staffDashboardSidebarHideCommunication = $isSchoolStaff;
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php if ($isSchoolStaff): ?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy">
            <p class="division-masthead-kicker">Department of Education</p>
            <h2>Schools Division of Southern Leyte</h2>
            <div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div>
        </div>
    </div>
</section>
<?php endif; ?>
<main class="dashboard-page teacher-portal-page account-settings-page" data-account-settings data-teacher-tool="account-settings">
    <div class="dash-topline"><div class="wrap teacher-dash-top-inner"><span><i class="live-dot"></i> <?= e(role_label($role)) ?> account</span><span><?= date('l, F j, Y') ?></span></div></div>
    <div class="wrap teacher-dashboard-wrap account-settings-wrap">
        <div class="teacher-workspace account-settings-workspace<?= $role === 'learner' ? ' learner-workspace' : '' ?>">
            <?php if ($role === 'learner'): ?>
                <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <?php else: ?>
                <?php include dirname(__DIR__, 2) . '/includes/staff_dashboard_sidebar.php'; ?>
            <?php endif; ?>
            <div class="teacher-main account-settings-main<?= $role === 'learner' ? ' learner-main' : '' ?>">
        <div class="account-settings-heading">
            <div><p class="eyebrow">YOUR ACCOUNT</p><h1>Account settings</h1><p><?= $hasTeacherAiSettings ? 'Update your profile, password, school information, or AI providers.' : ($hasSchoolHeadGeminiSettings ? 'Update your profile, school information, password, or protected Gemini connection.' : ($isSchoolStaff ? 'Update your name, school information, or password.' : 'Update your name or change your password.')) ?></p></div>
        </div>
        <?php if ($mustChangePassword): ?><div class="alert alert-success" role="status"><b>Set a new password to continue.</b> Your school provided a temporary password. Change it here before opening your dashboard.</div><?php endif; ?>
        <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <nav class="account-settings-pagination" aria-label="Account settings pages">
            <?php if ($accountSettingsPageIndex > 0): $previousSection = $accountSettingsPageKeys[$accountSettingsPageIndex - 1]; ?>
                <a class="account-settings-page-arrow" href="<?= e(tab_url('account_settings.php?section=' . $previousSection)) ?>" rel="prev" aria-label="Previous page: <?= e($accountSettingsPages[$previousSection]) ?>">&larr; Previous</a>
            <?php else: ?><span class="account-settings-page-arrow is-disabled" aria-disabled="true">&larr; Previous</span><?php endif; ?>
            <ol>
                <?php foreach ($accountSettingsPageKeys as $pageIndex => $pageKey): ?>
                    <li><a class="account-settings-page-link<?= $pageKey === $accountSettingsSection ? ' is-current' : '' ?>" href="<?= e(tab_url('account_settings.php?section=' . $pageKey)) ?>"<?= $pageKey === $accountSettingsSection ? ' aria-current="page"' : '' ?>><span><?= $pageIndex + 1 ?></span><b><?= e($accountSettingsPages[$pageKey]) ?></b></a></li>
                <?php endforeach; ?>
            </ol>
            <?php if ($accountSettingsPageIndex < count($accountSettingsPageKeys) - 1): $nextSection = $accountSettingsPageKeys[$accountSettingsPageIndex + 1]; ?>
                <a class="account-settings-page-arrow" href="<?= e(tab_url('account_settings.php?section=' . $nextSection)) ?>" rel="next" aria-label="Next page: <?= e($accountSettingsPages[$nextSection]) ?>">Next &rarr;</a>
            <?php else: ?><span class="account-settings-page-arrow is-disabled" aria-disabled="true">Next &rarr;</span><?php endif; ?>
        </nav>
        <p class="account-settings-page-caption">Page <?= $accountSettingsPageIndex + 1 ?> of <?= count($accountSettingsPageKeys) ?> · <?= e($accountSettingsPages[$accountSettingsSection]) ?></p>
        <div class="account-settings-grid account-settings-grid-single">
            <?php if ($isSchoolStaff && $accountSettingsSection === 'school'): ?>
            <section class="dash-panel account-settings-card account-settings-school-card" aria-labelledby="account-school-title">
                <div class="panel-heading"><div><p class="eyebrow">SCHOOL DETAILS</p><h2 id="account-school-title">Your school information</h2></div></div>
                <p class="account-settings-help">Add the School ID and full school name for your staff account. Confirm your password to save the change.</p>
                <form method="post" class="tool-form account-settings-school-form" autocomplete="on">
                    <?= csrf_field() ?>
                    <input type="hidden" name="settings_section" value="school">
                    <input type="hidden" name="action" value="update_school_identity">
                    <label for="account-school-id">School ID<input id="account-school-id" type="text" name="school_id" value="<?= e($schoolIdentityValues['school_id']) ?>" maxlength="30" autocomplete="off" required></label>
                    <label for="account-school-name">School name<input id="account-school-name" type="text" name="school_name" value="<?= e($schoolIdentityValues['school_name']) ?>" maxlength="180" autocomplete="organization" required></label>
                    <div class="password-field account-settings-password-field">
                        <label for="school-current-password">Current password</label>
                        <div class="password-input-wrap"><input id="school-current-password" type="password" name="current_password" autocomplete="current-password" required><button class="password-toggle" type="button" data-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="school-current-password"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"></path><circle cx="12" cy="12" r="3"></circle></svg></button></div>
                    </div>
                    <button class="button button-primary" type="submit">Save school information</button>
                </form>
            </section>
            <?php endif; ?>
            <?php if ($accountSettingsSection === 'profile'): ?>
            <section class="dash-panel account-settings-card account-settings-profile-card" aria-labelledby="account-name-title">
                <div class="panel-heading"><div><p class="eyebrow">PROFILE</p><h2 id="account-name-title">Change your name</h2></div></div>
                <p class="account-settings-help">Your updated name will appear across your account. Confirm your password to save the change.</p>
                <form method="post" class="tool-form" autocomplete="on">
                    <?= csrf_field() ?>
                    <input type="hidden" name="settings_section" value="profile">
                    <input type="hidden" name="action" value="update_name">
                    <label for="account-full-name">Full name<input id="account-full-name" type="text" name="full_name" value="<?= e($user['full_name']) ?>" maxlength="120" autocomplete="name" required></label>
                    <div class="password-field account-settings-password-field">
                        <label for="name-current-password">Current password</label>
                        <div class="password-input-wrap"><input id="name-current-password" type="password" name="current_password" autocomplete="current-password" required><button class="password-toggle" type="button" data-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="name-current-password"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"></path><circle cx="12" cy="12" r="3"></circle></svg></button></div>
                    </div>
                    <button class="button button-primary" type="submit">Save name</button>
                </form>
            </section>
            <?php endif; ?>
            <?php if ($accountSettingsSection === 'security'): ?>
            <section class="dash-panel account-settings-card" aria-labelledby="account-password-title">
                <div class="panel-heading"><div><p class="eyebrow">SECURITY</p><h2 id="account-password-title">Change your password</h2></div></div>
                <p class="account-settings-help"><?= $mustChangePassword ? 'Choose a new password with 10 to 200 characters. Enter the temporary password as your current password.' : 'Choose a new password with 10 to 200 characters. Confirm your current password first.' ?></p>
                <form method="post" class="tool-form" autocomplete="on">
                    <?= csrf_field() ?>
                    <input type="hidden" name="settings_section" value="security">
                    <input type="hidden" name="action" value="change_password">
                    <div class="password-field account-settings-password-field">
                        <label for="password-current">Current password</label>
                        <div class="password-input-wrap"><input id="password-current" type="password" name="current_password" autocomplete="current-password" required><button class="password-toggle" type="button" data-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="password-current"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"></path><circle cx="12" cy="12" r="3"></circle></svg></button></div>
                    </div>
                    <div class="password-field account-settings-password-field">
                        <label for="password-new">New password</label>
                        <div class="password-input-wrap"><input id="password-new" type="password" name="new_password" autocomplete="new-password" minlength="10" maxlength="200" required><button class="password-toggle" type="button" data-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="password-new"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"></path><circle cx="12" cy="12" r="3"></circle></svg></button></div>
                    </div>
                    <div class="password-field account-settings-password-field">
                        <label for="password-confirm">Confirm new password</label>
                        <div class="password-input-wrap"><input id="password-confirm" type="password" name="confirm_password" autocomplete="new-password" minlength="10" maxlength="200" required><button class="password-toggle" type="button" data-password-toggle aria-label="Show password" aria-pressed="false" aria-controls="password-confirm"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-6 10-6 10 6 10 6-3.6 6-10 6-10-6-10-6Z"></path><circle cx="12" cy="12" r="3"></circle></svg></button></div>
                    </div>
                    <button class="button button-primary" type="submit"><?= $mustChangePassword ? 'Set new password' : 'Update password' ?></button>
                </form>
            </section>
            <?php endif; ?>
            <?php if ($hasTeacherAiSettings && $accountSettingsSection === 'ai'): ?>
                <?php include dirname(__DIR__, 2) . '/includes/teacher_ai_settings_panel.php'; ?>
            <?php endif; ?>
            <?php if ($hasSchoolHeadGeminiSettings && $accountSettingsSection === 'gemini'): ?>
                <?php include dirname(__DIR__, 2) . '/includes/school_head_gemini_settings_view.php'; ?>
            <?php endif; ?>
        </div>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
