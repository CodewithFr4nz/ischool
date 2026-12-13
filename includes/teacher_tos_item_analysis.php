<?php
declare(strict_types=1);

require_once __DIR__ . '/teacher_approved_lesson_tools.php';
require_once __DIR__ . '/teacher_sf1_classes.php';

function teacher_tos_item_analysis_schema_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_tos_item_analyses', 'teacher_tos_item_analysis_responses')");
        $query->execute();
        return (int)$query->fetchColumn() === 2;
    } catch (Throwable) {
        return false;
    }
}

function teacher_tos_item_analysis_tos(PDO $pdo, int $teacherId, int $tosId): ?array
{
    $query = $pdo->prepare('SELECT id, tos_json FROM teacher_term_tos WHERE id = ? AND teacher_id = ? LIMIT 1');
    $query->execute([$tosId, $teacherId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) return null;
    $data = json_decode((string)$row['tos_json'], true);
    if (!is_array($data)) return null;
    $totalItems = filter_var($data['totalItems'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
    if ($totalItems === false || !is_array($data['competencies'] ?? null) || !$data['competencies']) return null;
    $data['totalItems'] = $totalItems;
    $data['competencies'] = array_values(array_filter($data['competencies'], static fn($row): bool => is_array($row) && trim((string)($row['competency'] ?? '')) !== ''));
    if (!$data['competencies']) return null;
    return ['id' => (int)$row['id'], 'data' => $data];
}

function teacher_tos_item_analysis_class(PDO $pdo, int $teacherId, int $classId): ?array
{
    if (!teacher_sf1_classes_schema_ready($pdo)) return null;
    return teacher_sf1_class($pdo, $teacherId, $classId);
}

function teacher_tos_item_analysis_save_setup(PDO $pdo, int $teacherId, int $tosId, int $classId, array $rawMap): int
{
    if (!teacher_tos_item_analysis_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_tos_item_analysis.sql to save item analysis.');
    $tos = teacher_tos_item_analysis_tos($pdo, $teacherId, $tosId);
    if (!$tos) throw new DomainException('Choose one of your saved TOS records with learning competencies.');
    $class = teacher_tos_item_analysis_class($pdo, $teacherId, $classId);
    if (!$class) throw new DomainException('Choose a class that belongs to your account. Set up the class roster first if needed.');
    if (mb_strtolower(trim((string)$class['grade_level'])) !== mb_strtolower(trim((string)($tos['data']['gradeLevel'] ?? '')))) {
        throw new DomainException('The class grade level must match the grade level in the selected TOS.');
    }
    $competencyCount = count($tos['data']['competencies']);
    $itemCount = (int)$tos['data']['totalItems'];
    if (count($rawMap) !== $itemCount) throw new DomainException('Assign every test item to a learning competency before saving.');
    $map = [];
    for ($item = 1; $item <= $itemCount; $item++) {
        $value = filter_var($rawMap[$item] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $competencyCount - 1]]);
        if ($value === false) throw new DomainException('Assign every test item to a valid learning competency.');
        $map[] = (int)$value;
    }
    $encoded = json_encode($map, JSON_THROW_ON_ERROR);
    $save = $pdo->prepare('INSERT INTO teacher_tos_item_analyses (teacher_id, tos_id, class_id, item_competencies_json) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE item_competencies_json = VALUES(item_competencies_json), updated_at = CURRENT_TIMESTAMP');
    $save->execute([$teacherId, $tosId, $classId, $encoded]);
    $find = $pdo->prepare('SELECT id FROM teacher_tos_item_analyses WHERE teacher_id = ? AND tos_id = ? AND class_id = ? LIMIT 1');
    $find->execute([$teacherId, $tosId, $classId]);
    return (int)$find->fetchColumn();
}

function teacher_tos_item_analysis_save_responses(PDO $pdo, int $teacherId, int $analysisId, int $learnerId, array $rawAnswers): void
{
    if (!teacher_tos_item_analysis_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_tos_item_analysis.sql to save item analysis.');
    $query = $pdo->prepare('SELECT a.id, a.class_id, a.tos_id, a.item_competencies_json, t.tos_json FROM teacher_tos_item_analyses a JOIN teacher_term_tos t ON t.id = a.tos_id AND t.teacher_id = a.teacher_id WHERE a.id = ? AND a.teacher_id = ? LIMIT 1');
    $query->execute([$analysisId, $teacherId]);
    $analysis = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($analysis)) throw new DomainException('That item analysis is not available in your account.');
    $tosData = json_decode((string)$analysis['tos_json'], true);
    $itemCount = is_array($tosData) ? filter_var($tosData['totalItems'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]) : false;
    if ($itemCount === false || count($rawAnswers) !== $itemCount) throw new DomainException('Enter a correct or incorrect result for every item.');
    $competencyMap = json_decode((string)($analysis['item_competencies_json'] ?? ''), true);
    $competencies = is_array($tosData) && is_array($tosData['competencies'] ?? null) ? array_values(array_filter($tosData['competencies'], static fn($row): bool => is_array($row) && trim((string)($row['competency'] ?? '')) !== '')) : [];
    if (!is_array($competencyMap) || count($competencyMap) !== $itemCount || !$competencies) throw new DomainException('Review and save the item-to-competency mapping before entering learner results.');
    foreach ($competencyMap as $competencyIndex) if (!is_int($competencyIndex) || $competencyIndex < 0 || $competencyIndex >= count($competencies)) throw new DomainException('Review and save the item-to-competency mapping before entering learner results.');
    $membership = $pdo->prepare("SELECT COUNT(*) FROM teacher_class_learners cl JOIN teacher_classes c ON c.id = cl.class_id JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND c.teacher_id = ? AND cl.learner_user_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'");
    $membership->execute([(int)$analysis['class_id'], $teacherId, $learnerId]);
    if ((int)$membership->fetchColumn() !== 1) throw new DomainException('Choose an active learner from this class roster.');
    $answers = [];
    for ($item = 1; $item <= $itemCount; $item++) {
        if (!array_key_exists($item, $rawAnswers) || !in_array((string)$rawAnswers[$item], ['0', '1'], true)) throw new DomainException('Enter a correct or incorrect result for every item.');
        $answers[] = (int)$rawAnswers[$item];
    }
    $save = $pdo->prepare('INSERT INTO teacher_tos_item_analysis_responses (analysis_id, learner_user_id, answers_json) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE answers_json = VALUES(answers_json), updated_at = CURRENT_TIMESTAMP');
    $save->execute([$analysisId, $learnerId, json_encode($answers, JSON_THROW_ON_ERROR)]);
}

function teacher_tos_item_analysis_compute(array $tosData, array $competencyMap, array $responses): array
{
    $itemCount = (int)($tosData['totalItems'] ?? 0);
    $competencies = array_values(array_filter($tosData['competencies'] ?? [], static fn($row): bool => is_array($row) && trim((string)($row['competency'] ?? '')) !== ''));
    $items = [];
    foreach ($responses as $response) {
        $answers = json_decode((string)($response['answers_json'] ?? ''), true);
        if (!is_array($answers) || count($answers) !== $itemCount) continue;
        $answers = array_values($answers);
        if (count(array_filter($answers, static fn($value): bool => in_array((string)$value, ['0', '1'], true))) !== $itemCount) continue;
        $response['answers'] = array_map('intval', $answers);
        $response['total_correct'] = array_sum($response['answers']);
        $items[] = $response;
    }
    usort($items, static fn(array $left, array $right): int => ($right['total_correct'] <=> $left['total_correct']) ?: strcasecmp((string)$left['full_name'], (string)$right['full_name']));
    $learnerCount = count($items);
    $allCorrect = array_sum(array_column($items, 'total_correct'));
    $itemStats = [];
    $groupSize = $learnerCount >= 4 ? max(1, (int)floor($learnerCount * 0.27)) : 0;
    for ($item = 1; $item <= $itemCount; $item++) {
        $correct = 0;
        foreach ($items as $learner) $correct += $learner['answers'][$item - 1];
        $upperCorrect = 0;
        $lowerCorrect = 0;
        if ($groupSize > 0) {
            for ($index = 0; $index < $groupSize; $index++) {
                $upperCorrect += $items[$index]['answers'][$item - 1];
                $lowerCorrect += $items[$learnerCount - 1 - $index]['answers'][$item - 1];
            }
        }
        $itemStats[] = [
            'number' => $item,
            'correct' => $correct,
            'learner_count' => $learnerCount,
            'facility' => $learnerCount > 0 ? ($correct / $learnerCount) * 100 : null,
            'discrimination' => $groupSize > 0 ? ($upperCorrect / $groupSize) - ($lowerCorrect / $groupSize) : null,
            'group_size' => $groupSize,
        ];
    }
    $competencyStats = [];
    foreach ($competencies as $index => $competency) {
        $mappedItems = [];
        foreach ($competencyMap as $itemIndex => $competencyIndex) if ((int)$competencyIndex === $index) $mappedItems[] = (int)$itemIndex;
        $correct = 0;
        foreach ($items as $learner) foreach ($mappedItems as $itemIndex) $correct += $learner['answers'][$itemIndex] ?? 0;
        $possible = $learnerCount * count($mappedItems);
        $competencyStats[] = [
            'competency' => (string)$competency['competency'],
            'code' => (string)($competency['code'] ?? ''),
            'item_count' => count($mappedItems),
            'correct' => $correct,
            'possible' => $possible,
            'mastery' => $possible > 0 ? ($correct / $possible) * 100 : null,
        ];
    }
    usort($competencyStats, static fn(array $left, array $right): int => ($left['mastery'] ?? 101) <=> ($right['mastery'] ?? 101));
    return [
        'learner_count' => $learnerCount,
        'mps' => $learnerCount > 0 && $itemCount > 0 ? ($allCorrect / ($learnerCount * $itemCount)) * 100 : null,
        'item_stats' => $itemStats,
        'competency_stats' => $competencyStats,
        'group_size' => $groupSize,
    ];
}
