<?php
$staffDashboardSidebarActive = $staffDashboardSidebarActive ?? 'settings';
if ($role === 'school_head') {
    require_once __DIR__ . '/school_head_navigation.php';
    $staffDashboardSidebar = [
        'OVERVIEW' => [['Dashboard', 'dashboard.php']],
        'SCHOOL MANAGEMENT' => [
            ['Staff accounts', $schoolHeadPages['password-resets']['file']],
            ['Gate guard accounts', $schoolHeadPages['gate-guards']['file']],
            ['Lesson plan approvals', $schoolHeadPages['lesson-plans']['file']],
            ['Teaching progress', $schoolHeadPages['teaching-progress']['file']],
            ['Proposal review', $schoolHeadPages['research-proposals']['file']],
            ['Document Submissions', $schoolHeadPages['document-submissions']['file']],
            ['Teacher program review', $schoolHeadPages['teacher-programs']['file']],
        ],
        'SCHOOL REPORTS' => [['SF4 consolidation', $schoolHeadPages['sf4']['file']]],
        'FINANCE' => [
            ['Budget allocation', $schoolHeadPages['allocation']['file']],
            ['Add a budget', $schoolHeadPages['add-budget']['file']],
            ['Record an expense', $schoolHeadPages['record-expense']['file']],
            ['Budget records', $schoolHeadPages['budget-records']['file']],
        ],
    ];
} else {
$staffDashboardSidebar = match ($role) {
    'teacher' => [
        'MAIN' => [['Dashboard', 'dashboard.php']],
        'CLASSROOM TOOLS' => [
            ['Activities', 'teacher_assignments.php?work_type=all'],
            ['Learning Resources', 'teacher_school_documents.php'],
            ['Class roster', 'teacher_sf1_import.php'],
            ['Subject setup', 'teacher_subjects.php'],
            ["Teacher's Program", 'teacher_program.php'],
            ['Lesson plans', 'teacher_lessons.php'],
            ['Topic progress', 'teacher_topic_progress.php'],
            ['Table of Specifications', 'teacher_tos.php'],
            ['Class Record', 'teacher_subject_scorebook.php'],
            ['Test Item Analysis', 'teacher_tos_analysis.php'],
        ],
        'REPORTS' => [['Attendance', 'teacher_attendance.php'], ['SF9 & SF10', 'teacher_learner_records.php']],
        'SCHOOL WORK' => [
            ['Research & Projects', 'teacher_research_projects.php'],
            ['Document Submissions', 'teacher_school_work_documents.php'],
        ],
    ],
    'subject_coordinator' => [
        'MAIN' => [['Dashboard', 'subject_coordinator_dashboard.php?section=dashboard#coordinator-dashboard']],
        'REVIEW' => [
            ['Lesson plans', 'subject_coordinator_dashboard.php?section=plans#review-queue'],
            ['Research proposals', 'subject_coordinator_dashboard.php?section=research#research-review-queue'],
            ['Document Submissions', 'subject_coordinator_dashboard.php?section=documents#school-work-document-inbox-list'],
            ['Review history', 'subject_coordinator_dashboard.php?section=history#review-activity'],
        ],
    ],
    default => [],
};
}
$staffDashboardSidebarId = match ($role) {
    'school_head' => 'school-head-sidebar',
    'subject_coordinator' => 'subject-coordinator-sidebar',
    default => 'teacher-sidebar',
};
$staffDashboardSidebarClass = match ($role) {
    'school_head' => 'school-head-sidebar',
    'subject_coordinator' => 'subject-coordinator-sidebar',
    default => 'account-settings-staff-sidebar',
};
$staffDashboardSidebarIconPaths = [
    'Dashboard' => '<path d="m3 10 9-7 9 7M5.5 9v11h13V9M9.5 20v-6h5v6"/>',
    'Class roster' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M7 12h10"/>',
    'Subject setup' => '<path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/>',
    "Teacher's Program" => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 2v4m8-4v4M3 9h18M7 13h3m4 0h3m-10 4h3m4 0h3"/>',
    'Lesson plans' => '<path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/>',
    'Topic progress' => '<path d="M4 19.5h16M6.5 16v-4m5 4V7m5 9v-6"/><path d="m5 8 5-4 4 3 5-4"/>',
    'Activities' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3.5h6v3H9zM8 11h8m-8 4h8"/>',
    'Table of Specifications' => '<rect x="4" y="4" width="16" height="16"/><path d="M4 9h16M9 4v16M14 9v11"/>',
    'Class Record' => '<path d="M3 5.5c3-1.5 6-.8 9 1v14c-3-1.8-6-2.5-9-1V5.5ZM21 5.5c-3-1.5-6-.8-9 1v14c3-1.8 6-2.5 9-1V5.5Z"/>',
    'Test Item Analysis' => '<path d="M3 19h18M5 16V9m5 7V5m5 11v-4m5 4V7"/><path d="m4 7 6-3 5 5 5-4"/>',
    'Attendance' => '<rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3m-3 3h7"/>',
    'SF9 & SF10' => '<path d="M5 3.5h10l4 4V21H5zM14 3.5v4h5M8 12h8M8 16h8"/>',
    'Research & Projects' => '<path d="M6 3.5h8l4 4V21H6zM14 3.5v4h4M9 12h6M9 16h6"/><path d="m4 8-1.5 1.5L4 11"/>',
    'Document Submissions' => '<path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><path d="M14 17h6m-3-3 3 3-3 3"/>',
    'Learning Resources' => '<path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/>',
    'Staff accounts' => '<path d="M16 20v-1.5a5 5 0 0 0-10 0V20M11 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM18 8v6M15 11h6"/>',
    'Gate guard accounts' => '<path d="M4 20h16M6 20V8h12v12M9 8V5l3-2 3 2v3M9 12h6m-6 4h6"/><circle cx="12" cy="6" r="1"/>',
    'Lesson plan approvals' => '<path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/><path d="m8 8 1.4 1.4L12 7"/>',
    'Teaching progress' => '<path d="M4 19.5h16M6 16V8m4 8V4m4 12v-5m4 5V7"/><path d="m4 7 5-3 4 7 6-4"/>',
    'Proposal review' => '<path d="M6 3.5h8l4 4V21H6zM14 3.5v4h4M9 12h6M9 16h6"/><circle cx="17" cy="16" r="3.5"/><path d="m19.5 18.5 2 2"/>',
    'Research proposals' => '<path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><circle cx="17" cy="16" r="3.5"/><path d="m19.5 18.5 2 2"/>',
    'Review history' => '<path d="M4 5h16v14H4zM8 9h8m-8 4h8m-8 4h5"/>',
    'Teacher program review' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M8 2v4m8-4v4M3 9h18M7 13h3m4 0h3"/>',
    'SF4 consolidation' => '<rect x="3.5" y="4" width="17" height="17" rx="2"/><path d="M7.5 2.5v3m9-3v3M3.5 9h17M7 13h3m-3 4h3m4-4h3m-3 4h3"/>',
    'Gemini connection' => '<path d="m12 2 1.5 6.5L20 10l-6.5 1.5L12 18l-1.5-6.5L4 10l6.5-1.5L12 2Z"/><path d="m19 16 .7 2.3L22 19l-2.3.7L19 22l-.7-2.3L16 19l2.3-.7L19 16Z"/>',
    'Budget allocation' => '<path d="M4 19.5h16M6 16V8m4 8V4m4 12v-5m4 5V7"/><path d="m4 7 5-3 4 7 6-4"/>',
    'Add a budget' => '<path d="M12 4v16M4 12h16"/>',
    'Record an expense' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4m8-4v4M4 9h16M8 13h8"/>',
    'Budget records' => '<path d="M5 3h10l4 4v14H5zM14 3v5h5M8 12h8M8 16h8"/>',
];
$profilePhotoPath = (string)($user['profile_photo'] ?? '');
$profilePhotoPattern = '~\\Auploads/profile_photos/' . (int)($user['id'] ?? 0) . '-[a-z0-9-]+/profile-[a-f0-9]{16}\\.(?:jpg|png|webp)\\z~i';
$profilePhotoFile = dirname(__DIR__) . '/' . $profilePhotoPath;
$hasProfilePhoto = preg_match($profilePhotoPattern, $profilePhotoPath) === 1 && is_file($profilePhotoFile);
?>
<aside class="tool-sidebar <?= e($staffDashboardSidebarClass) ?>" id="<?= e($staffDashboardSidebarId) ?>" aria-label="<?= e(role_label($role)) ?> dashboard navigation">
    <button class="teacher-sidebar-toggle" type="button" data-teacher-sidebar-toggle aria-controls="<?= e($staffDashboardSidebarId) ?>" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
    <div class="sidebar-profile<?= $role === 'school_head' ? ' school-head-profile' : '' ?>">
        <?php include __DIR__ . '/profile_photo_picker.php'; ?>
        <div class="sidebar-profile-details"><b><?= e($user['full_name']) ?></b><small><?= e(role_label($role)) ?></small><span class="sidebar-online"><i aria-hidden="true"></i>Online</span></div>
    </div>
    <nav class="tool-sidebar-nav">
        <?php foreach ($staffDashboardSidebar as $section => $items): ?>
            <p class="eyebrow"><?= e($section) ?></p>
            <?php foreach ($items as [$label, $url]):
                $isActive = ($staffDashboardSidebarActive === 'settings' && $url === 'account_settings.php')
                    || ($staffDashboardSidebarActive === 'dashboard' && $url === 'dashboard.php')
                    || ($staffDashboardSidebarActive === 'dashboard' && $url === 'subject_coordinator_dashboard.php?section=dashboard#coordinator-dashboard')
                    || ($staffDashboardSidebarActive === 'sf1-import' && $url === 'teacher_sf1_import.php')
                    || ($staffDashboardSidebarActive === 'subjects' && $url === 'teacher_subjects.php')
                    || ($staffDashboardSidebarActive === 'teacher-program' && $url === 'teacher_program.php')
                    || ($staffDashboardSidebarActive === 'class-updates' && $url === 'teacher_announcements.php')
                    || ($staffDashboardSidebarActive === 'lesson-plans' && $url === 'teacher_lessons.php')
                    || ($staffDashboardSidebarActive === 'topic-progress' && $url === 'teacher_topic_progress.php')
                    || ($staffDashboardSidebarActive === 'classroom-tasks' && in_array($url, ['teacher_assignments.php', 'teacher_assignments.php?work_type=all'], true))
                    || ($staffDashboardSidebarActive === 'tos' && $url === 'teacher_tos.php')
                    || ($staffDashboardSidebarActive === 'subject-scorebook' && $url === 'teacher_subject_scorebook.php')
                    || ($staffDashboardSidebarActive === 'tos-analysis' && $url === 'teacher_tos_analysis.php')
                    || ($staffDashboardSidebarActive === 'attendance' && $url === 'teacher_attendance.php')
                    || ($staffDashboardSidebarActive === 'learner-records' && $url === 'teacher_learner_records.php')
                    || ($staffDashboardSidebarActive === 'teaching-progress' && $url === 'school_head_topic_progress.php')
                    || ($staffDashboardSidebarActive === 'research-projects' && $url === 'teacher_research_projects.php')
                    || ($staffDashboardSidebarActive === 'school-work-documents' && $url === 'teacher_school_work_documents.php')
                    || ($staffDashboardSidebarActive === 'school-documents' && $url === 'teacher_school_documents.php')
                    || ($staffDashboardSidebarActive === 'coordinator-plans' && $url === 'subject_coordinator_dashboard.php?section=plans#review-queue')
                    || ($staffDashboardSidebarActive === 'coordinator-research' && $url === 'subject_coordinator_dashboard.php?section=research#research-review-queue')
                    || ($staffDashboardSidebarActive === 'coordinator-documents' && $url === 'subject_coordinator_dashboard.php?section=documents#school-work-document-inbox-list')
                    || ($staffDashboardSidebarActive === 'coordinator-history' && $url === 'subject_coordinator_dashboard.php?section=history#review-activity');
            ?>
                <a class="tool-nav-item<?= $isActive ? ' active' : '' ?>" href="<?= e(tab_url($url)) ?>" title="<?= e($label) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><?= $staffDashboardSidebarIconPaths[$label] ?? '' ?></svg></span><?= e($label) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
</aside>
