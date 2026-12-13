<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_attendance.php';
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$rawBody = file_get_contents('php://input', false, null, 0, 8193);
if (!is_string($rawBody) || $rawBody === '' || strlen($rawBody) > 8192) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_request']);
    exit;
}

try {
    $signature = (string)($_SERVER['HTTP_X_ISCHOOL_SIGNATURE'] ?? '');
    if (!teacher_attendance_handle_sms_webhook(db(), $rawBody, $signature)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'invalid_signature_or_event']);
        exit;
    }
    http_response_code(200);
    echo json_encode(['ok' => true]);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'temporarily_unavailable']);
}
