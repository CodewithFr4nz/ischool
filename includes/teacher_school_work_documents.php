<?php
declare(strict_types=1);

require_once __DIR__ . '/teacher_research_projects.php';

function school_work_document_schema_ready(PDO $pdo): bool
{
    $query = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_school_work_documents' LIMIT 1");
    $query->execute();
    return (bool)$query->fetchColumn();
}

/** @return list<string> */
function school_work_document_types(): array
{
    return [
        'School memorandum',
        'Narrative report',
        'Meeting minutes',
        'Intervention plan',
        'Action plan',
        'Parent or guardian notice',
        'Teacher reflection',
        'Other teaching document',
    ];
}

/** @return list<array{id:int,full_name:string,role:string,subjects:list<string>}> */
function school_work_document_recipients(PDO $pdo, array $teacher): array
{
    if (($teacher['role'] ?? '') !== 'teacher') return [];
    $identity = teacher_research_identity($pdo, $teacher);
    if ($identity['school_id'] === '' && $identity['school_name'] === '') return [];

    $query = $pdo->prepare("SELECT id, full_name, role, school_id, school_name FROM users WHERE status = 'active' AND role IN ('subject_coordinator','school_head') ORDER BY FIELD(role, 'subject_coordinator','school_head'), full_name");
    $query->execute();
    $recipients = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!teacher_research_same_school($row, $identity)) continue;
        $recipients[(int)$row['id']] = [
            'id' => (int)$row['id'],
            'full_name' => (string)$row['full_name'],
            'role' => (string)$row['role'],
            'subjects' => [],
        ];
    }

    $schoolId = $identity['school_id'];
    if ($schoolId !== '' && $recipients) {
        $coordinatorIds = array_values(array_map(
            static fn(array $recipient): int => $recipient['id'],
            array_filter($recipients, static fn(array $recipient): bool => $recipient['role'] === 'subject_coordinator')
        ));
        if ($coordinatorIds) {
            $placeholders = implode(',', array_fill(0, count($coordinatorIds), '?'));
            $assignmentQuery = $pdo->prepare("SELECT coordinator_id, subject_name FROM subject_coordinator_subjects WHERE school_id = ? AND coordinator_id IN ($placeholders) ORDER BY subject_name");
            try {
                $assignmentQuery->execute(array_merge([$schoolId], $coordinatorIds));
                foreach ($assignmentQuery->fetchAll(PDO::FETCH_ASSOC) as $assignment) {
                    $coordinatorId = (int)$assignment['coordinator_id'];
                    if (isset($recipients[$coordinatorId])) $recipients[$coordinatorId]['subjects'][] = (string)$assignment['subject_name'];
                }
            } catch (PDOException) {
                // Older deployments may not have the coordinator subject-assignment table yet.
            }
        }
    }

    return array_values($recipients);
}

function school_work_document_send(PDO $pdo, array $teacher, array $input): int
{
    if (($teacher['role'] ?? '') !== 'teacher') throw new DomainException('Only a teacher account can send a school document.');
    if (!school_work_document_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_school_work_documents.sql to enable document submissions.');

    $readText = static function (string $field) use ($input): string {
        $value = $input[$field] ?? '';
        if (!is_string($value)) throw new DomainException('The document form contains an invalid value. Refresh the page and try again.');
        return trim($value);
    };
    $type = $readText('document_type');
    $title = $readText('title');
    $context = $readText('purpose_context');
    $details = $readText('details_text');
    $body = $readText('document_body');
    $recipientValue = $input['recipient_user_id'] ?? '';
    $recipientId = is_string($recipientValue) && ctype_digit($recipientValue) ? (int)$recipientValue : 0;
    if (!in_array($type, school_work_document_types(), true)) throw new DomainException('Choose a document type.');
    if ($title === '' || mb_strlen($title, 'UTF-8') > 180) throw new DomainException('Enter a working title of up to 180 characters.');
    if (mb_strlen($context, 'UTF-8') > 3000 || mb_strlen($details, 'UTF-8') > 6000) throw new DomainException('Keep the purpose under 3,000 characters and the details under 6,000 characters.');
    if ($body === '' || mb_strlen($body, 'UTF-8') > 16000) throw new DomainException('Add an editable document draft of up to 16,000 characters before sending.');

    $recipient = null;
    foreach (school_work_document_recipients($pdo, $teacher) as $candidate) {
        if ($candidate['id'] === $recipientId) { $recipient = $candidate; break; }
    }
    if (!$recipient || !in_array($recipient['role'], ['subject_coordinator', 'school_head'], true)) {
        throw new DomainException('Choose an active subject coordinator or school head from your school.');
    }

    $identity = teacher_research_identity($pdo, $teacher);
    $insert = $pdo->prepare("INSERT INTO teacher_school_work_documents (teacher_id, recipient_id, recipient_role, school_id, school_name, document_type, title, purpose_context, details_text, document_body, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted')");
    $insert->execute([
        (int)$teacher['id'], $recipientId, $recipient['role'],
        $identity['school_id'] ?: null, $identity['school_name'] ?: null,
        $type, $title, $context, $details !== '' ? $details : null, $body,
    ]);
    return (int)$pdo->lastInsertId();
}

/** @return list<array<string,mixed>> */
function school_work_document_teacher_outbox(PDO $pdo, int $teacherId): array
{
    $query = $pdo->prepare('SELECT d.id, d.document_type, d.title, d.purpose_context, d.details_text, d.document_body, d.status, d.created_at, d.reviewed_at, recipient.full_name AS recipient_name, recipient.role AS recipient_role FROM teacher_school_work_documents d JOIN users recipient ON recipient.id = d.recipient_id WHERE d.teacher_id = ? ORDER BY d.created_at DESC, d.id DESC');
    $query->execute([$teacherId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

/** @return list<array<string,mixed>> */
function school_work_document_inbox(PDO $pdo, array $recipient): array
{
    if (!in_array((string)($recipient['role'] ?? ''), ['subject_coordinator', 'school_head'], true)) return [];
    $query = $pdo->prepare('SELECT d.*, sender.full_name AS teacher_name FROM teacher_school_work_documents d JOIN users sender ON sender.id = d.teacher_id WHERE d.recipient_id = ? AND d.recipient_role = ? ORDER BY CASE d.status WHEN \'submitted\' THEN 0 ELSE 1 END, d.created_at DESC, d.id DESC');
    $query->execute([(int)$recipient['id'], (string)$recipient['role']]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function school_work_document_mark_reviewed(PDO $pdo, array $recipient, int $documentId): void
{
    if (!in_array((string)($recipient['role'] ?? ''), ['subject_coordinator', 'school_head'], true) || $documentId < 1) {
        throw new DomainException('This account cannot review that document.');
    }
    if (!school_work_document_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_school_work_documents.sql to enable document submissions.');
    $update = $pdo->prepare("UPDATE teacher_school_work_documents SET status = 'reviewed', reviewed_at = NOW() WHERE id = ? AND recipient_id = ? AND recipient_role = ? AND status = 'submitted'");
    $update->execute([$documentId, (int)$recipient['id'], (string)$recipient['role']]);
    if ($update->rowCount() !== 1) throw new DomainException('That document was already reviewed or is not addressed to your account.');
}
