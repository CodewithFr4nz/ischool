<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Referrer-Policy: no-referrer');
$token = trim((string)(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? ($_POST['token'] ?? '') : ($_GET['token'] ?? '')));
$message = 'This verification link is invalid or has expired. Ask the school to send a new confirmation link.';
$verified = false;
$canConfirm = false;
if (preg_match('/\A[A-Za-z0-9_-]{40,48}\z/', $token)) {
    try {
        $pdo = db();
        qr_attendance_require_schema($pdo);
        $now = teacher_attendance_now_sql();
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            verify_csrf();
            $update = $pdo->prepare('UPDATE learner_guardian_email_contacts SET verified_at = ?, verification_token_hash = NULL, verification_expires_at = NULL, updated_by = created_by, updated_at = ? WHERE verification_token_hash = ? AND verification_expires_at >= ? AND is_active = 1');
            $update->execute([$now, $now, hash('sha256', $token), $now]);
            $verified = $update->rowCount() === 1;
            if ($verified) $message = 'This email address is confirmed. The school can now send school-arrival notices for the linked learner.';
        } else {
            $check = $pdo->prepare('SELECT id FROM learner_guardian_email_contacts WHERE verification_token_hash = ? AND verification_expires_at >= ? AND is_active = 1 LIMIT 1');
            $check->execute([hash('sha256', $token), $now]);
            $canConfirm = (bool)$check->fetchColumn();
        }
    } catch (Throwable) {
        $message = 'Email confirmation is temporarily unavailable. Contact the school and ask them to send a new link.';
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#f4f7fb"><title>Confirm guardian email | DepEd Portal</title><link rel="icon" type="image/svg+xml" href="assets/images/deped-southern-leyte-favicon.svg"><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/qr-attendance.css"></head><body class="qr-verify-page"><main class="qr-verify-card"><img src="assets/images/deped-southern-leyte-favicon.svg" alt="" width="52" height="52"><p class="eyebrow"><?= $verified ? 'EMAIL CONFIRMED' : 'EMAIL CONFIRMATION' ?></p><h1><?= $verified ? 'You’re all set' : ($canConfirm ? 'Confirm school-arrival notices' : 'Could not confirm this address') ?></h1><p><?= $canConfirm ? 'Confirm that this is the right email address for school-arrival updates.' : e($message) ?></p><?php if ($canConfirm): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>"><button class="button button-primary" type="submit">Confirm email address</button></form><?php else: ?><a class="button button-primary" href="login.php">Go to DepEd Portal</a><?php endif; ?></main></body></html>
