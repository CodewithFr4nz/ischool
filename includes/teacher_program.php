<?php
declare(strict_types=1);

function teacher_program_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_programs','teacher_program_slots','teacher_program_versions','teacher_program_reviews')");
        return (int)$stmt->fetchColumn() === 4;
    } catch (Throwable) {
        return false;
    }
}

function teacher_program_default_school_year(?DateTimeImmutable $today = null): string
{
    $today ??= new DateTimeImmutable('today');
    $year = (int)$today->format('Y');
    if ((int)$today->format('n') < 6) $year--;
    return $year . '-' . ($year + 1);
}

function teacher_program_day_label(int $day): string
{
    return [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'][$day] ?? 'Unknown day';
}

function teacher_program_fetch(PDO $pdo, int $teacherId, string $schoolYear): ?array
{
    $programQuery = $pdo->prepare('SELECT * FROM teacher_programs WHERE teacher_id = ? AND school_year = ? LIMIT 1');
    $programQuery->execute([$teacherId, $schoolYear]);
    $program = $programQuery->fetch();
    if (!$program) return null;
    $slotQuery = $pdo->prepare('SELECT s.*, sub.subject_name, c.class_name, c.grade_level, c.section_name FROM teacher_program_slots s LEFT JOIN teacher_subjects sub ON sub.id = s.subject_id AND sub.teacher_id = s.teacher_id LEFT JOIN teacher_classes c ON c.id = s.class_id AND c.teacher_id = s.teacher_id WHERE s.program_id = ? AND s.teacher_id = ? ORDER BY s.day_of_week, s.starts_at, s.sort_order, s.id');
    $slotQuery->execute([(int)$program['id'], $teacherId]);
    $program['slots'] = $slotQuery->fetchAll();
    return $program;
}

function teacher_program_normalize_slots(array $posted, int $teacherId, string $schoolYear, PDO $pdo): array
{
    $slots = [];
    $dayValues = $posted['day'] ?? [];
    $startValues = $posted['start'] ?? [];
    $endValues = $posted['end'] ?? [];
    $typeValues = $posted['type'] ?? [];
    $subjectValues = $posted['subject'] ?? [];
    $classValues = $posted['class'] ?? [];
    $activityValues = $posted['activity'] ?? [];
    $roomValues = $posted['room'] ?? [];
    $rowCount = max(count((array)$dayValues), count((array)$startValues), count((array)$endValues), count((array)$typeValues), count((array)$subjectValues), count((array)$classValues), count((array)$activityValues), count((array)$roomValues));
    if ($rowCount > 80) throw new DomainException('A program can contain up to 80 weekly time slots.');
    $classCheck = $pdo->prepare('SELECT id FROM teacher_classes WHERE id = ? AND teacher_id = ? AND school_year = ? LIMIT 1');
    $subjectCheck = $pdo->prepare('SELECT id FROM teacher_subjects WHERE id = ? AND teacher_id = ? LIMIT 1');
    for ($i = 0; $i < $rowCount; $i++) {
        $day = (int)($dayValues[$i] ?? 0);
        $start = trim((string)($startValues[$i] ?? ''));
        $end = trim((string)($endValues[$i] ?? ''));
        $type = trim((string)($typeValues[$i] ?? ''));
        $subjectId = (int)($subjectValues[$i] ?? 0);
        $classId = (int)($classValues[$i] ?? 0);
        $activity = trim((string)($activityValues[$i] ?? ''));
        $room = trim((string)($roomValues[$i] ?? ''));
        if ($day === 0 && $start === '' && $end === '' && $type === '' && $subjectId === 0 && $classId === 0 && $activity === '' && $room === '') continue;
        if ($day < 1 || $day > 7 || !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $start) || !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $end) || $end <= $start) {
            throw new DomainException('Complete each time slot with a valid day, start time, and end time later than the start.');
        }
        if (!in_array($type, ['teaching', 'advisory', 'ancillary', 'preparation'], true)) throw new DomainException('Choose a valid workload type for every time slot.');
        if (mb_strlen($activity) > 180 || mb_strlen($room) > 100) throw new DomainException('Activity names are limited to 180 characters and room names to 100 characters.');
        if ($type === 'teaching') {
            if ($classId < 1 || $subjectId < 1) throw new DomainException('Teaching slots need both a class and a learning area.');
            $classCheck->execute([$classId, $teacherId, $schoolYear]);
            if (!$classCheck->fetchColumn()) throw new DomainException('Choose a class from your roster for this school year.');
            $subjectCheck->execute([$subjectId, $teacherId]);
            if (!$subjectCheck->fetchColumn()) throw new DomainException('Choose a learning area from your own Subject setup.');
        } else {
            if ($subjectId > 0) {
                $subjectCheck->execute([$subjectId, $teacherId]);
                if (!$subjectCheck->fetchColumn()) throw new DomainException('Choose a learning area from your own Subject setup.');
            }
            if ($classId > 0) {
                $classCheck->execute([$classId, $teacherId, $schoolYear]);
                if (!$classCheck->fetchColumn()) throw new DomainException('Choose a class from your roster for this school year.');
            }
            if ($activity === '' && $type !== 'advisory') throw new DomainException('Add an activity or ancillary assignment for each non-teaching slot.');
            if ($type === 'advisory' && $activity === '' && $classId === 0) throw new DomainException('An advisory slot needs a class or an activity description.');
        }
        $slots[] = ['day' => $day, 'start' => $start, 'end' => $end, 'type' => $type, 'subject_id' => $subjectId ?: null, 'class_id' => $classId ?: null, 'activity' => $activity ?: null, 'room' => $room ?: null];
    }
    usort($slots, static fn(array $a, array $b): int => [$a['day'], $a['start']] <=> [$b['day'], $b['start']]);
    $previousByDay = [];
    foreach ($slots as $slot) {
        if (isset($previousByDay[$slot['day']]) && $slot['start'] < $previousByDay[$slot['day']]['end']) {
            throw new DomainException('There are overlapping time slots on ' . teacher_program_day_label($slot['day']) . '. Adjust the weekly schedule before saving.');
        }
        $previousByDay[$slot['day']] = $slot;
    }
    return $slots;
}

