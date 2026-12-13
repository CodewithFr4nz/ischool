<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_classroom_tasks.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_work_resources.php';
require_once dirname(__DIR__, 2) . '/includes/learner_assessment_delivery.php';
require_once dirname(__DIR__, 2) . '/includes/learner_streaks.php';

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

$resourceId = filter_var($_GET['resource'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$resource = null;
$workType = '';
if ($resourceId > 0 && teacher_work_resources_schema_ready($pdo)) {
    if (($user['role'] ?? '') === 'teacher') {
        $task = $pdo->prepare("SELECT r.*, 'task' AS work_type FROM teacher_task_resources r JOIN teacher_tasks t ON t.id = r.task_id AND t.teacher_id = r.teacher_id WHERE r.id = ? AND r.teacher_id = ? AND r.resource_type IN ('video','file') LIMIT 1");
        $task->execute([$resourceId, (int)$user['id']]);
        $resource = $task->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$resource) {
            $assessment = $pdo->prepare("SELECT r.*, 'assessment' AS work_type FROM teacher_assessment_resources r JOIN assessments a ON a.id = r.assessment_id AND a.teacher_id = r.teacher_id WHERE r.id = ? AND r.teacher_id = ? AND r.resource_type IN ('video','file') LIMIT 1");
            $assessment->execute([$resourceId, (int)$user['id']]);
            $resource = $assessment->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    } else {
        $task = $pdo->prepare("SELECT r.*, 'task' AS work_type FROM teacher_task_resources r JOIN teacher_tasks t ON t.id = r.task_id AND t.teacher_id = r.teacher_id JOIN teacher_task_classes tc ON tc.task_id = t.id AND tc.teacher_id = t.teacher_id JOIN teacher_class_learners cl ON cl.class_id = tc.class_id AND cl.learner_user_id = ? AND cl.is_active = 1 JOIN users learner ON learner.id = cl.learner_user_id AND learner.role = 'learner' AND learner.status = 'active' WHERE r.id = ? AND r.resource_type IN ('video','file') AND t.status IN ('published','closed') AND (t.available_from IS NULL OR t.available_from <= ?) LIMIT 1");
        $task->execute([(int)$user['id'], $resourceId, teacher_classroom_tasks_now()->format('Y-m-d H:i:s')]);
        $resource = $task->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$resource) {
            $resourceLookup = $pdo->prepare("SELECT assessment_id FROM teacher_assessment_resources WHERE id = ? AND resource_type IN ('video','file') LIMIT 1");
            $resourceLookup->execute([$resourceId]);
            $assessmentId = (int)($resourceLookup->fetchColumn() ?: 0);
            if ($assessmentId > 0 && learner_assessment_assignment($pdo, (int)$user['id'], $assessmentId)) {
                $assessment = $pdo->prepare("SELECT r.*, 'assessment' AS work_type FROM teacher_assessment_resources r WHERE r.id = ? AND r.assessment_id = ? AND r.resource_type IN ('video','file') LIMIT 1");
                $assessment->execute([$resourceId, $assessmentId]);
                $resource = $assessment->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        }
    }
}

$isAttachment = is_array($resource) && (string)($resource['resource_type'] ?? '') === 'file';
if (!$resource || empty($resource['storage_key']) || ($isAttachment ? (string)$resource['storage_driver'] !== 'local' : !in_array((string)$resource['storage_driver'], ['local', 's3'], true))) {
    http_response_code(404);
    exit('File not found.');
}
$storageKey = basename((string)$resource['storage_key']);
$extension = strtolower(pathinfo($storageKey, PATHINFO_EXTENSION));
if ($isAttachment ? !teacher_work_attachment_key_valid($storageKey) : (!preg_match('/\A[a-f0-9]{64}\.(?:mp4|webm)\z/', $storageKey) || !in_array($extension, ['mp4', 'webm'], true))) {
    http_response_code(404);
    exit('File not found.');
}
$mimeType = $isAttachment ? teacher_work_attachment_mime($extension) : ($extension === 'webm' ? 'video/webm' : 'video/mp4');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
if ($isAttachment) {
    $path = teacher_work_attachment_directory() . DIRECTORY_SEPARATOR . $storageKey;
    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit('File not found.');
    }
    if (($user['role'] ?? '') === 'learner') {
        try {
            learner_streak_record_activity($pdo, (int)$user['id']);
        } catch (Throwable $e) {
            error_log('Learner resource streak activity could not be recorded: ' . $e->getMessage());
        }
    }
    $size = (int)filesize($path);
    $filename = teacher_work_attachment_safe_name((string)($resource['original_filename'] ?? ''), $extension);
    $asciiFilename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'class-resource.' . $extension;
    $disposition = (str_starts_with($mimeType, 'image/') || $extension === 'pdf') ? 'inline' : 'attachment';
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . $size);
    header("Content-Disposition: {$disposition}; filename=\"{$asciiFilename}\"; filename*=UTF-8''" . rawurlencode($filename));
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $handle = fopen($path, 'rb');
    if (!$handle) {
        http_response_code(404);
        exit('File not found.');
    }
    while (!feof($handle)) {
        $chunk = fread($handle, 1024 * 1024);
        if ($chunk === false || $chunk === '') break;
        echo $chunk;
    }
    fclose($handle);
    exit;
}
header('Accept-Ranges: bytes');

