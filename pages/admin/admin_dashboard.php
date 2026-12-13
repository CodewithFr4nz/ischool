<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/portal_admin_audit.php';
$admin = require_portal_admin();
$pdo = db();
$error = '';
$notice = flash('admin_notice');
$auditSchemaReady = portal_account_audit_schema_ready($pdo);
$values = ['full_name' => '', 'email' => '', 'gender' => '', 'school_district' => '', 'school_id' => ''];
$schoolDirectoryPath = dirname(__DIR__, 2) . '/database/southern_leyte_public_schools.json';
$schoolDirectory = is_file($schoolDirectoryPath)
    ? json_decode((string)file_get_contents($schoolDirectoryPath), true)
    : null;
if (!is_array($schoolDirectory)) $schoolDirectory = [];
$schoolsById = [];
$schoolsByDistrict = [];
foreach ($schoolDirectory as $school) {
    if (!is_array($school)) continue;
    $schoolId = trim((string)($school['school_id'] ?? ''));
    $schoolName = trim((string)($school['school_name'] ?? ''));
    $district = trim((string)($school['district'] ?? ''));
    if ($schoolId === '' || $schoolName === '' || $district === '') continue;
    $school['school_id'] = $schoolId;
    $school['school_name'] = $schoolName;
    $school['district'] = $district;
    $schoolsById[$schoolId] = $school;
    $schoolsByDistrict[$district][] = $school;
}
uksort($schoolsByDistrict, 'strnatcasecmp');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if (!$auditSchemaReady) throw new DomainException('Account audit logging is not set up. Apply database/migrate_portal_account_audit.sql, then reload this page.');

        if ($action === 'create_school_head') {
            foreach (['full_name', 'email', 'gender', 'school_district', 'school_id'] as $field) {
                $values[$field] = trim((string)($_POST[$field] ?? ''));
            }
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            $values['email'] = strtolower($values['email']);
            if (mb_strlen($values['full_name']) < 2 || mb_strlen($values['full_name']) > 120) throw new DomainException('Enter the school head’s full name (2 to 120 characters).');
            if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190) throw new DomainException('Enter a valid email address.');
            if (!in_array($values['gender'], ['male', 'female'], true)) throw new DomainException('Choose Male or Female for the account.');
            if (!isset($schoolsById[$values['school_id']])) throw new DomainException('Choose a school from the Southern Leyte school directory.');
            $selectedSchool = $schoolsById[$values['school_id']];
            if ($selectedSchool['district'] !== $values['school_district']) throw new DomainException('The selected school does not belong to that district. Choose the district and school again.');
            $values['school_name'] = $selectedSchool['school_name'];
            if (strlen($password) < 10 || strlen($password) > 200) throw new DomainException('Set an initial password between 10 and 200 characters.');
            if ($password !== $confirm) throw new DomainException('The initial passwords do not match.');

            $existingSchoolHead = $pdo->prepare("SELECT id FROM users WHERE role = 'school_head' AND status = 'active' AND school_id = ? LIMIT 1");
            $existingSchoolHead->execute([$values['school_id']]);
            if ($existingSchoolHead->fetchColumn()) throw new DomainException('An active school-head account already exists for this school.');

            $pdo->beginTransaction();
            $createSchoolHead = $pdo->prepare("INSERT INTO users (full_name, gender, email, school_id, school_name, password_hash, role, status) VALUES (?, ?, ?, ?, ?, ?, 'school_head', 'active')");
            $createSchoolHead->execute([
                $values['full_name'], $values['gender'], $values['email'], $values['school_id'],
                $values['school_name'], password_hash($password, PASSWORD_DEFAULT),
            ]);
            portal_account_audit_record($pdo, $admin, 'school_head_created', 'school_head', (int)$pdo->lastInsertId(), $values['full_name'], $values['email'], $values['school_id'], $values['school_name']);
            $pdo->commit();
            flash('admin_notice', 'School-head account created. Share the sign-in email and initial password directly with the account holder.');
            redirect('admin_dashboard.php');
        }

        if ($action === 'reset_school_head_password') {
            $accountId = filter_var($_POST['account_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $password = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            if (!$accountId) throw new DomainException('Choose a valid school-head account.');
            if (strlen($password) < 10 || strlen($password) > 200) throw new DomainException('Set a password between 10 and 200 characters.');
            if ($password !== $confirm) throw new DomainException('The new passwords do not match.');

            $pdo->beginTransaction();
            $accountQuery = $pdo->prepare("SELECT id, full_name, email, school_id, school_name, password_hash, status FROM users WHERE id = ? AND role = 'school_head' LIMIT 1 FOR UPDATE");
            $accountQuery->execute([(int)$accountId]);
            $account = $accountQuery->fetch();
            if (!$account || $account['status'] !== 'active') throw new DomainException('Only an active school-head account can have its password reset.');
            if (password_verify($password, (string)$account['password_hash'])) throw new DomainException('Choose a password different from the account’s current password.');

            $savePassword = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND role = 'school_head' AND status = 'active'");
            $savePassword->execute([password_hash($password, PASSWORD_DEFAULT), (int)$accountId]);
            if ($savePassword->rowCount() !== 1) throw new DomainException('The password could not be updated. Refresh and try again.');
            portal_account_audit_record($pdo, $admin, 'school_head_password_reset', 'school_head', (int)$account['id'], (string)$account['full_name'], $account['email'] ?: null, $account['school_id'] ?: null, $account['school_name'] ?: null);
            $pdo->commit();
            flash('admin_notice', 'Password updated. Share the new password with the school head privately.');
            redirect('admin_dashboard.php');
        }

        throw new DomainException('Choose a valid administrator action.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getCode() === '23000'
            ? 'An account with that email address already exists.'
            : 'The school-head account could not be saved. Check the database setup and try again.';
    } catch (Throwable) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'The administrator action could not be completed. Check the database setup and try again.';
    }
}

