<?php

function teacher_sf1_classes_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_class_learners', 'teacher_school_profiles')");
        $stmt->execute();
        if ((int)$stmt->fetchColumn() !== 3) return false;
        $columns = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND ((table_name = 'teacher_classes' AND column_name IN ('school_year', 'track')) OR (table_name = 'teacher_school_profiles' AND column_name IN ('school_id', 'school_name', 'district', 'division', 'region')))");
        $columns->execute();
        return (int)$columns->fetchColumn() === 7;
    } catch (Throwable) {
        return false;
    }
}

function teacher_sf1_school_profile(PDO $pdo, int $teacherId): array
{
    $stmt = $pdo->prepare('SELECT school_id, school_name, district, division, region FROM teacher_school_profiles WHERE teacher_id = ? LIMIT 1');
    $stmt->execute([$teacherId]);
    $row = $stmt->fetch();
    if (is_array($row)) return $row;
    $account = $pdo->prepare('SELECT school_id, school_name FROM users WHERE id = ? AND role = \'teacher\' LIMIT 1');
    $account->execute([$teacherId]);
    $identity = $account->fetch();
    return is_array($identity)
        ? ['school_id' => (string)($identity['school_id'] ?? ''), 'school_name' => (string)($identity['school_name'] ?? ''), 'district' => '', 'division' => '', 'region' => '']
        : ['school_id' => '', 'school_name' => '', 'district' => '', 'division' => '', 'region' => ''];
}

