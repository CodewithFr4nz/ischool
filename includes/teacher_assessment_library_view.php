<?php
$assessmentBuilderTosOptionsById = [];
foreach ($assessmentWorkspaceTosOptions as $tosOption) $assessmentBuilderTosOptionsById[(int)$tosOption['id']] = $tosOption;
$assessmentDeliverySchemaReady = learner_assessment_delivery_schema_ready($pdo);
$assessmentLibraryFilter = (string)($_GET['assessment_status'] ?? 'all');
if (!in_array($assessmentLibraryFilter, ['all', 'draft', 'published'], true)) $assessmentLibraryFilter = 'all';
$assessmentLibraryCounts = ['all' => count($assessments), 'draft' => 0, 'published' => 0];
$assessmentLibraryItems = [];
foreach ($assessments as $savedAssessment) {
    $savedStatus = (string)($savedAssessment['assessment_status'] ?? 'published');
    if (!isset($assessmentLibraryCounts[$savedStatus])) $savedStatus = 'draft';
    $assessmentLibraryCounts[$savedStatus]++;
    if ($assessmentLibraryFilter === 'all' || $assessmentLibraryFilter === $savedStatus) $assessmentLibraryItems[] = $savedAssessment;
}
$assessmentLibraryFilterLabels = ['all' => 'All assessments', 'draft' => 'Drafts', 'published' => 'Published'];
?>
<?php if (!empty($isIntegratedAssessmentWorkspace)): ?>
    <section class="dash-panel classroom-task-list-panel assessment-saved-list" aria-label="Saved assessments">
        <div class="classroom-task-panel-heading"><div><p class="eyebrow">YOUR ASSESSMENTS</p><h3>Saved assessments</h3><p>Filter, edit, print, or publish assessments from this list.</p></div><span class="panel-count"><?= count($assessments) ?> total</span></div>
        <nav class="classroom-task-filter-bar classroom-task-teacher-filter-bar" aria-label="Filter saved assessments">
            <?php foreach ($assessmentLibraryFilterLabels as $filterKey => $filterLabel): ?><a class="classroom-task-filter<?= $assessmentLibraryFilter === $filterKey ? ' is-active' : '' ?>" href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['library' => 1, 'assessment_status' => $filterKey]))) ?>"<?= $assessmentLibraryFilter === $filterKey ? ' aria-current="page"' : '' ?>><span><?= e($filterLabel) ?></span><b><?= (int)$assessmentLibraryCounts[$filterKey] ?></b></a><?php endforeach; ?>
        </nav>
        <?php if (!$assessments): ?>
            <div class="classroom-task-empty"><b>No saved assessments yet</b><p>Open the assessment builder above to create your first one. Your drafts and published assessments will appear here.</p></div>
        <?php elseif (!$assessmentLibraryItems): ?>
            <div class="classroom-task-empty"><b>No <?= e(strtolower($assessmentLibraryFilterLabels[$assessmentLibraryFilter])) ?> found</b><p>Choose another status to see more assessments.</p></div>
        <?php else: ?>
            <div class="classroom-task-list">
                <?php foreach ($assessmentLibraryItems as $savedAssessment):
                    $savedAssessmentId = (int)$savedAssessment['id'];
                    $savedStatus = (string)($savedAssessment['assessment_status'] ?? 'published');
                    if (!in_array($savedStatus, ['draft', 'published'], true)) $savedStatus = 'draft';
                    $savedTosId = (int)($savedAssessment['teacher_term_tos_id'] ?? 0);
                    $savedTosOption = $assessmentBuilderTosOptionsById[$savedTosId] ?? null;
                    $savedSubjectId = 0;
                    foreach ($teacherSubjects as $teacherSubjectOption) if (strcasecmp((string)$teacherSubjectOption['subject_name'], (string)$savedAssessment['subject']) === 0) { $savedSubjectId = (int)$teacherSubjectOption['id']; break; }
                    $savedClassRecordUrl = $savedSubjectId > 0 ? tab_url('teacher_subject_scorebook.php?' . http_build_query(array_filter(['grade' => (string)$savedAssessment['grade_level'], 'subject' => $savedSubjectId, 'school_year' => (string)($savedAssessment['school_year'] ?? ''), 'period' => (string)($savedAssessment['term_number'] ?? '')], static fn($value): bool => $value !== ''))) : '';
                    $savedDeliveryTargets = $assessmentDeliverySchemaReady ? teacher_assessment_target_class_ids($pdo, $savedAssessmentId, (int)$user['id']) : [];
                    $savedQuestionCount = count($assessmentItems[$savedAssessmentId] ?? []);
                ?>
                    <article class="classroom-task-list-item assessment-library-item">
                        <div class="classroom-task-item-top"><span class="classroom-task-type-badge assessment-kind-badge"><?= e(teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$savedAssessment['assessment_type'])) ?></span><span class="classroom-task-status status-<?= e($savedStatus) ?>"><?= e(ucfirst($savedStatus)) ?></span></div>
                        <h4><?= e((string)$savedAssessment['title']) ?></h4>
                        <p><?= e((string)$savedAssessment['subject'] . ' · Grade ' . (string)$savedAssessment['grade_level']) ?><?php if (trim((string)$savedAssessment['topic']) !== ''): ?> · <?= e((string)$savedAssessment['topic']) ?><?php endif; ?></p>
                        <div class="classroom-task-item-meta"><span><?= e((string)$savedAssessment['total_points']) ?> points</span><span><?= $savedQuestionCount ?> <?= $savedQuestionCount === 1 ? 'question' : 'questions' ?></span><?php if (!empty($savedAssessment['due_date'])): ?><span>Due <?= e(date('M j, Y', strtotime((string)$savedAssessment['due_date']))) ?></span><?php endif; ?></div>
                        <?php if ($savedTosOption): ?><small class="assessment-saved-tos-link">Linked TOS: <a href="<?= e(tab_url('teacher_tos.php?tos_id=' . $savedTosId)) ?>"><?= e($savedTosOption['title']) ?></a> · <?= e($savedTosOption['term'] . ' ' . $savedTosOption['school_year']) ?></small><?php endif; ?>
                        <div class="classroom-task-item-actions assessment-library-actions">
                            <a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $savedAssessmentId]))) ?>">Print learner copy</a>
                            <?php if ($teacherAssessmentBuilderSchemaReady): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $savedAssessmentId, 'key' => 1]))) ?>">Print answer key</a><?php endif; ?>
                            <a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['assessment_id' => $savedAssessmentId]) . '#assessment-composer')) ?>">Edit</a>
                            <?php if ($savedDeliveryTargets): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_responses.php?assessment=' . $savedAssessmentId)) ?>">Learner responses</a><?php endif; ?>
                            <?php if ($savedStatus === 'published' && $savedClassRecordUrl !== ''): ?><a class="button button-quiet" href="<?= e($savedClassRecordUrl) ?>">Open Class Record</a><?php endif; ?>
                            <?php if ($savedStatus === 'draft' && $savedQuestionCount > 0): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="publish_assessment_builder"><input type="hidden" name="assessment_id" value="<?= $savedAssessmentId ?>"><button class="button button-primary" type="submit" <?= !$teacherAssessmentBuilderSchemaReady ? 'disabled' : '' ?>>Publish</button></form><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
