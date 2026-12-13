<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_research_projects.php';
require_once dirname(__DIR__, 2) . '/includes/profile_photo.php';

$user = require_login();
if (($user['role'] ?? '') !== 'learner') redirect('dashboard.php');
$pdo = db();
$active = $pdo->prepare("SELECT role, status, profile_photo FROM users WHERE id = ? LIMIT 1");
$active->execute([(int)$user['id']]);
$activeUser = $active->fetch(PDO::FETCH_ASSOC);
if (!$activeUser || $activeUser['role'] !== 'learner' || $activeUser['status'] !== 'active') {
    logout_current_tab();
    redirect('login.php');
}
$user['profile_photo'] = $activeUser['profile_photo'] ?? null;
set_current_user($user);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ((string)($_POST['action'] ?? '') !== 'upload_profile_photo') throw new DomainException('Choose a profile photo to upload.');
        flash('notice', save_profile_photo($pdo, $user));
        redirect(tab_url('learner_shared_resources.php'));
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable) {
        $error = 'Your profile photo could not be saved. Try again.';
    }
}
$resources = teacher_research_schema_ready($pdo) ? teacher_research_learner_documents($pdo, (int)$user['id']) : [];
$notice = flash('notice');
$pageTitle = 'Learning Resources';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner"><span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="resources">
    <div class="wrap teacher-dashboard-wrap">
        <div class="teacher-tool-page-heading"><p class="eyebrow">MY LEARNING</p><h2>Learning resources</h2><p>Files your teachers shared with your enrolled classes.</p></div>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main research-learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if (!teacher_research_schema_ready($pdo)): ?>
                    <section class="dash-panel research-empty"><div class="research-empty-icon" aria-hidden="true">&#128196;</div><div><b>Resources are not set up yet</b><p>Shared class resources will appear here after the school portal update is applied.</p></div></section>
                <?php elseif (!$resources): ?>
                    <section class="dash-panel research-empty"><div class="research-empty-icon" aria-hidden="true">&#128218;</div><div><b>No class resources yet</b><p>When a teacher shares a file with your class, it will be available here.</p></div></section>
                <?php else: ?>
                    <div class="research-resource-grid">
                        <?php foreach ($resources as $resource): ?>
                            <article class="dash-panel research-resource-card">
                                <div class="research-resource-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/></svg></div>
                                <div class="research-resource-copy"><span class="research-category-pill"><?= e($resource['category']) ?></span><h3><?= e($resource['title']) ?></h3><p><?= e(($resource['grade_level'] ? 'Grade ' . $resource['grade_level'] . ' · ' : '') . $resource['class_name']) ?></p><?php if (trim((string)($resource['description'] ?? '')) !== ''): ?><small><?= e($resource['description']) ?></small><?php endif; ?><span class="research-resource-meta">Shared by <?= e($resource['teacher_name']) ?> · <?= e(teacher_research_format_size((int)$resource['file_size'])) ?></span></div>
                                <a class="button button-primary research-resource-download" href="<?= e(tab_url('teacher_research_file.php?document=' . (int)$resource['id'])) ?>" download>Download file <span aria-hidden="true">&#8599;</span></a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
