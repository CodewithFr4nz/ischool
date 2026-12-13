<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_approved_lesson_tools.php';

header('Content-Type: application/json; charset=utf-8');
$user = require_login();
if (($user['role'] ?? '') !== 'teacher' || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'This action is unavailable.']);
    exit;
}
verify_csrf();
$pdo = db();
try {
    if (!teacher_lesson_presentation_storage_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_presentation_autosave.sql first.');
    $lessonPlanId = filter_var($_POST['lesson_plan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($lessonPlanId === false) throw new DomainException('Choose one of your saved lesson plans.');
    $lesson = teacher_get_lesson_for_presentation($pdo, (int)$user['id'], (int)$lessonPlanId);
    if (!$lesson) throw new DomainException('That saved lesson plan is not available in your account.');

    if (($_POST['action'] ?? '') === 'mark_reviewed') {
        $deckExists = $pdo->prepare('SELECT 1 FROM teacher_lesson_presentations WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
        $deckExists->execute([(int)$lessonPlanId, (int)$user['id']]);
        if (!$deckExists->fetchColumn()) throw new DomainException('Save the generated slide deck before marking it reviewed.');
        $review = $pdo->prepare('UPDATE teacher_lesson_presentation_storyboards SET reviewed_at = CURRENT_TIMESTAMP WHERE lesson_plan_id = ? AND teacher_id = ?');
        $review->execute([(int)$lessonPlanId, (int)$user['id']]);
        if ($review->rowCount() < 1) {
            $exists = $pdo->prepare('SELECT reviewed_at FROM teacher_lesson_presentation_storyboards WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
            $exists->execute([(int)$lessonPlanId, (int)$user['id']]);
            if ($exists->fetchColumn() === false) throw new DomainException('Save the generated slide deck before marking it reviewed.');
        }
        $reviewedAt = $pdo->prepare('SELECT reviewed_at FROM teacher_lesson_presentation_storyboards WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
        $reviewedAt->execute([(int)$lessonPlanId, (int)$user['id']]);
        echo json_encode(['ok' => true, 'reviewed_at' => $reviewedAt->fetchColumn(), 'message' => 'Slide deck marked as reviewed.']);
        exit;
    }

    $upload = $_FILES['presentation'] ?? null;
    if (!is_array($upload) || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($upload['tmp_name'] ?? ''))) throw new DomainException('Choose the generated PowerPoint file and try again.');
    $size = (int)($upload['size'] ?? 0);
    if ($size < 1000 || $size > 15 * 1024 * 1024) throw new DomainException('The PowerPoint must be between 1 KB and 15 MB.');
    $originalFilename = basename((string)($upload['name'] ?? 'lesson-slides.pptx'));
    if (!preg_match('/\.pptx\z/i', $originalFilename)) throw new DomainException('Upload a PowerPoint .pptx file.');
    $data = file_get_contents((string)$upload['tmp_name']);
    if (!is_string($data) || substr($data, 0, 2) !== 'PK') throw new DomainException('That file does not look like a PowerPoint deck. Download the generated .pptx and try again.');
    $slidesJson = (string)($_POST['slides_json'] ?? '');
    if ($slidesJson === '' || strlen($slidesJson) > 500000) throw new DomainException('The editable slide outline is missing or too large to save.');
    try {
        $slides = json_decode($slidesJson, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new DomainException('The editable slide outline could not be read.');
    }
    if (!is_array($slides) || count($slides) < 1 || count($slides) > 12) throw new DomainException('The slide outline must contain between 1 and 12 slides.');

    $pdo->beginTransaction();
    $save = $pdo->prepare('INSERT INTO teacher_lesson_presentations (lesson_plan_id, teacher_id, original_filename, file_size, file_data) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), original_filename = VALUES(original_filename), file_size = VALUES(file_size), file_data = VALUES(file_data), updated_at = CURRENT_TIMESTAMP');
    $save->bindValue(1, (int)$lessonPlanId, PDO::PARAM_INT);
    $save->bindValue(2, (int)$user['id'], PDO::PARAM_INT);
    $save->bindValue(3, mb_substr($originalFilename, 0, 255));
    $save->bindValue(4, $size, PDO::PARAM_INT);
    $save->bindValue(5, $data, PDO::PARAM_LOB);
    $save->execute();
    $saveStoryboard = $pdo->prepare('INSERT INTO teacher_lesson_presentation_storyboards (lesson_plan_id, teacher_id, slides_json, reviewed_at) VALUES (?, ?, ?, NULL) ON DUPLICATE KEY UPDATE teacher_id = VALUES(teacher_id), slides_json = VALUES(slides_json), reviewed_at = NULL, updated_at = CURRENT_TIMESTAMP');
    $saveStoryboard->execute([(int)$lessonPlanId, (int)$user['id'], $slidesJson]);
    $pdo->commit();
    $savedAt = $pdo->prepare('SELECT updated_at, UNIX_TIMESTAMP(updated_at) * 1000 updated_at_ms FROM teacher_lesson_presentation_storyboards WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
    $savedAt->execute([(int)$lessonPlanId, (int)$user['id']]);
    $savedRow = $savedAt->fetch(PDO::FETCH_ASSOC) ?: [];
    echo json_encode(['ok' => true, 'saved_at' => $savedRow['updated_at'] ?? null, 'saved_at_ms' => (int)($savedRow['updated_at_ms'] ?? 0), 'message' => 'Slide deck saved to this lesson plan. You can reopen it from Topic Progress.']);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => $exception->getMessage()]);
} catch (Throwable) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'The slide deck could not be saved. Apply the presentation storage migration and try again.']);
}