<?php else: ?>
<section class="assessment-library" aria-labelledby="assessment-library-title">
    <header class="assessment-library-heading">
        <div><p class="eyebrow">YOUR ASSESSMENT LIBRARY</p><h2 id="assessment-library-title">Saved assessments</h2><p>Review, edit, print, or publish your assessments from one place.</p></div>
        <a class="button button-primary" href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>">Create assessment</a>
    </header>
    <div class="assessment-library-stats" aria-label="Assessment counts">
        <article><span>Total assessments</span><b><?= count($assessments) ?></b></article>
        <article><span>Published</span><b><?= (int)$assessmentLibraryCounts['published'] ?></b></article>
        <article><span>Drafts</span><b><?= (int)$assessmentLibraryCounts['draft'] ?></b></article>
    </div>
    <section class="dash-panel assessment-saved-list" aria-label="Assessment library list">
        <nav class="assessment-library-filters" aria-label="Filter saved assessments">
            <?php foreach ($assessmentLibraryFilterLabels as $filterKey => $filterLabel): ?>
                <a href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['section' => 'assessment', 'library' => 1, 'assessment_status' => $filterKey]))) ?>" class="<?= $assessmentLibraryFilter === $filterKey ? 'is-active' : '' ?>" <?= $assessmentLibraryFilter === $filterKey ? 'aria-current="page"' : '' ?>><span><?= e($filterLabel) ?></span><b><?= (int)$assessmentLibraryCounts[$filterKey] ?></b></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$assessments): ?>
            <div class="assessment-library-empty"><span aria-hidden="true">✓</span><b>No saved assessments yet</b><p>Create an assessment to keep its questions, answer information, and publishing status here.</p><a class="button button-primary" href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>">Build your first assessment</a></div>
        <?php elseif (!$assessmentLibraryItems): ?>
            <div class="assessment-library-empty compact"><b>No <?= e(strtolower($assessmentLibraryFilterLabels[$assessmentLibraryFilter])) ?> found</b><p>Choose another status to see more assessments.</p></div>
        <?php else: ?>
            <div class="assessment-saved-grid">
                <?php foreach ($assessmentLibraryItems as $savedAssessment):
                    $savedAssessmentId = (int)$savedAssessment['id'];
                    $savedStatus = (string)($savedAssessment['assessment_status'] ?? 'published');
                    $savedTosId = (int)($savedAssessment['teacher_term_tos_id'] ?? 0);
                    $savedTosOption = $assessmentBuilderTosOptionsById[$savedTosId] ?? null;
                    $savedSubjectId = 0;
                    foreach ($teacherSubjects as $teacherSubjectOption) if (strcasecmp((string)$teacherSubjectOption['subject_name'], (string)$savedAssessment['subject']) === 0) { $savedSubjectId = (int)$teacherSubjectOption['id']; break; }
                    $savedClassRecordUrl = $savedSubjectId > 0 ? tab_url('teacher_subject_scorebook.php?' . http_build_query(array_filter(['grade' => (string)$savedAssessment['grade_level'], 'subject' => $savedSubjectId, 'school_year' => (string)($savedAssessment['school_year'] ?? ''), 'period' => (string)($savedAssessment['term_number'] ?? '')], static fn($value): bool => $value !== ''))) : '';
                    $savedDeliveryTargets = $assessmentDeliverySchemaReady ? teacher_assessment_target_class_ids($pdo, $savedAssessmentId, (int)$user['id']) : [];
                ?>
                    <article class="assessment-saved-card">
                        <div><span class="assessment-status-pill status-<?= e($savedStatus) ?>"><?= e(ucfirst($savedStatus)) ?></span><small><?= e((string)$savedAssessment['subject'] . ' · ' . (string)$savedAssessment['grade_level']) ?></small></div>
                        <h3><?= e((string)$savedAssessment['title']) ?></h3>
                        <p><?= e((string)$savedAssessment['topic']) ?> · <?= e((string)$savedAssessment['total_points']) ?> points · <?= count($assessmentItems[$savedAssessmentId] ?? []) ?> questions</p>
                        <?php if ($savedTosOption): ?><small class="assessment-saved-tos-link">Linked TOS: <a href="<?= e(tab_url('teacher_tos.php?tos_id=' . $savedTosId)) ?>"><?= e($savedTosOption['title']) ?></a> · <?= e($savedTosOption['term'] . ' ' . $savedTosOption['school_year']) ?></small><?php endif; ?>
                        <?php if (!empty($savedAssessment['due_date'])): ?><small>Due <?= e(date('M j, Y', strtotime((string)$savedAssessment['due_date']))) ?></small><?php endif; ?>
                        <div class="assessment-saved-actions">
                            <a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $savedAssessmentId]))) ?>">Print learner copy</a>
                            <?php if ($teacherAssessmentBuilderSchemaReady): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $savedAssessmentId, 'key' => 1]))) ?>">Print answer key</a><?php endif; ?>
                            <a class="button button-quiet" href="<?= e(tab_url('teacher_assignments.php?' . http_build_query(['section' => 'assessment', 'assessment_id' => $savedAssessmentId]))) ?>">Edit</a>
                            <?php if ($savedDeliveryTargets): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_assessment_responses.php?assessment=' . $savedAssessmentId)) ?>">Learner responses</a><?php endif; ?>
                            <?php if ($savedStatus === 'published' && $savedClassRecordUrl !== ''): ?><a class="button button-quiet" href="<?= e($savedClassRecordUrl) ?>">Open Class Record</a><?php endif; ?>
                            <?php if ($savedStatus === 'draft' && count($assessmentItems[$savedAssessmentId] ?? []) > 0): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="publish_assessment_builder"><input type="hidden" name="assessment_id" value="<?= $savedAssessmentId ?>"><button class="button button-primary" type="submit" <?= !$teacherAssessmentBuilderSchemaReady ? 'disabled' : '' ?>>Publish</button></form><?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</section>
<?php endif; ?>
