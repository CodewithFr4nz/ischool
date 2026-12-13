<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_research_projects.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

function teacher_research_save_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    header('Allow: POST');
    teacher_research_save_json(['ok' => false, 'error' => 'Use POST to save a proposal draft.'], 405);
}

$user = current_user();
if (!$user) teacher_research_save_json(['ok' => false, 'error' => 'Your session expired. Sign in again and reopen the proposal.'], 401);
if (($user['role'] ?? '') !== 'teacher') teacher_research_save_json(['ok' => false, 'error' => 'Teacher access is required.'], 403);
$pdo = db();
$mustChangeColumn = app_user_must_change_password_schema_ready() ? 'must_change_password' : '0 AS must_change_password';
$accountQuery = $pdo->prepare("SELECT role, status, {$mustChangeColumn} FROM users WHERE id = ? LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$account = $accountQuery->fetch(PDO::FETCH_ASSOC);
if (!$account || $account['role'] !== 'teacher' || $account['status'] !== 'active') teacher_research_save_json(['ok' => false, 'error' => 'Active teacher access is required.'], 403);
if (!empty($account['must_change_password'])) teacher_research_save_json(['ok' => false, 'error' => 'Change your temporary password before using the portal.', 'password_change_required' => true], 403);
if (!teacher_research_schema_ready($pdo)) teacher_research_save_json(['ok' => false, 'error' => 'Apply database/migrate_teacher_research_projects.sql, then database/migrate_teacher_research_template_ai.sql before saving proposals.'], 503);
$csrf = $_POST['_csrf'] ?? '';
if (!is_string($csrf) || !hash_equals(csrf_token(), $csrf)) teacher_research_save_json(['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.'], 419);

try {
    $encoded = (string)($_POST['payload'] ?? '');
    if ($encoded === '' || strlen($encoded) > 120000) throw new DomainException('Shorten the proposal before saving.');
    $payload = json_decode($encoded, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) throw new DomainException('The proposal data is invalid.');
    $id = teacher_research_save_proposal($pdo, $user, $payload);
    teacher_research_save_json(['ok' => true, 'proposal_id' => $id, 'saved_at' => date(DATE_ATOM)]);
} catch (DomainException $e) {
    teacher_research_save_json(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (JsonException) {
    teacher_research_save_json(['ok' => false, 'error' => 'The proposal data could not be read. Refresh and try again.'], 422);
} catch (Throwable) {
    teacher_research_save_json(['ok' => false, 'error' => 'The proposal draft could not be saved. Try again in a moment.'], 500);
}
