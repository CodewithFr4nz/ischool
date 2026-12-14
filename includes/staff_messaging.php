<?php
declare(strict_types=1);

function staff_messaging_staff_roles(): array
{
    return ['teacher', 'subject_coordinator', 'school_head'];
}

function staff_messaging_schema_tables(PDO $pdo): array
{
    static $cache = [];
    $connectionId = spl_object_id($pdo);
    if (isset($cache[$connectionId])) return $cache[$connectionId];

    $tables = [
        'staff_message_threads', 'staff_messages',
        'teacher_classes', 'teacher_class_learners',
        'teacher_subjects', 'teacher_subject_sections', 'learner_profiles',
    ];
    $marks = implode(',', array_fill(0, count($tables), '?'));
    $check = $pdo->prepare("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($marks)");
    $check->execute($tables);
    $cache[$connectionId] = array_fill_keys($check->fetchAll(PDO::FETCH_COLUMN), true);
    return $cache[$connectionId];
}

function staff_messaging_schema_ready(PDO $pdo): bool
{
    $tables = staff_messaging_schema_tables($pdo);
    return isset($tables['staff_message_threads'], $tables['staff_messages']);
}

function staff_messaging_roster_schema_ready(PDO $pdo): bool
{
    $tables = staff_messaging_schema_tables($pdo);
    return isset($tables['teacher_classes'], $tables['teacher_class_learners']);
}

