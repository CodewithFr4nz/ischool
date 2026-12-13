<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
$user = require_login();
if (($user['role'] ?? '') !== 'school_head') redirect('dashboard.php');
redirect('account_settings.php?section=gemini');
