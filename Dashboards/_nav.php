<?php
/** Shared role-aware navbar for dashboard and workspace pages. */
function portal_icon(string $name): string
{
    $paths = [
        'book' => '<path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21.5v-16Z"/><path d="M4 6v15m4-14h8m-8 4h7"/>',
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1V10Z"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18"/>',
        'logout' => '<path d="M10 17l5-5-5-5m5 5H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m6-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm7-7.5a4 4 0 0 1 0 7.75M20 21v-2a4 4 0 0 0-3-3.87"/>',
        'clipboard' => '<rect x="5" y="4" width="14" height="18" rx="2"/><path d="M9 4.5h6a1.5 1.5 0 0 0-1.5-1.5h-3A1.5 1.5 0 0 0 9 4.5ZM8 11h8m-8 4h8m-8 4h5"/>',
        'chart' => '<path d="M4 20V11h4v9m4 0V4h4v16m4 0v-7h-4"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/>',
        'school' => '<path d="m2 9 10-6 10 6-10 6L2 9Z"/><path d="M6 11.5V17l6 3 6-3v-5.5M22 9v6"/>',
        'refresh' => '<path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.6 9A7 7 0 0 1 18 6l2 2M4 16l2 2a7 7 0 0 0 12.4-3"/>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        'pin' => '<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'inbox' => '<path d="M4 4h16l2 10v5a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-5L4 4Z"/><path d="M2 14h5l2 3h6l2-3h5"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    ];
    return '<svg class="portal-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['grid']) . '</svg>';
}

function render_division_banner(): void
{
    if (!defined('BANNER') || !is_file(ROOT_DIR . '/' . BANNER)) return;
    ?>
    <div class="portal-division-banner" aria-label="Department of Education, Schools Division of Southern Leyte">
      <div class="portal-division-inner">
        <span class="portal-division-seal" aria-hidden="true"><img src="<?= e(url(BANNER)) ?>" alt=""></span>
        <div class="portal-division-wordmark">
          <span class="portal-division-agency">DEPARTMENT OF EDUCATION</span>
          <strong class="portal-division-title">Schools Division of Southern Leyte</strong>
          <span class="portal-division-tagline">Abante Southern Leyte!</span>
        </div>
      </div>
    </div>
    <?php
}

function render_dashboard_nav(array $me, string $slot, string $active = 'dashboard'): void
{
    $roleKey = (string)$me['role'];
    $userId = (int)$me['id'];
    $canCreate = user_can($userId, 'submission.create');
    $canReview = user_can($userId, 'submission.review');
    $canNotify = user_can($userId, 'notification.view');
    $unreadNotificationCount = 0;
    if ($canNotify) {
        try {
            $notificationCountQuery = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL');
            $notificationCountQuery->execute([$userId]);
            $unreadNotificationCount = (int)$notificationCountQuery->fetchColumn();
        } catch (Throwable $ex) { error_log('CDAVS navigation unread notifications: ' . $ex->getMessage()); }
    }
    $canApply = role_can_use_application_workspace($roleKey) && (user_can($userId, 'application.create') || user_can($userId, 'application.view_own'));
    $canEvaluate = user_can($userId, 'application.view_anonymous') || user_can($userId, 'application.rate_anonymous');
    $canUseSchoolRecords = in_array($roleKey, ['teacher','school_personnel','school_head'], true);
    $canViewDivisionReports = user_can($userId, 'report.view_division');
    $showReportsNav = $roleKey !== 'admin' && ($canCreate || $canReview || $canViewDivisionReports);
    $canUseTasks = in_array($roleKey, ['division_personnel','authorized_official','psds','school_head','teacher','school_personnel'], true);
    $unreadTaskNotificationCount = 0;
    if ($canUseTasks) {
        try {
            $taskNotificationCountQuery = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL AND notification_type IN ('task_assigned','task_completed')");
            $taskNotificationCountQuery->execute([$userId]);
            $unreadTaskNotificationCount = (int)$taskNotificationCountQuery->fetchColumn();
        } catch (Throwable $ex) { error_log('CDAVS navigation unread task notifications: ' . $ex->getMessage()); }
    }
    $dashboardUrl = dashboard_url($roleKey, $slot);
    $activityUrl = url('Dashboards/activity.php?s=' . rawurlencode($slot));
    $schoolRecordsUrl = url('Dashboards/school_records.php?s=' . rawurlencode($slot));
    $workflowUrl = url('Dashboards/workflow.php?s=' . rawurlencode($slot));
    $reportsUrl = url('Dashboards/reports.php?s=' . rawurlencode($slot));
    $applicationUrl = url('Applications/index.php?s=' . rawurlencode($slot));
    $evaluationUrl = url('Dashboards/evaluations.php?s=' . rawurlencode($slot));
    $tasksUrl = url('Dashboards/tasks.php?s=' . rawurlencode($slot));
    $logoutUrl = url('Auth/logout.php?s=' . rawurlencode($slot));
    ?>
    <header class="nav portal-nav">
      <div class="nav-in">
        <a class="brand" href="<?= e($dashboardUrl) ?>">
          <span class="portal-brand-copy"><strong>DepEd Southern Leyte</strong><small>Department of Education</small></span>
        </a>
        <nav class="nav-links" aria-label="Main navigation">
          <a href="<?= e($dashboardUrl) ?>"<?= $active === 'dashboard' ? ' aria-current="page"' : '' ?>><?= portal_icon('home') ?><span>Dashboard</span></a>
          <?php if ($canCreate || $canApply): ?>
            <a href="<?= e($activityUrl) ?>"<?= $active === 'activity' ? ' aria-current="page"' : '' ?>><?= portal_icon($canApply && !$canCreate ? 'briefcase' : 'refresh') ?><span><?= $canApply && !$canCreate ? 'Applications' : 'Activity' ?></span></a>
          <?php endif; ?>
          <?php if ($canUseSchoolRecords): ?>
            <a href="<?= e($schoolRecordsUrl) ?>"<?= $active === 'school_records' ? ' aria-current="page"' : '' ?>><?= portal_icon('file') ?><span>School records</span></a>
          <?php endif; ?>
          <?php if ($canApply && !in_array($roleKey, ['division_personnel', 'authorized_official'], true)): ?>
            <a href="<?= e($applicationUrl) ?>"<?= $active === 'applications' ? ' aria-current="page"' : '' ?>><?= portal_icon('briefcase') ?><span>Recruitment</span></a>
          <?php endif; ?>
          <?php if ($canUseTasks): ?>
            <a href="<?= e($tasksUrl) ?>"<?= $active === 'tasks' ? ' aria-current="page"' : '' ?>><?= portal_icon('clipboard') ?><span>Tasks</span><?php if ($unreadTaskNotificationCount > 0): ?><span class="portal-nav-badge" aria-label="<?= $unreadTaskNotificationCount ?> unread task notifications"><?= $unreadTaskNotificationCount > 99 ? '99+' : $unreadTaskNotificationCount ?></span><?php endif; ?></a>
          <?php endif; ?>
          <?php if ($showReportsNav): ?>
            <a href="<?= e($reportsUrl) ?>"<?= $active === 'reports' ? ' aria-current="page"' : '' ?>><?= portal_icon('chart') ?><span>Reports</span></a>
          <?php endif; ?>
          <?php if ($canNotify): ?>
            <a class="portal-notification-link" href="<?= e($workflowUrl . '#notifications') ?>"<?= $active === 'workflow' ? ' aria-current="page"' : '' ?>><?= portal_icon('bell') ?><span>Notifications</span><?php if ($unreadNotificationCount > 0): ?><span class="portal-nav-badge" aria-label="<?= $unreadNotificationCount ?> unread notifications"><?= $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount ?></span><?php endif; ?></a>
          <?php endif; ?>
          <?php if ($canEvaluate): ?>
            <a href="<?= e($evaluationUrl) ?>"<?= $active === 'evaluations' ? ' aria-current="page"' : '' ?>><?= portal_icon('clipboard') ?><span>Evaluation</span></a>
          <?php endif; ?>
          <a class="portal-signout" href="<?= e($logoutUrl) ?>"><?= portal_icon('logout') ?><span>Sign out</span></a>
        </nav>
      </div>
    </header>
    <?php
    render_deped_mascot_assistant($me, $slot);
}

require_once __DIR__ . '/_mascot.php';
