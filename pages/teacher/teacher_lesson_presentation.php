<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_approved_lesson_tools.php';
require_once dirname(__DIR__, 2) . '/includes/learner_assessment_delivery.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_topic_progress.php';
$user = require_login();
if (($user['role'] ?? '') !== 'teacher') redirect('dashboard.php');
$pdo = db();
$accountQuery = $pdo->prepare("SELECT id, full_name, role, status FROM users WHERE id = ? LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$account = $accountQuery->fetch();
if (!$account || $account['role'] !== 'teacher' || $account['status'] !== 'active') { logout_current_tab(); redirect('login.php'); }
$user = array_merge($user, $account);
$role = (string)$user['role'];
$isDeckReview = ($_GET['mode'] ?? '') === 'review';
$returnToTopicProgress = $isDeckReview || ($_GET['return_to'] ?? '') === 'topic_progress';
$staffDashboardSidebarActive = $returnToTopicProgress ? 'topic-progress' : 'lesson-plans';
$lessonPlanId = (int)($_GET['lesson_plan_id'] ?? 0);
$lesson = teacher_get_lesson_for_presentation($pdo, (int)$user['id'], $lessonPlanId);
$presentationStorageReady = teacher_lesson_presentation_storage_ready($pdo);
$savedStoryboard = $presentationStorageReady ? teacher_lesson_presentation_saved_storyboard($pdo, (int)$user['id'], $lessonPlanId) : null;
$existingPlanTopics = [];
if ($lesson && teacher_lesson_plan_progress_schema_ready($pdo)) {
    teacher_lesson_plan_topics_ensure_defaults($pdo, (int)$user['id']);
    $topicQuery = $pdo->prepare('SELECT topic FROM teacher_lesson_plan_topics WHERE lesson_plan_id = ? ORDER BY topic_order, id');
    $topicQuery->execute([$lessonPlanId]);
    $existingPlanTopics = array_values(array_filter(array_map('strval', $topicQuery->fetchAll(PDO::FETCH_COLUMN))));
}
$pageTitle = $isDeckReview ? 'Review slide deck' : 'Create teaching slides';
$workflowLabels = [
    'approved' => 'School-head approved',
    'school_head_review' => 'Waiting for school-head approval',
    'coordinator_review' => 'Under coordinator review',
    'teacher_revision' => 'Returned for teacher revision',
    'draft' => 'Teacher draft',
];
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
 <div class="division-masthead-inner"><span class="division-masthead-seal"><img src="<?= e(tab_url('assets/images/southern-leyte-division-seal.jpg')) ?>" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div>
</section>
<main class="dashboard-page teacher-portal-page approved-tool-page presentation-page<?= $isDeckReview ? ' presentation-review-mode' : '' ?>" data-teacher-tool="presentation">
 <div class="dash-topline"><div class="wrap teacher-dash-top-inner"><span><i class="live-dot"></i> Teacher workspace</span><span><?= e(date('l, F j, Y')) ?></span></div></div>
 <div class="wrap teacher-dashboard-wrap">
  <div class="teacher-workspace presentation-workspace">
   <?php include dirname(__DIR__, 2) . '/includes/staff_dashboard_sidebar.php'; ?>
   <div class="teacher-main presentation-main">
  <div class="presentation-page-heading">
   <div class="teacher-tool-page-heading"><p class="eyebrow"><?= $isDeckReview ? 'TOPIC PROGRESS · DECK REVIEW' : 'DEPED SOUTHERN LEYTE · CLASSROOM DESIGN' ?></p><h1><?= $isDeckReview ? 'Review slide deck' : 'Create teaching slides' ?></h1><p><?= $isDeckReview ? 'Review the saved slides, then generate and select lesson topics from the deck.' : 'Turn the lesson into a clear, learner-ready PowerPoint. It saves to this lesson plan automatically; download a copy whenever you need one.' ?></p></div>
   <a class="presentation-page-back" href="<?= e(tab_url($returnToTopicProgress ? 'teacher_topic_progress.php' : 'teacher_lessons.php?view_ilaw=' . $lessonPlanId)) ?>" title="<?= $returnToTopicProgress ? 'Back to Topic Progress' : 'Back to lesson plan' ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M19 12H5m0 0 6-6m-6 6 6 6"/></svg><span><?= $returnToTopicProgress ? 'Back to Topic Progress' : 'Back to lesson plan' ?></span></a>
  </div>
  <?php if (!$lesson): ?><section class="dash-panel approved-tool-panel"><h2>Saved lesson plan required</h2><p>Save a lesson plan first, then create a slide deck from your teacher dashboard.</p><a class="button button-primary" href="<?= e(tab_url('teacher_lessons.php')) ?>">My lesson plans</a></section>
  <?php else: $workflowStatus = (string)($lesson['workflow_status'] ?? 'draft'); $workflowLabel = $workflowLabels[$workflowStatus] ?? 'Teacher draft'; ?>
   <section class="dash-panel presentation-brand-card"><img src="<?= e(tab_url('assets/images/southern-leyte-division-seal.jpg')) ?>" alt="Department of Education, Schools Division of Southern Leyte"><div><p class="eyebrow">SCHOOLS DIVISION OF SOUTHERN LEYTE</p><h2><?= e((string)$lesson['title']) ?></h2><p><?= e((string)$lesson['subject']) ?> · <?= e((string)$lesson['grade_level']) ?> · <?= e((string)$lesson['topic']) ?></p></div><span class="ilaw-workflow-badge ilaw-workflow-<?= e($workflowStatus) ?>"><?= e($workflowLabel) ?></span></section>
   <div class="approved-tool-grid presentation-tool" data-teacher-presentation data-user-id="<?= e((string)$user['id']) ?>" data-plan-id="<?= e((string)$lessonPlanId) ?>" data-plan-title="<?= e((string)$lesson['title']) ?>" data-plan='<?= e(json_encode($lesson['content'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' data-saved-slides="<?= e(json_encode($savedStoryboard['slides'] ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-saved-at-ms="<?= (int)($savedStoryboard['updated_at_ms'] ?? 0) ?>" data-reviewed-at="<?= e((string)($savedStoryboard['reviewed_at'] ?? '')) ?>" data-existing-topics="<?= e(json_encode($existingPlanTopics, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-storage-ready="<?= $presentationStorageReady ? '1' : '0' ?>" data-logo-url="<?= e(tab_url('assets/images/southern-leyte-division-seal.jpg')) ?>" data-save-url="<?= e(tab_url('teacher_lesson_presentation_save.php')) ?>" data-topic-save-url="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" data-topic-progress-url="<?= e(tab_url('teacher_topic_progress.php')) ?>" data-csrf-tab="<?= e(current_tab_id()) ?>" data-csrf-token="<?= e(csrf_token()) ?>">
     <div class="presentation-left-column">
      <section class="dash-panel approved-tool-panel presentation-controls">
     <div class="approved-tool-panel-heading"><div><p class="eyebrow"><?= $isDeckReview ? 'TOPIC PROGRESS' : 'DESIGN YOUR DECK' ?></p><h2><?= $isDeckReview ? 'Choose topics from this deck' : 'Presentation settings' ?></h2><p><?= $isDeckReview ? 'After reviewing the deck, select editable topic titles and source slides for Topic Progress.' : 'Build slides from the approved lesson, edit the text and speaker notes, then download the PowerPoint.' ?></p></div></div>
     <?php if ($workflowStatus === 'approved' && !$isDeckReview): ?><button class="button button-primary" type="button" data-pres-from-lesson>Build slides from approved lesson</button><?php endif; ?>
     <div class="presentation-theme-card"><span class="presentation-theme-mark" aria-hidden="true">SL</span><div><b>Southern Leyte classroom theme</b><small>Official Division seal · DepEd red · warm cream · navy and seal accents · 16:9 widescreen</small></div></div>
     <p class="approved-tool-muted" data-pres-status role="status" aria-live="polite">Slide changes save automatically to this lesson plan. Review accuracy, accessibility, and local branding before presenting.</p>
     <div class="presentation-download-actions"><button type="button" class="button button-quiet" data-pres-add-slide>Add slide</button><button type="button" class="button button-quiet" data-pres-download disabled>Download PowerPoint (.pptx)</button><button type="button" class="button button-quiet" data-pres-print-pdf disabled>Print / Save as PDF</button></div>
     <small class="approved-tool-muted" data-pres-autosave-status role="status" aria-live="polite"><?= $presentationStorageReady ? ($savedStoryboard ? 'Saved to this lesson plan. Your edits will save automatically.' : 'Your slide deck will save automatically to this lesson plan.') : 'Run database/migrate_teacher_presentation_autosave.sql to enable system saving.' ?></small><button type="button" class="button button-quiet" data-pres-retry-save hidden>Retry system save</button>
    </section>
      <section class="dash-panel approved-tool-panel presentation-review-panel"><div class="approved-tool-panel-heading"><div><p class="eyebrow">TOPIC PROGRESS</p><h2>Review and organize this deck</h2><p>Review the saved slides, then select slide titles and ranges to add as tracked topics.</p></div></div><div class="presentation-review-actions"><button type="button" class="button button-quiet" data-pres-mark-reviewed hidden>Mark Deck Reviewed</button><button type="button" class="button button-primary" data-pres-create-topics hidden disabled>Select topics from deck</button></div><p class="approved-tool-muted" data-pres-review-status role="status" aria-live="polite"></p><div class="presentation-topic-suggestions" data-pres-topic-suggestions hidden></div></section>
     </div>
    <section class="dash-panel approved-tool-panel presentation-preview-panel"><div class="approved-tool-panel-heading"><div><p class="eyebrow"><?= $isDeckReview ? 'SAVED DECK REVIEW' : 'EDITABLE SLIDE PREVIEW' ?></p><h2><?= $isDeckReview ? 'Review the saved slides' : 'Slide storyboard' ?></h2><p><?= $isDeckReview ? 'Check the slide content and adjust wording, visuals, or speaker notes before marking the deck reviewed.' : 'Change each layout, visual brief, slide text, or speaker notes before export.' ?></p></div><span data-pres-count class="panel-count">0 slides</span></div><nav class="presentation-pagination" data-pres-pagination hidden aria-label="Slide storyboard pagination"><button type="button" class="button button-quiet" data-pres-prev disabled>← Previous</button><span aria-live="polite">Slide <b data-pres-page-current>0</b> of <b data-pres-page-total>0</b></span><button type="button" class="button button-quiet" data-pres-next disabled>Next →</button></nav><div class="presentation-slides" data-pres-slides><div class="presentation-empty">Build a slide deck from this approved lesson to begin.</div></div><small class="approved-tool-source-note">The PowerPoint includes the Division banner, a consistent Southern Leyte palette, editable diagrams and text, slide numbers, and speaker notes. Review all details before presenting.</small></section>
   </div>
  <?php endif; ?>
   </div>
  </div>
 </div>
</main>
<script defer src="assets/js/teacher-guided.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/teacher-guided.js') ?>"></script><script defer src="assets/js/teacher-presentation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/teacher-presentation.js') ?>"></script>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
