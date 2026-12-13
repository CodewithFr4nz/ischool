<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_classroom_tasks.php';

$user = require_login();
if (!in_array((string)($user['role'] ?? ''), ['teacher', 'learner'], true)) {
    http_response_code(404);
    exit('File not found.');
}
$pdo = db();
$account = $pdo->prepare('SELECT role, status FROM users WHERE id = ? LIMIT 1');
$account->execute([(int)$user['id']]);
$activeUser = $account->fetch(PDO::FETCH_ASSOC);
if (!$activeUser || $activeUser['status'] !== 'active' || $activeUser['role'] !== $user['role']) {
    http_response_code(404);
    exit('File not found.');
}

$versionId = filter_var($_GET['version'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$query = $pdo->prepare('SELECT v.storage_filename, v.original_filename, v.mime_type
    FROM teacher_task_submission_versions v
    JOIN teacher_task_submissions s ON s.id = v.submission_id
    JOIN teacher_tasks t ON t.id = s.task_id AND t.teacher_id = s.teacher_id
    WHERE v.id = ? AND v.storage_filename IS NOT NULL AND (
        (t.teacher_id = ? AND ? = \'teacher\') OR
        (s.learner_user_id = ? AND ? = \'learner\')
    ) LIMIT 1');
$query->execute([$versionId, (int)$user['id'], (string)$user['role'], (int)$user['id'], (string)$user['role']]);
$file = $query->fetch(PDO::FETCH_ASSOC);
$storageName = basename((string)($file['storage_filename'] ?? ''));
if (!$file || !preg_match('/\A[a-f0-9]{48}\.(?:pdf|doc|docx|ppt|pptx|xls|xlsx|png|jpe?g|txt)\z/i', $storageName)) {
    http_response_code(404);
    exit('File not found.');
}
$path = dirname(__DIR__, 2) . '/private/assignment_submissions/' . $storageName;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('File not found.');
}
$downloadName = trim(str_replace(["\0", "\r", "\n", '"', "\\", '/'], '', (string)$file['original_filename']));
if ($downloadName === '') $downloadName = 'learner-submission';
$mimeType = (string)$file['mime_type'];
if (!preg_match('~\A[a-z0-9.+-]+/[a-z0-9.+-]+\z~i', $mimeType)) $mimeType = 'application/octet-stream';
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . (string)filesize($path));
header('Content-Disposition: attachment; filename="' . str_replace('"', '', preg_replace('/[^\x20-\x7E]/', '_', $downloadName) ?? 'learner-submission') . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
