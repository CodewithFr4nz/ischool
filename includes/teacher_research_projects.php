<?php
declare(strict_types=1);

function teacher_research_schema_ready(PDO $pdo): bool
{
    $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_research_proposals', 'teacher_research_proposal_versions', 'teacher_research_proposal_events', 'teacher_research_documents')");
    $query->execute();
    if ((int)$query->fetchColumn() !== 4) return false;
    $columns = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_research_proposals' AND column_name IN ('template_type', 'template_content_json')");
    $columns->execute();
    return (int)$columns->fetchColumn() === 2;
}

function teacher_research_document_recipients_ready(PDO $pdo): bool
{
    try {
        $query = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'teacher_research_document_recipients'");
        $query->execute();
        return (int)$query->fetchColumn() === 1;
    } catch (Throwable) {
        return false;
    }
}

function teacher_research_review_workflow_ready(PDO $pdo): bool
{
    if (!teacher_research_schema_ready($pdo)) return false;
    $status = $pdo->prepare("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_research_proposals' AND column_name = 'status' LIMIT 1");
    $event = $pdo->prepare("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'teacher_research_proposal_events' AND column_name = 'event_type' LIMIT 1");
    $status->execute();
    $event->execute();
    return str_contains((string)$status->fetchColumn(), 'coordinator_review')
        && str_contains((string)$event->fetchColumn(), 'coordinator_approved');
}

/** @return array<string,array{label:string,description:string,sections:list<array<string,mixed>>}> */
function teacher_research_template_definitions(): array
{
    $field = static fn(string $id, string $label, bool $required = false, int $max = 8000, string $help = ''): array => [
        'id' => $id, 'label' => $label, 'required' => $required, 'max' => $max, 'help' => $help,
    ];
    $column = static fn(string $id, string $label, string $type = 'text', int $max = 1000): array => [
        'id' => $id, 'label' => $label, 'type' => $type, 'max' => $max,
    ];
    $table = static fn(array $columns, string $addLabel = 'Add row'): array => [
        'columns' => $columns, 'max_rows' => 30, 'add_label' => $addLabel,
    ];

    return [
        'basic_research' => [
            'label' => 'Basic Research Proposal',
            'description' => 'Explore a research problem using the official basic research outline.',
            'sections' => [
                ['id' => 'introduction_rationale', 'title' => 'I. Introduction and Rationale', 'fields' => [$field('introduction_rationale', 'Introduction and rationale', true, 8000, 'Describe the local context, evidence, research gap, and why the study matters.')]],
                ['id' => 'literature_review', 'title' => 'II. Literature Review', 'fields' => [$field('literature_review', 'Literature review and source notes', true, 12000, 'Use verified sources or notes you provide. The selected AI model is instructed not to invent citations or findings.')]],
                ['id' => 'research_questions', 'title' => 'III. Research Questions', 'fields' => [$field('research_questions', 'Research questions', true, 6000, 'List the questions the study will answer.')]],
                ['id' => 'scope_limitations', 'title' => 'IV. Scope and Limitation', 'fields' => [$field('scope_limitations', 'Scope and limitations', true, 6000, 'State the setting, coverage, period, and known constraints.')]],
                ['id' => 'research_methodology', 'title' => 'V. Research Methodology', 'fields' => [
                    $field('sampling', 'a. Sampling', true, 6000), $field('data_collection', 'b. Data Collection', true, 6000),
                    $field('ethical_issues', 'c. Ethical Issues', true, 6000, 'Describe consent, confidentiality, and safeguards that will be confirmed with the proper authority.'),
                    $field('data_analysis', 'd. Plan for Data Analysis', true, 6000),
                ]],
                ['id' => 'timetable', 'title' => 'VI. Timetable / Gantt Chart', 'table' => $table([$column('activity', 'Activity', 'textarea'), $column('start', 'Start'), $column('end', 'End'), $column('responsible', 'Responsible person'), $column('output', 'Expected output', 'textarea')])],
                ['id' => 'cost_estimates', 'title' => 'VII. Cost Estimates', 'table' => $table([$column('item', 'Item / expense'), $column('quantity', 'Quantity'), $column('unit_cost', 'Unit cost', 'currency'), $column('amount', 'Amount', 'currency'), $column('funding_source', 'Funding source')])],
                ['id' => 'dissemination_advocacy', 'title' => 'VIII. Plans for Dissemination and Advocacy', 'fields' => [$field('dissemination_advocacy', 'Dissemination and advocacy plan', true, 6000)]],
                ['id' => 'references', 'title' => 'IX. References', 'fields' => [$field('references', 'References', true, 10000, 'Enter references you have verified. AI may organize supplied references but must not create them.')]],
            ],
        ],
        'action_research' => [
            'label' => 'Action Research Proposal',
            'description' => 'Plan a classroom or school-based inquiry and intervention.',
            'sections' => [
                ['id' => 'context_rationale', 'title' => 'I. Context and Rationale', 'fields' => [$field('context_rationale', 'Context and rationale', true, 8000, 'Describe the practice-based issue and verified local evidence.')]],
                ['id' => 'action_research_questions', 'title' => 'II. Action Research Questions', 'fields' => [$field('action_research_questions', 'Action research questions', true, 6000)]],
                ['id' => 'intervention_strategy', 'title' => 'III. Proposed Innovation, Intervention, and Strategy', 'fields' => [$field('intervention_strategy', 'Proposed innovation, intervention, and strategy', true, 8000)]],
                ['id' => 'action_research_methods', 'title' => 'IV. Action Research Methods', 'fields' => [
                    $field('participants_data', 'a. Participants and/or other Sources of Data and Information', true, 6000, 'Use group descriptions only. Do not enter learner names, LRNs, or individual records.'),
                    $field('data_gathering_methods', 'b. Data Gathering Methods', true, 6000),
                    $field('data_analysis_plan', 'c. Data Analysis Plan', true, 6000),
                ]],
                ['id' => 'work_plan_timelines', 'title' => 'V. Action Research Work Plan and Timelines', 'table' => $table([$column('activity', 'Activity', 'textarea'), $column('timeframe', 'Timeline'), $column('responsible', 'Responsible person'), $column('output', 'Expected output', 'textarea')])],
                ['id' => 'action_cost_estimates', 'title' => 'VI. Cost Estimates', 'table' => $table([$column('item', 'Item / expense'), $column('quantity', 'Quantity'), $column('unit_cost', 'Unit cost', 'currency'), $column('amount', 'Amount', 'currency'), $column('funding_source', 'Funding source')])],
                ['id' => 'dissemination_utilization', 'title' => 'VII. Plans for Dissemination and Utilization', 'fields' => [$field('dissemination_utilization', 'Dissemination and utilization plan', true, 6000)]],
                ['id' => 'action_references', 'title' => 'VIII. References', 'fields' => [$field('action_references', 'References', true, 10000, 'Enter references you have verified. AI must not create citations.')]],
            ],
        ],
        'project_innovation' => [
            'label' => 'Project Innovation Proposal',
            'description' => 'Develop an innovation plan using the Region VIII template attached to RM No. 761, s. 2026.',
            'sections' => [
                ['id' => 'proponents_profile', 'title' => 'I. Proponent’s Profile', 'fields' => [
                    $field('proponent_names', 'Name(s) of proponent(s)', true, 1000), $field('office_school', 'Office / School', true, 500),
                    $field('office_address', 'Office address', true, 1000), $field('contact_number', 'Contact number', true, 100),
                    $field('deped_email', 'DepEd email address', true, 190), $field('terms_reference', 'Terms of reference attachment note (for two or more proponents)', false, 1000),
                ]],
                ['id' => 'executive_summary', 'title' => 'II. Executive Summary', 'fields' => [
                    $field('executive_summary', 'Executive summary', true, 8000, 'Overview of the innovation, main objective, expected benefits, and implementation-plan summary.'),
                ]],
                ['id' => 'introduction', 'title' => 'III. Introduction', 'fields' => [
                    $field('innovation_context_rationale', 'Context and Rationale', true, 8000),
                    $field('innovation_objectives', 'Objectives and alignment with DepEd strategic priorities', true, 6000),
                    $field('indicative_dates', 'Indicative Dates of Implementation', true, 1000),
                    $field('professional_standards', 'Target Professional Standard with specific domains, strands, and indicators', true, 6000),
                    $field('participants_profile', 'Participants’ Profile', true, 4000, 'Use non-identifying group descriptions.'),
                    $field('innovation_overview', 'Innovation Overview: description, key features, and functionality', true, 8000),
                    $field('existing_solution_improvement', 'Difference from or improvement upon existing solutions', true, 6000),
                    $field('stakeholder_benefits', 'Expected benefits and impacts on stakeholders', true, 6000),
                ]],
                ['id' => 'planning_phase', 'title' => 'IV. Implementation Plan — Planning Phase', 'table' => $table([
                    $column('target_milestone', 'Target milestone'), $column('actions_activity', 'Actions / activity', 'textarea'), $column('expected_outputs', 'Expected outputs', 'textarea'),
                    $column('responsible_persons', 'Responsible persons'), $column('support_needed', 'Support needed from'), $column('timeline', 'Timeline'),
                ])],
                ['id' => 'implementation_phase', 'title' => 'IV. Implementation Plan — Implementation Phase', 'table' => $table([
                    $column('target_milestone', 'Target milestone'), $column('actions_activity', 'Actions / activity', 'textarea'), $column('expected_outputs', 'Expected outputs', 'textarea'),
                    $column('responsible_persons', 'Responsible persons'), $column('support_needed', 'Support needed from'), $column('timeline', 'Timeline'),
                ])],
                ['id' => 'post_implementation_phase', 'title' => 'IV. Implementation Plan — Post-Implementation Phase', 'table' => $table([
                    $column('target_milestone', 'Target milestone'), $column('actions_activity', 'Actions / activity', 'textarea'), $column('expected_outputs', 'Expected outputs', 'textarea'),
                    $column('responsible_persons', 'Responsible persons'), $column('support_needed', 'Support needed from'),
                ])],
                ['id' => 'fund_sources', 'title' => 'V. Fund Sources', 'table' => $table([
                    $column('phase_milestone', 'Phase / milestone'), $column('resources_needed', 'Resources needed', 'textarea'), $column('budget_estimate', 'Budget estimate', 'currency'),
                    $column('approvals_needed', 'Approvals needed'), $column('source_of_fund', 'Source of fund'),
                ])],
            ],
        ],
    ];
}

