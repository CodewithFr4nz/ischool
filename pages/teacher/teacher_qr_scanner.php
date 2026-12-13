<?php
declare(strict_types=1);

define('ISCHOOL_TEACHER_TOOL_PAGE', 'qr-scanner');
define('ISCHOOL_TEACHER_QR_SCANNER_STANDALONE', true);
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';

$requestedSessionId = filter_var($_GET['session_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$requestedSessionId = max(0, $requestedSessionId);
$loginParams = ['flow' => 'teacher-qr'];
if ($requestedSessionId > 0) $loginParams['session_id'] = $requestedSessionId;
$loginUrl = 'index.php?' . http_build_query($loginParams) . '#home-signin';

$user = current_user();
if (!$user) redirect($loginUrl);
if (($user['role'] ?? '') !== 'teacher') {
    $loginParams['reason'] = 'teacher-only';
    redirect('index.php?' . http_build_query($loginParams) . '#home-signin');
}

$pdo = db();
$activeTeacher = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND status = 'active' LIMIT 1");
$activeTeacher->execute([(int)($user['id'] ?? 0)]);
if (!$activeTeacher->fetchColumn()) {
    logout_current_tab();
    $loginParams['reason'] = 'account-unavailable';
    redirect('index.php?' . http_build_query($loginParams) . '#home-signin');
}

$role = 'teacher';
$pageTitle = 'Teacher Mobile QR Scanner | DepEd School Portal';
$qrAttendanceSchemaReady = qr_attendance_schema_ready($pdo);
$teacherQrScannerData = teacher_attendance_mobile_scanner_data($pdo, $user, $requestedSessionId);
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<main class="teacher-qr-standalone-main">
    <div class="wrap">
        <?php require dirname(__DIR__, 2) . '/includes/teacher_qr_scanner_view.php'; ?>
    </div>
</main>
</body>
</html>
