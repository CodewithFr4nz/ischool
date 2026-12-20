<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';
$user = require_login();
if (($user['role'] ?? '') !== 'gate_guard') {
    redirect('dashboard.php');
}
$pdo = db();
$guardQuery = $pdo->prepare("SELECT id, full_name, school_id, school_name, status FROM users WHERE id = ? AND role = 'gate_guard' LIMIT 1");
$guardQuery->execute([(int)$user['id']]);
$guard = $guardQuery->fetch();
if (!$guard || $guard['status'] !== 'active' || trim((string)$guard['school_id']) === '') {
    logout_current_tab();
    redirect('login.php');
}
$schemaReady = qr_attendance_schema_ready($pdo);
$profilePhotoSchemaReady = qr_attendance_profile_photo_schema_ready($pdo);
$visitSchemaReady = $schemaReady && qr_attendance_visit_schema_ready($pdo);
$today = teacher_attendance_now()->format('Y-m-d');
$qrResultScope = hash('sha256', csrf_token() . '|' . $guard['id'] . '|' . $guard['school_id'] . '|' . $today);
$arrivals = [];
if ($visitSchemaReady) {
    $photoColumn = $profilePhotoSchemaReady ? ', u.profile_photo' : ', NULL AS profile_photo';
    $arrivalQuery = $pdo->prepare("SELECT activity.activity_at, activity.movement, activity.activity_source, u.id AS learner_user_id, u.full_name, lp.grade_level, lp.section_name{$photoColumn} FROM (SELECT e.scanned_at AS activity_at, 'check_in' AS movement, e.source AS activity_source, e.learner_user_id FROM gate_attendance_events e WHERE e.school_id = ? AND e.attendance_date = ? UNION ALL SELECT e.checked_out_at AS activity_at, 'check_out' AS movement, e.checkout_source AS activity_source, e.learner_user_id FROM gate_attendance_events e WHERE e.school_id = ? AND DATE(e.checked_out_at) = ?) activity JOIN users u ON u.id = activity.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id ORDER BY activity.activity_at DESC LIMIT 40");
    $arrivalQuery->execute([(string)$guard['school_id'], $today, (string)$guard['school_id'], $today]);
    $arrivals = $arrivalQuery->fetchAll();
}
$schoolName = trim((string)$guard['school_name']) ?: 'School gate';
$pageTitle = 'Gate check-in | DepEd Portal';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f4f7fb">
    <meta name="ischool-tab-id" content="<?= e(current_tab_id()) ?>">
    <meta name="description" content="School gate learner check-in">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/images/deped-southern-leyte-favicon.svg?v=2">
    <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/style.css') ?>">
    <link rel="stylesheet" href="assets/css/brand.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/brand.css') ?>">
    <link rel="stylesheet" href="assets/css/qr-attendance.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/qr-attendance.css') ?>">
    <link rel="stylesheet" href="assets/css/guard-dashboard-mobile.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/guard-dashboard-mobile.css') ?>">
    <link rel="stylesheet" href="assets/css/guard-attendance.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/guard-attendance.css') ?>">
    <link rel="stylesheet" href="assets/css/dashboard-viewport-scale.css?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/css/dashboard-viewport-scale.css') ?>">
