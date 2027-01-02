<?php
declare(strict_types=1);

function ilaw_lesson_plan_text(mixed $value, int $limit, string $label, bool $required = false): string
{
    if (!is_scalar($value)) throw new DomainException('The generated lesson plan contains an invalid ' . $label . '.');
    $text = trim((string)$value);
    if (($required && $text === '') || mb_strlen($text) > $limit) {
        throw new DomainException('Enter a valid ' . $label . ' within the allowed length.');
    }
    return $text;
}

function ilaw_lesson_plan_readiness_metadata(array $sourceMeta): array
{
    $profile = ilaw_lesson_plan_text($sourceMeta['readinessProfile'] ?? 'mixed', 40, 'class readiness profile', true);
    $allowedProfiles = ['mixed', 'needs_support', 'on_track', 'ready_to_extend'];
    if (!in_array($profile, $allowedProfiles, true)) throw new DomainException('Choose a valid class readiness profile.');
    $count = static function (string $key, string $label) use ($sourceMeta): ?int {
        $value = $sourceMeta[$key] ?? null;
        if ($value === null || $value === '') return null;
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000]]);
        if ($number === false) throw new DomainException('Enter a whole number from 0 to 1,000 for ' . $label . '.');
        return (int)$number;
    };
    $rawTargets = $sourceMeta['readinessTargets'] ?? ['support', 'on_track', 'extension'];
    if (!is_array($rawTargets)) throw new DomainException('Choose valid learner groups for this lesson.');
    $allowedTargets = ['support', 'on_track', 'extension'];
    $targets = [];
    foreach ($rawTargets as $target) {
        if (!is_string($target) || !in_array($target, $allowedTargets, true)) throw new DomainException('Choose valid learner groups for this lesson.');
        $targets[$target] = $target;
    }
    if (!$targets) throw new DomainException('Select at least one learner group for the lesson.');
    return [
        'readinessProfile' => $profile,
        'readinessTargets' => array_values($targets),
        'readinessEvidence' => ilaw_lesson_plan_text($sourceMeta['readinessEvidence'] ?? '', 700, 'class readiness evidence'),
        'readinessNeedsSupport' => $count('readinessNeedsSupport', 'learners needing support'),
        'readinessOnTrack' => $count('readinessOnTrack', 'learners working toward the target'),
        'readinessExtend' => $count('readinessExtend', 'learners ready for extension'),
    ];
}

function ilaw_lesson_plan_classroom_context(array $sourceMeta): array
{
    return [
        'learningEnvironment' => ilaw_lesson_plan_text($sourceMeta['learningEnvironment'] ?? '', 2000, 'learning environment'),
        'draftMethod' => ilaw_lesson_plan_text($sourceMeta['draftMethod'] ?? '', 40, 'draft method'),
        'libraryRevision' => ilaw_lesson_plan_text($sourceMeta['libraryRevision'] ?? '', 80, 'activity library revision'),
        'guidedActivity' => ilaw_lesson_plan_text($sourceMeta['guidedActivity'] ?? '', 2000, 'classroom activity'),
        'guidedEvidence' => ilaw_lesson_plan_text($sourceMeta['guidedEvidence'] ?? '', 2000, 'assessment evidence'),
        'availableTechnology' => ilaw_lesson_plan_text($sourceMeta['availableTechnology'] ?? '', 2000, 'available technology'),
        'teacherSkills' => ilaw_lesson_plan_text($sourceMeta['teacherSkills'] ?? '', 2000, 'teaching skills and approaches'),
        'culturalContext' => ilaw_lesson_plan_text($sourceMeta['culturalContext'] ?? '', 2000, 'cultural and language context'),
    ];
}

