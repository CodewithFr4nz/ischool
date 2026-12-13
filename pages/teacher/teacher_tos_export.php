<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_approved_lesson_tools.php';

$user = require_login();
if (($user['role'] ?? '') !== 'teacher') {
    http_response_code(404);
    exit('TOS document not found.');
}

$pdo = db();
$storageReady = teacher_term_tos_schema_ready($pdo);
if (!$storageReady) {
    http_response_code(503);
    exit('Saved TOS storage is not available. Apply the TOS storage database update, then try again.');
}
$tosId = filter_var($_GET['tos_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
$mode = (string)($_GET['mode'] ?? '');
$format = (string)($_GET['format'] ?? '');
if ($tosId < 1 || !in_array($mode, ['blueprint', 'questions', 'answer-key'], true) || !in_array($format, ['word', 'print'], true)) {
    http_response_code(400);
    exit('Choose a saved TOS and a valid document type.');
}

$query = $pdo->prepare('SELECT tos_json FROM teacher_term_tos WHERE id = ? AND teacher_id = ? LIMIT 1');
$query->execute([$tosId, (int)$user['id']]);
$decoded = json_decode((string)($query->fetchColumn() ?: ''), true);
if (!is_array($decoded)) {
    http_response_code(404);
    exit('This saved TOS is not available in your account.');
}
$data = $decoded;
$questions = array_values(array_filter(
    is_array($data['questions'] ?? null) ? $data['questions'] : [],
    static fn($item): bool => is_array($item) && trim((string)($item['question'] ?? '')) !== ''
));
if ($mode !== 'blueprint' && !$questions) {
    http_response_code(422);
    exit('No saved test questions are available in this TOS yet.');
}

$title = trim((string)($data['testTitle'] ?? 'Table of Specifications')) ?: 'Table of Specifications';
$testParts = is_array($data['testParts'] ?? null) ? array_values($data['testParts']) : [];
$allMultipleChoice = $testParts !== [] && count(array_filter($testParts, static fn($part): bool => is_array($part) && (string)($part['type'] ?? '') !== 'Multiple Choice')) === 0;
$allTrueFalse = $testParts !== [] && count(array_filter($testParts, static fn($part): bool => is_array($part) && (string)($part['type'] ?? '') !== 'True or False')) === 0;
$defaultLearnerDirections = $allMultipleChoice
    ? 'Read each question carefully. Select the best answer and mark its letter.'
    : ($allTrueFalse ? 'Read each statement carefully. Mark True or False for each item.' : 'Read each question carefully and follow the directions for each section.');
$learnerDirections = trim((string)($data['learnerDirections'] ?? '')) ?: $defaultLearnerDirections;
$school = trim((string)($data['school'] ?? ''));
$schoolId = trim((string)($data['schoolId'] ?? ''));
$teacherName = trim((string)($user['full_name'] ?? ''));
$schoolYear = trim((string)($data['schoolYear'] ?? ''));
$term = trim((string)($data['quarter'] ?? ''));
$grade = trim((string)($data['gradeLevel'] ?? ''));
$learningArea = trim((string)($data['learningArea'] ?? ''));
$totalItems = max(1, min(300, (int)($data['totalItems'] ?? 0)));
$competencies = array_values(array_filter(
    is_array($data['competencies'] ?? null) ? $data['competencies'] : [],
    static fn($item): bool => is_array($item) && trim((string)($item['competency'] ?? '')) !== ''
));
$rawDomains = is_array($data['domains'] ?? null) ? $data['domains'] : [];
$domains = [];
foreach ($rawDomains as $index => $domain) {
    if (!is_array($domain)) continue;
    $domains[] = [
        'label' => trim((string)($domain['label'] ?? '')) ?: 'Level ' . ((int)$index + 1),
        'percent' => max(0, min(100, (int)($domain['percent'] ?? 0))),
    ];
}
$distribute = static function (int $total, array $weights): array {
    if (!$weights) return [];
    $positive = array_map(static fn($weight): float => max(0.0, (float)$weight), $weights);
    $sum = array_sum($positive);
    if ($sum <= 0 || $total <= 0) return array_fill(0, count($weights), 0);
    $exact = array_map(static fn(float $weight): float => $total * $weight / $sum, $positive);
    $counts = array_map('intval', array_map('floor', $exact));
    $remaining = $total - array_sum($counts);
    $order = array_keys($exact);
    usort($order, static fn(int $left, int $right): int => (($exact[$right] - floor($exact[$right])) <=> ($exact[$left] - floor($exact[$left]))) ?: ($left <=> $right));
    for ($index = 0; $index < $remaining; $index++) $counts[$order[$index % count($order)]]++;
    return $counts;
};

$blueprintRows = [];
$domainTotals = array_fill(0, count($domains), 0);
$itemTotal = 0;
$itemsByCompetency = $distribute($totalItems, array_map(static fn($row): float => max(0.0, (float)($row['days'] ?? 0)), $competencies));
foreach ($competencies as $competencyIndex => $competency) {
    $days = max(0.0, (float)($competency['days'] ?? 0));
    $count = $itemsByCompetency[$competencyIndex] ?? 0;
    $countsByDomain = $distribute($count, array_column($domains, 'percent'));
    foreach ($countsByDomain as $index => $value) $domainTotals[$index] += $value;
    $itemTotal += $count;
    $blueprintRows[] = [
        'competency' => trim((string)$competency['competency']),
        'code' => trim((string)($competency['code'] ?? '')) ?: '—',
        'days' => $days,
        'domains' => $countsByDomain,
        'items' => $count,
        'weight' => number_format($count / $totalItems * 100, 1) . '%',
    ];
}

$modeLabel = match ($mode) {
    'blueprint' => 'TOS blueprint',
    'questions' => 'Learner question paper',
    default => 'Teacher answer key',
};
$fileStem = preg_replace('/[^a-z0-9]+/i', '-', $title) ?: 'tos-materials';
$fileStem = trim($fileStem, '-');
$suffix = match ($mode) { 'blueprint' => 'tos-blueprint', 'questions' => 'learner-question-paper', default => 'teacher-answer-key' };
$filename = ($fileStem !== '' ? $fileStem : 'tos-materials') . '-' . $suffix . '.doc';

if ($format === 'word') {
    header('Content-Type: application/msword; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, no-store, max-age=0');
} else {
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: private, no-store, max-age=0');
}

$meta = array_values(array_filter([
    $learningArea,
    $grade,
    $term,
    $schoolYear,
]));
$printMode = $format === 'print';
$backUrl = tab_url('teacher_tos.php?tos_id=' . $tosId . ($mode === 'blueprint' ? '' : '&view=questions'));
?>
<!doctype html>
<html lang="en" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">
<head>
<meta charset="utf-8">
<meta name="ProgId" content="Word.Document">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title . ' · ' . $modeLabel) ?></title>
<style>
@page{size:<?= $mode === 'blueprint' ? 'landscape' : 'portrait' ?>;margin:18mm}
*{box-sizing:border-box}body{margin:0;background:#f2f5f9;color:#20334c;font:11pt/1.5 Arial,sans-serif}.toolbar{position:sticky;top:0;display:flex;justify-content:center;gap:10px;padding:12px;background:#fff;border-bottom:1px solid #dce5ef}.toolbar button,.toolbar a{border:1px solid #ccd9e9;border-radius:8px;padding:9px 13px;background:#fff;color:#234d7c;text-decoration:none;font:700 13px Arial,sans-serif;cursor:pointer}.sheet{max-width:920px;margin:24px auto;padding:36px 42px;background:#fff;border:1px solid #dce5ef;border-radius:12px}.school{text-align:center;color:#5b708c;font-size:9pt;letter-spacing:.04em;text-transform:uppercase}.sheet h1{margin:5px 0 3px;color:#173b6c;text-align:center;font-size:21pt;line-height:1.25}.subtitle{text-align:center;color:#637893;font-size:10pt}.metadata{display:flex;flex-wrap:wrap;justify-content:center;gap:4px 16px;margin:17px 0 22px;padding:10px 0;border-top:1px solid #dce5ef;border-bottom:1px solid #dce5ef;color:#415b7a;font-size:9.5pt}.student-lines{display:flex;justify-content:space-between;gap:25px;margin:19px 0}.student-lines span{flex:1;border-bottom:1px solid #68798f;padding-bottom:4px}.directions{margin:14px 0 20px;padding:10px 12px;border-left:3px solid #c72b40;background:#f6f8fb}.question{margin:0 0 17px;padding:0 0 13px;border-bottom:1px solid #e1e7ef;break-inside:avoid}.question h2{margin:0 0 5px;color:#294664;font-size:11pt}.answer{margin-top:7px;padding:9px 11px;border:1px solid #dbe4ee;border-radius:6px;background:#f6f8fb}.answer-label{font-weight:700;color:#183e6d}.blueprint{width:100%;border-collapse:collapse;font-size:9pt}.blueprint th,.blueprint td{border:1px solid #9aabc0;padding:7px 6px;text-align:center;vertical-align:top}.blueprint thead th{background:#173d78;color:#fff}.blueprint th:first-child,.blueprint td:first-child{text-align:left}.blueprint tbody th{background:#eef3f9}.blueprint tbody tr:last-child th,.blueprint tbody tr:last-child td{background:#e4edf8;font-weight:700}.document-note{margin-top:20px;color:#697d97;font-size:9pt}@media print{body{background:#fff}.toolbar{display:none}.sheet{max-width:none;margin:0;padding:0;border:0;border-radius:0}.question{break-inside:avoid}}
.options{margin:10px 0 0 20px}.option{margin:4px 0}.answer-mark{display:inline-block;width:15px}.answer-note{margin:8px 0 0}
</style>
</head>
<body>
<?php if ($printMode): ?><nav class="toolbar" aria-label="Document actions"><button type="button" onclick="window.print()">Print / Save as PDF</button><a href="<?= e($backUrl) ?>">Back to TOS</a></nav><?php endif; ?>
<main class="sheet">
    <?php if ($school !== ''): ?><div class="school"><?= e($school) ?><?= $schoolId !== '' ? ' · School ID ' . e($schoolId) : '' ?></div><?php endif; ?>
    <h1><?= e($title) ?></h1>
    <div class="subtitle"><?= e($modeLabel) ?></div>
    <div class="metadata"><?php foreach ($meta as $item): ?><span><?= e($item) ?></span><?php endforeach; ?><?php if ($mode === 'answer-key' && $teacherName !== ''): ?><span>Teacher: <?= e($teacherName) ?></span><?php endif; ?></div>

    <?php if ($mode === 'blueprint'): ?>
        <?php if (!$blueprintRows): ?><p>No competencies were saved in this TOS.</p><?php else: ?>
            <table class="blueprint">
                <thead><tr><th>Learning competency</th><th>Code</th><th>Days taught</th><?php foreach ($domains as $domain): ?><th><?= e($domain['label']) ?></th><?php endforeach; ?><th>No. of items</th><th>Weight (%)</th></tr></thead>
                <tbody>
                    <?php foreach ($blueprintRows as $row): ?><tr><th><?= e($row['competency']) ?></th><td><?= e($row['code']) ?></td><td><?= e(rtrim(rtrim(number_format($row['days'], 1, '.', ''), '0'), '.')) ?></td><?php foreach ($row['domains'] as $value): ?><td><?= (int)$value ?></td><?php endforeach; ?><td><?= (int)$row['items'] ?></td><td><?= e($row['weight']) ?></td></tr><?php endforeach; ?>
                    <tr><th>TOTAL</th><td></td><td><?= e(rtrim(rtrim(number_format(array_sum(array_column($blueprintRows, 'days')), 1, '.', ''), '0'), '.')) ?></td><?php foreach ($domainTotals as $value): ?><td><?= (int)$value ?></td><?php endforeach; ?><td><?= (int)$itemTotal ?></td><td>100%</td></tr>
                </tbody>
            </table>
        <?php endif; ?>
        <p class="document-note">Teacher planning blueprint. Review the assessment content and local assessment guidance before administering the test.</p>
    <?php else: ?>
        <?php if ($mode === 'questions'): ?><div class="student-lines"><span>Name:</span><span>Section:</span><span>Date:</span></div><div class="directions"><b>Directions</b><br><?= nl2br(e($learnerDirections)) ?></div><?php else: ?><p><b>Teacher copy.</b> Keep this answer key restricted to authorized staff.</p><?php endif; ?>
        <?php foreach ($questions as $index => $question):
            $prompt = trim((string)($question['question'] ?? ''));
            $answer = trim((string)($question['answer'] ?? ''));
            $itemType = (string)($question['itemType'] ?? '');
            $rawOptions = $itemType === 'Multiple Choice' && is_array($question['options'] ?? null) ? $question['options'] : [];
            $optionRows = [];
            foreach (['A', 'B', 'C', 'D'] as $optionIndex => $letter) {
                $optionText = trim((string)($rawOptions[$optionIndex] ?? $rawOptions[$letter] ?? ''));
                if ($optionText !== '') $optionRows[] = ['letter' => $letter, 'text' => $optionText];
            }
            if ($itemType === 'True or False') $optionRows = [['letter' => '', 'text' => 'True'], ['letter' => '', 'text' => 'False']];
            $correctOption = strtoupper(trim((string)($question['correctOption'] ?? '')));
            $correctOptionText = '';
            foreach ($optionRows as $optionRow) if ($optionRow['letter'] === $correctOption) { $correctOptionText = $optionRow['text']; break; }
            $showSuggestedAnswer = $answer !== '' && ($correctOptionText === '' || mb_strtolower($answer) !== mb_strtolower($correctOptionText));
        ?>
            <section class="question">
                <h2>Item <?= (int)$index + 1 ?>. <?= nl2br(e($prompt)) ?></h2>
                <?php if ($optionRows): ?><div class="options"><?php foreach ($optionRows as $optionRow): ?><p class="option"><?php if ($optionRow['letter'] !== ''): ?><b><?= e($optionRow['letter']) ?>.</b> <?= nl2br(e($optionRow['text'])) ?><?php else: ?><span class="answer-mark">□</span> <?= nl2br(e($optionRow['text'])) ?><?php endif; ?></p><?php endforeach; ?></div><?php endif; ?>
                <?php if ($mode === 'questions'): ?><div style="height:22px"></div><?php else: ?>
                    <div class="answer">
                        <?php if ($correctOptionText !== ''): ?><span class="answer-label">Correct answer:</span> <?= e($correctOption) ?>. <?= nl2br(e($correctOptionText)) ?><?php elseif ($answer !== ''): ?><span class="answer-label">Suggested answer:</span> <?= nl2br(e($answer)) ?><?php else: ?><em>No suggested answer entered; teacher review required.</em><?php endif; ?>
                        <?php if ($showSuggestedAnswer): ?><p class="answer-note"><span class="answer-label">Suggested answer / teacher note:</span> <?= nl2br(e($answer)) ?></p><?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        <?php if ($mode === 'answer-key'): ?><p class="document-note">Verify all suggested answers and scoring decisions before using this assessment.</p><?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
