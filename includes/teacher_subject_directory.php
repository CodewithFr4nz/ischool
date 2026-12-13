<?php
declare(strict_types=1);

function teacher_subject_directory_schema_ready(PDO $pdo): bool
{
    try {
        $tables = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_class_learners', 'teacher_class_subjects', 'teacher_subject_directory_classes', 'teacher_subject_sections', 'teacher_subjects', 'users')");
        if ((int)$tables->fetchColumn() !== 7) return false;
        $columns = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_classes' AND column_name IN ('school_year', 'grade_level', 'section_name')");
        return (int)$columns->fetchColumn() === 3;
    } catch (Throwable) {
        return false;
    }
}

/** @return array{id:int, grade_level:string, section_name:string, school_year:?string, class_name:string} */
function teacher_subject_directory_require_class(PDO $pdo, int $teacherId, int $classId, bool $lock = false): array
{
    if ($teacherId < 1 || $classId < 1) throw new DomainException('Choose one of your class directories.');
    $query = $pdo->prepare('SELECT id, grade_level, section_name, school_year, class_name FROM teacher_classes WHERE id = ? AND teacher_id = ?' . ($lock ? ' FOR UPDATE' : ''));
    $query->execute([$classId, $teacherId]);
    $class = $query->fetch(PDO::FETCH_ASSOC);
    if (!$class) throw new DomainException('That class directory could not be found. Refresh the page and try again.');
    return $class;
}

/** Return class-specific subject IDs, with a legacy fallback only before this class is configured. */
function teacher_subject_directory_subject_ids_for(PDO $pdo, int $teacherId, string $grade, string $section, string $schoolYear): ?array
{
    $classQuery = $pdo->prepare("SELECT id FROM teacher_classes WHERE teacher_id = ? AND grade_level = ? AND section_name = ? AND (school_year = ? OR school_year IS NULL OR school_year = '') ORDER BY CASE WHEN school_year = ? THEN 0 ELSE 1 END, id DESC LIMIT 1");
    $classQuery->execute([$teacherId, trim($grade), trim($section), trim($schoolYear), trim($schoolYear)]);
    $classId = (int)($classQuery->fetchColumn() ?: 0);
    if ($classId < 1) {
        $otherYearClass = $pdo->prepare('SELECT 1 FROM teacher_classes WHERE teacher_id = ? AND grade_level = ? AND section_name = ? LIMIT 1');
        $otherYearClass->execute([$teacherId, trim($grade), trim($section)]);
        return $otherYearClass->fetchColumn() ? [] : null;
    }

    $exactQuery = $pdo->prepare('SELECT subject_id FROM teacher_class_subjects WHERE class_id = ? AND teacher_id = ?');
    $exactQuery->execute([$classId, $teacherId]);
    $subjectIds = array_map('intval', $exactQuery->fetchAll(PDO::FETCH_COLUMN));

    $configuredQuery = $pdo->prepare('SELECT 1 FROM teacher_subject_directory_classes WHERE class_id = ? AND teacher_id = ? LIMIT 1');
    $configuredQuery->execute([$classId, $teacherId]);
    if (!$configuredQuery->fetchColumn()) {
        $legacyQuery = $pdo->prepare('SELECT s.id FROM teacher_subject_sections ss JOIN teacher_subjects s ON s.id = ss.subject_id AND s.teacher_id = ? WHERE TRIM(ss.grade_level) COLLATE utf8mb4_unicode_ci = TRIM(?) COLLATE utf8mb4_unicode_ci AND TRIM(ss.section_name) COLLATE utf8mb4_unicode_ci = TRIM(?) COLLATE utf8mb4_unicode_ci');
        $legacyQuery->execute([$teacherId, $grade, $section]);
        $subjectIds = array_merge($subjectIds, array_map('intval', $legacyQuery->fetchAll(PDO::FETCH_COLUMN)));
    }

    return array_values(array_unique($subjectIds));
}

