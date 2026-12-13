<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
$user = require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

if (!in_array((string)($user['role'] ?? ''), ['teacher', 'school_head', 'subject_coordinator'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden']);
    exit;
}

verify_csrf();
echo json_encode(['ok' => true]);
