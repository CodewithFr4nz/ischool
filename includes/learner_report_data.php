<?php
declare(strict_types=1);

require_once __DIR__ . '/qr_attendance.php';

function learner_report_data(PDO $pdo, int $learnerId): array
{
    $learnerQuery = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'learner'");
    $learnerQuery->execute([$learnerId]);
    $learnerIds = array_map('intval', $learnerQuery->fetchAll(PDO::FETCH_COLUMN));

    $data = [
        'attendance_rows' => [],
        'attendance_total' => 0,
        'attendance_pct' => null,
        'gate_arrival_rows' => [],
        'class_attendance_rows' => [],
        'legacy_attendance_rows' => [],
        'today_gate_arrival' => null,
        'today_class_summary' => ['total' => 0, 'recorded' => 0, 'late' => 0],
        'score_rows' => [],
        'average' => null,
        'grade_rows' => [],
    ];
    if (!$learnerIds) return $data;

    $marks = implode(',', array_fill(0, count($learnerIds), '?'));

    $hasSessionAttendance = false;
    try {
        $sessionColumnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'session_id'");
        $sessionColumnCheck->execute();
        $hasSessionAttendance = (int)$sessionColumnCheck->fetchColumn() === 1;
    } catch (Throwable) { $hasSessionAttendance = false; }
    $attendanceSql = $hasSessionAttendance
        ? "SELECT a.*, u.full_name, s.session_name, s.starts_at, c.class_name, sub.subject_name FROM attendance a JOIN users u ON u.id = a.learner_user_id LEFT JOIN teacher_attendance_sessions s ON s.id = a.session_id LEFT JOIN teacher_classes c ON c.id = s.class_id LEFT JOIN teacher_subjects sub ON sub.id = s.subject_id WHERE a.learner_user_id IN ($marks) ORDER BY attendance_date DESC, a.id DESC LIMIT 40"
        : "SELECT a.*, u.full_name, NULL AS session_name, NULL AS starts_at, NULL AS class_name, NULL AS subject_name FROM attendance a JOIN users u ON u.id = a.learner_user_id WHERE a.learner_user_id IN ($marks) ORDER BY attendance_date DESC, a.id DESC LIMIT 40";
    $attendanceQuery = $pdo->prepare($attendanceSql);
    $attendanceQuery->execute($learnerIds);
    $data['attendance_rows'] = $attendanceQuery->fetchAll(PDO::FETCH_ASSOC);
    foreach ($data['attendance_rows'] as $attendanceRow) {
        if (!empty($attendanceRow['session_id'])) $data['class_attendance_rows'][] = $attendanceRow;
        else $data['legacy_attendance_rows'][] = $attendanceRow;
    }
    if (qr_attendance_schema_ready($pdo)) {
        $today = teacher_attendance_now()->format('Y-m-d');
        $gateQuery = $pdo->prepare(qr_attendance_visit_schema_ready($pdo)
            ? 'SELECT id, attendance_date, scanned_at, checked_out_at, visit_state, source, checkout_source FROM gate_attendance_events WHERE learner_user_id = ? ORDER BY attendance_date DESC, scanned_at DESC, id DESC LIMIT 40'
            : "SELECT id, attendance_date, scanned_at, NULL AS checked_out_at, 'legacy' AS visit_state, source, NULL AS checkout_source FROM gate_attendance_events WHERE learner_user_id = ? ORDER BY attendance_date DESC, scanned_at DESC, id DESC LIMIT 40");
        $gateQuery->execute([$learnerId]);
        $data['gate_arrival_rows'] = $gateQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($data['gate_arrival_rows'] as $arrival) if ($arrival['attendance_date'] === $today) { $data['today_gate_arrival'] = $arrival; break; }
        $todayClassQuery = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(a.id) AS recorded, SUM(a.status = \'late\') AS late FROM teacher_attendance_session_learners sl JOIN teacher_attendance_sessions s ON s.id = sl.session_id LEFT JOIN attendance a ON a.session_id = s.id AND a.learner_user_id = sl.learner_user_id WHERE sl.learner_user_id = ? AND s.session_date = ?');
        $todayClassQuery->execute([$learnerId, $today]);
        $todayClasses = $todayClassQuery->fetch(PDO::FETCH_ASSOC) ?: [];
        $data['today_class_summary'] = ['total' => (int)($todayClasses['total'] ?? 0), 'recorded' => (int)($todayClasses['recorded'] ?? 0), 'late' => (int)($todayClasses['late'] ?? 0)];
    }

    $scoreQuery = $pdo->prepare("SELECT s.score, s.updated_at, a.title, a.assessment_type, a.total_points, a.due_date, lp.subject, u.full_name FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id JOIN lesson_plans lp ON lp.id = a.lesson_plan_id JOIN users u ON u.id = s.learner_user_id WHERE s.learner_user_id IN ($marks) UNION ALL SELECT r.score, r.updated_at, i.title, t.type_name AS assessment_type, i.total_points, i.activity_date AS due_date, subjects.subject_name AS subject, u.full_name FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id JOIN teacher_score_types t ON t.id = i.score_type_id JOIN teacher_subjects subjects ON subjects.id = i.subject_id JOIN users u ON u.id = r.learner_user_id WHERE r.learner_user_id IN ($marks) ORDER BY updated_at DESC LIMIT 20");
    $scoreQuery->execute(array_merge($learnerIds, $learnerIds));
    $data['score_rows'] = $scoreQuery->fetchAll(PDO::FETCH_ASSOC);

    $gradeQuery = $pdo->prepare("SELECT g.*, u.full_name FROM academic_grades g JOIN users u ON u.id = g.learner_user_id WHERE g.learner_user_id IN ($marks) ORDER BY g.school_year DESC, g.term DESC, g.subject LIMIT 20");
    $gradeQuery->execute($learnerIds);
    $data['grade_rows'] = $gradeQuery->fetchAll(PDO::FETCH_ASSOC);

    $attendanceTotalsQuery = $pdo->prepare("SELECT COUNT(*) AS total, SUM(status IN ('present','late')) AS attended FROM attendance WHERE learner_user_id IN ($marks)");
    $attendanceTotalsQuery->execute($learnerIds);
    $attendanceTotals = $attendanceTotalsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
    $data['attendance_total'] = (int)($attendanceTotals['total'] ?? 0);
    if ($data['attendance_total'] > 0) {
        $data['attendance_pct'] = (int)round(((int)($attendanceTotals['attended'] ?? 0) / $data['attendance_total']) * 100);
    }

    $averageQuery = $pdo->prepare("SELECT AVG(percent_score) FROM (SELECT s.score / a.total_points * 100 AS percent_score FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id WHERE s.learner_user_id IN ($marks) UNION ALL SELECT r.score / i.total_points * 100 AS percent_score FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id WHERE r.learner_user_id IN ($marks)) learner_scores");
    $averageQuery->execute(array_merge($learnerIds, $learnerIds));
    $average = $averageQuery->fetchColumn();
    if ($average !== null && $average !== false) $data['average'] = (float)$average;

    return $data;
}
