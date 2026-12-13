<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/portal_admin_audit.php';
$admin = require_portal_admin();
$pdo = db();
$error = '';
$notice = flash('admin_settings_notice');
$auditSchemaReady = portal_account_audit_schema_ready($pdo);
$mustChangePassword = (bool)$admin['must_change_password'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (!$auditSchemaReady) throw new DomainException('Audit logging is not set up. Apply database/migrate_portal_account_audit.sql, then reload this page.');
        if ((string)($_POST['action'] ?? '') !== 'change_admin_password') throw new DomainException('Choose a valid account setting.');
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        $currentPasswordQuery = $pdo->prepare('SELECT password_hash FROM portal_admins WHERE id = ? AND is_active = 1 LIMIT 1');
        $currentPasswordQuery->execute([(int)$admin['id']]);
        $currentPasswordHash = $currentPasswordQuery->fetchColumn();
        if (!is_string($currentPasswordHash) || !password_verify($currentPassword, $currentPasswordHash)) throw new DomainException('Enter your current administrator password correctly.');
        if (strlen($newPassword) < 12 || strlen($newPassword) > 200) throw new DomainException('Choose a new password between 12 and 200 characters.');
        if ($newPassword !== $confirmPassword) throw new DomainException('The new passwords do not match.');
        if (password_verify($newPassword, $currentPasswordHash)) throw new DomainException('Choose a password different from your current password.');
        $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        if (!is_string($newPasswordHash) || $newPasswordHash === '') throw new RuntimeException('Password hashing failed.');
        $pdo->beginTransaction();
        $savePassword = $pdo->prepare('UPDATE portal_admins SET password_hash = ?, must_change_password = 0 WHERE id = ? AND is_active = 1');
        $savePassword->execute([$newPasswordHash, (int)$admin['id']]);
        if ($savePassword->rowCount() !== 1) throw new DomainException('The administrator password could not be updated. Sign in again and retry.');
        portal_account_audit_record($pdo, $admin, 'portal_admin_password_changed', 'portal_admin', (int)$admin['id'], 'Portal administrator', (string)$admin['username']);
        $pdo->commit();
        set_current_portal_admin(array_merge($admin, ['must_change_password' => 0]));
        flash('admin_settings_notice', 'Administrator password updated.');
        redirect('admin_account_settings.php');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
    } catch (Throwable) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'The administrator password could not be updated. Check the database setup and try again.';
    }
}

$pageTitle = 'Account settings | DepEd School Portal';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f8fd">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/deped-southern-leyte-favicon.svg?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/admin-dashboard.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/admin-dashboard.css') ?>">
    <link rel="stylesheet" href="assets/css/dashboard-viewport-scale.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/dashboard-viewport-scale.css') ?>">
</head>
<body class="admin-portal">
    <header class="admin-topbar">
        <a class="admin-brand" href="admin_dashboard.php"><img src="assets/images/deped-southern-leyte-favicon.svg" alt=""><span><b>DepEd Portal</b><small>Administrator workspace</small></span></a>
        <div class="admin-topbar-actions"><a class="admin-settings-link" href="admin_dashboard.php">Back to dashboard</a><span>Signed in as <b><?= e($admin['username']) ?></b></span><form method="post" action="admin_logout.php"><?= csrf_field() ?><button class="admin-logout" type="submit">Sign out</button></form></div>
    </header>
    <main class="admin-dashboard-main admin-settings-main">
        <div class="admin-page-heading"><div><p class="admin-eyebrow">ADMINISTRATOR PROFILE</p><h1>Account settings</h1><p>Manage sign-in security for the portal administrator account.</p></div></div>
        <?php if ($notice): ?><div class="admin-alert admin-alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="admin-alert admin-alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$auditSchemaReady): ?><div class="admin-alert admin-alert-info" role="status">Apply <code>database/migrate_portal_account_audit.sql</code> to enable account-management audit records.</div><?php endif; ?>
        <?php if ($mustChangePassword): ?><div class="admin-alert admin-alert-info" role="status">You’re using the initial administrator password. You can update it here at any time.</div><?php endif; ?>
        <section class="admin-panel admin-password-panel" aria-labelledby="admin-password-heading">
            <p class="admin-eyebrow">SIGN-IN SECURITY</p><h2 id="admin-password-heading">Change administrator password</h2>
            <p>Enter your current password, then choose a new password with at least 12 characters.</p>
            <form method="post" action="admin_account_settings.php" class="admin-form-grid">
                <?= csrf_field() ?><input type="hidden" name="action" value="change_admin_password">
                <label class="admin-field admin-field-wide">Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
                <label class="admin-field">New password<input type="password" name="new_password" autocomplete="new-password" minlength="12" maxlength="200" required></label>
                <label class="admin-field">Confirm new password<input type="password" name="confirm_password" autocomplete="new-password" minlength="12" maxlength="200" required></label>
                <div class="admin-form-actions admin-field-wide"><button class="admin-button admin-button-primary" type="submit" <?= !$auditSchemaReady ? 'disabled' : '' ?>>Update password</button></div>
            </form>
        </section>
    </main>
</body>
</html>
