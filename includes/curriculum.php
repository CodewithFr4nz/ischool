<?php
declare(strict_types=1);

function matatag_kinder_curriculum_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('curriculum_guides', 'curriculum_themes', 'curriculum_competencies', 'curriculum_subthemes', 'curriculum_theme_area_counts', 'lesson_plan_curriculum_targets')");
        return (int)$stmt->fetchColumn() === 6;
    } catch (Throwable) {
        return false;
    }
}

function matatag_is_kindergarten_grade(string $gradeLevel): bool
{
    $normalized = mb_strtolower(trim($gradeLevel), 'UTF-8');
    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', '', $normalized) ?? $normalized;
    return in_array($normalized, ['k', 'kinder'], true) || str_starts_with($normalized, 'kindergarten');
}

function matatag_kinder_curriculum_catalog(PDO $pdo): array
{
    if (!matatag_kinder_curriculum_schema_ready($pdo)) return ['ready' => false, 'guide' => null, 'themes' => []];

    $guideStmt = $pdo->prepare('SELECT * FROM curriculum_guides WHERE guide_key = ? AND is_active = 1 LIMIT 1');
    $guideStmt->execute(['matatag-k-to-10-kindergarten-aug-2023']);
    $guide = $guideStmt->fetch();
    if (!$guide) return ['ready' => true, 'guide' => null, 'themes' => []];

    $themeStmt = $pdo->prepare('SELECT * FROM curriculum_themes WHERE guide_id = ? ORDER BY theme_no');
    $themeStmt->execute([(int)$guide['id']]);
    $themes = $themeStmt->fetchAll();
    foreach ($themes as &$theme) {
        $theme['competencies'] = [];
        $theme['subthemes'] = [];
        $theme['area_counts'] = [];
    }
    unset($theme);

    $themeIndex = [];
    foreach ($themes as $index => $theme) $themeIndex[(int)$theme['id']] = $index;

    $targetStmt = $pdo->prepare('SELECT id, theme_id, competency_no, competency_text, source_page FROM curriculum_competencies WHERE guide_id = ? ORDER BY competency_no');
    $targetStmt->execute([(int)$guide['id']]);
    foreach ($targetStmt->fetchAll() as $target) {
        $index = $themeIndex[(int)$target['theme_id']] ?? null;
        if ($index !== null) $themes[$index]['competencies'][] = $target;
    }

    $subthemeStmt = $pdo->prepare('SELECT id, theme_id, subtheme_no, title, suggested_contents_json, source_page, is_across_quarters FROM curriculum_subthemes WHERE guide_id = ? ORDER BY theme_id, is_across_quarters, subtheme_no');
    $subthemeStmt->execute([(int)$guide['id']]);
    foreach ($subthemeStmt->fetchAll() as $subtheme) {
        $index = $themeIndex[(int)$subtheme['theme_id']] ?? null;
        if ($index === null) continue;
        $contents = json_decode((string)$subtheme['suggested_contents_json'], true);
        $subtheme['suggested_contents'] = is_array($contents) ? $contents : [];
        unset($subtheme['suggested_contents_json']);
        $themes[$index]['subthemes'][] = $subtheme;
    }

    $areaStmt = $pdo->prepare('SELECT theme_id, learning_area, competency_count FROM curriculum_theme_area_counts WHERE theme_id IN (SELECT id FROM curriculum_themes WHERE guide_id = ?) ORDER BY theme_id, learning_area');
    $areaStmt->execute([(int)$guide['id']]);
    foreach ($areaStmt->fetchAll() as $area) {
        $index = $themeIndex[(int)$area['theme_id']] ?? null;
        if ($index !== null) $themes[$index]['area_counts'][] = $area;
    }

    return ['ready' => true, 'guide' => $guide, 'themes' => $themes];
}

function matatag_kinder_validate_targets(PDO $pdo, int $themeId, array $targetIds): array
{
    $targetIds = array_values(array_unique(array_filter(array_map('intval', $targetIds), static fn(int $id): bool => $id > 0)));
    if ($themeId < 1 || !$targetIds) return [];

    $marks = implode(',', array_fill(0, count($targetIds), '?'));
    $stmt = $pdo->prepare("SELECT c.id, c.competency_no, c.competency_text, c.source_page, c.theme_id FROM curriculum_competencies c JOIN curriculum_themes t ON t.id = c.theme_id JOIN curriculum_guides g ON g.id = c.guide_id WHERE c.theme_id = ? AND c.id IN ($marks) AND g.guide_key = ? AND g.is_active = 1 ORDER BY c.competency_no");
    $stmt->execute(array_merge([$themeId], $targetIds, ['matatag-k-to-10-kindergarten-aug-2023']));
    return $stmt->fetchAll();
}

