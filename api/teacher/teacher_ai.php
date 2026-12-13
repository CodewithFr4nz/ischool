<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_ai.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');

function teacher_ai_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$user = require_login();
if (($user['role'] ?? '') !== 'teacher') teacher_ai_json(['ok' => false, 'error' => 'Teacher access is required.'], 403);
$teacherId = (int)($user['id'] ?? 0);
$pdo = db();
$account = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND status = 'active' LIMIT 1");
$account->execute([$teacherId]);
if (!$account->fetchColumn()) teacher_ai_json(['ok' => false, 'error' => 'Active teacher access is required.'], 403);
if (!teacher_ai_schema_ready($pdo)) teacher_ai_json(['ok' => false, 'error' => 'AI Connections need a database update. Apply database/migrate_teacher_ai_connections.sql, then refresh this page.'], 503);

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
    try { teacher_ai_json(['ok' => true, 'cancellationAvailable' => teacher_ai_cancellation_schema_ready($pdo)] + teacher_ai_catalog($pdo, $teacherId)); }
    catch (Throwable) { teacher_ai_json(['ok' => false, 'error' => 'AI connection settings could not be loaded.'], 500); }
}
if ($method !== 'POST') teacher_ai_json(['ok' => false, 'error' => 'Use GET or POST.'], 405);

verify_csrf();
$raw = file_get_contents('php://input');
$input = is_string($raw) && $raw !== '' ? json_decode($raw, true) : $_POST;
if (!is_array($input)) teacher_ai_json(['ok' => false, 'error' => 'The request could not be read.'], 400);
$action = (string)($input['action'] ?? '');
$provider = (string)($input['provider'] ?? '');

try {
    if ($action === 'cancel_generate') {
        if (!teacher_ai_cancellation_schema_ready($pdo)) teacher_ai_json(['ok' => false, 'error' => 'Apply database/migrate_teacher_ai_connections.sql again to enable AI cancellation.'], 503);
        teacher_ai_cancel_generation($pdo, $teacherId, (string)($input['requestId'] ?? ''));
        teacher_ai_json(['ok' => true, 'message' => 'AI cancellation requested.']);
    }
    if ($action === 'save_key') {
        teacher_ai_save_connection($pdo, $teacherId, $provider, (string)($input['apiKey'] ?? ''));
        teacher_ai_json(['ok' => true, 'message' => 'API key saved with server-side encryption. Test the connection to load available models.']);
    }
    if ($action === 'remove_key') {
        if (!isset(teacher_ai_providers()[$provider])) throw new DomainException('Choose a supported AI provider.');
        $pdo->beginTransaction();
        try {
            $delete = $pdo->prepare('DELETE FROM teacher_ai_provider_keys WHERE teacher_id = ? AND provider = ?');
            $delete->execute([$teacherId, $provider]);
            $clear = $pdo->prepare('DELETE FROM teacher_ai_preferences WHERE teacher_id = ? AND default_provider = ?');
            $clear->execute([$teacherId, $provider]);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        teacher_ai_json(['ok' => true, 'message' => 'Provider disconnected.']);
    }
    if ($action === 'refresh_models') {
        if (!isset(teacher_ai_providers()[$provider])) throw new DomainException('Choose a supported AI provider.');
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $models = teacher_ai_fetch_models($pdo, $teacherId, $provider);
        teacher_ai_json(['ok' => true, 'models' => $models, 'message' => count($models) . ' text-generation models found for this API key.']);
    }
    if ($action === 'set_default') {
        teacher_ai_save_preference($pdo, $teacherId, $provider, (string)($input['model'] ?? ''));
        teacher_ai_json(['ok' => true, 'message' => 'Default provider and model saved.']);
    }
    if ($action === 'generate') {
        @set_time_limit(240);
        @ignore_user_abort(true);
        $prompt = (string)($input['prompt'] ?? '');
        $schema = $input['schema'] ?? null;
        $documents = $input['documents'] ?? [];
        if (!is_array($schema) || !is_array($documents)) throw new DomainException('The AI request format is invalid.');
        if (strlen($raw ?: '') > 16000000) throw new DomainException('The request is too large. Remove or reduce the reference file and try again.');
        $requestId = trim((string)($input['requestId'] ?? ''));
        $cancelCheck = null;
        if ($requestId !== '' && teacher_ai_cancellation_schema_ready($pdo)) {
            teacher_ai_begin_generation($pdo, $teacherId, $requestId);
            $lastCancelCheck = 0.0;
            $cancellationObserved = false;
            $cancelCheck = static function () use ($pdo, $teacherId, $requestId, &$lastCancelCheck, &$cancellationObserved): bool {
                if ($cancellationObserved) return true;
                $now = microtime(true);
                if ($now - $lastCancelCheck < 0.4) return false;
                $lastCancelCheck = $now;
                $cancellationObserved = teacher_ai_generation_cancelled($pdo, $teacherId, $requestId);
                return $cancellationObserved;
            };
        } else $requestId = '';
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try {
            $text = teacher_ai_generate($pdo, $teacherId, $provider, (string)($input['model'] ?? ''), $prompt, $schema, $documents, !empty($input['useUrlContext']), $cancelCheck);
            if ($cancelCheck !== null && $cancelCheck()) throw new DomainException('AI generation was canceled.');
        } catch (Throwable $generationError) {
            if ($requestId !== '') teacher_ai_finish_generation($pdo, $teacherId, $requestId);
            throw $generationError;
        }
        if ($requestId !== '') teacher_ai_finish_generation($pdo, $teacherId, $requestId);
        teacher_ai_json(['ok' => true, 'text' => $text]);
    }
    throw new DomainException('Choose a valid AI connection action.');
} catch (DomainException $error) {
    teacher_ai_json(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    teacher_ai_json(['ok' => false, 'error' => $error->getMessage() !== '' ? $error->getMessage() : 'The AI connection request could not be completed.'], 500);
}