function ilaw_lesson_template_definitions(): array
{
    return [
        'ilaw' => [
            'label' => 'ILAW Lesson Plan (DO 16, s. 2026)',
            'sections' => [
                ['key' => 'intentions', 'label' => 'Intentions'],
                ['key' => 'learning_experiences', 'label' => 'Learning Experience'],
                ['key' => 'assessment', 'label' => 'Assessing Learning'],
                ['key' => 'ways_forward', 'label' => 'Ways Forward'],
                ['key' => 'teacher_reflection', 'label' => 'Teacher reflection'],
            ],
        ],
        'dlp' => [
            'label' => 'DLP (Detailed Lesson Plan)',
            'sections' => [
                ['key' => 'objectives', 'label' => 'Learning objectives'],
                ['key' => 'subject_matter', 'label' => 'Subject matter / content'],
                ['key' => 'materials', 'label' => 'Learning resources and materials'],
                ['key' => 'procedure', 'label' => 'Learning procedure'],
                ['key' => 'assessment', 'label' => 'Evaluation / assessment'],
                ['key' => 'assignment', 'label' => 'Assignment / follow-up'],
                ['key' => 'reflection', 'label' => 'Remarks and reflection'],
            ],
        ],
        'dll' => [
            'label' => 'DLL (Daily Lesson Log)',
            'sections' => [
                ['key' => 'objectives', 'label' => 'Objectives'],
                ['key' => 'content', 'label' => 'Content'],
                ['key' => 'learning_resources', 'label' => 'Learning resources'],
                ['key' => 'procedures', 'label' => 'Procedures'],
                ['key' => 'remarks', 'label' => 'Remarks'],
                ['key' => 'reflection', 'label' => 'Reflection'],
            ],
        ],
        'matatag_exemplar' => [
            'label' => 'MATATAG Lesson Exemplar',
            'sections' => [
                ['key' => 'learning_objectives', 'label' => 'Learning objectives'],
                ['key' => 'content', 'label' => 'Content and context'],
                ['key' => 'learning_experiences', 'label' => 'Learning experiences'],
                ['key' => 'formative_assessment', 'label' => 'Formative assessment'],
                ['key' => 'differentiation', 'label' => 'Differentiation and learner support'],
                ['key' => 'ways_forward', 'label' => 'Ways forward'],
                ['key' => 'reflection', 'label' => 'Teacher reflection'],
            ],
        ],
        'semi_detailed' => [
            'label' => 'Semi-detailed Lesson Plan',
            'sections' => [
                ['key' => 'objectives', 'label' => 'Learning objectives'],
                ['key' => 'subject_matter', 'label' => 'Subject matter'],
                ['key' => 'materials', 'label' => 'Materials'],
                ['key' => 'procedure', 'label' => 'Learning procedure'],
                ['key' => 'assessment', 'label' => 'Assessment'],
                ['key' => 'assignment', 'label' => 'Assignment / follow-up'],
                ['key' => 'reflection', 'label' => 'Teacher reflection'],
            ],
        ],
    ];
}

function ilaw_lesson_plan_session_field_labels(string $formatType): array
{
    return match ($formatType) {
        'dlp' => ['objectives' => 'Learning objectives', 'intentions' => 'Subject matter / content', 'learningExperiences' => 'Learning procedure', 'assessment' => 'Evaluation / assessment', 'waysForward' => 'Assignment / follow-up', 'resources' => 'Learning resources and materials', 'differentiation' => 'Learner support', 'reflection' => 'Remarks and reflection'],
        'dll' => ['objectives' => 'Objectives', 'intentions' => 'Content', 'learningExperiences' => 'Procedures', 'assessment' => 'Assessment', 'waysForward' => 'Remarks / next steps', 'resources' => 'Learning resources', 'differentiation' => 'Learner support', 'reflection' => 'Reflection'],
        'matatag_exemplar' => ['objectives' => 'Learning objectives', 'intentions' => 'Content and context', 'learningExperiences' => 'Learning experiences', 'assessment' => 'Formative assessment', 'waysForward' => 'Ways forward', 'resources' => 'Learning resources', 'differentiation' => 'Differentiation and learner support', 'reflection' => 'Teacher reflection'],
        'semi_detailed' => ['objectives' => 'Learning objectives', 'intentions' => 'Subject matter', 'learningExperiences' => 'Learning procedure', 'assessment' => 'Assessment', 'waysForward' => 'Assignment / follow-up', 'resources' => 'Materials', 'differentiation' => 'Learner support', 'reflection' => 'Teacher reflection'],
        default => ['objectives' => 'Objectives', 'intentions' => 'Intentions', 'learningExperiences' => 'Learning Experience', 'assessment' => 'Assessing Learning', 'waysForward' => 'Ways Forward', 'resources' => 'Resources', 'differentiation' => 'Differentiation', 'reflection' => 'Teacher reflection'],
    };
}

