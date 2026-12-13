<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';

if (current_user()) redirect('dashboard.php');
redirect('login.php?notice=accounts-managed-by-school-head');
