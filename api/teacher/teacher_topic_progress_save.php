<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_topic_progress.php';

$wantsJson = str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
$sendJson = static function (int $status, array $payload): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    if ($wantsJson) $sendJson(405, ['ok' => false, 'error' => 'Use POST to update topic progress.']);
    http_response_code(405);
    exit('Use POST to update topic progress.');
}

$user = require_login();
if (($user['role'] ?? '') !== 'teacher') {
    if ($wantsJson) $sendJson(403, ['ok' => false, 'error' => 'Teacher access required.']);
    http_response_code(403);
    exit('Teacher access required.');
}
verify_csrf();
$pdo = db();
$teacherId = (int)$user['id'];
if (!teacher_lesson_plan_progress_schema_ready($pdo)) {
    if ($wantsJson) $sendJson(503, ['ok' => false, 'error' => 'Run database/migrate_teacher_topic_progress.sql to enable topic progress.']);
    http_response_code(503);
    exit('Run database/migrate_teacher_topic_progress.sql to enable topic progress.');
}

try {
    $action = (string)($_POST['action'] ?? '');
    $savedAction = '';
    switch ($action) {
        case 'add_topic':
            $lessonPlanId = filter_var($_POST['lesson_plan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($lessonPlanId === false) throw new DomainException('Choose one of your lesson plans.');
            teacher_lesson_plan_topic_add($pdo, $teacherId, (int)$lessonPlanId, (string)($_POST['topic_text'] ?? ''));
            $savedAction = 'topic-added';
            break;

        case 'add_generated_topics':
            $lessonPlanId = filter_var($_POST['lesson_plan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($lessonPlanId === false) throw new DomainException('Choose one of your lesson plans.');
            if (!teacher_lesson_presentation_storage_ready($pdo)) throw new DomainException('Save and review the lesson slide deck first.');
            $reviewed = $pdo->prepare('SELECT reviewed_at FROM teacher_lesson_presentation_storyboards WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
            $reviewed->execute([(int)$lessonPlanId, $teacherId]);
            if (!$reviewed->fetchColumn()) throw new DomainException('Review the saved slide deck before generating topics from it.');
            try {
                $generatedTopics = json_decode((string)($_POST['topics_json'] ?? ''), true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new DomainException('The generated topic list could not be read.');
            }
            if (!is_array($generatedTopics)) throw new DomainException('Choose valid generated topics.');
            $result = teacher_lesson_plan_topics_add_generated($pdo, $teacherId, (int)$lessonPlanId, $generatedTopics);
            if ($wantsJson) $sendJson(200, ['ok' => true, 'added' => $result['added'], 'skipped' => $result['skipped'], 'message' => count($result['added']) . ' topic' . (count($result['added']) === 1 ? '' : 's') . ' added to Topic Progress.']);
            $savedAction = 'topic-added';
            break;

        case 'update_topic':
            $topicId = filter_var($_POST['topic_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($topicId === false) throw new DomainException('Choose one of your lesson plan topics.');
            teacher_lesson_plan_topic_update($pdo, $teacherId, (int)$topicId, (string)($_POST['topic_text'] ?? ''));
            $savedAction = 'topic-updated';
            break;

        case 'delete_topic':
            $topicId = filter_var($_POST['topic_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($topicId === false) throw new DomainException('Choose one of your lesson plan topics.');
            teacher_lesson_plan_topic_delete($pdo, $teacherId, (int)$topicId);
            $savedAction = 'topic-deleted';
            break;

        case 'mark_discussed':
        case 'undo_discussed':
            $topicId = filter_var($_POST['topic_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($topicId === false) throw new DomainException('Choose one of your lesson plan topics.');
            $discussed = $action === 'mark_discussed';
            teacher_lesson_plan_progress_set($pdo, $teacherId, (int)$topicId, $discussed);
            if ($wantsJson) {
                $planQuery = $pdo->prepare('SELECT topic.lesson_plan_id FROM teacher_lesson_plan_topics topic JOIN lesson_plans lp ON lp.id = topic.lesson_plan_id WHERE topic.id = ? AND lp.teacher_id = ? AND topic.topic_order > 0 LIMIT 1');
                $planQuery->execute([(int)$topicId, $teacherId]);
                $lessonPlanId = (int)$planQuery->fetchColumn();
                $summary = teacher_lesson_plan_progress_summary($pdo, $teacherId);
                $sendJson(200, [
                    'ok' => true,
                    'action' => $action,
                    'topic_id' => (int)$topicId,
                    'discussed_on' => $discussed ? date('M j, Y') : null,
                    'summary' => $summary,
                    'plan_summary' => teacher_lesson_plan_progress_plan_summary($pdo, $teacherId, $lessonPlanId),
                ]);
            }
            $savedAction = $discussed ? 'discussed' : 'reopened';
            break;

        default:
            throw new DomainException('Choose a valid topic progress action.');
    }

    redirect(tab_url('teacher_topic_progress.php?saved=' . rawurlencode($savedAction)));
} catch (DomainException $exception) {
    if ($wantsJson) $sendJson(422, ['ok' => false, 'error' => $exception->getMessage()]);
    $_SESSION['teacher_topic_progress_error'] = $exception->getMessage();
    redirect(tab_url('teacher_topic_progress.php'));
} catch (Throwable) {
    if ($wantsJson) $sendJson(500, ['ok' => false, 'error' => 'Topic progress could not be saved. Please try again.']);
    $_SESSION['teacher_topic_progress_error'] = 'Topic progress could not be saved. Please try again.';
    redirect(tab_url('teacher_topic_progress.php'));
}