/** Copy the old grade/section assignments into this exact class once. Caller owns the transaction. */
function teacher_subject_directory_initialize_locked(PDO $pdo, int $teacherId, array $class): bool
{
    $classId = (int)$class['id'];
    $check = $pdo->prepare('SELECT 1 FROM teacher_subject_directory_classes WHERE class_id = ? AND teacher_id = ? LIMIT 1');
    $check->execute([$classId, $teacherId]);
    if ($check->fetchColumn()) return false;

    // Preserve the class's existing exact links and bring forward any old grade/section links.
    $copy = $pdo->prepare('INSERT IGNORE INTO teacher_class_subjects (class_id, subject_id, teacher_id)
        SELECT ?, s.id, ?
        FROM teacher_subject_sections ss
        JOIN teacher_subjects s ON s.id = ss.subject_id AND s.teacher_id = ?
        WHERE TRIM(ss.grade_level) COLLATE utf8mb4_unicode_ci = TRIM(?) COLLATE utf8mb4_unicode_ci
          AND TRIM(ss.section_name) COLLATE utf8mb4_unicode_ci = TRIM(?) COLLATE utf8mb4_unicode_ci');
    $copy->execute([$classId, $teacherId, $teacherId, (string)$class['grade_level'], (string)$class['section_name']]);

    $mark = $pdo->prepare('INSERT INTO teacher_subject_directory_classes (class_id, teacher_id) VALUES (?, ?)');
    $mark->execute([$classId, $teacherId]);
    return true;
}

function teacher_subject_directory_initialize(PDO $pdo, int $teacherId, int $classId): bool
{
    if (!teacher_subject_directory_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_subject_directory.sql before using class subject directories.');
    $pdo->beginTransaction();
    try {
        $class = teacher_subject_directory_require_class($pdo, $teacherId, $classId, true);
        $initialized = teacher_subject_directory_initialize_locked($pdo, $teacherId, $class);
        $pdo->commit();
        return $initialized;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_subject_directory_assign_many(PDO $pdo, int $teacherId, int $classId, array $subjectIds): void
{
    if (!teacher_subject_directory_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_subject_directory.sql before using class subject directories.');
    $subjectIds = array_values(array_unique(array_filter(array_map(static fn($id): int => filter_var($id, FILTER_VALIDATE_INT) ?: 0, $subjectIds), static fn(int $id): bool => $id > 0)));
    if (!$subjectIds || count($subjectIds) > 100) throw new DomainException('Choose one or more subjects to add to this section.');
    $pdo->beginTransaction();
    try {
        $class = teacher_subject_directory_require_class($pdo, $teacherId, $classId, true);
        teacher_subject_directory_initialize_locked($pdo, $teacherId, $class);
        $marks = implode(',', array_fill(0, count($subjectIds), '?'));
        $subjects = $pdo->prepare("SELECT id FROM teacher_subjects WHERE teacher_id = ? AND id IN ($marks) FOR UPDATE");
        $subjects->execute([$teacherId, ...$subjectIds]);
        if (count($subjects->fetchAll(PDO::FETCH_COLUMN)) !== count($subjectIds)) throw new DomainException('Choose only subjects from your subject list.');
        $link = $pdo->prepare('INSERT IGNORE INTO teacher_class_subjects (class_id, subject_id, teacher_id) VALUES (?, ?, ?)');
        foreach ($subjectIds as $subjectId) {
            $link->execute([$classId, $subjectId, $teacherId]);
            if ($link->rowCount() !== 1) throw new DomainException('One of the selected subjects is already in this class directory. Refresh the page and try again.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_subject_directory_assign(PDO $pdo, int $teacherId, int $classId, int $subjectId): void
{
    teacher_subject_directory_assign_many($pdo, $teacherId, $classId, [$subjectId]);
}

function teacher_subject_directory_unassign(PDO $pdo, int $teacherId, int $classId, int $subjectId): void
{
    if (!teacher_subject_directory_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_subject_directory.sql before using class subject directories.');
    if ($subjectId < 1) throw new DomainException('Choose a subject to remove from this section.');
    $pdo->beginTransaction();
    try {
        $class = teacher_subject_directory_require_class($pdo, $teacherId, $classId, true);
        teacher_subject_directory_initialize_locked($pdo, $teacherId, $class);
        $remove = $pdo->prepare('DELETE FROM teacher_class_subjects WHERE class_id = ? AND subject_id = ? AND teacher_id = ?');
        $remove->execute([$classId, $subjectId, $teacherId]);
        if ($remove->rowCount() !== 1) throw new DomainException('That subject is no longer assigned to this section. Refresh the page.');
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

function teacher_subject_directory_create(PDO $pdo, int $teacherId, int $classId, array $input): int
{
    if (!teacher_subject_directory_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_subject_directory.sql before using class subject directories.');
    $name = trim(is_string($input['subject_name'] ?? null) ? $input['subject_name'] : '');
    $description = trim(is_string($input['description'] ?? null) ? $input['description'] : '');
    if ($name === '' || mb_strlen($name) > 100) throw new DomainException('Enter a subject name up to 100 characters.');
    if (mb_strlen($description) > 2000) throw new DomainException('Keep the subject description within 2,000 characters.');

    $pdo->beginTransaction();
    try {
        $class = teacher_subject_directory_require_class($pdo, $teacherId, $classId, true);
        teacher_subject_directory_initialize_locked($pdo, $teacherId, $class);
        $duplicate = $pdo->prepare('SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_name = ? LIMIT 1 FOR UPDATE');
        $duplicate->execute([$teacherId, $name]);
        if ($duplicate->fetchColumn()) throw new DomainException('That subject is already in your subject list. Choose Add existing subject to place it in this section.');

        $insert = $pdo->prepare('INSERT INTO teacher_subjects (teacher_id, subject_name, description) VALUES (?, ?, ?)');
        $insert->execute([$teacherId, $name, $description !== '' ? $description : null]);
        $subjectId = (int)$pdo->lastInsertId();
        $insertType = $pdo->prepare('INSERT INTO teacher_score_types (teacher_id, subject_id, type_name) VALUES (?, ?, ?)');
        foreach (['Quiz', 'Midterm Exam', 'Final Exam', 'Oral Presentation'] as $defaultType) $insertType->execute([$teacherId, $subjectId, $defaultType]);
        $link = $pdo->prepare('INSERT INTO teacher_class_subjects (class_id, subject_id, teacher_id) VALUES (?, ?, ?)');
        $link->execute([$classId, $subjectId, $teacherId]);
        $pdo->commit();
        return $subjectId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $exception;
    }
}

/** Load each class directory with exact assignments and, until initialized, legacy section assignments. */
function teacher_subject_directory_data(PDO $pdo, int $teacherId): array
{
    $classesQuery = $pdo->prepare("SELECT c.id, c.class_name, c.grade_level, c.section_name, c.school_year,
            COALESCE(learner_counts.learner_count, 0) AS learner_count,
            (SELECT COUNT(*) FROM teacher_classes same_section WHERE same_section.teacher_id = c.teacher_id
                AND TRIM(same_section.grade_level) COLLATE utf8mb4_unicode_ci = TRIM(c.grade_level) COLLATE utf8mb4_unicode_ci
                AND TRIM(same_section.section_name) COLLATE utf8mb4_unicode_ci = TRIM(c.section_name) COLLATE utf8mb4_unicode_ci) AS matching_section_count,
            CASE WHEN d.class_id IS NULL THEN 0 ELSE 1 END AS directory_configured
        FROM teacher_classes c
        LEFT JOIN teacher_subject_directory_classes d ON d.class_id = c.id AND d.teacher_id = c.teacher_id
        LEFT JOIN (
            SELECT cl.class_id, COUNT(DISTINCT cl.learner_user_id) AS learner_count
            FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id
            WHERE cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'
            GROUP BY cl.class_id
        ) learner_counts ON learner_counts.class_id = c.id
        WHERE c.teacher_id = ?
        ORDER BY CASE WHEN c.school_year IS NULL OR c.school_year = '' THEN 1 ELSE 0 END, c.school_year DESC, c.grade_level, c.section_name, c.id");
    $classesQuery->execute([$teacherId]);
    $classes = $classesQuery->fetchAll(PDO::FETCH_ASSOC);

    $classIndex = [];
    $subjectsByClass = [];
    foreach ($classes as $index => $class) {
        $classId = (int)$class['id'];
        $classIndex[$classId] = $index;
        $subjectsByClass[$classId] = [];
    }
    if (!$classes) return ['classes' => [], 'subjects_by_class' => [], 'class_assignments_by_subject' => []];

    $exactQuery = $pdo->prepare('SELECT cs.class_id, s.id AS subject_id, s.subject_name, s.description
        FROM teacher_class_subjects cs
        JOIN teacher_classes c ON c.id = cs.class_id AND c.teacher_id = cs.teacher_id
        JOIN teacher_subjects s ON s.id = cs.subject_id AND s.teacher_id = cs.teacher_id
        WHERE c.teacher_id = ? ORDER BY s.subject_name');
    $exactQuery->execute([$teacherId]);
    $exactRows = $exactQuery->fetchAll(PDO::FETCH_ASSOC);
    $exactByClass = [];
    $classAssignmentsBySubject = [];
    foreach ($exactRows as $row) {
        $classId = (int)$row['class_id'];
        $subjectId = (int)$row['subject_id'];
        $exactByClass[$classId][$subjectId] = [
            'id' => $subjectId,
            'subject_name' => (string)$row['subject_name'],
            'description' => (string)($row['description'] ?? ''),
            'is_legacy' => false,
        ];
        $classAssignmentsBySubject[$subjectId][$classId] = true;
    }

    $legacyQuery = $pdo->prepare('SELECT c.id AS class_id, s.id AS subject_id, s.subject_name, s.description
        FROM teacher_classes c
        JOIN teacher_subject_sections ss
          ON TRIM(ss.grade_level) COLLATE utf8mb4_unicode_ci = TRIM(c.grade_level) COLLATE utf8mb4_unicode_ci
         AND TRIM(ss.section_name) COLLATE utf8mb4_unicode_ci = TRIM(c.section_name) COLLATE utf8mb4_unicode_ci
        JOIN teacher_subjects s ON s.id = ss.subject_id AND s.teacher_id = c.teacher_id
        WHERE c.teacher_id = ? ORDER BY s.subject_name');
    $legacyQuery->execute([$teacherId]);
    foreach ($legacyQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $classId = (int)$row['class_id'];
        $subjectId = (int)$row['subject_id'];
        $classIndexValue = $classIndex[$classId] ?? null;
        if ($classIndexValue === null) continue;
        if ((int)$classes[$classIndexValue]['directory_configured'] === 1 || isset($exactByClass[$classId][$subjectId])) continue;
        $exactByClass[$classId][$subjectId] = [
            'id' => $subjectId,
            'subject_name' => (string)$row['subject_name'],
            'description' => (string)($row['description'] ?? ''),
            'is_legacy' => true,
        ];
    }

    foreach ($classes as $class) {
        $classId = (int)$class['id'];
        $subjects = array_values($exactByClass[$classId] ?? []);
        usort($subjects, static fn(array $a, array $b): int => strnatcasecmp($a['subject_name'], $b['subject_name']));
        $subjectsByClass[$classId] = $subjects;
    }

    return [
        'classes' => $classes,
        'subjects_by_class' => $subjectsByClass,
        'class_assignments_by_subject' => $classAssignmentsBySubject,
    ];
}
