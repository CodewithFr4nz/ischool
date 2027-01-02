<?php
$schoolHeadStaffSchoolId = trim((string)($user['school_id'] ?? ''));
$schoolHeadStaffReady = school_head_staff_provisioning_ready($pdo);
$schoolHeadStaffCatalog = [];
$schoolHeadStaffSubjectAssignments = [];
$schoolHeadPasswordAccounts = [];
$schoolHeadPresenceReady = false;
$schoolHeadCreatedCredential = null;
$createdCredentialFlash = flash('staff_created_credential');
if (is_string($createdCredentialFlash)) {
    $decodedCredential = json_decode($createdCredentialFlash, true);
    if (is_array($decodedCredential)) $schoolHeadCreatedCredential = $decodedCredential;
}

try {
    $presenceTableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'user_presence'");
    $presenceTableCheck->execute();
    $schoolHeadPresenceReady = (int)$presenceTableCheck->fetchColumn() > 0;
} catch (Throwable) {
    $schoolHeadPresenceReady = false;
}

if ($schoolHeadStaffReady && $schoolHeadStaffSchoolId !== '') {
    $schoolHeadStaffCatalog = school_head_staff_subject_catalog($pdo, $schoolHeadStaffSchoolId);
    $schoolHeadStaffSubjectAssignments = school_head_staff_catalog_assignments($pdo, $schoolHeadStaffSchoolId);
    $schoolHeadPasswordAccounts = school_head_staff_accounts($pdo, $schoolHeadStaffSchoolId, $schoolHeadPresenceReady);
}
?>
<section class="dash-panel school-head-page-panel school-head-password-panel" aria-labelledby="school-head-password-title" data-school-head-presence data-presence-endpoint="<?= $schoolHeadPresenceReady ? e(tab_url('school_head_presence.php')) : '' ?>">
    <div class="panel-heading">
        <div><p class="eyebrow">SCHOOL PERSONNEL</p><h2 id="school-head-password-title">Staff accounts</h2><p>Create teachers and subject coordinators for <?= e((string)($user['school_name'] ?? 'your school')) ?>, assign coordinator subjects, and manage school staff access.</p></div>
        <span class="panel-count"><?= count($schoolHeadPasswordAccounts) ?> staff account<?= count($schoolHeadPasswordAccounts) === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($schoolHeadStaffSchoolId === ''): ?>
        <div class="inline-hint"><b>This school-head account needs a School ID.</b><p>Ask the portal administrator to assign this account to a school before managing staff.</p></div>
    <?php elseif (!$schoolHeadStaffReady): ?>
        <div class="inline-hint"><b>Staff account setup is not complete.</b><p>Apply <code>database/migrate_school_head_staff_provisioning.sql</code> to enable staff creation, subject assignment, and forced password changes.</p></div>
    <?php endif; ?>

    <?php if ($schoolHeadCreatedCredential): ?>
        <section class="dash-panel school-head-staff-credential" aria-labelledby="staff-credential-title" role="status">
            <div class="panel-heading"><div><p class="eyebrow">SHOW ONCE</p><h3 id="staff-credential-title">Temporary sign-in password</h3></div></div>
            <p>Share this temporary password directly with <?= e((string)($schoolHeadCreatedCredential['full_name'] ?? 'the staff member')) ?>. They must replace it after signing in.</p>
            <p><b>Email:</b> <?= e((string)($schoolHeadCreatedCredential['email'] ?? '')) ?> · <b>Role:</b> <?= e(role_label((string)($schoolHeadCreatedCredential['role'] ?? 'teacher'))) ?></p>
            <?php if (!empty($schoolHeadCreatedCredential['subjects'])): ?><p><b>Subjects:</b> <?= e(implode(', ', array_map('strval', (array)$schoolHeadCreatedCredential['subjects']))) ?></p><?php endif; ?>
            <p><code><?= e((string)($schoolHeadCreatedCredential['temporary_password'] ?? '')) ?></code></p>
            <p class="field-hint">This password will not be shown again. Use Reset password if it is lost before the staff member changes it.</p>
        </section>
    <?php endif; ?>

    <?php if ($schoolHeadStaffReady && $schoolHeadStaffSchoolId !== ''): ?>
        <?php if (!$schoolHeadPresenceReady): ?><div class="inline-hint school-head-password-note">Online status tracking is not enabled yet. Apply <code>database/migrate_user_presence.sql</code> to show live staff presence.</div><?php endif; ?>

        <div class="school-head-staff-management-grid">
            <section class="dash-panel form-panel school-head-page-panel" aria-labelledby="school-subject-catalog-title">
                <div class="panel-heading"><div><p class="eyebrow">SUBJECT SETUP</p><h3 id="school-subject-catalog-title">Subjects at your school</h3></div><span class="panel-count"><?= count($schoolHeadStaffCatalog) ?> subjects</span></div>
                <p>Add the subject names that coordinators can be assigned to. Multiple coordinators may share a subject; you decide how many your school needs.</p>
                <form method="post" class="tool-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="add_school_subject">
                    <label>Subject name<input name="subject_name" maxlength="100" required placeholder="e.g. Mathematics"></label>
                    <button class="button button-primary" type="submit">Add subject</button>
                </form>
                <?php if ($schoolHeadStaffCatalog): ?>
                    <ul class="school-head-subject-catalog-list">
                        <?php foreach ($schoolHeadStaffCatalog as $subjectName): $assignedCoordinators = $schoolHeadStaffSubjectAssignments[$subjectName] ?? []; ?>
                        <li><b><?= e($subjectName) ?></b><span><?php if ($assignedCoordinators): ?><?= count($assignedCoordinators) ?> coordinator<?= count($assignedCoordinators) === 1 ? '' : 's' ?>: <?= e(implode(', ', array_map(static fn($coordinator) => $coordinator['name'] . ($coordinator['status'] === 'active' ? '' : ' (' . $coordinator['status'] . ')'), $assignedCoordinators))) ?><?php else: ?>No coordinator assigned yet<?php endif; ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <div class="empty-state compact-empty"><b>No subjects added yet</b><p>Add the subjects offered at your school before creating subject-coordinator accounts.</p></div>
                <?php endif; ?>
            </section>

            <section class="dash-panel form-panel school-head-page-panel" aria-labelledby="create-school-staff-title">
                <div class="panel-heading"><div><p class="eyebrow">NEW ACCOUNT</p><h3 id="create-school-staff-title">Create staff account</h3></div></div>
                <p>The account is attached to this school. A temporary password is generated and must be changed at first sign-in.</p>
                <form method="post" class="tool-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="create_school_staff_account">
                    <div class="form-row"><label>Full name<input name="full_name" maxlength="120" required autocomplete="name"></label><label>Email address<input name="email" type="email" maxlength="190" required autocomplete="email"></label></div>
                    <div class="form-row"><label>Role<select name="role" required><option value="teacher">Teacher</option><option value="subject_coordinator">Subject coordinator</option></select></label><label>Gender<select name="gender" required><option value="">Choose gender</option><option value="female">Female</option><option value="male">Male</option></select></label></div>
                    <fieldset class="school-head-coordinator-subject-picker"<?= !$schoolHeadStaffCatalog ? ' disabled' : '' ?>>
                        <legend>Subjects this coordinator handles <span class="optional">Required for subject coordinators</span></legend>
                        <?php if ($schoolHeadStaffCatalog): ?>
                            <div class="school-head-coordinator-subject-options">
                                <?php foreach ($schoolHeadStaffCatalog as $subjectName): $assignedCount = count($schoolHeadStaffSubjectAssignments[$subjectName] ?? []); ?>
                                    <label class="school-head-coordinator-subject-option"><input type="checkbox" name="subject_names[]" value="<?= e($subjectName) ?>"><span><?= e($subjectName) ?></span><?php if ($assignedCount): ?><small><?= $assignedCount ?> assigned</small><?php endif; ?></label>
                                <?php endforeach; ?>
                            </div>
                            <small class="field-hint">Select every subject this coordinator will review. One coordinator can handle several subjects, and a subject can be shared by multiple coordinators.</small>
                        <?php else: ?>
                            <small class="field-hint">Add subjects at your school first, then choose the subjects this coordinator will handle.</small>
                        <?php endif; ?>
                    </fieldset>
                    <button class="button button-primary" type="submit">Create account</button>
                </form>
            </section>
        </div>

        <section class="dash-panel school-head-page-panel" aria-labelledby="school-head-staff-list-title">
            <div class="panel-heading"><div><p class="eyebrow">SCHOOL PERSONNEL</p><h3 id="school-head-staff-list-title">Your school’s staff</h3></div><span class="panel-count"><?= count($schoolHeadPasswordAccounts) ?> accounts</span></div>
            <?php if (!$schoolHeadPasswordAccounts): ?>
                <div class="empty-state"><span class="empty-state-icon">&#128100;</span><b>No staff accounts found</b><p>Teachers, subject coordinators, and gate guards assigned to this school will appear here.</p></div>
            <?php else: ?>
                <div class="table-wrap school-head-password-table-wrap">
                    <table class="school-head-password-table">
                        <thead><tr><th scope="col">Staff member</th><th scope="col">Role and subjects</th><th scope="col">Status</th><th scope="col">Presence</th><th scope="col">Manage access</th></tr></thead>
                        <tbody>
                        <?php foreach ($schoolHeadPasswordAccounts as $account): $isOnline = (int)$account['is_online'] === 1; ?>
                            <tr class="school-head-password-row">
                                <td><div class="school-head-password-account"><span class="profile-avatar small-avatar"><?= e(initials((string)$account['full_name'])) ?></span><div class="school-head-password-identity"><b><?= e($account['full_name']) ?></b><small><?= e((string)($account['email'] ?: 'No email address')) ?></small></div></div></td>
                                <td>
                                    <b><?= e(role_label((string)$account['role'])) ?></b>
                                    <?php if ($account['role'] === 'subject_coordinator'): ?>
                                        <?php if ($account['subjects']): ?><small class="table-subtitle"><?= e(implode(', ', $account['subjects'])) ?></small><?php else: ?><small class="table-subtitle">No subjects assigned</small><?php endif; ?>
                                        <form method="post" class="school-head-coordinator-subject-form">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="save_coordinator_subjects"><input type="hidden" name="target_user_id" value="<?= (int)$account['id'] ?>">
                                            <fieldset class="school-head-coordinator-subject-picker is-compact"<?= !$schoolHeadStaffCatalog ? ' disabled' : '' ?>>
                                                <legend>Subjects handled by <?= e($account['full_name']) ?></legend>
                                                <?php if ($schoolHeadStaffCatalog): ?>
                                                    <div class="school-head-coordinator-subject-options">
                                                        <?php foreach ($schoolHeadStaffCatalog as $subjectName): ?><label class="school-head-coordinator-subject-option"><input type="checkbox" name="subject_names[]" value="<?= e($subjectName) ?>"<?= in_array($subjectName, $account['subjects'], true) ? ' checked' : '' ?>><span><?= e($subjectName) ?></span></label><?php endforeach; ?>
                                                    </div>
                                                    <small class="field-hint">Check all subjects this coordinator should review.</small>
                                                <?php else: ?>
                                                    <small class="field-hint">Add a school subject above before assigning subjects.</small>
                                                <?php endif; ?>
                                            </fieldset>
                                            <button class="button button-quiet" type="submit">Save subjects</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(ucfirst((string)$account['status'])) ?></td>
                                <td><span class="school-head-presence-status<?= $isOnline ? ' is-online' : ' is-offline' ?>" data-presence-user-id="<?= (int)$account['id'] ?>"><i aria-hidden="true"></i><?= $isOnline ? 'Online' : 'Offline' ?></span></td>
                                <td>
                                    <form method="post" class="school-head-password-form" autocomplete="off" data-password-reset-form>
                                        <?= csrf_field() ?><input type="hidden" name="action" value="reset_account_password"><input type="hidden" name="target_user_id" value="<?= (int)$account['id'] ?>">
                                        <input type="password" name="new_password" minlength="10" maxlength="200" autocomplete="new-password" placeholder="New temporary password" aria-label="New temporary password for <?= e($account['full_name']) ?>" required>
                                        <input type="password" name="confirm_password" minlength="10" maxlength="200" autocomplete="new-password" placeholder="Confirm password" aria-label="Confirm password for <?= e($account['full_name']) ?>" required>
                                        <button class="button button-primary" type="submit">Reset password</button>
                                    </form>
                                    <?php if (in_array($account['status'], ['active', 'suspended'], true)): ?>
                                        <form method="post" class="school-head-staff-status-form">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="change_school_staff_status"><input type="hidden" name="target_user_id" value="<?= (int)$account['id'] ?>"><input type="hidden" name="status" value="<?= $account['status'] === 'active' ? 'suspended' : 'active' ?>">
                                            <button class="button button-quiet" type="submit"><?= $account['status'] === 'active' ? 'Suspend access' : 'Restore access' ?></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>

