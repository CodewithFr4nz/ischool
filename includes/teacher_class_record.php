<?php

function teacher_class_record_profiles(): array
{
    return [
        'core' => ['label' => 'Core learning areas — 20 / 50 / 30', 'ww' => 20.0, 'pt' => 50.0, 'ex' => 30.0],
        'mapeh_epp_tle' => ['label' => 'MAPEH, EPP / TLE — 20 / 60 / 20', 'ww' => 20.0, 'pt' => 60.0, 'ex' => 20.0],
        'shs_arts_sports_health' => ['label' => 'SHS Arts, Sports, Health & Wellness — 20 / 60 / 20', 'ww' => 20.0, 'pt' => 60.0, 'ex' => 20.0],
        'shs_field_exposure' => ['label' => 'SHS Field Exposure, Arts Apprenticeship, Creative Production — 15 / 70 / 15', 'ww' => 15.0, 'pt' => 70.0, 'ex' => 15.0],
        'shs_techpro' => ['label' => 'SHS TechPro Electives — 15 / 65 / 20', 'ww' => 15.0, 'pt' => 65.0, 'ex' => 20.0],
        'shs_research_design' => ['label' => 'SHS Research, Design & Innovation — 40 / 60 / 0', 'ww' => 40.0, 'pt' => 60.0, 'ex' => 0.0],
        'shs_work_immersion' => ['label' => 'SHS Work Immersion — 20 / 80 / 0', 'ww' => 20.0, 'pt' => 80.0, 'ex' => 0.0],
    ];
}

function teacher_class_record_default_profile(string $grade, string $subject): string
{
    $subject = mb_strtolower(trim($subject));
    $gradeNumber = 0;
    if (preg_match('/\b(11|12)\b/', $grade, $match)) $gradeNumber = (int)$match[1];
    if ($gradeNumber >= 11) {
        if (str_contains($subject, 'work immersion')) return 'shs_work_immersion';
        if (str_contains($subject, 'research') || str_contains($subject, 'design and innovation')) return 'shs_research_design';
        if (str_contains($subject, 'field exposure') || str_contains($subject, 'apprenticeship') || str_contains($subject, 'creative production')) return 'shs_field_exposure';
        if (str_contains($subject, 'techpro') || str_contains($subject, 'tech pro')) return 'shs_techpro';
        if (str_contains($subject, 'arts') || str_contains($subject, 'sports') || str_contains($subject, 'health') || str_contains($subject, 'wellness')) return 'shs_arts_sports_health';
    }
    if (str_contains($subject, 'mapeh') || str_contains($subject, 'epp') || str_contains($subject, 'tle')) return 'mapeh_epp_tle';
    return 'core';
}

function teacher_class_record_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND ((table_name = 'teacher_score_items' AND column_name IN ('term_number','school_year','grade_component')) OR (table_name = 'assessments' AND column_name IN ('term_number','school_year','grade_component'))) ");
        $columnsReady = (int)$stmt->fetchColumn() === 6;
        $table = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_class_record_weights' LIMIT 1");
        $table->execute();
        return $columnsReady && (bool)$table->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function teacher_class_record_weights(PDO $pdo, int $teacherId, string $schoolYear, string $grade, array $subjects): array
{
    $saved = [];
    if (!$subjects) return $saved;
    $ids = array_values(array_filter(array_map(static fn(array $subject): int => (int)$subject['id'], $subjects)));
    if (!$ids) return $saved;
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT subject_id, profile_key, written_work_weight, performance_task_weight, examination_weight FROM teacher_class_record_weights WHERE teacher_id = ? AND school_year = ? AND grade_level = ? AND subject_id IN ($marks)");
    $stmt->execute([$teacherId, $schoolYear, $grade, ...$ids]);
    foreach ($stmt->fetchAll() as $row) $saved[(int)$row['subject_id']] = $row;
    return $saved;
}

function teacher_class_record_save_weights(PDO $pdo, int $teacherId, string $schoolYear, string $grade, array $profiles): void
{
    if (!preg_match('/\A20\d{2}-20\d{2}\z/', $schoolYear)) throw new DomainException('Choose a valid school year.');
    if ($grade === '' || mb_strlen($grade) > 40 || !$profiles) throw new DomainException('Choose a grade and at least one learning area.');
    $allowedProfiles = teacher_class_record_profiles();
    $subjectCheck = $pdo->prepare('SELECT id, subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ? LIMIT 1');
    $save = $pdo->prepare('INSERT INTO teacher_class_record_weights (teacher_id, school_year, grade_level, subject_id, profile_key, written_work_weight, performance_task_weight, examination_weight) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE profile_key = VALUES(profile_key), written_work_weight = VALUES(written_work_weight), performance_task_weight = VALUES(performance_task_weight), examination_weight = VALUES(examination_weight), updated_at = CURRENT_TIMESTAMP');
    foreach ($profiles as $subjectIdValue => $profileKeyValue) {
        $subjectId = filter_var($subjectIdValue, FILTER_VALIDATE_INT);
        $profileKey = (string)$profileKeyValue;
        if (!$subjectId || !isset($allowedProfiles[$profileKey])) throw new DomainException('Choose a valid learning area and weight profile.');
        $subjectCheck->execute([$subjectId, $teacherId]);
        if (!$subjectCheck->fetch()) throw new DomainException('One of the selected learning areas does not belong to your account.');
        $profile = $allowedProfiles[$profileKey];
        if (abs(($profile['ww'] + $profile['pt'] + $profile['ex']) - 100.0) > 0.001) throw new DomainException('The selected component weights must total 100%.');
        $save->execute([$teacherId, $schoolYear, $grade, $subjectId, $profileKey, $profile['ww'], $profile['pt'], $profile['ex']]);
    }
}
