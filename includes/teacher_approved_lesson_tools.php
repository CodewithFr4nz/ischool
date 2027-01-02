<?php
declare(strict_types=1);

require_once __DIR__ . '/ilaw_lesson_plans.php';

function teacher_lesson_tos_schema_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_lesson_tos'");
        $query->execute();
        return (int)$query->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
}

function teacher_term_tos_schema_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_term_tos'");
        $query->execute();
        return (int)$query->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
}

function teacher_term_tos_period_key(array $data): string
{
    $parts = [
        (string)($data['schoolYear'] ?? ''),
        (string)($data['quarter'] ?? ''),
        (string)($data['gradeLevel'] ?? ''),
        (string)($data['learningArea'] ?? ''),
    ];
    $normalized = array_map(static fn(string $value): string => mb_strtolower(trim($value)), $parts);
    return hash('sha256', implode('|', $normalized));
}

function teacher_term_tos_validate(string $json): array
{
    $data = teacher_lesson_tos_validate($json);
    $rawPlanIds = $data['lessonPlanIds'] ?? null;
    if (!is_array($rawPlanIds) || count($rawPlanIds) < 1 || count($rawPlanIds) > 40) throw new DomainException('Select between 1 and 40 approved lesson plans for this term.');
    $planIds = [];
    foreach ($rawPlanIds as $planId) {
        $planId = filter_var($planId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($planId === false) throw new DomainException('A selected lesson plan is invalid.');
        $planIds[(int)$planId] = (int)$planId;
    }
    $data['lessonPlanIds'] = array_values($planIds);

    $rawParts = $data['testParts'] ?? null;
    if (!is_array($rawParts) || count($rawParts) < 1 || count($rawParts) > 12) throw new DomainException('Add between 1 and 12 test parts.');
    $parts = [];
    $assignedItems = 0;
    $allowedPartTypes = ['Multiple Choice', 'True or False', 'Matching', 'Short Answer', 'Essay'];
    foreach ($rawParts as $part) {
        if (!is_array($part)) throw new DomainException('A test part is invalid.');
        $items = filter_var($part['items'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
        if ($items === false) throw new DomainException('Each test part needs at least one item.');
        $assignedItems += $items;
        $type = trim((string)($part['type'] ?? ''));
        if (!in_array($type, $allowedPartTypes, true)) throw new DomainException('Choose a valid test-part type.');
        $parts[] = [
            'type' => $type,
            'items' => $items,
        ];
    }
    if ($assignedItems !== (int)$data['totalItems']) throw new DomainException('Test-part item counts must equal the total number of items.');
    $data['testParts'] = $parts;
    return $data;
}

function teacher_term_tos_matching_drafts(PDO $pdo, int $teacherId, array $planIds): array
{
    $query = $pdo->prepare("SELECT id, JSON_UNQUOTE(JSON_EXTRACT(tos_json, '$.testTitle')) AS title,
            JSON_UNQUOTE(JSON_EXTRACT(tos_json, '$.quarter')) AS term,
            JSON_UNQUOTE(JSON_EXTRACT(tos_json, '$.schoolYear')) AS schoolYear,
            JSON_EXTRACT(tos_json, '$.lessonPlanIds') AS lessonPlanIds
        FROM teacher_term_tos
        WHERE teacher_id = ? AND JSON_CONTAINS(tos_json, ?, '$.lessonPlanIds')
        ORDER BY JSON_LENGTH(tos_json, '$.lessonPlanIds'), updated_at DESC, id DESC");
    $query->execute([$teacherId, json_encode(array_values($planIds), JSON_THROW_ON_ERROR)]);
    $drafts = $query->fetchAll(PDO::FETCH_ASSOC);
    $additionalIds = [];
    foreach ($drafts as $index => $draft) {
        $linkedIds = json_decode($draft['lessonPlanIds'], true, 32, JSON_THROW_ON_ERROR);
        $additionalPlans = array_values(array_diff($linkedIds, $planIds));
        $drafts[$index]['additionalPlans'] = $additionalPlans;
        unset($drafts[$index]['lessonPlanIds']);
        foreach ($additionalPlans as $id) $additionalIds[$id] = $id;
    }
    if ($additionalIds) {
        $marks = implode(',', array_fill(0, count($additionalIds), '?'));
        $plans = $pdo->prepare("SELECT id, title FROM lesson_plans WHERE teacher_id = ? AND id IN ($marks)");
        $plans->execute(array_merge([$teacherId], array_values($additionalIds)));
        $titles = $plans->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($drafts as $index => $draft) {
            $drafts[$index]['additionalPlans'] = array_map(static fn($id) => $titles[$id] ?? "Lesson plan #$id", $draft['additionalPlans']);
        }
    }
    return $drafts;
}

function teacher_term_tos_save_payload(PDO $pdo, int $teacherId, string $json, int $draftId = 0): int
{
    if (!teacher_term_tos_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_term_tos.sql to save a term TOS.');
    $tosData = teacher_term_tos_validate($json);
    $planIds = $tosData['lessonPlanIds'];
    $marks = implode(',', array_fill(0, count($planIds), '?'));
    $approvedPlans = $pdo->prepare("SELECT id, subject, grade_level FROM lesson_plans WHERE teacher_id = ? AND workflow_status = 'approved' AND ilaw_content IS NOT NULL AND id IN ($marks)");
    $approvedPlans->execute(array_merge([$teacherId], $planIds));
    $approvedPlanRows = $approvedPlans->fetchAll(PDO::FETCH_ASSOC);
    if (count($approvedPlanRows) !== count($planIds)) throw new DomainException('Choose only lesson plans that are still approved and belong to your account.');
    $planSubjects = array_unique(array_map(static fn(array $plan): string => mb_strtolower(trim((string)$plan['subject'])), $approvedPlanRows));
    $planGrades = array_unique(array_map(static fn(array $plan): string => mb_strtolower(trim((string)$plan['grade_level'])), $approvedPlanRows));
    if (count($planSubjects) !== 1 || count($planGrades) !== 1) throw new DomainException('A Table of Specifications must use approved lesson plans from one learning area and one grade level.');
    if (array_values($planSubjects)[0] !== mb_strtolower(trim((string)$tosData['learningArea'])) || array_values($planGrades)[0] !== mb_strtolower(trim((string)$tosData['gradeLevel']))) throw new DomainException('The TOS learning area and grade level must match the selected approved lesson plans.');

    $tosJson = json_encode($tosData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    $periodKey = teacher_term_tos_period_key($tosData);
    $periodConflict = 'Another TOS draft already uses this school year, term, grade and learning area. Choose a different period or edit that draft in Saved drafts.';
    if ($draftId > 0) {
        $update = $pdo->prepare('UPDATE teacher_term_tos SET period_key = ?, tos_json = ? WHERE id = ? AND teacher_id = ?');
        try {
            $update->execute([$periodKey, $tosJson, $draftId, $teacherId]);
        } catch (PDOException $error) {
            if ((int)($error->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException($periodConflict);
            }
            throw $error;
        }
        if ($update->rowCount() === 0) {
            $exists = $pdo->prepare('SELECT 1 FROM teacher_term_tos WHERE id = ? AND teacher_id = ?');
            $exists->execute([$draftId, $teacherId]);
            if (!$exists->fetchColumn()) throw new DomainException('This TOS draft is no longer available in your account.');
        }
        return $draftId;
    }
    $saveTos = $pdo->prepare('INSERT INTO teacher_term_tos (teacher_id, period_key, tos_json) VALUES (?, ?, ?)');
    try {
        $saveTos->execute([$teacherId, $periodKey, $tosJson]);
        return (int)$pdo->lastInsertId();
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1062) throw $error;
        // Recover an identical retried save without overwriting a different blueprint.
        $findTos = $pdo->prepare('SELECT id, tos_json FROM teacher_term_tos WHERE teacher_id = ? AND period_key = ?');
        $findTos->execute([$teacherId, $periodKey]);
        $existing = $findTos->fetch(PDO::FETCH_ASSOC);
        if ($existing && $existing['tos_json'] === $tosJson) return (int)$existing['id'];
        throw new DomainException($periodConflict);
    }
}

function teacher_get_approved_lesson(PDO $pdo, int $teacherId, int $lessonPlanId): ?array
{
    if (!ilaw_lesson_workflow_ready($pdo)) return null;
    $query = $pdo->prepare("SELECT lp.id, lp.teacher_id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.created_at, lp.updated_at, lp.workflow_status, lp.ilaw_content, u.full_name AS teacher_name
        FROM lesson_plans lp JOIN users u ON u.id = lp.teacher_id
        WHERE lp.id = ? AND lp.teacher_id = ? AND lp.workflow_status = 'approved' AND lp.ilaw_content IS NOT NULL LIMIT 1");
    $query->execute([$lessonPlanId, $teacherId]);
    $row = $query->fetch();
    if (!is_array($row)) return null;
    $row['content'] = json_decode((string)$row['ilaw_content'], true);
    if (!is_array($row['content']) || !is_array($row['content']['meta'] ?? null) || !is_array($row['content']['sessions'] ?? null)) return null;
    $row['content']['meta']['lessonId'] = (int)$row['id'];
    $row['content']['meta']['lessonTitle'] = (string)$row['title'];
    $row['content']['meta']['subject'] = (string)$row['subject'];
    $row['content']['meta']['gradeLevel'] = (string)$row['grade_level'];
    $row['content']['meta']['topic'] = (string)$row['topic'];
    $row['content']['meta']['workflowStatus'] = (string)$row['workflow_status'];
    $row['content']['meta']['approvalRecord'] = ilaw_lesson_approval_record($pdo, (int)$row['id'], 'approved', (string)$row['teacher_name'], (string)$row['created_at']);
    return $row;
}

function teacher_get_lesson_for_presentation(PDO $pdo, int $teacherId, int $lessonPlanId): ?array
{
    $workflowReady = ilaw_lesson_workflow_ready($pdo);
    $workflowColumn = $workflowReady ? 'lp.workflow_status' : "'draft'";
    $query = $pdo->prepare("SELECT lp.id, lp.teacher_id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.created_at, lp.updated_at, {$workflowColumn} AS workflow_status, lp.ilaw_content, u.full_name AS teacher_name
        FROM lesson_plans lp JOIN users u ON u.id = lp.teacher_id
        WHERE lp.id = ? AND lp.teacher_id = ? AND lp.ilaw_content IS NOT NULL LIMIT 1");
    $query->execute([$lessonPlanId, $teacherId]);
    $row = $query->fetch();
    if (!is_array($row)) return null;
    $row['content'] = json_decode((string)$row['ilaw_content'], true);
    if (!is_array($row['content']) || !is_array($row['content']['meta'] ?? null) || !is_array($row['content']['sessions'] ?? null) || !empty($row['content']['meta']['isBlankTemplate'])) return null;
    $row['content']['meta']['lessonId'] = (int)$row['id'];
    $row['content']['meta']['lessonTitle'] = (string)$row['title'];
    $row['content']['meta']['subject'] = (string)$row['subject'];
    $row['content']['meta']['gradeLevel'] = (string)$row['grade_level'];
    $row['content']['meta']['topic'] = (string)$row['topic'];
    $row['content']['meta']['workflowStatus'] = (string)$row['workflow_status'];
    if ($workflowReady && $row['workflow_status'] === 'approved') {
        $row['content']['meta']['approvalRecord'] = ilaw_lesson_approval_record($pdo, (int)$row['id'], 'approved', (string)$row['teacher_name'], (string)$row['created_at']);
    }
    return $row;
}

function teacher_lesson_presentation_storage_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_lesson_presentations','teacher_lesson_presentation_storyboards')");
        $query->execute();
        return (int)$query->fetchColumn() === 2;
    } catch (Throwable) {
        return false;
    }
}

function teacher_lesson_presentation_saved_storyboard(PDO $pdo, int $teacherId, int $lessonPlanId): ?array
{
    if ($teacherId < 1 || $lessonPlanId < 1 || !teacher_lesson_presentation_storage_ready($pdo)) return null;
    $query = $pdo->prepare('SELECT p.original_filename, p.file_size, p.updated_at presentation_updated_at,
            s.slides_json, s.reviewed_at, s.updated_at storyboard_updated_at
        FROM teacher_lesson_presentations p
        JOIN teacher_lesson_presentation_storyboards s ON s.lesson_plan_id = p.lesson_plan_id AND s.teacher_id = p.teacher_id
        WHERE p.lesson_plan_id = ? AND p.teacher_id = ? LIMIT 1');
    $query->execute([$lessonPlanId, $teacherId]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) return null;
    $slides = json_decode((string)$row['slides_json'], true);
    if (!is_array($slides) || !$slides) return null;
    $row['slides'] = $slides;
    $row['updated_at_ms'] = max(0, (int)(strtotime((string)$row['storyboard_updated_at']) * 1000));
    return $row;
}

function teacher_lesson_tos_validate(string $json): array
{
    if (trim($json) === '') throw new DomainException('No TOS draft data was received. Fill in the TOS and try saving again.');
    if (strlen($json) > 200000) throw new DomainException('This TOS draft exceeds the 200,000-byte save limit. Shorten the content and try again.');
    try {
        $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new DomainException('The TOS draft could not be read.');
    }
    if (!is_array($data)) throw new DomainException('The TOS draft is invalid.');
    $text = static function (mixed $value, int $limit, string $label, bool $required = false): string {
        if (!is_scalar($value)) throw new DomainException('Enter a valid ' . $label . '.');
        $value = trim((string)$value);
        if (($required && $value === '') || mb_strlen($value) > $limit) throw new DomainException('Enter a valid ' . $label . '.');
        return $value;
    };
    $data['school'] = $text($data['school'] ?? '', 180, 'school name');
    $data['schoolId'] = $text($data['schoolId'] ?? '', 30, 'school ID');
    $data['quarter'] = $text($data['quarter'] ?? '', 30, 'quarter or term', true);
    $data['schoolYear'] = $text($data['schoolYear'] ?? '', 20, 'school year', true);
    $data['testTitle'] = $text($data['testTitle'] ?? '', 180, 'assessment title', true);
    $data['gradeLevel'] = $text($data['gradeLevel'] ?? '', 40, 'grade level', true);
    $data['learningArea'] = $text($data['learningArea'] ?? '', 100, 'learning area', true);
    $data['language'] = $text($data['language'] ?? 'English', 40, 'language', true);
    $data['instructions'] = $text($data['instructions'] ?? '', 3000, 'test instructions');
    $data['learnerDirections'] = $text($data['learnerDirections'] ?? '', 1500, 'learner directions');
    $totalItems = filter_var($data['totalItems'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
    if ($totalItems === false) throw new DomainException('Set the total test items from 1 to 300.');
    $data['totalItems'] = $totalItems;
    if (!is_array($data['domains'] ?? null) || count($data['domains']) !== 6) throw new DomainException('Set all six editable cognitive-domain weights.');
    $domainTotal = 0;
    $domains = [];
    foreach ($data['domains'] as $domain) {
        if (!is_array($domain)) throw new DomainException('A cognitive-domain entry is invalid.');
        $label = $text($domain['label'] ?? '', 80, 'cognitive-domain label', true);
        $percent = filter_var($domain['percent'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
        if ($percent === false) throw new DomainException('Use whole-number percentages for cognitive-domain weights.');
        $domainTotal += $percent;
        $domains[] = ['label' => $label, 'percent' => $percent];
    }
    if ($domainTotal !== 100) throw new DomainException('Cognitive-domain weights must add up to 100%.');
    if (!is_array($data['competencies'] ?? null) || count($data['competencies']) < 1 || count($data['competencies']) > 40) throw new DomainException('Add between 1 and 40 learning competencies.');
    $competencies = [];
    foreach ($data['competencies'] as $row) {
        if (!is_array($row)) throw new DomainException('A competency row is invalid.');
        $days = filter_var($row['days'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($days === false || $days <= 0 || $days > 1000) throw new DomainException('Each competency needs a number of learning days greater than zero.');
        $competencies[] = [
            'competency' => $text($row['competency'] ?? '', 500, 'learning competency', true),
            'code' => $text($row['code'] ?? '', 80, 'competency code'),
            'days' => (float)$days,
        ];
    }
    $data['domains'] = $domains;
    $data['competencies'] = $competencies;
    $questions = is_array($data['questions'] ?? null) ? array_slice($data['questions'], 0, $totalItems) : [];
    $data['questions'] = [];
    foreach ($questions as $index => $question) {
        if (!is_array($question)) throw new DomainException('A draft assessment item is invalid.');
        $rawOptions = is_array($question['options'] ?? null) ? $question['options'] : [];
        $optionLetters = ['A', 'B', 'C', 'D'];
        $normalizedOptions = [];
        foreach ($optionLetters as $optionIndex => $optionLetter) {
            $normalizedOptions[] = $text($rawOptions[$optionIndex] ?? $rawOptions[$optionLetter] ?? '', 500, 'answer choice');
        }
        $correctOption = strtoupper($text($question['correctOption'] ?? '', 1, 'correct option'));
        if (!in_array($correctOption, $optionLetters, true)) $correctOption = '';
        $data['questions'][] = [
            'itemNumber' => $index + 1,
            'itemType' => $text($question['itemType'] ?? '', 40, 'item type'),
            'cognitiveLevel' => $text($question['cognitiveLevel'] ?? '', 80, 'cognitive level'),
            'question' => $text($question['question'] ?? '', 2000, 'question text'),
            'options' => $normalizedOptions,
            'correctOption' => $correctOption,
            'answer' => $text($question['answer'] ?? '', 1000, 'suggested answer'),
            'outlineItem' => ($question['outlineItem'] ?? false) === true,
        ];
    }
    return $data;
}