function staff_messaging_subject_sections_schema_ready(PDO $pdo): bool
{
    $tables = staff_messaging_schema_tables($pdo);
    return isset($tables['teacher_subjects'], $tables['teacher_subject_sections'], $tables['learner_profiles']);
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
        $learnerQueries = [];
        $learnerParams = [];
        if (staff_messaging_roster_schema_ready($pdo)) {
            $learnerQueries[] = "SELECT u.id, u.full_name, u.role, lp.grade_level, lp.section_name
                FROM teacher_classes c
                JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1
                JOIN users u ON u.id = cl.learner_user_id AND u.role = 'learner' AND u.status = 'active'
                LEFT JOIN learner_profiles lp ON lp.user_id = u.id
                WHERE c.teacher_id = ?";
            $learnerParams[] = $userId;
        }
        if (staff_messaging_subject_sections_schema_ready($pdo)) {
            $learnerQueries[] = "SELECT u.id, u.full_name, u.role, lp.grade_level, lp.section_name
                FROM teacher_subjects ts
                JOIN teacher_subject_sections tss ON tss.subject_id = ts.id
                JOIN learner_profiles lp ON lp.grade_level = tss.grade_level COLLATE utf8mb4_unicode_ci
                    AND lp.section_name = tss.section_name COLLATE utf8mb4_unicode_ci
                JOIN users u ON u.id = lp.user_id AND u.role = 'learner' AND u.status = 'active'
                WHERE ts.teacher_id = ?";
            $learnerParams[] = $userId;
        }
        if ($learnerQueries) {
            $learners = $pdo->prepare('SELECT id, full_name, role, grade_level, section_name FROM (' . implode(' UNION ', $learnerQueries) . ') AS allowed_learners ORDER BY grade_level, section_name, full_name');
            $learners->execute($learnerParams);
            $contacts = array_merge($contacts, $learners->fetchAll());
        }
    } elseif ($role === 'learner') {
        $teacherQueries = [];
        $teacherParams = [];
        if (staff_messaging_roster_schema_ready($pdo)) {
            $teacherQueries[] = "SELECT u.id, u.full_name, u.role
                FROM teacher_class_learners cl
                JOIN teacher_classes c ON c.id = cl.class_id
                JOIN users u ON u.id = c.teacher_id AND u.role = 'teacher' AND u.status = 'active'
                WHERE cl.learner_user_id = ? AND cl.is_active = 1";
            $teacherParams[] = $userId;
        }
        if (staff_messaging_subject_sections_schema_ready($pdo)) {
            $teacherQueries[] = "SELECT u.id, u.full_name, u.role
                FROM learner_profiles lp
                JOIN teacher_subject_sections tss ON tss.grade_level = lp.grade_level COLLATE utf8mb4_unicode_ci
                    AND tss.section_name = lp.section_name COLLATE utf8mb4_unicode_ci
                JOIN teacher_subjects ts ON ts.id = tss.subject_id
                JOIN users u ON u.id = ts.teacher_id AND u.role = 'teacher' AND u.status = 'active'
                WHERE lp.user_id = ?";
            $teacherParams[] = $userId;
        }
        if ($teacherQueries) {
            $teachers = $pdo->prepare('SELECT id, full_name, role FROM (' . implode(' UNION ', $teacherQueries) . ') AS allowed_teachers ORDER BY full_name');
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

function staff_messages_unread_count(PDO $pdo, int $userId, ?string $role = null): int
{
    if ($userId < 1 || !staff_messaging_schema_ready($pdo)) return 0;
    if ($role === null) {
        $roleQuery = $pdo->prepare("SELECT role FROM users WHERE id = ? AND status = 'active' LIMIT 1");
        $roleQuery->execute([$userId]);
        $role = (string)$roleQuery->fetchColumn();
    }
    if (!in_array($role, [...staff_messaging_staff_roles(), 'learner'], true)) return 0;

    $contactAccess = [];
    $parameters = [$userId, $userId, $userId, $userId];
    if (in_array($role, staff_messaging_staff_roles(), true)) {
        $contactAccess[] = "contact.role IN ('teacher','subject_coordinator','school_head')";
    }
    if ($role === 'teacher' && staff_messaging_roster_schema_ready($pdo)) {
        $contactAccess[] = 'EXISTS (SELECT 1 FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1 WHERE c.teacher_id = ? AND cl.learner_user_id = contact.id)';
        $parameters[] = $userId;
    }
    if ($role === 'teacher' && staff_messaging_subject_sections_schema_ready($pdo)) {
        $contactAccess[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts JOIN teacher_subject_sections tss ON tss.subject_id = ts.id JOIN learner_profiles lp ON lp.user_id = contact.id AND lp.grade_level = tss.grade_level COLLATE utf8mb4_unicode_ci AND lp.section_name = tss.section_name COLLATE utf8mb4_unicode_ci WHERE ts.teacher_id = ?)';
        $parameters[] = $userId;
    }
    if ($role === 'learner' && staff_messaging_roster_schema_ready($pdo)) {
        $contactAccess[] = 'EXISTS (SELECT 1 FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1 WHERE c.teacher_id = contact.id AND cl.learner_user_id = ?)';
        $parameters[] = $userId;
    }
    if ($role === 'learner' && staff_messaging_subject_sections_schema_ready($pdo)) {
        $contactAccess[] = 'EXISTS (SELECT 1 FROM teacher_subjects ts JOIN teacher_subject_sections tss ON tss.subject_id = ts.id JOIN learner_profiles lp ON lp.user_id = ? AND lp.grade_level = tss.grade_level COLLATE utf8mb4_unicode_ci AND lp.section_name = tss.section_name COLLATE utf8mb4_unicode_ci WHERE ts.teacher_id = contact.id)';
        $parameters[] = $userId;
    }
    if (!$contactAccess) return 0;

    $query = $pdo->prepare("SELECT COUNT(*) FROM staff_message_threads t
        JOIN users contact ON contact.id = CASE WHEN t.user_one_id = ? THEN t.user_two_id ELSE t.user_one_id END
        JOIN staff_messages m ON m.thread_id = t.id AND m.sender_user_id = contact.id AND m.sender_user_id <> ? AND m.read_at IS NULL
        WHERE (t.user_one_id = ? OR t.user_two_id = ?) AND contact.status = 'active'
            AND (" . implode(' OR ', $contactAccess) . ')');
    $countParameters = [$userId, $userId, $userId, $userId, ...array_slice($parameters, 4)];
    $query->execute($countParameters);
    return (int)$query->fetchColumn();
}
