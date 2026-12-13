<?php
require_once __DIR__ . '/teacher_approved_lesson_tools.php';
require_once __DIR__ . '/teacher_sf1_classes.php';

$tosWorkflowReady = ilaw_lesson_workflow_ready($pdo);
$tosStorageReady = teacher_term_tos_schema_ready($pdo);
$tosSchool = teacher_sf1_classes_schema_ready($pdo) ? teacher_sf1_school_profile($pdo, (int)$user['id']) : ['school_id' => '', 'school_name' => ''];
$requestedTosId = max(0, (int)($_GET['tos_id'] ?? 0));
$savedTosData = null;
$savedTosUpdatedAt = 0;
$savedTosError = '';
if ($tosStorageReady && $requestedTosId > 0) {
    $savedTosQuery = $pdo->prepare('SELECT tos_json, updated_at FROM teacher_term_tos WHERE id = ? AND teacher_id = ? LIMIT 1');
    $savedTosQuery->execute([$requestedTosId, (int)$user['id']]);
    $savedTosRecord = $savedTosQuery->fetch(PDO::FETCH_ASSOC);
    $decoded = is_array($savedTosRecord) ? json_decode((string)$savedTosRecord['tos_json'], true) : null;
    if (is_array($decoded)) { $savedTosData = $decoded; $savedTosUpdatedAt = strtotime((string)$savedTosRecord['updated_at']) ?: 0; }
    else $savedTosError = 'That saved Table of Specifications is not available in your account.';
}
$tosSaveError = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string)($_POST['action'] ?? '') === 'save_teacher_term_tos')
    ? trim((string)($error ?? ''))
    : '';