function teacher_research_template_label(string $type): string
{
    $definitions = teacher_research_template_definitions();
    return (string)($definitions[$type]['label'] ?? ($type === 'project' ? 'School project proposal' : 'Research proposal'));
}

function teacher_research_template_type(array $input): string
{
    $type = (string)($input['template_type'] ?? '');
    if (in_array($type, ['basic_research', 'action_research', 'project_innovation'], true)) return $type;
    if (($input['proposal_type'] ?? '') === 'project') return 'project_innovation';
    return ($input['research_type'] ?? '') === 'basic' ? 'basic_research' : 'action_research';
}

function teacher_research_has_unresolved_placeholder(string $value): bool
{
    return preg_match('/\[(?:teacher to |please |add |confirm |verify |provide |insert )[^\]\r\n]{1,240}\]/iu', $value) === 1;
}

/** @return array<string,mixed> */
function teacher_research_template_content_normalize(string $templateType, mixed $raw): array
{
    $definitions = teacher_research_template_definitions();
    $definition = $definitions[$templateType] ?? null;
    if (!$definition) throw new DomainException('Choose one of the available proposal templates.');
    if (is_string($raw)) {
        if (strlen($raw) > 100000) throw new DomainException('Shorten the proposal content before saving.');
        $decoded = $raw === '' ? [] : json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    } else {
        $decoded = is_array($raw) ? $raw : [];
    }
    $normalized = [];
    $incomingSections = is_array($decoded['sections'] ?? null) ? $decoded['sections'] : $decoded;
    foreach ($definition['sections'] as $section) {
        $sectionId = $section['id'];
        $incoming = is_array($incomingSections[$sectionId] ?? null) ? $incomingSections[$sectionId] : [];
        $clean = [];
        foreach ($section['fields'] ?? [] as $field) {
            $value = is_scalar($incoming[$field['id']] ?? null) ? trim((string)$incoming[$field['id']]) : '';
            if (mb_strlen($value, 'UTF-8') > $field['max']) throw new DomainException('Shorten “' . $field['label'] . '” to fit the form limit.');
            $clean[$field['id']] = $value;
        }
        if (isset($section['table'])) {
            $rows = is_array($incoming['rows'] ?? null) ? array_slice($incoming['rows'], 0, (int)$section['table']['max_rows']) : [];
            $clean['rows'] = [];
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $cleanRow = [];
                $hasValue = false;
                foreach ($section['table']['columns'] as $column) {
                    $value = is_scalar($row[$column['id']] ?? null) ? trim((string)$row[$column['id']]) : '';
                    if (mb_strlen($value, 'UTF-8') > $column['max']) throw new DomainException('Shorten a value in “' . $section['title'] . '”.');
                    if ($value !== '') $hasValue = true;
                    $isPlaceholder = preg_match('/\A\[[^\]\r\n]{1,120}\]\z/u', $value) === 1;
                    if ($column['type'] === 'currency' && $value !== '' && !$isPlaceholder && (!is_numeric($value) || (float)$value < 0 || (float)$value > 9999999999.99)) {
                        throw new DomainException('Enter a valid non-negative amount in “' . $section['title'] . '”.');
                    }
                    $cleanRow[$column['id']] = $value;
                }
                if ($hasValue) $clean['rows'][] = $cleanRow;
            }
        }
        $normalized[$sectionId] = $clean;
    }
    $brief = is_string($decoded['brief'] ?? null) ? trim($decoded['brief']) : '';
    if (mb_strlen($brief, 'UTF-8') > 12000) throw new DomainException('Keep the proposal brief within 12,000 characters.');
    return ['sections' => $normalized, 'brief' => $brief];
}

/** @return list<string> */
function teacher_research_template_incomplete_sections(string $templateType, array $content): array
{
    $definitions = teacher_research_template_definitions();
    $definition = $definitions[$templateType] ?? null;
    if (!$definition) return ['Proposal template'];
    $missing = [];
    $sections = is_array($content['sections'] ?? null) ? $content['sections'] : [];
    foreach ($definition['sections'] as $section) {
        $values = is_array($sections[$section['id']] ?? null) ? $sections[$section['id']] : [];
        foreach ($section['fields'] ?? [] as $field) {
            $fieldValue = trim((string)($values[$field['id']] ?? ''));
            if (($field['required'] ?? false) && ($fieldValue === '' || teacher_research_has_unresolved_placeholder($fieldValue))) {
                $missing[] = $section['title'] . ' — ' . $field['label'];
            } elseif (teacher_research_has_unresolved_placeholder($fieldValue)) {
                $missing[] = $section['title'] . ' — replace AI placeholders';
            }
        }
        if (isset($section['table'])) {
            $rows = is_array($values['rows'] ?? null) ? $values['rows'] : [];
            if (!$rows && empty($section['fields'])) $missing[] = $section['title'] . ' — add at least one row';
            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                foreach ($row as $cell) {
                    if (is_scalar($cell) && teacher_research_has_unresolved_placeholder((string)$cell)) {
                        $missing[] = $section['title'] . ' — replace AI placeholders';
                        break 2;
                    }
                }
            }
        }
    }
    return array_values(array_unique($missing));
}

