<?php
declare(strict_types=1);

function school_head_sf4_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_sf2_days', 'teacher_sf2_marks', 'school_head_sf4_class_months', 'school_head_sf4_audit')");
        $stmt->execute();
        if ((int)$stmt->fetchColumn() !== 5) return false;
        $columns = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND (
            (table_name = 'teacher_classes' AND column_name IN ('teacher_id', 'grade_level', 'section_name', 'school_year'))
            OR (table_name = 'users' AND column_name = 'school_id')
            OR (table_name = 'teacher_sf2_days' AND column_name IN ('teacher_id', 'class_id', 'attendance_date', 'is_school_day'))
            OR (table_name = 'teacher_sf2_marks' AND column_name IN ('teacher_id', 'class_id', 'attendance_date', 'learner_user_id', 'attendance_code'))
        )");
        $columns->execute();
        return (int)$columns->fetchColumn() === 14;
    } catch (Throwable) {
        return false;
    }
}

function school_head_sf4_parse_month(string $value): ?DateTimeImmutable
{
    if (!preg_match('/\A(\d{4})-(\d{2})\z/', $value, $matches)) return null;
    $year = (int)$matches[1];
    $month = (int)$matches[2];
    if (!checkdate($month, 1, $year)) return null;
    return new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
}

function school_head_sf4_groups(): array
{
    return [
        'dropout' => 'Dropped out',
        'transferred_out' => 'Transferred out',
        'transferred_in' => 'Transferred in',
    ];
}

function school_head_sf4_input_fields(): array
{
    $fields = ['registered_male', 'registered_female'];
    foreach (array_keys(school_head_sf4_groups()) as $group) {
        foreach (['prev', 'month', 'end'] as $period) {
            foreach (['male', 'female'] as $sex) $fields[] = $group . '_' . $period . '_' . $sex;
        }
    }
    return $fields;
}

function school_head_sf4_identity(PDO $pdo, array $user): array
{
    $query = $pdo->prepare("SELECT school_id, school_name FROM users WHERE id = ? AND role = 'school_head' AND status = 'active' LIMIT 1");
    $query->execute([(int)($user['id'] ?? 0)]);
    $identity = $query->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'school_id' => trim((string)($identity['school_id'] ?? '')),
        'school_name' => trim((string)($identity['school_name'] ?? '')),
    ];
}

