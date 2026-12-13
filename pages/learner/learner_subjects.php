<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/learner_subjects_data.php';
require_once dirname(__DIR__, 2) . '/includes/profile_photo.php';

$user = require_login();
if (($user['role'] ?? '') !== 'learner') redirect('dashboard.php');

$pdo = db();
$activeUser = $pdo->prepare("SELECT role, status, profile_photo FROM users WHERE id = ?");
$activeUser->execute([(int)$user['id']]);
$activeUserState = $activeUser->fetch(PDO::FETCH_ASSOC);
if (!$activeUserState || $activeUserState['role'] !== 'learner' || $activeUserState['status'] !== 'active') {
    logout_current_tab();
    redirect('login.php');
}
$user['profile_photo'] = $activeUserState['profile_photo'] ?? null;
set_current_user($user);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ((string)($_POST['action'] ?? '') !== 'upload_profile_photo') throw new DomainException('Choose a profile photo to upload.');
        flash('notice', save_profile_photo($pdo, $user));
        redirect(tab_url('learner_subjects.php'));
    } catch (DomainException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        $error = 'Your profile photo could not be saved. Try again.';
    }
}

$learnerSubjects = learner_subjects_for($pdo, (int)$user['id']);
$subjectCategoryDefinitions = [
    'math' => ['label' => 'Math', 'keywords' => ['math', 'algebra', 'geometry', 'statistics']],
    'english' => ['label' => 'English', 'keywords' => ['english', 'reading', 'communication']],
    'filipino' => ['label' => 'Filipino', 'keywords' => ['filipino', 'tagalog', 'mother tongue', 'mtb-mle']],
    'social-science' => ['label' => 'Social Science', 'keywords' => ['araling panlipunan', 'social science', 'social studies', 'history', 'geography', 'economics', 'civics']],
    'science' => ['label' => 'Science', 'keywords' => ['science', 'biology', 'chemistry', 'physics', 'astronomy']],
    'mapeh' => ['label' => 'MAPEH', 'keywords' => ['mapeh', 'music', 'arts', 'physical education', 'health']],
    'tle' => ['label' => 'TLE', 'keywords' => ['tle', 'technology', 'livelihood', 'home economics', 'ict', 'computer']],
    'values' => ['label' => 'Values', 'keywords' => ['values education', 'esp']],
];
$subjectCategoryFor = static function (string $subjectName) use ($subjectCategoryDefinitions): array {
    $normalizedName = mb_strtolower(trim($subjectName));
    foreach ($subjectCategoryDefinitions as $key => $definition) {
        foreach ($definition['keywords'] as $keyword) {
            if (str_contains($normalizedName, $keyword)) return ['key' => $key, 'label' => $definition['label']];
        }
    }
    return ['key' => 'other', 'label' => 'Other'];
};
$subjectCategories = [];
foreach ($learnerSubjects as &$learnerSubject) {
    $category = $subjectCategoryFor((string)$learnerSubject['subject_name']);
    $learnerSubject['category_key'] = $category['key'];
    $learnerSubject['category_label'] = $category['label'];
    $subjectCategories[$category['key']] = $category['label'];
}
unset($learnerSubject);
$subjectCategoryOrder = array_merge(array_keys($subjectCategoryDefinitions), ['other']);
uksort($subjectCategories, static fn(string $left, string $right): int => array_search($left, $subjectCategoryOrder, true) <=> array_search($right, $subjectCategoryOrder, true));
$subjectIcons = [
    'math' => '<svg viewBox="0 0 24 24"><rect x="4" y="3" width="16" height="18" rx="3"/><path d="M8 7h8M8 11h2m4 0h2M8 15h2m4 0h2M8 18h2m4 0h2"/></svg>',
    'english' => '<svg viewBox="0 0 24 24"><path d="M3 5.5c3-1.5 6-.8 9 1v14c-3-1.8-6-2.5-9-1v-14Zm18 0c-3-1.5-6-.8-9 1v14c3-1.8 6-2.5 9-1v-14Z"/><path d="M6 10h3m-3 3h3m6-3h3m-3 3h3"/></svg>',
    'filipino' => '<svg viewBox="0 0 24 24"><path d="M4 5.5h12a3 3 0 0 1 3 3v5a3 3 0 0 1-3 3h-5l-4 3v-3H7a3 3 0 0 1-3-3v-8Z"/><path d="M8 10h7m-7 3h4"/></svg>',
    'social-science' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3.5 12h17M12 3a14 14 0 0 1 0 18m0-18a14 14 0 0 0 0 18"/></svg>',
    'science' => '<svg viewBox="0 0 24 24"><path d="M9 3h6m-5 0v6l-5 8.5A2.4 2.4 0 0 0 7.1 21h9.8a2.4 2.4 0 0 0 2.1-3.5L14 9V3"/><path d="M7.5 16h9"/></svg>',
    'mapeh' => '<svg viewBox="0 0 24 24"><path d="M4 19 15.5 4.5a2.1 2.1 0 0 1 3 3L7 22H4v-3Z"/><path d="m13 7 4 3M5 16l3 3"/></svg>',
    'tle' => '<svg viewBox="0 0 24 24"><path d="M14.5 6.5a5 5 0 0 0-6.4 6.4L3 18l3 3 5.1-5.1a5 5 0 0 0 6.4-6.4l-3 3-3-3 3-3Z"/></svg>',
    'values' => '<svg viewBox="0 0 24 24"><path d="M12 21s-8-4.4-8-11a4.5 4.5 0 0 1 8-2.9A4.5 4.5 0 0 1 20 10c0 6.6-8 11-8 11Z"/></svg>',
    'other' => '<svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg>',
];
$notice = flash('notice');
$pageTitle = 'My Subjects';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span>
        <div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div>
    </div>
