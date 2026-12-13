<?php
declare(strict_types=1);

function school_head_staff_provisioning_ready(PDO $pdo): bool
{
    $query = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'school_subject_catalog') AS catalog_ready,
            (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subject_coordinator_subjects' AND column_name = 'school_id') AS assignment_ready,
            (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'must_change_password') AS password_ready,
            (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'password_changed_at') AS password_changed_ready"
    );
    $query->execute();
    $row = $query->fetch(PDO::FETCH_ASSOC) ?: [];
    return (int)($row['catalog_ready'] ?? 0) > 0
        && (int)($row['assignment_ready'] ?? 0) > 0
        && (int)($row['password_ready'] ?? 0) > 0
        && (int)($row['password_changed_ready'] ?? 0) > 0;
}

function school_head_staff_actor(PDO $pdo, array $sessionUser): array
{
    if (($sessionUser['role'] ?? '') !== 'school_head') {
        throw new DomainException('Only a school head can manage staff accounts.');
    }

    $query = $pdo->prepare("SELECT id, school_id, school_name FROM users WHERE id = ? AND role = 'school_head' AND status = 'active' LIMIT 1");
    $query->execute([(int)($sessionUser['id'] ?? 0)]);
    $actor = $query->fetch(PDO::FETCH_ASSOC);
    if (!$actor) throw new DomainException('Your school-head account is no longer active. Sign in again.');
    $actor['school_id'] = trim((string)($actor['school_id'] ?? ''));
    if ($actor['school_id'] === '') throw new DomainException('Ask the portal administrator to assign a School ID to your school-head account first.');
    return $actor;
}

function school_head_staff_normalize_subjects(PDO $pdo, string $schoolId, mixed $postedSubjects): array
{
    if (!is_array($postedSubjects)) $postedSubjects = [];
    $requested = [];
    foreach ($postedSubjects as $postedSubject) {
        if (!is_string($postedSubject) || trim($postedSubject) === '') continue;
        $key = mb_strtolower(trim($postedSubject), 'UTF-8');
        $requested[$key] = trim($postedSubject);
    }
    if (!$requested) return [];

    $placeholders = implode(',', array_fill(0, count($requested), '?'));
    $query = $pdo->prepare("SELECT subject_name FROM school_subject_catalog WHERE school_id = ? AND subject_name IN ($placeholders) ORDER BY subject_name");
    $query->execute(array_merge([$schoolId], array_values($requested)));
    $catalog = [];
    foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $subjectName) {
        $catalog[mb_strtolower((string)$subjectName, 'UTF-8')] = (string)$subjectName;
    }

    if (count($catalog) !== count($requested)) {
        throw new DomainException('Choose subjects from your school’s subject list, then try again.');
    }
    return array_values($catalog);
}

function school_head_staff_add_subject(PDO $pdo, array $sessionUser, string $rawSubject): string
{
    $actor = school_head_staff_actor($pdo, $sessionUser);
    $subject = trim($rawSubject);
    if ($subject === '' || !mb_check_encoding($subject, 'UTF-8') || mb_strlen($subject, 'UTF-8') > 100 || preg_match('/[\x00-\x1F\x7F]/u', $subject)) {
        throw new DomainException('Enter a subject name of 1 to 100 characters without control characters.');
    }

    try {
        $insert = $pdo->prepare('INSERT INTO school_subject_catalog (school_id, subject_name, created_by) VALUES (?, ?, ?)');
        $insert->execute([$actor['school_id'], $subject, (int)$actor['id']]);
    } catch (PDOException $exception) {
        if ($exception->getCode() === '23000') throw new DomainException('That subject is already in your school’s subject list.');
        throw $exception;
    }
    return $subject;
}