function school_head_sf4_class_belongs_to_school(PDO $pdo, string $schoolId, int $classId, string $schoolYear): ?array
{
    $query = $pdo->prepare("SELECT c.id, c.grade_level, c.section_name, c.school_year, c.teacher_id, u.full_name AS adviser_name
        FROM teacher_classes c JOIN users u ON u.id = c.teacher_id
        WHERE c.id = ? AND c.school_year = ? AND c.teacher_id = u.id AND u.role = 'teacher' AND u.status = 'active' AND u.school_id = ? LIMIT 1");
    $query->execute([$classId, $schoolYear, $schoolId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function school_head_sf4_handle_action(PDO $pdo, array $user, array $post): array
{
    if (($user['role'] ?? '') !== 'school_head') throw new DomainException('Only School Head accounts can update the school SF4 preparation copy.');
    if (!school_head_sf4_schema_ready($pdo)) throw new DomainException('Apply database/migrate_school_head_sf4.sql after the teacher attendance, SF1 class, and SF2 monthly attendance migrations.');
    $schoolId = school_head_sf4_identity($pdo, $user)['school_id'];
    if ($schoolId === '') throw new DomainException('Set the School Head account’s DepEd School ID before preparing a school-wide SF4.');
    $classId = filter_var($post['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $schoolYear = trim((string)($post['school_year'] ?? ''));
    if (!preg_match('/\A20\d{2}-20\d{2}\z/', $schoolYear)) throw new DomainException('Choose a school year such as 2026-2027.');
    $monthValue = trim((string)($post['month'] ?? ''));
    $monthStart = school_head_sf4_parse_month($monthValue);
    if (!$monthStart) throw new DomainException('Choose a valid report month.');
    if (!school_head_sf4_class_belongs_to_school($pdo, $schoolId, $classId, $schoolYear)) throw new DomainException('That class is not assigned to an active teacher in your school for the selected school year.');

    $values = [];
    foreach (school_head_sf4_input_fields() as $field) {
        $raw = trim((string)($post[$field] ?? ''));
        $count = $raw === '' ? false : filter_var($raw, FILTER_VALIDATE_INT);
        if ($count === false || $count < 0 || $count > 10000) throw new DomainException('Enter every enrollment and movement count as a whole number from 0 to 10,000. Use 0 where there were no learners.');
        $values[$field] = $count;
    }
    foreach (array_keys(school_head_sf4_groups()) as $group) {
        foreach (['male', 'female'] as $sex) {
            if ($values[$group . '_end_' . $sex] !== $values[$group . '_prev_' . $sex] + $values[$group . '_month_' . $sex]) {
                throw new DomainException('For each movement type, end-of-month cumulative counts must equal previous cumulative counts plus this month’s count.');
            }
        }
    }
    $sourceReference = trim((string)($post['source_reference'] ?? ''));
    $changeReason = trim((string)($post['change_reason'] ?? ''));
    if (mb_strlen($sourceReference) > 255 || mb_strlen($changeReason) < 3 || mb_strlen($changeReason) > 500) throw new DomainException('Enter a brief change reason (3–500 characters); the optional source reference must be 255 characters or fewer.');

    $columns = array_merge(['school_id', 'school_year', 'report_month', 'class_id'], school_head_sf4_input_fields(), ['source_reference', 'recorded_by']);
    $params = [$schoolId, $schoolYear, $monthStart->format('Y-m-01'), $classId];
    foreach (school_head_sf4_input_fields() as $field) $params[] = $values[$field];
    $params[] = $sourceReference !== '' ? $sourceReference : null;
    $params[] = (int)$user['id'];
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $updates = [];
    foreach (array_merge(school_head_sf4_input_fields(), ['source_reference', 'recorded_by']) as $field) $updates[] = $field . ' = VALUES(' . $field . ')';

    $pdo->beginTransaction();
    try {
        $existingQuery = $pdo->prepare('SELECT * FROM school_head_sf4_class_months WHERE school_id = ? AND school_year = ? AND report_month = ? AND class_id = ? LIMIT 1 FOR UPDATE');
        $existingQuery->execute([$schoolId, $schoolYear, $monthStart->format('Y-m-01'), $classId]);
        $before = $existingQuery->fetch(PDO::FETCH_ASSOC) ?: null;
        $save = $pdo->prepare('INSERT INTO school_head_sf4_class_months (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ') ON DUPLICATE KEY UPDATE ' . implode(', ', $updates) . ', updated_at = CURRENT_TIMESTAMP');
        $save->execute($params);
        $rowId = $before ? (int)$before['id'] : (int)$pdo->lastInsertId();
        if ($rowId < 1) {
            $idQuery = $pdo->prepare('SELECT id FROM school_head_sf4_class_months WHERE school_id = ? AND school_year = ? AND report_month = ? AND class_id = ? LIMIT 1');
            $idQuery->execute([$schoolId, $schoolYear, $monthStart->format('Y-m-01'), $classId]);
            $rowId = (int)$idQuery->fetchColumn();
        }
        $after = $values;
        $after['source_reference'] = $sourceReference !== '' ? $sourceReference : null;
        $audit = $pdo->prepare('INSERT INTO school_head_sf4_audit (sf4_row_id, changed_by, change_reason, before_values, after_values, changed_at) VALUES (?, ?, ?, ?, ?, ?)');
        $audit->execute([
            $rowId,
            (int)$user['id'],
            $changeReason,
            $before ? json_encode(array_intersect_key($before, array_flip(array_merge(school_head_sf4_input_fields(), ['source_reference']))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            date('Y-m-d H:i:s'),
        ]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }

    return [
        'message' => 'School SF4 class totals saved to the internal preparation copy.',
        'redirect' => tab_url('school_head_sf4.php?' . http_build_query(['month' => $monthStart->format('Y-m'), 'school_year' => $schoolYear])),
    ];
}

function school_head_sf4_dashboard_data(PDO $pdo, array $user): array
{
    $monthInput = trim((string)($_GET['month'] ?? date('Y-m')));
    $monthStart = school_head_sf4_parse_month($monthInput) ?: new DateTimeImmutable(date('Y-m-01'));
    $yearStart = (int)$monthStart->format('Y') - ((int)$monthStart->format('n') < 6 ? 1 : 0);
    $schoolYear = trim((string)($_GET['school_year'] ?? ($yearStart . '-' . ($yearStart + 1))));
    if (!preg_match('/\A20\d{2}-20\d{2}\z/', $schoolYear)) $schoolYear = $yearStart . '-' . ($yearStart + 1);
    $identity = school_head_sf4_identity($pdo, $user);
    $schoolId = $identity['school_id'];
    $data = [
        'ready' => school_head_sf4_schema_ready($pdo),
        'school_id' => $schoolId,
        'school_name' => $identity['school_name'],
        'month' => $monthStart->format('Y-m'),
        'school_year' => $schoolYear,
        'classes' => [],
        'source_found' => false,
        'duplicate_groups' => [],
    ];
    if (!$data['ready'] || $schoolId === '') return $data;

    $classQuery = $pdo->prepare("SELECT c.id, c.class_name, c.grade_level, c.section_name, c.school_year, c.teacher_id, u.full_name AS adviser_name
        FROM teacher_classes c JOIN users u ON u.id = c.teacher_id
        WHERE u.role = 'teacher' AND u.status = 'active' AND u.school_id = ? AND c.school_year = ?
        ORDER BY c.grade_level, c.section_name, u.full_name, c.id");
    $classQuery->execute([$schoolId, $schoolYear]);
    $classes = $classQuery->fetchAll(PDO::FETCH_ASSOC);
    foreach ($classes as &$class) {
        $class['attendance'] = ['school_days' => 0, 'male_present_days' => 0, 'female_present_days' => 0, 'other_gender_present_days' => 0];
        $class['sf4'] = null;
    }
    unset($class);

    $rowQuery = $pdo->prepare('SELECT * FROM school_head_sf4_class_months WHERE school_id = ? AND school_year = ? AND report_month = ?');
    $rowQuery->execute([$schoolId, $schoolYear, $monthStart->format('Y-m-01')]);
    $savedRows = [];
    foreach ($rowQuery->fetchAll(PDO::FETCH_ASSOC) as $row) $savedRows[(int)$row['class_id']] = $row;
    $dateEnd = $monthStart->modify('last day of this month')->format('Y-m-d');
    $schoolDayQuery = $pdo->prepare('SELECT class_id, COUNT(*) AS school_days FROM teacher_sf2_days WHERE teacher_id = ? AND class_id = ? AND attendance_date BETWEEN ? AND ? AND is_school_day = 1');
    $attendanceQuery = $pdo->prepare("SELECT
        SUM(CASE WHEN LOWER(COALESCE(u.gender, '')) IN ('male','m') AND m.attendance_code IN ('present','tardy') THEN 1 ELSE 0 END) AS male_present_days,
        SUM(CASE WHEN LOWER(COALESCE(u.gender, '')) IN ('female','f') AND m.attendance_code IN ('present','tardy') THEN 1 ELSE 0 END) AS female_present_days,
        SUM(CASE WHEN LOWER(COALESCE(u.gender, '')) NOT IN ('male','m','female','f') AND m.attendance_code IN ('present','tardy') THEN 1 ELSE 0 END) AS other_gender_present_days
        FROM teacher_sf2_marks m JOIN teacher_sf2_days d ON d.class_id = m.class_id AND d.attendance_date = m.attendance_date
        JOIN users u ON u.id = m.learner_user_id
        WHERE m.teacher_id = ? AND m.class_id = ? AND m.attendance_date BETWEEN ? AND ? AND d.is_school_day = 1");
    $savedSourceCount = 0;
    foreach ($classes as &$class) {
        $classId = (int)$class['id'];
        $schoolDayQuery->execute([(int)$class['teacher_id'], $classId, $monthStart->format('Y-m-01'), $dateEnd]);
        $schoolDays = (int)($schoolDayQuery->fetchColumn() ?: 0);
        $schoolDayQuery->closeCursor();
        $attendanceQuery->execute([(int)$class['teacher_id'], $classId, $monthStart->format('Y-m-01'), $dateEnd]);
        $attendance = $attendanceQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $attendanceQuery->closeCursor();
        $class['attendance'] = [
            'school_days' => $schoolDays,
            'male_present_days' => (int)($attendance['male_present_days'] ?? 0),
            'female_present_days' => (int)($attendance['female_present_days'] ?? 0),
            'other_gender_present_days' => (int)($attendance['other_gender_present_days'] ?? 0),
        ];
        $class['sf4'] = $savedRows[$classId] ?? null;
        if ($schoolDays > 0) $savedSourceCount++;
    }
    unset($class);

    $groupCounts = [];
    foreach ($classes as $class) {
        $key = (string)$class['grade_level'] . "\0" . (string)$class['section_name'];
        $groupCounts[$key] = ($groupCounts[$key] ?? 0) + 1;
    }
    foreach ($classes as $class) {
        $key = (string)$class['grade_level'] . "\0" . (string)$class['section_name'];
        if (($groupCounts[$key] ?? 0) > 1) $data['duplicate_groups'][$key] = true;
    }
    $data['classes'] = $classes;
    $data['source_found'] = $savedSourceCount > 0;
    return $data;
}

function school_head_sf4_value(?array $row, string $field): string
{
    if (!$row || !array_key_exists($field, $row) || $row[$field] === null) return '';
    return (string)(int)$row[$field];
}

function school_head_sf4_total(?array $row, string $period): ?int
{
    $male = school_head_sf4_value($row, $period . '_male');
    $female = school_head_sf4_value($row, $period . '_female');
    return $male === '' || $female === '' ? null : (int)$male + (int)$female;
}
