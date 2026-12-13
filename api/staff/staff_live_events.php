<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/staff_announcements.php';
require_once dirname(__DIR__, 2) . '/includes/staff_messaging.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_announcements.php';

$user = require_login();
$userId = (int)($user['id'] ?? 0);
$role = (string)($user['role'] ?? '');
if ($userId < 1 || !in_array($role, [...staff_messaging_staff_roles(), 'learner'], true)) {
    http_response_code(403);
    exit;
}

$pdo = db();
$account = $pdo->prepare("SELECT role, status FROM users WHERE id = ? AND role IN ('teacher','subject_coordinator','school_head','learner') LIMIT 1");
$account->execute([$userId]);
$accountRow = $account->fetch();
if (!$accountRow || $accountRow['status'] !== 'active' || $accountRow['role'] !== $role) {
    http_response_code(403);
    exit;
}

$announcementReady = in_array($role, ['teacher', 'subject_coordinator'], true) && staff_announcements_schema_ready($pdo);
$teacherAnnouncementReady = $role === 'learner' && teacher_announcements_schema_ready($pdo);
$messagingReady = staff_messaging_schema_ready($pdo);
$announcementUnreadQuery = $announcementReady ? $pdo->prepare('SELECT COUNT(*) FROM school_head_announcement_recipients WHERE recipient_user_id = ? AND read_at IS NULL') : null;
$announcementMaxQuery = $announcementReady ? $pdo->prepare('SELECT COALESCE(MAX(announcement_id), 0) FROM school_head_announcement_recipients WHERE recipient_user_id = ?') : null;
$teacherAnnouncementUnreadQuery = $teacherAnnouncementReady ? $pdo->prepare('SELECT COUNT(*) FROM teacher_announcement_recipients WHERE learner_user_id = ? AND read_at IS NULL') : null;
$teacherAnnouncementMaxQuery = $teacherAnnouncementReady ? $pdo->prepare('SELECT COALESCE(MAX(announcement_id), 0) FROM teacher_announcement_recipients WHERE learner_user_id = ?') : null;
$messageMaxQuery = $messagingReady ? $pdo->prepare('SELECT COALESCE(MAX(m.id), 0) FROM staff_messages m JOIN staff_message_threads t ON t.id = m.thread_id WHERE t.user_one_id = ? OR t.user_two_id = ?') : null;

$lastAnnouncementId = max(0, (int)($_GET['after_announcement_id'] ?? 0));
$lastTeacherAnnouncementId = max(0, (int)($_GET['after_teacher_announcement_id'] ?? 0));
$lastMessageId = max(0, (int)($_GET['after_message_id'] ?? 0));
$lastEventId = (string)($_SERVER['HTTP_LAST_EVENT_ID'] ?? '');
if (preg_match('/\Aa\.(\d+)\.t\.(\d+)\.m\.(\d+)\z/', $lastEventId, $matches) === 1) {
    $lastAnnouncementId = (int)$matches[1];
    $lastTeacherAnnouncementId = (int)$matches[2];
    $lastMessageId = (int)$matches[3];
} elseif (preg_match('/\Aa\.(\d+)\.m\.(\d+)\z/', $lastEventId, $matches) === 1) {
    $lastAnnouncementId = (int)$matches[1];
    $lastMessageId = (int)$matches[2];
}

session_write_close();
ignore_user_abort(false);
set_time_limit(25);
ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) ob_end_flush();
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');
echo "retry: 2500\n\n";
flush();

$startedAt = time();
$lastAnnouncementUnread = -1;
$lastTeacherAnnouncementUnread = -1;
$lastMessageUnread = -1;
$lastKeepaliveAt = time();
$firstSnapshot = true;

while (!connection_aborted() && time() - $startedAt < 20) {
    if ($announcementReady) {
        $announcementUnreadQuery->execute([$userId]);
        $announcementUnread = (int)$announcementUnreadQuery->fetchColumn();
        $announcementMaxQuery->execute([$userId]);
        $announcementId = (int)$announcementMaxQuery->fetchColumn();
    } else {
        $announcementUnread = 0;
        $announcementId = 0;
    }

    if ($teacherAnnouncementReady) {
        $teacherAnnouncementUnreadQuery->execute([$userId]);
        $teacherAnnouncementUnread = (int)$teacherAnnouncementUnreadQuery->fetchColumn();
        $teacherAnnouncementMaxQuery->execute([$userId]);
        $teacherAnnouncementId = (int)$teacherAnnouncementMaxQuery->fetchColumn();
    } else {
        $teacherAnnouncementUnread = 0;
        $teacherAnnouncementId = 0;
    }

    if ($messagingReady) {
        $messageUnread = staff_messages_unread_count($pdo, $userId);
        $messageMaxQuery->execute([$userId, $userId]);
        $messageId = (int)$messageMaxQuery->fetchColumn();
    } else {
        $messageUnread = 0;
        $messageId = 0;
    }

    $changed = $firstSnapshot
        || $announcementId !== $lastAnnouncementId
        || $teacherAnnouncementId !== $lastTeacherAnnouncementId
        || $messageId !== $lastMessageId
        || $announcementUnread !== $lastAnnouncementUnread
        || $teacherAnnouncementUnread !== $lastTeacherAnnouncementUnread
        || $messageUnread !== $lastMessageUnread;

    if ($changed) {
        $eventName = $firstSnapshot ? 'ready' : 'update';
        $eventData = json_encode([
            'announcementUnreadCount' => $announcementUnread,
            'teacherAnnouncementUnreadCount' => $teacherAnnouncementUnread,
            'messageUnreadCount' => $messageUnread,
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        echo 'id: a.' . $announcementId . '.t.' . $teacherAnnouncementId . '.m.' . $messageId . "\n";
        echo 'event: ' . $eventName . "\n";
        echo 'data: ' . ($eventData ?: '{}') . "\n\n";
        flush();
        $lastAnnouncementId = $announcementId;
        $lastTeacherAnnouncementId = $teacherAnnouncementId;
        $lastMessageId = $messageId;
        $lastAnnouncementUnread = $announcementUnread;
        $lastTeacherAnnouncementUnread = $teacherAnnouncementUnread;
        $lastMessageUnread = $messageUnread;
        $firstSnapshot = false;
    }

    if (time() - $lastKeepaliveAt >= 8) {
        echo ": keepalive\n\n";
        flush();
        $lastKeepaliveAt = time();
    }
    usleep(1500000);
}
