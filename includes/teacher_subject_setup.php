<?php
declare(strict_types=1);

function teacher_subject_setup_ready(PDO $pdo): bool
{
    $query = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND ((table_name = 'teacher_subjects' AND column_name = 'description') OR (table_name = 'teacher_subject_sections' AND column_name IN ('subject_id', 'grade_level', 'section_name')))");
    return (int)$query->fetchColumn() === 4;
}

function teacher_subject_section_key(string $grade, string $section): string
{
    return json_encode([$grade, $section], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function teacher_assessment_sections_ready(PDO $pdo): bool
{
    return (int)$pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_score_type_sections' AND column_name IN ('score_type_id', 'grade_level', 'section_name')")->fetchColumn() === 3;
}

function teacher_assessment_type_sections(PDO $pdo, int $teacherId): array
{
    $query = $pdo->prepare('SELECT ts.* FROM teacher_score_type_sections ts JOIN teacher_score_types t ON t.id = ts.score_type_id WHERE t.teacher_id = ? ORDER BY ts.grade_level, ts.section_name');
    $query->execute([$teacherId]);
    $sections = [];
    foreach ($query->fetchAll() as $row) $sections[(int)$row['score_type_id']][teacher_subject_section_key($row['grade_level'], $row['section_name'])] = $row;
    return $sections;
}

function teacher_assessment_type_matches(array $sections, string $grade, string $section): bool
{
    return !$sections || isset($sections[teacher_subject_section_key($grade, $section)]);
}

function teacher_assessment_add_type(PDO $pdo, int $teacherId, int $subjectId, string $typeName, string $sectionKey, array $options): void
{
    if (!isset($options[$sectionKey])) throw new DomainException('Choose a class for this assessment type.');
    if ($typeName === '' || mb_strlen($typeName) > 80 || in_array(mb_strtolower($typeName), ['exam', 'other'], true)) throw new DomainException('Enter a specific assessment type up to 80 characters. Use Midterm Exam or Final Exam instead of Exam or Other.');
    $section = $options[$sectionKey];
    $pdo->beginTransaction();
    $query = $pdo->prepare('SELECT id FROM teacher_subjects WHERE id = ? AND teacher_id = ? FOR UPDATE');
    $query->execute([$subjectId, $teacherId]);
    if (!$query->fetch()) throw new DomainException('Choose one of your subjects.');
    $query = $pdo->prepare('SELECT grade_level, section_name FROM teacher_subject_sections WHERE subject_id = ?');
    $query->execute([$subjectId]);
    $subjectSections = $query->fetchAll();
    if (!$subjectSections) {
        $query = $pdo->prepare('INSERT INTO teacher_subject_sections (subject_id, grade_level, section_name) VALUES (?, ?, ?)');
        $query->execute([$subjectId, $section['grade_level'], $section['section_name']]);
    } else {
        $subjectHasClass = false;
        foreach ($subjectSections as $subjectSection) {
            if (teacher_subject_section_key($subjectSection['grade_level'], $subjectSection['section_name']) === $sectionKey) $subjectHasClass = true;
        }
        if (!$subjectHasClass) throw new DomainException('This subject is already assigned to other classes. Add the selected class in the subject Edit form first.');
    }
    $query = $pdo->prepare('SELECT id FROM teacher_score_types WHERE subject_id = ? AND teacher_id = ? AND type_name = ?');
    $query->execute([$subjectId, $teacherId, $typeName]);
    $typeId = (int)$query->fetchColumn();
    if ($typeId) {
        $query = $pdo->prepare('SELECT grade_level, section_name FROM teacher_score_type_sections WHERE score_type_id = ?');
        $query->execute([$typeId]);
        $existing = $query->fetchAll();
        if (!$existing) throw new DomainException('That assessment type is already available for every class assigned to this subject.');
        foreach ($existing as $row) {
            if (teacher_subject_section_key($row['grade_level'], $row['section_name']) === $sectionKey) throw new DomainException('That assessment type already exists for this subject and class.');
        }
    } else {
        $query = $pdo->prepare('INSERT INTO teacher_score_types (teacher_id, subject_id, type_name) VALUES (?, ?, ?)');
        $query->execute([$teacherId, $subjectId, $typeName]);
        $typeId = (int)$pdo->lastInsertId();
    }
    $query = $pdo->prepare('INSERT INTO teacher_score_type_sections (score_type_id, grade_level, section_name) VALUES (?, ?, ?)');
    $query->execute([$typeId, $section['grade_level'], $section['section_name']]);
    $pdo->commit();
}

function teacher_subject_section_label(string $grade, string $section): string
{
    $grade = trim($grade);
    $section = trim($section);
    if (ctype_digit($grade)) $grade = 'Grade ' . $grade;
    if (!preg_match('/^section\b/i', $section)) $section = 'Section ' . $section;
    return $grade . ' ' . $section;
}

function teacher_subject_section_options(PDO $pdo, int $teacherId, bool $setupReady): array
{
    $rows = $pdo->query("SELECT DISTINCT lp.grade_level, lp.section_name FROM learner_profiles lp JOIN users u ON u.id = lp.user_id WHERE u.role = 'learner' AND u.status = 'active' AND TRIM(COALESCE(lp.grade_level, '')) <> '' AND TRIM(COALESCE(lp.section_name, '')) <> ''")->fetchAll();
    $table = $pdo->query("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_classes'")->fetchColumn();
    if ($table) {
        $query = $pdo->prepare('SELECT grade_level, section_name FROM teacher_classes WHERE teacher_id = ?');
        $query->execute([$teacherId]);
        $rows = array_merge($rows, $query->fetchAll());
    }
    if ($setupReady) {
        $query = $pdo->prepare('SELECT ss.grade_level, ss.section_name FROM teacher_subject_sections ss JOIN teacher_subjects s ON s.id = ss.subject_id WHERE s.teacher_id = ?');
        $query->execute([$teacherId]);
        $rows = array_merge($rows, $query->fetchAll());
    }
    $options = [];
    foreach ($rows as $row) {
        $grade = trim((string)$row['grade_level']);
        $section = trim((string)$row['section_name']);
        if ($grade === '' || $section === '') continue;
        $options[teacher_subject_section_key($grade, $section)] = ['grade_level' => $grade, 'section_name' => $section];
    }
    uasort($options, static fn(array $a, array $b): int => strnatcasecmp($a['grade_level'], $b['grade_level']) ?: strnatcasecmp($a['section_name'], $b['section_name']));
    return $options;
}

function teacher_subject_validate_details(array $post, array $options): array
{
    $description = trim(is_string($post['description'] ?? null) ? $post['description'] : '');
    if (mb_strlen($description) > 2000) throw new DomainException('Keep the subject description within 2,000 characters.');
    $sections = $post['subject_sections'] ?? [];
    if (!is_array($sections) || !$sections) throw new DomainException('Choose at least one grade and section for this subject.');
    foreach ($sections as $key) {
        if (!is_string($key) || !isset($options[$key])) throw new DomainException('Choose a section from the available list.');
    }
    return [$description, array_unique($sections)];
}

function teacher_subject_save_sections(PDO $pdo, int $subjectId, array $keys, array $options): void
{
    $query = $pdo->prepare('DELETE FROM teacher_subject_sections WHERE subject_id = ?');
    $query->execute([$subjectId]);
    $insert = $pdo->prepare('INSERT INTO teacher_subject_sections (subject_id, grade_level, section_name) VALUES (?, ?, ?)');
    foreach ($keys as $key) $insert->execute([$subjectId, $options[$key]['grade_level'], $options[$key]['section_name']]);
}