function ilaw_lesson_template_payload(string $json): array
{
    if ($json === '' || strlen($json) > 900000) throw new DomainException('The lesson-plan template is empty or too large to save.');
    try {
        $input = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new DomainException('The lesson-plan template could not be read.');
    }
    if (!is_array($input) || !is_array($input['meta'] ?? null)) throw new DomainException('The lesson-plan template is missing its details.');
    $sourceMeta = $input['meta'];
    $formatType = ilaw_lesson_plan_text($sourceMeta['formatType'] ?? '', 40, 'template format', true);
    $definitions = ilaw_lesson_template_definitions();
    if (!isset($definitions[$formatType])) throw new DomainException('Choose one of the available lesson-plan template formats.');
    $sourceSections = $input['templateSections'] ?? [];
    if (!is_array($sourceSections)) throw new DomainException('The template sections could not be read.');
    $sections = [];
    foreach ($definitions[$formatType]['sections'] as $definition) {
        $sections[] = [
            'key' => $definition['key'],
            'label' => $definition['label'],
            'content' => ilaw_lesson_plan_text($sourceSections[$definition['key']] ?? '', 18000, 'template section'),
        ];
    }
    $lessonDate = ilaw_lesson_plan_text($sourceMeta['lessonDate'] ?? date('Y-m-d'), 10, 'lesson date', true);
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $lessonDate)) throw new DomainException('Choose a valid lesson date.');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $lessonDate);
    if (!$date || $date->format('Y-m-d') !== $lessonDate) throw new DomainException('Choose a valid lesson date.');
    return [
        'meta' => [
            'lessonId' => max(0, (int)($sourceMeta['lessonId'] ?? 0)),
            'lessonTitle' => ilaw_lesson_plan_text($sourceMeta['lessonTitle'] ?? '', 180, 'lesson title', true),
            'formatType' => $formatType,
            'formatLabel' => $definitions[$formatType]['label'],
            'isBlankTemplate' => true,
            'subjectId' => 0,
            'subject' => ilaw_lesson_plan_text($sourceMeta['subject'] ?? '', 100, 'subject'),
            'gradeLevel' => ilaw_lesson_plan_text($sourceMeta['gradeLevel'] ?? '', 40, 'grade level'),
            'lessonDate' => $lessonDate,
            'topic' => ilaw_lesson_plan_text($sourceMeta['topic'] ?? '', 180, 'topic or content'),
            'competency' => '',
            'preparedBy' => ilaw_lesson_plan_text($sourceMeta['preparedBy'] ?? '', 180, 'teacher name'),
            'checkedBy' => '',
            'language' => 'English',
            'framework' => '',
            'strictMatch' => false,
            'referenceUrls' => '',
            'readinessProfile' => 'mixed',
            'readinessTargets' => ['support', 'on_track', 'extension'],
            'readinessEvidence' => '',
            'readinessNeedsSupport' => null,
            'readinessOnTrack' => null,
            'readinessExtend' => null,
            'learningEnvironment' => '',
            'availableTechnology' => '',
            'teacherSkills' => '',
            'culturalContext' => '',
        ],
        'sessions' => [],
        'templateSections' => $sections,
    ];
}

