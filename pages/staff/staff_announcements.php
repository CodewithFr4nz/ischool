<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/profile_photo.php';
require_once dirname(__DIR__, 2) . '/includes/staff_announcements.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_announcements.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_subject_setup.php';

$user = require_login();
$role = (string)($user['role'] ?? '');
if (!in_array($role, ['teacher', 'subject_coordinator'], true)) redirect('dashboard.php');

$pdo = db();
$accountQuery = $pdo->prepare("SELECT id, full_name, profile_photo, role, status FROM users WHERE id = ? AND role IN ('teacher','subject_coordinator') LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$account = $accountQuery->fetch();
if (!$account || $account['status'] !== 'active') {
    logout_current_tab();
    redirect('login.php');
}
$user['full_name'] = (string)$account['full_name'];
$user['profile_photo'] = $account['profile_photo'] ?? null;
$user['role'] = (string)$account['role'];
$role = (string)$account['role'];
set_current_user($user);

$currentUserId = (int)$user['id'];
$profilePhotoPath = (string)($user['profile_photo'] ?? '');
$profilePhotoPattern = '~\\Auploads/profile_photos/' . $currentUserId . '-[a-z0-9-]+/profile-[a-f0-9]{16}\\.(?:jpg|png|webp)\\z~i';
$profilePhotoFile = dirname(__DIR__, 2) . '/' . $profilePhotoPath;
$hasProfilePhoto = preg_match($profilePhotoPattern, $profilePhotoPath) === 1 && is_file($profilePhotoFile);
$schoolHeadDashboardShell = false;
$subjectCoordinatorDashboardShell = $role === 'subject_coordinator';
$announcementView = $role === 'teacher' && (($_POST['announcement_view'] ?? $_GET['view'] ?? 'school') === 'class') ? 'class' : 'school';
$pageTitle = $announcementView === 'class' ? 'Class announcements' : 'School announcements';
$notice = flash('staff_announcement_notice');
$error = '';
$classAnnouncementsReady = $role === 'teacher' && teacher_announcements_schema_ready($pdo);
$teacherClasses = $classAnnouncementsReady ? teacher_announcement_class_options($pdo, (int)$user['id']) : [];
$teacherAnnouncements = $classAnnouncementsReady ? teacher_announcements_for_teacher($pdo, (int)$user['id']) : [];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf();
    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'upload_profile_photo') {
            flash('staff_announcement_notice', save_profile_photo($pdo, $user));
            redirect('staff_announcements.php?view=' . $announcementView);
        }
        if ($role !== 'teacher' || $action !== 'publish_teacher_announcement') throw new DomainException('Choose an available announcement action.');
        $classId = filter_var($_POST['class_id'] ?? null, FILTER_VALIDATE_INT);
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        if ($classId === false || $classId < 1) throw new DomainException('Choose the class that should receive this announcement.');
        if ($title === '' || mb_strlen($title, 'UTF-8') > 180) throw new DomainException('Enter an announcement title of 1 to 180 characters.');
        if ($body === '' || mb_strlen($body, 'UTF-8') > 10000) throw new DomainException('Enter an announcement message of 1 to 10,000 characters.');
        $published = teacher_announcement_publish($pdo, (int)$user['id'], (int)$classId, $title, $body);
        flash('staff_announcement_notice', 'Announcement sent to ' . $published['recipient_count'] . ' active learner' . ($published['recipient_count'] === 1 ? '' : 's') . '.');
        redirect('staff_announcements.php?view=class');
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable) {
        $error = 'The announcement could not be published. Please try again.';
    }
}
$announcementsReady = staff_announcements_schema_ready($pdo);
$selectedAnnouncement = null;
$announcements = [];
$selectedAnnouncementId = $announcementView === 'school' ? max(0, (int)($_GET['announcement_id'] ?? 0)) : 0;

if ($announcementsReady) {
    if ($selectedAnnouncementId > 0) {
        $markRead = $pdo->prepare('UPDATE school_head_announcement_recipients SET read_at = CURRENT_TIMESTAMP WHERE announcement_id = ? AND recipient_user_id = ? AND read_at IS NULL');
        $markRead->execute([$selectedAnnouncementId, $currentUserId]);
        $selectedQuery = $pdo->prepare('SELECT a.id, a.title, a.body, a.published_at, author.full_name AS author_name FROM school_head_announcements a JOIN school_head_announcement_recipients r ON r.announcement_id = a.id AND r.recipient_user_id = ? JOIN users author ON author.id = a.author_user_id WHERE a.id = ? LIMIT 1');
        $selectedQuery->execute([$currentUserId, $selectedAnnouncementId]);
        $selectedAnnouncement = $selectedQuery->fetch() ?: null;
    }
    $listQuery = $pdo->prepare('SELECT a.id, a.title, a.body, a.published_at, author.full_name AS author_name, r.read_at FROM school_head_announcement_recipients r JOIN school_head_announcements a ON a.id = r.announcement_id JOIN users author ON author.id = a.author_user_id WHERE r.recipient_user_id = ? ORDER BY a.published_at DESC, a.id DESC LIMIT 100');
    $listQuery->execute([$currentUserId]);
    $announcements = $listQuery->fetchAll();
}

