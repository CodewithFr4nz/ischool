<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
$user = require_login();
if (($user['role'] ?? '') === 'learner') redirect(tab_url('learner_assignments.php'));
redirect('dashboard.php');