function ilaw_lesson_plan_payload(string $json): array
{
    if ($json === '' || strlen($json) > 900000) throw new DomainException('The lesson plan is empty or too large to save.');
    try {
        $input = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new DomainException('The lesson plan could not be read. Generate it again, then save.');
    }
    if (!is_array($input) || !is_array($input['meta'] ?? null) || !is_array($input['sessions'] ?? null)) {
        throw new DomainException('The lesson plan is missing its setup or session details. Generate it again, then save.');
    }
    if (!empty($input['meta']['isBlankTemplate'])) return ilaw_lesson_template_payload($json);

    $sourceMeta = $input['meta'];
    $formatType = ilaw_lesson_plan_text($sourceMeta['formatType'] ?? 'ilaw', 40, 'lesson-plan format', true);
    $formatDefinitions = ilaw_lesson_template_definitions();
    if (!isset($formatDefinitions[$formatType])) throw new DomainException('Choose one of the available lesson-plan formats.');
    $meta = [
        'lessonId' => max(0, (int)($sourceMeta['lessonId'] ?? 0)),
        'lessonTitle' => ilaw_lesson_plan_text($sourceMeta['lessonTitle'] ?? '', 180, 'lesson title', true),
        'subjectId' => max(0, (int)($sourceMeta['subjectId'] ?? 0)),
        'subject' => ilaw_lesson_plan_text($sourceMeta['subject'] ?? '', 100, 'subject', true),
        'gradeLevel' => ilaw_lesson_plan_text($sourceMeta['gradeLevel'] ?? '', 40, 'grade level', true),
        'lessonDate' => ilaw_lesson_plan_text($sourceMeta['lessonDate'] ?? '', 10, 'lesson date', true),
        'topic' => ilaw_lesson_plan_text($sourceMeta['topic'] ?? '', 180, 'topic or content', true),
        'competency' => ilaw_lesson_plan_text($sourceMeta['competency'] ?? '', 5000, 'learning competency', true),
        'preparedBy' => ilaw_lesson_plan_text($sourceMeta['preparedBy'] ?? '', 180, 'teacher name'),
        'checkedBy' => ilaw_lesson_plan_text($sourceMeta['checkedBy'] ?? '', 180, 'school head name'),
        'language' => ilaw_lesson_plan_text($sourceMeta['language'] ?? 'English', 40, 'instructional language', true),
        'framework' => ilaw_lesson_plan_text($sourceMeta['framework'] ?? '', 100, 'teaching framework', true),
        'strictMatch' => !empty($sourceMeta['strictMatch']),
        'referenceUrls' => ilaw_lesson_plan_text($sourceMeta['referenceUrls'] ?? '', 5000, 'reference URLs'),
        'formatType' => $formatType,
        'formatLabel' => $formatDefinitions[$formatType]['label'],
        'isBlankTemplate' => false,
    ];
    $meta = array_merge($meta, ilaw_lesson_plan_readiness_metadata($sourceMeta));
    $meta = array_merge($meta, ilaw_lesson_plan_classroom_context($sourceMeta));
    if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $meta['lessonDate'])) {
        throw new DomainException('Choose a valid lesson date.');
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $meta['lessonDate']);
    if (!$date || $date->format('Y-m-d') !== $meta['lessonDate']) throw new DomainException('Choose a valid lesson date.');

    $sessions = [];
    if (count($input['sessions']) < 1 || count($input['sessions']) > 5) throw new DomainException('A lesson plan must have between one and five sessions.');
    foreach (array_values($input['sessions']) as $index => $sourceSession) {
        if (!is_array($sourceSession)) throw new DomainException('The lesson plan contains an invalid session.');
        $sourceObjectives = $sourceSession['objectives'] ?? [];
        if (!is_array($sourceObjectives) || count($sourceObjectives) < 1 || count($sourceObjectives) > 5) {
            throw new DomainException('Each session needs between one and five learning objectives.');
        }
        $objectives = [];
        foreach ($sourceObjectives as $objective) $objectives[] = ilaw_lesson_plan_text($objective, 500, 'session objective', true);
        $sessions[] = [
            'number' => $index + 1,
            'title' => ilaw_lesson_plan_text($sourceSession['title'] ?? ('Session ' . ($index + 1)), 180, 'session title'),
            'duration' => ilaw_lesson_plan_text($sourceSession['duration'] ?? '50 minutes', 80, 'session duration'),
            'assessmentType' => ilaw_lesson_plan_text($sourceSession['assessmentType'] ?? 'Standard Formative Lesson', 80, 'assessment type'),
            'objectives' => $objectives,
            'intentions' => ilaw_lesson_plan_text($sourceSession['intentions'] ?? '', 12000, 'session intentions', true),
            'learningExperiences' => ilaw_lesson_plan_text($sourceSession['learningExperiences'] ?? '', 18000, 'learning experiences', true),
            'assessment' => ilaw_lesson_plan_text($sourceSession['assessment'] ?? '', 12000, 'assessment details', true),
            'waysForward' => ilaw_lesson_plan_text($sourceSession['waysForward'] ?? '', 12000, 'ways forward', true),
            'resources' => ilaw_lesson_plan_text($sourceSession['resources'] ?? '', 8000, 'teaching resources'),
            'differentiation' => ilaw_lesson_plan_text($sourceSession['differentiation'] ?? '', 8000, 'learner support'),
            'reflection' => ilaw_lesson_plan_text($sourceSession['reflection'] ?? '', 8000, 'teacher reflection'),
        ];
    }

    return ['meta' => $meta, 'sessions' => $sessions];
}

