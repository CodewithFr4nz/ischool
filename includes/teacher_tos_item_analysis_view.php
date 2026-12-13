<?php
require_once __DIR__ . '/teacher_tos_item_analysis.php';

$analysisTeacherId = (int)$user['id'];
$analysisTosStorageReady = teacher_term_tos_schema_ready($pdo);
$analysisClassStorageReady = teacher_sf1_classes_schema_ready($pdo);
$analysisStorageReady = teacher_tos_item_analysis_schema_ready($pdo);
$analysisTosRows = [];
$analysisClasses = [];
$analysisSelectedTos = null;
$analysisSelectedClass = null;
$analysisGradeMatches = false;
$analysisSelectedConfig = null;
$analysisRoster = [];
$analysisResponses = [];
$analysisSelectedLearnerId = max(0, (int)($_GET['learner_id'] ?? 0));
$analysisMap = [];
$analysisStats = null;

if ($analysisTosStorageReady) {
    $savedTosQuery = $pdo->prepare('SELECT id, tos_json, updated_at FROM teacher_term_tos WHERE teacher_id = ? ORDER BY updated_at DESC, id DESC LIMIT 100');
    $savedTosQuery->execute([$analysisTeacherId]);
    foreach ($savedTosQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $data = json_decode((string)$row['tos_json'], true);
        if (!is_array($data)) continue;
        $analysisTosRows[] = [
            'id' => (int)$row['id'],
            'title' => trim((string)($data['testTitle'] ?? 'Untitled TOS')),
            'learningArea' => trim((string)($data['learningArea'] ?? '')),
            'gradeLevel' => trim((string)($data['gradeLevel'] ?? '')),
            'quarter' => trim((string)($data['quarter'] ?? '')),
            'schoolYear' => trim((string)($data['schoolYear'] ?? '')),
        ];
    }
}
if ($analysisClassStorageReady) $analysisClasses = teacher_sf1_classes($pdo, $analysisTeacherId);

$analysisRequestedTosId = max(0, (int)($_GET['tos_id'] ?? 0));
$analysisRequestedClassId = max(0, (int)($_GET['class_id'] ?? 0));
foreach ($analysisTosRows as $row) if ($row['id'] === $analysisRequestedTosId) $analysisSelectedTos = teacher_tos_item_analysis_tos($pdo, $analysisTeacherId, $analysisRequestedTosId);
foreach ($analysisClasses as $row) if ((int)$row['id'] === $analysisRequestedClassId) $analysisSelectedClass = teacher_tos_item_analysis_class($pdo, $analysisTeacherId, $analysisRequestedClassId);
$analysisGradeMatches = $analysisSelectedTos && $analysisSelectedClass && mb_strtolower(trim((string)$analysisSelectedTos['data']['gradeLevel'])) === mb_strtolower(trim((string)$analysisSelectedClass['grade_level']));

if ($analysisSelectedTos && $analysisSelectedClass && $analysisClassStorageReady) {
    $analysisRoster = teacher_sf1_class_roster($pdo, $analysisTeacherId, $analysisRequestedClassId);
    if ($analysisStorageReady) {
        $configQuery = $pdo->prepare('SELECT id, item_competencies_json, updated_at FROM teacher_tos_item_analyses WHERE teacher_id = ? AND tos_id = ? AND class_id = ? LIMIT 1');
        $configQuery->execute([$analysisTeacherId, $analysisRequestedTosId, $analysisRequestedClassId]);
        $analysisSelectedConfig = $configQuery->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($analysisSelectedConfig) {
            $decodedMap = json_decode((string)$analysisSelectedConfig['item_competencies_json'], true);
            if (is_array($decodedMap)) $analysisMap = array_values($decodedMap);
            $responseQuery = $pdo->prepare('SELECT r.learner_user_id, r.answers_json, r.updated_at, u.full_name FROM teacher_tos_item_analysis_responses r JOIN teacher_tos_item_analyses a ON a.id = r.analysis_id JOIN users u ON u.id = r.learner_user_id WHERE a.id = ? AND a.teacher_id = ? ORDER BY u.full_name, u.id');
            $responseQuery->execute([(int)$analysisSelectedConfig['id'], $analysisTeacherId]);
            $analysisResponses = $responseQuery->fetchAll(PDO::FETCH_ASSOC);
            $analysisStats = teacher_tos_item_analysis_compute($analysisSelectedTos['data'], $analysisMap, $analysisResponses);
        }
    }
}

