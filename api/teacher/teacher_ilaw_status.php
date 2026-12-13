<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/ilaw_lesson_plans.php';
$user = require_login();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($user['role'] ?? '') !== 'teacher') {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Only the lesson-plan teacher can check its approval status.']);
    exit;
}
$pdo = db();
if (!ilaw_lesson_workflow_ready($pdo)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'The lesson-plan workflow database migration has not been applied.']);
    exit;
}
$lessonPlanId = (int)($_GET['lesson_plan_id'] ?? 0);
$statusQuery = $pdo->prepare("SELECT lp.workflow_status FROM lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id WHERE lp.id = ? AND lp.teacher_id = ? AND teacher.role = 'teacher' AND teacher.status = 'active' AND lp.ilaw_content IS NOT NULL LIMIT 1");
$statusQuery->execute([$lessonPlanId, (int)$user['id']]);
$status = $statusQuery->fetchColumn();
if (!is_string($status)) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'The saved lesson plan could not be found.']);
    exit;
}
echo json_encode(['ok' => true, 'status' => $status], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