<dialog class="staff-approval-dialog school-head-password-dialog" data-password-reset-dialog aria-labelledby="password-reset-dialog-title" aria-describedby="password-reset-dialog-description">
    <div class="staff-approval-dialog-content">
        <span class="staff-approval-dialog-icon" aria-hidden="true">&#9888;</span><p class="eyebrow">CONFIRM PASSWORD CHANGE</p><h2 id="password-reset-dialog-title">Change this account’s password?</h2>
        <p id="password-reset-dialog-description" data-password-reset-description>Are you sure you want to change this account’s password?</p>
        <div class="staff-approval-dialog-actions"><button type="button" data-password-reset-cancel>Cancel</button><button type="button" data-password-reset-confirm>Yes, reset password</button></div>
    </div>
</dialog>

<?php if (is_string($passwordResetSuccess) && $passwordResetSuccess !== ''): ?>
<dialog class="staff-approval-dialog school-head-password-dialog school-head-password-success-dialog" data-password-reset-success-dialog aria-labelledby="password-reset-success-title" aria-describedby="password-reset-success-description">
    <div class="staff-approval-dialog-content"><span class="staff-approval-dialog-icon" aria-hidden="true">&#10003;</span><p class="eyebrow">PASSWORD UPDATED</p><h2 id="password-reset-success-title">Temporary password set</h2><p id="password-reset-success-description"><?= e($passwordResetSuccess) ?></p><div class="staff-approval-dialog-actions"><button type="button" data-password-reset-success-close>Close</button></div></div>
</dialog>
<?php endif; ?>
