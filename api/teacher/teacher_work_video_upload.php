<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_work_resources.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function teacher_work_video_api_reply(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function teacher_work_video_api_input(): array
{
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json')) {
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : [];
    }
    return is_array($_POST) ? $_POST : [];
}

function teacher_work_video_api_session(PDO $pdo, string $token, int $teacherId, bool $lock = false): ?array
{
    if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) return null;
    $query = $pdo->prepare('SELECT * FROM teacher_video_upload_sessions WHERE upload_token = ? AND teacher_id = ? AND expires_at > CURRENT_TIMESTAMP' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$token, $teacherId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function teacher_work_video_api_cleanup_expired(PDO $pdo, int $limit = 12): void
{
    $query = $pdo->query("SELECT upload_token, storage_driver, storage_key, remote_upload_id, status FROM teacher_video_upload_sessions WHERE status IN ('uploading','ready') AND expires_at <= CURRENT_TIMESTAMP ORDER BY expires_at LIMIT " . max(1, min(30, $limit)));
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $token = (string)$row['upload_token'];
        $driver = (string)$row['storage_driver'];
        $key = (string)$row['storage_key'];
        if ($driver === 's3') {
            if ($row['status'] === 'uploading' && !empty($row['remote_upload_id'])) teacher_work_video_storage_delete($driver, $key, (string)$row['remote_upload_id']);
            elseif ($row['status'] === 'ready') teacher_work_video_storage_delete($driver, $key);
        } elseif ($row['status'] === 'ready') {
            teacher_work_video_storage_delete($driver, $key);
        }
        $pending = teacher_work_video_local_session_dir($token);
        if (is_dir($pending)) {
            foreach (glob($pending . DIRECTORY_SEPARATOR . '*') ?: [] as $partPath) if (is_file($partPath)) @unlink($partPath);
            @rmdir($pending);
        }
        $delete = $pdo->prepare("DELETE FROM teacher_video_upload_sessions WHERE upload_token = ? AND status IN ('uploading','ready')");
        $delete->execute([$token]);
    }
    $pdo->exec("DELETE FROM teacher_video_upload_sessions WHERE status = 'attached' AND expires_at <= CURRENT_TIMESTAMP LIMIT " . max(1, min(100, $limit * 2)));
}

function teacher_work_video_api_expected_chunk(array $session, int $partNumber): int
{
    $chunkBytes = (string)$session['storage_driver'] === 's3' ? 8 * 1024 * 1024 : 4 * 1024 * 1024;
    $fileBytes = (int)$session['file_size'];
    $totalParts = (int)ceil($fileBytes / $chunkBytes);
    if ($partNumber < 1 || $partNumber > $totalParts || $partNumber > 10000) throw new DomainException('The video upload part number is invalid.');
    return min($chunkBytes, $fileBytes - (($partNumber - 1) * $chunkBytes));
}

function teacher_work_video_api_write_chunk(string $token, int $partNumber, int $expectedBytes): void
{
    $length = filter_var($_SERVER['CONTENT_LENGTH'] ?? null, FILTER_VALIDATE_INT);
    if ($length === false || $length !== $expectedBytes || $length > 4 * 1024 * 1024) throw new DomainException('A video upload part had the wrong size. Retry the upload.');
    $sessionDir = teacher_work_video_local_session_dir($token, true);
    $partName = sprintf('%06d.part', $partNumber);
    $target = $sessionDir . DIRECTORY_SEPARATOR . $partName;
    if (is_file($target) && (int)filesize($target) === $expectedBytes) return;
    if (is_file($target)) @unlink($target);
    $temporary = $target . '.tmp-' . bin2hex(random_bytes(5));
    $input = fopen('php://input', 'rb');
    $output = fopen($temporary, 'xb');
    if (!$input || !$output) {
        if (is_resource($input)) fclose($input);
        if (is_resource($output)) fclose($output);
        @unlink($temporary);
        throw new DomainException('Private video storage is unavailable. Contact the site administrator.');
    }
    $copied = stream_copy_to_stream($input, $output, $expectedBytes + 1);
    fclose($input);
    fclose($output);
    if ($copied !== $expectedBytes || !@rename($temporary, $target)) {
        @unlink($temporary);
        throw new DomainException('A video upload part could not be saved. Retry the upload.');
    }
    @chmod($target, 0600);
}

