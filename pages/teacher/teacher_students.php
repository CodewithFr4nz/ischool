<?php
// Keep older Students links working while rendering the page inside the SF1 roster tool.
$_GET['roster_page'] = 'students';
define('ISCHOOL_TEACHER_TOOL_PAGE', 'sf1-import');
require dirname(__DIR__, 2) . '/dashboard.php';