function teacher_sf1_classes(PDO $pdo, int $teacherId): array
{
    $stmt = $pdo->prepare("SELECT c.id, c.class_name, c.grade_level, c.section_name, c.school_year, c.track,
        COUNT(DISTINCT CASE WHEN cl.is_active = 1 AND u.status = 'active' THEN cl.learner_user_id END) AS learner_count,
        COUNT(DISTINCT CASE WHEN cl.is_active = 1 AND u.status = 'active' AND LOWER(u.gender) IN ('male','m') THEN cl.learner_user_id END) AS male_count,
        COUNT(DISTINCT CASE WHEN cl.is_active = 1 AND u.status = 'active' AND LOWER(u.gender) IN ('female','f') THEN cl.learner_user_id END) AS female_count
        FROM teacher_classes c LEFT JOIN teacher_class_learners cl ON cl.class_id = c.id LEFT JOIN users u ON u.id = cl.learner_user_id
        WHERE c.teacher_id = ? GROUP BY c.id ORDER BY c.school_year DESC, c.grade_level, c.section_name, c.class_name");
    $stmt->execute([$teacherId]);
    return $stmt->fetchAll();
}

function teacher_sf1_class(PDO $pdo, int $teacherId, int $classId): ?array
{
    $stmt = $pdo->prepare('SELECT id, class_name, grade_level, section_name, school_year, track FROM teacher_classes WHERE id = ? AND teacher_id = ? LIMIT 1');
    $stmt->execute([$classId, $teacherId]);
    $row = $stmt->fetch();
    return is_array($row) ? $row : null;
}

function teacher_sf1_class_roster(PDO $pdo, int $teacherId, int $classId): array
{
    if (!teacher_sf1_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
    $stmt = $pdo->prepare("SELECT u.id, u.full_name, u.gender, lp.learner_reference, lp.birth_date, lp.grade_level, lp.section_name,
        lp.age_as_of_june, lp.birth_place, lp.mother_tongue, lp.ip_group, lp.religion,
        lp.house_street_sitio_purok, lp.barangay, lp.municipality_city, lp.province,
        lp.father_name, lp.mother_maiden_name, lp.guardian_name, lp.guardian_relationship,
        lp.parent_guardian_contact, lp.sf1_remarks
        FROM teacher_class_learners cl JOIN teacher_classes c ON c.id = cl.class_id
        JOIN users u ON u.id = cl.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id
        WHERE cl.class_id = ? AND c.teacher_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'
        ORDER BY u.full_name, u.id");
    $stmt->execute([$classId, $teacherId]);
    return $stmt->fetchAll();
}

function teacher_sf1_save_school_profile(PDO $pdo, int $teacherId, array $input): void
{
    $fields = [
        'school_id' => [30, false], 'school_name' => [180, true], 'district' => [120, false],
        'division' => [120, false], 'region' => [120, false],
    ];
    $values = [];
    foreach ($fields as $key => [$limit, $required]) {
        $value = trim((string)($input[$key] ?? ''));
        if ($required && $value === '') throw new DomainException('Enter the school name.');
        if (mb_strlen($value) > $limit) throw new DomainException('The ' . str_replace('_', ' ', $key) . ' is too long.');
        $values[$key] = $value !== '' ? $value : null;
    }
    $stmt = $pdo->prepare('INSERT INTO teacher_school_profiles (teacher_id, school_id, school_name, district, division, region) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE school_id = VALUES(school_id), school_name = VALUES(school_name), district = VALUES(district), division = VALUES(division), region = VALUES(region)');
    $stmt->execute([$teacherId, $values['school_id'], $values['school_name'], $values['district'], $values['division'], $values['region']]);
    $account = $pdo->prepare('UPDATE users SET school_id = ?, school_name = ? WHERE id = ? AND role = \'teacher\'');
    $account->execute([$values['school_id'], $values['school_name'], $teacherId]);
}

function teacher_sf1_create_class(PDO $pdo, int $teacherId, array $input): int
{
    $grade = trim((string)($input['grade_level'] ?? ''));
    $section = trim((string)($input['section_name'] ?? ''));
    $year = trim((string)($input['school_year'] ?? ''));
    $track = trim((string)($input['track'] ?? ''));
    if ($grade === '' || mb_strlen($grade) > 40) throw new DomainException('Choose a grade level.');
    if ($section === '' || mb_strlen($section) > 80) throw new DomainException('Enter the class section.');
    if (!preg_match('/\A20\d{2}-20\d{2}\z/', $year)) throw new DomainException('Enter a school year such as 2026-2027.');
    if (mb_strlen($track) > 100) throw new DomainException('Track or strand must be 100 characters or fewer.');
    $className = mb_substr($grade . ' - ' . $section, 0, 100) . ' - ' . $year;
    $existing = $pdo->prepare('SELECT id FROM teacher_classes WHERE teacher_id = ? AND grade_level = ? AND section_name = ? AND school_year = ? LIMIT 1');
    $existing->execute([$teacherId, $grade, $section, $year]);
    $existingId = (int)($existing->fetchColumn() ?: 0);
    if ($existingId > 0) {
        teacher_sf1_save_school_profile($pdo, $teacherId, $input);
        $update = $pdo->prepare('UPDATE teacher_classes SET class_name = ?, track = ? WHERE id = ? AND teacher_id = ?');
        $update->execute([$className, $track !== '' ? $track : null, $existingId, $teacherId]);
        return $existingId;
    }
    $stmt = $pdo->prepare('INSERT INTO teacher_classes (teacher_id, class_name, grade_level, section_name, school_year, track) VALUES (?, ?, ?, ?, ?, ?)');
    $pdo->beginTransaction();
    try {
        teacher_sf1_save_school_profile($pdo, $teacherId, $input);
        $stmt->execute([$teacherId, $className, $grade, $section, $year, $track !== '' ? $track : null]);
        $classId = (int)$pdo->lastInsertId();
        $pdo->commit();
        return $classId;
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((string)$exception->getCode() === '23000') throw new DomainException('That class already exists for this school year.');
        throw $exception;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_sf1_add_learner(PDO $pdo, int $teacherId, int $classId, array $input): void
{
    $class = teacher_sf1_class($pdo, $teacherId, $classId);
    if (!$class) throw new DomainException('Choose a class that belongs to your account.');
    $name = trim(preg_replace('/\s+/u', ' ', (string)($input['full_name'] ?? '')) ?? (string)($input['full_name'] ?? ''));
    $lrn = sf1_normalize_lrn((string)($input['lrn'] ?? ''));
    $gender = strtolower(trim((string)($input['gender'] ?? '')));
    $birthDate = trim((string)($input['birth_date'] ?? ''));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) throw new DomainException('Enter a learner name from 2 to 120 characters.');
    if ($lrn === '') throw new DomainException('Enter the learner’s 12-digit LRN.');
    if (in_array($gender, ['m', 'male'], true)) $gender = 'male';
    elseif (in_array($gender, ['f', 'female'], true)) $gender = 'female';
    else throw new DomainException('Choose Male or Female.');
    $normalizedBirthDate = $birthDate === '' ? null : sf1_normalize_birth_date($birthDate);
    if ($birthDate !== '' && $normalizedBirthDate === null) throw new DomainException('Enter a valid birth date.');

    $pdo->beginTransaction();
    try {
        $existing = $pdo->prepare('SELECT user_id FROM learner_profiles WHERE learner_reference = ? LIMIT 1 FOR UPDATE');
        $existing->execute([$lrn]);
        if ($existing->fetchColumn()) throw new DomainException('That LRN is already registered.');
        $create = $pdo->prepare("INSERT INTO users (full_name, gender, email, password_hash, role, status) VALUES (?, ?, NULL, ?, 'learner', 'active')");
        $create->execute([$name, $gender, password_hash(SF1_DEFAULT_LEARNER_PASSWORD, PASSWORD_DEFAULT)]);
        $learnerId = (int)$pdo->lastInsertId();
        $profile = $pdo->prepare('INSERT INTO learner_profiles (user_id, grade_level, section_name, learner_reference, birth_date) VALUES (?, ?, ?, ?, ?)');
        $profile->execute([$learnerId, $class['grade_level'], $class['section_name'], $lrn, $normalizedBirthDate]);
        $membership = $pdo->prepare('INSERT INTO teacher_class_learners (class_id, learner_user_id, is_active, enrolled_by, enrolled_at, ended_at) VALUES (?, ?, 1, ?, CURRENT_TIMESTAMP, NULL)');
        $membership->execute([$classId, $learnerId, $teacherId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($exception instanceof DomainException) throw $exception;
        throw $exception;
    }
}

function teacher_sf1_delete_class(PDO $pdo, int $teacherId, int $classId): void
{
    $class = teacher_sf1_class($pdo, $teacherId, $classId);
    if (!$class) throw new DomainException('Choose a class that belongs to your account.');
    $sessionTable = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_attendance_sessions'");
    $sessionTable->execute();
    if ((int)$sessionTable->fetchColumn() > 0) {
        $sessions = $pdo->prepare('SELECT COUNT(*) FROM teacher_attendance_sessions WHERE class_id = ?');
        $sessions->execute([$classId]);
        if ((int)$sessions->fetchColumn() > 0) throw new DomainException('This class has attendance history and cannot be deleted.');
    }
    $delete = $pdo->prepare('DELETE FROM teacher_classes WHERE id = ? AND teacher_id = ?');
    $delete->execute([$classId, $teacherId]);
    if ($delete->rowCount() !== 1) throw new DomainException('The class could not be deleted.');
}