function teacher_program_save(PDO $pdo, int $teacherId, array $posted): int
{
    if (!teacher_program_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_program_workflow.sql to enable Teacher’s Program.');
    $schoolYear = trim((string)($posted['school_year'] ?? ''));
    $effectiveDate = trim((string)($posted['effective_date'] ?? ''));
    $designation = trim((string)($posted['designation'] ?? ''));
    if (!preg_match('/\A20\d{2}-20\d{2}\z/', $schoolYear)) throw new DomainException('Enter a school year such as 2026-2027.');
    [$startYear, $endYear] = array_map('intval', explode('-', $schoolYear));
    if ($endYear !== $startYear + 1) throw new DomainException('The school-year end must be the year immediately after its start.');
    if ($effectiveDate !== '' && (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $effectiveDate) || !checkdate((int)substr($effectiveDate, 5, 2), (int)substr($effectiveDate, 8, 2), (int)substr($effectiveDate, 0, 4)))) throw new DomainException('Enter a valid effective date.');
    if (mb_strlen($designation) > 4000) throw new DomainException('Designation and ancillary assignments can contain up to 4,000 characters.');
    $slots = teacher_program_normalize_slots($posted, $teacherId, $schoolYear, $pdo);
    $pdo->beginTransaction();
    try {
        $find = $pdo->prepare('SELECT id, status FROM teacher_programs WHERE teacher_id = ? AND school_year = ? FOR UPDATE');
        $find->execute([$teacherId, $schoolYear]);
        $existing = $find->fetch();
        if ($existing && $existing['status'] === 'submitted') throw new DomainException('This program is awaiting school-head review and is locked until it is returned.');
        if ($existing) {
            $programId = (int)$existing['id'];
            $update = $pdo->prepare("UPDATE teacher_programs SET effective_date = ?, designation = ?, status = 'draft', reviewed_at = NULL, reviewed_by = NULL, review_comment = NULL, submitted_at = NULL WHERE id = ? AND teacher_id = ?");
            $update->execute([$effectiveDate ?: null, $designation ?: null, $programId, $teacherId]);
            $delete = $pdo->prepare('DELETE FROM teacher_program_slots WHERE program_id = ? AND teacher_id = ?');
            $delete->execute([$programId, $teacherId]);
        } else {
            $insert = $pdo->prepare("INSERT INTO teacher_programs (teacher_id, school_year, effective_date, designation, status) VALUES (?, ?, ?, ?, 'draft')");
            $insert->execute([$teacherId, $schoolYear, $effectiveDate ?: null, $designation ?: null]);
            $programId = (int)$pdo->lastInsertId();
        }
        $insertSlot = $pdo->prepare('INSERT INTO teacher_program_slots (program_id, teacher_id, sort_order, day_of_week, starts_at, ends_at, slot_type, subject_id, class_id, activity, room) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($slots as $index => $slot) $insertSlot->execute([$programId, $teacherId, $index, $slot['day'], $slot['start'] . ':00', $slot['end'] . ':00', $slot['type'], $slot['subject_id'], $slot['class_id'], $slot['activity'], $slot['room']]);
        $pdo->commit();
        return $programId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function teacher_program_snapshot(PDO $pdo, int $programId, int $teacherId): array
{
    $yearQuery = $pdo->prepare('SELECT school_year FROM teacher_programs WHERE id = ? AND teacher_id = ? LIMIT 1');
    $yearQuery->execute([$programId, $teacherId]);
    $schoolYear = (string)($yearQuery->fetchColumn() ?: '');
    $program = $schoolYear !== '' ? teacher_program_fetch($pdo, $teacherId, $schoolYear) : null;
    if (!$program || (int)$program['id'] !== $programId) throw new DomainException('The saved teacher program could not be loaded.');
    $schoolProfile = teacher_sf1_school_profile($pdo, $teacherId);
    $teacherQuery = $pdo->prepare('SELECT full_name FROM users WHERE id = ? LIMIT 1');
    $teacherQuery->execute([$teacherId]);
    return ['program' => ['school_year' => $program['school_year'], 'effective_date' => $program['effective_date'], 'designation' => $program['designation']], 'teacher' => ['id' => $teacherId, 'name' => (string)($teacherQuery->fetchColumn() ?: '')], 'school' => $schoolProfile, 'slots' => array_map(static fn(array $slot): array => ['day' => (int)$slot['day_of_week'], 'start' => substr((string)$slot['starts_at'], 0, 5), 'end' => substr((string)$slot['ends_at'], 0, 5), 'type' => $slot['slot_type'], 'subject' => $slot['subject_name'] ?? '', 'grade' => $slot['grade_level'] ?? '', 'section' => $slot['section_name'] ?? '', 'activity' => $slot['activity'] ?? '', 'room' => $slot['room'] ?? ''], $program['slots'])];
}

function teacher_program_submit(PDO $pdo, int $programId, int $teacherId): void
{
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare('SELECT id, status, version_number FROM teacher_programs WHERE id = ? AND teacher_id = ? FOR UPDATE');
        $lock->execute([$programId, $teacherId]);
        $program = $lock->fetch();
        if (!$program) throw new DomainException('The selected program is not yours.');
        if (!in_array($program['status'], ['draft', 'returned'], true)) throw new DomainException('Only a draft or returned program can be submitted.');
        $slotCount = $pdo->prepare('SELECT COUNT(*) FROM teacher_program_slots WHERE program_id = ? AND teacher_id = ?');
        $slotCount->execute([$programId, $teacherId]);
        if ((int)$slotCount->fetchColumn() < 1) throw new DomainException('Add at least one weekly time slot before submitting your program.');
        $version = (int)$program['version_number'] + 1;
        $snapshot = teacher_program_snapshot($pdo, $programId, $teacherId);
        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $saveVersion = $pdo->prepare('INSERT INTO teacher_program_versions (program_id, version_number, snapshot_data, submitted_by) VALUES (?, ?, ?, ?)');
        $saveVersion->execute([$programId, $version, $json, $teacherId]);
        $update = $pdo->prepare("UPDATE teacher_programs SET status = 'submitted', version_number = ?, submitted_at = CURRENT_TIMESTAMP, reviewed_at = NULL, reviewed_by = NULL, review_comment = NULL WHERE id = ?");
        $update->execute([$version, $programId]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function teacher_program_review(PDO $pdo, int $programId, int $reviewerId, string $decision, string $comment): void
{
    if (!in_array($decision, ['approve', 'return'], true) || ($decision === 'return' && $comment === '') || mb_strlen($comment) > 4000) throw new DomainException('Choose approve, or return the program with a note of up to 4,000 characters.');
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare("SELECT id, teacher_id, status, version_number FROM teacher_programs WHERE id = ? AND status = 'submitted' FOR UPDATE");
        $lock->execute([$programId]);
        $program = $lock->fetch();
        if (!$program) throw new DomainException('That teacher program is no longer waiting for review.');
        $status = $decision === 'approve' ? 'approved' : 'returned';
        $update = $pdo->prepare('UPDATE teacher_programs SET status = ?, reviewed_at = CURRENT_TIMESTAMP, reviewed_by = ?, review_comment = ? WHERE id = ?');
        $update->execute([$status, $reviewerId, $comment ?: null, $programId]);
        $log = $pdo->prepare('INSERT INTO teacher_program_reviews (program_id, version_number, reviewer_id, action, comment) VALUES (?, ?, ?, ?, ?)');
        $log->execute([$programId, (int)$program['version_number'], $reviewerId, $status, $comment ?: null]);
        if ($decision === 'approve') {
            $links = $pdo->prepare("INSERT IGNORE INTO teacher_class_subjects (class_id, subject_id, teacher_id) SELECT class_id, subject_id, teacher_id FROM teacher_program_slots WHERE program_id = ? AND teacher_id = ? AND slot_type = 'teaching' AND class_id IS NOT NULL AND subject_id IS NOT NULL");
            $links->execute([$programId, (int)$program['teacher_id']]);
        }
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function teacher_program_load_minutes(array $slots, ?string $type = null): int
{
    $minutes = 0;
    foreach ($slots as $slot) {
        if ($type !== null && (string)$slot['slot_type'] !== $type) continue;
        $start = strtotime('1970-01-01 ' . (string)$slot['starts_at']);
        $end = strtotime('1970-01-01 ' . (string)$slot['ends_at']);
        if ($start !== false && $end !== false && $end > $start) $minutes += (int)(($end - $start) / 60);
    }
    return $minutes;
}