function ilaw_lesson_plan_draft_payload(string $json): array
{
    if ($json === '' || strlen($json) > 150000) throw new DomainException('The lesson-plan draft is empty or too large to save.');
    try {
        $input = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new DomainException('The lesson-plan draft could not be read.');
    }
    if (!is_array($input) || !is_array($input['meta'] ?? null) || !is_array($input['sessions'] ?? null)) {
        throw new DomainException('The lesson-plan draft is missing its blueprint or session details.');
    }

    $sourceMeta = $input['meta'];
    $formatType = ilaw_lesson_plan_text($sourceMeta['formatType'] ?? 'ilaw', 40, 'lesson-plan format', true);
    $formatDefinitions = ilaw_lesson_template_definitions();
    if (!isset($formatDefinitions[$formatType])) throw new DomainException('Choose one of the available lesson-plan formats.');
    $meta = [
        'lessonId' => max(0, (int)($sourceMeta['lessonId'] ?? 0)),
        'lessonTitle' => ilaw_lesson_plan_text($sourceMeta['lessonTitle'] ?? '', 180, 'lesson title'),
        'subjectId' => max(0, (int)($sourceMeta['subjectId'] ?? 0)),
        'subject' => ilaw_lesson_plan_text($sourceMeta['subject'] ?? '', 100, 'subject'),
        'gradeLevel' => ilaw_lesson_plan_text($sourceMeta['gradeLevel'] ?? '', 40, 'grade level'),
        'lessonDate' => ilaw_lesson_plan_text($sourceMeta['lessonDate'] ?? '', 10, 'lesson date'),
        'topic' => ilaw_lesson_plan_text($sourceMeta['topic'] ?? '', 180, 'topic or content'),
        'competency' => ilaw_lesson_plan_text($sourceMeta['competency'] ?? '', 5000, 'learning competency'),
        'preparedBy' => ilaw_lesson_plan_text($sourceMeta['preparedBy'] ?? '', 180, 'teacher name'),
        'checkedBy' => ilaw_lesson_plan_text($sourceMeta['checkedBy'] ?? '', 180, 'school head name'),
        'language' => ilaw_lesson_plan_text($sourceMeta['language'] ?? 'English', 40, 'instructional language'),
        'framework' => ilaw_lesson_plan_text($sourceMeta['framework'] ?? '5Es', 100, 'teaching framework'),
        'strictMatch' => !empty($sourceMeta['strictMatch']),
        'referenceUrls' => ilaw_lesson_plan_text($sourceMeta['referenceUrls'] ?? '', 5000, 'reference URLs'),
        'formatType' => $formatType,
        'formatLabel' => $formatDefinitions[$formatType]['label'],
    ];
    $meta = array_merge($meta, ilaw_lesson_plan_readiness_metadata($sourceMeta));
    $meta = array_merge($meta, ilaw_lesson_plan_classroom_context($sourceMeta));
    if ($meta['lessonDate'] !== '') {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $meta['lessonDate'])) throw new DomainException('Choose a valid lesson date.');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $meta['lessonDate']);
        if (!$date || $date->format('Y-m-d') !== $meta['lessonDate']) throw new DomainException('Choose a valid lesson date.');
    }

    if (count($input['sessions']) < 1 || count($input['sessions']) > 5) throw new DomainException('A lesson-plan draft must have between one and five sessions.');
    $sessions = [];
    foreach (array_values($input['sessions']) as $index => $sourceSession) {
        if (!is_array($sourceSession)) throw new DomainException('The lesson-plan draft contains an invalid session.');
        $sourceObjectives = $sourceSession['objectives'] ?? [];
        if (!is_array($sourceObjectives) || count($sourceObjectives) < 1 || count($sourceObjectives) > 5) {
            throw new DomainException('Each session must have between one and five objective fields.');
        }
        $objectives = [];
        foreach ($sourceObjectives as $objective) $objectives[] = ilaw_lesson_plan_text($objective, 500, 'session objective');
        $sessions[] = [
            'number' => $index + 1,
            'duration' => ilaw_lesson_plan_text($sourceSession['duration'] ?? '50 minutes', 80, 'session duration'),
            'assessmentType' => ilaw_lesson_plan_text($sourceSession['assessmentType'] ?? 'Standard Formative Lesson', 80, 'assessment type'),
            'objectives' => $objectives,
        ];
    }

    return ['meta' => $meta, 'sessions' => $sessions];
}