/** @return array<string,mixed> */
function teacher_research_legacy_fields(string $templateType, array $content): array
{
    $sections = is_array($content['sections'] ?? null) ? $content['sections'] : [];
    $read = static function (string $section, string $field) use ($sections): string {
        return trim((string)($sections[$section][$field] ?? ''));
    };
    if ($templateType === 'basic_research') {
        $intro = $read('introduction_rationale', 'introduction_rationale');
        $method = implode("\n\n", array_filter([
            'Sampling: ' . $read('research_methodology', 'sampling'), 'Data collection: ' . $read('research_methodology', 'data_collection'),
            'Ethical issues: ' . $read('research_methodology', 'ethical_issues'), 'Data analysis: ' . $read('research_methodology', 'data_analysis'),
        ], static fn(string $value): bool => !str_ends_with($value, ': ')));
        return ['summary' => mb_substr($intro, 0, 4000), 'problem_statement' => $intro, 'objectives' => $read('research_questions', 'research_questions'), 'methodology' => $method, 'work_plan' => '', 'project_priority' => ''];
    }
    if ($templateType === 'action_research') {
        $context = $read('context_rationale', 'context_rationale');
        $methods = implode("\n\n", array_filter([
            'Participants and sources: ' . $read('action_research_methods', 'participants_data'), 'Data gathering: ' . $read('action_research_methods', 'data_gathering_methods'),
            'Data analysis: ' . $read('action_research_methods', 'data_analysis_plan'),
        ], static fn(string $value): bool => !str_ends_with($value, ': ')));
        return ['summary' => mb_substr($context, 0, 4000), 'problem_statement' => $context, 'objectives' => $read('action_research_questions', 'action_research_questions'), 'methodology' => $methods, 'work_plan' => '', 'project_priority' => ''];
    }
    $summary = $read('executive_summary', 'executive_summary');
    $context = $read('introduction', 'innovation_context_rationale');
    $objectives = $read('introduction', 'innovation_objectives');
    $planRows = [];
    foreach (['planning_phase', 'implementation_phase', 'post_implementation_phase'] as $sectionId) {
        foreach ($sections[$sectionId]['rows'] ?? [] as $row) {
            $planRows[] = implode(' | ', array_filter(array_map('trim', array_values($row)), static fn(string $v): bool => $v !== ''));
        }
    }
    return ['summary' => mb_substr($summary, 0, 4000), 'problem_statement' => $context, 'objectives' => $objectives, 'methodology' => '', 'work_plan' => implode("\n", $planRows), 'project_priority' => 'Project Innovation'];
}

function teacher_research_decode_content(?string $json, string $templateType): array
{
    try {
        return teacher_research_template_content_normalize($templateType, $json ?? '');
    } catch (Throwable) {
        return teacher_research_template_content_normalize($templateType, []);
    }
}

function teacher_research_legacy_content_from_record(array $proposal, string $templateType): array
{
    $summary = trim((string)($proposal['summary'] ?? ''));
    $problem = trim((string)($proposal['problem_statement'] ?? ''));
    $objectives = trim((string)($proposal['objectives'] ?? ''));
    $methodology = trim((string)($proposal['methodology'] ?? ''));
    $workPlan = trim((string)($proposal['work_plan'] ?? ''));
    $theme = trim((string)($proposal['research_theme'] ?? ''));
    $priority = trim((string)($proposal['project_priority'] ?? ''));
    $legacyContext = implode("\n\n", array_values(array_unique(array_filter([
        $summary !== '' && $summary !== $problem ? 'Existing overview: ' . $summary : '',
        $problem !== '' ? 'Existing context or problem: ' . $problem : ($summary !== '' ? $summary : ''),
        $theme !== '' ? 'Existing research theme: ' . $theme : '',
    ]))));
    $raw = ['sections' => []];
    if ($templateType === 'basic_research') {
        $raw['sections'] = [
            'introduction_rationale' => ['introduction_rationale' => $legacyContext],
            'research_questions' => ['research_questions' => $objectives],
            'research_methodology' => ['data_collection' => $methodology],
        ];
    } elseif ($templateType === 'action_research') {
        $raw['sections'] = [
            'context_rationale' => ['context_rationale' => $legacyContext],
            'action_research_questions' => ['action_research_questions' => $objectives],
            'action_research_methods' => ['data_gathering_methods' => $methodology],
        ];
    } else {
        $rows = [];
        foreach (preg_split('/\R/u', $workPlan) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') $rows[] = ['target_milestone' => '', 'actions_activity' => $line, 'expected_outputs' => '', 'responsible_persons' => '', 'support_needed' => '', 'timeline' => ''];
        }
        $fundingRows = [];
        if (($proposal['budget_amount'] ?? null) !== null || trim((string)($proposal['funding_source'] ?? '')) !== '') {
            $fundingRows[] = [
                'phase_milestone' => 'Existing estimate', 'resources_needed' => '',
                'budget_estimate' => (string)($proposal['budget_amount'] ?? ''), 'approvals_needed' => '',
                'source_of_fund' => trim((string)($proposal['funding_source'] ?? '')),
            ];
        }
        $raw['sections'] = [
            'executive_summary' => ['executive_summary' => $summary],
            'introduction' => ['innovation_context_rationale' => $problem !== '' ? $problem : $summary, 'innovation_objectives' => trim($objectives . ($priority !== '' ? "\n\nExisting SIP/AIP priority: " . $priority : ''))],
            'planning_phase' => ['rows' => $rows],
            'fund_sources' => ['rows' => $fundingRows],
        ];
    }
    return teacher_research_template_content_normalize($templateType, $raw);
}

/** @return array{school_id:string,school_name:string,district:string,division:string,region:string} */
function teacher_research_identity(PDO $pdo, array $user): array
{
    require_once __DIR__ . '/school_identity.php';
    $identity = dashboard_school_identity($pdo, $user) ?? [];
    return [
        'school_id' => trim((string)($identity['school_id'] ?? '')),
        'school_name' => trim((string)($identity['school_name'] ?? '')),
        'district' => trim((string)($identity['district'] ?? '')),
        'division' => trim((string)($identity['division'] ?? '')),
        'region' => trim((string)($identity['region'] ?? '')),
    ];
}

function teacher_research_same_school(array $record, array $identity): bool
{
    $recordId = trim((string)($record['school_id'] ?? ''));
    $identityId = trim((string)($identity['school_id'] ?? ''));
    if ($recordId !== '' && $identityId !== '') return hash_equals(mb_strtolower($recordId), mb_strtolower($identityId));
    if ($recordId !== '' || $identityId !== '') return false;
    $recordName = trim((string)($record['school_name'] ?? ''));
    $identityName = trim((string)($identity['school_name'] ?? ''));
    return $recordName !== '' && $identityName !== '' && hash_equals(mb_strtolower($recordName), mb_strtolower($identityName));
}

function teacher_research_status_label(string $status): string
{
    return match ($status) {
        'coordinator_review' => 'Waiting for coordinator review',
        'submitted' => 'Waiting for school head approval',
        'returned' => 'Returned for revision',
        'endorsed' => 'Approved by school head',
        'declined' => 'Declined by school head',
        'in_progress' => 'In progress',
        'completed' => 'Completed',
        default => 'Draft',
    };
}

function teacher_research_event_label(string $event): string
{
    return match ($event) {
        'created' => 'Draft created',
        'updated' => 'Draft updated',
        'submitted' => 'Submitted for coordinator review',
        'coordinator_approved' => 'Approved by coordinator · sent to school head',
        'returned' => 'Returned for revision',
        'endorsed' => 'Approved by school head',
        'declined' => 'Declined by school head',
        'implementation_started' => 'Implementation started',
        'completed' => 'Marked completed',
        default => 'Status updated',
    };
}

function teacher_research_format_size(int $bytes): string
{
    if ($bytes >= 1024 * 1024) return number_format($bytes / (1024 * 1024), 1) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024) . ' KB';
    return $bytes . ' B';
}