if ($tosSaveError !== '') {
    try {
        // Keep a valid submitted blueprint editable after a period conflict.
        $savedTosData = teacher_term_tos_validate((string)($_POST['tos_payload'] ?? ''));
    } catch (DomainException) {
        // A malformed submission cannot seed the editor.
    }
}
$approvedTosPlans = [];
if ($tosWorkflowReady) {
    // Include this draft's approved plans even when newer plans fill the picker.
    $linkedPlanIds = $savedTosData['lessonPlanIds'] ?? [];
    $linkedPlanIds = is_array($linkedPlanIds) ? array_values(array_map('intval', $linkedPlanIds)) : [];
    $linkedFirst = $linkedPlanIds ? 'id IN (' . implode(',', array_fill(0, count($linkedPlanIds), '?')) . ') DESC, ' : '';
    $approvedTosQuery = $pdo->prepare("SELECT id, title, subject, grade_level, topic, lesson_date, updated_at, ilaw_content
        FROM lesson_plans
        WHERE teacher_id = ? AND workflow_status = 'approved' AND ilaw_content IS NOT NULL
        ORDER BY {$linkedFirst}updated_at DESC, id DESC LIMIT 100");
    $approvedTosQuery->execute(array_merge([(int)$user['id']], $linkedPlanIds));
    foreach ($approvedTosQuery->fetchAll() as $approvedTosPlan) {
        $content = json_decode((string)$approvedTosPlan['ilaw_content'], true);
        if (!is_array($content) || !is_array($content['meta'] ?? null) || !is_array($content['sessions'] ?? null) || !empty($content['meta']['isBlankTemplate'])) continue;
        $sessions = [];
        foreach ($content['sessions'] as $sessionIndex => $session) {
            if (!is_array($session)) continue;
            $sessions[] = [
                'number' => (int)($session['number'] ?? ($sessionIndex + 1)),
                'objectives' => array_values(array_filter(array_map('strval', is_array($session['objectives'] ?? null) ? $session['objectives'] : []))),
            ];
        }
        $approvedTosPlans[] = [
            'id' => (int)$approvedTosPlan['id'],
            'title' => (string)$approvedTosPlan['title'],
            'subject' => (string)$approvedTosPlan['subject'],
            'gradeLevel' => (string)$approvedTosPlan['grade_level'],
            'topic' => (string)$approvedTosPlan['topic'],
            'lessonDate' => (string)($approvedTosPlan['lesson_date'] ?? ''),
            'updatedAt' => (string)$approvedTosPlan['updated_at'],
            'competency' => (string)($content['meta']['competency'] ?? ''),
            'sessions' => $sessions,
        ];
    }
}

$legacySelectedPlanId = max(0, (int)($_GET['lesson_plan_id'] ?? 0));
$initialSelectedPlanId = in_array($legacySelectedPlanId, array_column($approvedTosPlans, 'id'), true) ? $legacySelectedPlanId : 0;
$savedTosRows = [];
if ($tosStorageReady) {
    $savedTosListQuery = $pdo->prepare('SELECT id, tos_json, updated_at FROM teacher_term_tos WHERE teacher_id = ? ORDER BY updated_at DESC, id DESC LIMIT 50');
    $savedTosListQuery->execute([(int)$user['id']]);
    foreach ($savedTosListQuery->fetchAll() as $savedTosRow) {
        $savedPayload = json_decode((string)$savedTosRow['tos_json'], true);
        if (!is_array($savedPayload)) continue;
        $savedTosTitle = trim((string)($savedPayload['testTitle'] ?? 'Untitled TOS'));
        $savedTosTerm = trim((string)($savedPayload['quarter'] ?? ''));
        if ($savedTosTerm !== '') {
            foreach ([' - ', ' – ', ' — ', ' · '] as $separator) {
                $suffix = $separator . $savedTosTerm;
                if (mb_strtolower(mb_substr($savedTosTitle, -mb_strlen($suffix))) === mb_strtolower($suffix)) {
                    $savedTosTitle = trim(mb_substr($savedTosTitle, 0, mb_strlen($savedTosTitle) - mb_strlen($suffix)));
                    break;
                }
            }
        }
        $savedTosLabelParts = array_filter([$savedTosTitle, $savedTosTerm, trim((string)($savedPayload['schoolYear'] ?? ''))], static fn(string $part): bool => $part !== '');
        $savedTosQuestions = array_values(array_filter(is_array($savedPayload['questions'] ?? null) ? $savedPayload['questions'] : [], static fn($question): bool => is_array($question) && trim((string)($question['question'] ?? '')) !== ''));
        $savedTosRows[] = [
            'id' => (int)$savedTosRow['id'],
            'label' => implode(' · ', $savedTosLabelParts),
            'title' => trim((string)($savedPayload['testTitle'] ?? 'Untitled TOS')),
            'context' => implode(' · ', array_filter([trim((string)($savedPayload['learningArea'] ?? '')), trim((string)($savedPayload['gradeLevel'] ?? ''))], static fn(string $part): bool => $part !== '')),
            'term' => implode(' · ', array_filter([$savedTosTerm, trim((string)($savedPayload['schoolYear'] ?? ''))], static fn(string $part): bool => $part !== '')),
            'questionCount' => count($savedTosQuestions),
            'updatedAt' => date('M j, Y', strtotime((string)$savedTosRow['updated_at'])),
        ];
    }
}

$tosSeed = [
    'school' => (string)($tosSchool['school_name'] ?? ''),
    'schoolId' => (string)($tosSchool['school_id'] ?? ''),
    'teacher' => (string)($user['full_name'] ?? ''),
    'schoolYear' => date('Y') . '-' . (date('Y') + 1),
];
$tosSaveSuccess = trim((string)(flash('teacher_tos_saved') ?? ''));
$tosDeleteSuccess = trim((string)(flash('teacher_tos_deleted') ?? ''));
$tosActionSuccessMessage = $tosSaveSuccess !== '' ? $tosSaveSuccess : $tosDeleteSuccess;
$tosActionSuccessTitle = $tosSaveSuccess !== '' ? 'TOS and test draft saved' : 'Saved TOS deleted';
$tosQuestionsView = $requestedTosId > 0 && isset($_GET['view']) && $_GET['view'] === 'questions';
$tosBuilderUrl = tab_url('teacher_tos.php' . ($requestedTosId > 0 ? '?tos_id=' . $requestedTosId : ''));
$tosQuestionsUrl = tab_url('teacher_tos.php?tos_id=' . $requestedTosId . '&view=questions');
$tosFormAction = tab_url('teacher_tos.php' . ($requestedTosId > 0 ? '?tos_id=' . $requestedTosId : '') . ($tosQuestionsView ? ($requestedTosId > 0 ? '&' : '?') . 'view=questions' : ''));
?>
<section class="tos-builder-page<?= $tosQuestionsView ? ' tos-builder-page-questions' : '' ?>" aria-labelledby="tos-builder-title">
    <header class="tos-builder-page-heading">
        <div>
            <p class="eyebrow">MY TABLE OF SPECIFICATIONS</p>
            <h2 id="tos-builder-title"><?= $tosQuestionsView ? 'Generated questions & answers' : ($savedTosData !== null ? 'Edit end-of-term TOS draft' : 'New end-of-term TOS') ?></h2>
            <p><?= $tosQuestionsView ? e(implode(' · ', array_filter([(string)($savedTosData['testTitle'] ?? 'Saved TOS draft'), (string)($savedTosData['learningArea'] ?? ''), (string)($savedTosData['gradeLevel'] ?? '')]))) : 'Build a TOS from the term’s approved lesson plans. Your selected AI model can read the selected plans for competencies, and item counts are computed from your editable Revised Bloom’s Taxonomy weights.' ?></p>
        </div>
        <div class="tos-builder-heading-actions">
            <?php if ($tosQuestionsView): ?><a class="button button-quiet" href="<?= e($tosBuilderUrl) ?>">Back to TOS</a><?php else: ?>
            <a class="button button-quiet" data-tos-open-questions href="<?= e($tosQuestionsUrl) ?>" <?= empty($savedTosData['questions']) ? 'hidden' : '' ?>>Generated questions &amp; answers <span aria-hidden="true">→</span></a>
            <button class="button button-quiet" type="button" data-tos-saved-open aria-haspopup="dialog">Saved drafts</button>
            <?php endif; ?>
        </div>
    </header>
    <?php if (!$tosWorkflowReady): ?><div class="inline-hint"><b>Lesson-plan approval is not enabled yet.</b> Apply <code>database/migrate_lesson_plan_approval_workflow.sql</code> to use approved plans in this TOS builder.</div><?php elseif (!$tosStorageReady): ?><div class="inline-hint"><b>Saving term TOS drafts needs a database update.</b> Apply <code>database/migrate_teacher_term_tos.sql</code>. You can still draft a TOS in this browser.</div><?php endif; ?>
    <?php if ($savedTosError !== ''): ?><div class="alert alert-error" role="alert"><?= e($savedTosError) ?></div><?php endif; ?>

    <form id="teacher-tos-save-form" method="post" action="<?= e($tosFormAction) ?>" class="tos-builder-form" data-tos-save-form>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_teacher_term_tos">
        <input type="hidden" name="tos_payload" data-tos-payload>
        <div class="tos-builder-grid" data-tos-tool data-tos-view="<?= $tosQuestionsView ? 'questions' : 'builder' ?>" data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>" data-storage-ready="<?= $tosStorageReady ? '1' : '0' ?>" data-saved-tos-id="<?= $requestedTosId ?>" data-saved-tos-updated="<?= $savedTosUpdatedAt ?>" data-question-draft-saved="<?= !empty($savedTosData['questions']) ? '1' : '0' ?>" data-reset-draft="<?= ($tosSaveSuccess !== '' || $tosDeleteSuccess !== '') ? '1' : '0' ?>" data-teacher-id="<?= (int)$user['id'] ?>" data-delete-url="<?= e(tab_url('teacher_tos.php')) ?>" data-tos-url="<?= e(tab_url('teacher_tos.php')) ?>" data-questions-url="<?= e($tosQuestionsUrl) ?>" data-export-url="<?= e(tab_url('teacher_tos_export.php')) ?>" data-assessment-url="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>" data-plans="<?= e(json_encode($approvedTosPlans, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-saved="<?= e(json_encode($savedTosData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-seed="<?= e(json_encode($tosSeed, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>" data-selected-plan="<?= $initialSelectedPlanId ?>" data-teacher="<?= e((string)$user['full_name']) ?>">
            <div class="tos-builder-controls">
                <section class="dash-panel tos-builder-panel tos-gemini-panel" data-tos-step-panel="1" aria-label="Choose an AI provider and model">
                    <fieldset class="teacher-ai-picker" data-ai-model-picker><legend>Choose AI provider and model</legend><label>Provider<select data-ai-picker-provider disabled><option>Loading connections…</option></select></label><label>Model<select data-ai-picker-model disabled><option>Loading models…</option></select></label><p data-ai-picker-status role="status" aria-live="polite">Loading your connected providers.</p><a class="teacher-ai-picker-manage" href="<?= e(tab_url('account_settings.php?section=ai')) ?>">Manage AI connections ↗</a></fieldset>
                </section>                <section class="dash-panel tos-builder-panel tos-plan-picker" data-tos-step-panel="1" aria-labelledby="tos-plan-picker-title">
                    <div class="tos-section-title"><span class="tos-section-number">1</span><div><h3 id="tos-plan-picker-title">Lesson plans for the term</h3><p>Select approved plans covered by this assessment and choose its term or quarter.</p></div></div>
                    <?php if (!$approvedTosPlans): ?><div class="tos-plan-empty">No school-head-approved lesson plans are available yet.</div><?php else: ?>
                        <div class="tos-plan-tools"><label><span class="visually-hidden">Select the assessment term or quarter</span><select data-tos-period><option>All terms</option><option>Term 1</option><option>Term 2</option><option>Term 3</option><option>Quarter 1</option><option>Quarter 2</option><option>Quarter 3</option><option>Quarter 4</option></select></label><button class="button button-quiet" type="button" data-tos-select-all title="Select approved plans with the same learning area and grade">Select matching plans</button></div>
                        <div class="tos-plan-list" data-tos-plan-list><?php foreach ($approvedTosPlans as $approvedTosPlan): ?><label class="tos-plan-choice" data-tos-plan-card data-subject="<?= e(mb_strtolower($approvedTosPlan['subject'])) ?>" data-grade="<?= e(mb_strtolower($approvedTosPlan['gradeLevel'])) ?>"><input type="checkbox" value="<?= (int)$approvedTosPlan['id'] ?>" data-tos-plan-select><span class="tos-plan-choice-copy"><b><?= e($approvedTosPlan['title']) ?></b><small><?= e($approvedTosPlan['subject']) ?> · <?= e($approvedTosPlan['gradeLevel']) ?><?= $approvedTosPlan['topic'] !== '' ? ' · ' . e($approvedTosPlan['topic']) : '' ?></small></span><span class="ilaw-workflow-badge ilaw-workflow-approved">Approved</span></label><?php endforeach; ?></div>
                        <p class="tos-plan-selection-status" data-tos-plan-status role="status"></p>
                        <div class="tos-plan-actions">
                            <button class="button button-primary" type="button" data-tos-read-competencies>✦ Read competencies with selected AI</button>
                            <button class="button button-quiet" type="button" data-tos-use-plan-details aria-haspopup="dialog">Use plan details</button>
                            <span class="tos-competency-read-status" data-tos-competency-status role="status" aria-live="polite" hidden></span>
                            <button class="button button-quiet" type="button" data-tos-draft-lookup-retry hidden>Retry</button>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="dash-panel tos-builder-panel" data-tos-step-panel="1" aria-labelledby="tos-test-details-title">
                    <div class="tos-section-title"><span class="tos-section-number">2</span><div><h3 id="tos-test-details-title">Test details</h3></div></div>
                    <div class="tos-test-fields">
                        <label class="tos-test-field-wide">Test title<input data-tos-field="testTitle" maxlength="180" placeholder="Summative Test - All terms"></label>
                        <label>Quarter / term<select data-tos-field="quarter"><option>All terms</option><option>Term 1</option><option>Term 2</option><option>Term 3</option><option>Quarter 1</option><option>Quarter 2</option><option>Quarter 3</option><option>Quarter 4</option></select></label>
                        <label>School year<input data-tos-field="schoolYear" maxlength="20" placeholder="2026-2027"></label>
                        <label>Grade level<input data-tos-field="gradeLevel" maxlength="40" placeholder="e.g. Grade 4"></label>
                        <label>Learning area<input data-tos-field="learningArea" maxlength="100" placeholder="e.g. Science"></label>
                        <label class="tos-test-field-wide">School<input data-tos-field="school" maxlength="180" placeholder="School name"></label>
                        <label>School ID<input data-tos-field="schoolId" maxlength="30" placeholder="School ID"></label>
                        <label>Total number of items<input data-tos-field="totalItems" type="number" min="1" max="300" step="1"></label>
                        <label class="tos-test-field-wide">Directions for learners <span class="tos-optional">(optional)</span><textarea data-tos-field="learnerDirections" rows="2" maxlength="1500" placeholder="e.g. Select the best answer and mark its letter."></textarea></label>
                    </div>
                </section>

                <section class="dash-panel tos-builder-panel tos-cognitive-panel" data-tos-step-panel="2" aria-labelledby="tos-cognitive-title">
                    <div class="tos-section-title"><span class="tos-section-number">3</span><div><h3 id="tos-cognitive-title">Cognitive levels (%)</h3></div></div>
                    <div class="tos-domain-list" data-tos-domain-list></div><p class="tos-domain-total" data-tos-domain-total role="status"></p>
                    <small class="tos-help-copy">Adjust the example percentages to fit your assessment plan. The system distributes the item counts automatically.</small>
                </section>

                <nav class="tos-step-pagination tos-step-pagination-bottom" aria-label="TOS builder pages" data-tos-pagination>
                    <button class="button button-quiet" type="button" data-tos-page-prev>Previous</button>
                    <span data-tos-step-status aria-live="polite">Step 1 of 3 · Plans and details</span>
                    <button class="button button-primary" type="button" data-tos-page-next>Next: Cognitive levels</button>
                </nav>

                <section class="dash-panel tos-builder-panel" data-tos-step-panel="3" aria-labelledby="tos-questions-title">
                    <div class="tos-section-title"><span class="tos-section-number">4</span><div><h3 id="tos-questions-title">Generate test questions</h3><p>Set the test format and language, then generate or add questions.</p></div></div>
                    <div class="tos-test-parts" data-tos-test-parts></div>
                    <div class="tos-test-parts-actions"><button class="button button-quiet" type="button" data-tos-add-part>+ Add test part</button><span data-tos-parts-total role="status"></span></div>
                    <label class="tos-language-field">Language<select data-tos-field="language"><option>English</option><option>Filipino</option><option>Mother Tongue</option><option>Other</option></select></label>
                    <label class="tos-instructions-field">Instructions for the AI <span class="tos-optional">(optional)</span><textarea data-tos-field="instructions" rows="3" maxlength="3000" placeholder="e.g. Use situations from Southern Leyte; use names of Filipino heroes."></textarea></label>
                    <p class="tos-help-copy">Generated questions and answers save automatically. You do not need to press Save draft before refreshing.</p>
                    <div class="tos-question-actions"><button class="button button-primary" type="button" data-tos-generate-questions>✦ Generate test &amp; answer key</button><button class="button button-quiet" type="button" data-tos-add-question>+ Add question manually</button><button class="button button-quiet" type="button" data-tos-clear-questions>Clear draft</button><span data-tos-status role="status" aria-live="polite"></span></div>
                </section>

            </div>

            <div class="tos-builder-preview-column">
                <section class="dash-panel tos-builder-panel tos-competencies-panel" aria-labelledby="tos-competencies-title">
                    <div class="tos-preview-heading"><div><h3 id="tos-competencies-title">Competencies &amp; days taught</h3><p>Review and edit the learning covered by your selected plans.</p></div><button class="button button-quiet" type="button" data-tos-add-competency>+ Add competency</button></div>
                    <div class="tos-competency-table-head"><span>Learning competency</span><span>Code</span><span>Days</span><span class="visually-hidden">Actions</span></div>
                    <div class="tos-competency-list" data-tos-competency-list></div>
                    <p class="tos-no-competencies" data-tos-empty-competencies>No competencies yet. Select plans and read them with your selected AI model, use plan details, or add a row yourself.</p>
                </section>
                <section class="dash-panel tos-builder-panel tos-live-preview" data-tos-preview-panel aria-labelledby="tos-preview-title">
                    <div class="tos-preview-heading"><div><h3 id="tos-preview-title">TOS preview</h3><span class="tos-preview-status" data-tos-preview-status>Draft preview</span></div><div class="tos-preview-actions"><button class="button button-quiet" type="button" data-tos-materials-open aria-haspopup="dialog">Prepare materials</button><button class="button button-primary" type="button" data-tos-save-draft-open <?= !$tosStorageReady ? 'disabled title="Apply database/migrate_teacher_term_tos.sql to save TOS drafts."' : '' ?>>Save draft <span aria-hidden="true">→</span></button></div></div>
                    <p class="tos-autosave-status" data-tos-autosave-status role="status" aria-live="polite">Generated questions and answers save automatically.</p>
                    <div class="tos-preview-content" data-tos-preview></div>
                    <small class="approved-tool-source-note">Review the blueprint here, then open the Generated questions &amp; answers page to review and edit assessment items. This teacher-created planning aid does not prescribe national cognitive-level weights.</small>
                </section>
                <section class="dash-panel tos-builder-panel tos-generated-questions-panel" data-tos-step-panel="3" data-tos-question-panel aria-labelledby="tos-generated-questions-title">
                    <div class="tos-preview-heading"><div><h3 id="tos-generated-questions-title">Assessment questions</h3><p>Review the teacher answer key or check the learner paper preview.</p></div><button class="button button-quiet" type="button" data-tos-generate-choices hidden>Generate missing choices with AI</button></div>
                    <nav class="tos-question-tabs" aria-label="Assessment question views">
                        <button class="tos-question-tab" type="button" data-tos-question-tab="answers" aria-selected="true">Generated questions &amp; answers</button>
                        <button class="tos-question-tab" type="button" data-tos-question-tab="learner" aria-selected="false">Learner question paper</button>
                    </nav>
                    <p class="tos-autosave-status" data-tos-autosave-status role="status" aria-live="polite">Questions save automatically to your account.</p>
                    <section data-tos-answer-view aria-labelledby="tos-generated-questions-title">
                        <p class="tos-question-view-note">Teacher answer key · Edit each question and suggested answer. Changes save automatically.</p>
                        <div class="tos-question-list" data-tos-question-list></div>
                        <p class="tos-question-empty" data-tos-questions-empty hidden>No questions yet. Return to the TOS and generate or add questions.</p>
                    </section>
                    <section class="tos-learner-paper-view" data-tos-learner-paper-view aria-labelledby="tos-learner-paper-title" hidden>
                        <div class="tos-preview-heading">
                            <div><h3 id="tos-learner-paper-title">Learner question paper</h3><p>Questions and directions only. Suggested answers and teacher notes are excluded.</p></div>
                            <div class="tos-preview-actions"><a class="button button-quiet" data-tos-paper-download aria-disabled="true" tabindex="-1">Download Word</a><a class="button button-primary" data-tos-paper-print aria-disabled="true" tabindex="-1">Print / Save PDF</a></div>
                        </div>
                        <article class="tos-learner-paper">
                            <header class="tos-learner-paper-header">
                                <p data-tos-paper-school></p>
                                <h4 data-tos-paper-title></h4>
                                <p data-tos-paper-meta></p>
                            </header>
                            <div class="tos-learner-paper-student-lines"><span>Name</span><span>Section</span><span>Date</span></div>
                            <section class="tos-learner-paper-directions"><h5>Directions</h5><p data-tos-paper-directions></p></section>
                            <div class="tos-learner-paper-questions" data-tos-paper-questions></div>
                            <p class="tos-question-empty" data-tos-paper-empty hidden>No questions are available for this paper yet.</p>
                        </article>
                    </section>
                </section>
            </div>
        </div>
    </form>
    <dialog class="tos-validation-dialog tos-account-dialog tos-generation-dialog" data-tos-generation-dialog aria-labelledby="tos-generation-title" aria-describedby="tos-generation-message">
        <div class="tos-validation-dialog-content">
            <button class="tos-generation-close" type="button" data-tos-generation-close aria-label="Close dialog" hidden><span aria-hidden="true">&times;</span></button>
            <div data-tos-generation-loading>
                <span class="tos-generation-spinner" aria-hidden="true"></span>
                <h3 id="tos-generation-title">Generating your test</h3>
                <p data-tos-generation-message role="status" aria-live="polite">Saving your TOS before question generation…</p>
            </div>
            <div data-tos-generation-result hidden>
                <p class="tos-account-dialog-eyebrow" data-tos-generation-result-label></p>
                <h3 data-tos-generation-result-title></h3>
                <p data-tos-generation-result-message></p>
                <div class="tos-account-dialog-actions">
                    <button class="button button-primary" type="button" data-tos-generation-open hidden>Open</button>
                </div>
            </div>
        </div>
    </dialog>
    <dialog class="tos-validation-dialog tos-account-dialog" data-tos-select-plan-dialog aria-labelledby="tos-select-plan-title" aria-describedby="tos-select-plan-message">
        <div class="tos-validation-dialog-content">
            <h3 id="tos-select-plan-title">Please select a lesson plan</h3>
            <p id="tos-select-plan-message">Check one or more approved lesson plans, then click Use plan details.</p>
            <div class="tos-account-dialog-actions">
                <button class="button button-primary" type="button" data-tos-choose-plan>Choose lesson plan</button>
            </div>
        </div>
    </dialog>
    <dialog class="tos-validation-dialog tos-account-dialog" data-tos-plan-drafts-dialog aria-labelledby="tos-plan-drafts-title" aria-describedby="tos-plan-drafts-message">
        <div class="tos-validation-dialog-content">
            <h3 id="tos-plan-drafts-title">Continue a saved TOS draft?</h3>
            <p id="tos-plan-drafts-message" data-tos-plan-drafts-message></p>
            <label class="tos-plan-draft-choice">Saved draft
                <select data-tos-plan-draft-choice></select>
            </label>
            <p data-tos-other-plans aria-live="polite" hidden></p>
            <div class="tos-account-dialog-actions">
                <button class="button button-quiet" type="button" data-tos-plan-drafts-cancel>Cancel</button>
                <button class="button button-primary" type="button" data-tos-plan-drafts-edit>Edit draft</button>
            </div>
        </div>
    </dialog>
    <dialog class="tos-validation-dialog" data-tos-validation-dialog data-server-error="<?= e($tosSaveError) ?>" aria-labelledby="tos-validation-title" aria-describedby="tos-validation-message">
        <div class="tos-validation-dialog-content">
            <h3 id="tos-validation-title"><?= $tosSaveError !== '' ? 'TOS could not be saved' : 'Review your TOS' ?></h3>
            <p id="tos-validation-message" data-tos-validation-message></p>
            <button class="button button-primary" type="button" data-tos-dialog-close>Review TOS</button>
        </div>
    </dialog>
    <dialog class="tos-account-dialog tos-saved-library-dialog" data-tos-saved-dialog aria-labelledby="tos-saved-dialog-title" aria-describedby="tos-saved-dialog-description"><div class="tos-saved-dialog-shell"><header class="tos-saved-dialog-header"><div><p class="tos-account-dialog-eyebrow">YOUR TOS LIBRARY</p><h2 id="tos-saved-dialog-title">Saved TOS and test drafts</h2><p id="tos-saved-dialog-description">Generated questions and suggested answers are saved with each TOS draft.</p></div><button class="tos-saved-dialog-close" type="button" data-tos-saved-close aria-label="Close saved drafts">&times;</button></header><div class="tos-saved-dialog-list"><div class="tos-saved-table-wrap"><table class="tos-saved-table"><thead><tr><th scope="col">Draft</th><th scope="col">Learning area / grade</th><th scope="col">Term / school year</th><th scope="col">Questions</th><th scope="col">Updated</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead><tbody data-tos-saved-list><?php if (!$savedTosRows): ?><tr data-tos-saved-empty><td colspan="6" class="tos-saved-empty">No saved drafts yet. Generate or add test questions and they will appear here automatically.</td></tr><?php else: foreach ($savedTosRows as $savedTosRow): ?><tr data-tos-saved-row data-tos-id="<?= (int)$savedTosRow['id'] ?>"><th scope="row"><strong data-tos-row-title><?= e($savedTosRow['title']) ?></strong></th><td data-tos-row-context><?= e($savedTosRow['context'] ?: '—') ?></td><td data-tos-row-term><?= e($savedTosRow['term'] ?: '—') ?></td><td data-tos-row-count><?= (int)$savedTosRow['questionCount'] ?></td><td data-tos-row-updated><?= e($savedTosRow['updatedAt']) ?></td><td><div class="tos-saved-row-actions"><a class="button button-quiet" data-tos-row-open href="<?= e(tab_url('teacher_tos.php?tos_id=' . $savedTosRow['id'])) ?>">Open</a><form method="post" action="<?= e(tab_url('teacher_tos.php')) ?>" class="tos-saved-delete-form" data-tos-delete-form data-tos-delete-label="<?= e($savedTosRow['title']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_teacher_term_tos"><input type="hidden" name="teacher_term_tos_id" value="<?= (int)$savedTosRow['id'] ?>"><input type="hidden" name="confirm_delete" value="0" data-tos-delete-confirm-field><button class="button tos-saved-delete-button" type="submit">Delete</button></form></div></td></tr><?php endforeach; endif; ?></tbody></table></div></div><footer class="tos-saved-dialog-footer"><button class="button button-quiet" type="button" data-tos-saved-close>Close</button></footer></div></dialog>
    <dialog class="tos-validation-dialog tos-account-dialog" data-tos-save-draft-dialog aria-labelledby="tos-save-draft-title" aria-describedby="tos-save-draft-message"><div class="tos-validation-dialog-content"><p class="tos-account-dialog-eyebrow">SAVE YOUR WORK</p><h3 id="tos-save-draft-title">Save this TOS and test draft?</h3><p id="tos-save-draft-message">This saves the competency blueprint, test details, generated questions, and suggested answers to your account. You can reopen or delete it from Saved drafts.</p><div class="tos-account-dialog-actions tos-save-draft-actions"><button class="button button-quiet" type="button" data-tos-save-draft-cancel>Continue editing</button><button class="button button-primary" type="submit" form="teacher-tos-save-form" data-tos-save-submit>Save draft</button></div></div></dialog>
    <?php if ($tosActionSuccessMessage !== ''): ?><dialog class="tos-validation-dialog tos-account-dialog" data-tos-save-success-dialog aria-labelledby="tos-save-success-title" aria-describedby="tos-save-success-message"><div class="tos-validation-dialog-content"><p class="tos-account-dialog-eyebrow">TABLE OF SPECIFICATIONS</p><h3 id="tos-save-success-title"><?= e($tosActionSuccessTitle) ?></h3><p id="tos-save-success-message"><?= e($tosActionSuccessMessage) ?></p><div class="tos-account-dialog-actions"><button class="button button-quiet" type="button" data-tos-success-close>Done</button></div></div></dialog><?php endif; ?>
    <dialog class="tos-validation-dialog tos-account-dialog" data-tos-delete-dialog aria-labelledby="tos-delete-title" aria-describedby="tos-delete-message"><div class="tos-validation-dialog-content"><p class="tos-account-dialog-eyebrow">REMOVE SAVED TOS</p><h3 id="tos-delete-title">Delete this Table of Specifications?</h3><p>Delete <strong data-tos-delete-name></strong>? This permanently removes the TOS and its linked item-analysis records. Any linked assessments are kept, but will no longer be connected to this TOS.</p><div class="tos-account-dialog-actions"><button class="button button-quiet" type="button" data-tos-delete-cancel>Cancel</button><button class="button button-danger" type="button" data-tos-delete-confirm>Delete TOS</button></div></div></dialog>
    <dialog class="tos-account-dialog tos-materials-dialog" data-tos-materials-dialog aria-labelledby="tos-materials-title" aria-describedby="tos-materials-description">
        <div class="tos-materials-shell">
            <header class="tos-materials-header"><div><p class="tos-account-dialog-eyebrow">TOS MATERIALS</p><h2 id="tos-materials-title">Prepare test materials</h2><p id="tos-materials-description">The TOS is your teacher blueprint. Export the learner paper without answers, and keep the answer key in a separate teacher copy.</p></div><button class="tos-saved-dialog-close" type="button" data-tos-materials-close aria-label="Close materials">&times;</button></header>
            <p class="tos-materials-status" data-tos-materials-status role="status" aria-live="polite">Save this TOS draft before exporting or preparing an assignment.</p>
            <div class="tos-materials-options">
                <section class="tos-material-card"><div><h3>TOS blueprint</h3><p>Competencies, days taught, cognitive-level distribution, and item counts.</p></div><div class="tos-material-card-actions"><a class="button button-quiet" data-tos-export-link data-mode="blueprint" data-format="word" aria-disabled="true" tabindex="-1">Download Word</a><a class="button button-quiet" data-tos-export-link data-mode="blueprint" data-format="print" aria-disabled="true" tabindex="-1">Print / Save PDF</a></div></section>
                <section class="tos-material-card"><div><h3>Learner question paper</h3><p>Questions and directions only. Suggested answers and teacher notes are excluded.</p></div><div class="tos-material-card-actions"><a class="button button-quiet" data-tos-export-link data-mode="questions" data-format="word" aria-disabled="true" tabindex="-1">Download Word</a><a class="button button-quiet" data-tos-export-link data-mode="questions" data-format="print" aria-disabled="true" tabindex="-1">Print / Save PDF</a></div></section>
                <section class="tos-material-card tos-material-key-card"><div><span class="tos-material-teacher-only">TEACHER COPY</span><h3>Answer key</h3><p>Suggested answers for the teacher. This is a separate file from the learner paper.</p></div><div class="tos-material-card-actions"><a class="button button-quiet" data-tos-export-link data-mode="answer-key" data-format="word" aria-disabled="true" tabindex="-1">Download Word</a><a class="button button-quiet" data-tos-export-link data-mode="answer-key" data-format="print" aria-disabled="true" tabindex="-1">Print / Save PDF</a></div></section>
            </div>
            <section class="tos-online-assignment-card"><div><p class="tos-account-dialog-eyebrow">OPTIONAL ONLINE DELIVERY</p><h3>Assign questions to learners</h3><p>Choose a class, review the learner preview, and publish only when ready. Learners never receive the answer key.</p><small>Online delivery requires a class roster, an approved lesson plan with a saved slide deck, and no matching-type questions.</small></div><a class="button button-primary" data-tos-online-assignment href="#" aria-disabled="true" tabindex="-1">Prepare assignment <span aria-hidden="true">→</span></a></section>
            <footer class="tos-materials-footer"><button class="button button-quiet" type="button" data-tos-materials-close>Close</button></footer>
        </div>
    </dialog>
</section>
