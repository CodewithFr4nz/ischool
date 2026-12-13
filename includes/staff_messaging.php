<?php
declare(strict_types=1);

function staff_messaging_staff_roles(): array
{
    return ['teacher', 'subject_coordinator', 'school_head'];
}

function staff_messaging_schema_ready(PDO $pdo): bool
{
    $check = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('staff_message_threads', 'staff_messages')");
    return (int)$check->fetchColumn() === 2;
}

function staff_messaging_roster_schema_ready(PDO $pdo): bool
{
    try {
        $check = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_class_learners')");
        return (int)$check->fetchColumn() === 2;
    } catch (Throwable) {
        return false;
    }
}

function staff_messaging_subject_sections_schema_ready(PDO $pdo): bool
{
    try {
        $check = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_subjects', 'teacher_subject_sections', 'learner_profiles')");
        return (int)$check->fetchColumn() === 3;
    } catch (Throwable) {
        return false;
    }
}

function staff_messaging_allowed_contacts(PDO $pdo, int $userId, string $role): array
{
    if ($userId < 1 || !staff_messaging_schema_ready($pdo)) return [];
    $staffRoles = staff_messaging_staff_roles();
    $contacts = [];

    if (in_array($role, $staffRoles, true)) {
        $staff = $pdo->prepare("SELECT id, full_name, role FROM users WHERE status = 'active' AND role IN ('teacher','subject_coordinator','school_head') AND id <> ? ORDER BY FIELD(role, 'school_head', 'subject_coordinator', 'teacher'), full_name");
        $staff->execute([$userId]);
        $contacts = $staff->fetchAll();
    }

    if ($role === 'teacher') {
        $learnerAccess = [];
        $learnerParams = [];
        if (staff_messaging_roster_schema_ready($pdo)) {
            $learnerAccess[] = 'EXISTS (SELECT 1 FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id WHERE c.teacher_id = ? AND cl.learner_user_id = u.id AND cl.is_active = 1)';
            $learnerParams[] = $userId;
        }
        if (staff_messaging_subject_sections_schema_ready($pdo)) {
            $learnerAccess[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts JOIN teacher_subject_sections tss ON tss.subject_id = ts.id WHERE ts.teacher_id = ? AND tss.grade_level COLLATE utf8mb4_unicode_ci = lp.grade_level AND tss.section_name COLLATE utf8mb4_unicode_ci = lp.section_name)';
            $learnerParams[] = $userId;
        }
        if ($learnerAccess) {
            $learners = $pdo->prepare("SELECT DISTINCT u.id, u.full_name, u.role, lp.grade_level, lp.section_name FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.role = 'learner' AND u.status = 'active' AND (" . implode(' OR ', $learnerAccess) . ') ORDER BY lp.grade_level, lp.section_name, u.full_name');
            $learners->execute($learnerParams);
            $contacts = array_merge($contacts, $learners->fetchAll());
        }
    } elseif ($role === 'learner') {
        $teacherAccess = [];
        $teacherParams = [];
        if (staff_messaging_roster_schema_ready($pdo)) {
            $teacherAccess[] = 'EXISTS (SELECT 1 FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id WHERE c.teacher_id = u.id AND cl.learner_user_id = ? AND cl.is_active = 1)';
            $teacherParams[] = $userId;
        }
        if (staff_messaging_subject_sections_schema_ready($pdo)) {
            $teacherAccess[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts JOIN teacher_subject_sections tss ON tss.subject_id = ts.id JOIN learner_profiles lp ON lp.user_id = ? AND lp.grade_level = tss.grade_level COLLATE utf8mb4_unicode_ci AND lp.section_name = tss.section_name COLLATE utf8mb4_unicode_ci WHERE ts.teacher_id = u.id)';
            $teacherParams[] = $userId;
        }
        if ($teacherAccess) {
            $teachers = $pdo->prepare("SELECT DISTINCT u.id, u.full_name, u.role FROM users u WHERE u.role = 'teacher' AND u.status = 'active' AND (" . implode(' OR ', $teacherAccess) . ') ORDER BY u.full_name');
            $teachers->execute($teacherParams);
            $contacts = $teachers->fetchAll();
        }
    }

    return $contacts;
}

