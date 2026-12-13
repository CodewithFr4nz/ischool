<?php
declare(strict_types=1);

require_once __DIR__ . '/learner_streaks.php';

function learner_assessment_delivery_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $tableCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_lesson_presentations','assessment_class_targets','learner_assessment_attempts','learner_assessment_answers','teacher_classes','teacher_class_learners')");
        $tableCheck->execute();
        if ((int)$tableCheck->fetchColumn() !== 6) return $ready = false;
        $columnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND ((table_name = 'assessments' AND column_name = 'assessment_status') OR (table_name = 'assessment_items' AND column_name IN ('question_type','choices_json','answer_key')) OR (table_name = 'teacher_classes' AND column_name IN ('teacher_id','grade_level')) OR (table_name = 'teacher_class_learners' AND column_name IN ('class_id','learner_user_id','is_active')))");
        $columnCheck->execute();
        $ready = (int)$columnCheck->fetchColumn() === 9;
        return $ready;
    } catch (Throwable) {
        return $ready = false;
    }
}

function teacher_assessment_delivery_classes(PDO $pdo, int $teacherId): array
{
    if ($teacherId < 1 || !learner_assessment_delivery_schema_ready($pdo)) return [];
    $query = $pdo->prepare('SELECT c.id, c.class_name, c.grade_level, c.section_name, c.school_year,
        (SELECT COUNT(*) FROM teacher_class_learners cl
            JOIN users u ON u.id = cl.learner_user_id
            WHERE cl.class_id = c.id AND cl.is_active = 1 AND u.role = \'learner\' AND u.status = \'active\') AS learner_count
        FROM teacher_classes c
        WHERE c.teacher_id = ?
        ORDER BY c.school_year DESC, c.grade_level, c.section_name');
    $query->execute([$teacherId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function teacher_assessment_target_class_ids(PDO $pdo, int $assessmentId, int $teacherId): array
{
    if ($assessmentId < 1 || $teacherId < 1 || !learner_assessment_delivery_schema_ready($pdo)) return [];
    $query = $pdo->prepare('SELECT class_id FROM assessment_class_targets WHERE assessment_id = ? AND teacher_id = ? ORDER BY class_id');
    $query->execute([$assessmentId, $teacherId]);
    return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
}

function teacher_lesson_presentation_exists(PDO $pdo, int $lessonPlanId, int $teacherId): bool
{
    if ($lessonPlanId < 1 || $teacherId < 1 || !learner_assessment_delivery_schema_ready($pdo)) return false;
    $query = $pdo->prepare('SELECT 1 FROM teacher_lesson_presentations WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
    $query->execute([$lessonPlanId, $teacherId]);
    return (bool)$query->fetchColumn();
}

function teacher_assessment_delivery_save_targets(PDO $pdo, int $assessmentId, int $teacherId, int $lessonPlanId, array $rawClassIds): void
{
    if (!learner_assessment_delivery_schema_ready($pdo)) {
        if ($rawClassIds) throw new DomainException('Apply database/migrate_learner_assessment_delivery.sql before assigning assessments to learners.');
        return;
    }
    $classIds = [];
    foreach ($rawClassIds as $rawId) {
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) throw new DomainException('One or more selected classes are invalid.');
        $classIds[(int)$id] = (int)$id;
    }
    if (count($classIds) > 30) throw new DomainException('An assessment can be assigned to at most 30 classes.');
    if (!$classIds) {
        $pdo->prepare('DELETE FROM assessment_class_targets WHERE assessment_id = ? AND teacher_id = ?')->execute([$assessmentId, $teacherId]);
        return;
    }
    $lesson = $pdo->prepare("SELECT grade_level FROM lesson_plans WHERE id = ? AND teacher_id = ? AND workflow_status = 'approved' LIMIT 1");
    $lesson->execute([$lessonPlanId, $teacherId]);
    $grade = $lesson->fetchColumn();
    if ($grade === false) throw new DomainException('Learner delivery requires a lesson plan approved by the school head.');
    if (!teacher_lesson_presentation_exists($pdo, $lessonPlanId, $teacherId)) throw new DomainException('Save the generated PowerPoint from the approved lesson plan before assigning this assessment to learners.');
    $matchingCheck = $pdo->prepare("SELECT COUNT(*) FROM assessment_items WHERE assessment_id = ? AND question_type = 'matching'");
    $matchingCheck->execute([$assessmentId]);
    if ((int)$matchingCheck->fetchColumn() > 0) throw new DomainException('Online delivery does not support matching questions yet. Replace them with short-answer questions before assigning this assessment.');
    $marks = implode(',', array_fill(0, count($classIds), '?'));
    $classCheck = $pdo->prepare("SELECT id FROM teacher_classes WHERE teacher_id = ? AND grade_level = ? AND id IN ($marks)");
    $classCheck->execute([$teacherId, (string)$grade, ...array_values($classIds)]);
    $validIds = array_map('intval', $classCheck->fetchAll(PDO::FETCH_COLUMN));
    if (count($validIds) !== count($classIds)) throw new DomainException('Choose classes owned by your account that match the approved lesson grade.');
    $pdo->prepare('DELETE FROM assessment_class_targets WHERE assessment_id = ? AND teacher_id = ?')->execute([$assessmentId, $teacherId]);
    $insert = $pdo->prepare('INSERT INTO assessment_class_targets (assessment_id, teacher_id, class_id) VALUES (?, ?, ?)');
    foreach ($validIds as $classId) $insert->execute([$assessmentId, $teacherId, $classId]);
}

function learner_assessment_assignment(PDO $pdo, int $learnerId, int $assessmentId): ?array
{
    if ($learnerId < 1 || $assessmentId < 1 || !learner_assessment_delivery_schema_ready($pdo)) return null;
    $query = $pdo->prepare("SELECT a.id, a.teacher_id, a.lesson_plan_id, a.title, a.description, a.total_points, a.passing_score, a.due_date,
            a.assessment_type, a.assessment_phase, lp.subject, lp.grade_level, lp.topic, u.full_name teacher_name,
            p.original_filename presentation_filename, p.file_size presentation_size,
            att.id attempt_id, att.attempt_status, att.auto_score, att.submitted_at, att.updated_at attempt_updated_at,
            scored.score recorded_score, scored.remarks score_remarks,
            c.class_name, c.grade_level class_grade, c.section_name, c.school_year
        FROM assessments a
        JOIN lesson_plans lp ON lp.id = a.lesson_plan_id
        JOIN users u ON u.id = a.teacher_id
        JOIN assessment_class_targets target ON target.assessment_id = a.id AND target.teacher_id = a.teacher_id
        JOIN teacher_classes c ON c.id = target.class_id AND c.teacher_id = a.teacher_id
        JOIN teacher_class_learners roster ON roster.class_id = c.id AND roster.learner_user_id = ? AND roster.is_active = 1
        JOIN users learner ON learner.id = roster.learner_user_id AND learner.role = 'learner' AND learner.status = 'active'
        LEFT JOIN teacher_lesson_presentations p ON p.lesson_plan_id = lp.id AND p.teacher_id = a.teacher_id
        LEFT JOIN learner_assessment_attempts att ON att.assessment_id = a.id AND att.learner_user_id = learner.id
        LEFT JOIN assessment_scores scored ON scored.assessment_id = a.id AND scored.learner_user_id = learner.id
        WHERE a.id = ? AND a.assessment_status = 'published' AND lp.workflow_status = 'approved' AND p.lesson_plan_id IS NOT NULL
          AND NOT EXISTS (SELECT 1 FROM assessment_items unsupported WHERE unsupported.assessment_id = a.id AND unsupported.question_type = 'matching')
        LIMIT 1");
    $query->execute([$learnerId, $assessmentId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function learner_assessment_list(PDO $pdo, int $learnerId): array
{
    if ($learnerId < 1 || !learner_assessment_delivery_schema_ready($pdo)) return [];
    $query = $pdo->prepare("SELECT a.id, a.title, a.assessment_type, a.assessment_phase, a.due_date, a.total_points,
            lp.subject, lp.topic, lp.grade_level, u.full_name teacher_name,
            (SELECT GROUP_CONCAT(DISTINCT class_row.class_name ORDER BY class_row.class_name SEPARATOR ', ')
                FROM assessment_class_targets target_row JOIN teacher_classes class_row ON class_row.id = target_row.class_id
                JOIN teacher_class_learners roster_row ON roster_row.class_id = class_row.id AND roster_row.learner_user_id = ? AND roster_row.is_active = 1
                WHERE target_row.assessment_id = a.id AND target_row.teacher_id = a.teacher_id) class_name,
            att.attempt_status, att.auto_score, att.submitted_at, scored.score recorded_score
        FROM assessments a
        JOIN lesson_plans lp ON lp.id = a.lesson_plan_id
        JOIN users u ON u.id = a.teacher_id
        JOIN teacher_lesson_presentations p ON p.lesson_plan_id = lp.id AND p.teacher_id = a.teacher_id
        LEFT JOIN learner_assessment_attempts att ON att.assessment_id = a.id AND att.learner_user_id = ?
        LEFT JOIN assessment_scores scored ON scored.assessment_id = a.id AND scored.learner_user_id = ?
        WHERE a.assessment_status = 'published' AND lp.workflow_status = 'approved'
          AND NOT EXISTS (SELECT 1 FROM assessment_items unsupported WHERE unsupported.assessment_id = a.id AND unsupported.question_type = 'matching')
          AND EXISTS (SELECT 1 FROM assessment_class_targets target_row JOIN teacher_classes class_row ON class_row.id = target_row.class_id AND class_row.teacher_id = target_row.teacher_id
              JOIN teacher_class_learners roster_row ON roster_row.class_id = class_row.id AND roster_row.learner_user_id = ? AND roster_row.is_active = 1
              JOIN users learner_row ON learner_row.id = roster_row.learner_user_id AND learner_row.role = 'learner' AND learner_row.status = 'active'
              WHERE target_row.assessment_id = a.id AND target_row.teacher_id = a.teacher_id)
        ORDER BY a.due_date IS NULL, a.due_date, a.created_at DESC");
    $query->execute([$learnerId, $learnerId, $learnerId, $learnerId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function learner_assessment_items(PDO $pdo, int $assessmentId): array
{
    $query = $pdo->prepare("SELECT id, item_order, prompt, points, question_type, CASE WHEN question_type = 'matching' THEN NULL ELSE choices_json END choices_json FROM assessment_items WHERE assessment_id = ? ORDER BY item_order, id");
    $query->execute([$assessmentId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function learner_assessment_answers(PDO $pdo, int $attemptId): array
{
    if ($attemptId < 1) return [];
    $query = $pdo->prepare('SELECT item_id, response_text FROM learner_assessment_answers WHERE attempt_id = ?');
    $query->execute([$attemptId]);
    $answers = [];
    foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $answer) $answers[(int)$answer['item_id']] = (string)$answer['response_text'];
    return $answers;
}

function learner_assessment_save_answers(PDO $pdo, array $assessment, int $learnerId, array $rawAnswers, bool $submit): array
{
    if (($assessment['attempt_status'] ?? '') === 'submitted') throw new DomainException('This assessment has already been submitted.');
    $assessmentId = (int)$assessment['id'];
    $items = learner_assessment_items($pdo, $assessmentId);
    $allowedItems = [];
    foreach ($items as $item) $allowedItems[(int)$item['id']] = $item;
    if (count($rawAnswers) > count($allowedItems)) throw new DomainException('The answer draft contains unexpected questions. Refresh the page and try again.');
    $answers = [];
    foreach ($rawAnswers as $rawId => $rawResponse) {
        $itemId = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($itemId === false || !isset($allowedItems[(int)$itemId]) || !is_scalar($rawResponse)) throw new DomainException('One or more answers are invalid. Refresh the page and try again.');
        $response = trim((string)$rawResponse);
        if (mb_strlen($response, 'UTF-8') > 20000) throw new DomainException('An answer is too long to save.');
        if ($submit && $response === '') throw new DomainException('Answer every question before submitting.');
        if ($submit && in_array((string)$allowedItems[(int)$itemId]['question_type'], ['multiple_choice','true_false'], true)) {
            $choices = json_decode((string)($allowedItems[(int)$itemId]['choices_json'] ?? ''), true);
            if ((string)$allowedItems[(int)$itemId]['question_type'] === 'multiple_choice' && (!is_array($choices) || !in_array($response, $choices, true))) throw new DomainException('Choose one of the listed options for each multiple-choice question.');
            if ((string)$allowedItems[(int)$itemId]['question_type'] === 'true_false' && !in_array($response, ['True','False'], true)) throw new DomainException('Choose True or False for each true/false question.');
        }
        $answers[(int)$itemId] = $response;
    }
    if ($submit && count($answers) !== count($allowedItems)) throw new DomainException('Answer every question before submitting.');
    $hasAnsweredQuestion = false;
    foreach ($answers as $response) {
        if (trim((string)$response) !== '') {
            $hasAnsweredQuestion = true;
            break;
        }
    }
    $autoScore = null;
    if ($submit) {
        $autoScore = 0.0;
        $fullyAutoGradable = true;
        $keys = $pdo->prepare('SELECT id, question_type, points, answer_key FROM assessment_items WHERE assessment_id = ? ORDER BY item_order, id');
        $keys->execute([$assessmentId]);
        foreach ($keys->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $type = (string)$item['question_type'];
            if (!in_array($type, ['multiple_choice','true_false'], true)) { $fullyAutoGradable = false; continue; }
            $answer = $answers[(int)$item['id']] ?? '';
            $key = trim((string)($item['answer_key'] ?? ''));
            if (($type === 'true_false' && strcasecmp($answer, $key) === 0) || ($type === 'multiple_choice' && $answer === $key)) $autoScore += (float)$item['points'];
        }
        if (!$fullyAutoGradable) $autoScore = null;
    }
    $pdo->beginTransaction();
    try {
        $attempt = $pdo->prepare("INSERT INTO learner_assessment_attempts (assessment_id, learner_user_id, attempt_status, auto_score, submitted_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE attempt_status = VALUES(attempt_status), auto_score = VALUES(auto_score), submitted_at = VALUES(submitted_at), updated_at = CURRENT_TIMESTAMP");
        $attempt->execute([$assessmentId, $learnerId, $submit ? 'submitted' : 'draft', $autoScore, $submit ? date('Y-m-d H:i:s') : null]);
        $attemptId = (int)$pdo->lastInsertId();
        if ($attemptId < 1) {
            $findAttempt = $pdo->prepare('SELECT id FROM learner_assessment_attempts WHERE assessment_id = ? AND learner_user_id = ?');
            $findAttempt->execute([$assessmentId, $learnerId]);
            $attemptId = (int)$findAttempt->fetchColumn();
        }
        $pdo->prepare('DELETE FROM learner_assessment_answers WHERE attempt_id = ?')->execute([$attemptId]);
        $insert = $pdo->prepare('INSERT INTO learner_assessment_answers (attempt_id, item_id, response_text) VALUES (?, ?, ?)');
        foreach ($answers as $itemId => $response) $insert->execute([$attemptId, $itemId, $response]);
        if ($submit && $autoScore !== null) {
            $score = $pdo->prepare('INSERT IGNORE INTO assessment_scores (assessment_id, learner_user_id, score, remarks, recorded_by) VALUES (?, ?, ?, NULL, ?)');
            $score->execute([$assessmentId, $learnerId, $autoScore, (int)$assessment['teacher_id']]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
    if ($hasAnsweredQuestion) {
        try {
            learner_streak_record_activity($pdo, $learnerId);
        } catch (Throwable $exception) {
            error_log('Learner assessment streak activity could not be recorded: ' . $exception->getMessage());
        }
    }
    return ['attempt_id' => $attemptId, 'status' => $submit ? 'submitted' : 'draft', 'auto_score' => $autoScore];
}
