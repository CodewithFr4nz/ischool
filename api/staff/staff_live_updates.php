<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/staff_announcements.php';
require_once dirname(__DIR__, 2) . '/includes/staff_messaging.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_announcements.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$user = require_login();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}
verify_csrf();
$userId = (int)($user['id'] ?? 0);
$role = (string)($user['role'] ?? '');
if ($userId < 1 || !in_array($role, [...staff_messaging_staff_roles(), 'learner'], true)) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}

try {
    $pdo = db();
    $account = $pdo->prepare("SELECT role, status FROM users WHERE id = ? AND role IN ('teacher','subject_coordinator','school_head','learner') LIMIT 1");
    $account->execute([$userId]);
    $accountRow = $account->fetch();
    if (!$accountRow || $accountRow['status'] !== 'active' || $accountRow['role'] !== $role) {
        http_response_code(403);
        echo json_encode(['ok' => false]);
        exit;
    }

    $announcementUnreadCount = in_array($role, ['teacher', 'subject_coordinator'], true) ? staff_announcement_unread_count($pdo, $userId) : 0;
    $teacherAnnouncementUnreadCount = $role === 'learner' ? teacher_announcement_unread_count($pdo, $userId) : 0;
    $messageUnreadCount = staff_messages_unread_count($pdo, $userId);
    $announcements = [];
    $teacherAnnouncements = [];
    $threads = [];
    $newMessages = [];

    if ((string)($_POST['include_announcements'] ?? '') === '1' && in_array($role, ['teacher', 'subject_coordinator'], true) && staff_announcements_schema_ready($pdo)) {
        $afterAnnouncementId = max(0, (int)($_POST['after_announcement_id'] ?? 0));
        $query = $pdo->prepare('SELECT a.id, a.title, a.body, a.published_at, author.full_name AS author_name, r.read_at FROM school_head_announcement_recipients r JOIN school_head_announcements a ON a.id = r.announcement_id JOIN users author ON author.id = a.author_user_id WHERE r.recipient_user_id = ? AND a.id > ? ORDER BY a.id ASC LIMIT 30');
        $query->execute([$userId, $afterAnnouncementId]);
        foreach ($query->fetchAll() as $row) {
            $body = (string)$row['body'];
            $announcements[] = [
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'bodyPreview' => mb_strimwidth($body, 0, 92, '…', 'UTF-8'),
                'publishedAt' => (string)$row['published_at'],
                'publishedAtLabel' => date('M j, Y · g:i A', strtotime((string)$row['published_at'])),
                'authorName' => (string)$row['author_name'],
                'readAt' => $row['read_at'],
            ];
        }
    }

    if ((string)($_POST['include_teacher_announcements'] ?? '') === '1' && $role === 'learner' && teacher_announcements_schema_ready($pdo)) {
        $afterTeacherAnnouncementId = max(0, (int)($_POST['after_teacher_announcement_id'] ?? 0));
        $query = $pdo->prepare('SELECT a.id, a.title, a.body, a.published_at, teacher.full_name AS teacher_name, r.read_at FROM teacher_announcement_recipients r JOIN teacher_announcements a ON a.id = r.announcement_id JOIN users teacher ON teacher.id = a.teacher_id WHERE r.learner_user_id = ? AND a.id > ? ORDER BY a.id ASC LIMIT 30');
        $query->execute([$userId, $afterTeacherAnnouncementId]);
        foreach ($query->fetchAll() as $row) {
            $teacherAnnouncements[] = [
                'id' => (int)$row['id'],
                'title' => (string)$row['title'],
                'bodyPreview' => mb_strimwidth((string)$row['body'], 0, 92, '…', 'UTF-8'),
                'publishedAtLabel' => date('M j, Y · g:i A', strtotime((string)$row['published_at'])),
                'teacherName' => (string)$row['teacher_name'],
                'readAt' => $row['read_at'],
            ];
        }
    }

    if ((string)($_POST['include_threads'] ?? '') === '1' && staff_messaging_schema_ready($pdo)) {
        $threadId = max(0, (int)($_POST['thread_id'] ?? 0));
        $afterMessageId = max(0, (int)($_POST['after_message_id'] ?? 0));
        $selectedThreadIsValid = false;
        if ($threadId > 0) {
            $threadContact = staff_messaging_thread_contact($pdo, $threadId, $userId);
            $selectedThreadIsValid = $threadContact !== null && staff_messaging_contact_allowed($pdo, $userId, $role, (int)$threadContact['contact_id']);
            if ($selectedThreadIsValid) {
                $markRead = $pdo->prepare('UPDATE staff_messages SET read_at = CURRENT_TIMESTAMP WHERE thread_id = ? AND sender_user_id <> ? AND read_at IS NULL');
                $markRead->execute([$threadId, $userId]);
            }
        }
        $allowedContacts = staff_messaging_allowed_contacts($pdo, $userId, $role);
        $allowedContactIds = array_fill_keys(array_map(static fn(array $contact): int => (int)$contact['id'], $allowedContacts), true);
        $threadsQuery = $pdo->prepare("SELECT t.id, u.id AS contact_id, u.full_name AS contact_name, u.role AS contact_role, t.updated_at, (SELECT m.body FROM staff_messages m WHERE m.thread_id = t.id ORDER BY m.id DESC LIMIT 1) AS latest_message, (SELECT COUNT(*) FROM staff_messages m WHERE m.thread_id = t.id AND m.sender_user_id <> ? AND m.read_at IS NULL) AS unread_count FROM staff_message_threads t JOIN users u ON u.id = CASE WHEN t.user_one_id = ? THEN t.user_two_id ELSE t.user_one_id END AND u.status = 'active' WHERE t.user_one_id = ? OR t.user_two_id = ? ORDER BY t.updated_at DESC, t.id DESC LIMIT 100");
        $threadsQuery->execute([$userId, $userId, $userId, $userId]);
        foreach ($threadsQuery->fetchAll() as $row) {
            if (!isset($allowedContactIds[(int)$row['contact_id']])) continue;
            $threads[] = [
                'id' => (int)$row['id'],
                'contactName' => (string)$row['contact_name'],
                'contactRole' => (string)$row['contact_role'],
                'contactRoleLabel' => role_label((string)$row['contact_role']),
                'contactInitials' => initials((string)$row['contact_name']),
                'latestMessage' => (string)($row['latest_message'] ?? ''),
                'unreadCount' => (int)$row['unread_count'],
            ];
        }

        if ($selectedThreadIsValid) {
            $messageQuery = $pdo->prepare('SELECT m.id, m.sender_user_id, m.body, m.created_at, sender.full_name AS sender_name FROM staff_messages m JOIN users sender ON sender.id = m.sender_user_id WHERE m.thread_id = ? AND m.id > ? ORDER BY m.id ASC LIMIT 100');
            $messageQuery->execute([$threadId, $afterMessageId]);
            foreach ($messageQuery->fetchAll() as $row) {
                $newMessages[] = [
                    'id' => (int)$row['id'],
                    'senderUserId' => (int)$row['sender_user_id'],
                    'senderName' => (string)$row['sender_name'],
                    'body' => (string)$row['body'],
                    'createdAt' => (string)$row['created_at'],
                    'createdAtLabel' => date('M j, Y · g:i A', strtotime((string)$row['created_at'])),
                ];
            }
            $messageUnreadCount = staff_messages_unread_count($pdo, $userId);
        }
    }

    echo json_encode([
        'ok' => true,
        'announcementUnreadCount' => $announcementUnreadCount,
        'teacherAnnouncementUnreadCount' => $teacherAnnouncementUnreadCount,
        'messageUnreadCount' => $messageUnreadCount,
        'announcements' => $announcements,
        'teacherAnnouncements' => $teacherAnnouncements,
        'threads' => $threads,
        'messages' => $newMessages,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable) {
    http_response_code(503);
    echo json_encode(['ok' => false]);
}