function teacher_work_video_api_complete_local(array $session, string $token): void
{
    if (function_exists('set_time_limit')) @set_time_limit(0);
    $chunkBytes = 4 * 1024 * 1024;
    $fileBytes = (int)$session['file_size'];
    $totalParts = (int)ceil($fileBytes / $chunkBytes);
    if ($totalParts < 1 || $totalParts > 10000) throw new DomainException('The video is too large for the configured upload method.');
    $sessionDir = teacher_work_video_local_session_dir($token);
    $filesDir = teacher_work_video_local_directory('files', true);
    $tempPath = $filesDir . DIRECTORY_SEPARATOR . $session['storage_key'] . '.assembling';
    $finalPath = $filesDir . DIRECTORY_SEPARATOR . $session['storage_key'];
    $output = fopen($tempPath, 'xb');
    if (!$output) throw new DomainException('Private video storage is unavailable. Contact the site administrator.');
    $assembled = 0;
    try {
        for ($partNumber = 1; $partNumber <= $totalParts; $partNumber++) {
            $partPath = $sessionDir . DIRECTORY_SEPARATOR . sprintf('%06d.part', $partNumber);
            $expected = min($chunkBytes, $fileBytes - (($partNumber - 1) * $chunkBytes));
            if (!is_file($partPath) || (int)filesize($partPath) !== $expected) throw new DomainException('The video upload is missing a part. Retry the upload.');
            $input = fopen($partPath, 'rb');
            if (!$input) throw new DomainException('A video upload part could not be read. Retry the upload.');
            $copied = stream_copy_to_stream($input, $output);
            fclose($input);
            if ($copied !== $expected) throw new DomainException('The video upload could not be assembled. Retry the upload.');
            $assembled += $copied;
        }
    } catch (Throwable $exception) {
        fclose($output);
        @unlink($tempPath);
        throw $exception;
    }
    fclose($output);
    if ($assembled !== $fileBytes || !teacher_work_video_file_valid($tempPath, pathinfo((string)$session['original_filename'], PATHINFO_EXTENSION))) {
        @unlink($tempPath);
        throw new DomainException('The uploaded file is not a valid supported video. Choose an MP4 or WebM video.');
    }
    if (!@rename($tempPath, $finalPath)) {
        @unlink($tempPath);
        throw new DomainException('The video could not be moved into protected storage.');
    }
    @chmod($finalPath, 0600);
    foreach (glob($sessionDir . DIRECTORY_SEPARATOR . '*.part') ?: [] as $partPath) @unlink($partPath);
    @rmdir($sessionDir);
}

function teacher_work_video_file_valid(string $path, string $extension): bool
{
    if (!is_file($path) || !in_array($extension, ['mp4', 'webm'], true)) return false;
    $handle = fopen($path, 'rb');
    if (!$handle) return false;
    $prefix = (string)fread($handle, 32);
    fclose($handle);
    if (!teacher_work_video_magic_is_valid($prefix, $extension)) return false;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->buffer($prefix);
    if ($extension === 'mp4') return in_array($mime, ['video/mp4', 'application/mp4', 'application/octet-stream'], true);
    return in_array($mime, ['video/webm', 'application/octet-stream'], true);
}