$analysisItemCount = (int)($analysisSelectedTos['data']['totalItems'] ?? 0);
$analysisCompetencies = $analysisSelectedTos['data']['competencies'] ?? [];
$analysisQuestions = [];
$analysisSavedQuestions = $analysisSelectedTos['data']['questions'] ?? [];
foreach (is_array($analysisSavedQuestions) ? $analysisSavedQuestions : [] as $questionIndex => $question) {
    if (!is_array($question)) continue;
    $number = max(1, (int)($question['itemNumber'] ?? ($questionIndex + 1)));
    $analysisQuestions[$number] = trim((string)($question['question'] ?? ''));
}
if (!$analysisMap && count($analysisCompetencies) === 1) $analysisMap = array_fill(0, $analysisItemCount, 0);
$analysisLearnerRowsById = [];
foreach ($analysisResponses as $row) $analysisLearnerRowsById[(int)$row['learner_user_id']] = $row;
$analysisSelectedLearner = null;
foreach ($analysisRoster as $row) if ((int)$row['id'] === $analysisSelectedLearnerId) $analysisSelectedLearner = $row;
$analysisSelectedResponse = $analysisSelectedLearner ? ($analysisLearnerRowsById[(int)$analysisSelectedLearner['id']] ?? null) : null;
$analysisSelectedAnswers = $analysisSelectedResponse ? json_decode((string)$analysisSelectedResponse['answers_json'], true) : [];
if (!is_array($analysisSelectedAnswers)) $analysisSelectedAnswers = [];
?>
<section class="teacher-tos-analysis-page" aria-labelledby="teacher-tos-analysis-title">
    <header class="teacher-tos-analysis-heading">
        <div>
            <p class="eyebrow">ASSESSMENT &amp; LEARNING REVIEW</p>
            <h2 id="teacher-tos-analysis-title">Review learner results</h2>
            <p>After an end-of-term test, select its saved Table of Specifications and class, then enter each learner’s item results to review item difficulty, discrimination, and competency mastery.</p>
        </div>
        <a class="button button-primary" href="<?= e(tab_url('teacher_tos.php')) ?>">+ New end-of-term TOS</a>
    </header>

    <?php if (!$analysisTosStorageReady): ?>
        <div class="teacher-tos-analysis-notice"><b>Saved TOS storage is not ready.</b><span>Apply <code>database/migrate_teacher_term_tos.sql</code> first.</span></div>
    <?php elseif (!$analysisClassStorageReady): ?>
        <div class="teacher-tos-analysis-notice"><b>Class rosters are not ready.</b><span>Apply <code>database/migrate_teacher_attendance_workflow.sql</code> followed by <code>database/migrate_teacher_sf1_classes.sql</code>, then set up a class from <a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import SF1 roster</a>.</span></div>
    <?php elseif (!$analysisStorageReady): ?>
        <div class="teacher-tos-analysis-notice"><b>Item-analysis storage needs a database update.</b><span>After TOS and class-roster storage are in place, apply <code>database/migrate_teacher_tos_item_analysis.sql</code>.</span></div>
    <?php endif; ?>

    <?php if (!$analysisTosRows && $analysisTosStorageReady): ?>
        <div class="teacher-tos-analysis-empty"><span class="teacher-tos-analysis-empty-mark" aria-hidden="true">TOS</span><b>No saved TOS yet</b><p>Build and save an end-of-term TOS from your approved lesson plans. Then return here to enter results for each learner.</p></div>
    <?php elseif ($analysisTosStorageReady && $analysisClassStorageReady): ?>
        <form class="teacher-tos-analysis-picker" method="get" action="<?= e(tab_url('teacher_tos_analysis.php')) ?>">
            <?= tab_field() ?>
            <label>Saved TOS<select name="tos_id" required><option value="">Choose a saved TOS</option><?php foreach ($analysisTosRows as $row): ?><option value="<?= (int)$row['id'] ?>" <?= $analysisRequestedTosId === $row['id'] ? 'selected' : '' ?>><?= e($row['title'] . ' · ' . $row['quarter'] . ' · ' . $row['schoolYear'] . ' · ' . $row['learningArea'] . ' · ' . $row['gradeLevel']) ?></option><?php endforeach; ?></select></label>
            <label>Class<select name="class_id" required><option value="">Choose a class</option><?php foreach ($analysisClasses as $row): ?><option value="<?= (int)$row['id'] ?>" <?= $analysisRequestedClassId === (int)$row['id'] ? 'selected' : '' ?>><?= e($row['class_name'] . ' · ' . $row['school_year']) ?></option><?php endforeach; ?></select></label>
            <button class="button button-primary" type="submit">Open analysis</button>
        </form>
        <?php if (!$analysisClasses): ?><div class="teacher-tos-analysis-empty teacher-tos-analysis-empty-small"><b>No class roster found</b><p>Set up a class and add its learners before entering item results.</p><a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Open Import SF1 roster</a></div><?php endif; ?>
        <?php if ($analysisSelectedTos && $analysisSelectedClass): ?>
            <section class="teacher-tos-analysis-context"><div><span><?= e($analysisSelectedTos['data']['quarter'] ?? 'Term') ?> · <?= e($analysisSelectedTos['data']['schoolYear'] ?? '') ?></span><h3><?= e($analysisSelectedTos['data']['testTitle'] ?? 'End-of-term assessment') ?></h3><p><?= e($analysisSelectedTos['data']['learningArea'] ?? '') ?> · <?= e($analysisSelectedTos['data']['gradeLevel'] ?? '') ?> · <?= e($analysisSelectedClass['class_name']) ?></p></div><span class="teacher-tos-analysis-context-count"><?= count($analysisRoster) ?> active learners</span></section>

            <?php if (!$analysisGradeMatches): ?>
                <div class="teacher-tos-analysis-notice"><b>The class and TOS grade levels do not match.</b><span>Choose a class whose grade level matches the selected TOS, then open the analysis again.</span></div>
            <?php elseif (!$analysisSelectedConfig || !$analysisStorageReady): ?>
                <section class="teacher-tos-analysis-setup dash-panel" aria-labelledby="teacher-tos-analysis-setup-title">
                    <div class="teacher-tos-analysis-section-heading"><div><p class="eyebrow">STEP 1</p><h3 id="teacher-tos-analysis-setup-title">Map each item to a competency</h3><p>Competency results use these item links. Choose the competency each test item measured.</p></div><span><?= $analysisItemCount ?> items</span></div>
                    <?php if ($analysisStorageReady): ?>
                    <form method="post" action="<?= e(tab_url('teacher_tos_analysis.php')) ?>" class="teacher-tos-analysis-item-map">
                        <?= csrf_field() ?><input type="hidden" name="action" value="save_teacher_tos_analysis_setup"><input type="hidden" name="tos_id" value="<?= $analysisRequestedTosId ?>"><input type="hidden" name="class_id" value="<?= $analysisRequestedClassId ?>">
                        <div class="teacher-tos-analysis-map-grid">
                            <?php for ($itemNumber = 1; $itemNumber <= $analysisItemCount; $itemNumber++): $questionText = $analysisQuestions[$itemNumber] ?? ''; $mapValue = $analysisMap[$itemNumber - 1] ?? -1; ?>
                                <label class="teacher-tos-analysis-map-row"><span class="teacher-tos-analysis-item-number">Item <?= $itemNumber ?></span><?php if ($questionText !== ''): ?><small><?= e($questionText) ?></small><?php else: ?><small class="teacher-tos-analysis-muted">Question text is not saved in this TOS; use your test copy to map this item.</small><?php endif; ?><select name="item_competencies[<?= $itemNumber ?>]" aria-label="Competency measured by item <?= $itemNumber ?>" required><option value="">Choose a competency</option><?php foreach ($analysisCompetencies as $competencyIndex => $competency): ?><option value="<?= (int)$competencyIndex ?>" <?= (int)$mapValue === $competencyIndex ? 'selected' : '' ?>><?= e(($competency['code'] ?? '') !== '' ? $competency['code'] . ' · ' . $competency['competency'] : $competency['competency']) ?></option><?php endforeach; ?></select></label>
                            <?php endfor; ?>
                        </div>
                        <div class="teacher-tos-analysis-form-footer"><small>Item-to-competency links are saved for this TOS and class.</small><button class="button button-primary" type="submit">Save competency mapping</button></div>
                    </form>
                    <?php endif; ?>
                </section>
            <?php else: ?>
                <section class="teacher-tos-analysis-setup dash-panel" aria-labelledby="teacher-tos-analysis-setup-title">
                    <details class="teacher-tos-analysis-map-details"><summary><span><b>Review item-to-competency mapping</b><small>Change which competency is used for each item’s mastery result.</small></span><span class="teacher-tos-analysis-details-caret" aria-hidden="true">⌄</span></summary>
                        <form method="post" action="<?= e(tab_url('teacher_tos_analysis.php')) ?>" class="teacher-tos-analysis-item-map">
                            <?= csrf_field() ?><input type="hidden" name="action" value="save_teacher_tos_analysis_setup"><input type="hidden" name="tos_id" value="<?= $analysisRequestedTosId ?>"><input type="hidden" name="class_id" value="<?= $analysisRequestedClassId ?>">
                            <div class="teacher-tos-analysis-map-grid">
                                <?php for ($itemNumber = 1; $itemNumber <= $analysisItemCount; $itemNumber++): $questionText = $analysisQuestions[$itemNumber] ?? ''; $mapValue = $analysisMap[$itemNumber - 1] ?? -1; ?>
                                    <label class="teacher-tos-analysis-map-row"><span class="teacher-tos-analysis-item-number">Item <?= $itemNumber ?></span><?php if ($questionText !== ''): ?><small><?= e($questionText) ?></small><?php else: ?><small class="teacher-tos-analysis-muted">Question text is not saved in this TOS.</small><?php endif; ?><select name="item_competencies[<?= $itemNumber ?>]" aria-label="Competency measured by item <?= $itemNumber ?>" required><option value="">Choose a competency</option><?php foreach ($analysisCompetencies as $competencyIndex => $competency): ?><option value="<?= (int)$competencyIndex ?>" <?= (int)$mapValue === $competencyIndex ? 'selected' : '' ?>><?= e(($competency['code'] ?? '') !== '' ? $competency['code'] . ' · ' . $competency['competency'] : $competency['competency']) ?></option><?php endforeach; ?></select></label>
                                <?php endfor; ?>
                            </div>
                            <div class="teacher-tos-analysis-form-footer"><small>Saving a changed mapping recalculates competency results.</small><button class="button button-quiet" type="submit">Update mapping</button></div>
                        </form>
                    </details>
                </section>

                <section class="teacher-tos-analysis-entry dash-panel" aria-labelledby="teacher-tos-analysis-entry-title">
                    <div class="teacher-tos-analysis-section-heading"><div><p class="eyebrow">STEP 2</p><h3 id="teacher-tos-analysis-entry-title">Enter learner results</h3><p>Record correct or incorrect for every item for learners who took this test. Results are saved per learner and can be edited later.</p></div><span><?= count($analysisResponses) ?> / <?= count($analysisRoster) ?> recorded</span></div>
                    <?php if (!$analysisRoster): ?><div class="teacher-tos-analysis-empty teacher-tos-analysis-empty-small"><b>No active learners in this class</b><p>Add learners to the roster before recording results.</p></div><?php else: ?>
                    <form class="teacher-tos-analysis-learner-picker" method="get" action="<?= e(tab_url('teacher_tos_analysis.php')) ?><?= tab_field() ?>"><input type="hidden" name="tos_id" value="<?= $analysisRequestedTosId ?>"><input type="hidden" name="class_id" value="<?= $analysisRequestedClassId ?>"><label>Learner<select name="learner_id" required><option value="">Choose a learner</option><?php foreach ($analysisRoster as $learner): $learnerId = (int)$learner['id']; ?><option value="<?= $learnerId ?>" <?= $analysisSelectedLearnerId === $learnerId ? 'selected' : '' ?>><?= e($learner['full_name'] . (isset($analysisLearnerRowsById[$learnerId]) ? ' · Results saved' : ' · Not entered')) ?></option><?php endforeach; ?></select></label><button class="button button-quiet" type="submit">Load learner</button></form>
                    <?php if ($analysisSelectedLearner): ?>
                        <form method="post" action="<?= e(tab_url('teacher_tos_analysis.php')) ?>" class="teacher-tos-analysis-answer-form">
                            <?= csrf_field() ?><input type="hidden" name="action" value="save_teacher_tos_analysis_responses"><input type="hidden" name="analysis_id" value="<?= (int)$analysisSelectedConfig['id'] ?>"><input type="hidden" name="learner_user_id" value="<?= (int)$analysisSelectedLearner['id'] ?>">
                            <div class="teacher-tos-analysis-answer-heading"><div><b><?= e($analysisSelectedLearner['full_name']) ?></b><span><?= $analysisSelectedResponse ? 'Update saved results' : 'New result entry' ?></span></div><span><?= $analysisItemCount ?> item responses</span></div>
                            <div class="teacher-tos-analysis-answer-grid">
                                <?php for ($itemNumber = 1; $itemNumber <= $analysisItemCount; $itemNumber++): $answerIndex = $itemNumber - 1; $questionText = $analysisQuestions[$itemNumber] ?? ''; $mappedIndex = (int)($analysisMap[$answerIndex] ?? -1); ?>
                                    <label class="teacher-tos-analysis-answer-row"><span class="teacher-tos-analysis-item-number">Item <?= $itemNumber ?></span><small><?= e($questionText !== '' ? $questionText : 'Use the test copy for item wording') ?></small><em><?= e($analysisCompetencies[$mappedIndex]['code'] ?? ('Competency ' . ($mappedIndex + 1))) ?></em><select name="answers[<?= $itemNumber ?>]" aria-label="Result for item <?= $itemNumber ?>" required><option value="">Choose result</option><option value="1" <?= isset($analysisSelectedAnswers[$answerIndex]) && (string)$analysisSelectedAnswers[$answerIndex] === '1' ? 'selected' : '' ?>>Correct</option><option value="0" <?= isset($analysisSelectedAnswers[$answerIndex]) && (string)$analysisSelectedAnswers[$answerIndex] === '0' ? 'selected' : '' ?>>Incorrect</option></select></label>
                                <?php endfor; ?>
                            </div>
                            <div class="teacher-tos-analysis-form-footer"><small>Only learners with saved results are included in the class statistics.</small><button class="button button-primary" type="submit">Save learner results</button></div>
                        </form>
                    <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="teacher-tos-analysis-results" aria-labelledby="teacher-tos-analysis-results-title">
                    <div class="teacher-tos-analysis-section-heading"><div><p class="eyebrow">CLASS RESULTS</p><h3 id="teacher-tos-analysis-results-title">Item and competency analysis</h3><p>Use these results to review test items and plan follow-up instruction for this class.</p></div></div>
                    <?php if (!$analysisStats || $analysisStats['learner_count'] === 0): ?>
                        <div class="teacher-tos-analysis-empty"><b>No learner results yet</b><p>Save item results for at least one learner to calculate MPS, item difficulty, discrimination, and competency mastery.</p></div>
                    <?php else: ?>
                        <div class="teacher-tos-analysis-metrics"><article><span>Mean percentage score</span><b><?= number_format((float)$analysisStats['mps'], 1) ?>%</b><small><?= (int)$analysisStats['learner_count'] ?> learners with results</small></article><article><span>Test items</span><b><?= $analysisItemCount ?></b><small>One point per item</small></article><article><span>Upper / lower groups</span><b><?= $analysisStats['group_size'] > 0 ? $analysisStats['group_size'] . ' each' : 'Not available' ?></b><small><?= $analysisStats['group_size'] > 0 ? 'Top and bottom 27% of scored learners' : 'At least 4 scored learners are needed' ?></small></article></div>
                        <section class="teacher-tos-analysis-table-card dash-panel" aria-labelledby="teacher-tos-competency-results-title"><div class="teacher-tos-analysis-table-heading"><div><h4 id="teacher-tos-competency-results-title">Competency mastery &amp; least-learned competencies</h4><p>Percent correct across items mapped to each competency. The lowest percentages appear first.</p></div></div><div class="table-wrap"><table class="teacher-tos-analysis-table"><thead><tr><th>Learning competency</th><th>Items</th><th>Correct responses</th><th>Competency mastery</th></tr></thead><tbody><?php foreach ($analysisStats['competency_stats'] as $competency): ?><tr><td><b><?= e($competency['competency']) ?></b><?= $competency['code'] !== '' ? '<small>' . e($competency['code']) . '</small>' : '' ?></td><td><?= (int)$competency['item_count'] ?></td><td><?= (int)$competency['correct'] ?> / <?= (int)$competency['possible'] ?></td><td><?= $competency['mastery'] === null ? 'No items mapped' : number_format((float)$competency['mastery'], 1) . '%' ?></td></tr><?php endforeach; ?></tbody></table></div></section>
                        <section class="teacher-tos-analysis-table-card dash-panel" aria-labelledby="teacher-tos-item-results-title"><div class="teacher-tos-analysis-table-heading"><div><h4 id="teacher-tos-item-results-title">Item results</h4><p>Facility is the percentage of learners answering correctly. A higher facility value means an easier item. Discrimination is the upper-group correct rate minus the lower-group correct rate.</p></div></div><div class="table-wrap"><table class="teacher-tos-analysis-table"><thead><tr><th>Item</th><th>Mapped competency</th><th>Correct</th><th>Facility / difficulty</th><th>Discrimination index</th></tr></thead><tbody><?php foreach ($analysisStats['item_stats'] as $itemStat): $mappedIndex = (int)($analysisMap[$itemStat['number'] - 1] ?? -1); ?><tr><td><b>Item <?= (int)$itemStat['number'] ?></b><?php if (($analysisQuestions[$itemStat['number']] ?? '') !== ''): ?><small><?= e($analysisQuestions[$itemStat['number']]) ?></small><?php endif; ?></td><td><?= e($analysisCompetencies[$mappedIndex]['code'] ?? ($analysisCompetencies[$mappedIndex]['competency'] ?? 'Unmapped')) ?></td><td><?= (int)$itemStat['correct'] ?> / <?= (int)$itemStat['learner_count'] ?></td><td><?= $itemStat['facility'] === null ? '—' : number_format((float)$itemStat['facility'], 1) . '%' ?></td><td><?= $itemStat['discrimination'] === null ? 'Need 4+ learners' : number_format((float)$itemStat['discrimination'], 2) ?></td></tr><?php endforeach; ?></tbody></table></div></section>
                        <p class="teacher-tos-analysis-method-note">MPS and competency mastery are correct responses divided by possible responses. Item discrimination uses the top and bottom 27% of learners ranked by total correct answers, a grouping described in <a href="https://www.deped.gov.ph/wp-content/uploads/07-ANNEX-E_ADDITIONAL-REQUIREMENTS.pdf" target="_blank" rel="noopener noreferrer">DepEd Annex E</a>. <a href="https://region8.deped.gov.ph/wp-content/uploads/2024/01/EVBERIF-JOURNAL-2023-Final.pdf" target="_blank" rel="noopener noreferrer">Region VIII’s Project SMART-T Duo study</a> describes linking TOS, item analysis, MPS, and mastery. Follow school/division guidance for interpretation. Negative discrimination values are a cue to review the item and answer key. This entry records correct/incorrect only, so response-option frequencies are not included.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php elseif ($analysisTosRows && $analysisClasses): ?>
            <div class="teacher-tos-analysis-empty"><b>Select a saved TOS and class</b><p>The analysis uses your saved TOS and the active learner roster for the class you choose.</p></div>
        <?php endif; ?>
    <?php endif; ?>
</section>
