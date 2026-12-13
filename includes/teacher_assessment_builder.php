<?php

function teacher_assessment_status_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $query = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'assessments' AND column_name = 'assessment_status' LIMIT 1");
        $query->execute();
        return $ready = (bool)$query->fetchColumn();
    } catch (Throwable) {
        return $ready = false;
    }
}

function teacher_assessment_builder_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $required = [
        'assessments' => ['assessment_status', 'teacher_term_tos_id'],
        'assessment_items' => ['question_type', 'choices_json', 'answer_key', 'scoring_rubric', 'generation_source'],
    ];
    $query = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    foreach ($required as $table => $columns) {
        foreach ($columns as $column) {
            $query->execute([$table, $column]);
            if (!$query->fetchColumn()) {
                $query->closeCursor();
                return $ready = false;
            }
            $query->closeCursor();
        }
    }
    return $ready = true;
}

function teacher_assessment_builder_normalize_items(array $input): array
{
    $items = $input['items'] ?? null;
    if (!is_array($items)) throw new DomainException('Add at least one question to the assessment.');
    $normalized = [];
    $total = 0.0;
    $levels = ['remember', 'understand', 'apply', 'analyze', 'evaluate', 'create'];
    $types = ['multiple_choice', 'true_false', 'matching', 'short_answer', 'essay'];
    foreach ($items as $item) {
        if (!is_array($item)) continue;
        $question = trim((string)($item['question'] ?? ''));
        if ($question === '') throw new DomainException('Enter a prompt for every question, or remove the blank question before saving.');
        $type = (string)($item['question_type'] ?? 'short_answer');
        $level = (string)($item['cognitive_level'] ?? 'understand');
        $objective = trim((string)($item['objective_focus'] ?? ''));
        $answerKey = trim((string)($item['answer_key'] ?? ''));
        $rubric = trim((string)($item['scoring_rubric'] ?? ''));
        $points = filter_var($item['points'] ?? null, FILTER_VALIDATE_FLOAT);
        $source = in_array(($item['generation_source'] ?? ''), ['manual', 'gemini'], true) ? (string)$item['generation_source'] : 'manual';
        if (!in_array($type, $types, true)) throw new DomainException('Choose a valid question type for each item.');
        if (!in_array($level, $levels, true)) $level = 'understand';
        if (mb_strlen($question, 'UTF-8') > 4000) throw new DomainException('Question prompts must be 4,000 characters or fewer.');
        if (mb_strlen($objective, 'UTF-8') > 500) throw new DomainException('An objective reference cannot exceed 500 characters.');
        if ($points === false || $points <= 0 || $points > 10000) throw new DomainException('Set each question to a point value greater than zero and no more than 10,000.');
        if (mb_strlen($answerKey, 'UTF-8') > 3000) throw new DomainException('Answer keys must be 3,000 characters or fewer.');
        if (mb_strlen($rubric, 'UTF-8') > 4000) throw new DomainException('Scoring rubrics must be 4,000 characters or fewer.');
        $choices = [];
        if ($type === 'multiple_choice' || $type === 'matching') {
            $rawChoices = is_array($item['choices'] ?? null) ? $item['choices'] : preg_split('/\r\n|\r|\n/', (string)($item['choices_text'] ?? ''));
            foreach ($rawChoices as $choice) {
                $choice = trim((string)$choice);
                if ($choice !== '') {
                    if (mb_strlen($choice, 'UTF-8') > 500) throw new DomainException('Each answer choice or matching pair must be 500 characters or fewer.');
                    $choices[] = $choice;
                }
            }
            $choiceName = $type === 'multiple_choice' ? 'Multiple-choice questions need' : 'Matching questions need';
            if (count($choices) < 2) throw new DomainException($choiceName . ' at least two ' . ($type === 'multiple_choice' ? 'answer choices.' : 'pairs.'));
            if (count($choices) > 8) throw new DomainException('Each question can have at most eight answer choices or matching pairs.');
            if ($answerKey === '') throw new DomainException('Add the correct answer for each multiple-choice or matching question.');
            if ($type === 'multiple_choice' && !in_array($answerKey, $choices, true)) throw new DomainException('Multiple-choice answer keys must exactly match one of the choices.');
        } elseif ($type === 'true_false' && !in_array(mb_strtolower($answerKey, 'UTF-8'), ['true', 'false'], true)) {
            throw new DomainException('True/false items need an answer key of True or False.');
        }
        $points = round((float)$points, 2);
        $total += $points;
        $normalized[] = [
            'question' => $question,
            'question_type' => $type,
            'choices' => $choices,
            'answer_key' => $answerKey,
            'scoring_rubric' => $rubric,
            'objective_focus' => $objective,
            'cognitive_level' => $level,
            'points' => $points,
            'generation_source' => $source,
        ];
    }
    if (!$normalized) throw new DomainException('Add at least one complete question to the assessment.');
    if (count($normalized) > 300 || $total > 10000) throw new DomainException('An assessment can have up to 300 items and 10,000 total points.');
    return ['items' => $normalized, 'total_points' => round($total, 2)];
}

function teacher_assessment_builder_save_items(PDO $pdo, int $assessmentId, array $items): void
{
    $pdo->prepare('DELETE FROM assessment_items WHERE assessment_id = ?')->execute([$assessmentId]);
    $insert = $pdo->prepare('INSERT INTO assessment_items (assessment_id, item_order, prompt, objective_focus, cognitive_level, points, question_type, choices_json, answer_key, scoring_rubric, generation_source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($items as $index => $item) {
        $choices = $item['choices'] ? json_encode($item['choices'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) : null;
        $insert->execute([
            $assessmentId,
            $index + 1,
            $item['question'],
            $item['objective_focus'],
            $item['cognitive_level'],
            number_format((float)$item['points'], 2, '.', ''),
            $item['question_type'],
            $choices,
            $item['answer_key'] !== '' ? $item['answer_key'] : null,
            $item['scoring_rubric'] !== '' ? $item['scoring_rubric'] : null,
            $item['generation_source'],
        ]);
    }
}