try {
    $user = require_login();
    if (($user['role'] ?? '') !== 'teacher' || ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') teacher_work_video_api_reply(404, ['ok' => false, 'message' => 'This action is unavailable.']);
    verify_csrf();
    $teacherId = (int)$user['id'];
    $pdo = db();
    $activeTeacher = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND status = 'active' LIMIT 1");
    $activeTeacher->execute([$teacherId]);
    if (!$activeTeacher->fetchColumn()) teacher_work_video_api_reply(404, ['ok' => false, 'message' => 'This action is unavailable.']);
    if (!teacher_work_resources_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_work_resources.sql to enable video uploads.');
    $input = teacher_work_video_api_input();
    $action = (string)($input['action'] ?? $_GET['action'] ?? '');
    $token = (string)($input['upload_token'] ?? ($_SERVER['HTTP_X_UPLOAD_TOKEN'] ?? ''));
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    if ($action === 'start') {
        teacher_work_video_api_cleanup_expired($pdo, 2);
        $workType = (string)($input['work_type'] ?? '');
        if (!in_array($workType, ['task', 'assessment'], true)) throw new DomainException('Choose an assignment, project, or assessment first.');
        $workId = filter_var($input['work_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        if ($workId > 0) {
            if ($workType === 'task') {
                $owned = $pdo->prepare("SELECT id FROM teacher_tasks WHERE id = ? AND teacher_id = ? AND status = 'draft' LIMIT 1");
                $owned->execute([$workId, $teacherId]);
            } else {
                $owned = $pdo->prepare("SELECT id FROM assessments WHERE id = ? AND teacher_id = ? AND assessment_status = 'draft' LIMIT 1");
                $owned->execute([$workId, $teacherId]);
            }
            if (!$owned->fetchColumn()) throw new DomainException('Only your own draft work can receive an uploaded video.');
        }
        $originalName = teacher_work_video_safe_original_name((string)($input['filename'] ?? ''), teacher_work_video_extension((string)($input['filename'] ?? '')));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $size = filter_var($input['file_size'] ?? null, FILTER_VALIDATE_INT);
        if ($size === false || $size < 1024 || $size > teacher_work_video_max_bytes()) throw new DomainException('Choose a video between 1 KB and ' . number_format(teacher_work_video_max_bytes() / 1073741824, 2) . ' GB.');
        $title = trim((string)($input['title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 160) throw new DomainException('Give the video a title of 160 characters or fewer.');
        $driver = teacher_work_video_storage_driver();
        $storageKey = bin2hex(random_bytes(32)) . '.' . $extension;
        $remoteUploadId = null;
        if ($driver === 's3') {
            $config = teacher_work_video_s3_config();
            if (!$config) throw new DomainException('Video object storage is not configured. Set the ISCHOOL_VIDEO_S3_* environment values.');
            $remoteUploadId = teacher_work_video_s3_multipart_start($config, $storageKey, teacher_work_video_mime($extension));
        } else {
            teacher_work_video_local_directory('pending', true);
            teacher_work_video_local_directory('files', true);
        }
        $token = bin2hex(random_bytes(32));
        try {
            $insert = $pdo->prepare("INSERT INTO teacher_video_upload_sessions (upload_token, teacher_id, work_type, work_id, storage_driver, remote_upload_id, storage_key, title, original_filename, mime_type, file_size, status, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'uploading', DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 48 HOUR))");
            $insert->execute([$token, $teacherId, $workType, $workId > 0 ? $workId : null, $driver, $remoteUploadId, $storageKey, $title, $originalName, teacher_work_video_mime($extension), $size]);
        } catch (Throwable $exception) {
            if ($driver === 's3' && $remoteUploadId !== null) teacher_work_video_storage_delete('s3', $storageKey, $remoteUploadId);
            throw $exception;
        }
        teacher_work_video_api_reply(200, ['ok' => true, 'upload_token' => $token, 'storage_driver' => $driver, 'chunk_size' => $driver === 's3' ? 8 * 1024 * 1024 : 4 * 1024 * 1024, 'max_bytes' => teacher_work_video_max_bytes()]);
    }

    if ($action === 'part') {
        $session = teacher_work_video_api_session($pdo, $token, $teacherId);
        if (!$session || $session['status'] !== 'uploading') throw new DomainException('This video upload session has expired. Start the upload again.');
        if ($session['storage_driver'] !== 's3') throw new DomainException('This local upload does not use signed parts.');
        $partNumber = filter_var($input['part_number'] ?? null, FILTER_VALIDATE_INT);
        if ($partNumber === false) throw new DomainException('Choose a valid upload part.');
        teacher_work_video_api_expected_chunk($session, $partNumber);
        $config = teacher_work_video_s3_config();
        if (!$config) throw new DomainException('Video object storage is not configured.');
        $url = teacher_work_video_s3_presigned_part($config, (string)$session['storage_key'], (string)$session['remote_upload_id'], $partNumber);
        teacher_work_video_api_reply(200, ['ok' => true, 'url' => $url]);
    }

    if ($action === 'complete') {
        $session = teacher_work_video_api_session($pdo, $token, $teacherId, true);
        if (!$session || $session['status'] !== 'uploading') throw new DomainException('This video upload session has expired. Start the upload again.');
        $totalParts = (int)ceil((int)$session['file_size'] / ($session['storage_driver'] === 's3' ? 8 * 1024 * 1024 : 4 * 1024 * 1024));
        if ($session['storage_driver'] === 's3') {
            $parts = $input['parts'] ?? null;
            if (!is_array($parts) || count($parts) !== $totalParts) throw new DomainException('The video upload is missing one or more parts. Retry the upload.');
            $config = teacher_work_video_s3_config();
            if (!$config) throw new DomainException('Video object storage is not configured.');
            teacher_work_video_s3_complete($config, (string)$session['storage_key'], (string)$session['remote_upload_id'], $parts);
            try {
                teacher_work_video_s3_verify_object($config, (string)$session['storage_key'], (int)$session['file_size'], pathinfo((string)$session['original_filename'], PATHINFO_EXTENSION));
            } catch (Throwable $exception) {
                teacher_work_video_storage_delete('s3', (string)$session['storage_key']);
                throw $exception;
            }
        } else {
            teacher_work_video_api_complete_local($session, $token);
        }
        $finish = $pdo->prepare("UPDATE teacher_video_upload_sessions SET status = 'ready', remote_upload_id = NULL WHERE upload_token = ? AND teacher_id = ? AND status = 'uploading'");
        $finish->execute([$token, $teacherId]);
        if ($finish->rowCount() !== 1) {
            teacher_work_video_storage_delete((string)$session['storage_driver'], (string)$session['storage_key']);
            throw new DomainException('The video upload could not be finalized. Retry it.');
        }
        teacher_work_video_api_reply(200, ['ok' => true, 'upload_token' => $token, 'title' => (string)$session['title'], 'file_name' => (string)$session['original_filename'], 'file_size' => (int)$session['file_size']]);
    }

    if ($action === 'abort') {
        $session = teacher_work_video_api_session($pdo, $token, $teacherId);
        if ($session && in_array((string)$session['status'], ['uploading', 'ready'], true)) {
            if ($session['status'] === 'uploading' && $session['storage_driver'] === 's3') teacher_work_video_storage_delete('s3', (string)$session['storage_key'], (string)($session['remote_upload_id'] ?? ''));
            elseif ($session['status'] === 'ready') teacher_work_video_storage_delete((string)$session['storage_driver'], (string)$session['storage_key']);
            $pending = teacher_work_video_local_session_dir($token);
            if (is_dir($pending)) {
                foreach (glob($pending . DIRECTORY_SEPARATOR . '*') ?: [] as $path) if (is_file($path)) @unlink($path);
                @rmdir($pending);
            }
            $pdo->prepare("DELETE FROM teacher_video_upload_sessions WHERE upload_token = ? AND teacher_id = ? AND status IN ('uploading','ready')")->execute([$token, $teacherId]);
        }
        teacher_work_video_api_reply(200, ['ok' => true]);
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'PUT') {
        $session = teacher_work_video_api_session($pdo, $token, $teacherId);
        if (!$session || $session['status'] !== 'uploading' || $session['storage_driver'] !== 'local') throw new DomainException('This video upload part is unavailable. Start the upload again.');
        $partNumber = filter_var($_SERVER['HTTP_X_UPLOAD_PART'] ?? null, FILTER_VALIDATE_INT);
        if ($partNumber === false) throw new DomainException('Choose a valid upload part.');
        $expectedBytes = teacher_work_video_api_expected_chunk($session, $partNumber);
        teacher_work_video_api_write_chunk($token, $partNumber, $expectedBytes);
        teacher_work_video_api_reply(200, ['ok' => true, 'part_number' => $partNumber]);
    }

    teacher_work_video_api_reply(404, ['ok' => false, 'message' => 'This video upload action is unavailable.']);
} catch (DomainException $exception) {
    teacher_work_video_api_reply(422, ['ok' => false, 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('Teacher video upload failed: ' . $exception->getMessage());
    teacher_work_video_api_reply(500, ['ok' => false, 'message' => 'The video upload could not be completed. Check the storage setup and try again.']);
}
