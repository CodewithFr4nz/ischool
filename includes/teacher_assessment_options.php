<?php
declare(strict_types=1);

function teacher_assessment_options_table_ready(PDO $pdo): bool
{
    $check = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
    $check->execute(['teacher_assessment_options']);
    $ready = (bool)$check->fetchColumn();
    $check->closeCursor();
    return $ready;
}

function teacher_assessment_phase_schema_ready(PDO $pdo): bool
{
    $check = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    $check->execute(['assessments', 'assessment_phase']);
    $ready = (bool)$check->fetchColumn();
    $check->closeCursor();
    return $ready;
}

function teacher_assessment_option_defaults(): array
{
    return [
        'type' => [
            ['quiz', 'Quiz', 10],
            ['exam', 'Examination', 20],
        ],
        'phase' => [
            ['formative', 'Formative', 10],
            ['summative', 'Summative', 20],
            ['practice', 'Practice', 30],
            ['pre_test', 'Pre-test', 40],
            ['post_test', 'Post-test', 50],
        ],
    ];
}

function teacher_assessment_options_seed(PDO $pdo, int $teacherId): void
{
    $values = [];
    $parameters = [];
    foreach (teacher_assessment_option_defaults() as $group => $options) {
        foreach ($options as [$value, $label, $sortOrder]) {
            $values[] = '(?, ?, ?, ?, ?)';
            array_push($parameters, $teacherId, $group, $value, $label, $sortOrder);
        }
    }
    if (!$values) return;
    $insert = $pdo->prepare('INSERT IGNORE INTO teacher_assessment_options (teacher_id, option_group, option_value, option_label, sort_order) VALUES ' . implode(', ', $values));
    $insert->execute($parameters);
}

function teacher_assessment_options_list(PDO $pdo, int $teacherId, string $group, bool $activeOnly = true): array
{
    if (!in_array($group, ['type', 'phase'], true)) return [];
    $sql = 'SELECT id, option_value, option_label, sort_order, is_active FROM teacher_assessment_options WHERE teacher_id = ? AND option_group = ?';
    if ($activeOnly) $sql .= ' AND is_active = 1';
    $sql .= ' ORDER BY sort_order, option_label, id';
    $query = $pdo->prepare($sql);
    $query->execute([$teacherId, $group]);
    return $query->fetchAll();
}

function teacher_assessment_options_label(array $options, string $value): string
{
    foreach ($options as $option) {
        if ((string)$option['option_value'] === $value) return (string)$option['option_label'];
    }
    $legacyLabels = [
        'quiz' => 'Quiz', 'exam' => 'Examination',
        'formative' => 'Formative', 'summative' => 'Summative',
        'practice' => 'Practice', 'pre_test' => 'Pre-test', 'post_test' => 'Post-test',
    ];
    return $legacyLabels[$value] ?? ucwords(str_replace(['_', '-'], ' ', $value));
}

function teacher_assessment_option_is_active(PDO $pdo, int $teacherId, string $group, string $value): bool
{
    if (!in_array($group, ['type', 'phase'], true) || $value === '') return false;
    $check = $pdo->prepare('SELECT 1 FROM teacher_assessment_options WHERE teacher_id = ? AND option_group = ? AND option_value = ? AND is_active = 1 LIMIT 1');
    $check->execute([$teacherId, $group, $value]);
    $active = (bool)$check->fetchColumn();
    $check->closeCursor();
    return $active;
}

function teacher_assessment_option_add(PDO $pdo, int $teacherId, string $group, string $label): void
{
    if (!in_array($group, ['type', 'phase'], true)) throw new DomainException('Choose whether to add an assessment type or phase.');
    $label = trim($label);
    if ($label === '' || mb_strlen($label) > 80) throw new DomainException('Enter an option name up to 80 characters.');

    $existing = $pdo->prepare('SELECT id, is_active FROM teacher_assessment_options WHERE teacher_id = ? AND option_group = ? AND (option_value = ? OR option_label = ?) LIMIT 1');
    $existing->execute([$teacherId, $group, $label, $label]);
    $row = $existing->fetch();
    if ($row) {
        if ((int)$row['is_active'] === 1) throw new DomainException('That option is already available in this dropdown.');
        $order = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM teacher_assessment_options WHERE teacher_id = ? AND option_group = ?');
        $order->execute([$teacherId, $group]);
        $nextOrder = min(65000, (int)$order->fetchColumn());
        $restore = $pdo->prepare('UPDATE teacher_assessment_options SET option_label = ?, is_active = 1, sort_order = ? WHERE id = ? AND teacher_id = ?');
        $restore->execute([$label, $nextOrder, $row['id'], $teacherId]);
        return;
    }

    $order = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM teacher_assessment_options WHERE teacher_id = ? AND option_group = ?');
    $order->execute([$teacherId, $group]);
    $nextOrder = min(65000, (int)$order->fetchColumn());
    $insert = $pdo->prepare('INSERT INTO teacher_assessment_options (teacher_id, option_group, option_value, option_label, sort_order) VALUES (?, ?, ?, ?, ?)');
    try {
        $insert->execute([$teacherId, $group, $label, $label, $nextOrder]);
    } catch (PDOException $exception) {
        if ((string)$exception->getCode() === '23000') throw new DomainException('That option is already available in this dropdown.');
        throw $exception;
    }
}

function teacher_assessment_option_remove(PDO $pdo, int $teacherId, string $group, int $optionId): void
{
    if (!in_array($group, ['type', 'phase'], true) || $optionId < 1) throw new DomainException('Choose an option to remove.');
    $count = $pdo->prepare('SELECT COUNT(*) FROM teacher_assessment_options WHERE teacher_id = ? AND option_group = ? AND is_active = 1');
    $count->execute([$teacherId, $group]);
    if ((int)$count->fetchColumn() <= 1) throw new DomainException('Keep at least one option in each dropdown. Add another option before removing this one.');
    $remove = $pdo->prepare('UPDATE teacher_assessment_options SET is_active = 0 WHERE id = ? AND teacher_id = ? AND option_group = ? AND is_active = 1');
    $remove->execute([$optionId, $teacherId, $group]);
    if ($remove->rowCount() !== 1) throw new DomainException('That option is no longer available. Refresh the page and try again.');
}

function teacher_assessment_option_value_is_valid(PDO $pdo, int $teacherId, string $group, string $value): bool
{
    if (teacher_assessment_options_table_ready($pdo)) return teacher_assessment_option_is_active($pdo, $teacherId, $group, $value);
    foreach (teacher_assessment_option_defaults()[$group] ?? [] as [$defaultValue]) {
        if ($value === $defaultValue) return true;
    }
    return false;
}