if ((string)$resource['storage_driver'] === 's3') {
    $config = teacher_work_video_s3_config();
    if (!$config) {
        http_response_code(503);
        exit('Video storage is unavailable.');
    }
    if (($user['role'] ?? '') === 'learner') {
        try {
            learner_streak_record_activity($pdo, (int)$user['id']);
        } catch (Throwable $e) {
            error_log('Learner resource streak activity could not be recorded: ' . $e->getMessage());
        }
    }
    header('Referrer-Policy: no-referrer');
    header('Location: ' . teacher_work_video_s3_presigned_get($config, $storageKey, $mimeType), true, 302);
    exit;
}

$path = teacher_work_video_local_directory('files') . DIRECTORY_SEPARATOR . $storageKey;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit('File not found.');
}
if (($user['role'] ?? '') === 'learner') {
    try {
        learner_streak_record_activity($pdo, (int)$user['id']);
    } catch (Throwable $e) {
        error_log('Learner resource streak activity could not be recorded: ' . $e->getMessage());
    }
}
$size = (int)filesize($path);
if (function_exists('set_time_limit')) @set_time_limit(0);
$start = 0;
$end = max(0, $size - 1);
$status = 200;
$rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
if ($rangeHeader !== '') {
    if (preg_match('/\Abytes=(\d*)-(\d*)\z/', $rangeHeader, $matches) !== 1 || ($matches[1] === '' && $matches[2] === '')) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    if ($matches[1] === '') {
        $suffix = (int)$matches[2];
        if ($suffix < 1) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        $start = max(0, $size - $suffix);
    } else {
        $start = (int)$matches[1];
        if ($matches[2] !== '') $end = min($end, (int)$matches[2]);
    }
    if ($start >= $size || $end < $start) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    $status = 206;
    http_response_code(206);
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . max(0, $end - $start + 1));
header('Content-Disposition: inline; filename="class-video.' . $extension . '"');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$handle = fopen($path, 'rb');
if (!$handle || fseek($handle, $start) !== 0) {
    if (is_resource($handle)) fclose($handle);
    http_response_code(404);
    exit('File not found.');
}
$remaining = $end - $start + 1;
while ($remaining > 0 && !feof($handle)) {
    $chunk = fread($handle, min(1024 * 1024, $remaining));
    if ($chunk === false || $chunk === '') break;
    echo $chunk;
    $remaining -= strlen($chunk);
}
fclose($handle);
exit;