/** @return list<array<string,mixed>> */
function teacher_research_teacher_classes(PDO $pdo, int $teacherId): array
{
    try {
        $query = $pdo->prepare('SELECT id, class_name, grade_level, section_name, school_year FROM teacher_classes WHERE teacher_id = ? ORDER BY school_year DESC, grade_level, section_name, class_name');
        $query->execute([$teacherId]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable) {
        return [];
    }
}

/** @return array<int,list<array{learner_id:int,name:string}>> */
function teacher_research_teacher_class_learners(PDO $pdo, int $teacherId): array
{
    try {
        $query = $pdo->prepare("SELECT c.id AS class_id, u.id AS learner_id, u.full_name
            FROM teacher_classes c
            JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1
            JOIN users u ON u.id = cl.learner_user_id AND u.role = 'learner' AND u.status = 'active'
            WHERE c.teacher_id = ?
            ORDER BY c.id, u.full_name, u.id");
        $query->execute([$teacherId]);
        $learnersByClass = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $learner) {
            $classId = (int)$learner['class_id'];
            $learnersByClass[$classId][] = [
                'learner_id' => (int)$learner['learner_id'],
                'name' => (string)$learner['full_name'],
            ];
        }
        return $learnersByClass;
    } catch (Throwable) {
        return [];
    }
}

function teacher_research_log_event(PDO $pdo, int $proposalId, ?int $actorId, int $version, string $event, ?string $fromStatus, ?string $toStatus, ?string $comment = null): void
{
    $query = $pdo->prepare('INSERT INTO teacher_research_proposal_events (proposal_id, actor_id, version_number, event_type, from_status, to_status, comment) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $query->execute([$proposalId, $actorId, $version, $event, $fromStatus, $toStatus, $comment]);
}

/** @return array<string,mixed> */
function teacher_research_proposal_input(array $input): array
{
    $templateType = teacher_research_template_type($input);
    $type = $templateType === 'project_innovation' ? 'project' : 'research';
    $content = teacher_research_template_content_normalize($templateType, $input['template_content_json'] ?? $input['template_content'] ?? []);
    $legacy = teacher_research_legacy_fields($templateType, $content);
    $title = trim(mb_substr((string)($input['title'] ?? ''), 0, 180, 'UTF-8'));
    $summary = trim((string)($input['summary'] ?? $legacy['summary']));
    if ($summary === '') $summary = (string)$legacy['summary'];
    $problem = trim((string)($input['problem_statement'] ?? $legacy['problem_statement']));
    if ($problem === '') $problem = (string)$legacy['problem_statement'];
    $objectives = trim((string)($input['objectives'] ?? $legacy['objectives']));
    if ($objectives === '') $objectives = (string)$legacy['objectives'];
    if ($title === '') throw new DomainException('Add a title for this proposal.');
    if (mb_strlen($summary, 'UTF-8') > 4000 || mb_strlen($problem, 'UTF-8') > 8000 || mb_strlen($objectives, 'UTF-8') > 8000) throw new DomainException('Shorten the proposal text to fit the form limits.');
    $researchType = $templateType === 'basic_research' ? 'basic' : ($templateType === 'action_research' ? 'action' : 'not_applicable');
    $researchTheme = trim(mb_substr((string)($input['research_theme'] ?? ''), 0, 100, 'UTF-8'));
    $methodology = trim((string)($input['methodology'] ?? $legacy['methodology']));
    if ($methodology === '') $methodology = (string)$legacy['methodology'];
    $priority = trim(mb_substr((string)($input['project_priority'] ?? $legacy['project_priority']), 0, 180, 'UTF-8'));
    $workPlan = trim((string)($input['work_plan'] ?? $legacy['work_plan']));
    if ($workPlan === '') $workPlan = (string)$legacy['work_plan'];
    $fundingSource = trim(mb_substr((string)($input['funding_source'] ?? ''), 0, 180, 'UTF-8'));
    if (mb_strlen($methodology, 'UTF-8') > 12000 || mb_strlen($workPlan, 'UTF-8') > 12000) throw new DomainException('Shorten the methodology or work plan to fit the form limits.');
    $rawBudget = trim((string)($input['budget_amount'] ?? ''));
    $budget = null;
    if ($rawBudget !== '') {
        $parsedBudget = filter_var($rawBudget, FILTER_VALIDATE_FLOAT);
        if ($parsedBudget === false || $parsedBudget < 0 || $parsedBudget > 9999999999.99) throw new DomainException('Enter a valid positive budget amount.');
        $budget = round((float)$parsedBudget, 2);
    }
    return [
        'proposal_type' => $type,
        'template_type' => $templateType,
        'template_content' => $content,
        'title' => $title,
        'summary' => $summary,
        'problem_statement' => $problem,
        'objectives' => $objectives,
        'research_type' => $researchType,
        'research_theme' => $type === 'research' ? ($researchTheme !== '' ? $researchTheme : null) : null,
        'methodology' => $type === 'research' ? ($methodology !== '' ? $methodology : null) : null,
        'project_priority' => $type === 'project' ? ($priority !== '' ? $priority : null) : null,
        'work_plan' => $workPlan !== '' ? $workPlan : null,
        'budget_amount' => $budget,
        'funding_source' => $fundingSource !== '' ? $fundingSource : null,
    ];
}

function teacher_research_save_proposal(PDO $pdo, array $user, array $input): int
{
    $teacherId = (int)$user['id'];
    if (($user['role'] ?? '') !== 'teacher') throw new DomainException('Only a teacher account can create a proposal.');
    $data = teacher_research_proposal_input($input);
    $contentJson = json_encode($data['template_content'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    $identity = teacher_research_identity($pdo, $user);
    $proposalId = max(0, (int)($input['proposal_id'] ?? 0));
    if ($proposalId > 0) {
        $pdo->beginTransaction();
        try {
            $find = $pdo->prepare('SELECT id, status, version_number FROM teacher_research_proposals WHERE id = ? AND teacher_id = ? FOR UPDATE');
            $find->execute([$proposalId, $teacherId]);
            $current = $find->fetch(PDO::FETCH_ASSOC);
            if (!$current || !in_array((string)$current['status'], ['draft', 'returned'], true)) throw new DomainException('Only a draft or returned proposal can be edited.');
            $update = $pdo->prepare("UPDATE teacher_research_proposals SET school_id = ?, school_name = ?, proposal_type = ?, template_type = ?, template_content_json = ?, title = ?, summary = ?, problem_statement = ?, objectives = ?, research_type = ?, research_theme = ?, methodology = ?, project_priority = ?, work_plan = ?, budget_amount = ?, funding_source = ?, status = 'draft', review_comment = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = ? AND teacher_id = ?");
            $update->execute([$identity['school_id'] ?: null, $identity['school_name'] ?: null, $data['proposal_type'], $data['template_type'], $contentJson, $data['title'], $data['summary'], $data['problem_statement'], $data['objectives'], $data['research_type'], $data['research_theme'], $data['methodology'], $data['project_priority'], $data['work_plan'], $data['budget_amount'], $data['funding_source'], $proposalId, $teacherId]);
            teacher_research_log_event($pdo, $proposalId, $teacherId, (int)$current['version_number'], 'updated', (string)$current['status'], 'draft');
            $pdo->commit();
            return $proposalId;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    $insert = $pdo->prepare("INSERT INTO teacher_research_proposals (teacher_id, school_id, school_name, proposal_type, template_type, template_content_json, title, summary, problem_statement, objectives, research_type, research_theme, methodology, project_priority, work_plan, budget_amount, funding_source, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft')");
    $insert->execute([$teacherId, $identity['school_id'] ?: null, $identity['school_name'] ?: null, $data['proposal_type'], $data['template_type'], $contentJson, $data['title'], $data['summary'], $data['problem_statement'], $data['objectives'], $data['research_type'], $data['research_theme'], $data['methodology'], $data['project_priority'], $data['work_plan'], $data['budget_amount'], $data['funding_source']]);
    $proposalId = (int)$pdo->lastInsertId();
    teacher_research_log_event($pdo, $proposalId, $teacherId, 0, 'created', null, 'draft');
    return $proposalId;
}

function teacher_research_submit_proposal(PDO $pdo, array $user, int $proposalId): void
{
    if (($user['role'] ?? '') !== 'teacher' || $proposalId < 1) throw new DomainException('Choose a saved proposal to submit.');
    if (!teacher_research_review_workflow_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_research_review_workflow.sql before submitting proposals for coordinator review. Your draft is still saved.');
    $identity = teacher_research_identity($pdo, $user);
    if ($identity['school_id'] === '' && $identity['school_name'] === '') {
        throw new DomainException('Complete your school identity before submitting so the proposal can reach the correct subject coordinator. Your draft is still saved.');
    }
    $coordinatorQuery = $pdo->prepare("SELECT id, school_id, school_name FROM users WHERE role = 'subject_coordinator' AND status = 'active'");
    $coordinatorQuery->execute();
    $hasCoordinator = false;
    foreach ($coordinatorQuery->fetchAll(PDO::FETCH_ASSOC) as $coordinator) {
        if (teacher_research_same_school($coordinator, $identity)) { $hasCoordinator = true; break; }
    }
    if (!$hasCoordinator) throw new DomainException('No active subject coordinator is assigned to this school yet. Ask the school head to set up the coordinator account before submitting. Your draft is still saved.');
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare('SELECT * FROM teacher_research_proposals WHERE id = ? AND teacher_id = ? FOR UPDATE');
        $query->execute([$proposalId, (int)$user['id']]);
        $proposal = $query->fetch(PDO::FETCH_ASSOC);
        if (!$proposal || !in_array((string)$proposal['status'], ['draft', 'returned'], true)) throw new DomainException('Only a draft or returned proposal can be submitted.');
        $templateType = (string)($proposal['template_type'] ?? '');
        if (in_array($templateType, ['basic_research', 'action_research', 'project_innovation'], true)) {
            $content = teacher_research_decode_content((string)($proposal['template_content_json'] ?? ''), $templateType);
            $missing = teacher_research_template_incomplete_sections($templateType, $content);
            if ($missing) throw new DomainException('Complete the required template sections before submitting: ' . implode('; ', array_slice($missing, 0, 5)) . (count($missing) > 5 ? '; and more' : '.'));
        }
        foreach (['title', 'summary', 'problem_statement', 'objectives'] as $required) {
            if (trim((string)$proposal[$required]) === '') throw new DomainException('Complete the title, overview, need/problem, and objectives before submitting.');
        }
        if ($proposal['proposal_type'] === 'research' && trim((string)($proposal['methodology'] ?? '')) === '') throw new DomainException('Add a research method before submitting this research proposal.');
        if ($proposal['proposal_type'] === 'project' && trim((string)($proposal['project_priority'] ?? '')) === '') throw new DomainException('Link the project to a SIP/AIP priority before submitting.');
        $version = (int)$proposal['version_number'] + 1;
        $snapshot = [];
        foreach (['proposal_type','template_type','template_content_json','title','summary','problem_statement','objectives','research_type','research_theme','methodology','project_priority','work_plan','budget_amount','funding_source'] as $field) $snapshot[$field] = $proposal[$field] ?? null;
        $snapshotJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $saveVersion = $pdo->prepare('INSERT INTO teacher_research_proposal_versions (proposal_id, version_number, snapshot_json, submitted_by) VALUES (?, ?, ?, ?)');
        $saveVersion->execute([$proposalId, $version, $snapshotJson, (int)$user['id']]);
        $update = $pdo->prepare("UPDATE teacher_research_proposals SET school_id = ?, school_name = ?, status = 'coordinator_review', version_number = ?, submitted_at = NOW(), reviewed_by = NULL, reviewed_at = NULL, review_comment = NULL WHERE id = ? AND teacher_id = ?");
        $update->execute([$identity['school_id'] ?: null, $identity['school_name'] ?: null, $version, $proposalId, (int)$user['id']]);
        teacher_research_log_event($pdo, $proposalId, (int)$user['id'], $version, 'submitted', (string)$proposal['status'], 'coordinator_review');
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function teacher_research_review_coordinator_proposal(PDO $pdo, array $user, int $proposalId, string $decision, string $comment): void
{
    if (($user['role'] ?? '') !== 'subject_coordinator' || $proposalId < 1) throw new DomainException('Only a subject coordinator can complete this first review.');
    if (!in_array($decision, ['return', 'approve'], true)) throw new DomainException('Choose return to teacher or approve for the school head.');
    if (mb_strlen($comment, 'UTF-8') > 4000 || ($decision === 'return' && trim($comment) === '')) throw new DomainException('Add a revision note before returning this proposal. Notes can be up to 4,000 characters.');
    $identity = teacher_research_identity($pdo, $user);
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare("SELECT id, school_id, school_name, status, version_number FROM teacher_research_proposals WHERE id = ? AND status = 'coordinator_review' FOR UPDATE");
        $query->execute([$proposalId]);
        $proposal = $query->fetch(PDO::FETCH_ASSOC);
        if (!$proposal || !teacher_research_same_school($proposal, $identity)) throw new DomainException('That proposal is not waiting for coordinator review in your school.');
        if ($decision === 'approve') {
            $schoolHeadQuery = $pdo->prepare("SELECT id, school_id, school_name FROM users WHERE role = 'school_head' AND status = 'active'");
            $schoolHeadQuery->execute();
            $hasSchoolHead = false;
            foreach ($schoolHeadQuery->fetchAll(PDO::FETCH_ASSOC) as $schoolHead) {
                if (teacher_research_same_school($schoolHead, $proposal)) { $hasSchoolHead = true; break; }
            }
            if (!$hasSchoolHead) throw new DomainException('No active school head is assigned to this school yet. The proposal remains in your queue until the school-head account is set up.');
        }
        $next = $decision === 'approve' ? 'submitted' : 'returned';
        $event = $decision === 'approve' ? 'coordinator_approved' : 'returned';
        $note = trim($comment) !== '' ? trim($comment) : null;
        $update = $pdo->prepare("UPDATE teacher_research_proposals SET status = ?, review_comment = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = 'coordinator_review'");
        $update->execute([$next, $note, (int)$user['id'], $proposalId]);
        teacher_research_log_event($pdo, $proposalId, (int)$user['id'], (int)$proposal['version_number'], $event, 'coordinator_review', $next, $note);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function teacher_research_review_proposal(PDO $pdo, array $user, int $proposalId, string $decision, string $comment): void
{
    if (($user['role'] ?? '') !== 'school_head' || $proposalId < 1) throw new DomainException('Only the school head can review this proposal.');
    if (!in_array($decision, ['return', 'endorse', 'decline'], true)) throw new DomainException('Choose return, endorse, or not endorse.');
    if (mb_strlen($comment, 'UTF-8') > 4000 || (in_array($decision, ['return', 'decline'], true) && trim($comment) === '')) throw new DomainException('Add a review note of up to 4,000 characters before returning or declining a proposal.');
    $identity = teacher_research_identity($pdo, $user);
    $pdo->beginTransaction();
    try {
        $query = $pdo->prepare("SELECT id, teacher_id, school_id, school_name, status, version_number FROM teacher_research_proposals WHERE id = ? AND status = 'submitted' FOR UPDATE");
        $query->execute([$proposalId]);
        $proposal = $query->fetch(PDO::FETCH_ASSOC);
        if (!$proposal || !teacher_research_same_school($proposal, $identity)) throw new DomainException('That proposal is not waiting for review in your school.');
        $next = match ($decision) {
            'return' => 'returned',
            'endorse' => 'endorsed',
            default => 'declined',
        };
        $event = $decision === 'return' ? 'returned' : ($decision === 'endorse' ? 'endorsed' : 'declined');
        $update = $pdo->prepare('UPDATE teacher_research_proposals SET status = ?, review_comment = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ? AND status = \'submitted\'');
        $update->execute([$next, trim($comment) !== '' ? trim($comment) : null, (int)$user['id'], $proposalId]);
        teacher_research_log_event($pdo, $proposalId, (int)$user['id'], (int)$proposal['version_number'], $event, 'submitted', $next, trim($comment) !== '' ? trim($comment) : null);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function teacher_research_update_progress(PDO $pdo, array $user, int $proposalId, string $nextStatus, string $comment): void
{
    if (($user['role'] ?? '') !== 'teacher' || $proposalId < 1 || mb_strlen($comment, 'UTF-8') > 4000) throw new DomainException('The proposal progress update is invalid.');
    if (!in_array($nextStatus, ['in_progress', 'completed'], true)) throw new DomainException('Choose an available progress status.');
    $query = $pdo->prepare('SELECT status, version_number FROM teacher_research_proposals WHERE id = ? AND teacher_id = ? LIMIT 1');
    $query->execute([$proposalId, (int)$user['id']]);
    $proposal = $query->fetch(PDO::FETCH_ASSOC);
    if (!$proposal || ($nextStatus === 'in_progress' && $proposal['status'] !== 'endorsed') || ($nextStatus === 'completed' && $proposal['status'] !== 'in_progress')) throw new DomainException('Update progress only after school-head approval, in order: approved, in progress, completed.');
    $update = $pdo->prepare('UPDATE teacher_research_proposals SET status = ? WHERE id = ? AND teacher_id = ? AND status = ?');
    $update->execute([$nextStatus, $proposalId, (int)$user['id'], $proposal['status']]);
    $event = $nextStatus === 'in_progress' ? 'implementation_started' : 'completed';
    teacher_research_log_event($pdo, $proposalId, (int)$user['id'], (int)$proposal['version_number'], $event, (string)$proposal['status'], $nextStatus, trim($comment) !== '' ? trim($comment) : null);
}

function teacher_research_safe_upload(array $file): array
{
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new DomainException('The file is larger than this server accepts. Choose a file under 12 MB.');
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) throw new DomainException('Choose a supported file to upload.');
    $size = (int)($file['size'] ?? 0);
    if ($size < 1 || $size > 12 * 1024 * 1024) throw new DomainException('Choose a file smaller than 12 MB.');
    $original = basename(str_replace('\\', '/', (string)($file['name'] ?? 'document')));
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowed = [
        'application/pdf' => ['pdf'],
        'application/rtf' => ['rtf'],
        'text/rtf' => ['rtf'],
        'application/x-rtf' => ['rtf'],
        'application/msword' => ['doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.ms-excel' => ['xls'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'application/vnd.ms-powerpoint' => ['ppt'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file((string)$file['tmp_name']);
    if ($extension === 'rtf' && is_file((string)$file['tmp_name'])) {
        $header = file_get_contents((string)$file['tmp_name'], false, null, 0, 5);
        if ($header === '{\\rtf') $mime = 'application/rtf';
    }
    if (!isset($allowed[$mime]) || !in_array($extension, $allowed[$mime], true)) throw new DomainException('Upload a PDF, Word, RTF, Excel, PowerPoint, JPG, or PNG file.');
    return ['tmp_name' => (string)$file['tmp_name'], 'size' => $size, 'mime' => $mime, 'extension' => $extension, 'original' => mb_substr($original, 0, 255, 'UTF-8')];
}

/** @return list<array<string,mixed>> */
function teacher_research_normalize_files(array $upload): array
{
    if (!isset($upload['name']) || !is_array($upload['name'])) return [];
    $files = [];
    $count = count($upload['name']);
    for ($i = 0; $i < $count; $i++) {
        if ((int)($upload['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $files[] = [
            'name' => $upload['name'][$i] ?? '', 'type' => $upload['type'][$i] ?? '',
            'tmp_name' => $upload['tmp_name'][$i] ?? '', 'error' => $upload['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size' => $upload['size'][$i] ?? 0,
        ];
    }
    if (count($files) > 5) throw new DomainException('Attach up to five files at a time.');
    return $files;
}

function teacher_research_store_file(PDO $pdo, array $user, array $file, array $metadata): int
{
    $safe = teacher_research_safe_upload($file);
    $base = dirname(__DIR__) . '/private/research_documents';
    if (!is_dir($base) && !mkdir($base, 0750, true) && !is_dir($base)) throw new RuntimeException('The secure document folder could not be created.');
    $storageFilename = bin2hex(random_bytes(16)) . '.' . $safe['extension'];
    $absolute = $base . '/' . $storageFilename;
    if (!move_uploaded_file($safe['tmp_name'], $absolute)) throw new RuntimeException('The uploaded document could not be saved.');
    $ownsTransaction = !$pdo->inTransaction();
    try {
        if ($ownsTransaction) $pdo->beginTransaction();
        $insert = $pdo->prepare('INSERT INTO teacher_research_documents (owner_id, school_id, school_name, proposal_id, class_id, document_type, category, title, description, audience, original_filename, storage_filename, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([
            (int)$user['id'],
            trim((string)($metadata['school_id'] ?? '')) ?: null,
            trim((string)($metadata['school_name'] ?? '')) ?: null,
            !empty($metadata['proposal_id']) ? (int)$metadata['proposal_id'] : null,
            !empty($metadata['class_id']) ? (int)$metadata['class_id'] : null,
            (string)$metadata['document_type'],
            (string)$metadata['category'],
            mb_substr(trim((string)$metadata['title']), 0, 180, 'UTF-8'),
            trim((string)($metadata['description'] ?? '')) !== '' ? mb_substr(trim((string)$metadata['description']), 0, 1000, 'UTF-8') : null,
            (string)$metadata['audience'],
            $safe['original'],
            $storageFilename,
            $safe['mime'],
            $safe['size'],
        ]);
        $documentId = (int)$pdo->lastInsertId();
        $recipientIds = array_values(array_unique(array_filter(array_map('intval', (array)($metadata['recipient_learner_ids'] ?? [])), static fn(int $id): bool => $id > 0)));
        if ($recipientIds) {
            $recipientInsert = $pdo->prepare('INSERT INTO teacher_research_document_recipients (document_id, learner_user_id) VALUES (?, ?)');
            foreach ($recipientIds as $recipientId) $recipientInsert->execute([$documentId, $recipientId]);
        }
        if ($ownsTransaction) $pdo->commit();
        return $documentId;
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        @unlink($absolute);
        throw $e;
    }
}

function teacher_research_upload_proposal_files(PDO $pdo, array $user, int $proposalId, array $upload): int
{
    if (($user['role'] ?? '') !== 'teacher' || $proposalId < 1) throw new DomainException('Choose a proposal before attaching files.');
    $proposalCheck = $pdo->prepare("SELECT id FROM teacher_research_proposals WHERE id = ? AND teacher_id = ? AND status IN ('draft','returned') LIMIT 1");
    $proposalCheck->execute([$proposalId, (int)$user['id']]);
    if (!$proposalCheck->fetchColumn()) throw new DomainException('Attachments can only be added to a draft or returned proposal that you own.');
    $files = teacher_research_normalize_files($upload);
    if (!$files) throw new DomainException('Choose at least one proposal attachment.');
    // Validate the full batch before moving any file so one invalid upload does
    // not leave a partially attached set behind.
    foreach ($files as $file) teacher_research_safe_upload($file);
    $identity = teacher_research_identity($pdo, $user);
    $stored = 0;
    foreach ($files as $index => $file) {
        $title = pathinfo((string)$file['name'], PATHINFO_FILENAME);
        teacher_research_store_file($pdo, $user, $file, [
            'school_id' => $identity['school_id'], 'school_name' => $identity['school_name'],
            'proposal_id' => $proposalId, 'document_type' => 'proposal_attachment',
            'category' => 'Proposal attachment', 'title' => $title !== '' ? $title : 'Proposal attachment',
            'audience' => 'private',
        ]);
        $stored++;
    }
    return $stored;
}

function teacher_research_upload_school_document(PDO $pdo, array $user, array $post, array $file): void
{
    if (($user['role'] ?? '') !== 'teacher') throw new DomainException('Only a teacher can add a school document.');
    $title = trim(mb_substr((string)($post['title'] ?? ''), 0, 180, 'UTF-8'));
    $category = trim(mb_substr((string)($post['category'] ?? ''), 0, 80, 'UTF-8'));
    $description = trim((string)($post['description'] ?? ''));
    $audience = (string)($post['audience'] ?? 'private');
    $classId = max(0, (int)($post['class_id'] ?? 0));
    $recipientChoice = trim((string)($post['recipient'] ?? 'all'));
    $recipientLearnerIds = [];
    if ($title === '' || $category === '') throw new DomainException('Add a document name and category.');
    if (mb_strlen($description, 'UTF-8') > 1000) throw new DomainException('Keep the document note under 1,000 characters.');
    if (!in_array($audience, ['private', 'staff', 'class'], true)) throw new DomainException('Choose a valid audience for this document.');
    if ($audience === 'class') {
        $classCheck = $pdo->prepare('SELECT id FROM teacher_classes WHERE id = ? AND teacher_id = ? LIMIT 1');
        $classCheck->execute([$classId, (int)$user['id']]);
        if (!$classCheck->fetchColumn()) throw new DomainException('Choose one of your own classes before sharing a learner resource.');
        if ($recipientChoice !== 'all') {
            if (!preg_match('/\Alearner:(\d+)\z/', $recipientChoice, $matches)) throw new DomainException('Choose all learners or one learner from the selected class.');
            if (!teacher_research_document_recipients_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_research_document_recipients.sql to enable sharing with one learner.');
            $learnerId = (int)$matches[1];
            $learnerCheck = $pdo->prepare("SELECT u.id FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1 JOIN users u ON u.id = cl.learner_user_id AND u.role = 'learner' AND u.status = 'active' WHERE c.id = ? AND c.teacher_id = ? AND u.id = ? LIMIT 1");
            $learnerCheck->execute([$classId, (int)$user['id'], $learnerId]);
            if (!$learnerCheck->fetchColumn()) throw new DomainException('Choose an active learner enrolled in the selected class.');
            $recipientLearnerIds[] = $learnerId;
        }
    } else {
        if ($recipientChoice !== 'all') throw new DomainException('Learner recipients can only be selected for a class resource.');
        $classId = 0;
    }
    $identity = teacher_research_identity($pdo, $user);
    teacher_research_store_file($pdo, $user, $file, [
        'school_id' => $identity['school_id'], 'school_name' => $identity['school_name'],
        'class_id' => $classId, 'document_type' => 'school_document', 'category' => $category,
        'title' => $title, 'description' => $description, 'audience' => $audience,
        'recipient_learner_ids' => $recipientLearnerIds,
    ]);
}

function teacher_research_delete_document(PDO $pdo, array $user, int $documentId): void
{
    $query = $pdo->prepare('SELECT id, owner_id, storage_filename, proposal_id, document_type FROM teacher_research_documents WHERE id = ? LIMIT 1');
    $query->execute([$documentId]);
    $document = $query->fetch(PDO::FETCH_ASSOC);
    if (!$document || (int)$document['owner_id'] !== (int)$user['id'] || $document['document_type'] !== 'school_document') throw new DomainException('That document cannot be removed from your library.');
    $delete = $pdo->prepare('DELETE FROM teacher_research_documents WHERE id = ? AND owner_id = ? AND document_type = \'school_document\'');
    $delete->execute([$documentId, (int)$user['id']]);
    if ($delete->rowCount() !== 1) throw new DomainException('That document could not be removed. Refresh and try again.');
    $path = dirname(__DIR__) . '/private/research_documents/' . basename((string)$document['storage_filename']);
    if (is_file($path)) @unlink($path);
}

function teacher_research_delete_proposal(PDO $pdo, array $user, int $proposalId): void
{
    $query = $pdo->prepare("SELECT id, status FROM teacher_research_proposals WHERE id = ? AND teacher_id = ? LIMIT 1");
    $query->execute([$proposalId, (int)$user['id']]);
    $proposal = $query->fetch(PDO::FETCH_ASSOC);
    if (!$proposal || !in_array((string)$proposal['status'], ['draft', 'returned'], true)) throw new DomainException('Only a draft or returned proposal can be deleted.');
    $files = $pdo->prepare('SELECT storage_filename FROM teacher_research_documents WHERE proposal_id = ?');
    $files->execute([$proposalId]);
    $storedNames = $files->fetchAll(PDO::FETCH_COLUMN);
    $delete = $pdo->prepare('DELETE FROM teacher_research_proposals WHERE id = ? AND teacher_id = ?');
    $delete->execute([$proposalId, (int)$user['id']]);
    foreach ($storedNames as $storageName) {
        if (!preg_match('/\A[a-f0-9]{32}\.[a-z0-9]{2,5}\z/i', (string)$storageName)) continue;
        $path = dirname(__DIR__) . '/private/research_documents/' . $storageName;
        if (is_file($path)) @unlink($path);
    }
}

/** @return array{message:string,redirect:string} */
function teacher_research_handle_action(PDO $pdo, array $user, string $action, array $post, array $files): array
{
    if (!teacher_research_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_research_projects.sql, then database/migrate_teacher_research_template_ai.sql, to enable proposals and school documents.');
    if ($action === 'save_teacher_research_proposal') {
        $id = teacher_research_save_proposal($pdo, $user, $post);
        return ['message' => 'Proposal saved as a draft.', 'redirect' => tab_url('teacher_research_projects.php?proposal=' . $id)];
    }
    if ($action === 'submit_teacher_research_proposal') {
        $id = (int)($post['proposal_id'] ?? 0);
        teacher_research_submit_proposal($pdo, $user, $id);
        return ['message' => 'Proposal submitted to the subject coordinator for first review.', 'redirect' => tab_url('teacher_research_projects.php?proposal=' . $id)];
    }
    if ($action === 'attach_teacher_research_files') {
        $id = (int)($post['proposal_id'] ?? 0);
        $count = teacher_research_upload_proposal_files($pdo, $user, $id, $files['attachments'] ?? []);
        return ['message' => $count . ' proposal attachment' . ($count === 1 ? ' added.' : 's added.'), 'redirect' => tab_url('teacher_research_projects.php?proposal=' . $id)];
    }
    if ($action === 'delete_teacher_research_proposal') {
        $id = (int)($post['proposal_id'] ?? 0);
        if ((string)($post['confirm_delete'] ?? '') !== '1') throw new DomainException('Confirm proposal deletion before continuing.');
        teacher_research_delete_proposal($pdo, $user, $id);
        return ['message' => 'Draft proposal deleted.', 'redirect' => tab_url('teacher_research_projects.php?section=proposals')];
    }
    if ($action === 'update_teacher_research_progress') {
        $id = (int)($post['proposal_id'] ?? 0);
        $status = (string)($post['next_status'] ?? '');
        $comment = trim((string)($post['comment'] ?? ''));
        teacher_research_update_progress($pdo, $user, $id, $status, $comment);
        return ['message' => $status === 'completed' ? 'Proposal marked completed.' : 'Implementation progress started.', 'redirect' => tab_url('teacher_research_projects.php?proposal=' . $id)];
    }
    if ($action === 'upload_teacher_school_document') {
        teacher_research_upload_school_document($pdo, $user, $post, $files['school_document'] ?? []);
        return ['message' => 'Document added to your school library.', 'redirect' => tab_url('teacher_school_documents.php')];
    }
    if ($action === 'delete_teacher_school_document') {
        $id = (int)($post['document_id'] ?? 0);
        if ((string)($post['confirm_delete'] ?? '') !== '1') throw new DomainException('Confirm document removal before continuing.');
        teacher_research_delete_document($pdo, $user, $id);
        return ['message' => 'Document removed from your library.', 'redirect' => tab_url('teacher_school_documents.php')];
    }
    if ($action === 'review_teacher_research_proposal') {
        if (!teacher_research_review_workflow_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_research_review_workflow.sql before reviewing proposals.');
        $id = (int)($post['proposal_id'] ?? 0);
        teacher_research_review_proposal($pdo, $user, $id, (string)($post['decision'] ?? ''), trim((string)($post['comment'] ?? '')));
        $decision = (string)($post['decision'] ?? '');
        $message = $decision === 'endorse' ? 'Proposal approved by the school head.' : ($decision === 'return' ? 'Proposal returned to the teacher for revision.' : 'Proposal declined by the school head.');
        return ['message' => $message, 'redirect' => tab_url('school_head_research_proposals.php')];
    }
    throw new DomainException('Choose an available proposals or documents action.');
}

/** @return list<array<string,mixed>> */
function teacher_research_list_proposals(PDO $pdo, array $user): array
{
    if (($user['role'] ?? '') === 'teacher') {
        $query = $pdo->prepare('SELECT p.*, (SELECT COUNT(*) FROM teacher_research_documents d WHERE d.proposal_id = p.id) AS attachment_count FROM teacher_research_proposals p WHERE p.teacher_id = ? ORDER BY p.updated_at DESC, p.id DESC');
        $query->execute([(int)$user['id']]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }
    if (($user['role'] ?? '') === 'school_head') {
        $identity = teacher_research_identity($pdo, $user);
        $query = $pdo->prepare("SELECT p.*, u.full_name AS teacher_name, (SELECT COUNT(*) FROM teacher_research_documents d WHERE d.proposal_id = p.id) AS attachment_count FROM teacher_research_proposals p JOIN users u ON u.id = p.teacher_id WHERE p.status = 'submitted' ORDER BY p.submitted_at ASC, p.id ASC");
        $query->execute();
        return array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), static fn(array $row): bool => teacher_research_same_school($row, $identity)));
    }
    if (($user['role'] ?? '') === 'subject_coordinator') {
        $identity = teacher_research_identity($pdo, $user);
        $query = $pdo->prepare("SELECT p.*, u.full_name AS teacher_name, (SELECT COUNT(*) FROM teacher_research_documents d WHERE d.proposal_id = p.id) AS attachment_count FROM teacher_research_proposals p JOIN users u ON u.id = p.teacher_id WHERE p.status = 'coordinator_review' ORDER BY p.submitted_at ASC, p.id ASC");
        $query->execute();
        return array_values(array_filter($query->fetchAll(PDO::FETCH_ASSOC), static fn(array $row): bool => teacher_research_same_school($row, $identity)));
    }
    return [];
}

function teacher_research_get_proposal(PDO $pdo, array $user, int $proposalId): ?array
{
    if ($proposalId < 1) return null;
    $query = $pdo->prepare('SELECT p.*, u.full_name AS teacher_name, reviewer.role AS reviewer_role FROM teacher_research_proposals p JOIN users u ON u.id = p.teacher_id LEFT JOIN users reviewer ON reviewer.id = p.reviewed_by WHERE p.id = ? LIMIT 1');
    $query->execute([$proposalId]);
    $proposal = $query->fetch(PDO::FETCH_ASSOC);
    if (!$proposal) return null;
    $canView = ($user['role'] ?? '') === 'teacher' && (int)$proposal['teacher_id'] === (int)$user['id'];
    if (($user['role'] ?? '') === 'school_head') {
        $canView = $proposal['status'] === 'submitted'
            && teacher_research_same_school($proposal, teacher_research_identity($pdo, $user));
    }
    if (($user['role'] ?? '') === 'subject_coordinator') {
        $canView = $proposal['status'] === 'coordinator_review'
            && teacher_research_same_school($proposal, teacher_research_identity($pdo, $user));
    }
    if (!$canView) return null;
    $templateType = (string)($proposal['template_type'] ?? '');
    if (!in_array($templateType, ['basic_research', 'action_research', 'project_innovation'], true)) {
        $templateType = teacher_research_template_type($proposal);
        $proposal['template_type'] = $templateType;
    }
    $proposal['template_content'] = trim((string)($proposal['template_content_json'] ?? '')) !== ''
        ? teacher_research_decode_content((string)$proposal['template_content_json'], $templateType)
        : teacher_research_legacy_content_from_record($proposal, $templateType);
    $fileQuery = $pdo->prepare('SELECT id, title, original_filename, file_size, created_at FROM teacher_research_documents WHERE proposal_id = ? ORDER BY created_at ASC, id ASC');
    $fileQuery->execute([$proposalId]);
    $proposal['files'] = $fileQuery->fetchAll(PDO::FETCH_ASSOC);
    $eventQuery = $pdo->prepare('SELECT e.*, u.full_name AS actor_name, u.role AS actor_role FROM teacher_research_proposal_events e LEFT JOIN users u ON u.id = e.actor_id WHERE e.proposal_id = ? ORDER BY e.created_at DESC, e.id DESC');
    $eventQuery->execute([$proposalId]);
    $proposal['events'] = $eventQuery->fetchAll(PDO::FETCH_ASSOC);
    return $proposal;
}

/** @return list<array<string,mixed>> */
function teacher_research_list_documents(PDO $pdo, array $user): array
{
    $identity = teacher_research_identity($pdo, $user);
    $role = (string)($user['role'] ?? '');
    $query = $pdo->prepare("SELECT d.*, u.full_name AS owner_name, c.class_name, c.grade_level, c.section_name FROM teacher_research_documents d JOIN users u ON u.id = d.owner_id LEFT JOIN teacher_classes c ON c.id = d.class_id WHERE d.document_type = 'school_document' ORDER BY d.created_at DESC, d.id DESC");
    $query->execute();
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    return array_values(array_filter($rows, static function (array $row) use ($role, $user, $identity): bool {
        if ($role === 'teacher') {
            if ((int)$row['owner_id'] === (int)$user['id']) return true;
            return $row['audience'] === 'staff' && teacher_research_same_school($row, $identity);
        }
        return in_array($role, ['school_head', 'subject_coordinator'], true) && $row['audience'] === 'staff' && teacher_research_same_school($row, $identity);
    }));
}

/** @return list<array<string,mixed>> */
function teacher_research_learner_documents(PDO $pdo, int $learnerId): array
{
    $recipientFilter = teacher_research_document_recipients_ready($pdo)
        ? ' AND (NOT EXISTS (SELECT 1 FROM teacher_research_document_recipients dr WHERE dr.document_id = d.id) OR EXISTS (SELECT 1 FROM teacher_research_document_recipients dr WHERE dr.document_id = d.id AND dr.learner_user_id = cl.learner_user_id))'
        : '';
    $query = $pdo->prepare("SELECT d.id, d.category, d.title, d.description, d.original_filename, d.mime_type, d.file_size, d.created_at, c.class_name, c.grade_level, c.section_name, u.full_name AS teacher_name FROM teacher_research_documents d JOIN teacher_classes c ON c.id = d.class_id JOIN teacher_class_learners cl ON cl.class_id = c.id JOIN users u ON u.id = d.owner_id WHERE d.document_type = 'school_document' AND d.audience = 'class' AND cl.learner_user_id = ? AND cl.is_active = 1 AND u.status = 'active' AND u.role = 'teacher'{$recipientFilter} ORDER BY d.created_at DESC, d.id DESC");
    $query->execute([$learnerId]);
    return $query->fetchAll(PDO::FETCH_ASSOC);
}

function teacher_research_can_download(PDO $pdo, array $user, array $document): bool
{
    $role = (string)($user['role'] ?? '');
    if ((int)$document['owner_id'] === (int)$user['id']) return true;
    if ($document['document_type'] === 'proposal_attachment') {
        if (!in_array($role, ['school_head', 'subject_coordinator'], true) || empty($document['proposal_id'])) return false;
        $expectedStatus = $role === 'school_head' ? 'submitted' : 'coordinator_review';
        $proposalCheck = $pdo->prepare('SELECT school_id, school_name FROM teacher_research_proposals WHERE id = ? AND status = ? LIMIT 1');
        $proposalCheck->execute([(int)$document['proposal_id'], $expectedStatus]);
        $proposal = $proposalCheck->fetch(PDO::FETCH_ASSOC);
        return $proposal !== false && teacher_research_same_school($proposal, teacher_research_identity($pdo, $user));
    }
    if ($document['audience'] === 'staff' && in_array($role, ['teacher', 'school_head', 'subject_coordinator'], true)) return teacher_research_same_school($document, teacher_research_identity($pdo, $user));
    if ($document['audience'] === 'class' && $role === 'learner' && !empty($document['class_id'])) {
        $membership = $pdo->prepare("SELECT 1 FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id AND u.role = 'learner' AND u.status = 'active' WHERE cl.class_id = ? AND cl.learner_user_id = ? AND cl.is_active = 1 LIMIT 1");
        $membership->execute([(int)$document['class_id'], (int)$user['id']]);
        if (!$membership->fetchColumn()) return false;
        if (!teacher_research_document_recipients_ready($pdo)) return true;
        $hasSpecificRecipients = $pdo->prepare('SELECT 1 FROM teacher_research_document_recipients WHERE document_id = ? LIMIT 1');
        $hasSpecificRecipients->execute([(int)$document['id']]);
        if (!$hasSpecificRecipients->fetchColumn()) return true;
        $recipient = $pdo->prepare('SELECT 1 FROM teacher_research_document_recipients WHERE document_id = ? AND learner_user_id = ? LIMIT 1');
        $recipient->execute([(int)$document['id'], (int)$user['id']]);
        return (bool)$recipient->fetchColumn();
    }
    return false;
}

function teacher_research_stream_document(PDO $pdo, array $user, int $documentId): never
{
    if (!teacher_research_schema_ready($pdo) || $documentId < 1) {
        http_response_code(404);
        exit('Document not found.');
    }
    $query = $pdo->prepare('SELECT * FROM teacher_research_documents WHERE id = ? LIMIT 1');
    $query->execute([$documentId]);
    $document = $query->fetch(PDO::FETCH_ASSOC);
    if (!$document || !teacher_research_can_download($pdo, $user, $document)) {
        http_response_code(404);
        exit('Document not found.');
    }
    $storageFilename = (string)$document['storage_filename'];
    if (!preg_match('/\A[a-f0-9]{32}\.(?:pdf|rtf|docx?|xlsx?|pptx?|jpe?g|png)\z/i', $storageFilename)) {
        http_response_code(404);
        exit('Document not found.');
    }
    $path = dirname(__DIR__) . '/private/research_documents/' . $storageFilename;
    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit('Document file is unavailable.');
    }
    if (($user['role'] ?? '') === 'learner') {
        require_once __DIR__ . '/learner_streaks.php';
        try {
            learner_streak_record_activity($pdo, (int)$user['id']);
        } catch (Throwable $error) {
            error_log('Learner shared resource streak activity could not be recorded: ' . $error->getMessage());
        }
    }
    $downloadName = str_replace(["\r", "\n", '"'], ['', '', "'"], (string)$document['original_filename']);
    header('Content-Type: ' . (string)$document['mime_type']);
    header('Content-Length: ' . (string)filesize($path));
    header('Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    readfile($path);
    exit;
}