function staff_messaging_contact_allowed(PDO $pdo, int $userId, string $role, int $contactId): bool
{
    if ($userId < 1 || $contactId < 1 || $contactId === $userId) return false;
    $contactQuery = $pdo->prepare('SELECT role FROM users WHERE id = ? AND status = \'active\' LIMIT 1');
    $contactQuery->execute([$contactId]);
    $contactRole = $contactQuery->fetchColumn();
    if (!is_string($contactRole)) return false;

    if (in_array($role, staff_messaging_staff_roles(), true) && in_array($contactRole, staff_messaging_staff_roles(), true)) return true;
    if ($role === 'teacher' && $contactRole === 'learner') {
        if (staff_messaging_roster_schema_ready($pdo)) {
            $membership = $pdo->prepare('SELECT 1 FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id WHERE c.teacher_id = ? AND cl.learner_user_id = ? AND cl.is_active = 1 LIMIT 1');
            $membership->execute([$userId, $contactId]);
            if ($membership->fetchColumn()) return true;
        }
        if (staff_messaging_subject_sections_schema_ready($pdo)) {
            $membership = $pdo->prepare('SELECT 1 FROM teacher_subjects ts JOIN teacher_subject_sections tss ON tss.subject_id = ts.id JOIN learner_profiles lp ON lp.user_id = ? AND lp.grade_level = tss.grade_level COLLATE utf8mb4_unicode_ci AND lp.section_name = tss.section_name COLLATE utf8mb4_unicode_ci WHERE ts.teacher_id = ? LIMIT 1');
            $membership->execute([$contactId, $userId]);
            return (bool)$membership->fetchColumn();
        }
        return false;
    }
    if ($role === 'learner' && $contactRole === 'teacher') {
        if (staff_messaging_roster_schema_ready($pdo)) {
            $membership = $pdo->prepare('SELECT 1 FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id WHERE c.teacher_id = ? AND cl.learner_user_id = ? AND cl.is_active = 1 LIMIT 1');
            $membership->execute([$contactId, $userId]);
            if ($membership->fetchColumn()) return true;
        }
        if (staff_messaging_subject_sections_schema_ready($pdo)) {
            $membership = $pdo->prepare('SELECT 1 FROM teacher_subjects ts JOIN teacher_subject_sections tss ON tss.subject_id = ts.id JOIN learner_profiles lp ON lp.user_id = ? AND lp.grade_level = tss.grade_level COLLATE utf8mb4_unicode_ci AND lp.section_name = tss.section_name COLLATE utf8mb4_unicode_ci WHERE ts.teacher_id = ? LIMIT 1');
            $membership->execute([$userId, $contactId]);
            return (bool)$membership->fetchColumn();
        }
        return false;
    }
    return false;
}

function staff_messaging_thread_contact(PDO $pdo, int $threadId, int $userId): ?array
{
    if ($threadId < 1 || $userId < 1) return null;
    $query = $pdo->prepare("SELECT t.id, contact.id AS contact_id, contact.full_name AS contact_name, contact.role AS contact_role FROM staff_message_threads t JOIN users contact ON contact.id = CASE WHEN t.user_one_id = ? THEN t.user_two_id ELSE t.user_one_id END WHERE t.id = ? AND (t.user_one_id = ? OR t.user_two_id = ?) AND contact.status = 'active' LIMIT 1");
    $query->execute([$userId, $threadId, $userId, $userId]);
    $contact = $query->fetch();
    return $contact ?: null;
}

function staff_messages_unread_count(PDO $pdo, int $userId): int
{
    if ($userId < 1 || !staff_messaging_schema_ready($pdo)) return 0;
    $roleQuery = $pdo->prepare("SELECT role FROM users WHERE id = ? AND status = 'active' LIMIT 1");
    $roleQuery->execute([$userId]);
    $role = (string)$roleQuery->fetchColumn();
    if (!in_array($role, [...staff_messaging_staff_roles(), 'learner'], true)) return 0;

    $allowedContacts = staff_messaging_allowed_contacts($pdo, $userId, $role);
    if (!$allowedContacts) return 0;
    $allowedIds = array_values(array_unique(array_map(static fn(array $contact): int => (int)$contact['id'], $allowedContacts)));
    $contactMarks = implode(',', array_fill(0, count($allowedIds), '?'));
    $query = $pdo->prepare("SELECT COUNT(*) FROM staff_messages m JOIN staff_message_threads t ON t.id = m.thread_id JOIN users contact ON contact.id = CASE WHEN t.user_one_id = ? THEN t.user_two_id ELSE t.user_one_id END WHERE m.sender_user_id <> ? AND m.read_at IS NULL AND (t.user_one_id = ? OR t.user_two_id = ?) AND contact.status = 'active' AND contact.id IN ($contactMarks)");
    $query->execute([$userId, $userId, $userId, $userId, ...$allowedIds]);
    return (int)$query->fetchColumn();
}
