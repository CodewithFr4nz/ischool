<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_research_projects.php';

$user = require_login();
$pdo = db();
if (!in_array((string)($user['role'] ?? ''), ['teacher', 'school_head', 'subject_coordinator', 'learner'], true)) {
    http_response_code(404);
    exit('Document not found.');
}
teacher_research_stream_document($pdo, $user, (int)($_GET['document'] ?? 0));
