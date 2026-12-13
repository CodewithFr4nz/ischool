<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') verify_csrf();
logout_current_portal_admin();
redirect('login.php');
