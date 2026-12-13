<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/learner_streaks.php';
require_once __DIR__ . '/includes/learner_daily_quests.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Use the quest answer form to continue.']);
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
    echo json_encode(['error' => 'This quest is only available to active learner accounts.']);
    exit;
}

verify_csrf(true);

$learnerId = (int)$user['id'];
if (!learner_daily_quest_schema_ready($pdo)) {
    http_response_code(503);
    echo json_encode(['error' => 'Today’s quest is not ready yet.']);
    exit;
}

try {
    $context = learner_daily_quest_context($pdo, $learnerId);
    $quest = $context['quest'];
    if (!is_array($quest)) throw new DomainException('Today’s quest could not be loaded. Refresh the page and try again.');

    $action = (string)($_POST['quest_action'] ?? '');
    if ($action === 'show_solution') {
        $result = learner_daily_quest_complete($pdo, $learnerId, (string)$context['date'], true);
        $result['message'] = 'Here is how to solve it. Your learning stamp is saved.';
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($action !== 'answer') throw new DomainException('Choose an answer to continue.');
    $choice = filter_var($_POST['choice'] ?? null, FILTER_VALIDATE_INT);
    if ($choice === false || !array_key_exists((int)$choice, $quest['choices'])) {
        throw new DomainException('Choose one of the answers shown.');
    }

    if ($context['completed']) {
        echo json_encode([
            'completed' => true,
            'already_completed' => true,
            'streak_repaired' => $context['streak_repaired'],
            'streak_days' => learner_streak_schema_ready($pdo) ? learner_streak_current_days($pdo, $learnerId) : 0,
            'streak_available' => learner_streak_schema_ready($pdo),
            'stamp_count' => $context['stamp_count'],
            'collection' => $context['collection'],
            'explanation' => $quest['explanation'],
            'reveal' => $quest['reveal'],
            'message' => 'You already earned today’s stamp.',
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ((int)$choice !== (int)$quest['answer']) {
        $attempt = $pdo->prepare("UPDATE learner_daily_quest_days SET attempt_count = attempt_count + 1 WHERE learner_user_id = ? AND quest_date = ? AND status = 'ready'");
        $attempt->execute([$learnerId, $context['date']]);
        echo json_encode([
            'correct' => false,
            'completed' => false,
            'hint' => $quest['hint'],
            'message' => 'Not quite. Try again with this hint.',
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    $result = learner_daily_quest_complete($pdo, $learnerId, (string)$context['date'], false);
    $result['correct'] = true;
    $result['explanation'] = $quest['explanation'];
    $result['reveal'] = $quest['reveal'];
    $result['message'] = $result['streak_repaired']
        ? 'Correct! Your streak is back, and today’s stamp is saved.'
        : 'Correct! Today’s stamp is saved.';
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (DomainException $error) {
    http_response_code(422);
    echo json_encode(['error' => $error->getMessage()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['error' => 'Your quest could not be saved. Please try again.'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}