$dashboardUrl = $role === 'subject_coordinator' ? 'subject_coordinator_dashboard.php?section=dashboard' : 'dashboard.php';
$pageInitials = initials((string)$user['full_name']);
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php if (in_array($role, ['teacher', 'subject_coordinator'], true)): ?><section class="division-masthead" aria-label="Schools Division of Southern Leyte"><div class="division-masthead-inner"><span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div></section><?php endif; ?>
<main class="dashboard-page teacher-portal-page staff-announcement-page" data-teacher-tool="staff-announcements" data-staff-announcement-inbox>
    <div class="wrap teacher-dashboard-wrap staff-announcement-wrap">
        <div class="teacher-workspace staff-announcements-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/staff_dashboard_sidebar.php'; ?>
            <div class="teacher-main<?= $role === 'subject_coordinator' ? ' subject-coordinator-main' : '' ?> staff-announcement-main">
                <div class="staff-announcement-heading"><p class="eyebrow"><?= $announcementView === 'class' ? 'CLASSROOM COMMUNICATION' : 'SCHOOL HEAD UPDATES' ?></p><h1><?= $announcementView === 'class' ? 'Class announcements' : 'Announcements' ?></h1><p><?= $announcementView === 'class' ? 'Share an update with learners in one of your classes.' : 'Updates shared with teachers and subject coordinators by the school head.' ?></p></div>
                <?php if ($role === 'teacher'): ?><nav class="staff-announcement-tabs" aria-label="Announcement views"><a href="<?= e(tab_url('staff_announcements.php?view=school')) ?>"<?= $announcementView === 'school' ? ' class="is-active" aria-current="page"' : '' ?>>School updates</a><a href="<?= e(tab_url('staff_announcements.php?view=class')) ?>"<?= $announcementView === 'class' ? ' class="is-active" aria-current="page"' : '' ?>>Class updates</a></nav><?php endif; ?>
                <?php if ($notice): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if ($announcementView === 'class' && $role === 'teacher'): ?>
                    <?php if (!$classAnnouncementsReady): ?>
                        <section class="dash-panel teacher-announcement-setup"><div><p class="eyebrow">SETUP REQUIRED</p><h2>Class announcements are not ready</h2><p>Run <code>database/migrate_teacher_attendance_workflow.sql</code>, <code>database/migrate_teacher_sf1_classes.sql</code>, then <code>database/migrate_teacher_announcements.sql</code>.</p></div></section>
                    <?php else: ?>
                        <div class="teacher-announcement-layout">
                            <section class="dash-panel teacher-announcement-compose" aria-labelledby="teacher-announcement-compose-title">
                                <div class="panel-heading"><div><p class="eyebrow">NEW UPDATE</p><h2 id="teacher-announcement-compose-title">Write an announcement</h2></div></div>
                                <?php if (!$teacherClasses): ?><div class="empty-state compact-empty"><b>No classes found</b><p>Set up a class roster before sending announcements.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster</a></div>
                                <?php else: ?>
                                    <form method="post" action="<?= e(tab_url('staff_announcements.php?view=class')) ?>" class="tool-form teacher-announcement-form">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="publish_teacher_announcement"><input type="hidden" name="announcement_view" value="class">
                                        <label>Class<select name="class_id" required><option value="">Choose a class</option><?php foreach ($teacherClasses as $class): $classLabel = teacher_subject_section_label((string)$class['grade_level'], (string)$class['section_name']) . ' · ' . (string)$class['class_name']; if (trim((string)($class['school_year'] ?? '')) !== '') $classLabel .= ' · ' . (string)$class['school_year']; $classLabel .= ' (' . (int)$class['learner_count'] . ' learners)'; ?><option value="<?= (int)$class['id'] ?>" <?= (int)$class['learner_count'] < 1 ? 'disabled' : '' ?>><?= e($classLabel) ?></option><?php endforeach; ?></select></label>
                                        <label>Title<input type="text" name="title" maxlength="180" required placeholder="e.g. Bring your science project tomorrow"></label>
                                        <label>Message<textarea name="body" rows="6" maxlength="10000" required placeholder="Write the update your learners need to know."></textarea></label>
                                        <p class="teacher-announcement-recipient-note">The announcement will be delivered to active learners currently enrolled in the selected class.</p>
                                        <button class="button button-primary" type="submit" <?= !array_filter($teacherClasses, static fn(array $class): bool => (int)$class['learner_count'] > 0) ? 'disabled' : '' ?>>Send announcement</button>
                                    </form>
                                <?php endif; ?>
                            </section>
                            <section class="dash-panel teacher-announcement-history" aria-labelledby="teacher-announcement-history-title">
                                <div class="panel-heading"><div><p class="eyebrow">SENT TO YOUR CLASSES</p><h2 id="teacher-announcement-history-title">Recent announcements</h2></div><span class="panel-count"><?= count($teacherAnnouncements) ?></span></div>
                                <?php if (!$teacherAnnouncements): ?><div class="empty-state compact-empty"><b>No announcements sent yet</b><p>Your class updates will appear here after you publish them.</p></div>
                                <?php else: ?><div class="teacher-announcement-history-list"><?php foreach ($teacherAnnouncements as $announcement): ?><article><div class="teacher-announcement-history-meta"><b><?= e($announcement['title']) ?></b><time datetime="<?= e(date(DATE_ATOM, strtotime((string)$announcement['published_at']))) ?>"><?= e(date('M j, Y · g:i A', strtotime((string)$announcement['published_at']))) ?></time></div><p><?= e(mb_strimwidth((string)$announcement['body'], 0, 180, '…', 'UTF-8')) ?></p><small><?= e(teacher_subject_section_label((string)$announcement['grade_level'], (string)$announcement['section_name']) . ' · ' . (string)$announcement['class_name']) ?> · Sent to <?= (int)$announcement['recipient_count'] ?> learner<?= (int)$announcement['recipient_count'] === 1 ? '' : 's' ?></small></article><?php endforeach; ?></div><?php endif; ?>
                            </section>
                        </div>
                    <?php endif; ?>
                <?php elseif (!$announcementsReady): ?>
                    <section class="dash-panel staff-announcement-setup"><span class="staff-announcement-setup-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 14v-4a2 2 0 0 1 2-2h3l8-4v16l-8-4H6a2 2 0 0 1-2-2Z"/><path d="m9 16 1.5 5h3L12 17"/></svg></span><div><h2>Announcement setup required</h2><p>Import <code>database/migrate_staff_announcements.sql</code> into <code>ischool_portal</code> to receive school head updates.</p></div></section>
                <?php else: ?>
                    <div class="staff-announcement-layout">
                        <section class="dash-panel staff-announcement-inbox" aria-labelledby="staff-announcement-inbox-title">
                            <div class="staff-announcement-section-heading"><div><p class="eyebrow">YOUR INBOX</p><h2 id="staff-announcement-inbox-title">School updates</h2></div><span class="staff-announcement-count"><?= count($announcements) ?></span></div>
                            <?php if ($announcements): ?><div class="staff-announcement-list">
                                <?php foreach ($announcements as $announcement): ?><a data-announcement-id="<?= (int)$announcement['id'] ?>" class="staff-announcement-list-item<?= (int)$announcement['id'] === $selectedAnnouncementId ? ' is-selected' : '' ?><?= $announcement['read_at'] === null ? ' is-unread' : '' ?>" href="<?= e(tab_url('staff_announcements.php?announcement_id=' . (int)$announcement['id'] . '#announcement-detail')) ?>"><span class="staff-announcement-list-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span><span class="staff-announcement-list-copy"><b><?= e($announcement['title']) ?></b><small><?= e(date('M j, Y · g:i A', strtotime($announcement['published_at']))) ?></small><span><?= e(mb_strimwidth((string)$announcement['body'], 0, 92, '…', 'UTF-8')) ?></span></span><?php if ($announcement['read_at'] === null): ?><i class="staff-announcement-unread-dot" aria-label="Unread"></i><?php endif; ?></a><?php endforeach; ?>
                            </div><?php else: ?><div class="staff-announcement-empty"><span class="staff-announcement-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span><b>No announcements yet</b><p>School head updates will appear here when they are published.</p></div><?php endif; ?>
                        </section>
                        <section class="dash-panel staff-announcement-detail" id="announcement-detail" aria-label="Announcement details">
                            <?php if ($selectedAnnouncement): ?><article><p class="eyebrow">FROM THE SCHOOL HEAD</p><h2><?= e($selectedAnnouncement['title']) ?></h2><div class="staff-announcement-meta"><span><?= e($selectedAnnouncement['author_name']) ?></span><time datetime="<?= e(date(DATE_ATOM, strtotime($selectedAnnouncement['published_at']))) ?>"><?= e(date('M j, Y · g:i A', strtotime($selectedAnnouncement['published_at']))) ?></time></div><div class="staff-announcement-body"><?= nl2br(e((string)$selectedAnnouncement['body'])) ?></div><span class="staff-announcement-read-state">Read</span></article>
                            <?php else: ?><div class="staff-announcement-detail-empty"><span class="staff-announcement-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 14v-4a2 2 0 0 1 2-2h3l8-4v16l-8-4H6a2 2 0 0 1-2-2Z"/><path d="m9 16 1.5 5h3L12 17"/></svg></span><b>Choose an announcement</b><p>Select a school update to read its full message.</p></div><?php endif; ?>
                        </section>
                    </div>
                <?php endif; ?>
                <p class="staff-announcement-signed-in"><span><?= e($pageInitials) ?></span>Signed in as <b><?= e($user['full_name']) ?></b> · <?= e(role_label($role)) ?></p>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