$schoolHeads = $pdo->query("SELECT id, full_name, email, school_id, school_name, status, created_at FROM users WHERE role = 'school_head' ORDER BY created_at DESC, id DESC")->fetchAll();
foreach ($schoolHeads as &$schoolHead) {
    $schoolHead['school_district'] = $schoolsById[(string)($schoolHead['school_id'] ?? '')]['district'] ?? 'District not in directory';
}
unset($schoolHead);
$auditEvents = [];
if ($auditSchemaReady) {
    $auditEvents = $pdo->query('SELECT action, target_type, target_name, target_identifier, school_id, school_name, actor_username, ip_address, created_at FROM portal_account_audit_logs ORDER BY created_at DESC, id DESC LIMIT 50')->fetchAll();
}
$pageTitle = 'Administrator dashboard | DepEd School Portal';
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
    <script defer src="assets/js/admin-dashboard.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/admin-dashboard.js') ?>"></script>
</head>
<body class="admin-portal">
    <header class="admin-topbar">
        <a class="admin-brand" href="admin_dashboard.php"><img src="assets/images/deped-southern-leyte-favicon.svg" alt=""><span><b>DepEd Portal</b><small>Administrator workspace</small></span></a>
        <div class="admin-topbar-actions"><a class="admin-settings-link" href="admin_account_settings.php">Account settings</a><span>Signed in as <b><?= e($admin['username']) ?></b></span><form method="post" action="admin_logout.php"><?= csrf_field() ?><button class="admin-logout" type="submit">Sign out</button></form></div>
    </header>
    <main class="admin-dashboard-main">
        <div class="admin-page-heading"><div><p class="admin-eyebrow">SOUTHERN LEYTE · ACCOUNT MANAGEMENT</p><h1>School-head accounts</h1><p>Create active accounts and assign each school head to a district and public school.</p></div><span class="admin-count-chip"><?= count($schoolHeads) ?> account<?= count($schoolHeads) === 1 ? '' : 's' ?></span></div>
        <?php if ($notice): ?><div class="admin-alert admin-alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="admin-alert admin-alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$auditSchemaReady): ?><div class="admin-alert admin-alert-info" role="status">Account management is paused until audit logging is set up. Run <code>database/migrate_portal_account_audit.sql</code> in the portal database, then reload this page.</div><?php endif; ?>

            <section class="admin-overview-cards" aria-label="Southern Leyte school directory overview">
                <article class="admin-overview-card"><span>Provisioned school heads</span><b><?= count($schoolHeads) ?></b><small>Accounts created in this portal</small></article>
                <article class="admin-overview-card"><span>Districts</span><b><?= count($schoolsByDistrict) ?></b><small>Southern Leyte school districts</small></article>
                <article class="admin-overview-card"><span>Public schools</span><b><?= count($schoolsById) ?></b><small>Available for school-head assignment</small></article>
            </section>
            <div class="admin-dashboard-grid">
                <section class="admin-panel" aria-labelledby="create-school-head-heading">
                    <p class="admin-eyebrow">NEW ACCOUNT</p><h2 id="create-school-head-heading">Create a school head</h2>
                    <p class="admin-panel-intro">Choose a district first, then assign the account to one of its public schools. The account will be active immediately.</p>
                    <form method="post" action="admin_dashboard.php" class="admin-form-grid">
                        <?= csrf_field() ?><input type="hidden" name="action" value="create_school_head">
                        <label class="admin-field admin-field-wide">Full name<input type="text" name="full_name" value="<?= e($values['full_name']) ?>" autocomplete="name" maxlength="120" required></label>
                        <label class="admin-field admin-field-wide">Email address<input type="email" name="email" value="<?= e($values['email']) ?>" autocomplete="email" maxlength="190" required></label>
                        <label class="admin-field">District<select id="admin-school-district" name="school_district" required><option value="">Choose a district</option><?php foreach ($schoolsByDistrict as $districtName => $districtSchools): ?><option value="<?= e($districtName) ?>" <?= $values['school_district'] === $districtName ? 'selected' : '' ?>><?= e($districtName) ?> · <?= count($districtSchools) ?> schools</option><?php endforeach; ?></select></label>
                        <label class="admin-field">Public school<select id="admin-school-select" name="school_id" data-selected-school="<?= e($values['school_id']) ?>" required disabled><option value="">Choose a district first</option></select><small>School ID is included in each school option.</small></label>
                        <label class="admin-field admin-field-wide">Gender<select name="gender" required><option value="">Choose gender</option><option value="female" <?= $values['gender'] === 'female' ? 'selected' : '' ?>>Female</option><option value="male" <?= $values['gender'] === 'male' ? 'selected' : '' ?>>Male</option></select></label>
                        <label class="admin-field">Initial password<input type="password" name="password" autocomplete="new-password" minlength="10" maxlength="200" required><small>At least 10 characters.</small></label>
                        <label class="admin-field">Confirm initial password<input type="password" name="confirm_password" autocomplete="new-password" minlength="10" maxlength="200" required></label>
                        <div class="admin-form-actions admin-field-wide"><button class="admin-button admin-button-primary" type="submit" <?= !$auditSchemaReady ? 'disabled' : '' ?>>Create school-head account</button></div>
                    </form>
                    <p class="admin-source-note">Directory source: TeacherPH’s directory of DepEd public school data for SY 2024–25, as of 25 October 2025. Confirm later school renames or ID changes against the live BEIS masterlist.</p>
                </section>

                <section class="admin-panel admin-account-list" aria-labelledby="school-head-list-heading">
                    <div class="admin-list-heading"><div><p class="admin-eyebrow">PORTAL ACCOUNTS</p><h2 id="school-head-list-heading">Existing school heads</h2></div><span class="admin-count-chip"><?= count($schoolHeads) ?></span></div>
                    <?php if (!$schoolHeads): ?>
                        <div class="admin-empty-state"><span aria-hidden="true">♧</span><b>No school-head accounts yet</b><p>Create the first account using the form.</p></div>
                    <?php else: ?>
                        <div class="admin-table-wrap"><table><thead><tr><th>Name</th><th>District</th><th>School</th><th>Status</th><th>Created</th><th>Action</th></tr></thead><tbody>
                        <?php foreach ($schoolHeads as $schoolHead): ?>
                            <tr>
                                <td><b><?= e($schoolHead['full_name']) ?></b><small><?= e($schoolHead['email'] ?? '') ?></small></td>
                                <td><?= e($schoolHead['school_district']) ?></td>
                                <td><b><?= e($schoolHead['school_name'] ?? '') ?></b><small>ID: <?= e($schoolHead['school_id'] ?? '') ?></small></td>
                                <td><span class="admin-status-chip admin-status-<?= e((string)$schoolHead['status']) ?>"><?= e(ucfirst((string)$schoolHead['status'])) ?></span></td>
                                <td><?= e(date('M j, Y', strtotime((string)$schoolHead['created_at']))) ?></td>
                                <td>
                                    <?php if ($schoolHead['status'] === 'active' && $auditSchemaReady): ?>
                                        <details class="admin-reset-control">
                                            <summary class="admin-button admin-button-secondary">Reset password</summary>
                                            <form method="post" action="admin_dashboard.php" class="admin-reset-form">
                                                <?= csrf_field() ?><input type="hidden" name="action" value="reset_school_head_password"><input type="hidden" name="account_id" value="<?= (int)$schoolHead['id'] ?>">
                                                <p>Set a new password for <?= e($schoolHead['full_name']) ?>. The current password will stop working. Share the new password privately.</p>
                                                <label class="admin-field">New password<input type="password" name="new_password" autocomplete="new-password" minlength="10" maxlength="200" required></label>
                                                <label class="admin-field">Confirm new password<input type="password" name="confirm_password" autocomplete="new-password" minlength="10" maxlength="200" required></label>
                                                <button class="admin-button admin-button-primary" type="submit">Save password</button>
                                            </form>
                                        </details>
                                    <?php else: ?>
                                        <span class="admin-action-unavailable"><?= $schoolHead['status'] === 'active' ? 'Audit setup required' : 'Account unavailable' ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody></table></div>
                    <?php endif; ?>
                </section>
            </div>
            <section class="admin-panel admin-audit-panel" aria-labelledby="admin-audit-heading">
                <div class="admin-list-heading"><div><p class="admin-eyebrow">ACCOUNT ACTIVITY</p><h2 id="admin-audit-heading">Audit log</h2></div><span class="admin-count-chip">Latest <?= $auditSchemaReady ? count($auditEvents) : 0 ?></span></div>
                <?php if (!$auditSchemaReady): ?>
                    <p class="admin-audit-empty">Apply the audit-log migration to enable school-head account management and activity history.</p>
                <?php elseif (!$auditEvents): ?>
                    <p class="admin-audit-empty">Account creation and password changes will appear here.</p>
                <?php else: ?>
                    <div class="admin-table-wrap admin-audit-table"><table><thead><tr><th>Date</th><th>Activity</th><th>Account</th><th>School</th><th>Performed by</th><th>IP address</th></tr></thead><tbody>
                    <?php foreach ($auditEvents as $event):
                        $eventLabel = match ((string)$event['action']) {
                            'school_head_created' => 'School-head account created',
                            'school_head_password_reset' => 'School-head password reset',
                            'portal_admin_password_changed' => 'Administrator password changed',
                            default => 'Account activity',
                        };
                        $eventSchool = (string)($event['target_type'] ?? '') === 'school_head'
                            ? trim((string)($event['school_name'] ?? '') . ((string)($event['school_id'] ?? '') !== '' ? ' · ID ' . (string)$event['school_id'] : ''))
                            : '—';
                    ?>
                        <tr>
                            <td><?= e(date('M j, Y g:i A', strtotime((string)$event['created_at']))) ?></td>
                            <td><b><?= e($eventLabel) ?></b></td>
                            <td><b><?= e($event['target_name']) ?></b><small><?= e($event['target_identifier'] ?? '') ?></small></td>
                            <td><?= e($eventSchool !== '' ? $eventSchool : '—') ?></td>
                            <td><?= e($event['actor_username']) ?></td>
                            <td><?= e($event['ip_address'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section>
    </main>
    <script type="application/json" id="admin-school-directory-data"><?= json_encode(array_values($schoolDirectory), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
</body>
</html>