function matatag_kinder_lesson_submission(PDO $pdo, string $gradeLevel, array $post, bool $schemaReady): ?array
{
    if (!matatag_is_kindergarten_grade($gradeLevel)) return null;
    if (!$schemaReady) throw new DomainException('The Kindergarten curriculum database has not been installed yet. Run database/migrate_matatag_kinder_curriculum.sql in phpMyAdmin first.');

    $quarter = filter_var($post['curriculum_quarter'] ?? null, FILTER_VALIDATE_INT);
    $week = filter_var($post['curriculum_week'] ?? null, FILTER_VALIDATE_INT);
    $themeId = filter_var($post['curriculum_theme_id'] ?? null, FILTER_VALIDATE_INT);
    $schoolYear = trim((string)($post['curriculum_school_year'] ?? ''));
    $postedIds = $post['curriculum_target_ids'] ?? [];
    if (!is_array($postedIds)) $postedIds = [];
    $targetIds = [];
    foreach ($postedIds as $postedId) {
        if (!is_scalar($postedId) || !preg_match('/\A\d+\z/', (string)$postedId)) continue;
        $targetIds[] = (int)$postedId;
    }
    $targetIds = array_values(array_unique(array_filter($targetIds, static fn(int $id): bool => $id > 0)));

    if ($quarter === false || $quarter < 1 || $quarter > 4 || $week === false || $week < 1 || $week > 20 || $themeId === false || $themeId < 1 || !preg_match('/\A(\d{4})-(\d{4})\z/', $schoolYear, $yearParts) || (int)$yearParts[2] !== (int)$yearParts[1] + 1 || !$targetIds) {
        throw new DomainException('For a Kindergarten lesson, choose a quarter, week (1–20), school year, theme, and at least one curriculum competency.');
    }

    $targets = matatag_kinder_validate_targets($pdo, (int)$themeId, $targetIds);
    if (count($targets) !== count($targetIds)) throw new DomainException('Choose curriculum competencies from the selected Kindergarten theme.');

    return ['quarter' => (int)$quarter, 'week' => (int)$week, 'school_year' => $schoolYear, 'theme_id' => (int)$themeId, 'targets' => $targets];
}

function matatag_kinder_save_lesson_targets(PDO $pdo, int $lessonPlanId, ?array $curriculum): void
{
    $pdo->prepare('DELETE FROM lesson_plan_curriculum_targets WHERE lesson_plan_id = ?')->execute([$lessonPlanId]);
    if ($curriculum === null) return;

    $insert = $pdo->prepare('INSERT INTO lesson_plan_curriculum_targets (lesson_plan_id, competency_id, school_year, quarter_no, week_no) VALUES (?, ?, ?, ?, ?)');
    foreach ($curriculum['targets'] as $target) {
        $insert->execute([$lessonPlanId, (int)$target['id'], $curriculum['school_year'], $curriculum['quarter'], $curriculum['week']]);
    }
}

function matatag_kinder_lesson_context(PDO $pdo, int $lessonPlanId): array
{
    $stmt = $pdo->prepare('SELECT g.title AS guide_title, g.version_label, g.source_filename, g.source_note, t.id AS theme_id, t.theme_no, t.title AS theme_title, t.content_standard, t.performance_standard, t.source_page_start, t.source_page_end, c.id AS competency_id, c.competency_no, c.competency_text, c.source_page, lct.school_year, lct.quarter_no, lct.week_no FROM lesson_plan_curriculum_targets lct JOIN curriculum_competencies c ON c.id = lct.competency_id JOIN curriculum_themes t ON t.id = c.theme_id JOIN curriculum_guides g ON g.id = c.guide_id WHERE lct.lesson_plan_id = ? ORDER BY c.competency_no');
    $stmt->execute([$lessonPlanId]);
    $rows = $stmt->fetchAll();
    if (!$rows) return [];

    $first = $rows[0];
    $subthemeStmt = $pdo->prepare('SELECT title, suggested_contents_json, source_page, is_across_quarters FROM curriculum_subthemes WHERE theme_id = ? ORDER BY is_across_quarters, subtheme_no');
    $subthemeStmt->execute([(int)$first['theme_id']]);
    $suggestedContents = [];
    foreach ($subthemeStmt->fetchAll() as $subtheme) {
        $contents = json_decode((string)$subtheme['suggested_contents_json'], true);
        $suggestedContents[] = [
            'title' => $subtheme['title'],
            'contents' => is_array($contents) ? $contents : [],
            'source_page' => (int)$subtheme['source_page'],
            'across_quarters' => (bool)$subtheme['is_across_quarters'],
        ];
    }
    $areaStmt = $pdo->prepare('SELECT learning_area, competency_count, source_page FROM curriculum_theme_area_counts WHERE theme_id = ? ORDER BY learning_area');
    $areaStmt->execute([(int)$first['theme_id']]);
    $learningAreaCounts = $areaStmt->fetchAll();

    return [
        'guide' => [
            'title' => $first['guide_title'],
            'version' => $first['version_label'],
            'source_filename' => $first['source_filename'],
            'source_note' => $first['source_note'],
        ],
        'planning_period' => [
            'school_year' => $first['school_year'],
            'quarter' => (int)$first['quarter_no'],
            'week' => (int)$first['week_no'],
        ],
        'theme' => [
            'id' => (int)$first['theme_id'],
            'number' => (int)$first['theme_no'],
            'title' => $first['theme_title'],
            'content_standard' => $first['content_standard'],
            'performance_standard' => $first['performance_standard'],
            'source_pages' => [(int)$first['source_page_start'], (int)$first['source_page_end']],
        ],
        'suggested_contents' => $suggestedContents,
        'learning_area_counts' => $learningAreaCounts,
        'competencies' => array_map(static fn(array $row): array => [
            'id' => (int)$row['competency_id'],
            'number' => (int)$row['competency_no'],
            'text' => $row['competency_text'],
            'source_page' => (int)$row['source_page'],
        ], $rows),
    ];
}
