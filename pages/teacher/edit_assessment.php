<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_assessment_options.php';
$user = require_login();
$access = db()->prepare('SELECT role, status FROM users WHERE id = ?');
$access->execute([$user['id']]);
$accessState = $access->fetch();
if (!$accessState || $accessState['role'] !== 'teacher' || $accessState['status'] !== 'active') { http_response_code(403); exit('Teacher access required.'); }
$pdo = db();
$assessmentOptionsReady = teacher_assessment_options_table_ready($pdo);
if ($assessmentOptionsReady) teacher_assessment_options_seed($pdo, (int)$user['id']);
$assessmentTypeOptions = $assessmentOptionsReady
    ? teacher_assessment_options_list($pdo, (int)$user['id'], 'type')
    : array_map(static fn($option) => ['option_value' => $option[0], 'option_label' => $option[1]], teacher_assessment_option_defaults()['type']);
$assessmentTypeOptionHistory = $assessmentOptionsReady
    ? teacher_assessment_options_list($pdo, (int)$user['id'], 'type', false)
    : $assessmentTypeOptions;
$passingScoreSchemaQuery = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
$passingScoreSchemaQuery->execute(['assessments', 'passing_score']);
$assessmentPassingScoreSchemaReady = (bool)$passingScoreSchemaQuery->fetchColumn();
$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT a.*, lp.topic, lp.objectives, lp.subject FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.id = ? AND a.teacher_id = ?');
$stmt->execute([$id, $user['id']]);
$assessment = $stmt->fetch();
if (!$assessment) { flash('notice', 'That assessment could not be found.'); redirect('dashboard.php'); }
$assessmentTypeOptionValues = array_column($assessmentTypeOptions, 'option_value');
if (!in_array((string)$assessment['assessment_type'], $assessmentTypeOptionValues, true)) {
    $assessmentTypeOptions[] = ['option_value' => (string)$assessment['assessment_type'], 'option_label' => teacher_assessment_options_label($assessmentTypeOptionHistory, (string)$assessment['assessment_type'])];
}
$pageTitle = 'Edit assessment | DepEd School Portal';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<main class="dashboard-page"><div class="wrap dashboard-wrap"><a class="back-link" href="dashboard.php">← <span>Back to dashboard</span></a><div class="dashboard-heading"><div><p class="eyebrow">CLASSROOM ASSESSMENT</p><h1>Edit assessment</h1><p>Changes to the point total regenerate its Table of Specifications and draft prompts.</p></div></div><section class="dash-panel edit-page-panel"><div class="inline-hint">Linked to <b><?= e($assessment['subject']) ?> · <?= e($assessment['topic']) ?></b><br>Learning objective: <?= e($assessment['objectives']) ?></div><?php if (!$assessmentPassingScoreSchemaReady): ?><div class="inline-hint">Run <code>database/migrate_assessment_passing_score.sql</code> to enable passing score storage.</div><?php endif; ?><form method="post" action="dashboard.php" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_assessment"><input type="hidden" name="assessment_id" value="<?= (int)$assessment['id'] ?>"><label>Assessment title<input name="title" required maxlength="180" value="<?= e($assessment['title']) ?>"></label><div class="form-row assessment-edit-score-row"><label>Type<select name="assessment_type"><?php foreach ($assessmentTypeOptions as $option): ?><option value="<?= e($option['option_value']) ?>" <?= $assessment['assessment_type'] === $option['option_value'] ? 'selected' : '' ?>><?= e($option['option_label']) ?></option><?php endforeach; ?></select></label><label>Total points<input name="total_points" type="number" min="1" max="10000" step="1" required value="<?= e((string)$assessment['total_points']) ?>" data-assessment-total-points></label><label>Passing score<input name="passing_score" type="number" min="0" max="<?= e((string)$assessment['total_points']) ?>" step="0.01" required value="<?= e((string)($assessment['passing_score'] ?? round((float)$assessment['total_points'] * 0.75, 2))) ?>" data-assessment-passing-score <?= !$assessmentPassingScoreSchemaReady ? 'disabled' : '' ?>></label></div><div class="form-row"><label>Due date <span class="optional">Optional</span><input name="due_date" type="date" value="<?= e($assessment['due_date'] ?? '') ?>"></label><label>Instructions<input name="description" maxlength="500" value="<?= e($assessment['description'] ?? '') ?>"></label></div><div class="edit-page-actions"><a class="button button-quiet" href="dashboard.php">Cancel</a><button class="button button-primary" type="submit" <?= !$assessmentPassingScoreSchemaReady ? 'disabled' : '' ?>>Save assessment <span>↗</span></button></div></form></section></div></main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
