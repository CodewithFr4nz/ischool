<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_approved_lesson_tools.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_sf1_classes.php';
$user = require_login();
if (($user['role'] ?? '') !== 'teacher') redirect('dashboard.php');
$pdo = db();
$accountQuery = $pdo->prepare("SELECT id, full_name, role, status FROM users WHERE id = ? LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$account = $accountQuery->fetch();
if (!$account || $account['role'] !== 'teacher' || $account['status'] !== 'active') { logout_current_tab(); redirect('login.php'); }
$user = array_merge($user, $account);
$lessonPlanId = (int)($_GET['lesson_plan_id'] ?? $_POST['lesson_plan_id'] ?? 0);
$lesson = teacher_get_approved_lesson($pdo, (int)$user['id'], $lessonPlanId);
$schemaReady = teacher_lesson_tos_schema_ready($pdo);
$error = '';
$notice = '';
$savedData = null;
if (!$lesson) $error = 'This tool is available only to the teacher who owns a school-head-approved lesson plan.';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (!$lesson) throw new DomainException($error);
        if (!$schemaReady) throw new DomainException('Apply database/migrate_approved_lesson_tools.sql to save a TOS.');
        if ((string)($_POST['action'] ?? '') !== 'save_teacher_lesson_tos') throw new DomainException('The requested TOS action is not available.');
        $savedData = teacher_lesson_tos_validate((string)($_POST['tos_payload'] ?? ''));
        $json = json_encode($savedData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $save = $pdo->prepare('INSERT INTO teacher_lesson_tos (teacher_id, lesson_plan_id, tos_json) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE tos_json = VALUES(tos_json)');
        $save->execute([(int)$user['id'], $lessonPlanId, $json]);
        $notice = 'Table of Specifications saved.';
    } catch (DomainException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable) {
        $error = 'The TOS could not be saved. Refresh the page and try again.';
    }
}
if (!$savedData && $schemaReady && $lesson) {
    $stored = $pdo->prepare('SELECT tos_json FROM teacher_lesson_tos WHERE teacher_id = ? AND lesson_plan_id = ? LIMIT 1');
    $stored->execute([(int)$user['id'], $lessonPlanId]);
    $storedJson = $stored->fetchColumn();
    if (is_string($storedJson)) {
        $decoded = json_decode($storedJson, true);
        if (is_array($decoded)) $savedData = $decoded;
    }
}
$meta = $lesson['content']['meta'] ?? [];
$defaultCompetencies = [];
if ($savedData) $defaultCompetencies = $savedData['competencies'] ?? [];
elseif (trim((string)($meta['competency'] ?? '')) !== '') $defaultCompetencies[] = ['competency' => (string)$meta['competency'], 'code' => '', 'days' => max(1, count($lesson['content']['sessions'] ?? []))];
else {
    foreach (($lesson['content']['sessions'] ?? []) as $session) foreach (($session['objectives'] ?? []) as $objective) {
        $objective = trim((string)$objective);
        if ($objective !== '' && !in_array($objective, array_column($defaultCompetencies, 'competency'), true)) $defaultCompetencies[] = ['competency' => $objective, 'code' => '', 'days' => 1];
    }
}
if (!$defaultCompetencies) $defaultCompetencies = [['competency' => '', 'code' => '', 'days' => 1]];
$schoolProfile = teacher_sf1_classes_schema_ready($pdo) ? teacher_sf1_school_profile($pdo, (int)$user['id']) : ['school_id' => '', 'school_name' => ''];
$pageTitle = 'Table of Specifications';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<main class="dashboard-page teacher-portal-page approved-tool-page">
 <div class="wrap teacher-dashboard-wrap">
  <p class="approved-tool-back"><a href="<?= e(tab_url('teacher_tos.php')) ?>">&larr; All approved plans</a></p>
  <div class="teacher-tool-page-heading"><p class="eyebrow">APPROVED LESSON TOOL</p><h1>Table of Specifications</h1><p>Build an editable assessment blueprint from this approved lesson. Check current school and division guidance before finalizing the test.</p></div>
  <?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <?php if (!$lesson): ?><section class="dash-panel approved-tool-panel"><h2>Approved lesson required</h2><p>Return to your lesson plans and open a lesson after the school head approves it.</p><a class="button button-primary" href="<?= e(tab_url('teacher_lessons.php')) ?>">My lesson plans</a></section>
  <?php else: ?>
   <?php if (!$schemaReady): ?><div class="inline-hint">Drafting is available in this browser. To save your TOS to your account, apply <code>database/migrate_approved_lesson_tools.sql</code>.</div><?php endif; ?>
   <section class="dash-panel approved-tool-lesson"><p class="eyebrow">SCHOOL-HEAD APPROVED PLAN</p><h2><?= e((string)$lesson['title']) ?></h2><p><?= e((string)$lesson['subject']) ?> · <?= e((string)$lesson['grade_level']) ?> · <?= e((string)$lesson['topic']) ?></p><span class="ilaw-workflow-badge ilaw-workflow-approved">Finally approved</span></section>
   <div class="approved-tool-grid" data-tos-tool data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>" data-lesson='<?= e(json_encode(['title' => $lesson['title'], 'subject' => $lesson['subject'], 'gradeLevel' => $lesson['grade_level'], 'topic' => $lesson['topic'], 'school' => $schoolProfile['school_name'] ?? '', 'schoolId' => $schoolProfile['school_id'] ?? '', 'teacher' => $user['full_name'], 'schoolYear' => date('Y') . '-' . (date('Y') + 1), 'competencies' => $defaultCompetencies, 'sessions' => array_map(static fn($session): array => ['number' => $session['number'] ?? 1, 'objectives' => $session['objectives'] ?? [], 'duration' => $session['duration'] ?? ''], $lesson['content']['sessions'] ?? [])], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' data-saved='<?= e(json_encode($savedData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>
    <section class="dash-panel approved-tool-panel approved-tool-editor">
     <div class="approved-tool-panel-heading"><div><p class="eyebrow">ASSESSMENT BLUEPRINT</p><h2>Test details</h2></div><span class="approved-tool-step">1</span></div>
     <div class="approved-tool-fields"><label>School<input data-tos-field="school" maxlength="180"></label><label>School ID<input data-tos-field="schoolId" maxlength="30"></label><label>Term / grading period<select data-tos-field="quarter"><option>Term 1</option><option>Term 2</option><option>Term 3</option><option>Other / school-defined</option></select></label><label>School year<input data-tos-field="schoolYear" maxlength="20"></label><label>Teacher<input value="<?= e((string)$user['full_name']) ?>" readonly></label><label>Grade level<input data-tos-field="gradeLevel" maxlength="40"></label><label>Learning area<input data-tos-field="learningArea" maxlength="100"></label><label>Test title<input data-tos-field="testTitle" maxlength="180"></label><label>Total number of items<input data-tos-field="totalItems" type="number" min="1" max="300" step="1"></label><label>Language<select data-tos-field="language"><option>English</option><option>Filipino</option><option>Mother Tongue</option><option>Other</option></select></label></div>
     <div class="approved-tool-panel-heading tos-subheading"><div><p class="eyebrow">COVERED LEARNING</p><h2>Competencies and days taught</h2></div><div class="approved-tool-heading-actions"><button class="button button-quiet" type="button" data-tos-read-competencies>Read competencies with selected AI</button><button class="button button-quiet" type="button" data-tos-add-competency>+ Add competency</button></div></div>
     <div class="tos-competency-status" data-tos-competency-status role="status" aria-live="polite" aria-busy="false" hidden></div>
     <div class="tos-competency-list" data-tos-competency-list></div>
     <div class="approved-tool-panel-heading tos-subheading"><div><p class="eyebrow">COGNITIVE DISTRIBUTION</p><h2>Cognitive levels (%)</h2></div></div>
     <p class="approved-tool-muted">Starting values are editable examples. Align the final distribution with your grade-level learning standards and local assessment guidance.</p>
     <div class="tos-domain-list" data-tos-domain-list></div><p class="tos-domain-total" data-tos-domain-total role="status"></p>
     <label class="approved-tool-full-field">Test instructions<textarea data-tos-field="instructions" rows="3" maxlength="3000" placeholder="Instructions for learners"></textarea></label>
     <div class="approved-tool-panel-heading tos-subheading"><div><p class="eyebrow">OPTIONAL DRAFTING ASSISTANCE</p><h2>Questions and answer key</h2><p>Your selected AI model can draft examples. Review every question and answer before using them with learners.</p></div></div>
     <fieldset class="teacher-ai-picker" data-ai-model-picker><legend>Choose AI provider and model</legend><label>Provider<select data-ai-picker-provider disabled><option>Loading connections…</option></select></label><label>Model<select data-ai-picker-model disabled><option>Loading models…</option></select></label><p data-ai-picker-status role="status" aria-live="polite">Loading your connected providers.</p><a class="teacher-ai-picker-manage" href="<?= e(tab_url('account_settings.php?section=ai')) ?>">Manage AI connections ↗</a></fieldset>
     <div class="approved-tool-inline-actions"><button class="button button-quiet" type="button" data-tos-generate-questions>Generate question draft with selected AI</button><button class="button button-quiet" type="button" data-tos-clear-questions>Clear questions</button><span data-tos-status role="status" aria-live="polite"></span></div>
     <div class="tos-question-list" data-tos-question-list></div>
     <form method="post" data-tos-save-form><?= csrf_field() ?><input type="hidden" name="action" value="save_teacher_lesson_tos"><input type="hidden" name="lesson_plan_id" value="<?= $lessonPlanId ?>"><input type="hidden" name="tos_payload" data-tos-payload><div class="approved-tool-inline-actions"><button class="button button-primary" type="submit" <?= !$schemaReady ? 'disabled title="Apply the approved lesson tools migration to save."' : '' ?>>Save TOS</button><button class="button button-quiet" type="button" data-tos-print>Print / save as PDF</button></div></form>
    </section>
    <section class="dash-panel approved-tool-panel tos-preview-panel"><div class="approved-tool-panel-heading"><div><p class="eyebrow">LIVE PREVIEW</p><h2>Table of Specifications</h2></div><span class="approved-tool-step">2</span></div><div data-tos-preview></div><small class="approved-tool-source-note">This is a teacher-created planning aid; the sample six-level cognitive distribution is editable, not a prescribed national TOS. Check your school's current assessment guidance and DepEd <a href="https://www.deped.gov.ph/2026/06/?cat=8" target="_blank" rel="noopener noreferrer">DO 015 and DO 016, s. 2026</a> before using it.</small></section>
   </div>
  <?php endif; ?>
 </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
