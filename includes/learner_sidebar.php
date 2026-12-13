<?php
$learnerCurrentPage = match (basename((string)($_SERVER['SCRIPT_NAME'] ?? ''))) {
    'staff_messages.php' => 'messages',
    'learner_streak.php' => 'streak',
    'learner_announcements.php' => 'announcements',
    'learner_subjects.php' => 'subjects',
    'learner_assignment.php', 'learner_assignments.php' => 'assignments',
    'learner_assessment.php' => 'assignments',
    'learner_shared_resources.php' => 'resources',
    'learner_reports.php' => 'reports',
    'learner_attendance.php' => 'attendance',
    'learner_qr_card.php' => 'qr-card',
    'learner_assessment_results.php' => 'scores',
    'learner_academic_grades.php' => 'grades',
    'learner_account_settings.php', 'account_settings.php' => 'settings',
    default => 'dashboard',
};
$role = 'learner';
$profilePhotoPath = (string)($user['profile_photo'] ?? '');
$profilePhotoPattern = '~\Auploads/profile_photos/' . (int)$user['id'] . '-[a-z0-9-]+/profile-[a-f0-9]{16}\.(?:jpg|png|webp)\z~i';
$profilePhotoFile = __DIR__ . '/../' . $profilePhotoPath;
$hasProfilePhoto = preg_match($profilePhotoPattern, $profilePhotoPath) === 1 && is_file($profilePhotoFile);
?>
<button class="learner-sidebar-backdrop" type="button" data-learner-sidebar-close aria-label="Close learner navigation" hidden></button>
<aside class="tool-sidebar learner-sidebar" id="learner-sidebar" aria-label="Learner navigation">
    <button class="learner-sidebar-close" type="button" data-learner-sidebar-close aria-label="Close learner navigation"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 6 12 12M18 6 6 18"/></svg></button>
    <button class="teacher-sidebar-toggle" type="button" data-teacher-sidebar-toggle aria-controls="learner-sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <div class="sidebar-profile learner-sidebar-profile">
        <?php include __DIR__ . '/profile_photo_picker.php'; ?>
        <div class="sidebar-profile-details"><b><?= e($user['full_name']) ?></b><small>Learner</small><span class="sidebar-online"><i aria-hidden="true"></i>Online</span></div>
    </div>
    <nav class="tool-sidebar-nav" aria-label="Learner dashboard navigation">
        <p class="eyebrow">MAIN</p>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'dashboard' ? ' active' : '' ?>" href="<?= e(tab_url('dashboard.php')) ?>"<?= $learnerCurrentPage === 'dashboard' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5.5 9v11h13V9M9.5 20v-6h5v6"/></svg></span>Dashboard</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'streak' ? ' active' : '' ?>" href="<?= e(tab_url('learner_streak.php')) ?>"<?= $learnerCurrentPage === 'streak' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M13 2.5c1 5.3-2.4 6.8-3.6 9.4-1.3-1.2-1.9-2.8-1.5-4.7C4.4 10 3 13.2 3.3 16.3 3.7 20.1 6.5 22 10 22c4.8 0 8-3.4 8-8.2 0-3.6-1.9-7.1-5-11.3Z"/><path d="M11.5 13.2c.4 1.9-1.5 2.8-1.8 4.2-.3 1.3.4 2.5 1.7 2.5 1.2 0 2-1 2-2.3 0-1.4-.7-2.7-1.9-4.4Z"/></svg></span>Daily Streak</a>
        <p class="eyebrow">LEARNING</p>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'subjects' ? ' active' : '' ?>" href="<?= e(tab_url('learner_subjects.php')) ?>"<?= $learnerCurrentPage === 'subjects' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span>Subjects</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'assignments' ? ' active' : '' ?>" href="<?= e(tab_url('learner_assignments.php')) ?>"<?= $learnerCurrentPage === 'assignments' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3.5h6v3H9zM8.5 11h7m-7 4h7"/></svg></span>Assignments &amp; Projects</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'resources' ? ' active' : '' ?>" href="<?= e(tab_url('learner_shared_resources.php')) ?>"<?= $learnerCurrentPage === 'resources' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></span>Learning resources</a>
        <p class="eyebrow">REPORTS</p>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'reports' ? ' active' : '' ?>" href="<?= e(tab_url('learner_reports.php')) ?>"<?= $learnerCurrentPage === 'reports' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V20H5z"/><path d="M14.5 3.5V8H19M8 12h8m-8 3h8"/></svg></span>Reports</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'attendance' ? ' active' : '' ?>" href="<?= e(tab_url('learner_attendance.php')) ?>"<?= $learnerCurrentPage === 'attendance' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3m-3 3h7"/></svg></span>Attendance</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'qr-card' ? ' active' : '' ?>" href="<?= e(tab_url('learner_qr_card.php')) ?>"<?= $learnerCurrentPage === 'qr-card' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zm6 0h1m-4 4v3m4-3h1v3h-3"/></svg></span>My QR Card</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'scores' ? ' active' : '' ?>" href="<?= e(tab_url('learner_assessment_results.php')) ?>"<?= $learnerCurrentPage === 'scores' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4.5" width="14" height="17" rx="2"/><path d="M9 4.5v-2h6v2M8.5 12l2 2 5-5M8.5 17h7"/></svg></span>Assessment results</a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'grades' ? ' active' : '' ?>" href="<?= e(tab_url('learner_academic_grades.php')) ?>"<?= $learnerCurrentPage === 'grades' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 5.5c3-1.5 6-.8 9 1v14c-3-1.8-6-2.5-9-1V5.5ZM21 5.5c-3-1.5-6-.8-9 1v14c3-1.8 6-2.5 9-1V5.5Z"/><path d="M6 10h3m-3 3h3m6-3h3m-3 3h3"/></svg></span>Academic grades</a>
        <p class="eyebrow">COMMUNICATION</p>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'announcements' ? ' active' : '' ?>" data-teacher-announcement-link href="<?= e(tab_url('learner_announcements.php')) ?>" aria-label="<?= $teacherAnnouncementUnreadCount > 0 ? $teacherAnnouncementUnreadCount . ' unread teacher announcements' : 'Teacher announcements' ?>"<?= $learnerCurrentPage === 'announcements' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span>Announcements<?php if ($teacherAnnouncementUnreadCount > 0): ?><span class="staff-sidebar-unread-count" data-teacher-announcement-unread-count aria-hidden="true"><?= $teacherAnnouncementUnreadCount > 99 ? '99+' : $teacherAnnouncementUnreadCount ?></span><?php endif; ?></a>
        <a class="tool-nav-item<?= $learnerCurrentPage === 'messages' ? ' active' : '' ?>" data-staff-message-link href="<?= e(tab_url('staff_messages.php')) ?>" aria-label="<?= $staffMessageUnreadCount > 0 ? $staffMessageUnreadCount . ' unread messages' : 'Messages' ?>"<?= $learnerCurrentPage === 'messages' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5h16v11H9l-5 4v-15Z"/><path d="M8 10h8m-8 3h5"/></svg></span>Messages<?php if ($staffMessageUnreadCount > 0): ?><span class="staff-sidebar-unread-count" data-staff-message-unread-count aria-hidden="true"><?= $staffMessageUnreadCount > 99 ? '99+' : $staffMessageUnreadCount ?></span><?php endif; ?></a>
    </nav>