</head>
<body class="qr-gate-interface">
    <div class="qr-gate-app-shell">
    <header class="qr-gate-header"><a class="qr-gate-brand" href="<?= e(tab_url('guard_dashboard.php')) ?>"><img src="assets/images/deped-southern-leyte-favicon.svg" alt=""><span><b>DepEd Portal</b><small>GATE ATTENDANCE</small></span></a><nav class="qr-gate-nav" aria-label="Guard pages"><a href="<?= e(tab_url('guard_dashboard.php')) ?>" aria-current="page">Scanner</a><a href="<?= e(tab_url('guard_attendance.php')) ?>">Weekly attendance</a></nav><div class="qr-gate-account"><span><?= e($user['full_name']) ?></span><a href="<?= e(tab_url('logout.php')) ?>">Sign out</a></div></header>
    <main class="qr-gate-main">
        <div class="qr-gate-intro"><div><p class="eyebrow">SCHOOL ARRIVAL</p><h1>Gate check-in</h1><p class="qr-gate-school"><?= e($schoolName) ?></p><p>Scan the QR card, compare the learner with their account photo, then confirm the visit.</p></div><div class="qr-gate-date"><b><?= e(teacher_attendance_now()->format('l')) ?></b><span><?= e(teacher_attendance_now()->format('F j, Y')) ?></span></div></div>
        <?php if (!$schemaReady): ?>
            <section class="qr-migration-note"><b>QR attendance needs its database migration</b><p>Apply <code>database/migrate_qr_attendance.sql</code> after the teacher attendance and SF1 class migrations, then reload this page.</p></section>
        <?php elseif (!$visitSchemaReady): ?>
            <section class="qr-migration-note"><b>Check-out and weekly attendance need a database update</b><p>Apply <code>database/migrate_gate_attendance_visits.sql</code>. Existing guard and teacher attendance records are retained.</p></section>
        <?php else: ?>
            <div class="qr-gate-grid">
                <section class="qr-scanner-card" aria-labelledby="qr-gate-scan-title" data-qr-scanner data-qr-mode="gate" data-qr-endpoint="qr_attendance_scan.php" data-qr-result-scope="<?= e($qrResultScope) ?>">
                    <div class="qr-panel-heading"><div><p class="eyebrow">READY TO SCAN</p><h2 id="qr-gate-scan-title">Learner QR</h2></div><span class="qr-live-indicator"><i></i> Online</span></div>
                    <div class="qr-movement-picker" role="group" aria-label="Choose attendance action"><button type="button" data-qr-movement-choice="check_in" aria-pressed="true">Check in</button><button type="button" data-qr-movement-choice="check_out" aria-pressed="false">Check out</button></div>
                    <form class="qr-scan-request" data-qr-scan-form><?= csrf_field() ?><input type="hidden" name="mode" value="gate"><input type="hidden" name="movement" value="check_in" data-qr-movement><input type="hidden" name="credential" value=""></form>
                    <div class="qr-camera-frame">
                        <video data-qr-video muted playsinline aria-label="Camera preview for learner QR scanning"></video><canvas data-qr-canvas hidden></canvas>
                        <div class="qr-camera-placeholder" data-qr-camera-placeholder><span aria-hidden="true">▦</span><b>Ready to scan</b><small>Tap Start camera to scan a learner ID.</small></div>
                        <div class="qr-scan-guide" aria-hidden="true"><i></i><span class="qr-scan-beam"></span></div>
                        <div class="qr-scan-hud" data-qr-scan-hud hidden><span class="qr-scan-status"><i aria-hidden="true"></i>Live QR scan</span></div>
                        <div class="qr-scan-processing" data-qr-processing hidden role="status"><span class="qr-scan-spinner" aria-hidden="true"></span><b>QR detected</b><span>Checking attendance…</span></div>
                    </div>
                    <p class="qr-camera-note" data-qr-camera-note>Use your rear camera for a clear view of the QR card.</p>
                    <div class="qr-camera-actions"><button class="qr-button qr-button-primary" type="button" data-qr-start>Start camera</button><button class="qr-button qr-button-secondary" type="button" data-qr-stop disabled>Stop camera</button></div>
                    <div class="qr-scan-result" data-qr-result role="status" aria-live="polite" hidden><span class="qr-result-mark" aria-hidden="true">!</span><div><b data-qr-result-title></b><p data-qr-result-copy></p></div></div>
                    <dialog class="qr-checkin-dialog" data-qr-checkin-dialog aria-labelledby="qr-checkin-title" aria-describedby="qr-checkin-description">
                        <div class="qr-checkin-content">
                            <button class="qr-checkin-close" type="button" data-qr-checkin-close aria-label="Close check-in result">&times;</button>
                            <div class="qr-checkin-symbol" aria-hidden="true">
                                <svg data-qr-success-icon viewBox="0 0 32 32" fill="none"><path d="m8 16 5 5L24 10" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                <svg data-qr-duplicate-icon viewBox="0 0 32 32" fill="none" hidden><circle cx="16" cy="16" r="10" stroke="currentColor" stroke-width="2.5"/><path d="M16 10v6l4 2" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                <svg data-qr-identity-icon viewBox="0 0 32 32" fill="none" hidden><rect x="4" y="6" width="24" height="20" rx="3" stroke="currentColor" stroke-width="2.2"/><circle cx="12" cy="14" r="3" stroke="currentColor" stroke-width="2"/><path d="M7.5 22a4.5 4.5 0 0 1 9 0M19 13h5M19 18h5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                            </div>
                            <p class="qr-checkin-eyebrow" data-qr-checkin-eyebrow>SCHOOL GATE</p>
                            <h2 id="qr-checkin-title" data-qr-checkin-title tabindex="-1">Check-in successful</h2>
                            <p id="qr-checkin-description" class="qr-checkin-description" data-qr-checkin-description></p>
                            <div class="qr-checkin-learner">
                                <div class="qr-checkin-photo-stage">
                                    <img class="qr-checkin-photo" data-qr-checkin-photo alt="" hidden>
                                    <span class="qr-checkin-avatar" data-qr-checkin-initials aria-hidden="true"></span>
                                </div>
                                <h3 data-qr-checkin-name></h3>
                                <p><?= e($schoolName) ?></p>
                            </div>
                            <dl class="qr-checkin-details">
                                <div><dt>Gender</dt><dd data-qr-checkin-gender></dd></div>
                                <div><dt>Grade</dt><dd data-qr-checkin-grade></dd></div>
                                <div class="qr-checkin-section"><dt>Section</dt><dd data-qr-checkin-section></dd></div>
                            </dl>
                            <div class="qr-checkin-time" data-qr-checkin-panel><span>Check-in time</span><strong data-qr-checkin-time></strong><small>First recorded arrival for this visit.</small></div>
                            <div class="qr-checkin-time qr-checkout-time" data-qr-checkout-panel hidden><span>Check-out time</span><strong data-qr-checkout-time></strong><small data-qr-checkout-note>Departure recorded for this visit.</small></div>
                            <p class="qr-identity-instruction" data-qr-identity-instruction hidden>Compare the learner in front of you with this photo before recording attendance.</p>
                            <p class="qr-identity-loading" data-qr-identity-loading hidden>Loading the learner’s account photo…</p>
                            <p class="qr-identity-warning" data-qr-identity-warning role="alert" hidden>No current learner photo is available. Use manual attendance only after checking the learner’s school ID.</p>
                            <p class="qr-identity-error" data-qr-identity-error role="alert" hidden></p>
                            <div class="qr-checkin-actions"><button class="qr-button qr-button-primary" type="button" data-qr-confirm-identity hidden disabled>Confirm identity &amp; record check-in</button><button class="qr-button qr-button-primary" type="button" data-qr-scan-next>Scan next learner <span aria-hidden="true">→</span></button><button class="qr-button qr-button-secondary" type="button" data-qr-checkin-close>Done</button></div>
                        </div>
                    </dialog>
                    <details class="qr-manual-entry"><summary>Use manual attendance if the QR card is unavailable</summary><form method="post" data-qr-manual-form><?= csrf_field() ?><input type="hidden" name="mode" value="manual_gate"><input type="hidden" name="movement" value="check_in" data-qr-movement><label>Learner LRN<input name="lrn" inputmode="numeric" autocomplete="off" maxlength="40" required></label><label>Reason for manual attendance<textarea name="reason" rows="2" maxlength="500" minlength="8" required placeholder="Explain why this QR scan is unavailable"></textarea></label><button class="qr-button qr-button-secondary" type="submit" data-qr-manual-submit>Record check-in</button></form></details>
                </section>
                <section class="qr-arrival-card" aria-labelledby="qr-arrivals-title"><div class="qr-panel-heading"><div><p class="eyebrow">TODAY · <span data-qr-arrival-count><?= count($arrivals) ?></span> SHOWN</p><h2 id="qr-arrivals-title">Recent activity</h2></div><span class="qr-arrival-date"><?= e(teacher_attendance_now()->format('M j')) ?></span></div>
                    <?php if (!$arrivals): ?><div class="qr-empty-state"><span aria-hidden="true">◷</span><b>No activity yet</b><p>Today’s check-ins and check-outs will appear here.</p></div><?php else: ?><div class="qr-arrival-list" data-qr-arrival-list><?php foreach ($arrivals as $arrival): $isOut = $arrival['movement'] === 'check_out'; $arrivalPhoto = qr_attendance_profile_photo_url((int)$arrival['learner_user_id'], isset($arrival['profile_photo']) ? (string)$arrival['profile_photo'] : null); ?><article class="qr-arrival-row"><span class="qr-arrival-check<?= $isOut ? ' is-checkout' : '' ?>" aria-hidden="true"><?= $isOut ? '↗' : '✓' ?></span><div class="qr-arrival-person"><?php if ($arrivalPhoto !== ''): ?><img class="qr-arrival-photo" src="<?= e($arrivalPhoto) ?>" alt="" loading="lazy"><?php else: ?><span class="qr-arrival-photo qr-arrival-photo-fallback" aria-hidden="true"><?= e(initials((string)$arrival['full_name'])) ?></span><?php endif; ?><span class="qr-arrival-copy"><b><?= e($arrival['full_name']) ?></b><small><?= e(trim((string)($arrival['grade_level'] ?? 'Grade not set') . ' · Section: ' . (string)($arrival['section_name'] ?? 'Section not set'))) ?></small></span></div><span class="qr-arrival-time"><?= e(date('g:i A', strtotime((string)$arrival['activity_at']))) ?><small><?= $isOut ? 'Check-out' : 'Check-in' ?> · <?= $arrival['activity_source'] === 'manual' ? 'Manual' : 'QR' ?></small></span></article><?php endforeach; ?></div><?php endif; ?>
                </section>
            </div>
            <p class="qr-privacy-note">The scan displays the learner’s account photo and basic class details for a visual identity check. Contact details, LRN, and the rest of the SF1 record stay private.</p>
        <?php endif; ?>
    </main>
    </div>
    <?php if ($schemaReady): ?><script defer src="assets/js/vendor/jsQR.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/vendor/jsQR.js') ?>"></script><script defer src="assets/js/qr-attendance.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/qr-attendance.js') ?>"></script><?php endif; ?>
</body>
</html>
