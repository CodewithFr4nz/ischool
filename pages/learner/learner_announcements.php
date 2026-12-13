<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_announcements.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_subject_setup.php';

$user = require_login();
if (($user['role'] ?? '') !== 'learner') redirect('dashboard.php');

$pdo = db();
$accountQuery = $pdo->prepare("SELECT id, full_name, gender, email, profile_photo, role, status FROM users WHERE id = ? AND role = 'learner' LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$account = $accountQuery->fetch(PDO::FETCH_ASSOC);
if (!$account || $account['status'] !== 'active') {
    logout_current_tab();
    redirect('login.php');
}
$user = array_merge($user, $account);
set_current_user($user);

$announcementsReady = teacher_announcements_schema_ready($pdo);
$selectedAnnouncementId = max(0, (int)($_GET['announcement_id'] ?? 0));
if ($announcementsReady && $selectedAnnouncementId > 0) {
    teacher_announcement_mark_read($pdo, (int)$user['id'], $selectedAnnouncementId);
}
$announcements = $announcementsReady ? teacher_announcements_for_learner($pdo, (int)$user['id']) : [];
$selectedAnnouncement = $announcementsReady && $selectedAnnouncementId > 0
    ? teacher_announcement_for_learner($pdo, (int)$user['id'], $selectedAnnouncementId)
    : null;

$pageTitle = 'Teacher announcements';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page learner-announcement-page" data-learner-announcement-inbox>
    <div class="dash-topline"><div class="wrap teacher-dash-top-inner"><span><i class="live-dot"></i> Updates from your teachers</span><span><?= date('l, F j, Y') ?></span></div></div>
    <div class="wrap teacher-dashboard-wrap learner-announcement-wrap">
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
        <div class="learner-announcement-heading">
            <div><p class="eyebrow">YOUR CLASSROOM</p><h1>Teacher announcements</h1><p>Important updates shared with your classes.</p></div>
            <a class="button button-quiet" href="<?= e(tab_url('dashboard.php')) ?>">Back to dashboard</a>
        </div>
        <?php if (!$announcementsReady): ?>
            <section class="dash-panel teacher-announcement-setup"><div><p class="eyebrow">ANNOUNCEMENTS UNAVAILABLE</p><h2>Teacher announcements are not set up yet</h2><p>Once your school installs the teacher announcement migration, class updates will appear here.</p></div></section>
        <?php else: ?>
            <div class="learner-announcement-layout">
                <section class="dash-panel learner-announcement-inbox" aria-labelledby="learner-announcement-inbox-title">
                    <div class="panel-heading"><div><p class="eyebrow">YOUR INBOX</p><h2 id="learner-announcement-inbox-title">Class updates</h2></div><span class="panel-count"><?= count($announcements) ?></span></div>
                    <?php if ($announcements): ?><div class="learner-announcement-list">
                        <?php foreach ($announcements as $announcement): ?><a data-teacher-announcement-id="<?= (int)$announcement['id'] ?>" class="learner-announcement-list-item<?= $announcement['read_at'] === null ? ' is-unread' : '' ?><?= (int)$announcement['id'] === $selectedAnnouncementId ? ' is-selected' : '' ?>" href="<?= e(tab_url('learner_announcements.php?announcement_id=' . (int)$announcement['id'] . '#announcement-detail')) ?>"><span class="learner-announcement-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span><span class="learner-announcement-copy"><b><?= e($announcement['title']) ?></b><small><?= e($announcement['teacher_name']) ?> · <?= e(date('M j, Y · g:i A', strtotime((string)$announcement['published_at']))) ?></small><span><?= e(mb_strimwidth((string)$announcement['body'], 0, 92, '…', 'UTF-8')) ?></span></span><?php if ($announcement['read_at'] === null): ?><i class="learner-announcement-unread-dot" aria-label="Unread"></i><?php endif; ?></a><?php endforeach; ?>
                    </div><?php else: ?><div class="learner-announcement-empty"><span class="learner-announcement-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span><b>No class announcements yet</b><p>Updates shared by your teachers will appear here.</p></div><?php endif; ?>
                </section>
                <section class="dash-panel learner-announcement-detail" id="announcement-detail" aria-label="Announcement details">
                    <?php if ($selectedAnnouncement): ?><article><p class="eyebrow">FROM YOUR TEACHER</p><h2><?= e($selectedAnnouncement['title']) ?></h2><div class="learner-announcement-meta"><b><?= e($selectedAnnouncement['teacher_name']) ?></b><span><?= e(teacher_subject_section_label((string)$selectedAnnouncement['grade_level'], (string)$selectedAnnouncement['section_name']) . ' · ' . (string)$selectedAnnouncement['class_name']) ?></span><time datetime="<?= e(date(DATE_ATOM, strtotime((string)$selectedAnnouncement['published_at']))) ?>"><?= e(date('M j, Y · g:i A', strtotime((string)$selectedAnnouncement['published_at']))) ?></time></div><div class="learner-announcement-body"><?= nl2br(e((string)$selectedAnnouncement['body'])) ?></div><span class="learner-announcement-read-state">Read</span></article>
                    <?php else: ?><div class="learner-announcement-detail-empty"><span class="learner-announcement-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 14v-4a2 2 0 0 1 2-2h3l8-4v16l-8-4H6a2 2 0 0 1-2-2Z"/><path d="m9 16 1.5 5h3L12 17m8-8 2-2m-2 9 2 2"/></svg></span><b>Choose an announcement</b><p>Select a class update to read the full message.</p></div><?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
