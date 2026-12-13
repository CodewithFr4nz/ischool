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
   <div class="approved-tool-grid presentation-tool" data-teacher-presentation data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>" data-user-id="<?= e((string)$user['id']) ?>" data-plan-id="<?= e((string)$lessonPlanId) ?>" data-plan-title="<?= e((string)$lesson['title']) ?>" data-plan='<?= e(json_encode($lesson['content'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' data-saved-slides="<?= e(json_encode($savedStoryboard['slides'] ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-saved-at-ms="<?= (int)($savedStoryboard['updated_at_ms'] ?? 0) ?>" data-reviewed-at="<?= e((string)($savedStoryboard['reviewed_at'] ?? '')) ?>" data-existing-topics="<?= e(json_encode($existingPlanTopics, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-storage-ready="<?= $presentationStorageReady ? '1' : '0' ?>" data-worker-url="teacher-presentation-worker.js" data-logo-url="<?= e(tab_url('assets/images/southern-leyte-division-seal.jpg')) ?>" data-save-url="<?= e(tab_url('teacher_lesson_presentation_save.php')) ?>" data-topic-save-url="<?= e(tab_url('teacher_topic_progress_save.php')) ?>" data-topic-progress-url="<?= e(tab_url('teacher_topic_progress.php')) ?>" data-csrf-tab="<?= e(current_tab_id()) ?>" data-csrf-token="<?= e(csrf_token()) ?>">
     <div class="presentation-left-column">
      <section class="dash-panel approved-tool-panel presentation-controls">
     <div class="approved-tool-panel-heading"><div><p class="eyebrow"><?= $isDeckReview ? 'TOPIC SUGGESTIONS' : 'DESIGN YOUR DECK' ?></p><h2><?= $isDeckReview ? 'Choose an AI model' : 'Presentation settings' ?></h2><p><?= $isDeckReview ? 'Select a connected model to generate topic suggestions from the reviewed slides.' : 'Your selected AI model drafts the teaching storyboard; the Southern Leyte slide system applies the visual design.' ?></p></div></div>
     <fieldset class="teacher-ai-picker" data-ai-model-picker><legend>Choose AI provider and model</legend><label>Provider<select data-ai-picker-provider disabled><option>Loading connections…</option></select></label><label>Model<select data-ai-picker-model disabled><option>Loading models…</option></select></label><p data-ai-picker-status role="status" aria-live="polite">Loading your connected providers.</p><a class="teacher-ai-picker-manage" href="<?= e(tab_url('account_settings.php?section=ai')) ?>">Manage AI connections ↗</a></fieldset>
     <label>Number of slides<input type="number" min="5" max="12" value="8" data-pres-slide-count><small>Includes a hook, teaching visuals, practice, and a short check for understanding.</small></label>
     <label>Audience or teaching emphasis<textarea rows="3" data-pres-audience placeholder="For example: Grade 5 learners; use concrete examples, include partner practice, and end with an exit ticket."></textarea></label>
     <div class="presentation-theme-card"><span class="presentation-theme-mark" aria-hidden="true">SL</span><div><b>Southern Leyte classroom theme</b><small>Official Division seal · DepEd red · warm cream · navy and seal accents · 16:9 widescreen</small></div></div>
     <button type="button" class="button button-primary" data-pres-generate><?= $savedStoryboard ? 'Regenerate slide deck' : 'Design slide deck' ?></button><p class="approved-tool-muted" data-pres-status role="status" aria-live="polite">Generated decks save automatically to this lesson plan. Review accuracy, accessibility, and local branding before presenting.</p>
     <div class="presentation-download-actions"><button type="button" class="button button-quiet" data-pres-add-slide>Add slide</button><button type="button" class="button button-quiet" data-pres-download disabled>Download PowerPoint (.pptx)</button></div>
     <small class="approved-tool-muted" data-pres-autosave-status role="status" aria-live="polite"><?= $presentationStorageReady ? ($savedStoryboard ? 'Saved to this lesson plan. Your edits will save automatically.' : 'Your slide deck will save automatically to this lesson plan.') : 'Run database/migrate_teacher_presentation_autosave.sql to enable system saving.' ?></small><button type="button" class="button button-quiet" data-pres-retry-save hidden>Retry system save</button>
    </section>
      <section class="dash-panel approved-tool-panel presentation-review-panel"><div class="approved-tool-panel-heading"><div><p class="eyebrow">TOPIC PROGRESS</p><h2>Review and organize this deck</h2><p>Review the saved slides first. Then create topic suggestions for this lesson plan.</p></div></div><div class="presentation-review-actions"><button type="button" class="button button-quiet" data-pres-mark-reviewed hidden>Mark Deck Reviewed</button><button type="button" class="button button-primary" data-pres-create-topics hidden disabled>Create topics from deck</button></div><p class="approved-tool-muted" data-pres-review-status role="status" aria-live="polite"></p><div class="presentation-topic-suggestions" data-pres-topic-suggestions hidden></div></section>
     </div>
    <section class="dash-panel approved-tool-panel presentation-preview-panel"><div class="approved-tool-panel-heading"><div><p class="eyebrow"><?= $isDeckReview ? 'SAVED DECK REVIEW' : 'EDITABLE SLIDE PREVIEW' ?></p><h2><?= $isDeckReview ? 'Review the saved slides' : 'Slide storyboard' ?></h2><p><?= $isDeckReview ? 'Check the slide content and adjust wording, visuals, or speaker notes before marking the deck reviewed.' : 'Change each layout, visual brief, slide text, or speaker notes before export.' ?></p></div><span data-pres-count class="panel-count">0 slides</span></div><nav class="presentation-pagination" data-pres-pagination hidden aria-label="Slide storyboard pagination"><button type="button" class="button button-quiet" data-pres-prev disabled>← Previous</button><span aria-live="polite">Slide <b data-pres-page-current>0</b> of <b data-pres-page-total>0</b></span><button type="button" class="button button-quiet" data-pres-next disabled>Next →</button></nav><div class="presentation-generation-progress" data-pres-generation-progress hidden aria-busy="false"><div class="presentation-generation-spinner" aria-hidden="true"><span></span></div><p class="eyebrow">AI SLIDE DECK GENERATION</p><b data-pres-generation-title role="status" aria-live="polite">Preparing your slide brief</b><p class="presentation-generation-detail" data-pres-generation-detail></p><div class="presentation-generation-context"><span class="eyebrow">LESSON AND CLASS PROFILE</span><strong data-pres-generation-summary></strong><small data-pres-generation-emphasis></small></div><ol class="presentation-generation-steps" aria-label="Slide deck generation steps"><li data-pres-generation-step="prepare">Prepare the lesson and class profile</li><li data-pres-generation-step="generate">Connect to the selected provider and draft slides</li><li data-pres-generation-step="check">Check slide count, layouts, and notes</li><li data-pres-generation-step="preview">Load the editable storyboard</li></ol><small class="presentation-generation-note">The selected provider does not provide a drafting percentage. You can continue to other dashboard pages while this request runs; the editable storyboard is saved in your system for this lesson plan.</small></div><div class="presentation-slides" data-pres-slides><div class="presentation-empty">Design a slide deck from this saved lesson plan to begin.</div></div><small class="approved-tool-source-note">The PowerPoint includes the Division banner, a consistent Southern Leyte palette, editable diagrams and text, slide numbers, and speaker notes. The class profile informs group activities without putting learner names or individual scores in the deck.</small></section>
   </div>
  <?php endif; ?>
   </div>
  </div>
 </div>
</main>
<script defer src="assets/js/teacher-presentation.js?v=<?= filemtime(dirname(__DIR__, 2) . '/assets/js/teacher-presentation.js') ?>"></script>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
