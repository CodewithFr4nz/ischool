<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/learner_page_context.php';
require_once dirname(__DIR__, 2) . '/includes/learner_assessment_delivery.php';
require_once dirname(__DIR__, 2) . '/includes/learner_streaks.php';

$context = learner_page_context('learner_assignments.php');
$pdo = $context['pdo'];
$user = $context['user'];
$assessmentId = filter_var($_GET['assessment'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$assignment = $assessmentId === false ? null : learner_assessment_assignment($pdo, (int)$user['id'], (int)$assessmentId);
if (!$assignment || empty($assignment['presentation_filename'])) {
    http_response_code(404);
    exit('Slide deck not found.');
}
$resource = $pdo->prepare('SELECT file_data, original_filename FROM teacher_lesson_presentations WHERE lesson_plan_id = ? AND teacher_id = ? LIMIT 1');
$resource->execute([(int)$assignment['lesson_plan_id'], (int)$assignment['teacher_id']]);
$file = $resource->fetch(PDO::FETCH_ASSOC);
if (!$file) {
    http_response_code(404);
    exit('Slide deck not found.');
}
$fileData = is_resource($file['file_data']) ? stream_get_contents($file['file_data']) : $file['file_data'];
if (!is_string($fileData)) {
    http_response_code(404);
    exit('Slide deck not found.');
}
try {
    learner_streak_record_activity($pdo, (int)$user['id']);
} catch (Throwable $e) {
    error_log('Learner lesson resource streak activity could not be recorded: ' . $e->getMessage());
}
$filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string)$file['original_filename']) ?: 'lesson-slides.pptx';
header('Content-Type: application/vnd.openxmlformats-officedocument.presentationml.presentation');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($fileData));
header('Cache-Control: private, no-store, max-age=0');
echo $fileData;
exit;
