<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
$user = require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($user['role'] ?? '') !== 'school_head') {
    http_response_code(403);
    echo json_encode(['available' => false, 'error' => 'forbidden']);
    exit;
}

try {
    $pdo = db();
    $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'user_presence'");
    $tableCheck->execute();
    if ((int)$tableCheck->fetchColumn() === 0) {
        http_response_code(503);
        echo json_encode(['available' => false, 'error' => 'presence_not_configured']);
        exit;
    }

    $schoolQuery = $pdo->prepare("SELECT school_id FROM users WHERE id = ? AND role = 'school_head' AND status = 'active' LIMIT 1");
    $schoolQuery->execute([(int)($user['id'] ?? 0)]);
    $schoolId = trim((string)($schoolQuery->fetchColumn() ?: ''));
    if ($schoolId === '') {
        http_response_code(403);
        echo json_encode(['available' => false, 'error' => 'school_not_configured']);
        exit;
    }

    $query = $pdo->prepare("SELECT u.id, CASE WHEN u.status = 'active' AND p.last_seen_at >= ? THEN 'online' ELSE 'offline' END AS presence_status FROM users u LEFT JOIN user_presence p ON p.user_id = u.id WHERE u.school_id = ? AND u.role IN ('teacher','subject_coordinator','gate_guard')");
    $query->execute([time() - 300, $schoolId]);
    $statuses = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $statuses[(string)(int)$row['id']] = (string)$row['presence_status'];
    }

    echo json_encode(['available' => true, 'statuses' => $statuses], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['available' => false, 'error' => 'presence_unavailable']);
}
