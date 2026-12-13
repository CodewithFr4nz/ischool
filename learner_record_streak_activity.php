<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/learner_streaks.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Use a learning resource to continue.']);
    exit;
}

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Your sign-in expired. Refresh the page and sign in again.']);
    exit;
}

$pdo = db();
$activeUser = $pdo->prepare("SELECT role, status FROM users WHERE id = ? LIMIT 1");
$activeUser->execute([(int)$user['id']]);
$activeState = $activeUser->fetch(PDO::FETCH_ASSOC);
if (!$activeState || $activeState['role'] !== 'learner' || $activeState['status'] !== 'active') {
    http_response_code(403);
    echo json_encode(['error' => 'This activity is only available to active learner accounts.']);
    exit;
}

verify_csrf(true);
if ((string)($_POST['activity'] ?? '') !== 'resource_open') {
    http_response_code(422);
    echo json_encode(['error' => 'Choose a learning resource to continue.']);
    exit;
}

try {
    $days = learner_streak_record_activity($pdo, (int)$user['id']);
    echo json_encode(['ok' => true, 'streak_days' => $days]);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['error' => 'Your learning activity could not be recorded.']);
}
