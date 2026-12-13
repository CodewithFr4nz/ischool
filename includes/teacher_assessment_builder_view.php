<?php
$assessmentBuilderEdit = $assessmentWorkspaceEdit;
$assessmentBuilderIsEditing = $assessmentWorkspaceEdit !== null;
$assessmentBuilderPostFailed = $_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'save_assessment_builder' && trim((string)$error) !== '';
if ($assessmentBuilderPostFailed) {
    $assessmentWorkspaceSelectedTosId = max(0, (int)($_POST['teacher_term_tos_id'] ?? 0));
    $assessmentBuilderEdit = [
        'id' => max(0, (int)($_POST['assessment_id'] ?? 0)),
        'assessment_status' => (string)($_POST['assessment_status'] ?? 'draft'),
        'lesson_plan_id' => max(0, (int)($_POST['lesson_plan_id'] ?? 0)),
        'teacher_term_tos_id' => $assessmentWorkspaceSelectedTosId,
        'title' => (string)($_POST['title'] ?? ''), 'assessment_type' => (string)($_POST['assessment_type'] ?? 'quiz'),
        'assessment_phase' => (string)($_POST['assessment_phase'] ?? 'practice'), 'due_date' => (string)($_POST['due_date'] ?? ''),
        'passing_score' => (string)($_POST['passing_score'] ?? '0'), 'school_year' => (string)($_POST['school_year'] ?? $teacherScoreSchoolYear),
        'term_number' => (int)($_POST['term_number'] ?? 1), 'grade_component' => (string)($_POST['grade_component'] ?? 'WW'),
        'description' => (string)($_POST['description'] ?? ''),
    ];
}
$assessmentBuilderIsEditing = $assessmentBuilderIsEditing || ($assessmentBuilderPostFailed && (int)$assessmentBuilderEdit['id'] > 0);
$assessmentBuilderItems = $assessmentBuilderEdit && !$assessmentBuilderPostFailed ? ($assessmentItems[(int)$assessmentBuilderEdit['id']] ?? []) : [];
if ($assessmentBuilderPostFailed) {
    $assessmentBuilderItems = [];
    foreach (is_array($_POST['items'] ?? null) ? $_POST['items'] : [] as $postedItem) {
        if (!is_array($postedItem)) continue;
        $choices = preg_split('/\r\n|\r|\n/', (string)($postedItem['choices_text'] ?? '')) ?: [];
        $choices = array_values(array_filter(array_map('trim', $choices), static fn(string $value): bool => $value !== ''));
        $assessmentBuilderItems[] = [
            'prompt' => (string)($postedItem['question'] ?? ''), 'objective_focus' => (string)($postedItem['objective_focus'] ?? ''),
            'cognitive_level' => (string)($postedItem['cognitive_level'] ?? 'understand'), 'points' => (string)($postedItem['points'] ?? '1'),
            'question_type' => (string)($postedItem['question_type'] ?? 'short_answer'),
            'choices_json' => $choices ? json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'answer_key' => (string)($postedItem['answer_key'] ?? ''), 'scoring_rubric' => (string)($postedItem['scoring_rubric'] ?? ''),
            'generation_source' => (string)($postedItem['generation_source'] ?? 'manual'),
        ];
    }
}
$assessmentBuilderStatus = (string)($assessmentBuilderEdit['assessment_status'] ?? 'draft');
$assessmentBuilderLessonId = (int)($assessmentBuilderEdit['lesson_plan_id'] ?? $assessmentWorkspaceInitialLessonId);
$assessmentBuilderTosId = (int)($assessmentBuilderEdit['teacher_term_tos_id'] ?? $assessmentWorkspaceSelectedTosId);
$assessmentBuilderFromTos = $assessmentBuilderTosId > 0;
$assessmentBuilderStartFromTos = $assessmentBuilderFromTos && !$assessmentBuilderIsEditing && (string)($_GET['from_tos'] ?? '') === '1';
$assessmentBuilderTosData = null;
$assessmentBuilderTosOptionsById = [];
foreach ($assessmentWorkspaceTosOptions as $tosOption) $assessmentBuilderTosOptionsById[(int)$tosOption['id']] = $tosOption;
foreach ($assessmentWorkspaceTosOptions as $tosOption) if ((int)$tosOption['id'] === $assessmentBuilderTosId) { $assessmentBuilderTosData = $tosOption['payload']; break; }
$assessmentBuilderTosYear = (string)($assessmentBuilderTosData['schoolYear'] ?? '');
$assessmentBuilderYear = (string)($assessmentBuilderEdit['school_year'] ?? (preg_match('/\A20\d{2}-20\d{2}\z/', $assessmentBuilderTosYear) === 1 ? $assessmentBuilderTosYear : $teacherScoreSchoolYear));
$assessmentBuilderYearOptions = array_values(array_unique(array_merge($teacherClassRecordYearOptions ?? [$teacherScoreSchoolYear], [$assessmentBuilderYear])));
$assessmentBuilderTerm = (int)($assessmentBuilderEdit['term_number'] ?? 1);
if (!$assessmentBuilderIsEditing && preg_match('/\A(?:term|quarter)\s*([1-3])\z/i', (string)($assessmentBuilderTosData['quarter'] ?? ''), $assessmentTermMatch) === 1) $assessmentBuilderTerm = (int)$assessmentTermMatch[1];
$assessmentBuilderComponent = (string)($assessmentBuilderEdit['grade_component'] ?? 'WW');
$assessmentDeliverySchemaReady = learner_assessment_delivery_schema_ready($pdo);
$assessmentDeliveryClasses = $assessmentDeliverySchemaReady ? teacher_assessment_delivery_classes($pdo, (int)$user['id']) : [];
$postedAssessmentTargetIds = is_array($_POST['class_ids'] ?? null) ? $_POST['class_ids'] : [];
$assessmentBuilderTargetClassIds = $assessmentBuilderIsEditing && $assessmentDeliverySchemaReady ? teacher_assessment_target_class_ids($pdo, (int)$assessmentBuilderEdit['id'], (int)$user['id']) : array_map('intval', array_filter($postedAssessmentTargetIds, static fn($id): bool => filter_var($id, FILTER_VALIDATE_INT) !== false));
$assessmentBuilderInitialPage = max(1, min(2, (int)($_GET['step'] ?? 1)));
$workResourceEditorType = 'assessment';
$workResourceEditorId = (int)($assessmentBuilderEdit['id'] ?? 0);
?>
<section class="assessment-workspace" data-assessment-builder data-tos-assignment-flow="<?= $assessmentBuilderFromTos ? '1' : '0' ?>" data-import-tos-drafts="<?= $assessmentBuilderStartFromTos ? '1' : '0' ?>" data-delivery-ready="<?= $assessmentDeliverySchemaReady ? '1' : '0' ?>" aria-labelledby="assessment-builder-title">
    <header class="assessment-workspace-heading">
        <div>
            <p class="eyebrow">ASSESSMENT BUILDER</p>
            <h2 id="assessment-builder-title"><?= $assessmentBuilderIsEditing ? 'Edit assessment' : 'Create an assessment' ?></h2>
            <p>Set the lesson and grading details first, then add and organize questions in the next step.</p>
        </div>
        <?php if ($assessmentBuilderFromTos): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_tos.php?tos_id=' . $assessmentBuilderTosId)) ?>">Back to TOS</a><?php endif; ?>
        <?php if ($assessmentBuilderIsEditing): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>">New assessment</a><?php endif; ?>
    </header>

    <?php if (!$teacherAssessmentBuilderSchemaReady): ?>
        <div class="inline-hint assessment-migration-note"><b>Manual question storage needs a database update.</b> Run <code>database/migrate_teacher_term_tos.sql</code>, then <code>database/migrate_teacher_assessment_builder.sql</code>. The manual editor will be enabled after both migrations are applied.</div>
    <?php endif; ?>
    <?php if (!$assessmentPassingScoreSchemaReady): ?><div class="inline-hint assessment-migration-note">Run <code>database/migrate_assessment_passing_score.sql</code> to store a passing score for each assessment.</div><?php endif; ?>
    <?php if (!$lessons): ?><div class="inline-hint">Create a lesson plan first so the assessment can be assigned to a class context.</div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="assessment-authoring-form" id="assessment-authoring-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_assessment_builder">
        <input type="hidden" name="assessment_id" value="<?= (int)($assessmentBuilderEdit['id'] ?? 0) ?>">
        <input type="hidden" name="assessment_status" value="<?= e($assessmentBuilderStatus) ?>" data-assessment-status>
        <input type="hidden" name="tos_assignment_flow" value="<?= $assessmentBuilderFromTos ? '1' : '0' ?>">

        <div class="assessment-pager" data-assessment-pager data-initial-page="<?= $assessmentBuilderInitialPage ?>">
            <ol class="assessment-stepper" aria-label="Assessment creation steps">
                <li data-assessment-step="1" aria-current="step"><span>01</span><div><b>Assessment details</b><small>Lesson, class, and grading</small></div></li>
                <li data-assessment-step="2"><span>02</span><div><b>Questions</b><small>Prompts, points, and publishing</small></div></li>
            </ol>

            <section class="assessment-pager-page" data-assessment-page="1" aria-labelledby="assessment-details-title">
        <section class="dash-panel assessment-authoring-panel" aria-labelledby="assessment-details-title">
            <div class="assessment-authoring-section-heading"><span>01</span><div><h3 id="assessment-details-title">Assessment details</h3><p>Choose the lesson for the class context. Link a saved TOS when this assessment follows that blueprint; the link stays visible in Class Record.</p></div></div>
            <div class="assessment-authoring-grid">
                <label class="assessment-field-wide">Connected lesson plan
                    <select name="lesson_plan_id" required data-assessment-lesson <?= (!$lessons || !$teacherAssessmentBuilderSchemaReady) ? 'disabled' : '' ?>>
                        <option value="">Choose a lesson plan</option>
                        <?php foreach ($lessons as $lesson): ?><option value="<?= (int)$lesson['id'] ?>" <?= $assessmentBuilderLessonId === (int)$lesson['id'] ? 'selected' : '' ?>><?= e($lesson['subject'] . ' · ' . $lesson['grade_level'] . ' · ' . $lesson['topic']) ?></option><?php endforeach; ?>
                    </select>
                    <small>The lesson supplies the subject and class context used by the Class Record.</small>
                </label>
                <?php if ($assessmentDeliverySchemaReady): ?>
                    <fieldset class="assessment-field-wide assessment-delivery-targets" data-assessment-delivery-targets><legend>Assign to classes <span class="optional"><?= $assessmentBuilderFromTos ? 'Choose at least one to publish' : 'Optional' ?></span></legend><p>Only active learners in the selected classes can access this assessment. Online delivery requires an approved lesson plan with a saved slide deck.</p>
                        <?php if (!$assessmentDeliveryClasses): ?><small>Set up a class roster before assigning assessments online.</small><?php else: ?><div class="assessment-delivery-class-list"><?php foreach ($assessmentDeliveryClasses as $deliveryClass): $classId = (int)$deliveryClass['id']; ?><label><input type="checkbox" name="class_ids[]" value="<?= $classId ?>" <?= in_array($classId, $assessmentBuilderTargetClassIds, true) ? 'checked' : '' ?>><span><b><?= e('Grade ' . $deliveryClass['grade_level'] . ' · ' . $deliveryClass['section_name']) ?></b><small><?= (int)$deliveryClass['learner_count'] ?> active learners</small></span></label><?php endforeach; ?></div><small class="assessment-delivery-note">Matching questions are not available for online delivery yet.</small><?php endif; ?>
                    </fieldset>
                <?php else: ?><div class="inline-hint assessment-field-wide">Run <code>database/migrate_learner_assessment_delivery.sql</code> to attach approved lesson slides and assign online assessments to a class.</div><?php endif; ?>
                <label class="assessment-field-wide">Table of Specifications <span class="optional">Optional</span>
                    <select name="teacher_term_tos_id" data-assessment-tos <?= !$teacherAssessmentBuilderSchemaReady ? 'disabled' : '' ?>>
                        <option value="">No saved TOS linked</option>
                        <?php foreach ($assessmentWorkspaceTosOptions as $tosOption): ?><option value="<?= (int)$tosOption['id'] ?>" data-lesson-plan-ids="<?= e(json_encode($tosOption['lesson_plan_ids'], JSON_THROW_ON_ERROR)) ?>" data-question-drafts="<?= e(json_encode($tosOption['question_drafts'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR)) ?>" <?= $assessmentBuilderTosId === (int)$tosOption['id'] ? 'selected' : '' ?>><?= e($tosOption['title'] . ' · ' . $tosOption['term'] . ' ' . $tosOption['school_year']) ?></option><?php endforeach; ?>
                    </select>
                    <small>Linking a TOS keeps the blueprint traceable. Copying its draft questions also fills the teacher-only answer-key fields; learners never see those answers.</small>
                </label>
                <label class="assessment-field-wide">Assessment title
                    <input name="title" required maxlength="180" value="<?= e((string)($assessmentBuilderEdit['title'] ?? '')) ?>" placeholder="e.g. Ecosystems unit check">
                </label>
                <label>Assessment type
                    <select name="assessment_type" required <?= !$teacherAssessmentBuilderSchemaReady ? 'disabled' : '' ?>><?php foreach ($teacherAssessmentTypeOptions as $option): ?><option value="<?= e($option['option_value']) ?>" <?= (string)($assessmentBuilderEdit['assessment_type'] ?? 'quiz') === (string)$option['option_value'] ? 'selected' : '' ?>><?= e($option['option_label']) ?></option><?php endforeach; ?></select>
                </label>
                <?php if ($assessmentPhaseSchemaReady): ?><label>Phase<select name="assessment_phase" required <?= !$teacherAssessmentBuilderSchemaReady ? 'disabled' : '' ?>><?php foreach ($teacherAssessmentPhaseOptions as $option): ?><option value="<?= e($option['option_value']) ?>" <?= (string)($assessmentBuilderEdit['assessment_phase'] ?? 'practice') === (string)$option['option_value'] ? 'selected' : '' ?>><?= e($option['option_label']) ?></option><?php endforeach; ?></select></label><?php endif; ?>
                <label>Due date <span class="optional">Optional</span><input name="due_date" type="date" value="<?= e((string)($assessmentBuilderEdit['due_date'] ?? '')) ?>"></label>
                <label>Passing score <input name="passing_score" type="number" min="0" max="10000" step="0.01" required value="<?= e((string)($assessmentBuilderEdit['passing_score'] ?? '0')) ?>" data-assessment-passing-score <?= !$assessmentPassingScoreSchemaReady ? 'disabled' : '' ?>><small>Must not exceed the question points total.</small></label>
                <?php if ($teacherClassRecordSchemaReady): ?>
                    <label>School year<select name="school_year" required><?php foreach ($assessmentBuilderYearOptions as $yearOption): ?><option value="<?= e($yearOption) ?>" <?= $assessmentBuilderYear === $yearOption ? 'selected' : '' ?>><?= e($yearOption) ?></option><?php endforeach; ?></select></label>
                    <label>Term<select name="term_number" required><?php foreach ($teacherScoreTermLabels as $termNumber => $termLabel): ?><option value="<?= (int)$termNumber ?>" <?= $assessmentBuilderTerm === (int)$termNumber ? 'selected' : '' ?>><?= e($termLabel) ?></option><?php endforeach; ?></select></label>
                    <label>Class Record component<select name="grade_component" required><option value="WW" <?= $assessmentBuilderComponent === 'WW' ? 'selected' : '' ?>>Written Work</option><option value="PT" <?= $assessmentBuilderComponent === 'PT' ? 'selected' : '' ?>>Performance Task</option><option value="EX" <?= $assessmentBuilderComponent === 'EX' ? 'selected' : '' ?>>Examination</option></select></label>
                <?php else: ?><div class="inline-hint assessment-record-hint">Run <code>database/migrate_teacher_class_record.sql</code> to assign the assessment to a school year, term, and Class Record component.</div><?php endif; ?>
                <label class="assessment-field-wide">Instructions <span class="optional">Optional</span><textarea name="description" rows="2" maxlength="3000" placeholder="Directions for learners"><?= e((string)($assessmentBuilderEdit['description'] ?? '')) ?></textarea></label>
                <?php require __DIR__ . '/teacher_work_resource_editor.php'; ?>
            </div>
        </section>

            </section>
            <section class="assessment-pager-page" data-assessment-page="2" aria-labelledby="assessment-questions-title" hidden>
        <section class="dash-panel assessment-authoring-panel" aria-labelledby="assessment-questions-title">
            <div class="assessment-authoring-section-heading"><span>02</span><div><h3 id="assessment-questions-title">Questions</h3><p>Write questions independently. Choose a question type, enter the prompt, and assign points. Add answer information or a rubric when useful.</p></div></div>
            <div class="assessment-question-list" data-assessment-question-list>
                <?php if ($assessmentBuilderItems): foreach ($assessmentBuilderItems as $itemIndex => $item):
                    $questionType = in_array((string)($item['question_type'] ?? ''), ['multiple_choice', 'true_false', 'matching', 'short_answer', 'essay'], true) ? (string)$item['question_type'] : 'short_answer';
                    $choices = json_decode((string)($item['choices_json'] ?? ''), true); if (!is_array($choices)) $choices = [];
                ?>
                    <article class="assessment-question-card" data-assessment-question data-generation-source="<?= e((string)($item['generation_source'] ?? 'manual')) ?>">
                        <header><b data-assessment-question-number>Question <?= (int)$itemIndex + 1 ?></b><div class="assessment-question-tools"><div class="assessment-question-order"><button type="button" data-assessment-move="up" aria-label="Move question up" title="Move up">↑</button><button type="button" data-assessment-move="down" aria-label="Move question down" title="Move down">↓</button></div><button type="button" class="assessment-question-remove" data-assessment-remove>Remove</button></div></header>
                        <label>Question type<select data-item-field="question_type" name="items[<?= (int)$itemIndex ?>][question_type]"><option value="multiple_choice" <?= $questionType === 'multiple_choice' ? 'selected' : '' ?>>Multiple choice</option><option value="true_false" <?= $questionType === 'true_false' ? 'selected' : '' ?>>True or false</option><option value="matching" <?= $questionType === 'matching' ? 'selected' : '' ?>>Matching</option><option value="short_answer" <?= $questionType === 'short_answer' ? 'selected' : '' ?>>Short answer</option><option value="essay" <?= $questionType === 'essay' ? 'selected' : '' ?>>Essay</option></select></label>
                        <label class="assessment-field-wide">Question or prompt<textarea required rows="3" maxlength="4000" data-item-field="question" name="items[<?= (int)$itemIndex ?>][question]"><?= e((string)$item['prompt']) ?></textarea></label>
                        <label class="assessment-field-wide" data-assessment-choices-label>Choices or matching pairs <span class="optional" data-assessment-choices-hint>One per line</span><textarea rows="3" maxlength="2000" data-item-field="choices" name="items[<?= (int)$itemIndex ?>][choices_text]"><?= e(implode("\n", array_map('strval', $choices))) ?></textarea></label>
                        <div class="assessment-question-row"><label><span data-assessment-answer-label>Answer key</span> <span class="optional" data-assessment-answer-note>Optional for written response</span><input maxlength="3000" data-item-field="answer_key" name="items[<?= (int)$itemIndex ?>][answer_key]" value="<?= e((string)($item['answer_key'] ?? '')) ?>"></label><label>Points<input required type="number" min="0.01" max="10000" step="0.01" data-item-field="points" name="items[<?= (int)$itemIndex ?>][points]" value="<?= e((string)$item['points']) ?>"></label></div>
                        <label class="assessment-field-wide">Scoring rubric <span class="optional">Optional; useful for written responses</span><textarea rows="2" maxlength="4000" data-item-field="scoring_rubric" name="items[<?= (int)$itemIndex ?>][scoring_rubric]"><?= e((string)($item['scoring_rubric'] ?? '')) ?></textarea></label>
                        <input type="hidden" data-item-field="objective_focus" name="items[<?= (int)$itemIndex ?>][objective_focus]" value="<?= e((string)($item['objective_focus'] ?? '')) ?>">
                        <input type="hidden" data-item-field="cognitive_level" name="items[<?= (int)$itemIndex ?>][cognitive_level]" value="<?= e((string)($item['cognitive_level'] ?? 'understand')) ?>">
                        <input type="hidden" data-item-field="generation_source" name="items[<?= (int)$itemIndex ?>][generation_source]" value="<?= e((string)($item['generation_source'] ?? 'manual')) ?>">
                    </article>
                <?php endforeach; else: ?>
                    <article class="assessment-question-card" data-assessment-question data-generation-source="manual">
                        <header><b data-assessment-question-number>Question 1</b><div class="assessment-question-tools"><div class="assessment-question-order"><button type="button" data-assessment-move="up" aria-label="Move question up" title="Move up">↑</button><button type="button" data-assessment-move="down" aria-label="Move question down" title="Move down">↓</button></div><button type="button" class="assessment-question-remove" data-assessment-remove>Remove</button></div></header>
                        <label>Question type<select data-item-field="question_type" name="items[0][question_type]"><option value="multiple_choice">Multiple choice</option><option value="true_false">True or false</option><option value="matching">Matching</option><option value="short_answer" selected>Short answer</option><option value="essay">Essay</option></select></label>
                        <label class="assessment-field-wide">Question or prompt<textarea required rows="3" maxlength="4000" data-item-field="question" name="items[0][question]" placeholder="Write a clear question for learners"></textarea></label>
                        <label class="assessment-field-wide" data-assessment-choices-label>Choices or matching pairs <span class="optional" data-assessment-choices-hint>One per line</span><textarea rows="3" maxlength="2000" data-item-field="choices" name="items[0][choices_text]" placeholder="Choice 1&#10;Choice 2"></textarea></label>
                        <div class="assessment-question-row"><label><span data-assessment-answer-label>Answer key</span> <span class="optional" data-assessment-answer-note>Optional for written response</span><input maxlength="3000" data-item-field="answer_key" name="items[0][answer_key]"></label><label>Points<input required type="number" min="0.01" max="10000" step="0.01" data-item-field="points" name="items[0][points]" value="1"></label></div>
                        <label class="assessment-field-wide">Scoring rubric <span class="optional">Optional; useful for written responses</span><textarea rows="2" maxlength="4000" data-item-field="scoring_rubric" name="items[0][scoring_rubric]"></textarea></label>
                        <input type="hidden" data-item-field="objective_focus" name="items[0][objective_focus]" value="">
                        <input type="hidden" data-item-field="cognitive_level" name="items[0][cognitive_level]" value="understand">
                        <input type="hidden" data-item-field="generation_source" name="items[0][generation_source]" value="manual">
                    </article>
                <?php endif; ?>
            </div>
            <div class="assessment-question-actions">
                <div class="assessment-question-action-buttons"><button class="button button-quiet" type="button" data-assessment-add>+ Add question</button><button class="button button-quiet" type="button" data-assessment-import-tos hidden disabled>Copy TOS draft questions</button></div>
                <?php $assessmentBuilderQuestionCount = count($assessmentBuilderItems) ?: 1; ?><span data-assessment-question-count><?= $assessmentBuilderQuestionCount ?> <?= $assessmentBuilderQuestionCount === 1 ? 'question' : 'questions' ?></span>
            </div>
            <p class="assessment-form-status assessment-import-status" data-assessment-tos-import-status role="status" aria-live="polite" hidden></p>
        </section>

        <div class="assessment-save-actions">
            <p data-assessment-save-status aria-live="polite">Save as a draft to keep editing, or publish the assessment when your questions are ready.</p>
            <p class="assessment-form-status" data-assessment-form-message role="status" aria-live="polite" hidden></p>
            <div><button class="button button-quiet" type="button" data-assessment-preview-open>Preview</button><button class="button button-quiet" type="submit" data-assessment-submit-status="draft" <?= (!$teacherAssessmentBuilderSchemaReady || !$assessmentPassingScoreSchemaReady || !$lessons) ? 'disabled' : '' ?>>Save draft</button><button class="button button-primary" type="submit" data-assessment-submit-status="published" <?= (!$teacherAssessmentBuilderSchemaReady || !$assessmentPassingScoreSchemaReady || !$lessons) ? 'disabled' : '' ?>>Save &amp; publish</button></div>
        </div>
            </section>
            <div class="assessment-pager-controls">
                <button class="button button-quiet" type="button" data-assessment-previous disabled>Back</button>
                <p aria-live="polite">Step <b data-assessment-page-current>1</b> of 2</p>
                <button class="button button-primary" type="button" data-assessment-next>Continue to questions</button>
            </div>
        </div>
    </form>
    <dialog class="assessment-preview-dialog" data-assessment-preview aria-labelledby="assessment-preview-title">
        <div class="assessment-preview-dialog-content">
            <header><div><p class="eyebrow">LEARNER VIEW</p><h2 id="assessment-preview-title" data-assessment-preview-title>Assessment preview</h2><p data-assessment-preview-meta></p></div><button type="button" class="assessment-preview-close" data-assessment-preview-close aria-label="Close preview">×</button></header>
            <p class="assessment-preview-instructions" data-assessment-preview-instructions hidden></p>
            <div class="assessment-preview-questions" data-assessment-preview-questions></div>
            <footer><button type="button" class="button button-quiet" data-assessment-preview-close>Close preview</button></footer>
        </div>
    </dialog>
</section>