</section>
<main class="dashboard-page teacher-portal-page" data-learner-page="subjects">
    <div class="wrap teacher-dashboard-wrap">
        <section class="learner-subjects-welcome" aria-labelledby="learner-subjects-welcome-title">
            <div class="learner-subjects-welcome-copy">
                <p class="eyebrow">MY LEARNING</p>
                <h1 id="learner-subjects-welcome-title">Course List</h1>
                <p>Choose a subject and discover what you’ll learn in your classroom.</p>
            </div>
            <img class="learner-subjects-welcome-art" src="assets/images/learner-course-list.svg" alt="" width="300" height="190" fetchpriority="high">
        </section>
        <div class="teacher-workspace learner-workspace">
            <?php include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
                <?php if ($notice): ?><div class="portal-flash" role="status"><?= e($notice) ?></div><?php endif; ?>
                <?php if ($error): ?><div class="portal-flash portal-flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <section class="dash-section learner-subjects-section learner-subject-library" data-learner-subjects data-learner-id="<?= (int)$user['id'] ?>">
                    <?php if (!$learnerSubjects): ?>
                        <div class="learner-subjects-empty">
                            <span class="learner-subject-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span>
                            <div><b>No subjects linked yet</b><p>Subjects assigned to your enrolled classroom will appear here.</p></div>
                        </div>
                    <?php else: ?>
                        <div class="learner-subject-filters" role="group" aria-label="Filter subjects by learning area" data-subject-filters>
                            <button class="learner-subject-filter is-active" type="button" data-subject-filter="all" aria-pressed="true">All</button>
                            <?php foreach ($subjectCategories as $categoryKey => $categoryLabel): ?>
                                <button class="learner-subject-filter" type="button" data-subject-filter="<?= e($categoryKey) ?>" aria-pressed="false"><?= e($categoryLabel) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <p class="learner-subject-filter-status" data-subject-filter-status aria-live="polite"><?= count($learnerSubjects) ?> <?= count($learnerSubjects) === 1 ? 'subject' : 'subjects' ?></p>
                        <div class="learner-subject-grid learner-subject-list" data-subject-list>
                            <?php foreach ($learnerSubjects as $subject): ?>
                                <article class="learner-subject-card learner-subject-list-card" data-subject-card data-subject-category="<?= e($subject['category_key']) ?>">
                                    <span class="learner-subject-icon" data-subject-icon="<?= e($subject['category_key']) ?>" aria-hidden="true"><?= $subjectIcons[$subject['category_key']] ?? $subjectIcons['other'] ?></span>
                                    <div class="learner-subject-content">
                                        <h3><?= e($subject['subject_name']) ?></h3>
                                        <p><?= e(teacher_subject_section_label((string)$subject['grade_level'], (string)$subject['section_name'])) ?> <span aria-hidden="true">·</span> <?= e($subject['teacher_name']) ?></p>
                                        <?php if (trim((string)($subject['description'] ?? '')) !== ''): ?><small><?= e($subject['description']) ?></small><?php endif; ?>
                                    </div>
                                    <button class="learner-subject-bookmark" type="button" data-subject-bookmark data-subject-id="<?= (int)$subject['id'] ?>" data-subject-name="<?= e($subject['subject_name']) ?>" aria-label="Save <?= e($subject['subject_name']) ?> to saved subjects" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4.75A1.75 1.75 0 0 1 7.75 3h8.5A1.75 1.75 0 0 1 18 4.75V21l-6-3.9L6 21V4.75Z"/></svg></button>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <p class="learner-subject-no-matches" data-subject-no-matches hidden>No subjects in this learning area yet.</p>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>
</main>
<script defer src="assets/js/learner-subjects.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/learner-subjects.js') ?>"></script>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