</aside>
<nav class="learner-mobile-tabbar" aria-label="Learner primary navigation">
    <a class="learner-mobile-tab<?= $learnerCurrentPage === 'dashboard' ? ' is-current' : '' ?>" href="<?= e(tab_url('dashboard.php')) ?>"<?= $learnerCurrentPage === 'dashboard' ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 10 9-7 9 7M5.5 9v11h13V9M9.5 20v-6h5v6"/></svg><span>Home</span>
    </a>
    <a class="learner-mobile-tab<?= $learnerCurrentPage === 'subjects' ? ' is-current' : '' ?>" href="<?= e(tab_url('learner_subjects.php')) ?>"<?= $learnerCurrentPage === 'subjects' ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="m10 9 5 3-5 3V9ZM7.5 21h9"/></svg><span>Classrooms</span>
    </a>
    <a class="learner-mobile-tab<?= $learnerCurrentPage === 'resources' ? ' is-current' : '' ?>" href="<?= e(tab_url('learner_shared_resources.php')) ?>"<?= $learnerCurrentPage === 'resources' ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5M3 16.5 12 21l9-4.5"/></svg><span>Modules</span>
    </a>
    <a class="learner-mobile-tab<?= in_array($learnerCurrentPage, ['grades', 'scores'], true) ? ' is-current' : '' ?>" href="<?= e(tab_url('learner_academic_grades.php')) ?>"<?= in_array($learnerCurrentPage, ['grades', 'scores'], true) ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 20v-5m5 5V9m5 11V5m5 15v-8"/></svg><span>Grades</span>
    </a>
    <a class="learner-mobile-tab<?= $learnerCurrentPage === 'assignments' ? ' is-current' : '' ?>" href="<?= e(tab_url('learner_assignments.php')) ?>"<?= $learnerCurrentPage === 'assignments' ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3.5h6v3H9zM8.5 11h7m-7 4h7"/></svg><span>Tasks</span>
    </a>
</nav>
