<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/ilaw_lesson_plans.php';

header('X-Content-Type-Options: nosniff');
$user = require_login();
if (($user['role'] ?? '') !== 'teacher') {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => false, 'error' => 'Teacher access required.']);
    exit;
}

$pdo = db();
$accountCheck = $pdo->prepare('SELECT role, status FROM users WHERE id = ? LIMIT 1');
$accountCheck->execute([(int)$user['id']]);
$account = $accountCheck->fetch();
if (!$account || $account['role'] !== 'teacher' || $account['status'] !== 'active') {
    http_response_code(403);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => false, 'error' => 'Active teacher access is required.']);
    exit;
}

$tableCheck = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
$tableCheck->execute(['teacher_ilaw_drafts']);
if (!$tableCheck->fetchColumn()) {
    http_response_code(503);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => false, 'error' => 'Run database/migrate_ilaw_lesson_plans.sql to enable autosaved drafts.']);
    exit;
}

function ilaw_draft_json_response(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$requestAction = (string)($_GET['draft_action'] ?? $_POST['draft_action'] ?? '');

if ($requestMethod === 'GET' && $requestAction === 'reference') {
    $referenceQuery = $pdo->prepare('SELECT reference_filename, reference_mime, reference_data FROM teacher_ilaw_drafts WHERE teacher_id = ? LIMIT 1');
    $referenceQuery->execute([(int)$user['id']]);
    $reference = $referenceQuery->fetch();
    if (!$reference || !is_string($reference['reference_data'] ?? null)) {
        http_response_code(404);
        exit('Saved reference not found.');
    }
    $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$reference['reference_filename']) ?: 'lesson-reference';
    header('Content-Type: ' . ((string)$reference['reference_mime'] ?: 'application/octet-stream'));
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Cache-Control: private, no-store, max-age=0');
    echo $reference['reference_data'];
    exit;
}

if ($requestMethod !== 'POST') ilaw_draft_json_response(['ok' => false, 'error' => 'Use POST to save or clear a draft.'], 405);
verify_csrf();

try {
    if ($requestAction === 'clear') {
        $deleteDraft = $pdo->prepare('DELETE FROM teacher_ilaw_drafts WHERE teacher_id = ?');
        $deleteDraft->execute([(int)$user['id']]);
        ilaw_draft_json_response(['ok' => true, 'referenceFilename' => '']);
    }
    if ($requestAction !== 'save') ilaw_draft_json_response(['ok' => false, 'error' => 'Unknown draft action.'], 400);

    $draftJson = (string)($_POST['draft_json'] ?? '');
    $draft = ilaw_lesson_plan_draft_payload($draftJson);
    if ($draft['meta']['subjectId'] > 0) {
        $subjectCheck = $pdo->prepare('SELECT subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ? LIMIT 1');
        $subjectCheck->execute([$draft['meta']['subjectId'], (int)$user['id']]);
        $subjectName = $subjectCheck->fetchColumn();
        if ($subjectName === false) throw new DomainException('Choose one of your saved subjects.');
        $draft['meta']['subject'] = (string)$subjectName;
    }
    $draftJson = json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

    $existingQuery = $pdo->prepare('SELECT reference_filename FROM teacher_ilaw_drafts WHERE teacher_id = ? LIMIT 1');
    $existingQuery->execute([(int)$user['id']]);
    $existingFilename = (string)($existingQuery->fetchColumn() ?: '');
    $removeReference = (string)($_POST['remove_reference'] ?? '') === '1';
    $uploadedReference = null;
    $uploadedReferenceName = '';

    $upload = $_FILES['reference_file'] ?? null;
    if ($upload !== null && !is_array($upload)) throw new DomainException('The reference file upload is invalid.');
    if (is_array($upload) && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (!is_array($upload) || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new DomainException('The reference file could not be uploaded. Choose it again and wait for the draft to finish saving.');
        }
        $fileSize = (int)($upload['size'] ?? 0);
        if ($fileSize < 1 || $fileSize > 8 * 1024 * 1024) throw new DomainException('Choose a non-empty reference file under 8 MB.');
        $tmpName = (string)($upload['tmp_name'] ?? '');
        $uploadedReferenceName = basename((string)($upload['name'] ?? ''));
        $extension = strtolower(pathinfo($uploadedReferenceName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['pdf', 'txt', 'md'], true) || $tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new DomainException('Use a PDF, text, or Markdown reference file.');
        }
        $contents = file_get_contents($tmpName);
        if (!is_string($contents) || strlen($contents) !== $fileSize) throw new DomainException('The reference file could not be read.');
        if ($extension === 'pdf') {
            if (!str_starts_with($contents, '%PDF-')) throw new DomainException('The selected PDF file is invalid.');
            $mime = 'application/pdf';
        } else {
            if (preg_match('//u', $contents) !== 1) throw new DomainException('Text reference files must use UTF-8 encoding.');
            $mime = $extension === 'md' ? 'text/markdown' : 'text/plain';
        }
        $uploadedReference = ['name' => mb_substr($uploadedReferenceName, 0, 255), 'mime' => $mime, 'data' => $contents];
        $removeReference = false;
    }

    if ($uploadedReference !== null) {
        $saveDraft = $pdo->prepare('INSERT INTO teacher_ilaw_drafts (teacher_id, draft_content, reference_filename, reference_mime, reference_data) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE draft_content = VALUES(draft_content), reference_filename = VALUES(reference_filename), reference_mime = VALUES(reference_mime), reference_data = VALUES(reference_data)');
        $saveDraft->execute([(int)$user['id'], $draftJson, $uploadedReference['name'], $uploadedReference['mime'], $uploadedReference['data']]);
        $referenceFilename = $uploadedReference['name'];
    } elseif ($removeReference) {
        $saveDraft = $pdo->prepare('INSERT INTO teacher_ilaw_drafts (teacher_id, draft_content) VALUES (?, ?) ON DUPLICATE KEY UPDATE draft_content = VALUES(draft_content), reference_filename = NULL, reference_mime = NULL, reference_data = NULL');
        $saveDraft->execute([(int)$user['id'], $draftJson]);
        $referenceFilename = '';
    } else {
        $saveDraft = $pdo->prepare('INSERT INTO teacher_ilaw_drafts (teacher_id, draft_content) VALUES (?, ?) ON DUPLICATE KEY UPDATE draft_content = VALUES(draft_content)');
        $saveDraft->execute([(int)$user['id'], $draftJson]);
        $referenceFilename = $existingFilename;
    }

    ilaw_draft_json_response(['ok' => true, 'referenceFilename' => $referenceFilename, 'savedAt' => date(DATE_ATOM)]);
} catch (DomainException $e) {
    ilaw_draft_json_response(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    ilaw_draft_json_response(['ok' => false, 'error' => 'The ILAW draft could not be saved. Try again in a moment.'], 500);
}