function ilaw_lesson_workflow_ready(PDO $pdo): bool
{
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $check->execute(['lesson_plans', 'workflow_status']);
    $hasStatus = (int)$check->fetchColumn() === 1;
    $check->closeCursor();
    if (!$hasStatus) return false;
    $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $check->execute(['lesson_plan_reviews']);
    return (int)$check->fetchColumn() === 1;
}

/** Return the real workflow names and timestamps for a saved lesson plan. */
function ilaw_lesson_approval_record(PDO $pdo, int $lessonPlanId, string $status, string $teacherName, string $preparedAt): array
{
    $record = [
        'preparedBy' => $teacherName,
        'preparedAt' => $preparedAt,
        'reviewedBy' => '',
        'reviewedAt' => '',
        'reviewStatus' => 'Awaiting review',
        'approvedBy' => '',
        'approvedAt' => '',
        'approvalStatus' => 'Awaiting approval',
    ];
    if ($lessonPlanId < 1 || !ilaw_lesson_workflow_ready($pdo)) return $record;

    $query = $pdo->prepare("SELECT r.action, r.created_at, reviewer.full_name, reviewer.role
        FROM lesson_plan_reviews r JOIN users reviewer ON reviewer.id = r.reviewer_id
        WHERE r.lesson_plan_id = ? AND r.action IN ('approved_by_coordinator','returned_by_coordinator','approved_by_school_head','returned_by_school_head')
        ORDER BY r.id DESC LIMIT 20");
    $query->execute([$lessonPlanId]);
    $events = $query->fetchAll();
    $coordinator = null;
    $schoolHead = null;
    foreach ($events as $event) {
        if ($coordinator === null && in_array($event['action'], ['approved_by_coordinator', 'returned_by_coordinator'], true)) $coordinator = $event;
        if ($schoolHead === null && in_array($event['action'], ['approved_by_school_head', 'returned_by_school_head'], true)) $schoolHead = $event;
    }

    if (in_array($status, ['school_head_review', 'approved'], true) && $coordinator && $coordinator['action'] === 'approved_by_coordinator') {
        $record['reviewedBy'] = (string)$coordinator['full_name'];
        $record['reviewedAt'] = (string)$coordinator['created_at'];
        $record['reviewStatus'] = 'Reviewed';
    } elseif ($status === 'teacher_revision' && $schoolHead && $schoolHead['action'] === 'returned_by_school_head') {
        if ($coordinator && $coordinator['action'] === 'approved_by_coordinator') {
            $record['reviewedBy'] = (string)$coordinator['full_name'];
            $record['reviewedAt'] = (string)$coordinator['created_at'];
            $record['reviewStatus'] = 'Reviewed';
        }
        $record['approvedBy'] = (string)$schoolHead['full_name'];
        $record['approvedAt'] = (string)$schoolHead['created_at'];
        $record['approvalStatus'] = 'Returned for revision';
    } elseif ($status === 'teacher_revision' && $coordinator && $coordinator['action'] === 'returned_by_coordinator') {
        $record['reviewedBy'] = (string)$coordinator['full_name'];
        $record['reviewedAt'] = (string)$coordinator['created_at'];
        $record['reviewStatus'] = 'Returned for revision';
    }
    if ($status === 'approved' && $schoolHead && $schoolHead['action'] === 'approved_by_school_head') {
        $record['approvedBy'] = (string)$schoolHead['full_name'];
        $record['approvedAt'] = (string)$schoolHead['created_at'];
        $record['approvalStatus'] = 'Approved';
    }
    return $record;
}

function ilaw_lesson_workflow_label(string $status): string
{
    return match ($status) {
        'coordinator_review' => 'Waiting for subject coordinator',
        'teacher_revision' => 'Returned for revision',
        'school_head_review' => 'Waiting for school-head approval',
        'approved' => 'Finally approved',
        default => 'Draft',
    };
}
