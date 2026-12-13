<?php
declare(strict_types=1);

require_once __DIR__ . '/teacher_sf1_classes.php';

function teacher_sf2_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $tables = ['teacher_sf2_months', 'teacher_sf2_days', 'teacher_sf2_marks', 'teacher_sf2_attendance_audit'];
    try {
        $check = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
        foreach ($tables as $table) {
            $check->execute([$table]);
            $found = (bool)$check->fetchColumn();
            $check->closeCursor();
            if (!$found) return $ready = false;
        }
        return $ready = true;
    } catch (Throwable) {
        return $ready = false;
    }
}

function teacher_sf2_parse_month(string $value): ?DateTimeImmutable
{
    if (!preg_match('/\A(\d{4})-(\d{2})\z/', $value, $match)) return null;
    $year = (int)$match[1];
    $month = (int)$match[2];
    if (!checkdate($month, 1, $year)) return null;
    return new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), teacher_attendance_timezone());
}

function teacher_sf2_class(PDO $pdo, int $teacherId, int $classId): ?array
{
    if ($classId < 1) return null;
    $query = $pdo->prepare('SELECT id, class_name, grade_level, section_name, school_year FROM teacher_classes WHERE id = ? AND teacher_id = ? LIMIT 1');
    $query->execute([$classId, $teacherId]);
    $class = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($class) ? $class : null;
}

function teacher_sf2_redirect_url(int $classId, string $month, string $day = ''): string
{
    $query = ['report' => 'sf2', 'class_id' => $classId, 'month' => $month];
    if ($day !== '') $query['day'] = $day;
    return tab_url('teacher_attendance.php?' . http_build_query($query));
}

