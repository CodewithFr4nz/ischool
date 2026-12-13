<?php
declare(strict_types=1);

function teacher_announcements_schema_ready(PDO $pdo): bool
{
    $check = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_class_learners', 'teacher_announcements', 'teacher_announcement_recipients')");
    return (int)$check->fetchColumn() === 4;
}

function teacher_announcement_unread_count(PDO $pdo, int $learnerUserId): int
{
    if ($learnerUserId < 1 || !teacher_announcements_schema_ready($pdo)) return 0;
    $query = $pdo->prepare('SELECT COUNT(*) FROM teacher_announcement_recipients WHERE learner_user_id = ? AND read_at IS NULL');
    $query->execute([$learnerUserId]);
    return (int)$query->fetchColumn();
}

/** @return list<array<string, mixed>> */
function teacher_announcement_class_options(PDO $pdo, int $teacherId): array
{
    if ($teacherId < 1 || !teacher_announcements_schema_ready($pdo)) return [];
    $query = $pdo->prepare("SELECT c.id, c.class_name, c.grade_level, c.section_name, c.school_year, (SELECT COUNT(*) FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = c.id AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active') AS learner_count FROM teacher_classes c WHERE c.teacher_id = ? ORDER BY c.school_year DESC, c.grade_level, c.section_name, c.class_name");
    $query->execute([$teacherId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

/** @return array{announcement_id:int, recipient_count:int} */
function teacher_announcement_publish(PDO $pdo, int $teacherId, int $classId, string $title, string $body): array
{
    if (!teacher_announcements_schema_ready($pdo)) {
        throw new DomainException('Apply database/migrate_teacher_announcements.sql after the teacher class and SF1 class migrations to enable class announcements.');
    }
    $teacherCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'teacher' AND status = 'active' LIMIT 1");
    $teacherCheck->execute([$teacherId]);
    if (!$teacherCheck->fetchColumn()) throw new DomainException('An active teacher account is required to publish a class announcement.');
    $classCheck = $pdo->prepare('SELECT id FROM teacher_classes WHERE id = ? AND teacher_id = ? LIMIT 1');
    $classCheck->execute([$classId, $teacherId]);
    if (!$classCheck->fetchColumn()) throw new DomainException('Choose one of your classes and try again.');

    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('INSERT INTO teacher_announcements (teacher_id, class_id, title, body) VALUES (?, ?, ?, ?)');
        $insert->execute([$teacherId, $classId, $title, $body]);
        $announcementId = (int)$pdo->lastInsertId();
        $recipients = $pdo->prepare("INSERT INTO teacher_announcement_recipients (announcement_id, learner_user_id) SELECT ?, cl.learner_user_id FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'");
        $recipients->execute([$announcementId, $classId]);
        $recipientCount = $recipients->rowCount();
        if ($recipientCount < 1) throw new DomainException('This class has no active learner accounts to receive the announcement.');
        $pdo->commit();
        return ['announcement_id' => $announcementId, 'recipient_count' => $recipientCount];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

/** @return list<array<string, mixed>> */
function teacher_announcements_for_learner(PDO $pdo, int $learnerUserId, int $limit = 100): array
{
    if ($learnerUserId < 1 || !teacher_announcements_schema_ready($pdo)) return [];
    $limit = max(1, min(100, $limit));
    $query = $pdo->prepare("SELECT a.id, a.title, a.body, a.published_at, a.class_id, c.class_name, c.grade_level, c.section_name, teacher.full_name AS teacher_name, r.read_at FROM teacher_announcement_recipients r JOIN teacher_announcements a ON a.id = r.announcement_id JOIN teacher_classes c ON c.id = a.class_id JOIN users teacher ON teacher.id = a.teacher_id WHERE r.learner_user_id = ? ORDER BY a.published_at DESC, a.id DESC LIMIT {$limit}");
    $query->execute([$learnerUserId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function teacher_announcement_for_learner(PDO $pdo, int $learnerUserId, int $announcementId): ?array
{
    if ($learnerUserId < 1 || $announcementId < 1 || !teacher_announcements_schema_ready($pdo)) return null;
    $query = $pdo->prepare('SELECT a.id, a.title, a.body, a.published_at, c.class_name, c.grade_level, c.section_name, teacher.full_name AS teacher_name, r.read_at FROM teacher_announcement_recipients r JOIN teacher_announcements a ON a.id = r.announcement_id JOIN teacher_classes c ON c.id = a.class_id JOIN users teacher ON teacher.id = a.teacher_id WHERE r.learner_user_id = ? AND a.id = ? LIMIT 1');
    $query->execute([$learnerUserId, $announcementId]);
    return $query->fetch(PDO::FETCH_ASSOC) ?: null;
}

function teacher_announcement_mark_read(PDO $pdo, int $learnerUserId, int $announcementId): void
{
    if ($learnerUserId < 1 || $announcementId < 1 || !teacher_announcements_schema_ready($pdo)) return;
    $update = $pdo->prepare('UPDATE teacher_announcement_recipients SET read_at = CURRENT_TIMESTAMP WHERE learner_user_id = ? AND announcement_id = ? AND read_at IS NULL');
    $update->execute([$learnerUserId, $announcementId]);
}

/** @return list<array<string, mixed>> */
function teacher_announcements_for_teacher(PDO $pdo, int $teacherId, int $limit = 50): array
{
    if ($teacherId < 1 || !teacher_announcements_schema_ready($pdo)) return [];
    $limit = max(1, min(100, $limit));
    $query = $pdo->prepare("SELECT a.id, a.title, a.body, a.published_at, c.class_name, c.grade_level, c.section_name, COUNT(r.learner_user_id) AS recipient_count FROM teacher_announcements a JOIN teacher_classes c ON c.id = a.class_id LEFT JOIN teacher_announcement_recipients r ON r.announcement_id = a.id WHERE a.teacher_id = ? GROUP BY a.id, a.title, a.body, a.published_at, c.class_name, c.grade_level, c.section_name ORDER BY a.published_at DESC, a.id DESC LIMIT {$limit}");
    $query->execute([$teacherId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}
