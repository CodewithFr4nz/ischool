<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirect('staff_announcements.php?view=class');
}

// Older open forms may still submit here. Keep their CSRF tab and POST data,
// then let the unified announcements page handle the action.
$legacyClassAnnouncementsRoute = true;
$_GET['view'] = 'class';
require __DIR__ . '/staff_announcements.php';
