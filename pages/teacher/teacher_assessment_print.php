<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_assessment_builder.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_assessment_options.php';

$user = require_login();
if (($user['role'] ?? '') !== 'teacher') {
    http_response_code(404);
    exit('Assessment not found.');
}

$pdo = db();
$assessmentId = filter_var($_GET['assessment'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$showKey = (string)($_GET['key'] ?? '') === '1';
$assessmentQuery = $pdo->prepare("SELECT a.*, lp.subject, lp.grade_level, lp.topic FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.id = ? AND a.teacher_id = ? LIMIT 1");
$assessmentQuery->execute([$assessmentId, (int)$user['id']]);
$assessment = $assessmentQuery->fetch(PDO::FETCH_ASSOC);
if (!$assessment) {
    http_response_code(404);
    exit('Assessment not found.');
}

$hasBuilderSchema = teacher_assessment_builder_schema_ready($pdo);
$itemColumns = $hasBuilderSchema
    ? 'item_order, prompt, points, question_type, choices_json, answer_key, scoring_rubric'
    : 'item_order, prompt, points';
$itemsQuery = $pdo->prepare("SELECT {$itemColumns} FROM assessment_items WHERE assessment_id = ? ORDER BY item_order, id");
$itemsQuery->execute([$assessmentId]);
$items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);
$phase = (string)($assessment['assessment_phase'] ?? 'practice');
$phaseLabel = ['formative' => 'Formative', 'summative' => 'Summative', 'practice' => 'Practice', 'pre_test' => 'Pre-test', 'post_test' => 'Post-test'][$phase] ?? ucwords(str_replace('_', ' ', $phase));
$typeValue = (string)$assessment['assessment_type'];
$typeLabel = ['quiz' => 'Quiz', 'exam' => 'Examination'][$typeValue] ?? ucwords(str_replace('_', ' ', $typeValue));
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e((string)$assessment['title']) ?> · <?= $showKey ? 'Answer key' : 'Learner copy' ?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6fa;color:#1e3046;font:15px/1.55 Arial,sans-serif}.print-toolbar{position:sticky;top:0;display:flex;justify-content:center;gap:10px;padding:12px;background:#fff;border-bottom:1px solid #dbe4ef}.print-toolbar a,.print-toolbar button{border:1px solid #cbd9eb;border-radius:8px;padding:9px 14px;background:#fff;color:#1c4774;text-decoration:none;font-weight:700;cursor:pointer}.assessment-sheet{max-width:850px;margin:28px auto;padding:46px 52px;background:#fff;border:1px solid #dbe4ef;border-radius:14px}.assessment-head{text-align:center;border-bottom:2px solid #173960;padding-bottom:18px}.assessment-head .school{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#5f7591}.assessment-head h1{margin:8px 0;font-size:26px;color:#173960}.assessment-meta{display:grid;grid-template-columns:1fr 1fr;gap:8px 20px;margin:20px 0}.assessment-directions{margin:16px 0;padding:12px 15px;background:#f4f7fb;border-left:3px solid #c7293a}.question{padding:14px 0;border-bottom:1px solid #e5ebf3;break-inside:avoid}.question-title{display:flex;gap:12px;align-items:flex-start}.question-title b{min-width:28px}.choices{margin:8px 0 0 40px;padding-left:18px}.answer{margin:8px 0 0 40px;padding:8px 10px;background:#f5f8fc;border-radius:6px;color:#315271}.answer b{color:#173960}.points{white-space:nowrap;margin-left:auto;color:#6a7f98;font-size:12px}.print-note{margin-top:24px;color:#61758d;font-size:12px}@media print{body{background:#fff}.print-toolbar{display:none}.assessment-sheet{max-width:none;margin:0;padding:0;border:0;border-radius:0}.question{break-inside:avoid}@page{margin:16mm}}
</style>
</head>
<body>
<nav class="print-toolbar" aria-label="Assessment print actions">
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
    <?php if (!$showKey): ?><a href="<?= e(tab_url('teacher_assessment_print.php?' . http_build_query(['assessment' => $assessmentId, 'key' => 1]))) ?>">Open answer key</a><?php else: ?><a href="<?= e(tab_url('teacher_assessment_print.php?assessment=' . $assessmentId)) ?>">Open learner copy</a><?php endif; ?>
    <a href="<?= e(tab_url('teacher_assignments.php?section=assessment')) ?>">Back to assessments</a>
</nav>
<main class="assessment-sheet">
    <header class="assessment-head">
        <div class="school"><?= e((string)($assessment['school_name'] ?? '')) ?></div>
        <h1><?= e((string)$assessment['title']) ?></h1>
        <div><?= e((string)$assessment['subject']) ?> · <?= e((string)$assessment['grade_level']) ?> · <?= e((string)$assessment['topic']) ?></div>
    </header>
    <div class="assessment-meta">
        <span><b>Type:</b> <?= e($typeLabel) ?></span>
        <span><b>Phase:</b> <?= e($phaseLabel) ?></span>
        <span><b>Teacher:</b> <?= e((string)$user['full_name']) ?></span>
        <span><b>Total:</b> <?= e(number_format((float)$assessment['total_points'], 2)) ?> points</span>
        <span><b>Name:</b> ___________________________________</span>
        <span><b>Date:</b> ____________________</span>
    </div>
    <?php if (trim((string)($assessment['description'] ?? '')) !== ''): ?><div class="assessment-directions"><b>Directions</b><br><?= nl2br(e((string)$assessment['description'])) ?></div><?php endif; ?>
    <?php foreach ($items as $index => $item): $choices = json_decode((string)($item['choices_json'] ?? ''), true); ?>
        <section class="question">
            <div class="question-title"><b><?= $index + 1 ?>.</b><span><?= nl2br(e((string)$item['prompt'])) ?></span><span class="points"><?= e(number_format((float)$item['points'], 2)) ?> pt<?= (float)$item['points'] === 1.0 ? '' : 's' ?></span></div>
            <?php if (is_array($choices) && $choices): ?><ol class="choices" type="A"><?php foreach ($choices as $choice): ?><li><?= e((string)$choice) ?></li><?php endforeach; ?></ol><?php elseif (!$showKey): ?><p class="choices">____________________________________________________________________________</p><?php endif; ?>
            <?php if ($showKey): ?><div class="answer"><b>Answer:</b> <?= trim((string)($item['answer_key'] ?? '')) !== '' ? nl2br(e((string)$item['answer_key'])) : '<em>No answer key entered</em>' ?><?php if (trim((string)($item['scoring_rubric'] ?? '')) !== ''): ?><br><b>Scoring rubric:</b> <?= nl2br(e((string)$item['scoring_rubric'])) ?><?php endif; ?></div><?php endif; ?>
        </section>
    <?php endforeach; ?>
    <?php if (!$items): ?><p>No saved questions are available for this assessment.</p><?php endif; ?>
    <p class="print-note"><?= $showKey ? 'Teacher answer key. Keep this copy restricted to authorized staff.' : 'Review the question wording, scoring criteria, and accessibility before administering.' ?></p>
</main>
</body>
</html>
