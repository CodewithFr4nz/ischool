<?php
declare(strict_types=1);

require_once __DIR__ . '/teacher_subject_setup.php';

function learner_subjects_for(PDO $pdo, int $learnerId): array
{
    $subjects = [];
    $subjectSetupReady = teacher_subject_setup_ready($pdo);
    $classSchemaQuery = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_class_learners', 'teacher_class_subjects')");
    $classSchemaQuery->execute();
    $classEnrollmentReady = (int)$classSchemaQuery->fetchColumn() === 3;
    $directorySchemaQuery = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_subject_directory_classes'");
    $directorySchemaQuery->execute();
    $directorySchemaReady = (int)$directorySchemaQuery->fetchColumn() === 1;

    if ($classEnrollmentReady) {
        if ($subjectSetupReady) {
            $directoryAssignmentFilter = $directorySchemaReady
                ? '(CASE WHEN d.class_id IS NOT NULL THEN cs.subject_id IS NOT NULL ELSE (cs.subject_id IS NOT NULL OR ss.subject_id IS NOT NULL) END)'
                : '(cs.subject_id IS NOT NULL OR ss.subject_id IS NOT NULL)';
            $directoryJoin = $directorySchemaReady ? ' LEFT JOIN teacher_subject_directory_classes d ON d.class_id = c.id AND d.teacher_id = c.teacher_id' : '';
            $subjectsQuery = $pdo->prepare('SELECT DISTINCT s.id, s.subject_name, s.description, c.class_name, c.grade_level, c.section_name, t.full_name AS teacher_name FROM teacher_class_learners cl JOIN teacher_classes c ON c.id = cl.class_id JOIN users t ON t.id = c.teacher_id JOIN teacher_subjects s ON s.teacher_id = c.teacher_id LEFT JOIN teacher_class_subjects cs ON cs.class_id = c.id AND cs.subject_id = s.id AND cs.teacher_id = c.teacher_id LEFT JOIN teacher_subject_sections ss ON ss.subject_id = s.id AND TRIM(ss.grade_level) COLLATE utf8mb4_unicode_ci = TRIM(c.grade_level) COLLATE utf8mb4_unicode_ci AND TRIM(ss.section_name) COLLATE utf8mb4_unicode_ci = TRIM(c.section_name) COLLATE utf8mb4_unicode_ci' . $directoryJoin . ' WHERE cl.learner_user_id = ? AND cl.is_active = 1 AND ' . $directoryAssignmentFilter . ' ORDER BY c.grade_level, c.section_name, s.subject_name');
        } else {
            $subjectsQuery = $pdo->prepare('SELECT DISTINCT s.id, s.subject_name, NULL AS description, c.class_name, c.grade_level, c.section_name, t.full_name AS teacher_name FROM teacher_class_learners cl JOIN teacher_classes c ON c.id = cl.class_id JOIN users t ON t.id = c.teacher_id JOIN teacher_class_subjects cs ON cs.class_id = c.id AND cs.teacher_id = c.teacher_id JOIN teacher_subjects s ON s.id = cs.subject_id AND s.teacher_id = cs.teacher_id WHERE cl.learner_user_id = ? AND cl.is_active = 1 ORDER BY c.grade_level, c.section_name, s.subject_name');
        }
        $subjectsQuery->execute([$learnerId]);
        $subjects = $subjectsQuery->fetchAll(PDO::FETCH_ASSOC);
    }

    if (!$subjects && $subjectSetupReady) {
        // Legacy rosters store the learner's class on the profile rather than in the class-enrollment tables.
        $legacyEnrollmentFilter = $classEnrollmentReady ? 'AND NOT EXISTS (SELECT 1 FROM teacher_class_learners cl WHERE cl.learner_user_id = lp.user_id AND cl.is_active = 1)' : '';
        $profileSubjectsQuery = $pdo->prepare("SELECT DISTINCT s.id, s.subject_name, s.description, NULL AS class_name, lp.grade_level, lp.section_name, t.full_name AS teacher_name FROM learner_profiles lp JOIN users learner ON learner.id = lp.user_id JOIN teacher_subject_sections ss ON TRIM(ss.grade_level) COLLATE utf8mb4_unicode_ci = TRIM(lp.grade_level) COLLATE utf8mb4_unicode_ci AND TRIM(ss.section_name) COLLATE utf8mb4_unicode_ci = TRIM(lp.section_name) COLLATE utf8mb4_unicode_ci JOIN teacher_subjects s ON s.id = ss.subject_id JOIN users t ON t.id = s.teacher_id WHERE lp.user_id = ? AND learner.role = 'learner' $legacyEnrollmentFilter ORDER BY s.subject_name");
        $profileSubjectsQuery->execute([$learnerId]);
        $subjects = $profileSubjectsQuery->fetchAll(PDO::FETCH_ASSOC);
    }

    return $subjects;
}
