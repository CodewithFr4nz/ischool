<?php
if (isset($_GET['drafts_for_plans'])) {
    require_once dirname(__DIR__, 2) . '/includes/app.php';
    require_once dirname(__DIR__, 2) . '/includes/teacher_approved_lesson_tools.php';
    $user = require_login();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($user['role'] !== 'teacher') {
        http_response_code(403);
        exit(json_encode(['error' => 'Sign in as a teacher to find your TOS drafts.']));
    }
    $planIds = is_string($_GET['drafts_for_plans']) ? explode(',', $_GET['drafts_for_plans']) : [];
    if (!$planIds || count($planIds) > 40 || array_filter($planIds, static fn($id) => !ctype_digit($id) || (int)$id < 1)) {
        http_response_code(400);
        exit(json_encode(['error' => 'Choose between 1 and 40 approved lesson plans.']));
    }
    echo json_encode(teacher_term_tos_matching_drafts(db(), (int)$user['id'], array_map('intval', $planIds)), JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

define('ISCHOOL_TEACHER_TOOL_PAGE', 'tos');
require dirname(__DIR__, 2) . '/dashboard.php';