function teacher_sf2_handle_action(PDO $pdo, array $user, string $action, array $post): array
{
    if (($user['role'] ?? '') !== 'teacher') throw new DomainException('Only teachers can update their SF2 preparation copy.');
    if (!teacher_sf2_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_sf2_monthly_attendance.sql after the attendance and class roster migrations first.');
    $teacherId = (int)$user['id'];
    $classId = filter_var($post['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $class = teacher_sf2_class($pdo, $teacherId, $classId);
    if (!$class) throw new DomainException('Choose a class that belongs to your account.');
    $monthInput = trim((string)($post['month'] ?? ''));
    $monthStart = teacher_sf2_parse_month($monthInput);
    if (!$monthStart) throw new DomainException('Choose a valid report month.');
    $month = $monthStart->format('Y-m');

    if ($action === 'attendance_sf2_save_month') {
        $firstFridayRaw = trim((string)($post['first_friday_enrollment_count'] ?? ''));
        $registeredRaw = trim((string)($post['registered_end_of_month'] ?? ''));
        $lateCount = filter_var($post['late_enrollment_count'] ?? '0', FILTER_VALIDATE_INT);
        $schoolYear = trim((string)($post['school_year'] ?? $class['school_year'] ?? ''));
        $firstFriday = $firstFridayRaw === '' ? null : filter_var($firstFridayRaw, FILTER_VALIDATE_INT);
        $registered = $registeredRaw === '' ? null : filter_var($registeredRaw, FILTER_VALIDATE_INT);
        $validCount = static fn($value): bool => $value === null || ($value !== false && $value >= 0 && $value <= 10000);
        if (!$validCount($firstFriday) || !$validCount($registered) || $lateCount === false || $lateCount < 0 || $lateCount > 10000) {
            throw new DomainException('Enter enrollment counts as whole numbers from 0 to 10,000.');
        }
        if ($schoolYear === '') $schoolYear = $monthStart->format('Y') . '-' . ((int)$monthStart->format('Y') + 1);
        if (!preg_match('/\A\d{4}(?:-\d{4})?\z/', $schoolYear) || mb_strlen($schoolYear) > 9) throw new DomainException('Enter a valid school year, such as 2026-2027.');
        $save = $pdo->prepare('INSERT INTO teacher_sf2_months (teacher_id, class_id, report_month, school_year, first_friday_enrollment_count, late_enrollment_count, registered_end_of_month) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE school_year = VALUES(school_year), first_friday_enrollment_count = VALUES(first_friday_enrollment_count), late_enrollment_count = VALUES(late_enrollment_count), registered_end_of_month = VALUES(registered_end_of_month), updated_at = CURRENT_TIMESTAMP');
        $save->execute([$teacherId, $classId, $monthStart->format('Y-m-01'), $schoolYear, $firstFriday, $lateCount, $registered]);
        return ['message' => 'Monthly SF2 preparation details saved.', 'redirect' => teacher_sf2_redirect_url($classId, $month)];
    }

    if ($action === 'attendance_sf2_save_day') {
        $date = trim((string)($post['attendance_date'] ?? ''));
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date, teacher_attendance_timezone());
        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date || $parsedDate->format('Y-m') !== $month) throw new DomainException('Choose a date inside the selected report month.');
        $isSchoolDay = (string)($post['is_school_day'] ?? '') === '1';
        $dayNote = trim((string)($post['day_note'] ?? ''));
        if (mb_strlen($dayNote) > 255) throw new DomainException('Keep the school-day note under 255 characters.');

        $rosterQuery = $pdo->prepare("SELECT cl.learner_user_id, u.full_name FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND u.role = 'learner' AND (cl.is_active = 1 OR EXISTS (SELECT 1 FROM teacher_sf2_marks m WHERE m.class_id = cl.class_id AND m.learner_user_id = cl.learner_user_id AND m.attendance_date BETWEEN ? AND ?)) ORDER BY u.full_name");
        $rosterQuery->execute([$classId, $monthStart->format('Y-m-01'), $monthStart->modify('last day of this month')->format('Y-m-d')]);
        $roster = $rosterQuery->fetchAll(PDO::FETCH_ASSOC);
        if (!$roster) throw new DomainException('This class has no learners in its roster. Add learners before recording monthly attendance.');

        $marksInput = is_array($post['marks'] ?? null) ? $post['marks'] : [];
        $remarksInput = is_array($post['learner_remark'] ?? null) ? $post['learner_remark'] : [];
        $allowedCodes = ['present', 'absent', 'tardy', 'unrecorded'];
        $normalized = [];
        if ($isSchoolDay) {
            foreach ($roster as $learner) {
                $learnerId = (int)$learner['learner_user_id'];
                $code = (string)($marksInput[$learnerId] ?? 'unrecorded');
                $remark = trim((string)($remarksInput[$learnerId] ?? ''));
                if (!in_array($code, $allowedCodes, true) || mb_strlen($remark) > 500) throw new DomainException('Review each learner’s attendance code and keep remarks under 500 characters.');
                $normalized[$learnerId] = ['code' => $code, 'remark' => $remark];
            }
        }

        $changeReason = trim((string)($post['change_reason'] ?? ''));
        if (mb_strlen($changeReason) > 500) throw new DomainException('Keep the change reason under 500 characters.');
        $now = teacher_attendance_now_sql();
        $pdo->beginTransaction();
        try {
            $daySave = $pdo->prepare('INSERT INTO teacher_sf2_days (teacher_id, class_id, attendance_date, is_school_day, day_note, recorded_by) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE is_school_day = VALUES(is_school_day), day_note = VALUES(day_note), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
            $daySave->execute([$teacherId, $classId, $date, $isSchoolDay ? 1 : 0, $dayNote !== '' ? $dayNote : null, $teacherId]);

            if ($isSchoolDay) {
                $currentQuery = $pdo->prepare('SELECT attendance_code FROM teacher_sf2_marks WHERE class_id = ? AND attendance_date = ? AND learner_user_id = ? LIMIT 1');
                $markSave = $pdo->prepare('INSERT INTO teacher_sf2_marks (teacher_id, class_id, attendance_date, learner_user_id, attendance_code, learner_remark, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE attendance_code = VALUES(attendance_code), learner_remark = VALUES(learner_remark), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                $auditSave = $pdo->prepare('INSERT INTO teacher_sf2_attendance_audit (class_id, attendance_date, learner_user_id, previous_code, new_code, change_reason, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                foreach ($normalized as $learnerId => $entry) {
                    $currentQuery->execute([$classId, $date, $learnerId]);
                    $previous = $currentQuery->fetchColumn();
                    $currentQuery->closeCursor();
                    if ($previous !== false && (string)$previous !== $entry['code'] && $changeReason === '') {
                        throw new DomainException('Add a brief reason when changing a previously saved learner mark.');
                    }
                    $markSave->execute([$teacherId, $classId, $date, $learnerId, $entry['code'], $entry['remark'] !== '' ? $entry['remark'] : null, $teacherId]);
                    if ($previous === false || (string)$previous !== $entry['code']) {
                        $auditSave->execute([$classId, $date, $learnerId, $previous === false ? null : (string)$previous, $entry['code'], $changeReason !== '' ? $changeReason : 'Initial daily entry', $teacherId, $now]);
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        return ['message' => $isSchoolDay ? 'Daily attendance saved to the monthly preparation copy.' : 'Date marked as a non-school day. Existing marks were retained for history but are excluded from monthly totals.', 'redirect' => teacher_sf2_redirect_url($classId, $month, $date)];
    }

    throw new DomainException('Choose an available SF2 preparation action.');
}

function teacher_sf2_data(PDO $pdo, array $user): array
{
    $teacherId = (int)$user['id'];
    $schemaReady = teacher_sf2_schema_ready($pdo);
    $classesQuery = $pdo->prepare('SELECT id, class_name, grade_level, section_name, school_year FROM teacher_classes WHERE teacher_id = ? ORDER BY school_year DESC, grade_level, section_name, class_name');
    $classesQuery->execute([$teacherId]);
    $classes = $classesQuery->fetchAll(PDO::FETCH_ASSOC);
    $monthInput = trim((string)($_GET['month'] ?? teacher_attendance_now()->format('Y-m')));
    $monthStart = teacher_sf2_parse_month($monthInput) ?: teacher_attendance_now()->modify('first day of this month')->setTime(0, 0);
    $month = $monthStart->format('Y-m');
    $classId = filter_var($_GET['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $class = null;
    foreach ($classes as $candidate) if ((int)$candidate['id'] === $classId) { $class = $candidate; break; }
    if (!$class && $classes) { $class = $classes[0]; $classId = (int)$class['id']; }
    $daysInMonth = (int)$monthStart->format('t');
    $dates = [];
    for ($dayNumber = 1; $dayNumber <= $daysInMonth; $dayNumber++) {
        $date = $monthStart->setDate((int)$monthStart->format('Y'), (int)$monthStart->format('m'), $dayNumber);
        $dates[] = ['date' => $date->format('Y-m-d'), 'number' => $dayNumber, 'weekday' => $date->format('D')];
    }
    $selectedDate = trim((string)($_GET['day'] ?? $monthStart->format('Y-m-01')));
    $selectedParsed = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedDate, teacher_attendance_timezone());
    if (!$selectedParsed || $selectedParsed->format('Y-m') !== $month) $selectedDate = $monthStart->format('Y-m-01');
    $result = [
        'ready' => $schemaReady, 'classes' => $classes, 'class' => $class, 'class_id' => $classId,
        'month' => $month, 'month_start' => $monthStart, 'days' => $dates, 'selected_date' => $selectedDate,
        'school_profile' => ['school_id' => '', 'school_name' => '', 'district' => '', 'division' => '', 'region' => ''],
        'month_record' => null, 'day_map' => [], 'marks' => [], 'roster' => [], 'day_summary' => [],
        'learner_summary' => [], 'school_day_count' => 0, 'unrecorded_count' => 0,
        'average_daily_attendance' => null, 'attendance_percentage' => null, 'enrollment_percentage' => null,
        'is_complete' => false, 'selected_day_is_school_day' => false, 'selected_day_note' => '', 'selected_day_marks' => [],
    ];
    if (!$class) return $result;
    $result['school_profile'] = teacher_sf1_school_profile($pdo, $teacherId);
    if (!$schemaReady) return $result;

    $monthRecordQuery = $pdo->prepare('SELECT * FROM teacher_sf2_months WHERE teacher_id = ? AND class_id = ? AND report_month = ? LIMIT 1');
    $monthRecordQuery->execute([$teacherId, $classId, $monthStart->format('Y-m-01')]);
    $result['month_record'] = $monthRecordQuery->fetch(PDO::FETCH_ASSOC) ?: null;

    $lastDate = $monthStart->modify('last day of this month')->format('Y-m-d');
    $daysQuery = $pdo->prepare('SELECT attendance_date, is_school_day, day_note FROM teacher_sf2_days WHERE teacher_id = ? AND class_id = ? AND attendance_date BETWEEN ? AND ? ORDER BY attendance_date');
    $daysQuery->execute([$teacherId, $classId, $monthStart->format('Y-m-01'), $lastDate]);
    foreach ($daysQuery->fetchAll(PDO::FETCH_ASSOC) as $dayRow) {
        $dayDate = (string)$dayRow['attendance_date'];
        $result['day_map'][$dayDate] = $dayRow;
        if ((int)$dayRow['is_school_day'] === 1) $result['school_day_count']++;
        if ($dayDate === $selectedDate) {
            $result['selected_day_is_school_day'] = (int)$dayRow['is_school_day'] === 1;
            $result['selected_day_note'] = (string)($dayRow['day_note'] ?? '');
        }
    }

    $rosterQuery = $pdo->prepare("SELECT cl.learner_user_id, u.full_name, lp.learner_reference FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE cl.class_id = ? AND u.role = 'learner' AND (cl.is_active = 1 OR EXISTS (SELECT 1 FROM teacher_sf2_marks m WHERE m.class_id = cl.class_id AND m.learner_user_id = cl.learner_user_id AND m.attendance_date BETWEEN ? AND ?)) ORDER BY u.full_name");
    $rosterQuery->execute([$classId, $monthStart->format('Y-m-01'), $lastDate]);
    $result['roster'] = $rosterQuery->fetchAll(PDO::FETCH_ASSOC);
    foreach ($result['roster'] as $learner) {
        $learnerId = (int)$learner['learner_user_id'];
        $result['learner_summary'][$learnerId] = ['present' => 0, 'absent' => 0, 'tardy' => 0, 'unrecorded' => 0, 'remarks' => []];
    }

    $marksQuery = $pdo->prepare('SELECT attendance_date, learner_user_id, attendance_code, learner_remark FROM teacher_sf2_marks WHERE teacher_id = ? AND class_id = ? AND attendance_date BETWEEN ? AND ? ORDER BY attendance_date, learner_user_id');
    $marksQuery->execute([$teacherId, $classId, $monthStart->format('Y-m-01'), $lastDate]);
    foreach ($marksQuery->fetchAll(PDO::FETCH_ASSOC) as $mark) {
        $date = (string)$mark['attendance_date'];
        $learnerId = (int)$mark['learner_user_id'];
        $result['marks'][$date][$learnerId] = $mark;
        if (!isset($result['learner_summary'][$learnerId])) $result['learner_summary'][$learnerId] = ['present' => 0, 'absent' => 0, 'tardy' => 0, 'unrecorded' => 0, 'remarks' => []];
        if ((int)($result['day_map'][$date]['is_school_day'] ?? 0) !== 1) continue;
        $code = (string)$mark['attendance_code'];
        if (!isset($result['learner_summary'][$learnerId][$code])) $code = 'unrecorded';
        if ($code !== 'unrecorded') $result['learner_summary'][$learnerId][$code]++;
        if (trim((string)($mark['learner_remark'] ?? '')) !== '') $result['learner_summary'][$learnerId]['remarks'][] = trim((string)$mark['learner_remark']);
    }
    foreach ($result['roster'] as $learner) {
        $learnerId = (int)$learner['learner_user_id'];
        foreach ($dates as $date) {
            if ((int)($result['day_map'][$date['date']]['is_school_day'] ?? 0) !== 1) continue;
            $code = (string)($result['marks'][$date['date']][$learnerId]['attendance_code'] ?? 'unrecorded');
            if (!isset($result['learner_summary'][$learnerId][$code])) $code = 'unrecorded';
            if ($code === 'unrecorded') {
                $result['unrecorded_count']++;
                $result['learner_summary'][$learnerId]['unrecorded']++;
            }
        }
    }
    $result['day_summary'] = [];
    $totalAttendance = 0;
    foreach ($dates as $date) {
        $dayDate = $date['date'];
        if ((int)($result['day_map'][$dayDate]['is_school_day'] ?? 0) !== 1) continue;
        $counts = ['present' => 0, 'absent' => 0, 'tardy' => 0, 'unrecorded' => 0];
        foreach ($result['roster'] as $learner) {
            $code = (string)($result['marks'][$dayDate][(int)$learner['learner_user_id']]['attendance_code'] ?? 'unrecorded');
            if (!isset($counts[$code])) $code = 'unrecorded';
            $counts[$code]++;
        }
        $counts['date'] = $dayDate;
        $result['day_summary'][$dayDate] = $counts;
        $totalAttendance += $counts['present'] + $counts['tardy'];
    }
    if ($result['school_day_count'] > 0) $result['average_daily_attendance'] = round($totalAttendance / $result['school_day_count'], 2);
    $record = $result['month_record'] ?? [];
    $firstFridayCount = $record['first_friday_enrollment_count'] ?? null;
    $registeredCount = $record['registered_end_of_month'] ?? null;
    if ($firstFridayCount !== null && (int)$firstFridayCount > 0 && $registeredCount !== null) $result['enrollment_percentage'] = round(((int)$registeredCount / (int)$firstFridayCount) * 100, 1);
    if ($registeredCount !== null && (int)$registeredCount > 0 && $result['average_daily_attendance'] !== null) $result['attendance_percentage'] = round(($result['average_daily_attendance'] / (int)$registeredCount) * 100, 1);
    $result['is_complete'] = $result['school_day_count'] > 0 && $result['unrecorded_count'] === 0
        && $firstFridayCount !== null && $registeredCount !== null;
    $result['selected_day_marks'] = $result['marks'][$selectedDate] ?? [];
    return $result;
}
