<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';

header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$user = current_user();
$learnerId = filter_var($_GET['learner_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
if (!$user || ($user['role'] ?? '') !== 'gate_guard' || $learnerId < 1) {
    http_response_code(404);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

try {
    $pdo = db();
    $mustChangeColumn = app_user_must_change_password_schema_ready() ? 'must_change_password' : '0 AS must_change_password';
    $guardQuery = $pdo->prepare("SELECT school_id, {$mustChangeColumn} FROM users WHERE id = ? AND role = 'gate_guard' AND status = 'active' LIMIT 1");
    $guardQuery->execute([(int)$user['id']]);
    $guard = $guardQuery->fetch(PDO::FETCH_ASSOC);
    $schoolId = trim((string)($guard['school_id'] ?? ''));
    if (!$guard || !empty($guard['must_change_password']) || $schoolId === '' || !qr_attendance_profile_photo_schema_ready($pdo)) {
        http_response_code(404);
        exit;
    }

    $learnerQuery = $pdo->prepare("SELECT u.profile_photo FROM users u WHERE u.id = ? AND u.role = 'learner' AND u.school_id = ? LIMIT 1");
    $learnerQuery->execute([$learnerId, $schoolId]);
    $relativePath = $learnerQuery->fetchColumn();
    $photoPath = qr_attendance_profile_photo_absolute_path($learnerId, is_string($relativePath) ? $relativePath : null);
    if (!$photoPath) {
        http_response_code(404);
        exit;
    }

    $imageInfo = @getimagesize($photoPath);
    $mimeType = is_array($imageInfo) ? (string)($imageInfo['mime'] ?? '') : '';
    if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . (string)filesize($photoPath));
    header('Content-Disposition: inline; filename="learner-photo.' . match ($mimeType) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        default => 'webp',
    } . '"');
    readfile($photoPath);
} catch (Throwable) {
    http_response_code(404);
}
