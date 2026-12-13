<?php
declare(strict_types=1);

function staff_announcements_schema_ready(PDO $pdo): bool
{
    $check = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('school_head_announcements', 'school_head_announcement_recipients')");
    return (int)$check->fetchColumn() === 2;
}

function staff_announcement_unread_count(PDO $pdo, int $recipientUserId): int
{
    if ($recipientUserId < 1 || !staff_announcements_schema_ready($pdo)) return 0;
    $query = $pdo->prepare('SELECT COUNT(*) FROM school_head_announcement_recipients WHERE recipient_user_id = ? AND read_at IS NULL');
    $query->execute([$recipientUserId]);
    return (int)$query->fetchColumn();
}

/** @return array{announcement_id:int, recipient_count:int} */
function staff_announcement_publish(PDO $pdo, int $authorUserId, string $title, string $body): array
{
    if (!staff_announcements_schema_ready($pdo)) {
        throw new DomainException('Apply database/migrate_staff_announcements.sql to enable school announcements.');
    }
    $authorCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'school_head' AND status = 'active' LIMIT 1");
    $authorCheck->execute([$authorUserId]);
    if (!$authorCheck->fetchColumn()) throw new DomainException('An active school head account is required to publish announcements.');

    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('INSERT INTO school_head_announcements (author_user_id, title, body) VALUES (?, ?, ?)');
        $insert->execute([$authorUserId, $title, $body]);
        $announcementId = (int)$pdo->lastInsertId();
        $recipients = $pdo->prepare("INSERT INTO school_head_announcement_recipients (announcement_id, recipient_user_id) SELECT ?, id FROM users WHERE status = 'active' AND role IN ('teacher','subject_coordinator')");
        $recipients->execute([$announcementId]);
        $recipientCount = $recipients->rowCount();
        if ($recipientCount < 1) throw new DomainException('There are no active teachers or subject coordinators to receive this announcement.');
        $pdo->commit();
        return ['announcement_id' => $announcementId, 'recipient_count' => $recipientCount];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function staff_announcement_publish_to_recipient(PDO $pdo, int $authorUserId, int $recipientUserId, string $title, string $body, string $recipientRole = 'teacher'): int
{
    if (!staff_announcements_schema_ready($pdo)) {
        throw new DomainException('Apply database/migrate_staff_announcements.sql to notify the teacher in School Updates before final approval.');
    }
    if ($recipientUserId < 1 || !in_array($recipientRole, ['teacher', 'subject_coordinator'], true) || trim($title) === '' || mb_strlen($title, 'UTF-8') > 180 || trim($body) === '') {
        throw new DomainException('The lesson-plan approval announcement could not be prepared.');
    }

    $authorCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'school_head' AND status = 'active' LIMIT 1");
    $authorCheck->execute([$authorUserId]);
    if (!$authorCheck->fetchColumn()) throw new DomainException('An active school head account is required to publish announcements.');

    $recipientCheck = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = ? LIMIT 1');
    $recipientCheck->execute([$recipientUserId, $recipientRole]);
    if (!$recipientCheck->fetchColumn()) throw new DomainException('The intended staff recipient could not be found for the approval announcement.');

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('INSERT INTO school_head_announcements (author_user_id, title, body) VALUES (?, ?, ?)');
        $insert->execute([$authorUserId, $title, $body]);
        $announcementId = (int)$pdo->lastInsertId();
        $recipient = $pdo->prepare('INSERT INTO school_head_announcement_recipients (announcement_id, recipient_user_id) VALUES (?, ?)');
        $recipient->execute([$announcementId, $recipientUserId]);
        if ($recipient->rowCount() !== 1) throw new RuntimeException('The approval announcement was not delivered.');
        if ($ownsTransaction) $pdo->commit();
        return $announcementId;
    } catch (Throwable $exception) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}
