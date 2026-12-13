<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';

$pageContext = learner_page_context('learner_qr_card.php');
$pdo = $pageContext['pdo'];
$user = $pageContext['user'];
$notice = $pageContext['notice'];
$error = $pageContext['error'];
$qrSchemaReady = qr_attendance_schema_ready($pdo);
$qrCard = null;
$qrCardActive = false;
$qrKeyReady = false;

header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if ($qrSchemaReady) {
    try {
        qr_attendance_pii_key();
        $qrKeyReady = true;
    } catch (Throwable) {
        $qrKeyReady = false;
    }

    $qrQuery = $pdo->prepare("SELECT u.full_name, lp.grade_level, lp.section_name, q.credential_ciphertext FROM learner_qr_credentials q JOIN users u ON u.id = q.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE q.learner_user_id = ? AND q.revoked_at IS NULL LIMIT 1");
    $qrQuery->execute([(int)$user['id']]);
    $qrRecord = $qrQuery->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($qrRecord) {
        $qrCardActive = true;
        if (!empty($qrRecord['credential_ciphertext']) && $qrKeyReady) {
            try {
                $candidateToken = qr_attendance_decrypt((string)$qrRecord['credential_ciphertext']);
                if (preg_match('/\A[A-Za-z0-9_-]{40,48}\z/', $candidateToken)) {
                    $qrCard = [
                        'full_name' => (string)$qrRecord['full_name'],
                        'grade_level' => (string)($qrRecord['grade_level'] ?? ''),
                        'section_name' => (string)($qrRecord['section_name'] ?? ''),
                        'token' => $candidateToken,
                    ];
                }
            } catch (Throwable) {
                $qrCard = null;
            }
        }
    }
}

$pageTitle = 'My QR Card';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="qr-card">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">LEARNER ID</p><h2>My QR Card</h2><p>Show this personal attendance code at the school gate or when your teacher records class attendance.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if (!$qrSchemaReady): ?>
                    <section class="qr-issue-cards learner-qr-wallet" aria-labelledby="learner-qr-wallet-title"><div class="qr-issue-cards-head"><div><p class="eyebrow">YOUR LEARNER ID</p><h3 id="learner-qr-wallet-title">My attendance QR</h3><p>QR attendance has not been fully set up for this school yet.</p></div></div><div class="qr-wallet-note" role="status"><b>Your QR card is not available yet</b><p>Ask your school administrator to finish the QR attendance setup.</p></div></section>
                <?php else: ?>
                    <section class="qr-issue-cards learner-qr-wallet" aria-labelledby="learner-qr-wallet-title">
                        <div class="qr-issue-cards-head"><div><p class="eyebrow">YOUR LEARNER ID</p><h3 id="learner-qr-wallet-title">My attendance QR</h3><p>Keep this code private. You can show it on your phone or print a copy for attendance check-ins.</p></div><?php if ($qrCard): ?><button class="button button-primary" type="button" data-qr-print>Print my QR card</button><?php endif; ?></div>
                        <?php if ($qrCard): ?>
                            <div class="qr-card-grid"><article class="qr-learner-card learner-qr-wallet-card" data-qr-card-token="<?= e($qrCard['token']) ?>"><canvas width="180" height="180" aria-label="Attendance QR code for <?= e($qrCard['full_name']) ?>"></canvas><span><b><?= e($qrCard['full_name']) ?></b><small><?= e(trim(($qrCard['grade_level'] ?: 'Grade not set') . ' · ' . ($qrCard['section_name'] ?: 'Section not set'))) ?></small><em>LEARNER ID · QR ATTENDANCE</em></span></article></div>
                        <?php else: ?>
                            <div class="qr-wallet-note" role="status">
                                <?php if (!$qrKeyReady): ?><b>Your QR card needs secure setup</b><p>Ask your school administrator to check the protected QR encryption key. Your teacher can reissue the card after setup is corrected.</p>
                                <?php elseif ($qrCardActive): ?><b>Your current card is active but cannot be displayed</b><p>This card was issued before secure viewing was enabled or its protected data could not be read. Ask your teacher to reissue your QR card from SF1 → Student accounts; the old code will stop working after replacement.</p>
                                <?php else: ?><b>No QR card issued yet</b><p>Ask your teacher to issue your learner QR card from SF1 → Student accounts.</p><?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