function school_head_staff_create_account(PDO $pdo, array $sessionUser, array $input): array
{
    $actor = school_head_staff_actor($pdo, $sessionUser);
    $fullName = trim((string)($input['full_name'] ?? ''));
    $email = mb_strtolower(trim((string)($input['email'] ?? '')), 'UTF-8');
    $role = (string)($input['role'] ?? '');
    $gender = (string)($input['gender'] ?? '');
    if (!mb_check_encoding($fullName, 'UTF-8') || mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 120 || preg_match('/[\x00-\x1F\x7F]/u', $fullName)) {
        throw new DomainException('Enter a staff name between 2 and 120 characters.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        throw new DomainException('Enter a valid staff email address.');
    }
    if (!in_array($role, ['teacher', 'subject_coordinator'], true)) {
        throw new DomainException('Choose Teacher or Subject coordinator.');
    }
    if (!in_array($gender, ['male', 'female'], true)) {
        throw new DomainException('Choose Male or Female for this staff account.');
    }

    $subjects = $role === 'subject_coordinator'
        ? school_head_staff_normalize_subjects($pdo, (string)$actor['school_id'], $input['subject_names'] ?? [])
        : [];
    if ($role === 'subject_coordinator' && !$subjects) {
        throw new DomainException('Choose at least one subject for this coordinator. Add the subjects to your school list first if needed.');
    }

    $temporaryPassword = bin2hex(random_bytes(12));
    $passwordHash = password_hash($temporaryPassword, PASSWORD_DEFAULT);
    if (!is_string($passwordHash) || $passwordHash === '') throw new RuntimeException('Password hashing failed.');

    $pdo->beginTransaction();
    try {
        $actor = school_head_staff_actor($pdo, $sessionUser);
        $insert = $pdo->prepare("INSERT INTO users (full_name, gender, email, school_id, school_name, password_hash, must_change_password, role, status) VALUES (?, ?, ?, ?, ?, ?, 1, ?, 'active')");
        try {
            $insert->execute([$fullName, $gender, $email, $actor['school_id'], $actor['school_name'] ?: null, $passwordHash, $role]);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') throw new DomainException('That email address is already used by another portal account.');
            throw $exception;
        }
        $newUserId = (int)$pdo->lastInsertId();

        if ($role === 'teacher') {
            $profileTable = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_school_profiles'");
            $profileTable->execute();
            if ((int)$profileTable->fetchColumn() > 0) {
                $profile = $pdo->prepare('INSERT INTO teacher_school_profiles (teacher_id, school_id, school_name) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE school_id = VALUES(school_id), school_name = VALUES(school_name)');
                $profile->execute([$newUserId, $actor['school_id'], $actor['school_name'] ?: null]);
            }
        } else {
            $assignment = $pdo->prepare('INSERT INTO subject_coordinator_subjects (coordinator_id, school_id, subject_name, assigned_by) VALUES (?, ?, ?, ?)');
            foreach ($subjects as $subject) {
                $assignment->execute([$newUserId, $actor['school_id'], $subject, (int)$actor['id']]);
            }
        }

        $pdo->commit();
        return [
            'full_name' => $fullName,
            'email' => $email,
            'role' => $role,
            'subjects' => $subjects,
            'temporary_password' => $temporaryPassword,
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function school_head_staff_update_subjects(PDO $pdo, array $sessionUser, int $coordinatorId, mixed $postedSubjects): array
{
    $actor = school_head_staff_actor($pdo, $sessionUser);
    if ($coordinatorId < 1) throw new DomainException('Choose a coordinator account to update.');
    $subjects = school_head_staff_normalize_subjects($pdo, (string)$actor['school_id'], $postedSubjects);

    $pdo->beginTransaction();
    try {
        $targetQuery = $pdo->prepare("SELECT id FROM users WHERE id = ? AND school_id = ? AND role = 'subject_coordinator' AND status IN ('active','pending','suspended') LIMIT 1 FOR UPDATE");
        $targetQuery->execute([$coordinatorId, $actor['school_id']]);
        if (!$targetQuery->fetchColumn()) throw new DomainException('That coordinator account does not belong to your school.');

        $delete = $pdo->prepare('DELETE FROM subject_coordinator_subjects WHERE coordinator_id = ? AND school_id = ?');
        $delete->execute([$coordinatorId, $actor['school_id']]);
        if ($subjects) {
            $insert = $pdo->prepare('INSERT INTO subject_coordinator_subjects (coordinator_id, school_id, subject_name, assigned_by) VALUES (?, ?, ?, ?)');
            foreach ($subjects as $subject) $insert->execute([$coordinatorId, $actor['school_id'], $subject, (int)$actor['id']]);
        }

        $pdo->commit();
        return $subjects;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function school_head_staff_change_status(PDO $pdo, array $sessionUser, int $targetUserId, string $status): void
{
    $actor = school_head_staff_actor($pdo, $sessionUser);
    if ($targetUserId < 1 || !in_array($status, ['active', 'suspended'], true)) throw new DomainException('Choose a valid staff account status.');
    $update = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND school_id = ? AND role IN ('teacher','subject_coordinator','gate_guard') AND status IN ('active','suspended')");
    $update->execute([$status, $targetUserId, $actor['school_id']]);
    if ($update->rowCount() !== 1) throw new DomainException('That staff account could not be updated for your school.');
}

function school_head_staff_reset_password(PDO $pdo, array $sessionUser, int $targetUserId, string $newPassword, string $confirmPassword): string
{
    $actor = school_head_staff_actor($pdo, $sessionUser);
    if ($targetUserId < 1) throw new DomainException('Choose a valid account to reset.');
    if (strlen($newPassword) < 10 || strlen($newPassword) > 200) throw new DomainException('Choose a password between 10 and 200 characters.');
    if (!hash_equals($newPassword, $confirmPassword)) throw new DomainException('The new passwords do not match.');

    $targetQuery = $pdo->prepare("SELECT id, full_name, password_hash FROM users WHERE id = ? AND school_id = ? AND role IN ('teacher','subject_coordinator','gate_guard') AND status IN ('active','pending','suspended') LIMIT 1");
    $targetQuery->execute([$targetUserId, $actor['school_id']]);
    $target = $targetQuery->fetch(PDO::FETCH_ASSOC);
    if (!$target) throw new DomainException('That account is unavailable for this school.');
    if (password_verify($newPassword, (string)$target['password_hash'])) throw new DomainException('Choose a password different from the account’s current password.');

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if (!is_string($passwordHash) || $passwordHash === '') throw new RuntimeException('Password hashing failed.');
    $update = $pdo->prepare("UPDATE users SET password_hash = ?, must_change_password = 1, password_changed_at = NULL WHERE id = ? AND school_id = ? AND role IN ('teacher','subject_coordinator','gate_guard') AND status IN ('active','pending','suspended')");
    $update->execute([$passwordHash, $targetUserId, $actor['school_id']]);
    if ($update->rowCount() !== 1) throw new DomainException('That account could not be updated. Refresh the page and try again.');
    return (string)$target['full_name'];
}

function school_head_staff_subject_catalog(PDO $pdo, string $schoolId): array
{
    if ($schoolId === '') return [];
    $query = $pdo->prepare('SELECT subject_name FROM school_subject_catalog WHERE school_id = ? ORDER BY subject_name');
    $query->execute([$schoolId]);
    $subjects = [];
    foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $name) $subjects[] = (string)$name;
    return $subjects;
}

function school_head_staff_catalog_assignments(PDO $pdo, string $schoolId): array
{
    if ($schoolId === '') return [];
    $query = $pdo->prepare("SELECT assignments.subject_name, users.id AS coordinator_id, users.full_name, users.status FROM subject_coordinator_subjects assignments JOIN users ON users.id = assignments.coordinator_id WHERE assignments.school_id = ? AND users.school_id = ? AND users.role = 'subject_coordinator' ORDER BY assignments.subject_name, users.full_name");
    $query->execute([$schoolId, $schoolId]);
    $map = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $map[(string)$row['subject_name']][] = [
            'id' => (int)$row['coordinator_id'],
            'name' => (string)$row['full_name'],
            'status' => (string)$row['status'],
        ];
    }
    return $map;
}

function school_head_staff_accounts(PDO $pdo, string $schoolId, bool $presenceReady): array
{
    if ($schoolId === '') return [];
    if ($presenceReady) {
        $query = $pdo->prepare("SELECT users.id, users.full_name, users.email, users.role, users.status, users.created_at, CASE WHEN users.status = 'active' AND presence.last_seen_at >= ? THEN 1 ELSE 0 END AS is_online FROM users LEFT JOIN user_presence presence ON presence.user_id = users.id WHERE users.school_id = ? AND users.role IN ('teacher','subject_coordinator','gate_guard') ORDER BY CASE users.status WHEN 'active' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, users.role, users.full_name");
        $query->execute([time() - 300, $schoolId]);
    } else {
        $query = $pdo->prepare("SELECT id, full_name, email, role, status, created_at, 0 AS is_online FROM users WHERE school_id = ? AND role IN ('teacher','subject_coordinator','gate_guard') ORDER BY CASE status WHEN 'active' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END, role, full_name");
        $query->execute([$schoolId]);
    }
    $accounts = $query->fetchAll(PDO::FETCH_ASSOC);
    $coordinatorIds = [];
    foreach ($accounts as &$account) {
        $account['id'] = (int)$account['id'];
        $account['is_online'] = (int)$account['is_online'];
        $account['subjects'] = [];
        if ($account['role'] === 'subject_coordinator') $coordinatorIds[] = $account['id'];
    }
    unset($account);
    if ($coordinatorIds) {
        $placeholders = implode(',', array_fill(0, count($coordinatorIds), '?'));
        $assignments = $pdo->prepare("SELECT coordinator_id, subject_name FROM subject_coordinator_subjects WHERE school_id = ? AND coordinator_id IN ($placeholders) ORDER BY subject_name");
        $assignments->execute(array_merge([$schoolId], $coordinatorIds));
        $subjectsByCoordinator = [];
        foreach ($assignments->fetchAll(PDO::FETCH_ASSOC) as $assignment) {
            $subjectsByCoordinator[(int)$assignment['coordinator_id']][] = (string)$assignment['subject_name'];
        }
        foreach ($accounts as &$account) {
            $account['subjects'] = $subjectsByCoordinator[$account['id']] ?? [];
        }
        unset($account);
    }
    return $accounts;
}

function school_head_staff_subject_assignments_ready(PDO $pdo): bool
{
    $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'subject_coordinator_subjects' AND column_name = 'school_id'");
    $query->execute();
    return (int)$query->fetchColumn() > 0;
}
