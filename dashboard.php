<?php
require_once __DIR__ . '/includes/app.php';
require_once __DIR__ . '/includes/sf1_import.php';
require_once __DIR__ . '/includes/curriculum.php';
require_once __DIR__ . '/includes/teacher_attendance.php';
require_once __DIR__ . '/includes/teacher_attendance_sf2.php';
require_once __DIR__ . '/includes/school_head_sf4.php';
require_once __DIR__ . '/includes/school_head_staff_accounts.php';
require_once __DIR__ . '/includes/teacher_sf1_classes.php';
require_once __DIR__ . '/includes/teacher_subject_setup.php';
require_once __DIR__ . '/includes/teacher_subject_directory.php';
require_once __DIR__ . '/includes/teacher_class_record.php';
require_once __DIR__ . '/includes/teacher_program.php';
require_once __DIR__ . '/includes/learner_subjects_data.php';
require_once __DIR__ . '/includes/teacher_assessment_options.php';
require_once __DIR__ . '/includes/teacher_assessment_builder.php';
require_once __DIR__ . '/includes/learner_assessment_delivery.php';
require_once __DIR__ . '/includes/teacher_approved_lesson_tools.php';
require_once __DIR__ . '/includes/teacher_classroom_tasks.php';
require_once __DIR__ . '/includes/learner_streaks.php';
require_once __DIR__ . '/includes/teacher_work_resources.php';
require_once __DIR__ . '/includes/teacher_school_work_documents.php';
require_once __DIR__ . '/includes/ilaw_lesson_plans.php';
require_once __DIR__ . '/includes/teacher_topic_progress.php';
require_once __DIR__ . '/includes/profile_photo.php';
require_once __DIR__ . '/includes/staff_announcements.php';
require_once __DIR__ . '/includes/teacher_announcements.php';
require_once __DIR__ . '/includes/qr_attendance.php';
$user = require_login();
if (($user['role'] ?? '') === 'gate_guard') redirect('guard_dashboard.php');
if (!in_array($user['role'], ['learner', 'teacher', 'school_head', 'subject_coordinator'], true)) {
    logout_current_tab();
    redirect('login.php');
}
$pdo = db();
$role = $user['role'];
$activeTeacherTool = defined('ISCHOOL_TEACHER_TOOL_PAGE') ? (string)constant('ISCHOOL_TEACHER_TOOL_PAGE') : '';
$teacherDashboardOverviewFastPath = $role === 'teacher'
    && $activeTeacherTool === ''
    && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET';
$teacherDashboardLoadScorebookSetup = $role === 'teacher'
    && (in_array($activeTeacherTool, ['subject-scorebook', 'subjects'], true)
        || ($activeTeacherTool === '' && !$teacherDashboardOverviewFastPath));
$teacherDashboardLoadScorebookRecords = $role === 'teacher'
    && (in_array($activeTeacherTool, ['subject-scorebook'], true)
        || ($activeTeacherTool === '' && !$teacherDashboardOverviewFastPath));
$teacherDashboardLoadAssessmentData = $role === 'teacher'
    && (in_array($activeTeacherTool, ['subject-scorebook', 'classroom-tasks', 'tos', 'tos-analysis'], true)
        || ($activeTeacherTool === '' && !$teacherDashboardOverviewFastPath));
$teacherDashboardLoadAssessmentOptions = $teacherDashboardLoadAssessmentData
    || ($role === 'teacher' && $activeTeacherTool === 'subjects');
$teacherDashboardLoadLessonPlans = $role === 'teacher'
    && (in_array($activeTeacherTool, ['lesson-plans', 'classroom-tasks', 'tos', 'tos-analysis', 'topic-progress'], true)
        || ($activeTeacherTool === '' && !$teacherDashboardOverviewFastPath));
$schoolHeadSchoolId = '';
if ($role === 'school_head') {
    $schoolHeadSchoolQuery = $pdo->prepare("SELECT school_id FROM users WHERE id = ? AND role = 'school_head' AND status = 'active' LIMIT 1");
    $schoolHeadSchoolQuery->execute([(int)$user['id']]);
    $schoolHeadSchoolValue = $schoolHeadSchoolQuery->fetchColumn();
    $schoolHeadSchoolId = $schoolHeadSchoolValue === false || $schoolHeadSchoolValue === null ? '' : trim((string)$schoolHeadSchoolValue);
}
$learnerOnlineAssessments = $role === 'learner' ? learner_assessment_list($pdo, (int)$user['id']) : [];
$qrAttendanceSchemaReady = $role !== 'teacher'
    ? qr_attendance_schema_ready($pdo)
    : (in_array($activeTeacherTool, ['attendance', 'qr-scanner'], true) && qr_attendance_schema_ready($pdo));
$qrAttendanceVisitsReady = $qrAttendanceSchemaReady && qr_attendance_visit_schema_ready($pdo);
if ($role === 'subject_coordinator') redirect('subject_coordinator_dashboard.php');
$teacherAssessmentOptionsReady = $teacherDashboardLoadAssessmentOptions && teacher_assessment_options_table_ready($pdo);
$teacherAssessmentBuilderSchemaReady = $role === 'teacher'
    && in_array($activeTeacherTool, ['classroom-tasks', 'tos'], true)
    && teacher_assessment_builder_schema_ready($pdo);
$teacherAssessmentStatusSchemaReady = ($teacherDashboardLoadAssessmentData || $teacherDashboardOverviewFastPath)
    && teacher_assessment_status_schema_ready($pdo);
$teacherAssessmentTypeOptions = [];
$teacherAssessmentPhaseOptions = [];
$teacherAssessmentTypeOptionHistory = [];
$teacherAssessmentPhaseOptionHistory = [];
if ($teacherDashboardLoadAssessmentOptions) {
    if ($teacherAssessmentOptionsReady) teacher_assessment_options_seed($pdo, (int)$user['id']);
    foreach (teacher_assessment_option_defaults() as $group => $defaults) {
        $fallbackOptions = array_map(static fn($option) => ['option_value' => $option[0], 'option_label' => $option[1], 'sort_order' => $option[2], 'is_active' => 1], $defaults);
        $activeOptions = $teacherAssessmentOptionsReady ? teacher_assessment_options_list($pdo, (int)$user['id'], $group) : $fallbackOptions;
        $allOptions = $teacherAssessmentOptionsReady ? teacher_assessment_options_list($pdo, (int)$user['id'], $group, false) : $fallbackOptions;
        if ($group === 'type') {
            $teacherAssessmentTypeOptions = $activeOptions;
            $teacherAssessmentTypeOptionHistory = $allOptions;
        } else {
            $teacherAssessmentPhaseOptions = $activeOptions;
            $teacherAssessmentPhaseOptionHistory = $allOptions;
        }
    }
}
$teacherScoreQuarterSchemaReady = false;
$teacherClassRecordSchemaReady = false;
$assessmentPassingScoreSchemaReady = false;
$assessmentPhaseSchemaReady = false;
if ($teacherDashboardLoadScorebookSetup || ($role === 'teacher' && in_array($activeTeacherTool, ['classroom-tasks', 'tos'], true))) {
    if ($teacherDashboardLoadScorebookSetup || in_array($activeTeacherTool, ['classroom-tasks', 'tos'], true)) {
        $teacherClassRecordSchemaReady = teacher_class_record_schema_ready($pdo);
    }
    if ($teacherDashboardLoadScorebookSetup) {
        $quarterSchemaQuery = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
        $quarterSchemaQuery->execute(['teacher_score_items', 'quarter_number']);
        $teacherScoreQuarterSchemaReady = (bool)$quarterSchemaQuery->fetchColumn();
        $quarterSchemaQuery->closeCursor();
    }
    if (in_array($activeTeacherTool, ['classroom-tasks', 'tos'], true)) {
        $assessmentSchemaQuery = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
        $assessmentSchemaQuery->execute(['assessments', 'passing_score']);
        $assessmentPassingScoreSchemaReady = (bool)$assessmentSchemaQuery->fetchColumn();
        $assessmentSchemaQuery->closeCursor();
        $assessmentPhaseSchemaReady = teacher_assessment_phase_schema_ready($pdo);
    }
}
$teacherSubjectSetupReady = $teacherDashboardLoadScorebookSetup && teacher_subject_setup_ready($pdo);
$teacherSubjectSectionOptions = $teacherDashboardLoadScorebookSetup
    ? teacher_subject_section_options($pdo, (int)$user['id'], $teacherSubjectSetupReady)
    : [];
$teacherSubjectDirectoryReady = false;
$teacherSubjectDirectoryData = ['classes' => [], 'subjects_by_class' => [], 'class_assignments_by_subject' => []];
$teacherScorebookSubjects = [];
$teacherSubjectSections = [];
$teacherAssessmentSectionsReady = $teacherDashboardLoadScorebookSetup
    && $teacherSubjectSetupReady
    && teacher_assessment_sections_ready($pdo);
$teacherAssessmentTypeSections = [];
$greetingHour = (int) teacher_attendance_now()->format('G');
$timeGreeting = $greetingHour >= 5 && $greetingHour < 12
    ? 'Good morning'
    : ($greetingHour >= 12 && $greetingHour < 18 ? 'Good afternoon' : 'Good evening');
$curriculumCatalog = $role === 'teacher' && in_array($activeTeacherTool, ['lesson-plans', 'topic-progress', 'tos', 'tos-analysis'], true)
    ? matatag_kinder_curriculum_catalog($pdo)
    : ['ready' => false, 'guide' => null, 'themes' => []];
$curriculumSchemaReady = (bool)$curriculumCatalog['ready'];
$curriculumGuide = $curriculumCatalog['guide'];
$curriculumThemes = $curriculumCatalog['themes'];
$teacherToolPages = [
    'sf1-import' => ['file' => 'teacher_sf1_import.php', 'title' => 'Class roster', 'description' => 'Manage your class roster, import SF1 learner lists, and update active learner records.'],
    'lesson-plans' => ['file' => 'teacher_lessons.php', 'title' => 'Lesson plans', 'description' => 'Generate lesson plans in five formats and save editable blank templates as drafts.'],
    'topic-progress' => ['file' => 'teacher_topic_progress.php', 'title' => 'Topic progress', 'description' => 'Mark lesson plan topics as discussed and track your coverage.'],
    'tos' => ['file' => 'teacher_tos.php', 'title' => 'Table of Specifications', 'description' => 'Build end-of-term assessment blueprints linked to approved lesson plans.'],
    'tos-analysis' => ['file' => 'teacher_tos_analysis.php', 'title' => 'Test Item Analysis', 'description' => 'Analyze end-of-term results by item and learning competency.'],
    'subjects' => ['file' => 'teacher_subjects.php', 'title' => 'Subject setup', 'description' => 'Set up learning areas and assessment types for your classes.'],
    'teacher-program' => ['file' => 'teacher_program.php', 'title' => 'Teacher’s Program', 'description' => 'Build your weekly subject load and submit it to the school head for review.'],
    'subject-scorebook' => ['file' => 'teacher_subject_scorebook.php', 'title' => 'Class Record', 'description' => 'Enter class assessment scores, review component totals, and manage term-based records in one place.'],
    'learner-records' => ['file' => 'teacher_learner_records.php', 'title' => 'Learner Records', 'description' => 'Prepare internal SF9 progress report and SF10 permanent-record working copies from saved grades.'],
    'attendance' => ['file' => 'teacher_attendance.php', 'title' => 'Attendance', 'description' => 'Review and finalize attendance for your scheduled class sessions.'],
    'classroom-tasks' => ['file' => 'teacher_assignments.php', 'title' => 'Assignments & Projects', 'description' => 'Assign classroom work to your learners, review submissions, and return feedback.'],
    'research-projects' => ['file' => 'teacher_research_projects.php', 'title' => 'Research & Projects', 'description' => 'Develop research and innovation proposals with Project COMPASS.'],
    'school-documents' => ['file' => 'teacher_school_documents.php', 'title' => 'Learning Resources', 'description' => 'Share lesson files and learning materials directly with learners in your classes.'],
    'school-work-documents' => ['file' => 'teacher_school_work_documents.php', 'title' => 'Document Submissions', 'description' => 'Prepare school documents and send them to your subject coordinator or school head.'],
];
require_once __DIR__ . '/includes/school_head_navigation.php';
$activeSchoolHeadPage = defined('ISCHOOL_SCHOOL_HEAD_PAGE') ? (string)constant('ISCHOOL_SCHOOL_HEAD_PAGE') : 'overview';
$schoolHeadDashboardPages = ['overview' => ['file' => 'dashboard.php', 'title' => 'School Head Dashboard', 'eyebrow' => 'OVERVIEW', 'description' => 'Review school finances and teacher account activity.']] + $schoolHeadPages;
if ($role === 'school_head' && !isset($schoolHeadDashboardPages[$activeSchoolHeadPage])) {
    http_response_code(404);
    exit('School Head page not found.');
}
if ($activeSchoolHeadPage !== 'overview' && $role !== 'school_head') {
    http_response_code(403);
    exit('This page is only available to school head accounts.');
}
$isTeacherTosQuestionsView = $activeTeacherTool === 'tos'
    && (int)($_GET['tos_id'] ?? 0) > 0
    && (string)($_GET['view'] ?? '') === 'questions';
$teacherRosterPage = $activeTeacherTool === 'sf1-import' && (string)($_GET['roster_page'] ?? '') === 'students' ? 'students' : 'import';
if ($activeTeacherTool !== '' && !isset($teacherToolPages[$activeTeacherTool])) {
    http_response_code(404);
    exit('Teacher page not found.');
}
if ($activeTeacherTool !== '' && $role !== 'teacher') redirect('dashboard.php');
$isAssessmentWorkspace = $activeTeacherTool === 'classroom-tasks' && (string)($_GET['section'] ?? '') === 'assessment';
$isLegacyAssessmentWorkspace = $activeTeacherTool === 'tos' && (string)($_GET['section'] ?? '') === 'assessment';
if ($isLegacyAssessmentWorkspace && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $assessmentParams = ['section' => 'assessment'];
    foreach (['assessment_id', 'tos_id', 'manage_options'] as $assessmentParam) {
        if (isset($_GET[$assessmentParam]) && (is_scalar($_GET[$assessmentParam]) || $_GET[$assessmentParam] === null)) $assessmentParams[$assessmentParam] = (string)$_GET[$assessmentParam];
    }
    redirect(tab_url('teacher_assignments.php?' . http_build_query($assessmentParams)));
}
$activeTeacherToolTitle = $activeTeacherTool !== '' ? $teacherToolPages[$activeTeacherTool]['title'] : '';
$activeTeacherToolDescription = $activeTeacherTool !== '' ? $teacherToolPages[$activeTeacherTool]['description'] : '';
$activeTeacherToolEyebrow = 'CLASSROOM TOOLS';
if ($isAssessmentWorkspace || $isLegacyAssessmentWorkspace) {
    $activeTeacherToolTitle = 'Assignments & Projects';
    $activeTeacherToolDescription = 'Create, edit, and publish assessments for your learners.';
    $activeTeacherToolEyebrow = 'ASSESSMENT BUILDER';
}
if ($activeTeacherTool === 'research-projects') $activeTeacherToolEyebrow = 'SCHOOL WORK';
if ($activeTeacherTool === 'school-work-documents') $activeTeacherToolEyebrow = 'SCHOOL WORK';
$sf1ClassesSchemaReady = $role === 'teacher' && $activeTeacherTool === 'sf1-import' && teacher_sf1_classes_schema_ready($pdo);
$sf1SchoolProfile = ['school_id' => '', 'school_name' => '', 'district' => '', 'division' => '', 'region' => ''];
if ($sf1ClassesSchemaReady) {
    try { $sf1SchoolProfile = teacher_sf1_school_profile($pdo, (int)$user['id']); }
    catch (Throwable) { $sf1ClassesSchemaReady = false; }
}
$teacherSchoolIdentity = $role === 'teacher' && trim((string)($sf1SchoolProfile['school_name'] ?? '')) !== '' ? $sf1SchoolProfile : null;
$ilawLessonPlanSchemaReady = false;
$ilawDraftSchemaReady = false;
$ilawWorkflowSchemaReady = false;
$ilawInitialPlan = null;
$ilawViewOnly = false;
$ilawFocusEditMode = $activeTeacherTool === 'lesson-plans' && (string)($_GET['focus_edit'] ?? '') === '1';
$ilawInitialDraft = null;
$ilawDraftReferenceFilename = '';
if ($role === 'teacher' && $activeTeacherTool === 'lesson-plans') $ilawWorkflowSchemaReady = ilaw_lesson_workflow_ready($pdo);
if ($role === 'teacher' && $activeTeacherTool === 'lesson-plans') {
    $ilawColumnCheck = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    $ilawColumnCheck->execute(['lesson_plans', 'ilaw_content']);
    $ilawLessonPlanSchemaReady = (bool)$ilawColumnCheck->fetchColumn();
    $ilawColumnCheck->closeCursor();
    $ilawDraftTableCheck = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
    $ilawDraftTableCheck->execute(['teacher_ilaw_drafts']);
    $ilawDraftSchemaReady = (bool)$ilawDraftTableCheck->fetchColumn();
    $ilawDraftTableCheck->closeCursor();
    if ($ilawDraftSchemaReady) {
        $ilawDraftQuery = $pdo->prepare('SELECT draft_content, reference_filename FROM teacher_ilaw_drafts WHERE teacher_id = ? LIMIT 1');
        $ilawDraftQuery->execute([(int)$user['id']]);
        $ilawDraftRow = $ilawDraftQuery->fetch();
        if ($ilawDraftRow && is_string($ilawDraftRow['draft_content'] ?? null)) {
            try {
                $ilawInitialDraft = ilaw_lesson_plan_draft_payload($ilawDraftRow['draft_content']);
                $ilawDraftReferenceFilename = (string)($ilawDraftRow['reference_filename'] ?? '');
            } catch (Throwable) {
                $ilawInitialDraft = null;
            }
        }
    }
    $ilawViewOnlyRequested = isset($_GET['view_ilaw']);
    $openIlawPlanId = (int)($_GET['view_ilaw'] ?? $_GET['open_ilaw'] ?? 0);
    $ilawGeneratorMode = $activeTeacherTool === 'lesson-plans'
        && ($ilawViewOnlyRequested || isset($_GET['open_ilaw']) || (string)($_GET['create'] ?? '') === '1' || $ilawFocusEditMode);
    if ($ilawLessonPlanSchemaReady && $openIlawPlanId > 0) {
        $openIlawPlanQuery = $pdo->prepare('SELECT id, title, subject, grade_level, topic, lesson_date, created_at, ilaw_content, ' . ($ilawWorkflowSchemaReady ? 'workflow_status' : "'draft' AS workflow_status") . ' FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1');
        $openIlawPlanQuery->execute([$openIlawPlanId, $user['id']]);
        $openIlawPlanRow = $openIlawPlanQuery->fetch();
        if ($openIlawPlanRow && is_string($openIlawPlanRow['ilaw_content'] ?? null)) {
            $decodedIlawPlan = json_decode($openIlawPlanRow['ilaw_content'], true);
            if (is_array($decodedIlawPlan) && is_array($decodedIlawPlan['meta'] ?? null) && is_array($decodedIlawPlan['sessions'] ?? null)) {
                $subjectIdQuery = $pdo->prepare('SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_name = ? LIMIT 1');
                $subjectIdQuery->execute([$user['id'], $openIlawPlanRow['subject']]);
                $decodedIlawPlan['meta']['lessonId'] = (int)$openIlawPlanRow['id'];
                $decodedIlawPlan['meta']['lessonTitle'] = (string)$openIlawPlanRow['title'];
                $decodedIlawPlan['meta']['subject'] = (string)$openIlawPlanRow['subject'];
                $decodedIlawPlan['meta']['subjectId'] = (int)($subjectIdQuery->fetchColumn() ?: 0);
                $decodedIlawPlan['meta']['gradeLevel'] = (string)$openIlawPlanRow['grade_level'];
                $decodedIlawPlan['meta']['topic'] = (string)$openIlawPlanRow['topic'];
                $decodedIlawPlan['meta']['lessonDate'] = (string)$openIlawPlanRow['lesson_date'];
                $decodedIlawPlan['meta']['workflowStatus'] = (string)$openIlawPlanRow['workflow_status'];
                if ($ilawWorkflowSchemaReady) {
                    $decodedIlawPlan['meta']['approvalRecord'] = ilaw_lesson_approval_record($pdo, (int)$openIlawPlanRow['id'], (string)$openIlawPlanRow['workflow_status'], (string)$user['full_name'], (string)$openIlawPlanRow['created_at']);
                    $feedbackQuery = $pdo->prepare("SELECT action, comment FROM lesson_plan_reviews WHERE lesson_plan_id = ? AND comment IS NOT NULL AND comment <> '' ORDER BY id DESC LIMIT 1");
                    $feedbackQuery->execute([$openIlawPlanId]);
                    $latestFeedback = $feedbackQuery->fetch();
                    if ($latestFeedback) {
                        $decodedIlawPlan['meta']['workflowAction'] = (string)$latestFeedback['action'];
                        $decodedIlawPlan['meta']['workflowFeedback'] = (string)$latestFeedback['comment'];
                    }
                }
                $ilawInitialPlan = $decodedIlawPlan;
                $ilawViewOnly = $ilawViewOnlyRequested;
            }
        }
    }
}
$dashboardRoute = $activeTeacherTool !== ''
    ? $teacherToolPages[$activeTeacherTool]['file']
    : ($role === 'school_head' ? $schoolHeadDashboardPages[$activeSchoolHeadPage]['file'] : 'dashboard.php');
$accessCheck = $pdo->prepare('SELECT role, status, profile_photo, gender FROM users WHERE id = ?');
$accessCheck->execute([$user['id']]);
$accessState = $accessCheck->fetch();
if (!$accessState || $accessState['status'] !== 'active' || $accessState['role'] !== $role) {
    logout_current_tab();
    redirect('login.php');
}
if (in_array($role, ['learner', 'teacher', 'school_head'], true)) {
    $user['profile_photo'] = $accessState['profile_photo'] ?? null;
    if ($role === 'learner') $user['gender'] = $accessState['gender'] ?? null;
    set_current_user($user);
}
$tabId = current_tab_id();
foreach ($_SESSION['_tab_sf1_previews'][$tabId] ?? [] as $oldToken => $previewEntry) {
    if (!is_array($previewEntry) || time() - (int)($previewEntry['created_at'] ?? 0) > 1800) unset($_SESSION['_tab_sf1_previews'][$tabId][$oldToken]);
}
foreach ($_SESSION['_tab_sf1_credentials'][$tabId] ?? [] as $oldToken => $credentialEntry) {
    if (!is_array($credentialEntry) || time() - (int)($credentialEntry['created_at'] ?? 0) > 1800) unset($_SESSION['_tab_sf1_credentials'][$tabId][$oldToken]);
}
if (isset($_GET['download_sf1_credentials'])) {
    $token = (string)$_GET['download_sf1_credentials'];
    $credentialEntry = preg_match('/\A[a-f0-9]{32}\z/i', $token) ? ($_SESSION['_tab_sf1_credentials'][$tabId][$token] ?? null) : null;
    if ($role !== 'teacher' || !is_array($credentialEntry) || (int)($credentialEntry['teacher_id'] ?? 0) !== (int)$user['id'] || time() - (int)($credentialEntry['created_at'] ?? 0) > 1800) {
        if (is_array($credentialEntry)) unset($_SESSION['_tab_sf1_credentials'][$tabId][$token]);
        http_response_code(404);
        exit('This credential download is no longer available.');
    }
    unset($_SESSION['_tab_sf1_credentials'][$tabId][$token]);
    if (empty($_SESSION['_tab_sf1_credentials'][$tabId])) unset($_SESSION['_tab_sf1_credentials'][$tabId]);
    $csv = sf1_credentials_csv($credentialEntry['credentials']);
    session_write_close();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="sf1-learner-initial-passwords-' . date('Ymd') . '.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo $csv;
    exit;
}
$message = '';
$error = '';
$successFlashKey = 'notice';
$redirectTarget = $role === 'school_head' ? tab_url($dashboardRoute) : $dashboardRoute;
$teacherStudentFormValues = [];
$teacherStudentOpenId = (int)($_GET['student'] ?? 0);
$isIlawSaveJsonRequest = ($_SERVER['REQUEST_METHOD'] === 'POST')
    && in_array((string)($_POST['action'] ?? ''), ['save_ilaw_lesson', 'save_lesson_template_draft'], true)
    && str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');
$isTeacherTosAutosaveRequest = ($_SERVER['REQUEST_METHOD'] === 'POST') && (string)($_POST['action'] ?? '') === 'autosave_teacher_term_tos';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf($isTeacherTosAutosaveRequest);
    try {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'upload_profile_photo' && in_array($role, ['learner', 'teacher', 'school_head'], true)) {
            $message = save_profile_photo($pdo, $user);
        } elseif ($role === 'teacher') {
            if (in_array($action, ['issue_learner_qr', 'reissue_learner_qr'], true)) {
                if ($activeTeacherTool !== 'sf1-import' || $teacherRosterPage !== 'students') throw new DomainException('Open Learner accounts from the class roster to issue or reissue a learner QR card.');
                qr_attendance_require_schema($pdo);
                $learnerId = (int)($_POST['learner_user_id'] ?? 0);
                $pdo->beginTransaction();
                try {
                $learnerCheck = $pdo->prepare("SELECT u.id, u.full_name, u.school_id AS learner_school_id, lp.grade_level, lp.section_name, lp.learner_reference, EXISTS (SELECT 1 FROM teacher_class_learners cl JOIN teacher_classes c ON c.id = cl.class_id WHERE cl.learner_user_id = u.id AND cl.is_active = 1 AND c.teacher_id = ?) AS teacher_roster_member, EXISTS (SELECT 1 FROM learner_qr_credentials q WHERE q.learner_user_id = u.id AND q.revoked_at IS NULL) AS has_active_qr FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.role = 'learner' AND u.status = 'active' LIMIT 1 FOR UPDATE");
                $learnerCheck->execute([(int)$user['id'], $learnerId]);
                $learnerForQr = $learnerCheck->fetch();
                if (!$learnerForQr || (int)$learnerForQr['teacher_roster_member'] !== 1) throw new DomainException('Choose an active learner connected to one of your class rosters.');
                $teacherSchoolQuery = $pdo->prepare("SELECT school_id, school_name FROM users WHERE id = ? AND role = 'teacher' AND status = 'active'");
                $teacherSchoolQuery->execute([(int)$user['id']]);
                $teacherSchool = $teacherSchoolQuery->fetch() ?: [];
                $teacherSchoolId = trim((string)($teacherSchool['school_id'] ?? '')) ?: trim((string)($sf1SchoolProfile['school_id'] ?? ''));
                $teacherSchoolName = trim((string)($teacherSchool['school_name'] ?? '')) ?: trim((string)($sf1SchoolProfile['school_name'] ?? ''));
                if ($teacherSchoolId === '') throw new DomainException('Set your School ID in the school profile before issuing QR learner cards.');
                if ($teacherSchoolId !== '' && !empty($learnerForQr['learner_school_id']) && (string)$learnerForQr['learner_school_id'] !== $teacherSchoolId) throw new DomainException('That learner belongs to another school.');
                if (empty($learnerForQr['learner_school_id'])) {
                    $backfillLearnerSchool = $pdo->prepare("UPDATE users SET school_id = ?, school_name = ? WHERE id = ? AND role = 'learner' AND (school_id IS NULL OR school_id = '')");
                    $backfillLearnerSchool->execute([$teacherSchoolId, $teacherSchoolName !== '' ? $teacherSchoolName : null, $learnerId]);
                }
                if ($action === 'issue_learner_qr' && (int)$learnerForQr['has_active_qr'] === 1) throw new DomainException('This learner already has an active QR card. Choose Reissue only if the previous card was lost or damaged.');
                $issuedQr = qr_attendance_issue_credential($pdo, $learnerId, (int)$user['id']);
                $pdo->commit();
                } catch (Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
                unset($_SESSION['_tab_sf1_credentials'][$tabId]);
                $credentialToken = bin2hex(random_bytes(16));
                $_SESSION['_tab_sf1_credentials'][$tabId][$credentialToken] = ['teacher_id' => (int)$user['id'], 'created_at' => time(), 'credentials' => [], 'qr_cards' => [['full_name' => $learnerForQr['full_name'], 'grade_level' => $learnerForQr['grade_level'], 'section' => $learnerForQr['section_name'], 'lrn' => $learnerForQr['learner_reference'], 'qr_token' => $issuedQr['token']]]];
                $returnParams = ['roster_page' => 'students', 'q' => trim((string)($_POST['return_q'] ?? '')), 'grade' => trim((string)($_POST['return_grade'] ?? '')), 'section' => trim((string)($_POST['return_section'] ?? '')), 'page' => max(1, (int)($_POST['return_page'] ?? 1))];
                $returnParams = array_filter($returnParams, static fn($value) => $value !== '' && $value !== 1);
                $redirectTarget = tab_url($dashboardRoute . '?' . http_build_query($returnParams + ['sf1_credentials' => $credentialToken]));
                $message = $action === 'reissue_learner_qr' ? 'The previous learner QR was revoked and a replacement card is ready to view in Student details.' : 'Learner QR card issued. It stays active until reissued and is available in Student details.';
            } else {
            $classroomTaskActions = ['save_teacher_task', 'publish_teacher_task', 'close_teacher_task', 'review_teacher_task_submission'];
            $schoolDocumentActions = ['upload_teacher_school_document', 'delete_teacher_school_document'];
            $schoolWorkDocumentActions = ['send_teacher_school_work_document'];
            $researchProposalActions = ['save_teacher_research_proposal', 'submit_teacher_research_proposal', 'attach_teacher_research_files', 'delete_teacher_research_proposal', 'update_teacher_research_progress'];
            if (in_array($action, $schoolWorkDocumentActions, true)) {
                if ($activeTeacherTool !== 'school-work-documents') throw new DomainException('Open Document submissions from School Work to send a school document.');
                school_work_document_send($pdo, $user, $_POST);
                $message = 'Document sent to your selected school reviewer.';
                $redirectTarget = tab_url('teacher_school_work_documents.php#school-work-document-outbox-title');
            } elseif (in_array($action, $classroomTaskActions, true)) {
                if ($activeTeacherTool !== 'classroom-tasks') throw new DomainException('Open Assignments & Projects from the teacher sidebar to manage learner tasks.');
                $result = teacher_classroom_tasks_handle_teacher_action($pdo, $user, $action, $_POST, $_FILES);
                $message = $result['message'];
                $redirectTarget = $result['redirect'];
            } elseif (in_array($action, array_merge($researchProposalActions, $schoolDocumentActions), true)) {
                $requiredTool = in_array($action, $schoolDocumentActions, true) ? 'school-documents' : 'research-projects';
                if ($activeTeacherTool !== $requiredTool) throw new DomainException($requiredTool === 'school-documents' ? 'Open Learning Resources from the teacher sidebar to manage shared files.' : 'Open Research & Projects from the teacher sidebar to manage proposals.');
                require_once __DIR__ . '/includes/teacher_research_projects.php';
                $result = teacher_research_handle_action($pdo, $user, $action, $_POST, $_FILES);
                $message = $result['message'];
                $redirectTarget = $result['redirect'];
            } elseif (in_array($action, ['save_teacher_program', 'submit_teacher_program'], true)) {
                if ($activeTeacherTool !== 'teacher-program') throw new DomainException('Open Teacher’s Program from the teacher sidebar to manage your weekly load.');
                if (!teacher_sf1_classes_schema_ready($pdo)) throw new DomainException('Set up an SF1 class and roster before creating a teaching program.');
                if ($action === 'save_teacher_program') {
                    $savedProgramId = teacher_program_save($pdo, (int)$user['id'], $_POST);
                    $message = 'Teacher’s Program saved as a draft.';
                } else {
                    $savedProgramId = (int)($_POST['program_id'] ?? 0);
                    teacher_program_submit($pdo, $savedProgramId, (int)$user['id']);
                    $message = 'Teacher’s Program submitted to the school head for review.';
                }
                $programYear = trim((string)($_POST['school_year'] ?? ''));
                $redirectTarget = tab_url('teacher_program.php?' . http_build_query(['school_year' => $programYear]));
            } elseif ($action === 'save_teacher_term_tos') {
                if ($activeTeacherTool !== 'tos') throw new DomainException('Open Table of Specifications from the teacher sidebar to save a term TOS.');
                require_once __DIR__ . '/includes/teacher_approved_lesson_tools.php';
                $savedTosId = teacher_term_tos_save_payload($pdo, (int)$user['id'], (string)($_POST['tos_payload'] ?? ''), (int)($_GET['tos_id'] ?? 0));
                $message = 'TOS and test draft saved to your account.';
                $successFlashKey = 'teacher_tos_saved';
                $redirectTarget = tab_url('teacher_tos.php?tos_id=' . $savedTosId . ((string)($_GET['view'] ?? '') === 'questions' ? '&view=questions' : ''));
            } elseif ($action === 'autosave_teacher_term_tos') {
                if ($activeTeacherTool !== 'tos') throw new DomainException('Open Table of Specifications from the teacher sidebar to autosave a test draft.');
                require_once __DIR__ . '/includes/teacher_approved_lesson_tools.php';
                $savedTosId = teacher_term_tos_save_payload($pdo, (int)$user['id'], (string)($_POST['tos_payload'] ?? ''), (int)($_GET['tos_id'] ?? 0));
                $message = 'Test draft autosaved.';
            } elseif ($action === 'delete_teacher_term_tos') {
                if ($activeTeacherTool !== 'tos') throw new DomainException('Open Table of Specifications from the teacher sidebar to delete a saved TOS.');
                require_once __DIR__ . '/includes/teacher_approved_lesson_tools.php';
                if (!teacher_term_tos_schema_ready($pdo)) throw new DomainException('Saved TOS storage is not available.');
                if ((string)($_POST['confirm_delete'] ?? '') !== '1') throw new DomainException('Confirm TOS deletion in the dialog before continuing.');
                $deleteTosId = max(0, (int)($_POST['teacher_term_tos_id'] ?? 0));
                if ($deleteTosId < 1) throw new DomainException('Choose a valid saved TOS to delete.');
                $deleteTos = $pdo->prepare('DELETE FROM teacher_term_tos WHERE id = ? AND teacher_id = ?');
                $deleteTos->execute([$deleteTosId, (int)$user['id']]);
                if ($deleteTos->rowCount() !== 1) throw new DomainException('That saved TOS is not available in your account.');
                $message = 'The saved Table of Specifications was deleted. Linked assessments were kept, and linked item-analysis records were removed.';
                $successFlashKey = 'teacher_tos_deleted';
                $redirectTarget = tab_url('teacher_tos.php');
            } elseif ($action === 'save_teacher_tos_analysis_setup') {
                if ($activeTeacherTool !== 'tos-analysis') throw new DomainException('Open Test Item Analysis from the teacher sidebar to save its setup.');
                require_once __DIR__ . '/includes/teacher_tos_item_analysis.php';
                $tosId = max(0, (int)($_POST['tos_id'] ?? 0));
                $classId = max(0, (int)($_POST['class_id'] ?? 0));
                $analysisId = teacher_tos_item_analysis_save_setup($pdo, (int)$user['id'], $tosId, $classId, is_array($_POST['item_competencies'] ?? null) ? $_POST['item_competencies'] : []);
                $message = 'Item-to-competency mapping saved. You can now record learner results.';
                $redirectTarget = tab_url('teacher_tos_analysis.php?' . http_build_query(['tos_id' => $tosId, 'class_id' => $classId]));
            } elseif ($action === 'save_teacher_tos_analysis_responses') {
                if ($activeTeacherTool !== 'tos-analysis') throw new DomainException('Open Test Item Analysis from the teacher sidebar to save learner results.');
                require_once __DIR__ . '/includes/teacher_tos_item_analysis.php';
                $analysisId = max(0, (int)($_POST['analysis_id'] ?? 0));
                $learnerId = max(0, (int)($_POST['learner_user_id'] ?? 0));
                teacher_tos_item_analysis_save_responses($pdo, (int)$user['id'], $analysisId, $learnerId, is_array($_POST['answers'] ?? null) ? $_POST['answers'] : []);
                $analysisContext = $pdo->prepare('SELECT tos_id, class_id FROM teacher_tos_item_analyses WHERE id = ? AND teacher_id = ? LIMIT 1');
                $analysisContext->execute([$analysisId, (int)$user['id']]);
                $context = $analysisContext->fetch(PDO::FETCH_ASSOC);
                if (!is_array($context)) throw new DomainException('The saved item analysis could not be reopened.');
                $message = 'Learner item results saved. The class analysis has been updated.';
                $redirectTarget = tab_url('teacher_tos_analysis.php?' . http_build_query(['tos_id' => (int)$context['tos_id'], 'class_id' => (int)$context['class_id'], 'learner_id' => $learnerId]));
            } elseif (in_array($action, ['sf1_create_class', 'sf1_add_learner', 'sf1_delete_class'], true)) {
                if ($activeTeacherTool !== 'sf1-import') throw new DomainException('Open Class roster to manage classes.');
                if (!$sf1ClassesSchemaReady) throw new DomainException('Apply database/migrate_teacher_sf1_classes.sql to enable class roster setup.');
                if ($action === 'sf1_create_class') {
                    $createdClassId = teacher_sf1_create_class($pdo, (int)$user['id'], $_POST);
                    $message = 'Class saved. School details are up to date. Add learners one by one or import the SF1 workbook.';
                    $redirectTarget = $dashboardRoute . '?class_id=' . $createdClassId;
                } elseif ($action === 'sf1_add_learner') {
                    $classId = (int)($_POST['class_id'] ?? 0);
                    teacher_sf1_add_learner($pdo, (int)$user['id'], $classId, $_POST);
                    $message = 'Learner added to the class roster. The account uses the standard initial learner password.';
                    $redirectTarget = $dashboardRoute . '?class_id=' . $classId;
                } else {
                    $classId = (int)($_POST['class_id'] ?? 0);
                    if ((string)($_POST['confirm_delete'] ?? '') !== '1') throw new DomainException('Confirm class deletion in the dialog before continuing.');
                    teacher_sf1_delete_class($pdo, (int)$user['id'], $classId);
                    $message = 'Class deleted. Learner accounts were kept.';
                    $redirectTarget = $dashboardRoute;
                }
            } elseif ($action === 'delete_lesson_plan') {
                if (!in_array($activeTeacherTool, ['', 'lesson-plans'], true)) throw new DomainException('Open the lesson plans page to delete a saved lesson plan.');
                if ((string)($_POST['confirm_delete'] ?? '') !== '1') throw new DomainException('Confirm lesson-plan deletion in the dialog before continuing.');
                $lessonPlanId = (int)($_POST['lesson_plan_id'] ?? 0);
                if ($lessonPlanId < 1) throw new DomainException('Choose a saved lesson plan to delete.');
                $pdo->beginTransaction();
                $deleteWorkflowColumnCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'lesson_plans' AND column_name = 'workflow_status'");
                $deleteWorkflowColumnCheck->execute();
                $deleteWorkflowStatus = (int)$deleteWorkflowColumnCheck->fetchColumn() === 1 ? 'workflow_status' : "'draft' AS workflow_status";
                $deletePlanCheck = $pdo->prepare("SELECT id, title, {$deleteWorkflowStatus} FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1 FOR UPDATE");
                $deletePlanCheck->execute([$lessonPlanId, $user['id']]);
                $planToDelete = $deletePlanCheck->fetch();
                if (!$planToDelete) throw new DomainException('That saved lesson plan is no longer available.');
                if (!in_array((string)$planToDelete['workflow_status'], ['draft', 'teacher_revision'], true)) throw new DomainException('Lesson plans cannot be deleted while they are under review or after approval.');
                $deletePlan = $pdo->prepare('DELETE FROM lesson_plans WHERE id = ? AND teacher_id = ?');
                $deletePlan->execute([$lessonPlanId, $user['id']]);
                if ($deletePlan->rowCount() !== 1) throw new DomainException('That saved lesson plan could not be deleted.');
                $pdo->commit();
                $message = 'Lesson plan deleted. Its linked assessments, learner scores, and review history were also removed.';
                $redirectTarget = $dashboardRoute . '#recent-lesson-plans';
            } elseif ($action === 'submit_ilaw_review') {
                if (!in_array($activeTeacherTool, ['', 'lesson-plans'], true) || !$ilawWorkflowSchemaReady) throw new DomainException('Run database/migrate_lesson_plan_approval_workflow.sql to enable lesson-plan review.');
                $lessonPlanId = (int)($_POST['lesson_plan_id'] ?? 0);
                if ($lessonPlanId < 1) throw new DomainException('Save the generated lesson plan before submitting it for review.');
                $pdo->beginTransaction();
                $planCheck = $pdo->prepare('SELECT subject, workflow_status, ilaw_content FROM lesson_plans WHERE id = ? AND teacher_id = ? AND ilaw_content IS NOT NULL FOR UPDATE');
                $planCheck->execute([$lessonPlanId, $user['id']]);
                $planForReview = $planCheck->fetch();
                if (!$planForReview) throw new DomainException('That saved lesson plan is no longer available.');
                $reviewContent = json_decode((string)$planForReview['ilaw_content'], true);
                if (!is_array($reviewContent) || !empty($reviewContent['meta']['isBlankTemplate'])) throw new DomainException('Complete and save the lesson plan before submitting it for review. Blank templates stay in drafts.');
                if (!in_array((string)$planForReview['workflow_status'], ['draft', 'teacher_revision'], true)) throw new DomainException('This lesson plan is already in the approval process or has been approved.');
                $aiUseLabels = [
                    'no_ai' => 'No AI used',
                    'guided' => 'Guided — AI for grammar, clarity, formatting or translation only',
                    'limited' => 'Limited — AI organized or rephrased my own decisions',
                    'ai_drafted' => 'AI-drafted — I reviewed and revised an AI-generated draft',
                ];
                $aiUseCategory = is_scalar($_POST['ai_use_declaration'] ?? null) ? (string)$_POST['ai_use_declaration'] : '';
                $aiUseDetails = trim(is_scalar($_POST['ai_use_details'] ?? null) ? (string)$_POST['ai_use_details'] : '');
                $aiUseAttested = (string)($_POST['ai_use_attested'] ?? '') === '1';
                if (!isset($aiUseLabels[$aiUseCategory])) throw new DomainException('Declare how AI was used before submitting this lesson plan.');
                if (!$aiUseAttested) throw new DomainException('Confirm the lesson-plan authorship declaration before submitting.');
                if (mb_strlen($aiUseDetails, 'UTF-8') > 4000) throw new DomainException('The AI-use explanation must be 4,000 characters or fewer.');
                if ($aiUseCategory !== 'no_ai' && $aiUseDetails === '') throw new DomainException('Describe which AI tools you used and how you used them.');
                if (!is_array($reviewContent['meta'] ?? null)) $reviewContent['meta'] = [];
                $reviewContent['meta']['aiUseDeclaration'] = [
                    'category' => $aiUseCategory,
                    'label' => $aiUseLabels[$aiUseCategory],
                    'details' => $aiUseDetails,
                    'teacherAttested' => true,
                    'declaredAt' => date(DATE_ATOM),
                ];
                $reviewContentJson = json_encode($reviewContent, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
                $teacherSchoolQuery = $pdo->prepare("SELECT school_id FROM users WHERE id = ? AND role = 'teacher' AND status = 'active' LIMIT 1");
                $teacherSchoolQuery->execute([(int)$user['id']]);
                $teacherSchoolValue = $teacherSchoolQuery->fetchColumn();
                $teacherSchoolId = $teacherSchoolValue === false || $teacherSchoolValue === null ? '' : trim((string)$teacherSchoolValue);
                if ($teacherSchoolId === '') throw new DomainException('Add a school ID to your teacher account before submitting lesson plans for review.');
                if (!school_head_staff_subject_assignments_ready($pdo)) throw new DomainException('Ask the school head to apply the staff-provisioning migration before submitting subject-specific lesson plans.');
                $coordinatorCheck = $pdo->prepare("SELECT coordinator.id FROM users coordinator JOIN subject_coordinator_subjects assignments ON assignments.coordinator_id = coordinator.id WHERE coordinator.role = 'subject_coordinator' AND coordinator.status = 'active' AND coordinator.school_id = ? AND assignments.school_id = ? AND assignments.subject_name = ? LIMIT 1");
                $coordinatorCheck->execute([$teacherSchoolId, $teacherSchoolId, (string)$planForReview['subject']]);
                if (!$coordinatorCheck->fetchColumn()) throw new DomainException('No active subject coordinator is assigned to ' . (string)$planForReview['subject'] . ' at your school. Ask the school head to assign one.');
                $fromStatus = (string)$planForReview['workflow_status'];
                $movePlan = $pdo->prepare("UPDATE lesson_plans SET workflow_status = 'coordinator_review', ilaw_content = ? WHERE id = ? AND teacher_id = ?");
                $movePlan->execute([$reviewContentJson, $lessonPlanId, $user['id']]);
                $reviewLog = $pdo->prepare('INSERT INTO lesson_plan_reviews (lesson_plan_id, reviewer_id, action, from_status, to_status) VALUES (?, ?, ?, ?, ?)');
                $reviewLog->execute([$lessonPlanId, $user['id'], $fromStatus === 'teacher_revision' ? 'resubmitted_for_coordinator' : 'submitted_for_coordinator', $fromStatus, 'coordinator_review']);
                $pdo->commit();
                $message = 'Lesson plan and AI-use declaration submitted to the subject coordinator.';
                $successFlashKey = 'lesson_review_submitted';
                $redirectTarget = 'teacher_lessons.php';
            } elseif (in_array($action, ['save_ilaw_lesson', 'save_lesson_template_draft'], true)) {
                if ($activeTeacherTool !== 'lesson-plans') throw new DomainException('Open the Lesson plans page to save a lesson plan.');
                if (!$ilawLessonPlanSchemaReady) throw new DomainException('Run database/migrate_ilaw_lesson_plans.sql to enable saved lesson plans.');
                $payload = ilaw_lesson_plan_payload((string)($_POST['ilaw_plan_json'] ?? ''));
                $isBlankTemplate = !empty($payload['meta']['isBlankTemplate']);
                if (($action === 'save_lesson_template_draft') !== $isBlankTemplate) throw new DomainException('The selected save action does not match this lesson-plan format.');
                $meta = $payload['meta'];
                $subjectName = $meta['subject'];
                if ($meta['subjectId'] > 0) {
                    $subjectCheck = $pdo->prepare('SELECT subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ? LIMIT 1');
                    $subjectCheck->execute([$meta['subjectId'], $user['id']]);
                    $savedSubjectName = $subjectCheck->fetchColumn();
                    if ($savedSubjectName === false) throw new DomainException('Enter a valid subject or learning area before saving this plan.');
                    $subjectName = (string)$savedSubjectName;
                }
                $payload['meta']['subject'] = $subjectName;
                $objectives = $isBlankTemplate ? [] : [$meta['competency']];
                foreach ($payload['sessions'] as $session) {
                    $objectives[] = 'Session ' . $session['number'] . ': ' . implode('; ', $session['objectives']);
                }
                $objectiveText = mb_strcut(implode("\n", $objectives), 0, 60000, 'UTF-8');
                $planJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
                $lessonPlanId = (int)($_POST['lesson_plan_id'] ?? $meta['lessonId']);
                if ($lessonPlanId > 0) {
                    if ($ilawWorkflowSchemaReady) $pdo->beginTransaction();
                    $lessonOwnership = $pdo->prepare('SELECT id, ' . ($ilawWorkflowSchemaReady ? 'workflow_status' : "'draft' AS workflow_status") . ' FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1' . ($ilawWorkflowSchemaReady ? ' FOR UPDATE' : ''));
                    $lessonOwnership->execute([$lessonPlanId, $user['id']]);
                    $ownedPlan = $lessonOwnership->fetch();
                    if (!$ownedPlan) throw new DomainException('That saved lesson plan is no longer available.');
                    if (!in_array((string)$ownedPlan['workflow_status'], ['draft', 'teacher_revision'], true)) throw new DomainException('This lesson plan is under review or approved. It can no longer be edited.');
                    $saveIlawPlan = $pdo->prepare('UPDATE lesson_plans SET title = ?, subject = ?, grade_level = ?, topic = ?, objectives = ?, lesson_date = ?, ilaw_content = ? WHERE id = ? AND teacher_id = ?');
                    $saveIlawPlan->execute([$meta['lessonTitle'], $subjectName, $meta['gradeLevel'], $meta['topic'], $objectiveText, $meta['lessonDate'], $planJson, $lessonPlanId, $user['id']]);
                    teacher_lesson_plan_topic_sync_primary($pdo, (int)$user['id'], $lessonPlanId, (string)$meta['topic']);
                    if ($ilawWorkflowSchemaReady) $pdo->commit();
                    $message = $isBlankTemplate ? 'Your blank lesson-plan template draft was updated.' : 'Your ' . $meta['formatLabel'] . ' was updated.';
                } else {
                    $saveIlawPlan = $pdo->prepare('INSERT INTO lesson_plans (teacher_id, title, subject, grade_level, topic, objectives, lesson_date, ilaw_content) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                    $saveIlawPlan->execute([$user['id'], $meta['lessonTitle'], $subjectName, $meta['gradeLevel'], $meta['topic'], $objectiveText, $meta['lessonDate'], $planJson]);
                    $lessonPlanId = (int)$pdo->lastInsertId();
                    $message = $isBlankTemplate ? 'Your blank lesson-plan template was saved as a draft.' : 'Your ' . $meta['formatLabel'] . ' was saved.';
                }
                $redirectTarget = $dashboardRoute . '?' . (!empty($_POST['ilaw_display_only']) ? 'view_ilaw=' : 'open_ilaw=') . $lessonPlanId . ($ilawFocusEditMode && empty($_POST['ilaw_display_only']) ? '&focus_edit=1' : '');
            } elseif ($action === 'save_assessment_option') {
                if (!$teacherAssessmentOptionsReady || ($activeTeacherTool !== 'classroom-tasks' && !$isLegacyAssessmentWorkspace)) throw new DomainException('Run database/migrate_teacher_assessment_options.sql to enable assessment dropdown settings.');
                $optionGroup = (string)($_POST['option_group'] ?? '');
                teacher_assessment_option_add($pdo, (int)$user['id'], $optionGroup, (string)($_POST['option_label'] ?? ''));
                $message = 'Assessment dropdown option added.';
                $redirectTarget = tab_url('teacher_assignments.php?section=assessment&manage_options=' . rawurlencode($optionGroup) . '#assessment-option-editor');
            } elseif ($action === 'delete_assessment_option') {
                if (!$teacherAssessmentOptionsReady || ($activeTeacherTool !== 'classroom-tasks' && !$isLegacyAssessmentWorkspace)) throw new DomainException('Run database/migrate_teacher_assessment_options.sql to enable assessment dropdown settings.');
                $optionGroup = (string)($_POST['option_group'] ?? '');
                teacher_assessment_option_remove($pdo, (int)$user['id'], $optionGroup, (int)($_POST['option_id'] ?? 0));
                $message = 'Assessment dropdown option removed from new assessments. Existing assessments keep their saved value.';
                $redirectTarget = tab_url('teacher_assignments.php?section=assessment&manage_options=' . rawurlencode($optionGroup) . '#assessment-option-editor');
            } elseif ($action === 'update_learner_profile') {
                $studentId = (int)($_POST['student_id'] ?? 0);
                $postedStudent = $_POST['student'] ?? [];
                $teacherStudentFormValues = is_array($postedStudent) ? $postedStudent : [];
                $teacherStudentOpenId = $studentId;
                $returnToClassRoster = $activeTeacherTool === 'sf1-import' && (string)($_POST['return_roster_page'] ?? '') === 'import';
                $returnClassId = $returnToClassRoster ? (int)($_POST['return_class_id'] ?? 0) : 0;
                if ($returnToClassRoster && $returnClassId < 1) throw new DomainException('Return to the selected class roster and reopen this learner record.');
                $studentFields = [
                    'lrn' => 'lrn', 'full_name' => 'full_name', 'gender' => 'gender',
                    'birth_date' => 'birth_date', 'age_as_of_june' => 'age_as_of_june',
                    'birth_place' => 'birth_place', 'mother_tongue' => 'mother_tongue',
                    'ip_group' => 'ip_group', 'religion' => 'religion',
                    'house_street_sitio_purok' => 'house_street_sitio_purok', 'barangay' => 'barangay',
                    'municipality_city' => 'municipality_city', 'province' => 'province',
                    'father_name' => 'father_name', 'mother_maiden_name' => 'mother_maiden_name',
                    'guardian_name' => 'guardian_name', 'guardian_relationship' => 'guardian_relationship',
                    'parent_guardian_contact' => 'parent_guardian_contact', 'sf1_remarks' => 'sf1_remarks',
                ];
                $row = ['row' => 1];
                foreach ($studentFields as $formKey => $sf1Key) $row[$sf1Key] = is_scalar($postedStudent[$formKey] ?? null) ? (string)$postedStudent[$formKey] : '';
                $profile = sf1_validate_preview([
                    'grade_level' => is_scalar($postedStudent['grade_level'] ?? null) ? (string)$postedStudent['grade_level'] : '',
                    'section' => is_scalar($postedStudent['section'] ?? null) ? (string)$postedStudent['section'] : '',
                    'rows' => [$row],
                ]);
                $learner = $profile['rows'][0];

                $pdo->beginTransaction();
                if ($returnToClassRoster) {
                    if (!teacher_sf1_class($pdo, (int)$user['id'], $returnClassId)) throw new DomainException('That class no longer belongs to your account.');
                    $classMember = $pdo->prepare('SELECT learner_user_id FROM teacher_class_learners WHERE class_id = ? AND learner_user_id = ? AND is_active = 1 LIMIT 1 FOR UPDATE');
                    $classMember->execute([$returnClassId, $studentId]);
                    if (!$classMember->fetchColumn()) throw new DomainException('This learner is no longer in the selected class roster.');
                }
                $target = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'learner' AND status = 'active' FOR UPDATE");
                $target->execute([$studentId]);
                if (!$target->fetchColumn()) throw new DomainException('That active student account could not be found.');
                $duplicateLrn = $pdo->prepare('SELECT user_id FROM learner_profiles WHERE learner_reference = ? AND user_id <> ? LIMIT 1');
                $duplicateLrn->execute([$learner['lrn'], $studentId]);
                if ($duplicateLrn->fetchColumn()) throw new DomainException('That LRN already belongs to another student account.');

                $userUpdate = $pdo->prepare('UPDATE users SET full_name = ?, gender = ? WHERE id = ? AND role = ?');
                $userUpdate->execute([$learner['full_name'], $learner['gender'], $studentId, 'learner']);
                $profileValues = [
                    $profile['grade_level'], $profile['section'] !== '' ? $profile['section'] : null,
                    $learner['lrn'], $learner['birth_date'] !== '' ? $learner['birth_date'] : null, $learner['age_as_of_june'] ?: null,
                    $learner['birth_place'] ?: null, $learner['mother_tongue'] ?: null, $learner['ip_group'] ?: null,
                    $learner['religion'] ?: null, $learner['house_street_sitio_purok'] ?: null,
                    $learner['barangay'] ?: null, $learner['municipality_city'] ?: null, $learner['province'] ?: null,
                    $learner['father_name'] ?: null, $learner['mother_maiden_name'] ?: null,
                    $learner['guardian_name'] ?: null, $learner['guardian_relationship'] ?: null,
                    $learner['parent_guardian_contact'] ?: null, $learner['sf1_remarks'] ?: null,
                ];
                $profileExists = $pdo->prepare('SELECT user_id FROM learner_profiles WHERE user_id = ? FOR UPDATE');
                $profileExists->execute([$studentId]);
                if ($profileExists->fetchColumn()) {
                    $saveProfile = $pdo->prepare('UPDATE learner_profiles SET grade_level = ?, section_name = ?, learner_reference = ?, birth_date = ?, age_as_of_june = ?, birth_place = ?, mother_tongue = ?, ip_group = ?, religion = ?, house_street_sitio_purok = ?, barangay = ?, municipality_city = ?, province = ?, father_name = ?, mother_maiden_name = ?, guardian_name = ?, guardian_relationship = ?, parent_guardian_contact = ?, sf1_remarks = ? WHERE user_id = ?');
                    $saveProfile->execute([...$profileValues, $studentId]);
                } else {
                    $saveProfile = $pdo->prepare('INSERT INTO learner_profiles (grade_level, section_name, learner_reference, birth_date, age_as_of_june, birth_place, mother_tongue, ip_group, religion, house_street_sitio_purok, barangay, municipality_city, province, father_name, mother_maiden_name, guardian_name, guardian_relationship, parent_guardian_contact, sf1_remarks, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $saveProfile->execute([...$profileValues, $studentId]);
                }
                $pdo->commit();
                $message = 'Student information updated.';
                if ($returnToClassRoster) {
                    $message = 'Learner SF1 details updated.';
                    $redirectTarget = tab_url('teacher_sf1_import.php?' . http_build_query(['class_id' => $returnClassId]));
                } else {
                    $returnValues = [];
                    foreach (['q', 'grade', 'section', 'page'] as $key) {
                        $value = $_POST['return_' . $key] ?? '';
                        if (is_scalar($value) && (string)$value !== '') $returnValues[$key] = (string)$value;
                    }
                    $returnValues = ['roster_page' => 'students'] + $returnValues;
                    $redirectTarget = tab_url('teacher_sf1_import.php?' . http_build_query($returnValues));
                }
            } elseif ($action === 'approve_learner_signup') {
                $targetId = (int)($_POST['user_id'] ?? 0);
                $stmt = $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = 'learner' AND status = 'pending' AND EXISTS (SELECT 1 FROM learner_profiles WHERE learner_profiles.user_id = users.id)");
                $stmt->execute([$targetId]);
                $message = $stmt->rowCount() ? 'Learner account approved. The learner can now sign in.' : 'No pending learner account was changed.';
            } elseif ($action === 'preview_sf1') {
                $file = $_FILES['sf1_file'] ?? null;
                if (!is_array($file)) throw new DomainException('Choose a filled SF1 Excel workbook to preview.');
                $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
                if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new DomainException('The workbook is larger than this server accepts. Choose a smaller .xlsx file.');
                if ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) throw new DomainException('Choose a filled SF1 Excel workbook to preview.');
                if (strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xlsx') throw new DomainException('Upload the SF1 workbook in .xlsx format.');
                $classId = max(0, (int)($_POST['class_id'] ?? 0));
                $class = $classId > 0 ? teacher_sf1_class($pdo, (int)$user['id'], $classId) : null;
                if ($classId > 0 && (!$sf1ClassesSchemaReady || !$class)) throw new DomainException('Choose a class that belongs to your account.');
                $preview = sf1_parse_roster((string)$file['tmp_name'], $class ? (string)$class['grade_level'] : (string)($_POST['grade_level'] ?? ''), $class ? (string)$class['section_name'] : (string)($_POST['section'] ?? ''));
                $previewToken = bin2hex(random_bytes(16));
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = [
                    'teacher_id' => (int)$user['id'],
                    'created_at' => time(),
                    'grade_level' => $preview['grade_level'],
                    'section' => $preview['section'],
                    'class_id' => $classId,
                    'rows' => $preview['rows'],
                ];
                $redirectTarget = $dashboardRoute . '?sf1_preview=' . $previewToken . ($classId > 0 ? '&class_id=' . $classId . '&import=1' : '') . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
                $message = 'Review the learner list below before adding these accounts.';
            } elseif ($action === 'update_sf1_preview') {
                $previewToken = (string)($_POST['preview_token'] ?? '');
                $preview = preg_match('/\A[a-f0-9]{32}\z/i', $previewToken) ? ($_SESSION['_tab_sf1_previews'][$tabId][$previewToken] ?? null) : null;
                if (!is_array($preview) || (int)($preview['teacher_id'] ?? 0) !== (int)$user['id'] || time() - (int)($preview['created_at'] ?? 0) > 1800 || empty($preview['rows'])) throw new DomainException('The SF1 preview expired. Upload the workbook again to create the learner accounts.');

                $previewCandidate = sf1_preview_from_post($preview, $_POST, (int)$user['id']);
                $draftId = (int)($preview['draft_id'] ?? 0);
                if ($draftId > 0) $previewCandidate['draft_id'] = $draftId;
                $classId = (int)($previewCandidate['class_id'] ?? 0);
                if ($classId > 0) {
                    $class = teacher_sf1_class($pdo, (int)$user['id'], $classId);
                    if (!$class) throw new DomainException('The selected class is no longer available. Choose another class and upload the workbook again.');
                    $previewCandidate['grade_level'] = $class['grade_level'];
                    $previewCandidate['section'] = $class['section_name'];
                }
                $previewPage = max(1, min(count($previewCandidate['rows']), (int)($_POST['preview_page'] ?? 1)));
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $previewCandidate;
                $preview = sf1_validate_preview($previewCandidate);
                $preview['teacher_id'] = (int)$user['id'];
                $preview['created_at'] = time();
                if ($classId > 0) $preview['class_id'] = $classId;
                if ($draftId > 0) $preview['draft_id'] = $draftId;
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $preview;
                $message = 'Preview edits saved. Review the updated list before importing.';
                $redirectTarget = $dashboardRoute . '?sf1_preview=' . $previewToken . '&sf1_page=' . $previewPage . ($classId > 0 ? '&class_id=' . $classId . '&import=1' : '') . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
            } elseif ($action === 'save_sf1_draft') {
                if (!sf1_import_drafts_table_ready($pdo)) throw new DomainException('Saved SF1 drafts are not available yet. Your preview is still saved on this device.');
                $previewToken = (string)($_POST['preview_token'] ?? '');
                $preview = preg_match('/\A[a-f0-9]{32}\z/i', $previewToken) ? ($_SESSION['_tab_sf1_previews'][$tabId][$previewToken] ?? null) : null;
                if (!is_array($preview) || (int)($preview['teacher_id'] ?? 0) !== (int)$user['id'] || time() - (int)($preview['created_at'] ?? 0) > 1800 || empty($preview['rows'])) throw new DomainException('This SF1 preview has expired. Upload the workbook again or continue the preview saved on this device.');

                $draftId = (int)($preview['draft_id'] ?? 0);
                $previewCandidate = sf1_preview_from_post($preview, $_POST, (int)$user['id']);
                if ($draftId > 0) $previewCandidate['draft_id'] = $draftId;
                $classId = (int)($previewCandidate['class_id'] ?? 0);
                if ($classId > 0) {
                    $class = teacher_sf1_class($pdo, (int)$user['id'], $classId);
                    if (!$class) throw new DomainException('The selected class is no longer available. Choose another class and upload the workbook again.');
                    $previewCandidate['grade_level'] = $class['grade_level'];
                    $previewCandidate['section'] = $class['section_name'];
                }
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $previewCandidate;
                $savedPreview = sf1_validate_preview($previewCandidate);
                $savedPreview['class_id'] = $classId;
                $draftData = ['grade_level' => $savedPreview['grade_level'], 'section' => $savedPreview['section'], 'class_id' => $classId, 'rows' => $savedPreview['rows'], 'browser_preview_token' => $previewToken];
                $draftJson = json_encode($draftData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                if (!is_string($draftJson)) throw new RuntimeException('The SF1 draft could not be encoded.');
                $draftName = trim($savedPreview['grade_level'] . ($savedPreview['section'] !== '' ? ' · ' . $savedPreview['section'] : ''));
                $draftName = mb_substr($draftName, 0, 180);

                if ($draftId > 0) {
                    $saveDraft = $pdo->prepare('UPDATE sf1_import_drafts SET draft_name = ?, preview_data = ? WHERE id = ? AND teacher_id = ?');
                    $saveDraft->execute([$draftName, $draftJson, $draftId, $user['id']]);
                    if ($saveDraft->rowCount() === 0) {
                        $draftExists = $pdo->prepare('SELECT id FROM sf1_import_drafts WHERE id = ? AND teacher_id = ?');
                        $draftExists->execute([$draftId, $user['id']]);
                        if (!$draftExists->fetchColumn()) throw new DomainException('This saved draft is no longer available. Save it as a new draft or upload the workbook again.');
                    }
                } else {
                    $saveDraft = $pdo->prepare('INSERT INTO sf1_import_drafts (teacher_id, draft_name, preview_data) VALUES (?, ?, ?)');
                    $saveDraft->execute([$user['id'], $draftName, $draftJson]);
                    $draftId = (int)$pdo->lastInsertId();
                }

                unset($_SESSION['_tab_sf1_previews'][$tabId][$previewToken]);
                $message = 'SF1 draft saved to your account. Open Drafts to continue reviewing it later.';
                $draftReturnRoute = $activeTeacherTool === '' ? $teacherToolPages['sf1-import']['file'] : $dashboardRoute;
                $redirectTarget = $draftReturnRoute . ($classId > 0 ? '?class_id=' . $classId : '');
            } elseif ($action === 'restore_sf1_local_draft') {
                $draftJson = (string)($_POST['local_draft_json'] ?? '');
                if ($draftJson === '' || strlen($draftJson) > 500000) throw new DomainException('The saved SF1 preview is empty or cannot be opened. Upload the workbook again.');
                $localDraft = json_decode($draftJson, true);
                if (!is_array($localDraft) || (int)($localDraft['version'] ?? 0) !== 1 || (int)($localDraft['teacher_id'] ?? 0) !== (int)$user['id']) throw new DomainException('This SF1 preview was saved under a different teacher account and cannot be opened here.');
                $previewCandidate = sf1_preview_from_local_draft($localDraft, (int)$user['id']);
                if ((int)($previewCandidate['class_id'] ?? 0) > 0) {
                    $class = teacher_sf1_class($pdo, (int)$user['id'], (int)$previewCandidate['class_id']);
                    if (!$class) throw new DomainException('The class for this saved SF1 draft is no longer available.');
                    $previewCandidate['grade_level'] = $class['grade_level'];
                    $previewCandidate['section'] = $class['section_name'];
                }
                $restoredPreview = sf1_validate_preview($previewCandidate);
                $restoredPreview['teacher_id'] = (int)$user['id'];
                $restoredPreview['created_at'] = time();
                $restoredPreview['class_id'] = (int)($previewCandidate['class_id'] ?? 0);
                $restoredDraftId = (int)($previewCandidate['draft_id'] ?? 0);
                if ($restoredDraftId > 0) $restoredPreview['draft_id'] = $restoredDraftId;
                $previewToken = bin2hex(random_bytes(16));
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $restoredPreview;
                $sourceToken = (string)($localDraft['preview_token'] ?? '');
                $sourceToken = preg_match('/\A[a-f0-9]{32}\z/i', $sourceToken) ? $sourceToken : '';
                $message = 'SF1 preview opened. Review the learner details before importing or saving it to your account.';
                $restoreClassId = (int)($restoredPreview['class_id'] ?? 0);
                $redirectTarget = $dashboardRoute . '?sf1_preview=' . $previewToken . ($restoreClassId > 0 ? '&class_id=' . $restoreClassId . '&import=1' : '') . ($sourceToken !== '' ? '&sf1_restored_local=' . $sourceToken : '') . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
            } elseif ($action === 'cancel_sf1_preview') {
                $previewToken = (string)($_POST['preview_token'] ?? '');
                $cancelledPreview = preg_match('/\A[a-f0-9]{32}\z/i', $previewToken) ? ($_SESSION['_tab_sf1_previews'][$tabId][$previewToken] ?? null) : null;
                $cancelClassId = is_array($cancelledPreview) ? (int)($cancelledPreview['class_id'] ?? 0) : 0;
                if (preg_match('/\A[a-f0-9]{32}\z/i', $previewToken)) unset($_SESSION['_tab_sf1_previews'][$tabId][$previewToken]);
                $message = 'SF1 import preview cleared.';
                $redirectTarget = $dashboardRoute . ($cancelClassId > 0 ? '?class_id=' . $cancelClassId : '') . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
            } elseif ($action === 'resume_sf1_draft') {
                $draftId = (int)($_POST['draft_id'] ?? 0);
                $loadDraft = $pdo->prepare('SELECT preview_data FROM sf1_import_drafts WHERE id = ? AND teacher_id = ? LIMIT 1');
                $loadDraft->execute([$draftId, $user['id']]);
                $draftJson = $loadDraft->fetchColumn();
                if (!is_string($draftJson) || $draftJson === '') throw new DomainException('That SF1 draft is no longer available.');
                $draftData = json_decode($draftJson, true);
                if (!is_array($draftData)) throw new DomainException('That SF1 draft could not be read. Delete it and upload the workbook again.');
                $previewCandidate = sf1_preview_from_local_draft($draftData, (int)$user['id']);
                if ((int)($previewCandidate['class_id'] ?? 0) > 0) {
                    $class = teacher_sf1_class($pdo, (int)$user['id'], (int)$previewCandidate['class_id']);
                    if (!$class) throw new DomainException('The class for this saved SF1 draft is no longer available.');
                    $previewCandidate['grade_level'] = $class['grade_level'];
                    $previewCandidate['section'] = $class['section_name'];
                }
                $resumedPreview = sf1_validate_preview($previewCandidate);
                $resumedPreview['teacher_id'] = (int)$user['id'];
                $resumedPreview['created_at'] = time();
                $resumedPreview['class_id'] = (int)($previewCandidate['class_id'] ?? 0);
                $resumedPreview['draft_id'] = $draftId;
                $resumeClassId = (int)($resumedPreview['class_id'] ?? 0);
                $previewToken = bin2hex(random_bytes(16));
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $resumedPreview;
                $message = 'Saved SF1 draft opened. Continue reviewing the learner details.';
                $sourceToken = (string)($draftData['browser_preview_token'] ?? '');
                $sourceToken = preg_match('/\A[a-f0-9]{32}\z/i', $sourceToken) ? $sourceToken : '';
                $redirectTarget = $dashboardRoute . '?sf1_preview=' . $previewToken . ($resumeClassId > 0 ? '&class_id=' . $resumeClassId . '&import=1' : '') . ($sourceToken !== '' ? '&sf1_restored_local=' . $sourceToken : '') . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
            } elseif ($action === 'rename_sf1_draft') {
                if (!sf1_import_drafts_table_ready($pdo)) throw new DomainException('Saved SF1 drafts are not available yet.');
                $draftId = max(0, (int)($_POST['draft_id'] ?? 0));
                $draftName = trim((string)($_POST['draft_name'] ?? ''));
                if ($draftId < 1 || $draftName === '') throw new DomainException('Enter a name for this SF1 draft.');
                $draftName = mb_substr($draftName, 0, 180);
                $renameDraft = $pdo->prepare('UPDATE sf1_import_drafts SET draft_name = ? WHERE id = ? AND teacher_id = ?');
                $renameDraft->execute([$draftName, $draftId, $user['id']]);
                if ($renameDraft->rowCount() === 0) {
                    $draftExists = $pdo->prepare('SELECT id FROM sf1_import_drafts WHERE id = ? AND teacher_id = ?');
                    $draftExists->execute([$draftId, $user['id']]);
                    if (!$draftExists->fetchColumn()) throw new DomainException('That SF1 draft is no longer available.');
                }
                $returnClassId = max(0, (int)($_POST['return_class_id'] ?? 0));
                $message = 'SF1 draft name updated.';
                $redirectTarget = $dashboardRoute . ($returnClassId > 0 ? '?class_id=' . $returnClassId . '&' : '?') . 'manage_sf1_drafts=1';
            } elseif ($action === 'duplicate_sf1_draft') {
                if (!sf1_import_drafts_table_ready($pdo)) throw new DomainException('Saved SF1 drafts are not available yet.');
                $draftId = max(0, (int)($_POST['draft_id'] ?? 0));
                $loadDraft = $pdo->prepare('SELECT draft_name, preview_data FROM sf1_import_drafts WHERE id = ? AND teacher_id = ? LIMIT 1');
                $loadDraft->execute([$draftId, $user['id']]);
                $draftRecord = $loadDraft->fetch();
                if (!$draftRecord) throw new DomainException('That SF1 draft is no longer available.');
                $draftData = json_decode((string)$draftRecord['preview_data'], true);
                if (!is_array($draftData) || !is_array($draftData['rows'] ?? null) || !$draftData['rows']) throw new DomainException('That SF1 draft could not be copied. Open it and save it again.');
                unset($draftData['browser_preview_token']);
                $draftJson = json_encode($draftData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
                if (!is_string($draftJson)) throw new RuntimeException('The SF1 draft could not be copied.');
                $baseName = trim((string)$draftRecord['draft_name']) ?: 'SF1 import';
                $copyName = mb_substr($baseName, 0, 173) . ' (copy)';
                $duplicateDraft = $pdo->prepare('INSERT INTO sf1_import_drafts (teacher_id, draft_name, preview_data) VALUES (?, ?, ?)');
                $duplicateDraft->execute([$user['id'], $copyName, $draftJson]);
                $returnClassId = max(0, (int)($_POST['return_class_id'] ?? 0));
                $message = 'SF1 draft duplicated.';
                $redirectTarget = $dashboardRoute . ($returnClassId > 0 ? '?class_id=' . $returnClassId . '&' : '?') . 'manage_sf1_drafts=1';
            } elseif ($action === 'delete_sf1_draft') {
                $draftId = (int)($_POST['draft_id'] ?? 0);
                $deleteDraft = $pdo->prepare('DELETE FROM sf1_import_drafts WHERE id = ? AND teacher_id = ?');
                $deleteDraft->execute([$draftId, $user['id']]);
                $message = $deleteDraft->rowCount() ? 'Saved SF1 draft deleted.' : 'That SF1 draft was already removed.';
                $localToken = (string)($_POST['browser_preview_token'] ?? '');
                $localToken = preg_match('/\A[a-f0-9]{32}\z/i', $localToken) ? $localToken : '';
                $returnClassId = max(0, (int)($_POST['return_class_id'] ?? 0));
                $redirectTarget = $dashboardRoute . ($returnClassId > 0 ? '?class_id=' . $returnClassId . '&' : '?') . ($localToken !== '' ? 'sf1_discarded_local=' . $localToken . '&' : '') . 'manage_sf1_drafts=1';
            } elseif ($action === 'confirm_sf1_import') {
                $previewToken = (string)($_POST['preview_token'] ?? '');
                $preview = preg_match('/\A[a-f0-9]{32}\z/i', $previewToken) ? ($_SESSION['_tab_sf1_previews'][$tabId][$previewToken] ?? null) : null;
                if (!is_array($preview) || (int)($preview['teacher_id'] ?? 0) !== (int)$user['id'] || time() - (int)($preview['created_at'] ?? 0) > 1800 || empty($preview['rows'])) throw new DomainException('The SF1 preview expired. Upload the workbook again to create the learner accounts.');
                $previewCandidate = sf1_preview_from_post($preview, $_POST, (int)$user['id']);
                $draftId = (int)($preview['draft_id'] ?? 0);
                if ($draftId > 0) $previewCandidate['draft_id'] = $draftId;
                $classId = (int)($previewCandidate['class_id'] ?? 0);
                if ($classId > 0) {
                    $class = teacher_sf1_class($pdo, (int)$user['id'], $classId);
                    if (!$class) throw new DomainException('The selected class is no longer available. Upload the workbook again from an active class.');
                    $previewCandidate['grade_level'] = $class['grade_level'];
                    $previewCandidate['section'] = $class['section_name'];
                }
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $previewCandidate;
                $preview = sf1_validate_preview($previewCandidate);
                $preview['teacher_id'] = (int)$user['id'];
                $preview['created_at'] = time();
                if ($classId > 0) $preview['class_id'] = $classId;
                if ($draftId > 0) $preview['draft_id'] = $draftId;
                $_SESSION['_tab_sf1_previews'][$tabId][$previewToken] = $preview;

                $importSchoolId = trim((string)($user['school_id'] ?? '')) ?: trim((string)($sf1SchoolProfile['school_id'] ?? ''));
                $importSchoolName = trim((string)($user['school_name'] ?? '')) ?: trim((string)($sf1SchoolProfile['school_name'] ?? ''));
                if ($qrAttendanceSchemaReady && $importSchoolId === '') throw new DomainException('Set this teacher’s School ID in the school profile before importing QR-enabled learner accounts.');
                $pdo->beginTransaction();
                $existingLrn = $pdo->prepare('SELECT user_id FROM learner_profiles WHERE learner_reference = ? LIMIT 1');
                $insertUser = $pdo->prepare('INSERT INTO users (full_name, gender, email, school_id, school_name, password_hash, role, status) VALUES (?, ?, NULL, ?, ?, ?, \'learner\', \'active\')');
                $insertProfile = $pdo->prepare('INSERT INTO learner_profiles (user_id, grade_level, section_name, learner_reference, birth_date, age_as_of_june, birth_place, mother_tongue, ip_group, religion, house_street_sitio_purok, barangay, municipality_city, province, father_name, mother_maiden_name, guardian_name, guardian_relationship, parent_guardian_contact, sf1_remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $linkClassLearner = $classId > 0 ? $pdo->prepare('INSERT INTO teacher_class_learners (class_id, learner_user_id, is_active, enrolled_by, enrolled_at, ended_at) VALUES (?, ?, 1, ?, CURRENT_TIMESTAMP, NULL) ON DUPLICATE KEY UPDATE is_active = 1, enrolled_by = VALUES(enrolled_by), enrolled_at = VALUES(enrolled_at), ended_at = NULL') : null;
                $credentials = [];
                $qrCards = [];
                $skipped = 0;
                foreach ($preview['rows'] as $learner) {
                    $existingLrn->execute([$learner['lrn']]);
                    $existingLearnerId = (int)($existingLrn->fetchColumn() ?: 0);
                    if ($existingLearnerId > 0) {
                        if ($qrAttendanceSchemaReady) {
                            $existingSchool = $pdo->prepare("SELECT school_id FROM users WHERE id = ? AND role = 'learner' FOR UPDATE");
                            $existingSchool->execute([$existingLearnerId]);
                            $existingSchoolId = trim((string)($existingSchool->fetchColumn() ?: ''));
                            if ($existingSchoolId !== '' && $existingSchoolId !== $importSchoolId) throw new DomainException('An LRN in this SF1 is already linked to another school. Ask the school administrator to verify the learner’s transfer before importing this roster.');
                            if ($existingSchoolId === '') {
                                $backfillSchool = $pdo->prepare("UPDATE users SET school_id = ?, school_name = ? WHERE id = ? AND role = 'learner' AND (school_id IS NULL OR school_id = '')");
                                $backfillSchool->execute([$importSchoolId, $importSchoolName !== '' ? $importSchoolName : null, $existingLearnerId]);
                            }
                            $activeQr = $pdo->prepare('SELECT id FROM learner_qr_credentials WHERE learner_user_id = ? AND revoked_at IS NULL LIMIT 1 FOR UPDATE');
                            $activeQr->execute([$existingLearnerId]);
                            if (!$activeQr->fetchColumn()) {
                                $existingQrProfile = $pdo->prepare('SELECT u.full_name, lp.grade_level, lp.section_name FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.status = \'active\' AND u.role = \'learner\'');
                                $existingQrProfile->execute([$existingLearnerId]);
                                if ($qrProfile = $existingQrProfile->fetch()) {
                                    $issuedQr = qr_attendance_issue_credential($pdo, $existingLearnerId, (int)$user['id']);
                                    $qrCards[] = ['full_name' => $qrProfile['full_name'], 'grade_level' => $qrProfile['grade_level'], 'section' => $qrProfile['section_name'], 'lrn' => $learner['lrn'], 'qr_token' => $issuedQr['token']];
                                }
                            }
                        }
                        if ($linkClassLearner) {
                            $existingProfile = $pdo->prepare('SELECT grade_level, section_name FROM learner_profiles WHERE user_id = ? LIMIT 1');
                            $existingProfile->execute([$existingLearnerId]);
                            $existingGradeSection = $existingProfile->fetch();
                            if ($existingGradeSection && trim((string)$existingGradeSection['grade_level']) === (string)$preview['grade_level'] && trim((string)$existingGradeSection['section_name']) === (string)$preview['section']) {
                                $linkClassLearner->execute([$classId, $existingLearnerId, (int)$user['id']]);
                            }
                        }
                        $skipped++;
                        continue;
                    }
                    $password = SF1_DEFAULT_LEARNER_PASSWORD;
                    $insertUser->execute([$learner['full_name'], $learner['gender'], $importSchoolId !== '' ? $importSchoolId : null, $importSchoolName !== '' ? $importSchoolName : null, password_hash($password, PASSWORD_DEFAULT)]);
                    $learnerId = (int)$pdo->lastInsertId();
                    $nullableFields = ['birth_date', 'age_as_of_june', 'birth_place', 'mother_tongue', 'ip_group', 'religion', 'house_street_sitio_purok', 'barangay', 'municipality_city', 'province', 'father_name', 'mother_maiden_name', 'guardian_name', 'guardian_relationship', 'parent_guardian_contact', 'sf1_remarks'];
                    $profileValues = [$learnerId, $preview['grade_level'], $preview['section'] !== '' ? $preview['section'] : null, $learner['lrn']];
                    foreach ($nullableFields as $field) $profileValues[] = $learner[$field] !== '' ? $learner[$field] : null;
                    $insertProfile->execute($profileValues);
                    if ($linkClassLearner) $linkClassLearner->execute([$classId, $learnerId, (int)$user['id']]);
                    $qrToken = '';
                    if ($qrAttendanceSchemaReady) {
                        $issuedQr = qr_attendance_issue_credential($pdo, $learnerId, (int)$user['id']);
                        $qrToken = $issuedQr['token'];
                        $qrCards[] = ['full_name' => $learner['full_name'], 'grade_level' => $preview['grade_level'], 'section' => $preview['section'], 'lrn' => $learner['lrn'], 'qr_token' => $qrToken];
                    }
                    $credentials[] = [
                        'lrn' => $learner['lrn'],
                        'full_name' => $learner['full_name'],
                        'grade_level' => $preview['grade_level'],
                        'section' => $preview['section'],
                        'password' => $password,
                    ];
                }
                if ($draftId > 0) {
                    $deleteDraft = $pdo->prepare('DELETE FROM sf1_import_drafts WHERE id = ? AND teacher_id = ?');
                    $deleteDraft->execute([$draftId, $user['id']]);
                }
                $pdo->commit();
                unset($_SESSION['_tab_sf1_previews'][$tabId][$previewToken]);
                if ($credentials || $qrCards) {
                    unset($_SESSION['_tab_sf1_credentials'][$tabId]);
                    $credentialToken = bin2hex(random_bytes(16));
                    $_SESSION['_tab_sf1_credentials'][$tabId][$credentialToken] = [
                        'teacher_id' => (int)$user['id'],
                        'created_at' => time(),
                        'credentials' => $credentials,
                        'qr_cards' => $qrCards,
                    ];
                    $redirectTarget = $dashboardRoute . '?' . ($classId > 0 ? 'class_id=' . $classId . '&' : '') . 'sf1_credentials=' . $credentialToken . '&sf1_completed_preview=' . $previewToken . ($classId > 0 ? '&import=1' : '') . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
                    $message = $credentials
                        ? count($credentials) . ' learner account' . (count($credentials) === 1 ? '' : 's') . ' created with the default password.'
                        : 'No new learner accounts were created. All ' . $skipped . ' LRN' . ($skipped === 1 ? ' is' : 's are') . ' already registered.';
                    if ($qrCards) $message .= ' QR ID card' . (count($qrCards) === 1 ? ' is' : 's are') . ' ready to print below.';
                    if (!$qrAttendanceSchemaReady) $message .= ' Apply the QR attendance database migration to issue and print learner QR cards.';
                    if ($credentials) $message .= ' Download the LRN list below within 30 minutes.';
                } else {
                    $redirectTarget = $dashboardRoute . '?' . ($classId > 0 ? 'class_id=' . $classId . '&' : '') . 'sf1_completed_preview=' . $previewToken . (in_array($activeTeacherTool, ['', 'sf1-import'], true) ? '#sf1-import' : '');
                    $message = 'No new learner accounts were created. All ' . $skipped . ' LRN' . ($skipped === 1 ? ' is' : 's are') . ' already registered.';
                }
                if ($skipped > 0 && $credentials) $message .= ' ' . $skipped . ' existing learner account' . ($skipped === 1 ? ' was' : 's were') . ' skipped.';
            } elseif (in_array($action, ['subject_directory_initialize', 'subject_directory_assign', 'subject_directory_unassign', 'subject_directory_create'], true)) {
                if ($activeTeacherTool !== 'subjects') throw new DomainException('Open Subject setup to manage class directories.');
                if (!$teacherSubjectSetupReady || !teacher_subject_directory_schema_ready($pdo)) throw new DomainException('Apply the subject directory database update before managing class subjects.');
                $directoryClassId = (int)($_POST['directory_class_id'] ?? 0);
                if ($action === 'subject_directory_initialize') {
                    $wasInitialized = teacher_subject_directory_initialize($pdo, (int)$user['id'], $directoryClassId);
                    $message = $wasInitialized ? 'This class now has its own subject directory. Review the copied subjects.' : 'This class directory is already set up.';
                } elseif ($action === 'subject_directory_assign') {
                    $subjectIds = is_array($_POST['subject_ids'] ?? null) ? $_POST['subject_ids'] : [(int)($_POST['subject_id'] ?? 0)];
                    teacher_subject_directory_assign_many($pdo, (int)$user['id'], $directoryClassId, $subjectIds);
                    $message = count(array_unique($subjectIds)) === 1 ? 'Subject added to this class directory.' : 'Subjects added to this class directory.';
                } elseif ($action === 'subject_directory_unassign') {
                    teacher_subject_directory_unassign($pdo, (int)$user['id'], $directoryClassId, (int)($_POST['subject_id'] ?? 0));
                    $message = 'Subject removed from this class directory. Its saved records were kept.';
                } else {
                    teacher_subject_directory_create($pdo, (int)$user['id'], $directoryClassId, $_POST);
                    $message = 'Subject created in this class directory with the default assessment types.';
                }
                $redirectTarget = tab_url('teacher_subjects.php?directory_class=' . $directoryClassId);
            } elseif ($action === 'add_subject') {
                if (!$teacherSubjectSetupReady) throw new DomainException('Apply database/migrate_teacher_subject_sections.sql to enable subject details.');
                [$subjectDescription, $subjectSectionKeys] = teacher_subject_validate_details($_POST, $teacherSubjectSectionOptions);
                $subjectName = trim((string)($_POST['subject_name'] ?? ''));
                if ($subjectName === '' || mb_strlen($subjectName) > 100) throw new DomainException('Enter a subject name up to 100 characters.');
                $check = $pdo->prepare('SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_name = ?');
                $check->execute([$user['id'], $subjectName]);
                if ($check->fetch()) throw new DomainException('That subject is already in your list. Use Edit to assign it to more sections.');
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO teacher_subjects (teacher_id, subject_name, description) VALUES (?, ?, ?)');
                $stmt->execute([$user['id'], $subjectName, $subjectDescription !== '' ? $subjectDescription : null]);
                $subjectId = (int)$pdo->lastInsertId();
                $insertType = $pdo->prepare('INSERT INTO teacher_score_types (teacher_id, subject_id, type_name) VALUES (?, ?, ?)');
                foreach (['Quiz', 'Midterm Exam', 'Final Exam', 'Oral Presentation'] as $defaultType) $insertType->execute([$user['id'], $subjectId, $defaultType]);
                teacher_subject_save_sections($pdo, $subjectId, $subjectSectionKeys, $teacherSubjectSectionOptions);
                $pdo->commit();
                $message = 'Subject added for the selected section with Quiz, Midterm Exam, Final Exam, and Oral Presentation assessment types.';
            } elseif ($action === 'update_subject') {
                if (!$teacherSubjectSetupReady) throw new DomainException('Apply database/migrate_teacher_subject_sections.sql to enable subject details.');
                $subjectDescription = trim(is_string($_POST['description'] ?? null) ? $_POST['description'] : '');
                if (mb_strlen($subjectDescription) > 2000) throw new DomainException('Keep the subject description within 2,000 characters.');
                $subjectSectionKeys = null;
                if (array_key_exists('subject_sections', $_POST)) {
                    [$subjectDescription, $subjectSectionKeys] = teacher_subject_validate_details($_POST, $teacherSubjectSectionOptions);
                }
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $subjectName = trim((string)($_POST['subject_name'] ?? ''));
                if ($subjectId < 1 || $subjectName === '' || mb_strlen($subjectName) > 100) throw new DomainException('Enter a subject name up to 100 characters.');

                $pdo->beginTransaction();
                $currentQuery = $pdo->prepare('SELECT id, subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ? FOR UPDATE');
                $currentQuery->execute([$subjectId, $user['id']]);
                $currentSubject = $currentQuery->fetch();
                if (!$currentSubject) throw new DomainException('That subject could not be found in your subject list.');

                $duplicateQuery = $pdo->prepare('SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_name = ? AND id <> ?');
                $duplicateQuery->execute([$user['id'], $subjectName, $subjectId]);
                if ($duplicateQuery->fetch()) throw new DomainException('That subject name is already in your subject list.');

                $oldSubjectName = (string)$currentSubject['subject_name'];
                if ($subjectName !== $oldSubjectName) {
                    $gradeConflictQuery = $pdo->prepare('SELECT COUNT(*) FROM academic_grades old_grade JOIN academic_grades new_grade ON new_grade.learner_user_id = old_grade.learner_user_id AND new_grade.school_year = old_grade.school_year AND new_grade.term = old_grade.term AND new_grade.subject = ? AND new_grade.id <> old_grade.id WHERE old_grade.recorded_by = ? AND old_grade.subject = ?');
                    $gradeConflictQuery->execute([$subjectName, $user['id'], $oldSubjectName]);
                    if ((int)$gradeConflictQuery->fetchColumn() > 0) throw new DomainException('This subject name would combine with an existing learner grade for the same term. Resolve those grade records before renaming it.');

                    $renameSubject = $pdo->prepare('UPDATE teacher_subjects SET subject_name = ? WHERE id = ? AND teacher_id = ?');
                    $renameSubject->execute([$subjectName, $subjectId, $user['id']]);
                    $renameLessons = $pdo->prepare('UPDATE lesson_plans SET subject = ? WHERE teacher_id = ? AND subject = ?');
                    $renameLessons->execute([$subjectName, $user['id'], $oldSubjectName]);
                    $renameGrades = $pdo->prepare('UPDATE academic_grades SET subject = ? WHERE recorded_by = ? AND subject = ?');
                    $renameGrades->execute([$subjectName, $user['id'], $oldSubjectName]);
                }
                $saveDescription = $pdo->prepare('UPDATE teacher_subjects SET description = ? WHERE id = ? AND teacher_id = ?');
                $saveDescription->execute([$subjectDescription !== '' ? $subjectDescription : null, $subjectId, $user['id']]);
                if ($subjectSectionKeys !== null) teacher_subject_save_sections($pdo, $subjectId, $subjectSectionKeys, $teacherSubjectSectionOptions);
                $pdo->commit();
                $message = $subjectSectionKeys === null ? 'Subject name and description saved.' : 'Subject name, description, and sections saved.';
            } elseif ($action === 'delete_subject') {
                if ((string)($_POST['confirm_delete'] ?? '') !== '1') throw new DomainException('Confirm subject deletion in the dialog before continuing.');
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                if ($subjectId < 1) throw new DomainException('Choose a subject to delete.');

                $pdo->beginTransaction();
                $subjectQuery = $pdo->prepare('SELECT id, subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ? FOR UPDATE');
                $subjectQuery->execute([$subjectId, $user['id']]);
                $subjectToDelete = $subjectQuery->fetch();
                if (!$subjectToDelete) throw new DomainException('That subject could not be found in your subject list.');
                $subjectName = (string)$subjectToDelete['subject_name'];

                $itemCountQuery = $pdo->prepare('SELECT COUNT(*) FROM teacher_score_items WHERE teacher_id = ? AND subject_id = ?');
                $itemCountQuery->execute([$user['id'], $subjectId]);
                $scoreActivityCount = (int)$itemCountQuery->fetchColumn();
                $lessonCountQuery = $pdo->prepare('SELECT COUNT(*) FROM lesson_plans WHERE teacher_id = ? AND subject = ?');
                $lessonCountQuery->execute([$user['id'], $subjectName]);
                $lessonCount = (int)$lessonCountQuery->fetchColumn();
                $gradeCountQuery = $pdo->prepare('SELECT COUNT(*) FROM academic_grades WHERE recorded_by = ? AND subject = ?');
                $gradeCountQuery->execute([$user['id'], $subjectName]);
                $gradeCount = (int)$gradeCountQuery->fetchColumn();
                $linkedClassCount = 0;
                $classLinkTableQuery = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
                $classLinkTableQuery->execute(['teacher_class_subjects']);
                if ($classLinkTableQuery->fetchColumn()) {
                    $classLinkQuery = $pdo->prepare('SELECT COUNT(*) FROM teacher_class_subjects WHERE teacher_id = ? AND subject_id = ?');
                    $classLinkQuery->execute([$user['id'], $subjectId]);
                    $linkedClassCount = (int)$classLinkQuery->fetchColumn();
                }

                if ($scoreActivityCount + $lessonCount + $gradeCount + $linkedClassCount > 0) {
                    throw new DomainException('This subject is in use and cannot be deleted yet (' . $scoreActivityCount . ' score activities, ' . $lessonCount . ' lesson plans, ' . $gradeCount . ' recorded grades, and ' . $linkedClassCount . ' linked classes).');
                }
                $deleteSubject = $pdo->prepare('DELETE FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
                $deleteSubject->execute([$subjectId, $user['id']]);
                if ($deleteSubject->rowCount() !== 1) throw new DomainException('That subject could not be deleted. Refresh the page and try again.');
                $pdo->commit();
                $message = 'Subject deleted.';
            } elseif ($action === 'add_score_type') {
                if (!$teacherAssessmentSectionsReady) throw new DomainException('Apply database/migrate_assessment_type_sections.sql to enable class selection for assessment types.');
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $typeName = trim((string)($_POST['type_name'] ?? ''));
                $sectionKey = is_string($_POST['assessment_section'] ?? null) ? $_POST['assessment_section'] : '';
                teacher_assessment_add_type($pdo, (int)$user['id'], $subjectId, $typeName, $sectionKey, $teacherSubjectSectionOptions);
                $message = 'Assessment type added to the selected subject and class.';
            } elseif ($action === 'save_class_record_weights') {
                if ($activeTeacherTool !== 'subject-scorebook') throw new DomainException('Open the Class Record to change learning-area weights.');
                if (!$teacherClassRecordSchemaReady) throw new DomainException('Run database/migrate_teacher_class_record.sql before saving component weights.');
                $weightGrade = trim((string)($_POST['scorebook_grade'] ?? ''));
                $weightSchoolYear = trim((string)($_POST['scorebook_school_year'] ?? ''));
                $weightSection = trim((string)($_POST['scorebook_section'] ?? ''));
                $profiles = is_array($_POST['weight_profile'] ?? null) ? $_POST['weight_profile'] : [];
                if (teacher_subject_directory_schema_ready($pdo) && $weightGrade !== '' && $weightSection !== '') {
                    $classSubjectIds = teacher_subject_directory_subject_ids_for($pdo, (int)$user['id'], $weightGrade, $weightSection, $weightSchoolYear);
                    if ($classSubjectIds !== null) foreach (array_keys($profiles) as $subjectId) {
                        if (!in_array((int)$subjectId, $classSubjectIds, true)) throw new DomainException('Choose only learning areas assigned to this class directory.');
                    }
                }
                $pdo->beginTransaction();
                try {
                    teacher_class_record_save_weights($pdo, (int)$user['id'], $weightSchoolYear, $weightGrade, $profiles);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
                $message = 'Class Record component weights saved for ' . $weightGrade . ' · ' . $weightSchoolYear . '.';
                $redirectTarget = tab_url('teacher_subject_scorebook.php?' . http_build_query([
                    'grade' => $weightGrade,
                    'section' => (string)($_POST['scorebook_section'] ?? ''),
                    'subject' => (string)($_POST['scorebook_subject'] ?? ''),
                    'school_year' => $weightSchoolYear,
                    'period' => (string)($_POST['scorebook_period'] ?? '1'),
                ]));
            } elseif ($action === 'add_score_item') {
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $typeId = (int)($_POST['score_type_id'] ?? 0);
                $quarterNumber = filter_var($_POST['quarter_number'] ?? null, FILTER_VALIDATE_INT);
                $termNumber = filter_var($_POST['term_number'] ?? null, FILTER_VALIDATE_INT);
                $activitySchoolYear = trim((string)($_POST['school_year'] ?? ''));
                $gradeComponent = strtoupper(trim((string)($_POST['grade_component'] ?? '')));
                $termBasedItem = $activeTeacherTool === 'subject-scorebook' && $teacherClassRecordSchemaReady && array_key_exists('term_number', $_POST);
                $title = trim((string)($_POST['title'] ?? ''));
                $total = filter_var($_POST['total_points'] ?? null, FILTER_VALIDATE_FLOAT);
                $activityDate = trim((string)($_POST['activity_date'] ?? '')) ?: null;
                if ($termBasedItem && !$teacherClassRecordSchemaReady) throw new DomainException('Run database/migrate_teacher_class_record.sql before creating term-based activities.');
                if (!$termBasedItem && !$teacherScoreQuarterSchemaReady) throw new DomainException('Quarter-based score activities need a database update. Run database/migrate_teacher_score_quarters.sql first.');
                $check = $pdo->prepare("SELECT s.id FROM teacher_subjects s JOIN teacher_score_types t ON t.subject_id = s.id WHERE s.id = ? AND s.teacher_id = ? AND t.id = ? AND t.type_name NOT IN ('Exam', 'Other')");
                $check->execute([$subjectId, $user['id'], $typeId]);
                $periodValid = $termBasedItem
                    ? in_array($termNumber, [1, 2, 3], true) && preg_match('/\A20\d{2}-20\d{2}\z/', $activitySchoolYear) === 1 && in_array($gradeComponent, ['WW', 'PT', 'EX'], true)
                    : in_array($quarterNumber, [1, 2, 3, 4], true);
                if (!$check->fetch() || !$periodValid || $title === '' || mb_strlen($title) > 180 || $total === false || $total <= 0 || $total > 10000 || ($activityDate !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $activityDate))) throw new DomainException($termBasedItem ? 'Choose a term, school year, component, and assessment type, add an activity name, and enter a valid total score.' : 'Choose a subject, quarter, and assessment type, add an activity name, and enter a valid total score.');
                if ($termBasedItem && $activeTeacherTool === 'subject-scorebook' && teacher_subject_directory_schema_ready($pdo)) {
                    $classSubjectIds = teacher_subject_directory_subject_ids_for($pdo, (int)$user['id'], trim((string)($_POST['scorebook_grade'] ?? '')), trim((string)($_POST['scorebook_section'] ?? '')), $activitySchoolYear);
                    if ($classSubjectIds !== null && !in_array($subjectId, $classSubjectIds, true)) throw new DomainException('Choose a subject assigned to this class directory.');
                }
                if ($teacherAssessmentSectionsReady && $activeTeacherTool === 'subject-scorebook') {
                    $typeSections = teacher_assessment_type_sections($pdo, (int)$user['id'])[$typeId] ?? [];
                    if (!teacher_assessment_type_matches($typeSections, trim((string)($_POST['scorebook_grade'] ?? '')), trim((string)($_POST['scorebook_section'] ?? '')))) throw new DomainException('Choose an assessment type available for this class.');
                }
                if ($termBasedItem) {
                    $itemCheck = $pdo->prepare('SELECT id FROM teacher_score_items WHERE subject_id = ? AND score_type_id = ? AND term_number = ? AND school_year = ? AND title = ?');
                    $itemCheck->execute([$subjectId, $typeId, $termNumber, $activitySchoolYear, $title]);
                    if ($itemCheck->fetch()) throw new DomainException('That activity name already exists for this subject, assessment type, term, and school year.');
                    $stmt = $pdo->prepare('INSERT INTO teacher_score_items (teacher_id, subject_id, score_type_id, quarter_number, term_number, school_year, grade_component, title, total_points, activity_date) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$user['id'], $subjectId, $typeId, $termNumber, $activitySchoolYear, $gradeComponent, $title, $total, $activityDate]);
                    $message = 'Class Record activity added. Enter learner marks in the score grid.';
                    if ($activeTeacherTool === 'subject-scorebook') $redirectTarget = tab_url('teacher_subject_scorebook.php?' . http_build_query(['grade' => (string)($_POST['scorebook_grade'] ?? ''), 'section' => (string)($_POST['scorebook_section'] ?? ''), 'period' => (string)$termNumber, 'school_year' => $activitySchoolYear, 'subject' => (string)$subjectId]));
                } else {
                    $itemCheck = $pdo->prepare('SELECT id FROM teacher_score_items WHERE subject_id = ? AND score_type_id = ? AND quarter_number = ? AND title = ?');
                    $itemCheck->execute([$subjectId, $typeId, $quarterNumber, $title]);
                    if ($itemCheck->fetch()) throw new DomainException('That activity name already exists for this subject, assessment type, and quarter.');
                    $stmt = $pdo->prepare('INSERT INTO teacher_score_items (teacher_id, subject_id, score_type_id, quarter_number, title, total_points, activity_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$user['id'], $subjectId, $typeId, $quarterNumber, $title, $total, $activityDate]);
                    $message = 'Score activity added to your subject scorebook. You can now enter learner scores for it.';
                    if ($activeTeacherTool === 'subject-scorebook') $redirectTarget = tab_url('teacher_subject_scorebook.php?' . http_build_query(['grade' => (string)($_POST['scorebook_grade'] ?? ''), 'section' => (string)($_POST['scorebook_section'] ?? ''), 'period' => 'legacy-' . (string)$quarterNumber, 'subject' => (string)$subjectId]));
                }
            } elseif ($action === 'save_scorebook_result') {
                if ($activeTeacherTool !== 'subject-scorebook') throw new DomainException('Open the Class Record to record this result.');
                $scoreTarget = trim((string)($_POST['score_target'] ?? ''));
                [$scoreTargetKind, $scoreTargetId] = array_pad(explode(':', $scoreTarget, 2), 2, '');
                $targetId = ctype_digit($scoreTargetId) ? (int)$scoreTargetId : 0;
                $learnerId = (int)($_POST['learner_user_id'] ?? 0);
                $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_FLOAT);
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                $scorebookGrade = trim((string)($_POST['scorebook_grade'] ?? ''));
                $scorebookSection = trim((string)($_POST['scorebook_section'] ?? ''));
                $scorebookPeriod = trim((string)($_POST['scorebook_period'] ?? ''));
                $scorebookSchoolYear = trim((string)($_POST['scorebook_school_year'] ?? ''));
                $learnerCheck = $pdo->prepare("SELECT u.id FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.role = 'learner' AND u.status = 'active' AND lp.grade_level = ? AND lp.section_name = ?");
                $learnerCheck->execute([$learnerId, $scorebookGrade, $scorebookSection]);
                if (!$learnerCheck->fetch() || $score === false || $score < 0 || mb_strlen($remarks) > 500) throw new DomainException('Choose a learner in the selected class and enter a valid score and remarks.');

                if ($scoreTargetKind === 'assessment') {
                    $assessmentTermSelect = $teacherClassRecordSchemaReady ? 'a.term_number, a.school_year, a.grade_component, ' : '';
                    $assessmentBuilderStatusSelect = $teacherAssessmentStatusSchemaReady ? 'a.assessment_status, ' : '';
                    $assessmentCheck = $pdo->prepare("SELECT a.total_points, a.due_date, a.assessment_type, $assessmentBuilderStatusSelect$assessmentTermSelect lp.subject, lp.grade_level FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.id = ? AND a.teacher_id = ?");
                    $assessmentCheck->execute([$targetId, $user['id']]);
                    $classroomAssessment = $assessmentCheck->fetch();
                    if (!$classroomAssessment || ($teacherAssessmentStatusSchemaReady && (string)($classroomAssessment['assessment_status'] ?? '') !== 'published') || (string)$classroomAssessment['grade_level'] !== $scorebookGrade || (!empty($classroomAssessment['due_date']) && $classroomAssessment['due_date'] < date('Y-m-d')) || $score > (float)$classroomAssessment['total_points']) throw new DomainException('Choose a published, ongoing Classroom Tools assessment for the selected grade. The score must be within its total points.');
                    if (teacher_subject_directory_schema_ready($pdo)) {
                        $assessmentSubjectQuery = $pdo->prepare('SELECT id FROM teacher_subjects WHERE teacher_id = ? AND subject_name = ? LIMIT 1');
                        $assessmentSubjectQuery->execute([(int)$user['id'], (string)$classroomAssessment['subject']]);
                        $assessmentSubjectId = (int)($assessmentSubjectQuery->fetchColumn() ?: 0);
                        $classSubjectIds = teacher_subject_directory_subject_ids_for($pdo, (int)$user['id'], $scorebookGrade, $scorebookSection, $scorebookSchoolYear);
                        if ($classSubjectIds !== null && ($assessmentSubjectId < 1 || !in_array($assessmentSubjectId, $classSubjectIds, true))) throw new DomainException('That assessment subject is not assigned to the selected class directory.');
                    }
                    if ($teacherClassRecordSchemaReady && ($scorebookPeriod === 'legacy' || str_starts_with($scorebookPeriod, 'legacy-'))) {
                        if ($scorebookPeriod !== 'legacy') throw new DomainException('Classroom Tools assessments are not assigned to a legacy quarter. Choose the full Legacy records period.');
                        if (!empty($classroomAssessment['term_number'])) throw new DomainException('Choose an assessment assigned to the selected Class Record period.');
                    } elseif ($teacherClassRecordSchemaReady && ((int)($classroomAssessment['term_number'] ?? 0) !== (int)$scorebookPeriod || (string)($classroomAssessment['school_year'] ?? '') !== $scorebookSchoolYear)) {
                        throw new DomainException('Choose an assessment assigned to the selected Class Record term and school year.');
                    }

                    if ($teacherAssessmentSectionsReady) {
                        $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomAssessment['assessment_type']);
                        $matchingTypes = $pdo->prepare('SELECT t.id FROM teacher_score_types t JOIN teacher_subjects s ON s.id = t.subject_id WHERE t.teacher_id = ? AND LOWER(s.subject_name) = LOWER(?) AND LOWER(t.type_name) = LOWER(?)');
                        $matchingTypes->execute([$user['id'], $classroomAssessment['subject'], $assessmentTypeLabel]);
                        $matchingTypeIds = array_map('intval', $matchingTypes->fetchAll(PDO::FETCH_COLUMN));
                        if ($matchingTypeIds) {
                            $typeSections = teacher_assessment_type_sections($pdo, (int)$user['id']);
                            $matchingClass = false;
                            $hasSharedType = false;
                            foreach ($matchingTypeIds as $matchingTypeId) {
                                $sections = $typeSections[$matchingTypeId] ?? [];
                                if (!$sections) $hasSharedType = true;
                                if (isset($sections[teacher_subject_section_key($scorebookGrade, $scorebookSection)])) $matchingClass = true;
                            }
                            if (!$hasSharedType && !$matchingClass) throw new DomainException('That Classroom Tools assessment is not assigned to the selected class.');
                        }
                    }

                    $saveResult = $pdo->prepare('INSERT INTO assessment_scores (assessment_id, learner_user_id, score, remarks, recorded_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), remarks = VALUES(remarks), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                    $saveResult->execute([$targetId, $learnerId, $score, $remarks ?: null, $user['id']]);
                    $message = 'Learner score saved to the Classroom Tools assessment.';
                } elseif ($scoreTargetKind === 'activity') {
                    $itemTermSelect = $teacherClassRecordSchemaReady ? ', term_number, school_year, grade_component, quarter_number' : '';
                    $itemCheck = $pdo->prepare("SELECT total_points, subject_id, score_type_id$itemTermSelect FROM teacher_score_items WHERE id = ? AND teacher_id = ?");
                    $itemCheck->execute([$targetId, $user['id']]);
                    $scoreItem = $itemCheck->fetch();
                    if (!$scoreItem || $score > (float)$scoreItem['total_points']) throw new DomainException('Choose a subject activity for the selected class. The score must be within its total points.');
                    if (teacher_subject_directory_schema_ready($pdo)) {
                        $classSubjectIds = teacher_subject_directory_subject_ids_for($pdo, (int)$user['id'], $scorebookGrade, $scorebookSection, $scorebookSchoolYear);
                        if ($classSubjectIds !== null && !in_array((int)$scoreItem['subject_id'], $classSubjectIds, true)) throw new DomainException('That subject activity is not assigned to the selected class directory.');
                    }
                    if ($teacherClassRecordSchemaReady && ($scorebookPeriod === 'legacy' || str_starts_with($scorebookPeriod, 'legacy-'))) {
                        $periodQuarter = preg_match('/\Alegacy-([1-4])\z/', $scorebookPeriod, $legacyQuickPeriod) === 1 ? (int)$legacyQuickPeriod[1] : 0;
                        if (!empty($scoreItem['term_number']) || ($periodQuarter > 0 && (int)($scoreItem['quarter_number'] ?? 0) !== $periodQuarter)) throw new DomainException('Choose an activity assigned to the selected legacy period.');
                    } elseif ($teacherClassRecordSchemaReady && ((int)($scoreItem['term_number'] ?? 0) !== (int)$scorebookPeriod || (string)($scoreItem['school_year'] ?? '') !== $scorebookSchoolYear)) {
                        throw new DomainException('Choose an activity assigned to the selected Class Record term and school year.');
                    }
                    if ($teacherAssessmentSectionsReady) {
                        $typeSections = teacher_assessment_type_sections($pdo, (int)$user['id'])[(int)$scoreItem['score_type_id']] ?? [];
                        if (!teacher_assessment_type_matches($typeSections, $scorebookGrade, $scorebookSection)) throw new DomainException('This subject activity is assigned to a different class.');
                    }
                    $saveResult = $pdo->prepare('INSERT INTO teacher_score_records (score_item_id, learner_user_id, score, remarks, recorded_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), remarks = VALUES(remarks), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                    $saveResult->execute([$targetId, $learnerId, $score, $remarks ?: null, $user['id']]);
                    $message = 'Learner score saved to the selected subject activity.';
                } else {
                    throw new DomainException('Choose an assessment or subject activity first.');
                }
                $redirectTarget = tab_url('teacher_subject_scorebook.php?' . http_build_query(['grade' => $scorebookGrade, 'section' => $scorebookSection, 'period' => $scorebookPeriod, 'school_year' => $scorebookSchoolYear, 'subject' => (string)($_POST['scorebook_subject'] ?? '')]));
            } elseif ($action === 'save_scorebook_matrix') {
                if ($activeTeacherTool !== 'subject-scorebook') throw new DomainException('Open the Class Record to save class scores.');
                $scorebookGrade = trim((string)($_POST['scorebook_grade'] ?? ''));
                $scorebookSection = trim((string)($_POST['scorebook_section'] ?? ''));
                $scorebookSubjectId = filter_var($_POST['scorebook_subject'] ?? null, FILTER_VALIDATE_INT);
                $scorebookPeriod = trim((string)($_POST['scorebook_period'] ?? ''));
                $scorebookSchoolYear = trim((string)($_POST['scorebook_school_year'] ?? ''));
                if ($scorebookSubjectId !== false && (int)$scorebookSubjectId > 0 && teacher_subject_directory_schema_ready($pdo)) {
                    $classSubjectIds = teacher_subject_directory_subject_ids_for($pdo, (int)$user['id'], $scorebookGrade, $scorebookSection, $scorebookSchoolYear);
                    if ($classSubjectIds !== null && !in_array((int)$scorebookSubjectId, $classSubjectIds, true)) throw new DomainException('Choose a subject assigned to this class directory.');
                }
                $legacyPeriodMatch = [];
                $scorebookLegacyMode = $scorebookPeriod === 'legacy' || preg_match('/\Alegacy-([1-4])\z/', $scorebookPeriod, $legacyPeriodMatch) === 1;
                $scorebookQuarter = isset($legacyPeriodMatch[1]) ? (int)$legacyPeriodMatch[1] : null;
                if ($scorebookPeriod === '' && trim((string)($_POST['scorebook_quarter'] ?? '')) !== '') {
                    $legacyQuarter = filter_var($_POST['scorebook_quarter'], FILTER_VALIDATE_INT);
                    if (in_array($legacyQuarter, [1, 2, 3, 4], true)) { $scorebookLegacyMode = true; $scorebookQuarter = (int)$legacyQuarter; }
                }
                $matrixJson = (string)($_POST['matrix_json'] ?? '');
                $matrixRows = json_decode($matrixJson, true);
                $periodValid = $teacherClassRecordSchemaReady
                    ? ($scorebookLegacyMode || (in_array((int)$scorebookPeriod, [1, 2, 3], true) && preg_match('/\A20\d{2}-20\d{2}\z/', $scorebookSchoolYear) === 1))
                    : ($scorebookLegacyMode || $scorebookPeriod === '');
                if ($scorebookGrade === '' || $scorebookSection === '' || $scorebookSubjectId === false || $scorebookSubjectId < 1 || !$periodValid || !is_array($matrixRows) || count($matrixRows) > 5000 || strlen($matrixJson) > 500000) {
                    throw new DomainException('Choose a valid class and subject, then try saving the score grid again.');
                }
                $subjectCheck = $pdo->prepare('SELECT id FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
                $subjectCheck->execute([(int)$scorebookSubjectId, $user['id']]);
                if (!$subjectCheck->fetchColumn()) throw new DomainException('Choose one of your subjects before saving class scores.');

                $scorePairs = [];
                $itemIds = [];
                $classroomAssessmentIds = [];
                $learnerIds = [];
                foreach ($matrixRows as $matrixRow) {
                    if (!is_array($matrixRow)) throw new DomainException('The score grid contains an invalid cell. Refresh the page and try again.');
                    $source = (string)($matrixRow['source'] ?? 'activity');
                    $itemId = filter_var($matrixRow['activity_id'] ?? null, FILTER_VALIDATE_INT);
                    $learnerId = filter_var($matrixRow['learner_id'] ?? null, FILTER_VALIDATE_INT);
                    $rawScore = $matrixRow['score'] ?? null;
                    if (!in_array($source, ['activity', 'classroom'], true) || $itemId === false || $itemId < 1 || $learnerId === false || $learnerId < 1 || (!is_string($rawScore) && !is_numeric($rawScore) && $rawScore !== null)) throw new DomainException('The score grid contains an invalid cell. Refresh the page and try again.');
                    $pairKey = $source . ':' . $itemId . ':' . $learnerId;
                    if (isset($scorePairs[$pairKey])) throw new DomainException('The score grid contains a duplicate cell. Refresh the page and try again.');
                    $scorePairs[$pairKey] = ['source' => $source, 'activity_id' => (int)$itemId, 'learner_id' => (int)$learnerId, 'score' => $rawScore === null ? '' : trim((string)$rawScore)];
                    if ($source === 'classroom') $classroomAssessmentIds[(int)$itemId] = (int)$itemId;
                    else $itemIds[(int)$itemId] = (int)$itemId;
                    $learnerIds[(int)$learnerId] = (int)$learnerId;
                }
                if (!$scorePairs) throw new DomainException('There are no score cells to save.');

                $allowedItems = [];
                if ($itemIds) {
                    $itemMarks = implode(',', array_fill(0, count($itemIds), '?'));
                    $itemPeriodSql = '';
                    $itemPeriodParams = [];
                    if ($teacherClassRecordSchemaReady) {
                        if ($scorebookLegacyMode) {
                            $itemPeriodSql = ' AND i.term_number IS NULL' . ($scorebookQuarter !== null ? ' AND i.quarter_number = ?' : '');
                            if ($scorebookQuarter !== null) $itemPeriodParams[] = $scorebookQuarter;
                        } else {
                            $itemPeriodSql = ' AND i.term_number = ? AND i.school_year = ?';
                            $itemPeriodParams = [(int)$scorebookPeriod, $scorebookSchoolYear];
                        }
                    } elseif ($scorebookQuarter !== null) {
                        $itemPeriodSql = ' AND i.quarter_number = ?';
                        $itemPeriodParams[] = $scorebookQuarter;
                    }
                    $itemQuery = $pdo->prepare("SELECT i.id, i.total_points, i.score_type_id FROM teacher_score_items i WHERE i.teacher_id = ? AND i.subject_id = ? AND i.id IN ($itemMarks)$itemPeriodSql");
                    $itemParams = [$user['id'], (int)$scorebookSubjectId, ...array_values($itemIds)];
                    array_push($itemParams, ...$itemPeriodParams);
                    $itemQuery->execute($itemParams);
                    foreach ($itemQuery->fetchAll() as $itemRow) $allowedItems['activity:' . (int)$itemRow['id']] = $itemRow;
                    if (count($allowedItems) !== count($itemIds)) throw new DomainException('One or more activities do not belong to this subject, quarter, or teacher. Refresh the page and try again.');
                }
                if ($classroomAssessmentIds) {
                    $subjectNameQuery = $pdo->prepare('SELECT subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
                    $subjectNameQuery->execute([(int)$scorebookSubjectId, $user['id']]);
                    $selectedSubjectName = (string)$subjectNameQuery->fetchColumn();
                    $assessmentMarks = implode(',', array_fill(0, count($classroomAssessmentIds), '?'));
                    $assessmentPeriodSql = '';
                    $assessmentPeriodParams = [];
                    if ($teacherClassRecordSchemaReady) {
                        if ($scorebookLegacyMode) $assessmentPeriodSql = ' AND a.term_number IS NULL' . ($scorebookQuarter !== null ? ' AND 1 = 0' : '');
                        else { $assessmentPeriodSql = ' AND a.term_number = ? AND a.school_year = ?'; $assessmentPeriodParams = [(int)$scorebookPeriod, $scorebookSchoolYear]; }
                    }
                    $assessmentBuilderStatusSelect = $teacherAssessmentStatusSchemaReady ? ', a.assessment_status' : '';
                    $assessmentQuery = $pdo->prepare("SELECT a.id, a.total_points, a.assessment_type$assessmentBuilderStatusSelect, lp.subject, lp.grade_level FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.teacher_id = ? AND lp.grade_level = ? AND LOWER(lp.subject) = LOWER(?) AND a.id IN ($assessmentMarks)$assessmentPeriodSql");
                    $assessmentQuery->execute([$user['id'], $scorebookGrade, $selectedSubjectName, ...array_values($classroomAssessmentIds), ...$assessmentPeriodParams]);
                    foreach ($assessmentQuery->fetchAll() as $assessmentRow) if (!$teacherAssessmentStatusSchemaReady || (string)($assessmentRow['assessment_status'] ?? '') === 'published') $allowedItems['classroom:' . (int)$assessmentRow['id']] = $assessmentRow;
                    if (count($allowedItems) !== count($itemIds) + count($classroomAssessmentIds)) throw new DomainException('One or more Classroom Tools assessments do not belong to this subject, class, or teacher. Refresh the page and try again.');
                }

                $learnerMarks = implode(',', array_fill(0, count($learnerIds), '?'));
                $learnerQuery = $pdo->prepare("SELECT u.id FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.role = 'learner' AND u.status = 'active' AND lp.grade_level = ? AND lp.section_name = ? AND u.id IN ($learnerMarks)");
                $learnerQuery->execute([$scorebookGrade, $scorebookSection, ...array_values($learnerIds)]);
                $allowedLearners = array_fill_keys(array_map('intval', $learnerQuery->fetchAll(PDO::FETCH_COLUMN)), true);
                if (count($allowedLearners) !== count($learnerIds)) throw new DomainException('One or more learners are outside the selected class roster. Refresh the page and try again.');

                $typeSections = $teacherAssessmentSectionsReady ? teacher_assessment_type_sections($pdo, (int)$user['id']) : [];
                $matchingAssessmentTypeQuery = $pdo->prepare('SELECT t.id FROM teacher_score_types t JOIN teacher_subjects s ON s.id = t.subject_id WHERE t.teacher_id = ? AND LOWER(s.subject_name) = LOWER(?) AND LOWER(t.type_name) = LOWER(?)');
                $assessmentSectionCache = [];
                foreach ($scorePairs as $pair) {
                    $item = $allowedItems[$pair['source'] . ':' . $pair['activity_id']];
                    if ($pair['source'] === 'activity' && $teacherAssessmentSectionsReady && !teacher_assessment_type_matches($typeSections[(int)$item['score_type_id']] ?? [], $scorebookGrade, $scorebookSection)) throw new DomainException('An activity in this grid is assigned to another class. Refresh the page and try again.');
                    if ($pair['source'] === 'classroom' && $teacherAssessmentSectionsReady) {
                        $assessmentId = $pair['activity_id'];
                        if (!array_key_exists($assessmentId, $assessmentSectionCache)) {
                            $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$item['assessment_type']);
                            $matchingAssessmentTypeQuery->execute([$user['id'], $item['subject'], $assessmentTypeLabel]);
                            $matchingTypeIds = array_map('intval', $matchingAssessmentTypeQuery->fetchAll(PDO::FETCH_COLUMN));
                            $hasSharedAssessmentType = false;
                            $assessmentClassMatches = false;
                            foreach ($matchingTypeIds as $matchingTypeId) {
                                $sections = $typeSections[$matchingTypeId] ?? [];
                                if (!$sections) $hasSharedAssessmentType = true;
                                if (isset($sections[teacher_subject_section_key($scorebookGrade, $scorebookSection)])) $assessmentClassMatches = true;
                            }
                            $assessmentSectionCache[$assessmentId] = !$matchingTypeIds || $hasSharedAssessmentType || $assessmentClassMatches;
                        }
                        if (!$assessmentSectionCache[$assessmentId]) throw new DomainException('A Classroom Tools assessment in this grid is assigned to another class. Refresh the page and try again.');
                    }
                    if ($pair['score'] !== '') {
                        $score = filter_var($pair['score'], FILTER_VALIDATE_FLOAT);
                        if ($score === false || $score < 0 || $score > (float)$item['total_points']) throw new DomainException('Each score must be between zero and its activity or assessment total points.');
                    }
                }

                $pdo->beginTransaction();
                try {
                    $saveActivityScore = $pdo->prepare('INSERT INTO teacher_score_records (score_item_id, learner_user_id, score, recorded_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                    $clearActivityScore = $pdo->prepare('DELETE FROM teacher_score_records WHERE score_item_id = ? AND learner_user_id = ?');
                    $saveClassroomScore = $pdo->prepare('INSERT INTO assessment_scores (assessment_id, learner_user_id, score, recorded_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                    $clearClassroomScore = $pdo->prepare('DELETE FROM assessment_scores WHERE assessment_id = ? AND learner_user_id = ?');
                    $savedCount = 0;
                    $clearedCount = 0;
                    foreach ($scorePairs as $pair) {
                        if ($pair['score'] === '') {
                            $clearQuery = $pair['source'] === 'classroom' ? $clearClassroomScore : $clearActivityScore;
                            $clearQuery->execute([$pair['activity_id'], $pair['learner_id']]);
                            $clearedCount += $clearQuery->rowCount();
                            continue;
                        }
                        $saveQuery = $pair['source'] === 'classroom' ? $saveClassroomScore : $saveActivityScore;
                        $saveQuery->execute([$pair['activity_id'], $pair['learner_id'], (float)$pair['score'], $user['id']]);
                        $savedCount++;
                    }
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
                $message = $savedCount . ' score' . ($savedCount === 1 ? '' : 's') . ' saved' . ($clearedCount ? '; ' . $clearedCount . ' score' . ($clearedCount === 1 ? '' : 's') . ' cleared.' : '.');
                $redirectTarget = tab_url('teacher_subject_scorebook.php?' . http_build_query(['grade' => $scorebookGrade, 'section' => $scorebookSection, 'period' => $scorebookPeriod !== '' ? $scorebookPeriod : ($scorebookQuarter !== null ? 'legacy-' . $scorebookQuarter : 'legacy'), 'school_year' => $scorebookSchoolYear, 'subject' => (string)(int)$scorebookSubjectId]) . '#class-record');
            } elseif ($action === 'save_subject_score') {
                $itemId = (int)($_POST['score_item_id'] ?? 0);
                $learnerId = (int)($_POST['learner_user_id'] ?? 0);
                $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_FLOAT);
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                $check = $pdo->prepare('SELECT total_points, score_type_id FROM teacher_score_items WHERE id = ? AND teacher_id = ?');
                $check->execute([$itemId, $user['id']]);
                $item = $check->fetch();
                if ($activeTeacherTool === 'subject-scorebook') {
                    $scorebookGrade = trim((string)($_POST['scorebook_grade'] ?? ''));
                    $scorebookSection = trim((string)($_POST['scorebook_section'] ?? ''));
                    $learnerCheck = $pdo->prepare("SELECT u.id FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.role = 'learner' AND u.status = 'active' AND lp.grade_level = ? AND lp.section_name = ?");
                    $learnerCheck->execute([$learnerId, $scorebookGrade, $scorebookSection]);
                } else {
                    $learnerCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'learner' AND status = 'active'");
                    $learnerCheck->execute([$learnerId]);
                }
                if (!$item || !$learnerCheck->fetch() || $score === false || $score < 0 || $score > (float)$item['total_points'] || mb_strlen($remarks) > 500) throw new DomainException('Choose your score activity and an active learner. The score must be within the activity total.');
                if ($teacherAssessmentSectionsReady) {
                    $typeSections = teacher_assessment_type_sections($pdo, (int)$user['id'])[(int)$item['score_type_id']] ?? [];
                    $profileQuery = $pdo->prepare('SELECT grade_level, section_name FROM learner_profiles WHERE user_id = ?');
                    $profileQuery->execute([$learnerId]);
                    $profile = $profileQuery->fetch();
                    if (!teacher_assessment_type_matches($typeSections, (string)($profile['grade_level'] ?? ''), (string)($profile['section_name'] ?? ''))) throw new DomainException('This assessment type is assigned to a different class.');
                }
                $stmt = $pdo->prepare('INSERT INTO teacher_score_records (score_item_id, learner_user_id, score, remarks, recorded_by) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), remarks = VALUES(remarks), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                $stmt->execute([$itemId, $learnerId, $score, $remarks ?: null, $user['id']]);
                $message = 'Learner score saved to the selected subject scorebook.';
                if ($activeTeacherTool === 'subject-scorebook') $redirectTarget = tab_url('teacher_subject_scorebook.php?' . http_build_query(['grade' => $scorebookGrade, 'section' => $scorebookSection, 'quarter' => (string)($_POST['scorebook_quarter'] ?? ''), 'subject' => (string)($_POST['scorebook_subject'] ?? '')]));
            } elseif ($action === 'add_lesson') {
                $title = trim((string)($_POST['title'] ?? ''));
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $subjectCheck = $pdo->prepare('SELECT subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
                $subjectCheck->execute([$subjectId, $user['id']]);
                $subject = (string)($subjectCheck->fetchColumn() ?: '');
                $grade = trim((string)($_POST['grade_level'] ?? ''));
                $topic = trim((string)($_POST['topic'] ?? ''));
                $objectives = trim((string)($_POST['objectives'] ?? ''));
                $lessonDate = (string)($_POST['lesson_date'] ?? '');
                $curriculum = matatag_kinder_lesson_submission($pdo, $grade, $_POST, $curriculumSchemaReady);
                if ($title === '' || $subject === '' || $grade === '' || $topic === '' || $objectives === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $lessonDate)) throw new DomainException('Complete each lesson plan field with a valid lesson date.');
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('INSERT INTO lesson_plans (teacher_id, title, subject, grade_level, topic, objectives, lesson_date) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$user['id'], $title, $subject, $grade, $topic, $objectives, $lessonDate]);
                    $lessonPlanId = (int)$pdo->lastInsertId();
                    if ($curriculumSchemaReady) matatag_kinder_save_lesson_targets($pdo, $lessonPlanId, $curriculum);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
                $message = $curriculum !== null ? 'Kindergarten lesson plan saved with its selected curriculum competencies.' : 'Lesson plan added. Assessments can now be linked to its topics and objectives.';
            } elseif ($action === 'update_lesson') {
                $lessonId = (int)($_POST['lesson_plan_id'] ?? 0);
                $title = trim((string)($_POST['title'] ?? ''));
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $subjectCheck = $pdo->prepare('SELECT subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
                $subjectCheck->execute([$subjectId, $user['id']]);
                $subject = (string)($subjectCheck->fetchColumn() ?: '');
                $grade = trim((string)($_POST['grade_level'] ?? ''));
                $topic = trim((string)($_POST['topic'] ?? ''));
                $objectives = trim((string)($_POST['objectives'] ?? ''));
                $lessonDate = (string)($_POST['lesson_date'] ?? '');
                $curriculum = matatag_kinder_lesson_submission($pdo, $grade, $_POST, $curriculumSchemaReady);
                $check = $pdo->prepare('SELECT id FROM lesson_plans WHERE id = ? AND teacher_id = ?');
                $check->execute([$lessonId, $user['id']]);
                if (!$check->fetch() || $title === '' || $subject === '' || $grade === '' || $topic === '' || $objectives === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $lessonDate)) throw new DomainException('Complete each lesson plan field with a valid lesson date.');
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('UPDATE lesson_plans SET title = ?, subject = ?, grade_level = ?, topic = ?, objectives = ?, lesson_date = ? WHERE id = ? AND teacher_id = ?');
                    $stmt->execute([$title, $subject, $grade, $topic, $objectives, $lessonDate, $lessonId, $user['id']]);
                    teacher_lesson_plan_topic_sync_primary($pdo, (int)$user['id'], $lessonId, $topic);
                    if ($curriculumSchemaReady) matatag_kinder_save_lesson_targets($pdo, $lessonId, $curriculum);
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $exception;
                }
                $linked = $pdo->prepare('SELECT id, total_points FROM assessments WHERE lesson_plan_id = ? AND teacher_id = ?');
                $linked->execute([$lessonId, $user['id']]);
                foreach ($linked->fetchAll() as $assessment) regenerate_assessment_items($pdo, (int)$assessment['id'], $topic, $objectives, (float)$assessment['total_points']);
                $message = 'Lesson plan saved. Generated prompts were refreshed; questions written manually or drafted with Gemini were preserved.';
            } elseif ($action === 'save_assessment_builder') {
                if ($activeTeacherTool !== 'classroom-tasks' && !$isLegacyAssessmentWorkspace) throw new DomainException('Open Assignments & Projects to save an assessment.');
                if (!$teacherAssessmentBuilderSchemaReady || !$assessmentPassingScoreSchemaReady) throw new DomainException('Apply database/migrate_teacher_assessment_builder.sql and database/migrate_assessment_passing_score.sql before saving manually authored assessments.');
                $normalized = teacher_assessment_builder_normalize_items($_POST);
                $lessonId = max(0, (int)($_POST['lesson_plan_id'] ?? 0));
                $assessmentId = max(0, (int)($_POST['assessment_id'] ?? 0));
                $title = trim((string)($_POST['title'] ?? ''));
                $type = (string)($_POST['assessment_type'] ?? 'quiz');
                $phase = (string)($_POST['assessment_phase'] ?? 'practice');
                $description = trim((string)($_POST['description'] ?? ''));
                $dueDate = trim((string)($_POST['due_date'] ?? ''));
                $dueDate = $dueDate !== '' ? $dueDate : null;
                $passingScore = filter_var($_POST['passing_score'] ?? null, FILTER_VALIDATE_FLOAT);
                $publishNow = (string)($_POST['assessment_status'] ?? 'draft') === 'published';
                $status = $publishNow ? 'published' : 'draft';
                $tosId = max(0, (int)($_POST['teacher_term_tos_id'] ?? 0));
                $recordTerm = filter_var($_POST['term_number'] ?? null, FILTER_VALIDATE_INT);
                $recordSchoolYear = trim((string)($_POST['school_year'] ?? ''));
                $recordComponent = strtoupper(trim((string)($_POST['grade_component'] ?? 'WW')));
                $checkLesson = $pdo->prepare('SELECT id, subject, grade_level, topic FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1');
                $checkLesson->execute([$lessonId, (int)$user['id']]);
                $lesson = $checkLesson->fetch();
                $validType = teacher_assessment_option_value_is_valid($pdo, (int)$user['id'], 'type', $type);
                $validPhase = teacher_assessment_option_value_is_valid($pdo, (int)$user['id'], 'phase', $phase);
                $classRecordMetadataValid = !$teacherClassRecordSchemaReady || (in_array($recordTerm, [1, 2, 3], true) && preg_match('/\A20\d{2}-20\d{2}\z/', $recordSchoolYear) === 1 && in_array($recordComponent, ['WW', 'PT', 'EX'], true));
                $parsedDueDate = $dueDate === null ? null : DateTime::createFromFormat('!Y-m-d', $dueDate);
                $validDueDate = $dueDate === null || ($parsedDueDate instanceof DateTime && $parsedDueDate->format('Y-m-d') === $dueDate);
                if (!$lesson) throw new DomainException('Choose one of your lesson plans for this assessment.');
                if ($title === '') throw new DomainException('Enter a title for this assessment.');
                if (mb_strlen($title, 'UTF-8') > 180) throw new DomainException('Assessment titles must be 180 characters or fewer.');
                if (!$validType) throw new DomainException('Choose a valid assessment type.');
                if (!$validPhase) throw new DomainException('Choose a valid assessment phase.');
                if (!$classRecordMetadataValid) throw new DomainException('Choose a valid school year, term, and Class Record component.');
                if (!$validDueDate) throw new DomainException('Choose a valid due date or leave the due date blank.');
                if ($normalized['total_points'] > 10000) throw new DomainException('The question points total cannot exceed 10,000.');
                if ($passingScore === false || $passingScore < 0) throw new DomainException('Enter a passing score of zero or higher.');
                if ($passingScore > $normalized['total_points']) throw new DomainException('Passing score cannot exceed the assessment total of ' . number_format((float)$normalized['total_points'], 2) . ' points.');

                if ($tosId > 0) {
                    if (!teacher_term_tos_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_term_tos.sql before linking an assessment to a saved TOS.');
                    $tosQuery = $pdo->prepare('SELECT tos_json FROM teacher_term_tos WHERE id = ? AND teacher_id = ? LIMIT 1');
                    $tosQuery->execute([$tosId, (int)$user['id']]);
                    $tosData = json_decode((string)($tosQuery->fetchColumn() ?: ''), true);
                    $tosPlanIds = is_array($tosData['lessonPlanIds'] ?? null) ? array_map('intval', $tosData['lessonPlanIds']) : [];
                    if (!in_array($lessonId, $tosPlanIds, true)) throw new DomainException('Choose a lesson plan that is included in the selected Table of Specifications.');
                }
                $tosAssignmentFlow = (string)($_POST['tos_assignment_flow'] ?? '') === '1';
                if ($tosAssignmentFlow && $tosId < 1) throw new DomainException('Keep the saved TOS linked while preparing its learner assignment.');
                $postedDeliveryClassIds = is_array($_POST['class_ids'] ?? null) ? $_POST['class_ids'] : [];
                if ($publishNow && $tosAssignmentFlow) {
                    if (!learner_assessment_delivery_schema_ready($pdo)) throw new DomainException('Apply database/migrate_learner_assessment_delivery.sql before publishing this TOS assessment to learners.');
                    $selectedDeliveryClassIds = array_filter($postedDeliveryClassIds, static fn($classId): bool => filter_var($classId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false);
                    if (!$selectedDeliveryClassIds) throw new DomainException('Choose at least one class before publishing this TOS assessment to learners.');
                }

                $existing = null;
                $maxScore = 0.0;
                if ($assessmentId > 0) {
                    $existingQuery = $pdo->prepare('SELECT id, lesson_plan_id FROM assessments WHERE id = ? AND teacher_id = ? LIMIT 1');
                    $existingQuery->execute([$assessmentId, (int)$user['id']]);
                    $existing = $existingQuery->fetch();
                    if (!$existing) throw new DomainException('That assessment is no longer available in your account.');
                    $scoreCountQuery = $pdo->prepare('SELECT COUNT(*) FROM assessment_scores WHERE assessment_id = ?');
                    $scoreCountQuery->execute([$assessmentId]);
                    if ((int)$scoreCountQuery->fetchColumn() > 0) throw new DomainException('This assessment already has learner results, so its questions are locked. Create a new assessment to preserve those records.');
                    if (learner_assessment_delivery_schema_ready($pdo)) {
                        $attemptCountQuery = $pdo->prepare('SELECT COUNT(*) FROM learner_assessment_attempts WHERE assessment_id = ?');
                        $attemptCountQuery->execute([$assessmentId]);
                        if ((int)$attemptCountQuery->fetchColumn() > 0) throw new DomainException('Learners have saved answers for this assessment, so its questions are locked. Create a new assessment to preserve their drafts and submissions.');
                    }
                    $scoreQuery = $pdo->prepare('SELECT COALESCE(MAX(score), 0) FROM assessment_scores WHERE assessment_id = ?');
                    $scoreQuery->execute([$assessmentId]);
                    $maxScore = (float)$scoreQuery->fetchColumn();
                    if ($normalized['total_points'] < $maxScore) throw new DomainException('The question total cannot be lower than a learner score already recorded for this assessment.');
                }

                $assessmentResourceChanges = ['delete' => [], 'created' => []];
                $pdo->beginTransaction();
                try {
                    if ($assessmentId > 0) {
                        $updates = ['lesson_plan_id = ?', 'assessment_type = ?', 'title = ?', 'description = ?', 'total_points = ?', 'passing_score = ?', 'due_date = ?', 'assessment_status = ?', 'teacher_term_tos_id = ?'];
                        $params = [$lessonId, $type];
                        if (teacher_assessment_phase_schema_ready($pdo)) { array_splice($updates, 2, 0, ['assessment_phase = ?']); $params[] = $phase; }
                        array_push($params, $title, $description !== '' ? $description : null, $normalized['total_points'], $passingScore, $dueDate, $status, $tosId > 0 ? $tosId : null);
                        if ($teacherClassRecordSchemaReady) { $updates[] = 'term_number = ?'; $updates[] = 'school_year = ?'; $updates[] = 'grade_component = ?'; array_push($params, $recordTerm, $recordSchoolYear, $recordComponent); }
                        array_push($params, $assessmentId, (int)$user['id']);
                        $saveAssessment = $pdo->prepare('UPDATE assessments SET ' . implode(', ', $updates) . ' WHERE id = ? AND teacher_id = ?');
                        $saveAssessment->execute($params);
                    } else {
                        $columns = ['teacher_id', 'lesson_plan_id', 'assessment_type'];
                        $values = ['?', '?', '?'];
                        $params = [(int)$user['id'], $lessonId, $type];
                        if (teacher_assessment_phase_schema_ready($pdo)) { $columns[] = 'assessment_phase'; $values[] = '?'; $params[] = $phase; }
                        array_push($columns, 'title', 'description', 'total_points', 'passing_score', 'due_date', 'assessment_status', 'teacher_term_tos_id');
                        array_push($values, '?', '?', '?', '?', '?', '?', '?');
                        array_push($params, $title, $description !== '' ? $description : null, $normalized['total_points'], $passingScore, $dueDate, $status, $tosId > 0 ? $tosId : null);
                        if ($teacherClassRecordSchemaReady) { array_push($columns, 'term_number', 'school_year', 'grade_component'); array_push($values, '?', '?', '?'); array_push($params, $recordTerm, $recordSchoolYear, $recordComponent); }
                        $saveAssessment = $pdo->prepare('INSERT INTO assessments (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ')');
                        $saveAssessment->execute($params);
                        $assessmentId = (int)$pdo->lastInsertId();
                    }
                    teacher_assessment_builder_save_items($pdo, $assessmentId, $normalized['items']);
                    teacher_assessment_delivery_save_targets($pdo, $assessmentId, (int)$user['id'], $lessonId, $postedDeliveryClassIds);
                    $assessmentResourceChanges = teacher_work_resources_persist(
                        $pdo,
                        'assessment',
                        $assessmentId,
                        (int)$user['id'],
                        $_POST['resources'] ?? [],
                        trim((string)($_POST['video_upload_token'] ?? '')),
                        (int)($_POST['remove_video'] ?? 0) === 1,
                        $_FILES['resource_files'] ?? null,
                        $_POST['remove_resource_ids'] ?? []
                    );
                    $pdo->commit();
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    foreach ($assessmentResourceChanges['created'] as $object) teacher_work_resource_storage_delete($object);
                    throw $exception;
                }
                foreach ($assessmentResourceChanges['delete'] as $object) teacher_work_resource_storage_delete($object);
                $message = $publishNow ? 'Assessment published and added to your Class Record.' : 'Assessment saved as a draft.';
                $redirectTarget = tab_url('teacher_assignments.php?' . http_build_query(['section' => 'assessment', 'assessment_id' => $assessmentId]));
            } elseif ($action === 'publish_assessment_builder') {
                if (($activeTeacherTool !== 'classroom-tasks' && !$isLegacyAssessmentWorkspace) || !$teacherAssessmentBuilderSchemaReady) throw new DomainException('Open Assignments & Projects after applying its database migration.');
                $assessmentId = max(0, (int)($_POST['assessment_id'] ?? 0));
                $publishCheck = $pdo->prepare('SELECT (SELECT COUNT(*) FROM assessment_items i WHERE i.assessment_id = a.id) item_count FROM assessments a WHERE a.id = ? AND a.teacher_id = ? LIMIT 1');
                $publishCheck->execute([$assessmentId, (int)$user['id']]);
                $itemCount = $publishCheck->fetchColumn();
                if ($itemCount === false || (int)$itemCount < 1) throw new DomainException('Add at least one question before publishing this assessment.');
                $publish = $pdo->prepare("UPDATE assessments SET assessment_status = 'published' WHERE id = ? AND teacher_id = ?");
                $publish->execute([$assessmentId, (int)$user['id']]);
                $message = 'Assessment published and added to your Class Record.';
                $redirectTarget = tab_url('teacher_assignments.php?' . http_build_query(['section' => 'assessment', 'assessment_id' => $assessmentId]));
            } elseif ($action === 'add_assessment') {
                if (!$assessmentPassingScoreSchemaReady) throw new DomainException('Apply database/migrate_assessment_passing_score.sql to enable passing scores.');
                $lessonId = (int)($_POST['lesson_plan_id'] ?? 0);
                $title = trim((string)($_POST['title'] ?? ''));
                $type = (string)($_POST['assessment_type'] ?? 'quiz');
                $phase = (string)($_POST['assessment_phase'] ?? 'practice');
                $total = filter_var($_POST['total_points'] ?? null, FILTER_VALIDATE_INT);
                $passingScore = filter_var($_POST['passing_score'] ?? null, FILTER_VALIDATE_FLOAT);
                $dueDate = trim((string)($_POST['due_date'] ?? '')) ?: null;
                $description = trim((string)($_POST['description'] ?? ''));
                $recordTerm = filter_var($_POST['term_number'] ?? null, FILTER_VALIDATE_INT);
                $recordSchoolYear = trim((string)($_POST['school_year'] ?? ''));
                $recordComponent = strtoupper(trim((string)($_POST['grade_component'] ?? '')));
                $check = $pdo->prepare('SELECT id, topic, objectives FROM lesson_plans WHERE id = ? AND teacher_id = ?');
                $check->execute([$lessonId, $user['id']]);
                $lesson = $check->fetch();
                $validType = teacher_assessment_option_value_is_valid($pdo, (int)$user['id'], 'type', $type);
                $validPhase = teacher_assessment_option_value_is_valid($pdo, (int)$user['id'], 'phase', $phase);
                $classRecordMetadataValid = !$teacherClassRecordSchemaReady || (in_array($recordTerm, [1, 2, 3], true) && preg_match('/\A20\d{2}-20\d{2}\z/', $recordSchoolYear) === 1 && in_array($recordComponent, ['WW', 'PT', 'EX'], true));
                if (!$lesson || !$classRecordMetadataValid || $title === '' || !$validType || !$validPhase || !$total || $total < 1 || $total > 10000 || $passingScore === false || $passingScore < 0 || $passingScore > $total) throw new DomainException('Choose one of your lesson plans and assessment options, assign a valid Class Record term and component, add a title, enter a valid total score, and set a passing score between zero and the total points.');
                if (teacher_assessment_phase_schema_ready($pdo)) {
                    if ($teacherClassRecordSchemaReady) {
                        $stmt = $pdo->prepare('INSERT INTO assessments (teacher_id, lesson_plan_id, assessment_type, assessment_phase, title, description, total_points, passing_score, due_date, term_number, school_year, grade_component) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$user['id'], $lessonId, $type, $phase, $title, $description ?: null, $total, $passingScore, $dueDate, $recordTerm, $recordSchoolYear, $recordComponent]);
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO assessments (teacher_id, lesson_plan_id, assessment_type, assessment_phase, title, description, total_points, passing_score, due_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$user['id'], $lessonId, $type, $phase, $title, $description ?: null, $total, $passingScore, $dueDate]);
                    }
                } else {
                    if ($teacherClassRecordSchemaReady) {
                        $stmt = $pdo->prepare('INSERT INTO assessments (teacher_id, lesson_plan_id, assessment_type, title, description, total_points, passing_score, due_date, term_number, school_year, grade_component) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$user['id'], $lessonId, $type, $title, $description ?: null, $total, $passingScore, $dueDate, $recordTerm, $recordSchoolYear, $recordComponent]);
                    } else {
                        $stmt = $pdo->prepare('INSERT INTO assessments (teacher_id, lesson_plan_id, assessment_type, title, description, total_points, passing_score, due_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$user['id'], $lessonId, $type, $title, $description ?: null, $total, $passingScore, $dueDate]);
                    }
                }
                $assessmentId = (int)$pdo->lastInsertId();
                regenerate_assessment_items($pdo, $assessmentId, $lesson['topic'], $lesson['objectives'], (float)$total);
                $message = 'Assessment created with five objective-linked draft prompts and a Table of Specifications. Review them before sharing with learners.'; if ($activeTeacherTool === 'tos') $redirectTarget = tab_url('teacher_assignments.php?section=assessment');
            } elseif ($action === 'update_assessment') {
                if (!$assessmentPassingScoreSchemaReady) throw new DomainException('Apply database/migrate_assessment_passing_score.sql to enable passing scores.');
                $assessmentId = (int)($_POST['assessment_id'] ?? 0);
                $title = trim((string)($_POST['title'] ?? ''));
                $type = (string)($_POST['assessment_type'] ?? 'quiz');
                $phase = (string)($_POST['assessment_phase'] ?? '');
                $total = filter_var($_POST['total_points'] ?? null, FILTER_VALIDATE_INT);
                $passingScore = filter_var($_POST['passing_score'] ?? null, FILTER_VALIDATE_FLOAT);
                $dueDate = trim((string)($_POST['due_date'] ?? '')) ?: null;
                $description = trim((string)($_POST['description'] ?? ''));
                $phaseSelect = teacher_assessment_phase_schema_ready($pdo) ? ', a.assessment_phase' : '';
                $check = $pdo->prepare("SELECT a.lesson_plan_id, a.assessment_type$phaseSelect, lp.topic, lp.objectives, (SELECT COALESCE(MAX(s.score),0) FROM assessment_scores s WHERE s.assessment_id = a.id) max_score FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.id = ? AND a.teacher_id = ?");
                $check->execute([$assessmentId, $user['id']]);
                $assessment = $check->fetch();
                if ($assessment && $phase === '' && teacher_assessment_phase_schema_ready($pdo)) {
                    $currentPhase = $pdo->prepare('SELECT assessment_phase FROM assessments WHERE id = ? AND teacher_id = ?');
                    $currentPhase->execute([$assessmentId, $user['id']]);
                    $phase = (string)($currentPhase->fetchColumn() ?: 'practice');
                }
                if ($phase === '') $phase = 'practice';
                $validType = teacher_assessment_option_value_is_valid($pdo, (int)$user['id'], 'type', $type) || ($assessment && $type === (string)$assessment['assessment_type']);
                $validPhase = teacher_assessment_option_value_is_valid($pdo, (int)$user['id'], 'phase', $phase) || ($assessment && array_key_exists('assessment_phase', $assessment) && $phase === (string)$assessment['assessment_phase']);
                if (!$assessment || $title === '' || !$validType || !$validPhase || !$total || $total < 1 || $total > 10000 || $total < (float)$assessment['max_score'] || $passingScore === false || $passingScore < 0 || $passingScore > $total) throw new DomainException('Enter a title, valid assessment options, point total, and passing score between zero and the total points. The total cannot be lower than a score already recorded.');
                if (teacher_assessment_phase_schema_ready($pdo)) {
                    $stmt = $pdo->prepare('UPDATE assessments SET assessment_type = ?, assessment_phase = ?, title = ?, description = ?, total_points = ?, passing_score = ?, due_date = ? WHERE id = ? AND teacher_id = ?');
                    $stmt->execute([$type, $phase, $title, $description ?: null, $total, $passingScore, $dueDate, $assessmentId, $user['id']]);
                } else {
                    $stmt = $pdo->prepare('UPDATE assessments SET assessment_type = ?, title = ?, description = ?, total_points = ?, passing_score = ?, due_date = ? WHERE id = ? AND teacher_id = ?');
                    $stmt->execute([$type, $title, $description ?: null, $total, $passingScore, $dueDate, $assessmentId, $user['id']]);
                }
                regenerate_assessment_items($pdo, $assessmentId, $assessment['topic'], $assessment['objectives'], (float)$total);
                $message = 'Assessment details and its Table of Specifications were updated.';
            } elseif ($action === 'save_score') {
                $assessmentId = (int)($_POST['assessment_id'] ?? 0);
                $learnerId = (int)($_POST['learner_user_id'] ?? 0);
                $score = filter_var($_POST['score'] ?? null, FILTER_VALIDATE_FLOAT);
                $scoreGrade = trim((string)($_POST['score_grade'] ?? ''));
                $scoreSection = trim((string)($_POST['score_section'] ?? ''));
                $assessmentStatusSelect = $teacherAssessmentStatusSchemaReady ? ', a.assessment_status' : '';
                $check = $pdo->prepare("SELECT a.total_points, a.due_date, a.assessment_type$assessmentStatusSelect, lp.subject, lp.grade_level FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.id = ? AND a.teacher_id = ?");
                $check->execute([$assessmentId, $user['id']]);
                $assessment = $check->fetch();
                $learnerCheck = $pdo->prepare("SELECT u.id FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.role = 'learner' AND u.status = 'active' AND lp.grade_level = ? AND lp.section_name = ?");
                $learnerCheck->execute([$learnerId, $scoreGrade, $scoreSection]);
                if ($scoreGrade === '' || $scoreSection === '' || !$assessment || ($teacherAssessmentStatusSchemaReady && (string)($assessment['assessment_status'] ?? '') !== 'published') || !$learnerCheck->fetch() || (string)$assessment['grade_level'] !== $scoreGrade || (!empty($assessment['due_date']) && $assessment['due_date'] < date('Y-m-d')) || $score === false || $score < 0 || $score > (float)$assessment['total_points']) throw new DomainException('Choose a published assessment and learner for the selected class. The score must be within the assessment total.');
                if ($teacherAssessmentSectionsReady) {
                    $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$assessment['assessment_type']);
                    $matchingTypes = $pdo->prepare('SELECT t.id FROM teacher_score_types t JOIN teacher_subjects s ON s.id = t.subject_id WHERE t.teacher_id = ? AND LOWER(s.subject_name) = LOWER(?) AND LOWER(t.type_name) = LOWER(?)');
                    $matchingTypes->execute([$user['id'], $assessment['subject'], $assessmentTypeLabel]);
                    $matchingTypeIds = array_map('intval', $matchingTypes->fetchAll(PDO::FETCH_COLUMN));
                    if ($matchingTypeIds) {
                        $typeSections = teacher_assessment_type_sections($pdo, (int)$user['id']);
                        $matchingClass = false;
                        $hasSharedType = false;
                        foreach ($matchingTypeIds as $matchingTypeId) {
                            $sections = $typeSections[$matchingTypeId] ?? [];
                            if (!$sections) $hasSharedType = true;
                            if (isset($sections[teacher_subject_section_key($scoreGrade, $scoreSection)])) $matchingClass = true;
                        }
                        if (!$hasSharedType && !$matchingClass) throw new DomainException('That Classroom Tools assessment is not assigned to the selected class.');
                    }
                }
                $stmt = $pdo->prepare('INSERT INTO assessment_scores (assessment_id, learner_user_id, score, recorded_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), recorded_by = VALUES(recorded_by), updated_at = CURRENT_TIMESTAMP');
                $stmt->execute([$assessmentId, $learnerId, $score, $user['id']]);
                $message = 'Learner score saved.';
                if ($activeTeacherTool === 'lesson-scores') $redirectTarget = tab_url('teacher_lesson_scores.php?' . http_build_query(['grade' => $scoreGrade, 'section' => $scoreSection]));
            } elseif ($action === 'save_grade') {
                $learnerId = (int)($_POST['learner_user_id'] ?? 0);
                $subjectId = (int)($_POST['subject_id'] ?? 0);
                $subjectCheck = $pdo->prepare('SELECT subject_name FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
                $subjectCheck->execute([$subjectId, $user['id']]);
                $subject = (string)($subjectCheck->fetchColumn() ?: '');
                $gradeLevel = trim((string)($_POST['grade_level'] ?? ''));
                $schoolYear = trim((string)($_POST['school_year'] ?? ''));
                $term = trim((string)($_POST['term'] ?? ''));
                $grade = filter_var($_POST['grade'] ?? null, FILTER_VALIDATE_FLOAT);
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                $learnerCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'learner' AND status = 'active'");
                $learnerCheck->execute([$learnerId]);
                if (!$learnerCheck->fetch() || $subject === '' || $gradeLevel === '' || !preg_match('/^\d{4}(?:-\d{4})?$/', $schoolYear) || !in_array($term, ['Quarter 1', 'Quarter 2', 'Quarter 3', 'Quarter 4', 'Final'], true) || $grade === false || $grade < 0 || $grade > 100) throw new DomainException('Enter an active learner, subject, grade level, school year, term, and a grade from 0 to 100.');
                $stmt = $pdo->prepare('INSERT INTO academic_grades (learner_user_id, recorded_by, subject, grade_level, school_year, term, grade, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE recorded_by = VALUES(recorded_by), grade_level = VALUES(grade_level), grade = VALUES(grade), remarks = VALUES(remarks), updated_at = CURRENT_TIMESTAMP');
                $stmt->execute([$learnerId, $user['id'], $subject, $gradeLevel, $schoolYear, $term, $grade, $remarks ?: null]);
                $message = 'Academic grade saved to the learnerâ€™s view-only record.';
            } elseif (str_starts_with($action, 'attendance_')) {
                $result = teacher_attendance_handle_action($pdo, $user, $action);
                $message = $result['message'];
                $redirectTarget = $result['redirect'];
            } else throw new DomainException('Choose an available classroom action.');
            }
        } elseif ($role === 'school_head') {
            $action = (string)($_POST['action'] ?? '');
            if (in_array($action, ['create_gate_guard', 'deactivate_gate_guard'], true)) {
                if ($activeSchoolHeadPage !== 'gate-guards') throw new DomainException('Open Gate guard accounts from School Management to manage scanner access.');
                $schoolId = trim((string)($user['school_id'] ?? ''));
                $schoolName = trim((string)($user['school_name'] ?? ''));
                if ($schoolId === '') throw new DomainException('This school-head account needs a School ID before it can provision gate guards.');
                if ($action === 'create_gate_guard') {
                    $guardName = trim((string)($_POST['full_name'] ?? ''));
                    $guardEmail = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');
                    $guardPassword = (string)($_POST['password'] ?? '');
                    if ($guardName === '' || mb_strlen($guardName) > 120 || !filter_var($guardEmail, FILTER_VALIDATE_EMAIL) || strlen($guardEmail) > 190) throw new DomainException('Enter the guard’s full name and a valid staff email address.');
                    if (strlen($guardPassword) < 10 || strlen($guardPassword) > 200) throw new DomainException('Set an initial password between 10 and 200 characters, then share it directly with the guard.');
                    $createGuard = $pdo->prepare("INSERT INTO users (full_name, email, school_id, school_name, password_hash, role, status) VALUES (?, ?, ?, ?, ?, 'gate_guard', 'active')");
                    try { $createGuard->execute([$guardName, $guardEmail, $schoolId, $schoolName ?: null, password_hash($guardPassword, PASSWORD_DEFAULT)]); }
                    catch (PDOException $createError) { if ($createError->getCode() === '23000') throw new DomainException('That email address is already used by another portal account.'); throw $createError; }
                    $message = 'Gate guard account created for ' . $guardName . '. Share the initial password directly and ask the guard to change it after signing in.';
                } else {
                    $guardId = (int)($_POST['guard_user_id'] ?? 0);
                    $disableGuard = $pdo->prepare("UPDATE users SET status = 'suspended' WHERE id = ? AND school_id = ? AND role = 'gate_guard' AND status = 'active'");
                    $disableGuard->execute([$guardId, $schoolId]);
                    if ($disableGuard->rowCount() !== 1) throw new DomainException('That active guard account could not be found for this school.');
                    $message = 'Gate guard access suspended.';
                }
                $redirectTarget = tab_url($schoolHeadPages['gate-guards']['file']);
            } elseif ($action === 'save_school_head_sf4_class') {
                if ($activeSchoolHeadPage !== 'sf4') throw new DomainException('Open SF4 consolidation from the School Head navigation to update its preparation copy.');
                $result = school_head_sf4_handle_action($pdo, $user, $_POST);
                $message = $result['message'];
                $redirectTarget = $result['redirect'];
            } elseif ($action === 'review_teacher_research_proposal') {
                if ($activeSchoolHeadPage !== 'research-proposals') throw new DomainException('Open Proposal review from the school-head navigation to review proposals.');
                require_once __DIR__ . '/includes/teacher_research_projects.php';
                $result = teacher_research_handle_action($pdo, $user, $action, $_POST, $_FILES);
                $message = $result['message'];
                $redirectTarget = $result['redirect'];
            } elseif ($action === 'mark_school_work_document_reviewed') {
                if ($activeSchoolHeadPage !== 'document-submissions') throw new DomainException('Open Document submissions from School Management to review teacher documents.');
                $documentId = (int)($_POST['document_id'] ?? 0);
                school_work_document_mark_reviewed($pdo, $user, $documentId);
                $message = 'Document marked as reviewed.';
                $redirectTarget = tab_url('school_head_document_submissions.php#school-work-document-inbox-list');
            } elseif ($action === 'publish_staff_announcement') {
                if ($activeSchoolHeadPage !== 'announcements') throw new DomainException('Open Staff announcements from the school-head navigation to publish an update.');
                $announcementTitle = trim((string)($_POST['title'] ?? ''));
                $announcementBody = trim((string)($_POST['body'] ?? ''));
                if ($announcementTitle === '' || mb_strlen($announcementTitle, 'UTF-8') > 180) throw new DomainException('Enter an announcement title of up to 180 characters.');
                if ($announcementBody === '' || mb_strlen($announcementBody, 'UTF-8') > 5000) throw new DomainException('Enter an announcement message of up to 5,000 characters.');
                $publishedAnnouncement = staff_announcement_publish($pdo, (int)$user['id'], $announcementTitle, $announcementBody);
                $message = 'Announcement sent to ' . $publishedAnnouncement['recipient_count'] . ' active staff member' . ($publishedAnnouncement['recipient_count'] === 1 ? '.' : 's (teachers and subject coordinators).');
                $redirectTarget = tab_url('school_head_announcements.php');
            } elseif (in_array($action, ['create_school_staff_account', 'add_school_subject', 'save_coordinator_subjects', 'change_school_staff_status', 'reset_account_password'], true)) {
                if ($activeSchoolHeadPage !== 'password-resets') throw new DomainException('Open Staff accounts from the school-head navigation.');
                if (!school_head_staff_provisioning_ready($pdo)) throw new DomainException('Apply database/migrate_school_head_staff_provisioning.sql before managing school staff accounts.');
                $redirectTarget = tab_url($schoolHeadPages['password-resets']['file']);

                if ($action === 'create_school_staff_account') {
                    $createdStaff = school_head_staff_create_account($pdo, $user, $_POST);
                    flash('staff_created_credential', json_encode($createdStaff, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
                    $message = role_label($createdStaff['role']) . ' account created for ' . $createdStaff['full_name'] . '. Share the temporary password directly; it must be changed at first sign-in.';
                } elseif ($action === 'add_school_subject') {
                    $addedSubject = school_head_staff_add_subject($pdo, $user, (string)($_POST['subject_name'] ?? ''));
                    $message = $addedSubject . ' added to your school’s subject list.';
                } elseif ($action === 'save_coordinator_subjects') {
                    $targetUserId = (int)($_POST['target_user_id'] ?? 0);
                    $subjects = school_head_staff_update_subjects($pdo, $user, $targetUserId, $_POST['subject_names'] ?? []);
                    $message = $subjects ? 'Coordinator subject assignments updated.' : 'Coordinator subjects cleared.';
                } elseif ($action === 'change_school_staff_status') {
                    $targetStatus = (string)($_POST['status'] ?? '');
                    school_head_staff_change_status($pdo, $user, (int)($_POST['target_user_id'] ?? 0), $targetStatus);
                    $message = $targetStatus === 'suspended' ? 'Staff access suspended.' : 'Staff access restored.';
                } else {
                    $targetName = school_head_staff_reset_password(
                        $pdo,
                        $user,
                        (int)($_POST['target_user_id'] ?? 0),
                        (string)($_POST['new_password'] ?? ''),
                        (string)($_POST['confirm_password'] ?? '')
                    );
                    $message = 'Temporary password set for ' . $targetName . '. Share it directly; the account holder must change it at next sign-in.';
                    $successFlashKey = 'password_reset_success';
                }
            } elseif ($action === 'review_teacher_program') {
                if ($activeSchoolHeadPage !== 'teacher-programs') throw new DomainException('Open Teacher program review from the school-head navigation.');
                if (!teacher_program_schema_ready($pdo)) throw new DomainException('Apply database/migrate_teacher_program_workflow.sql to enable Teacher’s Program review.');
                teacher_program_review($pdo, (int)($_POST['program_id'] ?? 0), (int)$user['id'], (string)($_POST['decision'] ?? ''), trim((string)($_POST['comment'] ?? '')));
                $message = (string)($_POST['decision'] ?? '') === 'approve' ? 'Teacher’s Program approved. Its teaching assignments are now linked to Attendance.' : 'Teacher’s Program returned to the teacher with your note.';
                $redirectTarget = tab_url('school_head_teacher_programs.php');
            } elseif ($action === 'review_ilaw_final') {
                if ($activeSchoolHeadPage !== 'lesson-plans') throw new DomainException('Open Lesson plan approvals from the school-head navigation to review plans.');
                if (!ilaw_lesson_workflow_ready($pdo)) throw new DomainException('Run database/migrate_lesson_plan_approval_workflow.sql to enable lesson-plan review.');
                if ($schoolHeadSchoolId === '') throw new DomainException('Add a school ID to this school-head account before reviewing lesson plans.');
                $lessonPlanId = (int)($_POST['lesson_plan_id'] ?? 0);
                $decision = (string)($_POST['decision'] ?? '');
                $comment = trim((string)($_POST['comment'] ?? ''));
                if (!in_array($decision, ['approve', 'return'], true) || ($decision === 'return' && $comment === '') || mb_strlen($comment) > 4000) throw new DomainException('Choose approval or provide a revision note of up to 4,000 characters.');
                $pdo->beginTransaction();
                $planCheck = $pdo->prepare("SELECT lp.workflow_status, lp.title, teacher.id AS teacher_id, teacher.full_name AS teacher_name FROM lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id WHERE lp.id = ? AND lp.workflow_status = 'school_head_review' AND lp.ilaw_content IS NOT NULL AND teacher.school_id = ? LIMIT 1 FOR UPDATE");
                $planCheck->execute([$lessonPlanId, $schoolHeadSchoolId]);
                $planRow = $planCheck->fetch(PDO::FETCH_ASSOC);
                if (!$planRow) throw new DomainException('That plan is no longer waiting for school-head approval or is not assigned to your school.');
                $fromStatus = (string)$planRow['workflow_status'];
                $coordinatorReviewerId = 0;
                if ($decision === 'approve') {
                    $coordinatorReview = $pdo->prepare("SELECT r.reviewer_id FROM lesson_plan_reviews r JOIN users reviewer ON reviewer.id = r.reviewer_id AND reviewer.role = 'subject_coordinator' WHERE r.lesson_plan_id = ? AND r.action = 'approved_by_coordinator' ORDER BY r.id DESC LIMIT 1");
                    $coordinatorReview->execute([$lessonPlanId]);
                    $coordinatorReviewerId = (int)($coordinatorReview->fetchColumn() ?: 0);
                    if ($coordinatorReviewerId < 1) throw new DomainException('The subject coordinator review record is missing, so the approval notification could not be delivered.');
                }
                $toStatus = $decision === 'approve' ? 'approved' : 'teacher_revision';
                $update = $pdo->prepare("UPDATE lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id SET lp.workflow_status = ? WHERE lp.id = ? AND lp.workflow_status = 'school_head_review' AND teacher.school_id = ?");
                $update->execute([$toStatus, $lessonPlanId, $schoolHeadSchoolId]);
                if ($update->rowCount() !== 1) throw new DomainException('That plan is no longer available for review by your school.');
                $log = $pdo->prepare('INSERT INTO lesson_plan_reviews (lesson_plan_id, reviewer_id, action, from_status, to_status, comment) VALUES (?, ?, ?, ?, ?, ?)');
                $log->execute([$lessonPlanId, $user['id'], $decision === 'approve' ? 'approved_by_school_head' : 'returned_by_school_head', $fromStatus, $toStatus, $comment ?: null]);
                if ($decision === 'approve') {
                    $lessonTitle = (string)$planRow['title'];
                    $announcementTitle = mb_strimwidth('Lesson plan approved: ' . $lessonTitle, 0, 180, '…', 'UTF-8');
                    $announcementBody = 'Your lesson plan “' . $lessonTitle . '” has been approved by the school head. Its final approval status is available in your Lesson Plans workspace.';
                    staff_announcement_publish_to_recipient($pdo, (int)$user['id'], (int)$planRow['teacher_id'], $announcementTitle, $announcementBody);
                    $coordinatorAnnouncementBody = 'The lesson plan “' . $lessonTitle . ',” submitted by ' . (string)$planRow['teacher_name'] . ' and reviewed by you, has been approved by the school head.';
                    staff_announcement_publish_to_recipient($pdo, (int)$user['id'], $coordinatorReviewerId, $announcementTitle, $coordinatorAnnouncementBody, 'subject_coordinator');
                }
                $pdo->commit();
                if ($decision === 'approve') {
                    $message = 'Lesson plan approved. The teacher and subject coordinator have been notified in School Updates.';
                    $successFlashKey = 'lesson_plan_final_approved';
                } else {
                    $message = 'Lesson plan returned to the teacher with your revision note.';
                }
                $redirectTarget = tab_url('school_head_lesson_plans.php');
            } elseif ($action === 'add_budget') {
                $title = trim((string)($_POST['title'] ?? ''));
                $year = trim((string)($_POST['school_year'] ?? ''));
                $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
                $source = trim((string)($_POST['funding_source'] ?? ''));
                if ($title === '' || !preg_match('/^\d{4}(?:-\d{4})?$/', $year) || $amount === false || $amount <= 0) throw new DomainException('Enter a budget name, school year (for example 2026-2027), and positive amount.');
                $stmt = $pdo->prepare('INSERT INTO budgets (school_year, title, funding_source, amount, created_by) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$year, $title, $source ?: null, $amount, $user['id']]);
                $message = 'Budget added to the school overview.';
            } elseif ($action === 'add_allocation') {
                $budgetId = (int)($_POST['budget_id'] ?? 0);
                $category = trim((string)($_POST['category'] ?? ''));
                $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
                $notes = trim((string)($_POST['notes'] ?? ''));
                $check = $pdo->prepare('SELECT id FROM budgets WHERE id = ?');
                $check->execute([$budgetId]);
                if (!$check->fetch() || $category === '' || $amount === false || $amount <= 0) throw new DomainException('Choose a budget, category, and positive allocation amount.');
                $stmt = $pdo->prepare('INSERT INTO budget_allocations (budget_id, category, amount, notes) VALUES (?, ?, ?, ?)');
                $stmt->execute([$budgetId, $category, $amount, $notes ?: null]);
                $message = 'Budget allocation recorded.';
            } elseif ($action === 'add_expense') {
                $budgetId = (int)($_POST['budget_id'] ?? 0);
                $category = trim((string)($_POST['category'] ?? ''));
                $description = trim((string)($_POST['description'] ?? ''));
                $amount = filter_var($_POST['amount'] ?? null, FILTER_VALIDATE_FLOAT);
                $date = (string)($_POST['expense_date'] ?? '');
                $check = $pdo->prepare('SELECT id FROM budgets WHERE id = ?');
                $check->execute([$budgetId]);
                if (!$check->fetch() || $category === '' || $description === '' || $amount === false || $amount <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new DomainException('Complete the expense details and choose a budget.');
                $stmt = $pdo->prepare('INSERT INTO expenses (budget_id, category, description, amount, expense_date, recorded_by) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$budgetId, $category, $description, $amount, $date, $user['id']]);
                $message = 'Expense recorded in the financial summary.';
            } else throw new DomainException('Choose an available school action.');
        } else {
            http_response_code(403);
            exit('This portal is view-only.');
        }
    } catch (DomainException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $action === 'save_teacher_term_tos'
            ? 'A server error prevented the TOS from being saved. Please try again.'
            : 'That update could not be saved. Check your entries and try again.';
    }
    if (in_array($action, ['save_ilaw_lesson', 'save_lesson_template_draft'], true) && $error !== '') {
        try {
            $ilawInitialPlan = ilaw_lesson_plan_payload((string)($_POST['ilaw_plan_json'] ?? ''));
            $ilawInitialPlan['meta']['lessonId'] = max(0, (int)($_POST['lesson_plan_id'] ?? $ilawInitialPlan['meta']['lessonId']));
            if ($ilawWorkflowSchemaReady && $ilawInitialPlan['meta']['lessonId'] > 0) {
                $statusQuery = $pdo->prepare('SELECT workflow_status FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1');
                $statusQuery->execute([$ilawInitialPlan['meta']['lessonId'], $user['id']]);
                $ilawInitialPlan['meta']['workflowStatus'] = (string)($statusQuery->fetchColumn() ?: 'draft');
                $feedbackQuery = $pdo->prepare("SELECT comment FROM lesson_plan_reviews WHERE lesson_plan_id = ? AND comment IS NOT NULL AND comment <> '' ORDER BY id DESC LIMIT 1");
                $feedbackQuery->execute([$ilawInitialPlan['meta']['lessonId']]);
                $ilawInitialPlan['meta']['workflowFeedback'] = (string)($feedbackQuery->fetchColumn() ?: '');
            }
        } catch (Throwable) {
            $ilawInitialPlan = null;
        }
    }
    if ($action === 'submit_ilaw_review' && $error !== '' && $ilawWorkflowSchemaReady) {
        $failedPlanId = (int)($_POST['lesson_plan_id'] ?? 0);
        if ($failedPlanId > 0) {
            $restorePlan = $pdo->prepare('SELECT id, title, subject, grade_level, topic, lesson_date, ilaw_content, workflow_status FROM lesson_plans WHERE id = ? AND teacher_id = ? LIMIT 1');
            $restorePlan->execute([$failedPlanId, $user['id']]);
            $restoreRow = $restorePlan->fetch();
            if ($restoreRow && is_string($restoreRow['ilaw_content'] ?? null)) {
                $restoredContent = json_decode($restoreRow['ilaw_content'], true);
                if (is_array($restoredContent) && is_array($restoredContent['meta'] ?? null) && is_array($restoredContent['sessions'] ?? null)) {
                    $restoredContent['meta']['lessonId'] = (int)$restoreRow['id'];
                    $restoredContent['meta']['lessonTitle'] = (string)$restoreRow['title'];
                    $restoredContent['meta']['subject'] = (string)$restoreRow['subject'];
                    $restoredContent['meta']['gradeLevel'] = (string)$restoreRow['grade_level'];
                    $restoredContent['meta']['topic'] = (string)$restoreRow['topic'];
                    $restoredContent['meta']['lessonDate'] = (string)$restoreRow['lesson_date'];
                    $restoredContent['meta']['workflowStatus'] = (string)$restoreRow['workflow_status'];
                    $feedbackQuery = $pdo->prepare("SELECT comment FROM lesson_plan_reviews WHERE lesson_plan_id = ? AND comment IS NOT NULL AND comment <> '' ORDER BY id DESC LIMIT 1");
                    $feedbackQuery->execute([$failedPlanId]);
                    $restoredContent['meta']['workflowFeedback'] = (string)($feedbackQuery->fetchColumn() ?: '');
                    $ilawInitialPlan = $restoredContent;
                }
            }
        }
    }
    if ($isTeacherTosAutosaveRequest) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($error !== '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } else {
            echo json_encode(['ok' => true, 'message' => $message, 'tosId' => (int)($savedTosId ?? 0)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
    if (in_array($action, ['save_ilaw_lesson', 'save_lesson_template_draft'], true) && $isIlawSaveJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if ($message === '') {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $error !== '' ? $error : 'The generated lesson plan could not be saved.'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } else {
            echo json_encode(['ok' => true, 'message' => $message, 'lessonPlanId' => (int)($lessonPlanId ?? 0)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }
    if ($message !== '') {
        flash($successFlashKey, $message);
        redirect($redirectTarget);
    }
}

$pageTitle = match ($role) {
    'teacher' => 'Teacher Dashboard',
    'school_head' => $schoolHeadDashboardPages[$activeSchoolHeadPage]['title'] . ($activeSchoolHeadPage === 'overview' ? '' : ' | School Head'),
    default => 'Learner Dashboard',
};
$today = date('Y-m-d');
$teacherStudents = [];
$teacherStudentCount = 0;
$teacherStudentPage = 1;
$teacherStudentPages = 1;
$teacherStudentSearch = '';
$teacherStudentGradeFilter = '';
$teacherStudentSectionFilter = '';
$teacherStudentGradeOptions = [];
$teacherStudentSectionOptions = [];
$teacherScoreGradeFilter = trim(mb_substr((string)($_GET['grade'] ?? $_POST['scorebook_grade'] ?? ''), 0, 40));
$teacherScoreSectionFilter = trim(mb_substr((string)($_GET['section'] ?? $_POST['scorebook_section'] ?? ''), 0, 80));
$teacherScoreSubjectValue = filter_var($_GET['subject'] ?? $_POST['scorebook_subject'] ?? null, FILTER_VALIDATE_INT);
$teacherScoreSubjectFilter = $teacherScoreSubjectValue !== false && $teacherScoreSubjectValue !== null && $teacherScoreSubjectValue > 0 ? (int)$teacherScoreSubjectValue : 0;
$teacherScoreQuarterValue = filter_var($_GET['quarter'] ?? $_POST['scorebook_quarter'] ?? null, FILTER_VALIDATE_INT);
$teacherScoreQuarterFilter = in_array($teacherScoreQuarterValue, [1, 2, 3, 4], true) ? (int)$teacherScoreQuarterValue : 0;
$teacherScorePeriodValue = trim((string)($_GET['period'] ?? $_POST['scorebook_period'] ?? ''));
if ($teacherScorePeriodValue !== '') {
    $teacherScoreQuarterFilter = preg_match('/^legacy-([1-4])$/', $teacherScorePeriodValue, $legacyPeriodMatch) === 1 ? (int)$legacyPeriodMatch[1] : 0;
}
$teacherScoreLegacyMode = $teacherScorePeriodValue === 'legacy' || preg_match('/^legacy-[1-4]$/', $teacherScorePeriodValue) === 1 || ($teacherScorePeriodValue === '' && $teacherScoreQuarterFilter > 0);
$teacherScoreTermFilter = !$teacherScoreLegacyMode && in_array((int)$teacherScorePeriodValue, [1, 2, 3], true) ? (int)$teacherScorePeriodValue : 1;
$teacherScoreSchoolYearValue = trim((string)($_GET['school_year'] ?? $_POST['scorebook_school_year'] ?? ''));
$currentSchoolYearStart = (int)date('Y') - ((int)date('n') < 6 ? 1 : 0);
$teacherScoreSchoolYear = preg_match('/\A20\d{2}-20\d{2}\z/', $teacherScoreSchoolYearValue) === 1 ? $teacherScoreSchoolYearValue : $currentSchoolYearStart . '-' . ($currentSchoolYearStart + 1);
$teacherScoreGradeOptions = [];
$teacherScoreSectionOptions = [];
$teacherScoreClassOptions = [];
$teacherScoreFilteredLearners = [];
$teacherScorebookMatrixActivities = [];
$teacherScorebookMatrixScores = [];
$lessonScoreGradeFilter = trim(mb_substr((string)($_GET['grade'] ?? $_POST['score_grade'] ?? ''), 0, 40));
$lessonScoreSectionFilter = trim(mb_substr((string)($_GET['section'] ?? $_POST['score_section'] ?? ''), 0, 80));
$lessonScoreClassOptions = [];
$teacherScoreQuarterLabels = [1 => '1st Quarter', 2 => '2nd Quarter', 3 => '3rd Quarter', 4 => '4th Quarter'];
$teacherScoreTermLabels = [1 => 'Term 1', 2 => 'Term 2', 3 => 'Term 3'];
if ($role === 'teacher' && $activeTeacherTool === 'sf1-import' && $teacherRosterPage === 'students') {
    $studentFilterSource = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_learner_profile') ? $_POST : $_GET;
    $teacherStudentSearch = trim(mb_substr((string)($studentFilterSource['q'] ?? $studentFilterSource['return_q'] ?? ''), 0, 100));
    $teacherStudentGradeFilter = trim(mb_substr((string)($studentFilterSource['grade'] ?? $studentFilterSource['return_grade'] ?? ''), 0, 40));
    $teacherStudentSectionFilter = trim(mb_substr((string)($studentFilterSource['section'] ?? $studentFilterSource['return_section'] ?? ''), 0, 80));
    $teacherStudentPage = max(1, (int)($studentFilterSource['page'] ?? $studentFilterSource['return_page'] ?? 1));
    $teacherStudentPerPage = 25;
    $studentWhere = "u.role = 'learner' AND u.status = 'active'";
    $studentParams = [];
    if ($teacherStudentSearch !== '') {
        $studentWhere .= ' AND (u.full_name LIKE ? OR lp.learner_reference LIKE ? OR lp.grade_level LIKE ? OR lp.section_name LIKE ?)';
        $searchTerm = '%' . $teacherStudentSearch . '%';
        $studentParams = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
    }
    if ($teacherStudentGradeFilter !== '') {
        $studentWhere .= ' AND lp.grade_level = ?';
        $studentParams[] = $teacherStudentGradeFilter;
    }
    if ($teacherStudentSectionFilter !== '') {
        $studentWhere .= ' AND lp.section_name = ?';
        $studentParams[] = $teacherStudentSectionFilter;
    }
    $teacherStudentLoadError = '';
    $teacherStudentQrReady = $qrAttendanceSchemaReady && teacher_sf1_classes_schema_ready($pdo);
    $teacherStudents = [];
    $teacherStudentCount = 0;
    $teacherStudentPages = 1;
    try {
        $studentOptionsQuery = $pdo->query("SELECT DISTINCT lp.grade_level, lp.section_name FROM learner_profiles lp JOIN users u ON u.id = lp.user_id WHERE u.role = 'learner' AND u.status = 'active' ORDER BY lp.grade_level, lp.section_name");
        foreach ($studentOptionsQuery->fetchAll() as $option) {
            if (($option['grade_level'] ?? '') !== '' && $option['grade_level'] !== null) $teacherStudentGradeOptions[(string)$option['grade_level']] = true;
            if (($option['section_name'] ?? '') !== '' && $option['section_name'] !== null) $teacherStudentSectionOptions[(string)$option['section_name']] = true;
        }
        $teacherStudentGradeOptions = array_keys($teacherStudentGradeOptions);
        $teacherStudentSectionOptions = array_keys($teacherStudentSectionOptions);
        $studentCountQuery = $pdo->prepare("SELECT COUNT(*) FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE $studentWhere");
        $studentCountQuery->execute($studentParams);
        $teacherStudentCount = (int)$studentCountQuery->fetchColumn();
        $teacherStudentPages = max(1, (int)ceil($teacherStudentCount / $teacherStudentPerPage));
        $teacherStudentPage = min($teacherStudentPage, $teacherStudentPages);
        $studentOffset = ($teacherStudentPage - 1) * $teacherStudentPerPage;
        $qrStudentFields = $teacherStudentQrReady
            ? ', EXISTS (SELECT 1 FROM learner_qr_credentials qr WHERE qr.learner_user_id = u.id AND qr.revoked_at IS NULL) AS qr_active, EXISTS (SELECT 1 FROM teacher_class_learners cl JOIN teacher_classes c ON c.id = cl.class_id WHERE cl.learner_user_id = u.id AND cl.is_active = 1 AND c.teacher_id = ' . (int)$user['id'] . ') AS has_teacher_roster, (SELECT qr.credential_ciphertext FROM learner_qr_credentials qr WHERE qr.learner_user_id = u.id AND qr.revoked_at IS NULL LIMIT 1) AS active_qr_ciphertext'
            : ', 0 AS qr_active, 0 AS has_teacher_roster';
        $studentListQuery = $pdo->prepare("SELECT u.id, u.full_name, u.gender, u.created_at, lp.learner_reference, lp.grade_level, lp.section_name, lp.birth_date, lp.age_as_of_june, lp.birth_place, lp.mother_tongue, lp.ip_group, lp.religion, lp.house_street_sitio_purok, lp.barangay, lp.municipality_city, lp.province, lp.father_name, lp.mother_maiden_name, lp.guardian_name, lp.guardian_relationship, lp.parent_guardian_contact, lp.sf1_remarks $qrStudentFields FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE $studentWhere ORDER BY lp.grade_level, lp.section_name, u.full_name LIMIT $teacherStudentPerPage OFFSET $studentOffset");
        $studentListQuery->execute($studentParams);
        $teacherStudents = $studentListQuery->fetchAll();
        foreach ($teacherStudents as &$student) {
            $student['active_qr_token'] = '';
            if ((int)($student['has_teacher_roster'] ?? 0) === 1 && !empty($student['active_qr_ciphertext'])) {
                try {
                    $candidateQrToken = qr_attendance_decrypt((string)$student['active_qr_ciphertext']);
                    if (preg_match('/\A[A-Za-z0-9_-]{40,48}\z/', $candidateQrToken)) $student['active_qr_token'] = $candidateQrToken;
                } catch (Throwable) {
                    // Keep the roster usable when an older QR was issued without a protected display key.
                }
            }
            unset($student['active_qr_ciphertext']);
        }
        unset($student);
    } catch (Throwable) {
        $teacherStudentLoadError = 'Some learner details or QR setup could not be loaded. Showing the available student list; ask your administrator to check the roster database setup.';
        $teacherStudentGradeOptions = [];
        $teacherStudentSectionOptions = [];
        $teacherStudentQrReady = false;
        try {
            $studentOptionsQuery = $pdo->query("SELECT DISTINCT lp.grade_level, lp.section_name FROM learner_profiles lp JOIN users u ON u.id = lp.user_id WHERE u.role = 'learner' AND u.status = 'active' ORDER BY lp.grade_level, lp.section_name");
            foreach ($studentOptionsQuery->fetchAll() as $option) {
                if (($option['grade_level'] ?? '') !== '' && $option['grade_level'] !== null) $teacherStudentGradeOptions[(string)$option['grade_level']] = true;
                if (($option['section_name'] ?? '') !== '' && $option['section_name'] !== null) $teacherStudentSectionOptions[(string)$option['section_name']] = true;
            }
            $teacherStudentGradeOptions = array_keys($teacherStudentGradeOptions);
            $teacherStudentSectionOptions = array_keys($teacherStudentSectionOptions);
            $studentCountQuery = $pdo->prepare("SELECT COUNT(*) FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE $studentWhere");
            $studentCountQuery->execute($studentParams);
            $teacherStudentCount = (int)$studentCountQuery->fetchColumn();
            $teacherStudentPages = max(1, (int)ceil($teacherStudentCount / $teacherStudentPerPage));
            $teacherStudentPage = min($teacherStudentPage, $teacherStudentPages);
            $studentOffset = ($teacherStudentPage - 1) * $teacherStudentPerPage;
            $studentListQuery = $pdo->prepare("SELECT u.id, u.full_name, u.gender, u.created_at, lp.learner_reference, lp.grade_level, lp.section_name, NULL AS birth_date, NULL AS age_as_of_june, NULL AS birth_place, NULL AS mother_tongue, NULL AS ip_group, NULL AS religion, NULL AS house_street_sitio_purok, NULL AS barangay, NULL AS municipality_city, NULL AS province, NULL AS father_name, NULL AS mother_maiden_name, NULL AS guardian_name, NULL AS guardian_relationship, NULL AS parent_guardian_contact, NULL AS sf1_remarks, 0 AS qr_active, 0 AS has_teacher_roster FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE $studentWhere ORDER BY lp.grade_level, lp.section_name, u.full_name LIMIT $teacherStudentPerPage OFFSET $studentOffset");
            $studentListQuery->execute($studentParams);
            $teacherStudents = $studentListQuery->fetchAll();
        } catch (Throwable) {
            $teacherStudentLoadError = 'Student accounts could not be loaded. Ask your administrator to check that the learner profile tables are installed.';
            $teacherStudentCount = 0;
            $teacherStudentPages = 1;
            $teacherStudentPage = 1;
        }
    }
}
$teacherAttendanceData = $role === 'teacher' && $activeTeacherTool === 'attendance'
    ? teacher_attendance_dashboard_data($pdo, $user)
    : ['ready' => false];
$notice = flash('notice');
$lessonPlanFinalApprovalSuccess = $role === 'school_head' && $activeSchoolHeadPage === 'lesson-plans' ? flash('lesson_plan_final_approved') : null;
$lessonReviewSubmitted = $role === 'teacher' && $activeTeacherTool === 'lesson-plans' ? flash('lesson_review_submitted') : null;
$passwordResetSuccess = $role === 'school_head' && $activeSchoolHeadPage === 'password-resets' ? flash('password_reset_success') : null;
$schoolHeadSf4Data = $role === 'school_head' && $activeSchoolHeadPage === 'sf4'
    ? school_head_sf4_dashboard_data($pdo, $user)
    : ['ready' => false, 'classes' => []];
$activeSf1Preview = null;
$sf1PreviewToken = (string)($_GET['sf1_preview'] ?? '');
if ($role === 'teacher' && preg_match('/\A[a-f0-9]{32}\z/i', $sf1PreviewToken)) {
    $candidate = $_SESSION['_tab_sf1_previews'][$tabId][$sf1PreviewToken] ?? null;
    if (!is_array($candidate)) {
        foreach ($_SESSION['_tab_sf1_previews'] ?? [] as $previewTabId => $tabPreviews) {
            if (is_array($tabPreviews) && is_array($tabPreviews[$sf1PreviewToken] ?? null)) {
                $candidate = $tabPreviews[$sf1PreviewToken];
                if ((int)($candidate['teacher_id'] ?? 0) === (int)$user['id'] && time() - (int)($candidate['created_at'] ?? 0) <= 1800) {
                    $_SESSION['_tab_sf1_previews'][$tabId][$sf1PreviewToken] = $candidate;
                    break;
                }
                $candidate = null;
            }
        }
    }
    if (is_array($candidate) && (int)($candidate['teacher_id'] ?? 0) === (int)$user['id'] && time() - (int)($candidate['created_at'] ?? 0) <= 1800) $activeSf1Preview = $candidate;
    else unset($_SESSION['_tab_sf1_previews'][$tabId][$sf1PreviewToken]);
}
if ($role === 'teacher' && $activeTeacherTool === 'sf1-import' && preg_match('/\A[a-f0-9]{32}\z/i', $sf1PreviewToken) && $activeSf1Preview === null && $error === '') {
    $error = 'This SF1 preview is no longer available. Upload the workbook again or open a saved SF1 draft from Import SF1.';
}
if ($role === 'teacher' && $activeTeacherTool === 'sf1-import' && isset($_GET['sf1_saved_preview']) && $activeSf1Preview === null) {
    $savedDraftClassId = max(0, (int)($_GET['class_id'] ?? 0));
    redirect($dashboardRoute . ($savedDraftClassId > 0 ? '?class_id=' . $savedDraftClassId : ''));
}
$sf1DraftsSchemaReady = $role === 'teacher' && sf1_import_drafts_table_ready($pdo);
$sf1SavedDrafts = [];
if ($sf1DraftsSchemaReady) {
    try {
        $draftQuery = $pdo->prepare('SELECT id, draft_name, preview_data, updated_at FROM sf1_import_drafts WHERE teacher_id = ? ORDER BY updated_at DESC, id DESC');
        $draftQuery->execute([$user['id']]);
        foreach ($draftQuery->fetchAll() as $draftRecord) {
            $draftData = json_decode((string)$draftRecord['preview_data'], true);
            $sf1SavedDrafts[] = [
                'id' => (int)$draftRecord['id'],
                'name' => (string)$draftRecord['draft_name'],
                'count' => is_array($draftData['rows'] ?? null) ? count($draftData['rows']) : 0,
                'local_token' => is_string($draftData['browser_preview_token'] ?? null) ? (string)$draftData['browser_preview_token'] : '',
                'updated_at' => (string)$draftRecord['updated_at'],
            ];
        }
    } catch (Throwable $e) {
        $sf1DraftsSchemaReady = false;
        $sf1SavedDrafts = [];
    }
}
$sf1CurrentPreviewPage = $activeSf1Preview
    ? max(1, min(count($activeSf1Preview['rows']), (int)(($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['update_sf1_preview', 'save_sf1_draft', 'confirm_sf1_import'], true)) ? ($_POST['preview_page'] ?? 1) : ($_GET['sf1_page'] ?? 1))))
    : 1;
$sf1ShowImporter = true;
$sf1Classes = [];
$sf1SelectedClass = null;
$sf1Roster = [];
if ($role === 'teacher' && $activeTeacherTool === 'sf1-import' && $sf1ClassesSchemaReady) {
    try {
        $sf1Classes = teacher_sf1_classes($pdo, (int)$user['id']);
        $requestedClassId = max(0, (int)($_GET['class_id'] ?? $_POST['class_id'] ?? 0));
        if ($requestedClassId > 0) $sf1SelectedClass = teacher_sf1_class($pdo, (int)$user['id'], $requestedClassId);
        if (!$sf1SelectedClass && $sf1Classes) {
            $sf1SelectedClass = teacher_sf1_class($pdo, (int)$user['id'], (int)$sf1Classes[0]['id']);
        }
        if ($sf1SelectedClass) {
            foreach ($sf1Classes as $sf1ClassRow) {
                if ((int)$sf1ClassRow['id'] === (int)$sf1SelectedClass['id']) {
                    $sf1SelectedClass = $sf1ClassRow;
                    break;
                }
            }
            $sf1Roster = teacher_sf1_class_roster($pdo, (int)$user['id'], (int)$sf1SelectedClass['id']);
        }
    } catch (Throwable) {
        $sf1ClassesSchemaReady = false;
        $sf1Classes = [];
        $sf1SelectedClass = null;
        $sf1Roster = [];
    }
}
if ($role === 'teacher' && $activeTeacherTool === 'sf1-import' && isset($_GET['export_sf1']) && $sf1SelectedClass && $sf1ClassesSchemaReady) {
    $csv = fopen('php://temp', 'w+');
    fputcsv($csv, ['School ID', (string)($sf1SchoolProfile['school_id'] ?? ''), 'School', (string)($sf1SchoolProfile['school_name'] ?? '')]);
    fputcsv($csv, ['School year', $sf1SelectedClass['school_year'], 'Grade', $sf1SelectedClass['grade_level'], 'Section', $sf1SelectedClass['section_name']]);
    fputcsv($csv, ['No.', 'Learner name', 'LRN', 'Sex', 'Birth date']);
    foreach (teacher_sf1_class_roster($pdo, (int)$user['id'], (int)$sf1SelectedClass['id']) as $index => $learner) {
        fputcsv($csv, [$index + 1, $learner['full_name'], $learner['learner_reference'], $learner['gender'], $learner['birth_date']]);
    }
    rewind($csv);
    $csvContent = stream_get_contents($csv);
    fclose($csv);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="SF1-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$sf1SelectedClass['grade_level'] . '-' . (string)$sf1SelectedClass['section_name']) . '.csv"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo "\xEF\xBB\xBF" . $csvContent;
    exit;
}
$sf1PreviewFieldGroups = [
    'Learner details' => [
        ['lrn', 'LRN', 'text', 12],
        ['full_name', 'Learner name (Last, First, Middle)', 'text', 120],
        ['gender', 'Sex', 'select', 0],
        ['birth_date', 'Birth date (MM/DD/YYYY)', 'date-text', 40],
        ['age_as_of_june', 'Age as of 1st Friday of June', 'text', 20],
        ['birth_place', 'Birth place (Province)', 'text', 120],
    ],
    'Personal and cultural details' => [
        ['mother_tongue', 'Mother tongue', 'text', 120],
        ['ip_group', 'IP / Ethnic group', 'text', 120],
        ['religion', 'Religion', 'text', 120],
    ],
    'Address' => [
        ['house_street_sitio_purok', 'House # / Street / Sitio / Purok', 'text', 255],
        ['barangay', 'Barangay', 'text', 120],
        ['municipality_city', 'Municipality / City', 'text', 120],
        ['province', 'Province', 'text', 120],
    ],
    'Parents and guardian' => [
        ['father_name', "Father's name (Last, First, Middle)", 'text', 180],
        ['mother_maiden_name', "Mother's maiden name (Last, First, Middle)", 'text', 180],
        ['guardian_name', 'Guardian name (if not a parent)', 'text', 180],
        ['guardian_relationship', 'Guardian relationship', 'text', 120],
        ['parent_guardian_contact', 'Parent / guardian contact number', 'text', 50],
    ],
];
$sf1CredentialToken = (string)($_GET['sf1_credentials'] ?? '');
$profilePhotoPath = (string)($user['profile_photo'] ?? '');
$profilePhotoPattern = '~\Auploads/profile_photos/' . (int)$user['id'] . '-[a-z0-9-]+/profile-[a-f0-9]{16}\.(?:jpg|png|webp)\z~i';
$profilePhotoFile = __DIR__ . '/' . $profilePhotoPath;
$hasProfilePhoto = in_array($role, ['learner', 'teacher', 'school_head'], true) && preg_match($profilePhotoPattern, $profilePhotoPath) === 1 && is_file($profilePhotoFile);
$sf1CredentialEntry = $role === 'teacher' && preg_match('/\A[a-f0-9]{32}\z/i', $sf1CredentialToken) ? ($_SESSION['_tab_sf1_credentials'][$tabId][$sf1CredentialToken] ?? null) : null;
if (!is_array($sf1CredentialEntry) || (int)($sf1CredentialEntry['teacher_id'] ?? 0) !== (int)$user['id'] || time() - (int)($sf1CredentialEntry['created_at'] ?? 0) > 1800) $sf1CredentialToken = '';
$schoolYearStart = (int)date('Y') - ((int)date('n') < 6 ? 1 : 0);
$selectedCurriculumSchoolYear = $schoolYearStart . '-' . ($schoolYearStart + 1);
$selectedCurriculumQuarter = 0;
$selectedCurriculumWeek = '';
$selectedCurriculumThemeId = 0;
$selectedCurriculumTargetIds = [];
$schoolHeadDashboardShell = $role === 'school_head';
if ($role === 'learner') {
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}
include __DIR__ . '/includes/header.php';
if ($role === 'teacher') include __DIR__ . '/includes/kinder_curriculum_fields_template.php';
?>
<?php if (in_array($role, ['teacher', 'school_head', 'learner'], true)): ?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte">
    <div class="division-masthead-inner">
        <span class="division-masthead-seal">
            <img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal">
        </span>
        <div class="division-masthead-copy">
            <p class="division-masthead-kicker">Department of Education</p>
            <h2>Schools Division of Southern Leyte</h2>
            <div class="division-masthead-tagline-row">
                <p>Abante Southern Leyte!</p>
                <span aria-hidden="true"></span>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
<main class="dashboard-page<?= in_array($role, ['teacher', 'school_head', 'learner'], true) ? ' teacher-portal-page' : '' ?>"<?= $activeTeacherTool !== '' ? ' data-teacher-tool="' . e($activeTeacherTool) . '"' : '' ?><?= $activeTeacherTool === 'sf1-import' ? ' data-roster-page="' . e($teacherRosterPage) . '"' : '' ?><?= $ilawViewOnly ? ' data-ilaw-view-only="1"' : '' ?>>
    <div class="dash-topline"><div class="wrap dash-top-inner<?= in_array($role, ['teacher', 'school_head'], true) ? ' teacher-dash-top-inner' : '' ?>"><span><i class="live-dot"></i> Your school portal</span><span><?= date('l, F j, Y') ?></span></div></div>
    <div class="wrap dashboard-wrap<?= in_array($role, ['teacher', 'school_head', 'learner'], true) ? ' teacher-dashboard-wrap' : '' ?>">
        <?php if ($role === 'learner'):
            $learnerHomeStreakDays = null;
            try {
                if (learner_streak_schema_ready($pdo)) {
                    $learnerHomeStreakDays = learner_streak_record_activity($pdo, (int)$user['id']);
                }
            } catch (Throwable) {
                $learnerHomeStreakDays = null;
            }
            $learnerAnnouncementPreview = teacher_announcements_for_learner($pdo, (int)$user['id'], 3);
            $q = $pdo->prepare("SELECT u.id, u.full_name, lp.grade_level, lp.section_name FROM users u LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.role = 'learner'");
            $q->execute([$user['id']]); $learnerRows = $q->fetchAll();
            $ids = array_map(static fn($r) => (int)$r['id'], $learnerRows);
            $scoreRows = []; $learnerSubjects = []; $totalScores = 0; $average = null; $attendancePct = null;
            $learnerTodayArrival = null;
            $learnerTodayClasses = ['total' => 0, 'recorded' => 0, 'late' => 0];
            if ($ids) {
                $learnerSubjects = learner_subjects_for($pdo, (int)$user['id']);
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $q = $pdo->prepare("SELECT s.score, s.updated_at, a.title, a.assessment_type, a.total_points, a.due_date, lp.subject, u.full_name FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id JOIN lesson_plans lp ON lp.id = a.lesson_plan_id JOIN users u ON u.id = s.learner_user_id WHERE s.learner_user_id IN ($marks) UNION ALL SELECT r.score, r.updated_at, i.title, t.type_name AS assessment_type, i.total_points, i.activity_date AS due_date, subjects.subject_name AS subject, u.full_name FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id JOIN teacher_score_types t ON t.id = i.score_type_id JOIN teacher_subjects subjects ON subjects.id = i.subject_id JOIN users u ON u.id = r.learner_user_id WHERE r.learner_user_id IN ($marks) ORDER BY updated_at DESC LIMIT 20");
                $q->execute(array_merge($ids, $ids)); $scoreRows = $q->fetchAll();
                $q = $pdo->prepare("SELECT COUNT(*) total, SUM(status IN ('present','late')) attended FROM attendance WHERE learner_user_id IN ($marks)");
                $q->execute($ids); $attendanceTotals = $q->fetch(); $totalAttendances = (int)$attendanceTotals['total'];
                if ($totalAttendances > 0) $attendancePct = (int)round(((int)$attendanceTotals['attended'] / $totalAttendances) * 100);
                if ($qrAttendanceSchemaReady) {
                    $todayDate = teacher_attendance_now()->format('Y-m-d');
                    $todayArrivalQuery = $pdo->prepare($qrAttendanceVisitsReady
                        ? 'SELECT scanned_at FROM gate_attendance_events WHERE learner_user_id = ? AND attendance_date = ? ORDER BY id DESC LIMIT 1'
                        : 'SELECT scanned_at FROM gate_attendance_events WHERE learner_user_id = ? AND attendance_date = ? LIMIT 1');
                    $todayArrivalQuery->execute([(int)$user['id'], $todayDate]);
                    $learnerTodayArrival = $todayArrivalQuery->fetchColumn() ?: null;
                    $todaySessionsQuery = $pdo->prepare('SELECT COUNT(*) AS total, COUNT(a.id) AS recorded, SUM(a.status = \'late\') AS late FROM teacher_attendance_session_learners sl JOIN teacher_attendance_sessions s ON s.id = sl.session_id LEFT JOIN attendance a ON a.session_id = s.id AND a.learner_user_id = sl.learner_user_id WHERE sl.learner_user_id = ? AND s.session_date = ?');
                    $todaySessionsQuery->execute([(int)$user['id'], $todayDate]);
                    $todaySessionRow = $todaySessionsQuery->fetch(PDO::FETCH_ASSOC) ?: [];
                    $learnerTodayClasses = ['total' => (int)($todaySessionRow['total'] ?? 0), 'recorded' => (int)($todaySessionRow['recorded'] ?? 0), 'late' => (int)($todaySessionRow['late'] ?? 0)];
                }
                $q = $pdo->prepare("SELECT AVG(percent_score) FROM (SELECT s.score / a.total_points * 100 AS percent_score FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id WHERE s.learner_user_id IN ($marks) UNION ALL SELECT r.score / i.total_points * 100 AS percent_score FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id WHERE r.learner_user_id IN ($marks)) learner_scores");
                $q->execute(array_merge($ids, $ids)); $avgResult = $q->fetchColumn(); if ($avgResult !== null) $average = (float)$avgResult;
                $totalScores = count($scoreRows);
            }
            $learnerHomeUpcomingTask = null;
            $learnerHomeTaskDueLabel = 'No due date';
            $learnerHomeTaskUrl = tab_url('learner_assignments.php');
            $learnerHomeNow = teacher_classroom_tasks_now();
            try {
                if (teacher_classroom_tasks_schema_ready($pdo)) {
                    $learnerHomeTasks = teacher_classroom_tasks_learner_list($pdo, (int)$user['id']);
                    foreach ($learnerHomeTasks as $homeTask) {
                        if ((string)($homeTask['task_status'] ?? '') !== 'published') continue;
                        if (in_array((string)($homeTask['submission_status'] ?? ''), ['submitted', 'graded'], true)) continue;
                        $homeDueAt = trim((string)($homeTask['due_at'] ?? ''));
                        if ($homeDueAt !== '') {
                            try {
                                if (new DateTimeImmutable($homeDueAt, new DateTimeZone('Asia/Manila')) < $learnerHomeNow) continue;
                            } catch (Throwable) {
                                continue;
                            }
                        }
                        $learnerHomeUpcomingTask = $homeTask;
                        break;
                    }
                }
            } catch (Throwable) {
                $learnerHomeUpcomingTask = null;
            }
            foreach ($learnerOnlineAssessments as $homeAssessment) {
                if ((string)($homeAssessment['attempt_status'] ?? '') === 'submitted') continue;
                $assessmentDue = trim((string)($homeAssessment['due_date'] ?? ''));
                $assessmentDueAt = $assessmentDue !== '' ? new DateTimeImmutable($assessmentDue . ' 23:59:59', new DateTimeZone('Asia/Manila')) : null;
                if ($assessmentDueAt !== null && $assessmentDueAt < $learnerHomeNow) continue;
                $taskDueAt = null;
                if ($learnerHomeUpcomingTask !== null && trim((string)($learnerHomeUpcomingTask['due_at'] ?? '')) !== '') {
                    try { $taskDueAt = new DateTimeImmutable((string)$learnerHomeUpcomingTask['due_at'], new DateTimeZone('Asia/Manila')); } catch (Throwable) { $taskDueAt = null; }
                }
                $shouldUseAssessment = $learnerHomeUpcomingTask === null
                    || ($assessmentDueAt !== null && ($taskDueAt === null || $assessmentDueAt < $taskDueAt));
                if ($shouldUseAssessment) {
                    $learnerHomeUpcomingTask = [
                        'kind' => 'assessment',
                        'title' => (string)$homeAssessment['title'],
                        'subject_name' => (string)$homeAssessment['subject'],
                        'assessment_phase' => (string)$homeAssessment['assessment_phase'],
                        'due_at' => $assessmentDueAt?->format('Y-m-d H:i:s') ?? '',
                        'assessment_id' => (int)$homeAssessment['id'],
                    ];
                    break;
                }
            }
            if ($learnerHomeUpcomingTask !== null) {
                $homeDueAt = trim((string)($learnerHomeUpcomingTask['due_at'] ?? ''));
                if ($homeDueAt !== '') {
                    try {
                        $learnerHomeTaskDueLabel = (new DateTimeImmutable($homeDueAt, new DateTimeZone('Asia/Manila')))->format('M j');
                    } catch (Throwable) {
                        $learnerHomeTaskDueLabel = 'View task';
                    }
                }
                if (($learnerHomeUpcomingTask['kind'] ?? '') === 'assessment') {
                    $learnerHomeTaskUrl = tab_url('learner_assessment.php?assessment=' . (int)$learnerHomeUpcomingTask['assessment_id']);
                } else {
                    $learnerHomeTaskUrl = tab_url('learner_assignment.php?' . http_build_query([
                        'task_id' => (int)$learnerHomeUpcomingTask['task_id'],
                        'class_id' => (int)$learnerHomeUpcomingTask['class_id'],
                    ]));
                }
            }
        ?>
        <?php endif; ?>
        <?php if (($activeTeacherTool === '' || $role !== 'teacher') && ($role !== 'school_head' || $activeSchoolHeadPage === 'overview')): ?>
        <div class="dashboard-heading">
            <div>
                <p class="eyebrow<?= in_array($role, ['teacher', 'school_head', 'learner'], true) ? ' teacher-portal-badge' : '' ?>"><?php if ($role === 'teacher'): ?><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="m1 5 7-3 7 3-7 3-7-3Z"/><path d="M4 6.3v3c2.4 1.7 5.6 1.7 8 0v-3M14 5v3"/></svg><?php elseif ($role === 'school_head'): ?><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M2 14V6l6-3 6 3v8M1 14h14M5 14V9h6v5M6 6.5h.01M10 6.5h.01"/></svg><?php elseif ($role === 'learner'): ?><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M1.5 4.5c2.4-.8 4.5-.5 6.5 1v8c-2-1.5-4.1-1.8-6.5-1v-8Zm13 0c-2.4-.8-4.5-.5-6.5 1v8c2-1.5 4.1-1.8 6.5-1v-8Z"/></svg><?php endif; ?><?= e(strtoupper(role_label($role))) ?> PORTAL</p>
                <h1><?= e($timeGreeting) ?>, <?= in_array($role, ['teacher', 'school_head'], true) && ($user['gender'] ?? '') === 'male' ? 'Mr. ' : (in_array($role, ['teacher', 'school_head'], true) && ($user['gender'] ?? '') === 'female' ? 'Ms. ' : '') ?><?= e($user['full_name']) ?><span class="hello-mark" aria-hidden="true"><?php if ($role === 'teacher'): ?><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="3.4"/><path d="M12 2.5v2.2M12 19.3v2.2M4.93 4.93l1.56 1.56m11.02 11.02 1.56 1.56M2.5 12h2.2m14.6 0h2.2M4.93 19.07l1.56-1.56M17.51 6.49l1.56-1.56"/></svg><?php else: ?><svg class="hello-mark-star" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true" focusable="false"><path d="M12 1.5c.48 0 .89.38 1.04 1.12.82 4.04 1.8 5.02 5.84 5.84.74.15 1.12.56 1.12 1.04s-.38.89-1.12 1.04c-4.04.82-5.02 1.8-5.84 5.84-.15.74-.56 1.12-1.04 1.12s-.89-.38-1.04-1.12c-.82-4.04-1.8-5.02-5.84-5.84C4.38 10.39 4 9.98 4 9.5s.38-.89 1.12-1.04c4.04-.82 5.02-1.8 5.84-5.84.15-.74.56-1.12 1.04-1.12Z"/><path d="M19.1 14.8c.23 0 .41.19.48.51.36 1.78.79 2.21 2.57 2.57.33.07.51.25.51.48s-.18.41-.51.48c-1.78.36-2.21.79-2.57 2.57-.07.33-.25.51-.48.51s-.41-.18-.48-.51c-.36-1.78-.79-2.21-2.57-2.57-.33-.07-.51-.25-.51-.48s.18-.41.51-.48c1.78-.36 2.21-.79 2.57-2.57.07-.32.25-.51.48-.51Z"/></svg><?php endif; ?></span></h1>
                <p class="dashboard-subtitle"><?= $role === 'learner' ? 'Here is a clear view of your learning journey.' : ($role === 'teacher' ? 'Manage lessons, assessments, learner grades, and attendance in one place.' : ($role === 'school_head' ? 'Review school finances, staff access, and lesson plans awaiting final approval.' : 'A thoughtful overview of your school resources.')) ?></p>
                <?php if (in_array($role, ['teacher', 'school_head', 'learner'], true)): ?><p class="dashboard-updated"><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="6.25"/><path d="M8 4.5v3.8l2.5 1.5"/></svg><span>Updated <?= e(date('M j, Y, g:i A')) ?></span></p><?php endif; ?>
            </div>
            <?php if ($role === 'learner'): $learnerDeppyIsGirl = in_array(strtolower(trim((string)($user['gender'] ?? ''))), ['female', 'f'], true); ?><img class="learner-deppy-home-image<?= $learnerDeppyIsGirl ? ' learner-deppy-home-image-girl' : '' ?>" src="<?= $learnerDeppyIsGirl ? 'assets/images/depedmascot-girl-wave.png' : 'assets/images/depedmascot-wave.png' ?>" alt="Deppy waving" loading="eager"><?php endif; ?>
            <?php if ($role === 'teacher'): ?>
            <div class="teacher-hero-quick-actions">
                <nav class="teacher-quick-actions" aria-label="Teacher quick actions">
                    <a class="teacher-quick-action" href="<?= e(tab_url('teacher_sf1_import.php')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></span><span><b>Import SF1 roster</b><small>Add learners from a school register</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url('teacher_lessons.php?create=1')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17"/></svg></span><span><b>Create a lesson plan</b><small>Set topics and learning objectives</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url('teacher_assessments.php')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4.5" width="14" height="17" rx="2"/><path d="M9 4.5v-2h6v2M8.5 12l2 2 5-5"/></svg></span><span><b>Build an assessment</b><small>Prepare a quiz or examination</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url('teacher_subject_scorebook.php')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 5.5c3-1.5 6-.8 9 1v14c-3-1.8-6-2.5-9-1V5.5ZM21 5.5c-3-1.5-6-.8-9 1v14c3-1.8 6-2.5 9-1V5.5Z"/><path d="M6.5 9h2M6.5 12h2M15.5 9h2M15.5 12h2"/></svg></span><span><b>Open Class Record</b><small>Enter scores and review term totals</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url('teacher_attendance.php')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1.5a6 6 0 0 1 12 0V20M16 5.5a3 3 0 0 1 0 5.5M18 14a4 4 0 0 1 3 4v2"/></svg></span><span><b>Record attendance</b><small>Update today's class attendance</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url('teacher_research_projects.php')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4V21H6zM14 3.5v4h4M9 12h6M9 16h6"/><path d="m4 8-1.5 1.5L4 11"/></svg></span><span><b>Research &amp; Projects</b><small>Prepare proposals and track school review</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                </nav>
            </div>
            <?php elseif ($role === 'school_head'): ?>
            <div class="teacher-hero-quick-actions">
                <nav class="teacher-quick-actions school-head-quick-actions" aria-label="School head quick actions">
                    <a class="teacher-quick-action" href="<?= e(tab_url($schoolHeadPages['research-proposals']['file'])) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3.5h8l4 4V21H6zM14 3.5v4h4M9 12h6M9 16h6"/><path d="m8 8 1.5 1.5L12 7"/></svg></span><span><b>Approve proposals</b><small>Review proposals approved by the subject coordinator</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url($schoolHeadPages['sf4']['file'])) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="4" width="17" height="17" rx="2"/><path d="M7.5 2.5v3m9-3v3M3.5 9h17M7 13h3m-3 4h3m4-4h3m-3 4h3"/></svg></span><span><b>Prepare SF4</b><small>Consolidate monthly movement and attendance</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url($schoolHeadPages['add-budget']['file'])) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3v18M17 7.5c0-1.9-2.2-3.5-5-3.5S7 5.2 7 7s1.4 2.7 4.7 3.3 5.3 1.8 5.3 3.8-2.3 3.9-5 3.9-5-1.5-5-3.7"/></svg></span><span><b>Add a budget</b><small>Set a school year allocation</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url($schoolHeadPages['allocation']['file'])) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19.5h16M6 16V8m4 8V4m4 12v-5m4 5V7"/><path d="m4 7 5-3 4 7 6-4"/></svg></span><span><b>Allocate funds</b><small>Assign budget to categories</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                    <a class="teacher-quick-action" href="<?= e(tab_url($schoolHeadPages['record-expense']['file'])) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="2"/><path d="M8 3v4m8-4v4M4 9h16M8 13h8m-8 3h5"/></svg></span><span><b>Record an expense</b><small>Keep the financial record current</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a>
                </nav>
            </div>
            <?php elseif ($role === 'learner'): ?>
            <div class="teacher-hero-quick-actions learner-desktop-quick-links" data-mascot-tour="learner-quick-links"><?php include __DIR__ . '/includes/learner_quick_links.php'; ?></div>
            <?php endif; ?>
            <?php if (!in_array($role, ['teacher', 'school_head'], true)): ?>
                <div class="profile-chip"><span class="profile-avatar"><?= e(initials($user['full_name'])) ?></span><span><b><?= e($user['full_name']) ?></b><small><?= e(role_label($role)) ?></small></span><span class="profile-caret">&#8964;</span></div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php if ($notice): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($message): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
        <?php $isTosSaveError = $activeTeacherTool === 'tos' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (string)($_POST['action'] ?? '') === 'save_teacher_term_tos'; ?>
        <?php if ($error && !$isTosSaveError): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

        <?php if ($role === 'learner'): ?>
        <div class="teacher-workspace learner-workspace">
            <?php include __DIR__ . '/includes/learner_sidebar.php'; ?>
            <div class="teacher-main learner-main">
        <div class="learner-home-mobile-feed" aria-label="Your learning overview">
            <a class="learner-home-streak" href="<?= e(tab_url('learner_streak.php')) ?>" aria-label="Daily Streak: <?= $learnerHomeStreakDays === null ? 'unavailable' : $learnerHomeStreakDays . ' ' . ($learnerHomeStreakDays === 1 ? 'day' : 'days') ?>. Open your streak page.">
                <span class="learner-home-streak-icon" aria-hidden="true"><svg viewBox="0 0 40 48"><path d="M23.1 2.5c1.4 8.2-2.8 10.4-5.7 14.8-2.1-2.1-3-4.7-2.5-7.8C8.8 14.2 4.8 21.1 5.2 28.2 5.7 38 12.3 45 21.1 45c8.1 0 13.7-5.9 13.7-14.3 0-7.9-4.3-14.8-11.7-28.2Z" fill="#ff6947"/><path d="M21.5 19.1c.7 4.2-3.2 6.2-4.2 9.4-1.2 3.8.8 8.1 4.5 8.1 3.1 0 5.3-2.6 5.3-6.3 0-3.6-1.8-6.8-5.6-11.2Z" fill="#ffc33e"/></svg></span>
                <div class="learner-home-streak-copy"><h2>Daily Streak</h2><p>Learn, open a resource, or visit your dashboard daily.</p></div>
                <span class="learner-home-streak-divider" aria-hidden="true"></span>
                <span class="learner-home-streak-progress"><b data-learner-streak-count data-count-format="days"><?= $learnerHomeStreakDays === null ? '—' : $learnerHomeStreakDays . ' ' . ($learnerHomeStreakDays === 1 ? 'day' : 'days') ?></b><small><?= $learnerHomeStreakDays === null ? 'Streak unavailable' : 'and counting' ?></small></span>
            </a>

            <section class="learner-home-section learner-home-subjects" aria-labelledby="learner-home-subjects-title">
                <div class="learner-home-section-heading"><h2 id="learner-home-subjects-title"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5M3 16.5 12 21l9-4.5"/></svg>My Subjects</h2><a href="<?= e(tab_url('learner_subjects.php')) ?>">View All <span aria-hidden="true">&#8594;</span></a></div>
                <?php if ($learnerSubjects): ?>
                    <div class="learner-home-subject-grid">
                        <?php foreach (array_slice($learnerSubjects, 0, 5) as $homeSubject):
                            $homeSubjectName = (string)($homeSubject['subject_name'] ?? 'Subject');
                            $homeSubjectKey = mb_strtolower($homeSubjectName);
                            if (str_contains($homeSubjectKey, 'english')) $homeSubjectCategory = 'english';
                            elseif (str_contains($homeSubjectKey, 'math')) $homeSubjectCategory = 'math';
                            elseif (str_contains($homeSubjectKey, 'science')) $homeSubjectCategory = 'science';
                            elseif (str_contains($homeSubjectKey, 'araling') || str_contains($homeSubjectKey, 'panlipunan') || str_contains($homeSubjectKey, 'social')) $homeSubjectCategory = 'social';
                            elseif (str_contains($homeSubjectKey, 'mapeh') || str_contains($homeSubjectKey, 'music') || str_contains($homeSubjectKey, 'art') || str_contains($homeSubjectKey, 'physical education')) $homeSubjectCategory = 'mapeh';
                            else $homeSubjectCategory = 'default';
                        ?>
                            <article class="learner-home-subject-tile learner-home-subject-<?= e($homeSubjectCategory) ?>" title="<?= e($homeSubjectName) ?>">
                                <svg class="learner-home-subject-icon" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
                                    <?php if ($homeSubjectCategory === 'math'): ?><rect x="5" y="4" width="22" height="24" rx="4"/><path d="M11 10h4m-2-2v4m6 0 4-4m-4 0 4 4m-11 5h4m-2-2v4m7-2h4m-2-2v4"/>
                                    <?php elseif ($homeSubjectCategory === 'science'): ?><path d="M12 4h8m-6 0v8l-7 12a2 2 0 0 0 1.8 3h14.4a2 2 0 0 0 1.8-3l-7-12V4"/><path d="M10 21h12M13 18h.01m6-3h.01"/>
                                    <?php elseif ($homeSubjectCategory === 'social'): ?><circle cx="16" cy="16" r="12"/><path d="M4 16h24M16 4c3.4 3.3 5 7.3 5 12s-1.6 8.7-5 12c-3.4-3.3-5-7.3-5-12s1.6-8.7 5-12ZM7 8h18M7 24h18"/>
                                    <?php elseif ($homeSubjectCategory === 'mapeh'): ?><path d="M19 21V7l9-2v14"/><ellipse cx="16" cy="22" rx="3" ry="2.5"/><ellipse cx="25" cy="20" rx="3" ry="2.5"/><path d="M19 10l9-2"/>
                                    <?php else: ?><path d="M16 7c-3.5-2.5-7.5-3.2-12-2v20c4.5-1.2 8.5-.5 12 2V7Zm0 0c3.5-2.5 7.5-3.2 12-2v20c-4.5-1.2-8.5-.5-12 2V7Z"/><path d="M16 7v20"/><?php endif; ?>
                                </svg>
                                <span><?= e($homeSubjectName) ?></span>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><p class="learner-home-empty">Your linked subjects will appear here.</p><?php endif; ?>
            </section>

            <section class="learner-home-section learner-home-upcoming" aria-labelledby="learner-home-upcoming-title">
                <div class="learner-home-section-heading"><h2 id="learner-home-upcoming-title"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 13h3m-3 4h7"/></svg>Upcoming Work</h2><a href="<?= e(tab_url('learner_assignments.php')) ?>">View All <span aria-hidden="true">&#8594;</span></a></div>
                <?php if ($learnerHomeUpcomingTask !== null): ?>
                    <a class="learner-home-task-row" href="<?= e($learnerHomeTaskUrl) ?>">
                        <span class="learner-home-task-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="3.5" width="14" height="17" rx="2"/><path d="M9 3.5v3h6v-3M8.5 11h7m-7 4h7"/></svg></span>
                        <span class="learner-home-task-copy"><b><?= ($learnerHomeUpcomingTask['kind'] ?? '') === 'assessment' ? e(ucfirst((string)$learnerHomeUpcomingTask['assessment_phase']) . ' assessment') : e((string)($learnerHomeUpcomingTask['subject_name'] ?: 'Classwork')) ?></b><span><?= e((string)$learnerHomeUpcomingTask['title']) ?></span><small><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17"/></svg><?= $learnerHomeTaskDueLabel === 'No due date' ? 'No due date' : 'Due ' . e($learnerHomeTaskDueLabel) ?></small></span>
                        <span class="learner-home-task-arrow" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg></span>
                    </a>
                <?php else: ?><a class="learner-home-task-empty" href="<?= e(tab_url('learner_assignments.php')) ?>"><span>No upcoming work</span><small>Assignments and assessments from your teachers will appear here.</small><span aria-hidden="true">&#8594;</span></a><?php endif; ?>
            </section>
            </section>

            <section class="learner-home-quote" aria-label="A learning reminder">
                <svg class="learner-home-trophy-art" viewBox="0 0 110 82" aria-hidden="true" focusable="false"><path d="M24 58h62v10H24z" fill="#e84854"/><path d="M30 49h54v10H30z" fill="#2781df"/><path d="M37 41h40v9H37z" fill="#f7c443"/><path d="M52 18h12v19H52z" fill="#f5b92f"/><path d="M48 16h20v7H48z" fill="#ffd25e"/><path d="M52 36c0 7-5 9-8 10h28c-4-2-8-4-8-10" fill="#f2a91c"/><path d="M48 20c-9-1-12 5-8 12 2 4 6 5 12 5M68 20c9-1 12 5 8 12-2 4-6 5-12 5" fill="none" stroke="#f1a91b" stroke-width="4" stroke-linecap="round"/><path d="M57 25l2.4 4.8 5.3.8-3.8 3.7.9 5.2-4.8-2.5-4.8 2.5.9-5.2-3.8-3.7 5.3-.8L57 25Z" fill="#fff"/><path d="M46 76h34" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg>
                <span class="learner-home-quote-divider" aria-hidden="true"></span>
                <blockquote>&ldquo;Small steps in learning today lead to big dreams tomorrow!&rdquo;</blockquote>
            </section>
        </div>
        <div class="learner-home-desktop-engagement">
            <a class="learner-home-desktop-streak" href="<?= e(tab_url('learner_streak.php')) ?>">
                <span class="learner-home-desktop-streak-icon" aria-hidden="true"><svg viewBox="0 0 40 48"><path d="M23.1 2.5c1.4 8.2-2.8 10.4-5.7 14.8-2.1-2.1-3-4.7-2.5-7.8C8.8 14.2 4.8 21.1 5.2 28.2 5.7 38 12.3 45 21.1 45c8.1 0 13.7-5.9 13.7-14.3 0-7.9-4.3-14.8-11.7-28.2Z" fill="#ff6947"/><path d="M21.5 19.1c.7 4.2-3.2 6.2-4.2 9.4-1.2 3.8.8 8.1 4.5 8.1 3.1 0 5.3-2.6 5.3-6.3 0-3.6-1.8-6.8-5.6-11.2Z" fill="#ffc33e"/></svg></span>
                <span class="learner-home-desktop-streak-copy"><small>YOUR LEARNING STREAK</small><b><span data-learner-streak-count><?= $learnerHomeStreakDays === null ? '—' : $learnerHomeStreakDays ?></span> <span data-learner-streak-unit><?= $learnerHomeStreakDays === 1 ? 'day' : 'days' ?></span></b><span>Learn, open a resource, or visit your dashboard daily.</span><i>View streak details <span aria-hidden="true">→</span></i></span>
            </a>
        </div>
        <div class="dash-summary-grid learner-summary"><article class="summary-card" data-mascot-tour="learner-attendance"><div class="summary-card-head"><span>Attendance</span><span class="summary-icon mint-icon">✓</span></div><strong><?= $attendancePct === null ? '—' : $attendancePct . '%' ?></strong><small><?= $attendancePct === null ? 'Records will appear here' : 'Present or late in recorded days' ?></small><div class="summary-bottom"><span class="status-dot good-dot"></span><?= $attendancePct === null ? 'Waiting for school records' : 'Based on recorded attendance' ?></div></article><article class="summary-card" data-mascot-tour="learner-results"><div class="summary-card-head"><span>Assessment results</span><span class="summary-icon blue-icon">&#8599;</span></div><strong><?= $totalScores ?></strong><small>Scores recorded for this account</small><div class="summary-bottom"><span class="status-dot blue-status"></span>Latest results below</div></article><article class="summary-card progress-summary" data-mascot-tour="learner-progress"><div class="summary-card-head"><span>Academic progress</span><span class="summary-icon gold-icon">✳</span></div><strong><?= $average === null ? '—' : number_format($average, 1) . '%' ?></strong><small><?= $average === null ? 'Your progress will build over time' : 'Average across subject scores and assessments' ?></small><div class="progress-track"><span style="width: <?= e((string)min(100, $average ?? 0)) ?>%"></span></div></article></div>
        <?php if ($qrAttendanceSchemaReady): ?><a class="learner-today-attendance-card" href="<?= e(tab_url('learner_attendance.php')) ?>"><span class="learner-today-attendance-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3m-3 3h7"/></svg></span><span class="learner-today-attendance-copy"><small>TODAY’S ATTENDANCE</small><b>School arrival · <?= $learnerTodayArrival ? 'Arrived at ' . e(date('g:i A', strtotime((string)$learnerTodayArrival))) : 'Not recorded yet' ?></b><span><?= $learnerTodayClasses['total'] > 0 ? 'Class sessions · ' . (int)$learnerTodayClasses['recorded'] . ' of ' . (int)$learnerTodayClasses['total'] . ' recorded' . ((int)$learnerTodayClasses['late'] > 0 ? ' · ' . (int)$learnerTodayClasses['late'] . ' late' : '') : 'No subject sessions scheduled today' ?></span></span><span class="learner-today-attendance-link">View attendance <b aria-hidden="true">↗</b></span></a><?php endif; ?>
        <section class="learner-announcements-preview" data-mascot-tour="learner-announcements" aria-labelledby="learner-announcements-preview-title"><div class="learner-announcements-preview-heading"><div><p class="eyebrow">FROM YOUR TEACHERS</p><h2 id="learner-announcements-preview-title">Announcements</h2></div><a href="<?= e(tab_url('learner_announcements.php')) ?>">View all</a></div><?php if ($learnerAnnouncementPreview): ?><div class="learner-announcements-preview-list"><?php foreach ($learnerAnnouncementPreview as $announcement): ?><a class="learner-announcements-preview-item<?= $announcement['read_at'] === null ? ' is-unread' : '' ?>" href="<?= e(tab_url('learner_announcements.php?announcement_id=' . (int)$announcement['id'])) ?>"><b><?= e($announcement['title']) ?></b><small><?= e($announcement['teacher_name']) ?> · <?= e(date('M j, Y', strtotime((string)$announcement['published_at']))) ?></small><p><?= e(mb_strimwidth((string)$announcement['body'], 0, 160, '…', 'UTF-8')) ?></p></a><?php endforeach; ?></div><?php else: ?><p class="learner-announcements-preview-empty">Class updates from your teachers will appear here.</p><?php endif; ?></section>
        <section class="learner-mobile-quick-links" data-mascot-tour="learner-quick-links" aria-labelledby="learner-mobile-links-title"><div class="dash-section-heading"><div><p class="eyebrow">LEARNING SHORTCUTS</p><h2 id="learner-mobile-links-title">Quick links</h2></div></div><?php include __DIR__ . '/includes/learner_quick_links.php'; ?></section>
        <section class="dash-section learner-subjects-section" data-mascot-tour="learner-subjects"><div class="dash-section-heading"><div><p class="eyebrow">YOUR CLASSROOM</p><h2>My subjects</h2></div><span class="panel-count"><?= count($learnerSubjects) ?> <?= count($learnerSubjects) === 1 ? 'subject' : 'subjects' ?></span></div><?php if (!$learnerSubjects): ?><div class="learner-subjects-empty"><span class="learner-subject-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><div><b>No subjects linked yet</b><p>Subjects assigned to your enrolled classroom will appear here.</p></div></div><?php else: ?><div class="learner-subject-grid"><?php foreach ($learnerSubjects as $subject): ?><article class="learner-subject-card"><span class="learner-subject-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5A3.5 3.5 0 0 1 7.5 2H20v17H7.5A3.5 3.5 0 0 0 4 22V5.5Z"/><path d="M4 6v14m5-13h7m-7 4h7"/></svg></span><div class="learner-subject-content"><h3><?= e($subject['subject_name']) ?></h3><p><?= e(teacher_subject_section_label((string)$subject['grade_level'], (string)$subject['section_name'])) ?></p><?php if (trim((string)($subject['description'] ?? '')) !== ''): ?><small><?= e($subject['description']) ?></small><?php endif; ?><span class="learner-subject-teacher">Teacher: <?= e($subject['teacher_name']) ?></span></div></article><?php endforeach; ?></div><?php endif; ?></section>


            </div>
        </div>
        <?php elseif ($role === 'teacher'):
            $teacherIlawPlans = [];
            $assessmentItems = [];
            $assessmentTos = [];
            $learners = [];
            $teacherSubjects = [];
            $teacherScoreTypes = [];
            $teacherScoreItems = [];
            $subjectScoreRecords = [];
            if ($teacherDashboardOverviewFastPath) {
                $lessonCountQuery = $pdo->prepare('SELECT COUNT(*) FROM lesson_plans WHERE teacher_id = ?');
                $lessonCountQuery->execute([(int)$user['id']]);
                $lessonCount = (int)$lessonCountQuery->fetchColumn();
                $lessonQuery = $pdo->prepare('SELECT id, subject, topic, lesson_date FROM lesson_plans WHERE teacher_id = ? AND lesson_date >= ? ORDER BY lesson_date, id DESC LIMIT 4');
                $lessonQuery->execute([(int)$user['id'], $today]);
                $lessons = $lessonQuery->fetchAll();

                $assessmentCountQuery = $pdo->prepare('SELECT COUNT(*) FROM assessments WHERE teacher_id = ?');
                $assessmentCountQuery->execute([(int)$user['id']]);
                $assessmentCount = (int)$assessmentCountQuery->fetchColumn();
                $assessmentStatusFilter = $teacherAssessmentStatusSchemaReady ? " AND a.assessment_status = 'published'" : '';
                $assessmentQuery = $pdo->prepare("SELECT a.id, a.title, a.assessment_type, a.due_date, lp.subject FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.teacher_id = ? AND a.due_date >= ?$assessmentStatusFilter ORDER BY a.due_date, a.id DESC LIMIT 4");
                $assessmentQuery->execute([(int)$user['id'], $today]);
                $assessments = $assessmentQuery->fetchAll();

                $scoreItemQuery = $pdo->prepare('SELECT i.id, i.title, i.activity_date, s.subject_name, t.type_name FROM teacher_score_items i JOIN teacher_subjects s ON s.id = i.subject_id JOIN teacher_score_types t ON t.id = i.score_type_id WHERE i.teacher_id = ? AND i.activity_date >= ? ORDER BY i.activity_date, i.id DESC LIMIT 4');
                $scoreItemQuery->execute([(int)$user['id'], $today]);
                $teacherScoreItems = $scoreItemQuery->fetchAll();
            } else {
             if ($teacherDashboardLoadLessonPlans) {
                 $q = $pdo->prepare('SELECT * FROM lesson_plans WHERE teacher_id = ? ORDER BY lesson_date DESC, id DESC'); $q->execute([$user['id']]); $lessons = $q->fetchAll();
             } else {
                 $lessons = [];
             }
            $teacherIlawPlans = [];
            if ($activeTeacherTool === 'lesson-plans' && $ilawLessonPlanSchemaReady) {
                $workflowSelect = $ilawWorkflowSchemaReady ? 'lp.workflow_status' : "'draft' AS workflow_status";
                $feedbackSelect = $ilawWorkflowSchemaReady ? "(SELECT r.comment FROM lesson_plan_reviews r WHERE r.lesson_plan_id = lp.id AND r.comment IS NOT NULL AND r.comment <> '' ORDER BY r.id DESC LIMIT 1) AS latest_feedback" : 'NULL AS latest_feedback';
                $ilawListQuery = $pdo->prepare("SELECT lp.id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.ilaw_content, $workflowSelect, lp.updated_at, $feedbackSelect FROM lesson_plans lp WHERE lp.teacher_id = ? AND lp.ilaw_content IS NOT NULL ORDER BY lp.updated_at DESC, lp.id DESC");
                $ilawListQuery->execute([$user['id']]);
                $teacherIlawPlans = $ilawListQuery->fetchAll();
            }
             if ($teacherDashboardLoadAssessmentData) {
                 $q = $pdo->prepare('SELECT a.*, lp.subject, lp.topic, lp.lesson_date, lp.grade_level, (SELECT COUNT(*) FROM assessment_scores s WHERE s.assessment_id = a.id) score_count FROM assessments a JOIN lesson_plans lp ON lp.id = a.lesson_plan_id WHERE a.teacher_id = ? ORDER BY a.created_at DESC'); $q->execute([$user['id']]); $assessments = $q->fetchAll();
             } else {
                 $assessments = [];
             }
            $q = $pdo->prepare('SELECT * FROM teacher_subjects WHERE teacher_id = ? ORDER BY subject_name'); $q->execute([$user['id']]); $teacherSubjects = $q->fetchAll();
            $teacherScorebookSubjects = $teacherSubjects;
            if ($activeTeacherTool === 'subject-scorebook' && $teacherScoreGradeFilter !== '' && $teacherScoreSectionFilter !== '' && teacher_subject_directory_schema_ready($pdo)) {
                $classSubjectIds = teacher_subject_directory_subject_ids_for($pdo, (int)$user['id'], $teacherScoreGradeFilter, $teacherScoreSectionFilter, $teacherScoreSchoolYear);
                if ($classSubjectIds !== null) $teacherScorebookSubjects = array_values(array_filter($teacherSubjects, static fn(array $subject): bool => in_array((int)$subject['id'], $classSubjectIds, true)));
            }
            if ($activeTeacherTool === 'subjects' && $teacherSubjectSetupReady && teacher_subject_directory_schema_ready($pdo)) {
                $teacherSubjectDirectoryReady = true;
                $teacherSubjectDirectoryData = teacher_subject_directory_data($pdo, (int)$user['id']);
            }
             if ($teacherDashboardLoadScorebookSetup && $teacherSubjectSetupReady) {
                $sectionQuery = $pdo->prepare('SELECT ss.* FROM teacher_subject_sections ss JOIN teacher_subjects s ON s.id = ss.subject_id WHERE s.teacher_id = ? ORDER BY ss.grade_level, ss.section_name');
                $sectionQuery->execute([$user['id']]);
                foreach ($sectionQuery->fetchAll() as $sectionRow) $teacherSubjectSections[(int)$sectionRow['subject_id']][teacher_subject_section_key($sectionRow['grade_level'], $sectionRow['section_name'])] = $sectionRow;
            }
             $teacherScoreTypesBySubject = [];
             $teacherScorebookTypeOptions = [];
             if ($teacherDashboardLoadScorebookSetup) {
            $q = $pdo->prepare("SELECT t.*, s.subject_name, CASE WHEN t.type_name IN ('Exam', 'Other') AND EXISTS (SELECT 1 FROM teacher_score_items old_item WHERE old_item.score_type_id = t.id) THEN 1 ELSE 0 END AS is_legacy FROM teacher_score_types t JOIN teacher_subjects s ON s.id = t.subject_id WHERE t.teacher_id = ? ORDER BY t.subject_id, CASE t.type_name WHEN 'Quiz' THEN 1 WHEN 'Midterm Exam' THEN 2 WHEN 'Final Exam' THEN 3 WHEN 'Oral Presentation' THEN 4 ELSE 5 END, t.type_name"); $q->execute([$user['id']]); $teacherScoreTypes = $q->fetchAll();
            if ($teacherAssessmentSectionsReady) $teacherAssessmentTypeSections = teacher_assessment_type_sections($pdo, (int)$user['id']);
            foreach ($teacherScoreTypes as $scoreType) {
                $isLegacyName = in_array((string)$scoreType['type_name'], ['Exam', 'Other'], true);
                if (!$isLegacyName || (int)$scoreType['is_legacy'] === 1) $teacherScoreTypesBySubject[(int)$scoreType['subject_id']][] = $scoreType;
                $typeSections = $teacherAssessmentTypeSections[(int)$scoreType['id']] ?? [];
                $typeMatchesSection = teacher_assessment_type_matches($typeSections, $teacherScoreGradeFilter, $teacherScoreSectionFilter);
                if (!$isLegacyName && ($activeTeacherTool !== 'subject-scorebook' || $typeMatchesSection)) $teacherScorebookTypeOptions[] = $scoreType;
            }
             }
             if ($teacherDashboardLoadScorebookRecords) {
            $scoreQuarterSort = $teacherScoreQuarterSchemaReady ? 'COALESCE(i.quarter_number, 5), ' : '';
            $q = $pdo->prepare("SELECT i.*, s.subject_name, t.type_name, (SELECT COUNT(*) FROM teacher_score_records r WHERE r.score_item_id = i.id) score_count FROM teacher_score_items i JOIN teacher_subjects s ON s.id = i.subject_id JOIN teacher_score_types t ON t.id = i.score_type_id WHERE i.teacher_id = ? ORDER BY $scoreQuarterSort i.activity_date DESC, i.created_at DESC"); $q->execute([$user['id']]); $teacherScoreItems = $q->fetchAll();
            if ($activeTeacherTool === 'subject-scorebook' && $teacherClassRecordSchemaReady) {
                $teacherScoreItems = array_values(array_filter($teacherScoreItems, static function (array $item) use ($teacherScoreLegacyMode, $teacherScoreQuarterFilter, $teacherScoreTermFilter, $teacherScoreSchoolYear): bool {
                    if ($teacherScoreLegacyMode) return empty($item['term_number']) && ($teacherScoreQuarterFilter < 1 || (int)($item['quarter_number'] ?? 0) === $teacherScoreQuarterFilter);
                    return (int)($item['term_number'] ?? 0) === $teacherScoreTermFilter && (string)($item['school_year'] ?? '') === $teacherScoreSchoolYear;
                }));
            } elseif ($activeTeacherTool === 'subject-scorebook' && !$teacherClassRecordSchemaReady) {
                if (!$teacherScoreLegacyMode) $teacherScoreItems = [];
                elseif ($teacherScoreQuarterFilter > 0) $teacherScoreItems = array_values(array_filter($teacherScoreItems, static fn($item) => (int)($item['quarter_number'] ?? 0) === $teacherScoreQuarterFilter));
            } elseif ($activeTeacherTool === 'subject-scorebook' && $teacherScoreQuarterSchemaReady && $teacherScoreQuarterFilter > 0) {
                $teacherScoreItems = array_values(array_filter($teacherScoreItems, static fn($item) => (int)($item['quarter_number'] ?? 0) === $teacherScoreQuarterFilter));
            }
            $scoreRecordWhere = 'i.teacher_id = ?';
            $scoreRecordParams = [$user['id']];
            if ($activeTeacherTool === 'subject-scorebook' && $teacherScoreGradeFilter !== '' && $teacherScoreSectionFilter !== '') {
                $scoreRecordWhere .= ' AND lp.grade_level = ? AND lp.section_name = ?';
                $scoreRecordParams[] = $teacherScoreGradeFilter;
                $scoreRecordParams[] = $teacherScoreSectionFilter;
            }
            if ($activeTeacherTool === 'subject-scorebook' && $teacherClassRecordSchemaReady) {
                if ($teacherScoreLegacyMode) {
                    $scoreRecordWhere .= ' AND i.term_number IS NULL';
                    if ($teacherScoreQuarterFilter > 0) { $scoreRecordWhere .= ' AND i.quarter_number = ?'; $scoreRecordParams[] = $teacherScoreQuarterFilter; }
                } else {
                    $scoreRecordWhere .= ' AND i.term_number = ? AND i.school_year = ?';
                    array_push($scoreRecordParams, $teacherScoreTermFilter, $teacherScoreSchoolYear);
                }
            } elseif ($activeTeacherTool === 'subject-scorebook' && $teacherScoreQuarterSchemaReady && $teacherScoreQuarterFilter > 0) {
                $scoreRecordWhere .= ' AND i.quarter_number = ?';
                $scoreRecordParams[] = $teacherScoreQuarterFilter;
            }
            $scoreRecordLimit = $activeTeacherTool === 'subject-scorebook' ? 50 : 15;
            $scoreQuarterSelect = $teacherScoreQuarterSchemaReady ? 'i.quarter_number' : 'NULL';
            $scoreTermSelect = $teacherClassRecordSchemaReady ? 'i.term_number, i.school_year, i.grade_component' : 'NULL AS term_number, NULL AS school_year, NULL AS grade_component';
            $q = $pdo->prepare("SELECT r.*, u.full_name, lp.grade_level, lp.section_name, i.title, i.total_points, $scoreQuarterSelect AS quarter_number, $scoreTermSelect, s.subject_name, t.type_name FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id JOIN teacher_subjects s ON s.id = i.subject_id JOIN teacher_score_types t ON t.id = i.score_type_id JOIN users u ON u.id = r.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id WHERE $scoreRecordWhere ORDER BY r.updated_at DESC LIMIT $scoreRecordLimit"); $q->execute($scoreRecordParams); $subjectScoreRecords = $q->fetchAll();
             }
            if ($activeTeacherTool === 'subject-scorebook' && $teacherScoreGradeFilter !== '' && $teacherScoreSectionFilter !== '') {
                $classroomRecordFilterSql = '';
                $classroomRecordParams = [];
                if ($teacherClassRecordSchemaReady) {
                    if ($teacherScoreLegacyMode) $classroomRecordFilterSql = ' AND a.term_number IS NULL';
                    else { $classroomRecordFilterSql = ' AND a.term_number = ? AND a.school_year = ?'; $classroomRecordParams = [$teacherScoreTermFilter, $teacherScoreSchoolYear]; }
                }
                $classroomScoreQuery = $pdo->prepare("SELECT s.*, u.full_name, lp.grade_level, lp.section_name, a.title, a.total_points, NULL AS quarter_number, a.term_number, a.school_year, a.grade_component, lp_plan.subject AS subject_name, a.assessment_type AS type_name, 'classroom' AS score_source FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id JOIN lesson_plans lp_plan ON lp_plan.id = a.lesson_plan_id JOIN users u ON u.id = s.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id WHERE a.teacher_id = ? AND lp.grade_level = ? AND lp.section_name = ?$classroomRecordFilterSql ORDER BY s.updated_at DESC LIMIT 50");
                $classroomScoreQuery->execute([$user['id'], $teacherScoreGradeFilter, $teacherScoreSectionFilter, ...$classroomRecordParams]);
                foreach ($classroomScoreQuery->fetchAll() as $classroomScoreRecord) {
                    $classroomScoreRecord['type_name'] = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomScoreRecord['type_name']);
                    $subjectScoreRecords[] = $classroomScoreRecord;
                }
                usort($subjectScoreRecords, static fn(array $left, array $right): int => strcmp((string)$right['updated_at'], (string)$left['updated_at']));
                $subjectScoreRecords = array_slice($subjectScoreRecords, 0, 50);
            }
            $assessmentItems = [];
            $assessmentTos = [];
             if ($activeTeacherTool === '' && !$teacherDashboardOverviewFastPath && $assessments) {
                $assessmentIds = array_map(static fn($assessment) => (int)$assessment['id'], $assessments);
                $marks = implode(',', array_fill(0, count($assessmentIds), '?'));
                $itemsQuery = $pdo->prepare("SELECT * FROM assessment_items WHERE assessment_id IN ($marks) ORDER BY assessment_id, item_order");
                $itemsQuery->execute($assessmentIds);
                foreach ($itemsQuery->fetchAll() as $item) {
                    $assessmentId = (int)$item['assessment_id'];
                    $assessmentItems[$assessmentId][] = $item;
                    $objective = trim((string)$item['objective_focus']);
                    $level = $item['cognitive_level'];
                    if ($objective !== '') {
                        if (!isset($assessmentTos[$assessmentId][$objective][$level])) $assessmentTos[$assessmentId][$objective][$level] = ['count' => 0, 'points' => 0.0];
                        $assessmentTos[$assessmentId][$objective][$level]['count']++;
                        $assessmentTos[$assessmentId][$objective][$level]['points'] += (float)$item['points'];
                    }
                }
            }
             $learners = [];
             if ($teacherDashboardLoadScorebookRecords) {
             $teacherClassRosterTables = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('teacher_classes', 'teacher_class_learners')");
             if ((int)$teacherClassRosterTables->fetchColumn() === 2) {
                $learnerQuery = $pdo->prepare("SELECT DISTINCT u.id, u.full_name, c.grade_level, c.section_name FROM teacher_classes c JOIN teacher_class_learners cl ON cl.class_id = c.id AND cl.is_active = 1 JOIN users u ON u.id = cl.learner_user_id WHERE c.teacher_id = ? AND u.role = 'learner' AND u.status = 'active' ORDER BY c.grade_level, c.section_name, u.full_name");
                $learnerQuery->execute([$user['id']]);
                $learners = $learnerQuery->fetchAll();
            }
            if (!$learners && $teacherSubjectSetupReady) {
                $learnerQuery = $pdo->prepare("SELECT DISTINCT u.id, u.full_name, lp.grade_level, lp.section_name FROM teacher_subjects ts JOIN teacher_subject_sections ss ON ss.subject_id = ts.id JOIN learner_profiles lp ON lp.grade_level = ss.grade_level AND lp.section_name = ss.section_name JOIN users u ON u.id = lp.user_id WHERE ts.teacher_id = ? AND u.role = 'learner' AND u.status = 'active' ORDER BY lp.grade_level, lp.section_name, u.full_name");
                $learnerQuery->execute([$user['id']]);
                $learners = $learnerQuery->fetchAll();
            }
             }
            foreach ($learners as $learner) {
                $gradeOption = trim((string)($learner['grade_level'] ?? ''));
                $sectionOption = trim((string)($learner['section_name'] ?? ''));
                if ($gradeOption !== '' && $sectionOption !== '') $lessonScoreClassOptions[teacher_subject_section_key($gradeOption, $sectionOption)] = ['grade_level' => $gradeOption, 'section_name' => $sectionOption];
            }
            uasort($lessonScoreClassOptions, static fn(array $a, array $b): int => strnatcasecmp($a['grade_level'], $b['grade_level']) ?: strnatcasecmp($a['section_name'], $b['section_name']));
            if ($activeTeacherTool === 'subject-scorebook') {
                foreach ($learners as $learner) {
                    $gradeOption = trim((string)($learner['grade_level'] ?? ''));
                    $sectionOption = trim((string)($learner['section_name'] ?? ''));
                    if ($gradeOption !== '' && $sectionOption !== '') {
                        $teacherScoreGradeOptions[$gradeOption] = true;
                        $teacherScoreClassOptions[teacher_subject_section_key($gradeOption, $sectionOption)] = ['grade_level' => $gradeOption, 'section_name' => $sectionOption];
                    }
                    if ($sectionOption !== '' && ($teacherScoreGradeFilter === '' || $teacherScoreGradeFilter === $gradeOption)) $teacherScoreSectionOptions[$sectionOption] = true;
                    if ($teacherScoreGradeFilter !== '' && $teacherScoreSectionFilter !== '' && $gradeOption === $teacherScoreGradeFilter && $sectionOption === $teacherScoreSectionFilter) $teacherScoreFilteredLearners[] = $learner;
                }
                $teacherScoreGradeOptions = array_keys($teacherScoreGradeOptions);
                $teacherScoreSectionOptions = array_keys($teacherScoreSectionOptions);
                uasort($teacherScoreClassOptions, static fn(array $a, array $b): int => strnatcasecmp($a['grade_level'], $b['grade_level']) ?: strnatcasecmp($a['section_name'], $b['section_name']));
                $teacherScoreOwnedSubjectIds = array_map('intval', array_column($teacherScorebookSubjects, 'id'));
                if ($teacherScoreSubjectFilter > 0 && !in_array($teacherScoreSubjectFilter, $teacherScoreOwnedSubjectIds, true)) $teacherScoreSubjectFilter = 0;
                if ($teacherScoreSubjectFilter > 0 && $teacherScoreGradeFilter !== '' && $teacherScoreSectionFilter !== '') {
                    $selectedTeacherSubjectName = '';
                    foreach ($teacherScorebookSubjects as $teacherSubject) {
                        if ((int)$teacherSubject['id'] === $teacherScoreSubjectFilter) {
                            $selectedTeacherSubjectName = (string)$teacherSubject['subject_name'];
                            break;
                        }
                    }
                    foreach ($teacherScoreItems as $scoreItem) {
                        if ((int)$scoreItem['subject_id'] !== $teacherScoreSubjectFilter) continue;
                        $itemSections = $teacherAssessmentTypeSections[(int)$scoreItem['score_type_id']] ?? [];
                        if ($teacherAssessmentSectionsReady && !teacher_assessment_type_matches($itemSections, $teacherScoreGradeFilter, $teacherScoreSectionFilter)) continue;
                        $scoreItem['score_source'] = 'activity';
                        $teacherScorebookMatrixActivities[] = $scoreItem;
                    }
                    if (($teacherClassRecordSchemaReady || ($teacherScoreLegacyMode && $teacherScoreQuarterFilter === 0)) && $selectedTeacherSubjectName !== '') {
                        $selectedClassKey = teacher_subject_section_key($teacherScoreGradeFilter, $teacherScoreSectionFilter);
                        foreach ($assessments as $classroomAssessment) {
                            if ((string)$classroomAssessment['grade_level'] !== $teacherScoreGradeFilter || strcasecmp((string)$classroomAssessment['subject'], $selectedTeacherSubjectName) !== 0) continue;
                            if ($teacherAssessmentStatusSchemaReady && (string)($classroomAssessment['assessment_status'] ?? 'published') !== 'published') continue;
                            if ($teacherClassRecordSchemaReady) {
                                if ($teacherScoreLegacyMode && $teacherScoreQuarterFilter > 0) continue;
                                if ($teacherScoreLegacyMode && !empty($classroomAssessment['term_number'])) continue;
                                if (!$teacherScoreLegacyMode && ((int)($classroomAssessment['term_number'] ?? 0) !== $teacherScoreTermFilter || (string)($classroomAssessment['school_year'] ?? '') !== $teacherScoreSchoolYear)) continue;
                            }
                            $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomAssessment['assessment_type']);
                            $assessmentHasMatchingType = false;
                            $assessmentTypeIsShared = false;
                            $assessmentClassKeys = [];
                            foreach ($teacherScoreTypes as $candidateType) {
                                if (strcasecmp((string)$candidateType['subject_name'], (string)$classroomAssessment['subject']) !== 0 || strcasecmp((string)$candidateType['type_name'], $assessmentTypeLabel) !== 0) continue;
                                $assessmentHasMatchingType = true;
                                $candidateSections = array_keys($teacherAssessmentTypeSections[(int)$candidateType['id']] ?? []);
                                if (!$candidateSections) $assessmentTypeIsShared = true;
                                $assessmentClassKeys = array_merge($assessmentClassKeys, $candidateSections);
                            }
                            if ($teacherAssessmentSectionsReady && $assessmentHasMatchingType && !$assessmentTypeIsShared && !in_array($selectedClassKey, $assessmentClassKeys, true)) continue;
                            $classroomAssessment['score_source'] = 'classroom';
                            $classroomAssessment['type_name'] = 'Classroom · ' . $assessmentTypeLabel;
                            $classroomAssessment['quarter_number'] = null;
                            $teacherScorebookMatrixActivities[] = $classroomAssessment;
                        }
                    }
                    if ($teacherScorebookMatrixActivities && $teacherScoreFilteredLearners) {
                        $matrixActivityIds = [];
                        $matrixAssessmentIds = [];
                        foreach ($teacherScorebookMatrixActivities as $matrixActivity) {
                            if (($matrixActivity['score_source'] ?? 'activity') === 'classroom') $matrixAssessmentIds[] = (int)$matrixActivity['id'];
                            else $matrixActivityIds[] = (int)$matrixActivity['id'];
                        }
                        if ($matrixActivityIds) {
                            $matrixItemMarks = implode(',', array_fill(0, count($matrixActivityIds), '?'));
                            $matrixQuery = $pdo->prepare("SELECT r.score_item_id, r.learner_user_id, r.score FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id JOIN users u ON u.id = r.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id WHERE i.teacher_id = ? AND lp.grade_level = ? AND lp.section_name = ? AND u.role = 'learner' AND u.status = 'active' AND r.score_item_id IN ($matrixItemMarks)");
                            $matrixQuery->execute([$user['id'], $teacherScoreGradeFilter, $teacherScoreSectionFilter, ...$matrixActivityIds]);
                            foreach ($matrixQuery->fetchAll() as $matrixRow) $teacherScorebookMatrixScores['activity'][(int)$matrixRow['score_item_id']][(int)$matrixRow['learner_user_id']] = (float)$matrixRow['score'];
                        }
                        if ($matrixAssessmentIds) {
                            $matrixAssessmentMarks = implode(',', array_fill(0, count($matrixAssessmentIds), '?'));
                            $classroomMatrixQuery = $pdo->prepare("SELECT s.assessment_id, s.learner_user_id, s.score FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id JOIN users u ON u.id = s.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id WHERE a.teacher_id = ? AND lp.grade_level = ? AND lp.section_name = ? AND u.role = 'learner' AND u.status = 'active' AND s.assessment_id IN ($matrixAssessmentMarks)");
                            $classroomMatrixQuery->execute([$user['id'], $teacherScoreGradeFilter, $teacherScoreSectionFilter, ...$matrixAssessmentIds]);
                            foreach ($classroomMatrixQuery->fetchAll() as $matrixRow) $teacherScorebookMatrixScores['classroom'][(int)$matrixRow['assessment_id']][(int)$matrixRow['learner_user_id']] = (float)$matrixRow['score'];
                        }
                    }
                }
            }
             if ($activeTeacherTool === '') {
                 if ($teacherDashboardLoadLessonPlans) {
                     $lessonCount = count($lessons);
                 } else {
                     $lessonCountQuery = $pdo->prepare('SELECT COUNT(*) FROM lesson_plans WHERE teacher_id = ?');
                     $lessonCountQuery->execute([(int)$user['id']]);
                     $lessonCount = (int)$lessonCountQuery->fetchColumn();
                 }
                 if ($teacherDashboardLoadAssessmentData) {
                     $assessmentCount = count($assessments);
                 } else {
                     $assessmentCountQuery = $pdo->prepare('SELECT COUNT(*) FROM assessments WHERE teacher_id = ?');
                     $assessmentCountQuery->execute([(int)$user['id']]);
                     $assessmentCount = (int)$assessmentCountQuery->fetchColumn();
                 }
             } else {
                 $lessonCount = 0;
                 $assessmentCount = 0;
             }
            }
            if ($activeTeacherTool === '') {
                $q = $pdo->prepare('SELECT COUNT(*) FROM attendance WHERE recorded_by = ? AND attendance_date = ?'); $q->execute([$user['id'], $today]); $todayAttendance = (int)$q->fetchColumn();
                $q = $pdo->prepare('SELECT (SELECT COUNT(*) FROM assessment_scores WHERE recorded_by = ? AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) + (SELECT COUNT(*) FROM teacher_score_records WHERE recorded_by = ? AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY))'); $q->execute([$user['id'], $user['id']]); $recordedScores = (int)$q->fetchColumn();
            } else {
                $todayAttendance = 0;
                $recordedScores = 0;
            }
             if ($activeTeacherTool === '' && !$teacherDashboardOverviewFastPath) {
                $q = $pdo->prepare('SELECT g.*, u.full_name FROM academic_grades g JOIN users u ON u.id = g.learner_user_id WHERE g.recorded_by = ? ORDER BY g.updated_at DESC LIMIT 15'); $q->execute([$user['id']]); $gradeRecords = $q->fetchAll();
            } else {
                $gradeRecords = [];
            }
            if ($activeTeacherTool === '') {
            $pendingLearnerQuery = $pdo->query("SELECT u.id, u.full_name, u.created_at, lp.grade_level, lp.section_name FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.role = 'learner' AND u.status = 'pending' ORDER BY u.created_at ASC, u.id ASC");
            $pendingLearnerSignups = $pendingLearnerQuery->fetchAll();
            $weekStart = new DateTimeImmutable('monday this week');
            $weekStartKey = $weekStart->format('Y-m-d');
            $tomorrowKey = date('Y-m-d', strtotime($today . ' +1 day'));
            $weeklyTrendQuery = $pdo->prepare("SELECT report_date, activity_kind, score_percent FROM (SELECT attendance_date AS report_date, 'attendance' AS activity_kind, NULL AS score_percent FROM attendance WHERE recorded_by = ? AND attendance_date >= ? AND attendance_date <= ? UNION ALL SELECT DATE(s.updated_at) AS report_date, 'score' AS activity_kind, (s.score / NULLIF(a.total_points, 0)) * 100 AS score_percent FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id WHERE a.teacher_id = ? AND s.recorded_by = ? AND s.updated_at >= ? AND s.updated_at < ? UNION ALL SELECT DATE(r.updated_at) AS report_date, 'score' AS activity_kind, (r.score / NULLIF(i.total_points, 0)) * 100 AS score_percent FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id WHERE i.teacher_id = ? AND r.recorded_by = ? AND r.updated_at >= ? AND r.updated_at < ?) weekly_events ORDER BY report_date");
            $weeklyTrendQuery->execute([$user['id'], $weekStartKey, $today, $user['id'], $user['id'], $weekStartKey . ' 00:00:00', $tomorrowKey . ' 00:00:00', $user['id'], $user['id'], $weekStartKey . ' 00:00:00', $tomorrowKey . ' 00:00:00']);
            $weeklyTrendByDate = [];
            foreach ($weeklyTrendQuery->fetchAll() as $trendRow) {
                $trendDate = (string)$trendRow['report_date'];
                if (!isset($weeklyTrendByDate[$trendDate])) $weeklyTrendByDate[$trendDate] = ['attendance' => 0, 'scores' => []];
                if ($trendRow['activity_kind'] === 'attendance') $weeklyTrendByDate[$trendDate]['attendance']++;
                elseif ($trendRow['score_percent'] !== null) $weeklyTrendByDate[$trendDate]['scores'][] = (float)$trendRow['score_percent'];
            }
            $weeklyPerformanceDays = [];
            $weeklyAttendanceTotal = 0;
            $weeklyScoreTotal = 0.0;
            $weeklyScoreCount = 0;
            $weeklyAttendanceMax = 0;
            for ($weekday = 0; $weekday < 5; $weekday++) {
                $day = $weekStart->modify('+' . $weekday . ' days');
                $dayKey = $day->format('Y-m-d');
                $dayData = $weeklyTrendByDate[$dayKey] ?? ['attendance' => 0, 'scores' => []];
                $dayAverage = $dayData['scores'] ? array_sum($dayData['scores']) / count($dayData['scores']) : null;
                $weeklyPerformanceDays[] = ['label' => $day->format('D'), 'date' => $dayKey, 'attendance' => (int)$dayData['attendance'], 'average' => $dayAverage];
                $weeklyAttendanceTotal += (int)$dayData['attendance'];
                $weeklyAttendanceMax = max($weeklyAttendanceMax, (int)$dayData['attendance']);
                if ($dayData['scores']) {
                    $weeklyScoreTotal += array_sum($dayData['scores']);
                    $weeklyScoreCount += count($dayData['scores']);
                }
            }
            $weeklyAverageScore = $weeklyScoreCount > 0 ? $weeklyScoreTotal / $weeklyScoreCount : null;
            $weeklyAttendanceScale = max(1, $weeklyAttendanceMax);
            $weeklyChartHeight = 120;
            $weeklyChartBase = 174;
            $weeklyScorePoints = [];
            foreach ($weeklyPerformanceDays as $dayIndex => $performanceDay) {
                if ($performanceDay['average'] !== null) {
                    $pointX = 78 + ($dayIndex * 102);
                    $pointY = $weeklyChartBase - ($performanceDay['average'] / 100 * $weeklyChartHeight);
                    $weeklyScorePoints[] = number_format($pointX, 1, '.', '') . ',' . number_format($pointY, 1, '.', '');
                }
            }
            $weeklyScoreLine = '';
            foreach ($weeklyScorePoints as $pointIndex => $point) $weeklyScoreLine .= ($pointIndex === 0 ? 'M ' : ' L ') . $point;

            $upcomingItems = [];
            foreach ($assessments as $assessment) {
                if ($teacherAssessmentStatusSchemaReady && (string)($assessment['assessment_status'] ?? 'published') !== 'published') continue;
                if (empty($assessment['due_date']) || $assessment['due_date'] < $today) continue;
                $assessmentKind = $assessment['assessment_type'] === 'exam' ? 'exam' : 'quiz';
                $assessmentLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$assessment['assessment_type']);
                $upcomingItems[] = ['date' => $assessment['due_date'], 'title' => $assessment['title'], 'detail' => $assessment['subject'] . ' Â· ' . ($assessmentKind === 'exam' ? 'Examination' : 'Quiz'), 'tag' => $assessmentKind === 'exam' ? 'Exam' : 'Quiz', 'kind' => $assessmentKind, 'url' => 'teacher_assessments.php'];
            }
            foreach ($lessons as $lesson) {
                if (empty($lesson['lesson_date']) || $lesson['lesson_date'] < $today) continue;
                $upcomingItems[] = ['date' => $lesson['lesson_date'], 'title' => 'Lesson plan Â· ' . $lesson['subject'], 'detail' => $lesson['topic'], 'tag' => 'Lesson', 'kind' => 'lesson', 'url' => 'teacher_lessons.php'];
            }
            foreach ($teacherScoreItems as $scoreItem) {
                if (empty($scoreItem['activity_date']) || $scoreItem['activity_date'] < $today) continue;
                $upcomingItems[] = ['date' => $scoreItem['activity_date'], 'title' => $scoreItem['title'], 'detail' => $scoreItem['subject_name'] . ' Â· ' . $scoreItem['type_name'], 'tag' => 'Score', 'kind' => 'score', 'url' => 'teacher_subject_scorebook.php'];
            }
            usort($upcomingItems, static fn($left, $right) => strcmp($left['date'], $right['date']));
            $upcomingItems = array_slice($upcomingItems, 0, 4);

            $activitySql = $teacherDashboardOverviewFastPath
                ? "SELECT activity_time, activity_type, activity_title, activity_detail FROM (
                    SELECT activity_time, activity_type, activity_title, activity_detail FROM (
                        SELECT g.updated_at AS activity_time, 'grade' AS activity_type, CONCAT('Grade recorded - ', g.subject) AS activity_title, CONCAT(u.full_name, ' - ', g.term, ' - ', FORMAT(g.grade, 2)) AS activity_detail FROM academic_grades g JOIN users u ON u.id = g.learner_user_id WHERE g.recorded_by = ? ORDER BY g.updated_at DESC LIMIT 5
                    ) recent_grades
                    UNION ALL
                    SELECT activity_time, activity_type, activity_title, activity_detail FROM (
                        SELECT r.updated_at AS activity_time, 'score' AS activity_type, CONCAT('Score recorded - ', s.subject_name) AS activity_title, CONCAT(u.full_name, ' - ', i.title, ' - ', r.score, ' / ', i.total_points) AS activity_detail FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id JOIN teacher_subjects s ON s.id = i.subject_id JOIN users u ON u.id = r.learner_user_id WHERE i.teacher_id = ? AND r.recorded_by = ? ORDER BY r.updated_at DESC LIMIT 5
                    ) recent_subject_scores
                    UNION ALL
                    SELECT activity_time, activity_type, activity_title, activity_detail FROM (
                        SELECT s.updated_at AS activity_time, 'score' AS activity_type, CONCAT('Score recorded - ', lp.subject) AS activity_title, CONCAT(u.full_name, ' - ', a.title, ' - ', s.score, ' / ', a.total_points) AS activity_detail FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id JOIN lesson_plans lp ON lp.id = a.lesson_plan_id JOIN users u ON u.id = s.learner_user_id WHERE a.teacher_id = ? AND s.recorded_by = ? ORDER BY s.updated_at DESC LIMIT 5
                    ) recent_classroom_scores
                    UNION ALL
                    SELECT activity_time, activity_type, activity_title, activity_detail FROM (
                        SELECT a.updated_at AS activity_time, 'attendance' AS activity_type, CONCAT('Attendance updated - ', u.full_name) AS activity_title, CONCAT(UPPER(a.status), ' - ', DATE_FORMAT(a.attendance_date, '%b %e, %Y')) AS activity_detail FROM attendance a JOIN users u ON u.id = a.learner_user_id WHERE a.recorded_by = ? ORDER BY a.updated_at DESC LIMIT 5
                    ) recent_attendance
                    UNION ALL
                    SELECT activity_time, activity_type, activity_title, activity_detail FROM (
                        SELECT lp.created_at AS activity_time, 'lesson' AS activity_type, CONCAT('Lesson plan created - ', lp.subject) AS activity_title, CONCAT(lp.topic, ' - ', lp.grade_level) AS activity_detail FROM lesson_plans lp WHERE lp.teacher_id = ? ORDER BY lp.created_at DESC LIMIT 5
                    ) recent_lessons
                ) teacher_activity ORDER BY activity_time DESC LIMIT 5"
                : "SELECT activity_time, activity_type, activity_title, activity_detail FROM (SELECT g.updated_at AS activity_time, 'grade' AS activity_type, CONCAT('Grade recorded - ', g.subject) AS activity_title, CONCAT(u.full_name, ' - ', g.term, ' - ', FORMAT(g.grade, 2)) AS activity_detail FROM academic_grades g JOIN users u ON u.id = g.learner_user_id WHERE g.recorded_by = ? UNION ALL SELECT r.updated_at AS activity_time, 'score' AS activity_type, CONCAT('Score recorded - ', s.subject_name) AS activity_title, CONCAT(u.full_name, ' - ', i.title, ' - ', r.score, ' / ', i.total_points) AS activity_detail FROM teacher_score_records r JOIN teacher_score_items i ON i.id = r.score_item_id JOIN teacher_subjects s ON s.id = i.subject_id JOIN users u ON u.id = r.learner_user_id WHERE i.teacher_id = ? AND r.recorded_by = ? UNION ALL SELECT s.updated_at AS activity_time, 'score' AS activity_type, CONCAT('Score recorded - ', lp.subject) AS activity_title, CONCAT(u.full_name, ' - ', a.title, ' - ', s.score, ' / ', a.total_points) AS activity_detail FROM assessment_scores s JOIN assessments a ON a.id = s.assessment_id JOIN lesson_plans lp ON lp.id = a.lesson_plan_id JOIN users u ON u.id = s.learner_user_id WHERE a.teacher_id = ? AND s.recorded_by = ? UNION ALL SELECT a.updated_at AS activity_time, 'attendance' AS activity_type, CONCAT('Attendance updated - ', u.full_name) AS activity_title, CONCAT(UPPER(a.status), ' - ', DATE_FORMAT(a.attendance_date, '%b %e, %Y')) AS activity_detail FROM attendance a JOIN users u ON u.id = a.learner_user_id WHERE a.recorded_by = ? UNION ALL SELECT lp.created_at AS activity_time, 'lesson' AS activity_type, CONCAT('Lesson plan created - ', lp.subject) AS activity_title, CONCAT(lp.topic, ' - ', lp.grade_level) AS activity_detail FROM lesson_plans lp WHERE lp.teacher_id = ?) teacher_activity ORDER BY activity_time DESC LIMIT 5";
            $teacherActivityQuery = $pdo->prepare($activitySql);
            $teacherActivityQuery->execute([$user['id'], $user['id'], $user['id'], $user['id'], $user['id'], $user['id'], $user['id']]);
            $teacherActivityRows = $teacherActivityQuery->fetchAll();
            }
        ?>
        <div class="dash-summary-grid teacher-stats">
            <a class="summary-card teacher-stat-card" data-mascot-tour="teacher-lesson-plans" href="<?= e(tab_url('teacher_lessons.php')) ?>"><div class="summary-card-head"><span>Lesson plans</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v4h4M9 12h6M9 16h6"/></svg></span></div><strong><?= (int)$lessonCount ?></strong><small>Created for your classes</small><div class="summary-bottom">View lesson plans <span aria-hidden="true">&#8599;</span></div></a>
            <a class="summary-card teacher-stat-card" data-mascot-tour="teacher-assessments" href="<?= e(tab_url('teacher_assessments.php')) ?>"><div class="summary-card-head"><span>Assessments</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="4.5" width="14" height="17" rx="2"/><path d="M9 4.5v-2h6v2M8.5 11l2 2 5-5M8.5 17h7"/></svg></span></div><strong><?= (int)$assessmentCount ?></strong><small>Quizzes and examinations</small><div class="summary-bottom">Review assessments <span aria-hidden="true">&#8599;</span></div></a>
            <a class="summary-card teacher-stat-card" data-mascot-tour="teacher-scores" href="<?= e(tab_url('teacher_lesson_scores.php')) ?>"><div class="summary-card-head"><span>Scores recorded</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V11h4v9M10 20V5h4v15M16 20V8h4v12"/></svg></span></div><strong><?= $recordedScores ?></strong><small>Recorded in the last 30 days</small><div class="summary-bottom">Open lesson scores <span aria-hidden="true">&#8599;</span></div></a>
            <a class="summary-card teacher-stat-card" data-mascot-tour="teacher-attendance" href="<?= e(tab_url('teacher_attendance.php')) ?>"><div class="summary-card-head"><span>Attendance today</span><span class="summary-icon teacher-stat-icon teacher-stat-icon-red"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3M8 17h7"/></svg></span></div><strong><?= $todayAttendance ?></strong><small>Entries recorded today</small><div class="summary-bottom">Record attendance <span aria-hidden="true">&#8599;</span></div></a>
        </div>
        <?php if ($activeTeacherTool === ''): ?>

<?php if ($pendingLearnerSignups): ?>
<section class="dash-panel teacher-learner-approvals" aria-labelledby="learner-signup-approvals-title">
    <div class="panel-heading teacher-learner-approvals-heading">
        <div><p class="eyebrow">ACCOUNT REVIEW</p><h2 id="learner-signup-approvals-title">Pending learner accounts</h2><p>Review learner details before activating an account. New learner accounts are created through SF1 import.</p></div>
        <span class="panel-count"><?= count($pendingLearnerSignups) ?> pending</span>
    </div>
    <div class="teacher-learner-approval-list">
        <?php foreach ($pendingLearnerSignups as $pendingLearner): ?>
        <article class="teacher-learner-approval-row">
            <span class="profile-avatar small-avatar" aria-hidden="true"><?= e(initials($pendingLearner['full_name'])) ?></span>
            <div class="teacher-learner-approval-person"><b><?= e($pendingLearner['full_name']) ?></b><small><?= e($pendingLearner['grade_level'] ?: 'Grade not provided') ?><?= !empty($pendingLearner['section_name']) ? ' &middot; ' . e($pendingLearner['section_name']) : '' ?></small><small>Added <?= e(date('M j, Y', strtotime($pendingLearner['created_at']))) ?></small></div>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="approve_learner_signup"><input type="hidden" name="user_id" value="<?= (int)$pendingLearner['id'] ?>"><button class="button button-primary" type="submit">Approve learner</button></form>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<div class="teacher-dashboard-panels teacher-dashboard-panels-top" aria-label="Class overview">
    <section class="dash-panel dashboard-overview-card performance-overview-card" data-mascot-tour="teacher-performance" aria-labelledby="class-performance-title">
        <div class="overview-card-heading">
            <span class="overview-heading-icon overview-icon-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 20V11h4v9M10 20V5h4v15M16 20V8h4v12"/><path d="M3 20.5h18"/></svg></span>
            <div><p class="eyebrow">WEEKLY CLASS SNAPSHOT</p><h2 id="class-performance-title">Class Performance Overview</h2><p>Attendance entries and average recorded scores this week.</p></div>
            <span class="overview-period">This week</span>
        </div>
        <div class="performance-card-body">
            <div class="performance-chart-wrap">
                <svg class="performance-chart" viewBox="0 0 560 222" role="img" aria-label="Attendance entries and average score from Monday through Friday">
                    <line x1="48" y1="54" x2="520" y2="54" class="chart-grid-line"/><line x1="48" y1="114" x2="520" y2="114" class="chart-grid-line"/><line x1="48" y1="174" x2="520" y2="174" class="chart-grid-line"/>
                    <text x="40" y="58" text-anchor="end" class="chart-axis-label"><?= (int)$weeklyAttendanceScale ?></text><text x="40" y="118" text-anchor="end" class="chart-axis-label"><?= (int)floor($weeklyAttendanceScale / 2) ?></text><text x="40" y="178" text-anchor="end" class="chart-axis-label">0</text>
                    <text x="526" y="58" class="chart-axis-label">100%</text><text x="526" y="118" class="chart-axis-label">50%</text><text x="526" y="178" class="chart-axis-label">0%</text>
                    <?php foreach ($weeklyPerformanceDays as $dayIndex => $performanceDay): $chartX = 78 + ($dayIndex * 102); $barHeight = 120 * ($performanceDay['attendance'] / $weeklyAttendanceScale); $barY = 174 - $barHeight; ?>
                        <?php if ($performanceDay['attendance'] > 0): ?><rect x="<?= $chartX - 18 ?>" y="<?= number_format($barY, 1, '.', '') ?>" width="36" height="<?= number_format($barHeight, 1, '.', '') ?>" rx="7" class="chart-attendance-bar"><title><?= e($performanceDay['date']) ?>: <?= (int)$performanceDay['attendance'] ?> attendance entries</title></rect><?php endif; ?>
                        <text x="<?= $chartX ?>" y="198" text-anchor="middle" class="chart-day-label"><?= e($performanceDay['label']) ?></text>
                    <?php endforeach; ?>
                    <?php if (count($weeklyScorePoints) > 1): ?><path d="<?= e($weeklyScoreLine) ?>" class="chart-average-line"/><?php endif; ?>
                    <?php foreach ($weeklyPerformanceDays as $dayIndex => $performanceDay): if ($performanceDay['average'] !== null): $pointX = 78 + ($dayIndex * 102); $pointY = 174 - (max(0, min(100, $performanceDay['average'])) / 100 * 120); ?>
                        <circle cx="<?= $pointX ?>" cy="<?= number_format($pointY, 1, '.', '') ?>" r="4.5" class="chart-average-point"><title><?= e($performanceDay['label']) ?> average score: <?= e(number_format($performanceDay['average'], 1)) ?>%</title></circle>
                    <?php endif; endforeach; ?>
                </svg>
                <div class="performance-chart-legend"><span><i class="legend-attendance" aria-hidden="true"></i>Attendance entries</span><span><i class="legend-average" aria-hidden="true"></i>Average score</span></div>
                <?php if ($weeklyAttendanceTotal === 0 && $weeklyScoreCount === 0): ?><p class="performance-chart-empty">Your attendance and score activity for this week will appear here.</p><?php endif; ?>
            </div>
            <div class="performance-metrics">
                <div class="performance-metric"><span class="metric-icon overview-icon-purple" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 3.5 7.5 12 12l8.5-4.5L12 3Z"/><path d="m5 12 7 3.8 7-3.8M5 16l7 3.8 7-3.8"/></svg></span><div><small>Average score</small><strong><?= $weeklyAverageScore === null ? '&mdash;' : e(number_format($weeklyAverageScore, 1) . '%') ?></strong></div></div>
                <div class="performance-metric"><span class="metric-icon overview-icon-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20v-1.5a6.5 6.5 0 0 1 13 0V20M16 5.5a3.5 3.5 0 0 1 0 6.8M18 14a5 5 0 0 1 3.5 4.8V20"/></svg></span><div><small>Attendance entries</small><strong><?= (int)$weeklyAttendanceTotal ?></strong></div></div>
            </div>
        </div>
    </section>
    <section class="dash-panel dashboard-overview-card upcoming-schedule-card" data-mascot-tour="teacher-schedule" aria-labelledby="upcoming-schedule-title">
        <div class="overview-card-heading">
            <span class="overview-heading-icon overview-icon-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3M8 17h6"/></svg></span>
            <div><p class="eyebrow">UP NEXT</p><h2 id="upcoming-schedule-title">Upcoming Schedule</h2><p>Saved lesson, assessment, and score dates.</p></div>
            <span class="overview-period"><?= count($upcomingItems) ?> upcoming</span>
        </div>
        <?php if ($upcomingItems): ?><div class="upcoming-list">
            <?php foreach ($upcomingItems as $upcomingItem): ?><a class="upcoming-item" href="<?= e(tab_url($upcomingItem['url'])) ?>"><span class="upcoming-date"><b><?= e(date('d', strtotime($upcomingItem['date']))) ?></b><small><?= e(date('M', strtotime($upcomingItem['date']))) ?></small></span><span class="upcoming-copy"><b><?= e($upcomingItem['title']) ?></b><small><?= e($upcomingItem['detail']) ?></small></span><span class="upcoming-kind upcoming-kind-<?= e($upcomingItem['kind']) ?>"><?= e($upcomingItem['tag']) ?></span></a><?php endforeach; ?>
        </div><?php else: ?><div class="overview-empty-state"><span class="overview-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3"/></svg></span><b>Nothing scheduled yet</b><p>Add dates to lesson plans, assessments, or score activities to see them here.</p></div><?php endif; ?>
    </section>
</div>
<?php endif; ?>
<?php if ($activeTeacherTool !== '' && !in_array($activeTeacherTool, ['research-projects', 'classroom-tasks'], true) && !$isTeacherTosQuestionsView): ?><div class="teacher-tool-page-heading"><p class="eyebrow"><?= e($activeTeacherToolEyebrow) ?></p><h2><?= e($activeTeacherToolTitle) ?></h2><p><?= e($activeTeacherToolDescription) ?></p></div><?php endif; ?>
<div class="teacher-workspace">
    <?php $staffDashboardSidebarActive = $activeTeacherTool !== '' ? $activeTeacherTool : 'dashboard'; require __DIR__ . '/includes/staff_dashboard_sidebar.php'; ?>
    <div class="teacher-main">
<?php if ($activeTeacherTool === 'tos' && !$isLegacyAssessmentWorkspace): require __DIR__ . '/includes/teacher_tos_assessment_workspace_view.php'; elseif ($activeTeacherTool === 'tos-analysis'): require __DIR__ . '/includes/teacher_tos_item_analysis_view.php'; else: ?>
<?php if ($activeTeacherTool === 'sf1-import'): ?>
<?php if ($teacherRosterPage === 'students'): ?>
<?php require __DIR__ . '/includes/teacher_students_view.php'; ?>
<?php else: ?>
<?php require __DIR__ . '/includes/teacher_sf1_classes_view.php'; ?>
<?php endif; ?>
<?php endif; ?>
<?php if ($activeTeacherTool === 'teacher-program') require __DIR__ . '/includes/teacher_program_view.php'; ?>
<?php if ($activeTeacherTool === 'learner-records') require __DIR__ . '/includes/teacher_learner_records_view.php'; ?>
<?php if ($activeTeacherTool === 'subject-scorebook') require __DIR__ . '/includes/teacher_subject_scorebook_view.php'; ?>
<?php if ($activeTeacherTool === 'topic-progress') require __DIR__ . '/includes/teacher_topic_progress_view.php'; ?>
<?php if ($activeTeacherTool === 'research-projects') require __DIR__ . '/includes/teacher_compass_view.php'; ?>
<?php if ($activeTeacherTool === 'classroom-tasks') require __DIR__ . '/includes/teacher_classroom_workspace_view.php'; ?>
<?php if ($isLegacyAssessmentWorkspace) require __DIR__ . '/includes/teacher_assessment_workspace_view.php'; ?>
<?php if ($activeTeacherTool === 'school-documents') require __DIR__ . '/includes/teacher_school_documents_view.php'; ?>
<?php if ($activeTeacherTool === 'school-work-documents') require __DIR__ . '/includes/teacher_school_work_documents_view.php'; ?>
<?php if ($activeTeacherTool === 'sf1-import' && $teacherRosterPage === 'import' && $sf1ShowImporter): ?>
<?php require __DIR__ . '/includes/teacher_sf1_import_dialog.php'; ?>
<?php endif; ?>

<?php if ($activeTeacherTool === 'sf1-import' && $activeSf1Preview): ?>
<dialog class="sf1-class-dialog sf1-preview-dialog" id="sf1-preview-dialog" data-sf1-auto-open-preview aria-labelledby="sf1-preview-title">
    <section class="dash-panel form-panel sf1-import-panel sf1-preview-active">
        <div class="panel-heading sf1-panel-heading"><div><p class="eyebrow">CLASS ROSTER SETUP</p><h2 id="sf1-preview-title">Review SF1 learner preview</h2></div><span class="sf1-progress-badge"><span class="sf1-progress-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v5h14v-5"/></svg></span><span><b>Preview learner details</b><small><?= count($activeSf1Preview['rows']) ?> learners · Review before importing</small></span></span></div>
        <div class="sf1-data-notice"><span class="sf1-notice-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5h.01"/></svg></span><span><b>Data to be imported:</b> LRN, learner name, sex, birth date, age, birth place, mother tongue, IP / ethnic group, religion, address, parent and guardian details, contact number, remarks, grade level, and section from the School Form 1.</span></div>
        <?php require __DIR__ . '/includes/teacher_sf1_preview_form.php'; ?>
    </section>
</dialog>
<?php endif; ?><?php if ($activeTeacherTool === 'sf1-import' && !$activeSf1Preview && preg_match('/\A[a-f0-9]{32}\z/i', $sf1PreviewToken)): ?>
<?php $sf1RecoveryClassId = max(0, (int)($_GET['class_id'] ?? 0)); ?>
<dialog class="sf1-class-dialog sf1-preview-error-dialog" id="sf1-preview-error-dialog" data-sf1-auto-open-error aria-labelledby="sf1-preview-error-title" aria-describedby="sf1-preview-error-description">
    <div class="sf1-class-dialog-form"><div class="sf1-class-dialog-scroll">
        <p class="eyebrow">SF1 IMPORT</p><h2 id="sf1-preview-error-title">Preview could not be reopened</h2>
        <p id="sf1-preview-error-description"><?= e($error !== '' ? $error : 'This SF1 preview link has expired or the saved draft is no longer available. Upload the workbook again or open a saved SF1 draft from Import SF1.') ?></p>
        <div class="sf1-preview-error-actions">
            <a class="button button-quiet" href="<?= e(tab_url('teacher_sf1_import.php' . ($sf1RecoveryClassId > 0 ? '?' . http_build_query(['class_id' => $sf1RecoveryClassId]) : ''))) ?>">Return to roster</a>
            <a class="button button-primary" href="<?= e(tab_url('teacher_sf1_import.php?' . http_build_query(array_filter(['class_id' => $sf1RecoveryClassId > 0 ? $sf1RecoveryClassId : null, 'import' => '1'])))) ?>">Upload SF1 again</a>
        </div>
    </div></div>
</dialog>
<?php endif; ?>
<?php if ($activeTeacherTool === 'sf1-import' && ($activeSf1Preview || preg_match('/\A[a-f0-9]{32}\z/i', $sf1PreviewToken))): ?>
<script>
(() => {
    const dialog = document.querySelector('#sf1-preview-dialog[data-sf1-auto-open-preview], #sf1-preview-error-dialog[data-sf1-auto-open-error]');
    if (!(dialog instanceof HTMLDialogElement) || dialog.open) return;
    try {
        if (typeof dialog.showModal === 'function') {
            dialog.showModal();
            return;
        }
    } catch (error) {
        // Keep the recovery message visible if native modal opening fails.
    }
    dialog.setAttribute('open', '');
})();
</script>
<?php endif; ?>
<?php if ($activeTeacherTool === 'lesson-plans' && $ilawGeneratorMode): ?>
<section class="dash-panel form-panel ilaw-planner" id="lesson-planning" data-ilaw-planner data-ai-context data-ai-endpoint="<?= e(tab_url('teacher_ai.php')) ?>" data-ai-csrf="<?= e(csrf_token()) ?>" data-ai-csrf-tab="<?= e(current_tab_id()) ?>" data-ilaw-schema-ready="<?= $ilawLessonPlanSchemaReady ? '1' : '0' ?>" data-ilaw-workflow-ready="<?= $ilawWorkflowSchemaReady ? '1' : '0' ?>" data-ilaw-workflow-status="<?= e((string)($ilawInitialPlan['meta']['workflowStatus'] ?? 'draft')) ?>" data-ilaw-workflow-feedback="<?= e((string)($ilawInitialPlan['meta']['workflowFeedback'] ?? '')) ?>" data-ilaw-open-plan-url="<?= e(tab_url('teacher_lessons.php')) ?>" data-ilaw-display-only="<?= $ilawViewOnly ? '1' : '0' ?>" data-ilaw-blank-template="<?= !empty($ilawInitialPlan['meta']['isBlankTemplate']) ? '1' : '0' ?>" data-ilaw-draft-ready="<?= $ilawDraftSchemaReady ? '1' : '0' ?>" data-ilaw-draft-endpoint="<?= e(tab_url('teacher_ilaw_draft.php')) ?>" data-ilaw-subject-options="<?= e(json_encode(array_map(static fn($subject): array => ['id' => (int)$subject['id'], 'name' => (string)$subject['subject_name']], $teacherSubjects), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>">
    <div class="ilaw-heading"><div><p class="eyebrow">MATATAG LESSON DESIGN</p><h2>Lesson Plan Generator</h2><p class="ilaw-generator-description">Choose a format for AI generation or create an editable blank template.</p></div><a class="button button-quiet ilaw-back-link" href="<?= e(tab_url('teacher_lessons.php')) ?>">Back to my lesson plans</a><span class="ilaw-heading-mark" aria-hidden="true">I·L·A·W</span></div>
    <fieldset class="teacher-ai-picker" data-ai-model-picker><legend>Choose AI provider and model</legend><label>Provider<select data-ai-picker-provider disabled><option>Loading connections…</option></select></label><label>Model<select data-ai-picker-model disabled><option>Loading models…</option></select></label><p data-ai-picker-status role="status" aria-live="polite">Loading your connected providers.</p><a class="teacher-ai-picker-manage" href="<?= e(tab_url('account_settings.php?section=ai')) ?>">Manage AI connections ↗</a></fieldset>
    <?php if (!$ilawLessonPlanSchemaReady): ?><div class="inline-hint ilaw-migration-note"><b>Saved lesson plans need a database update.</b> Run <code>database/migrate_ilaw_lesson_plans.sql</code> in phpMyAdmin to save, reopen, and edit generated plans and blank templates.</div><?php endif; ?>
    <?php if ($ilawLessonPlanSchemaReady && !$ilawWorkflowSchemaReady): ?><div class="inline-hint ilaw-migration-note"><b>Coordinator and school-head review needs a database update.</b> Run <code>database/migrate_lesson_plan_approval_workflow.sql</code> after the ILAW lesson-plan migration.</div><?php endif; ?>
    <?php if (!$ilawDraftSchemaReady): ?><div class="inline-hint ilaw-migration-note"><b>Draft autosave needs a database update.</b> Run <code>database/migrate_ilaw_lesson_plans.sql</code> to keep this form between visits.</div><?php endif; ?>
    <div class="ilaw-workspace">
        <form class="ilaw-input-form" data-ilaw-input-form autocomplete="off">
            <div class="ilaw-section-title"><span>01</span><div><h3>Lesson blueprint</h3><p>Choose a class profile and teaching approach.</p></div></div>
            <div class="ilaw-quick-fill" aria-label="Quick fill sample"><span>Quick fill:</span><button type="button" class="ilaw-quick-fill-button" data-ilaw-quick-fill="grade7-science">Grade 7 Science</button></div>
            <div class="ilaw-draft-shelf" data-ilaw-draft-summary aria-live="polite"><span class="ilaw-draft-shelf-icon" aria-hidden="true">↻</span><div class="ilaw-draft-shelf-copy"><small>YOUR AUTOSAVED DRAFT</small><b data-ilaw-draft-title><?= $ilawInitialDraft ? (e((string)($ilawInitialDraft['meta']['lessonTitle'] ?? '')) ?: 'Untitled lesson plan') : 'No saved draft yet' ?></b><span data-ilaw-draft-detail><?= $ilawInitialDraft ? 'Restored automatically. Updates save as you edit.' : 'Start entering lesson details; your draft will appear here.' ?></span></div><span class="ilaw-draft-shelf-state" data-ilaw-draft-state><?= $ilawInitialDraft ? 'Saved draft' : 'Auto-save ready' ?></span></div>
            <div class="ilaw-form-grid">
                <label>Lesson-plan format<select name="planFormat" data-ilaw-format-choice><option value="ilaw">ILAW Lesson Plan (DO 16, s. 2026)</option><option value="dlp">DLP (Detailed Lesson Plan) — legacy format</option><option value="dll">DLL (Daily Lesson Log) — legacy format</option><option value="matatag_exemplar">MATATAG Lesson Exemplar</option><option value="semi_detailed">Semi-detailed Lesson Plan</option></select><small class="ilaw-format-choice-note" data-ilaw-format-choice-note></small></label>
                <label>Lesson plan title<input name="lessonTitle" required maxlength="180" placeholder="e.g. Discovering the water cycle"></label>
                <label>Grade level<select name="gradeLevel" required><option value="">Choose a grade</option><?php foreach (['Kindergarten', 'Grade 1', 'Grade 2', 'Grade 3', 'Grade 4', 'Grade 5', 'Grade 6', 'Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'] as $ilawGrade): ?><option value="<?= e($ilawGrade) ?>"><?= e($ilawGrade) ?></option><?php endforeach; ?></select></label>
                <label>Subject / learning area<input name="subject" data-ilaw-subject-input type="text" required maxlength="100" placeholder="e.g. Science, Mathematics, or English"><input name="subjectId" data-ilaw-subject-id type="hidden" value="0"></label>
                <label>Lesson date<input name="lessonDate" type="date" required value="<?= e($today) ?>"></label>
                <label>Prepared by<input name="preparedBy" maxlength="180" value="<?= e($user['full_name']) ?>" placeholder="Teacher name"></label>
                <label>Sessions<select name="sessionCount" data-ilaw-session-count><option value="1">1 session</option><option value="2">2 sessions</option><option value="3">3 sessions</option><option value="4" selected>4 sessions</option><option value="5">5 sessions</option></select></label>
                <label>Duration per session<input name="duration" value="50 minutes" maxlength="80"></label>
                <label>Instructional language<select name="language"><option value="English">English</option><option value="Filipino (Tagalog)">Filipino (Tagalog)</option></select></label>
                <label>Teaching framework<select name="framework"><option value="Auto-select">Auto-select for this lesson</option><option value="4A's">4A's (Activity, Analysis, Abstraction, Application)</option><option value="5Es" selected>5Es (Engage, Explore, Explain, Elaborate, Evaluate)</option><option value="Differentiated Instruction">Differentiated Instruction</option><option value="Direct Instruction Model">Direct Instruction Model</option><option value="Inquiry-Based Learning">Inquiry-Based Learning</option></select></label>
            </div>
            <section class="ilaw-readiness-panel" aria-labelledby="ilaw-readiness-heading">
                <div><h4 id="ilaw-readiness-heading">Class readiness for this competency</h4><p>Use recent checks of this skill. Mixed readiness is a good starting point when learners show a range; update the profile as they progress.</p></div>
                <div class="ilaw-form-grid">
                    <label>Overall class profile<select name="readinessProfile"><option value="mixed" title="Recommended when current checks show a range of readiness">Mixed readiness</option><option value="needs_support">Most learners need additional support</option><option value="on_track">Most learners are on track for this target</option><option value="ready_to_extend">Most learners are ready for extension</option></select></label>
                    <label>Recent evidence<textarea name="readinessEvidence" rows="2" maxlength="700" placeholder="Optional: note a shared prerequisite gap or misconception. Do not include learner names or personal details."></textarea></label>
                </div>
                <fieldset class="ilaw-readiness-counts"><legend>Optional class counts by current readiness</legend><div class="ilaw-readiness-count-grid">
                    <label>Needs support<input name="readinessNeedsSupport" type="number" min="0" max="1000" inputmode="numeric" placeholder="—"></label>
                    <label>Working toward target<input name="readinessOnTrack" type="number" min="0" max="1000" inputmode="numeric" placeholder="—"></label>
                    <label>Ready to extend<input name="readinessExtend" type="number" min="0" max="1000" inputmode="numeric" placeholder="—"></label>
                </div><fieldset class="ilaw-readiness-targets"><legend>Generate options for</legend><label><input type="checkbox" name="readinessTargets[]" value="support" checked> Needs support (below target)</label><label><input type="checkbox" name="readinessTargets[]" value="on_track" checked> On track (at the target)</label><label><input type="checkbox" name="readinessTargets[]" value="extension" checked> Ready for extension (above target)</label></fieldset><small>Counts only. Do not enter student names, individual scores, or sensitive learner information. This summary is sent to the AI provider and model you select with the lesson details when you generate.</small></fieldset>
            </section>
            <div class="ilaw-section-title ilaw-session-heading"><span>01</span><div><h3>Classroom context</h3><p>Describe what the lesson can rely on so the generated activities fit your class.</p></div></div>
            <div class="ilaw-form-grid ilaw-context-grid">
                <label>Learning environment<textarea name="learningEnvironment" rows="3" maxlength="2000" placeholder="Class size, room setup, noise, time, seating, or other relevant conditions."></textarea></label>
                <label>Available technology<textarea name="availableTechnology" rows="3" maxlength="2000" placeholder="Devices, projector, internet reliability, shared equipment, or a no-tech alternative."></textarea></label>
                <label>Teaching skills and approaches<textarea name="teacherSkills" rows="3" maxlength="2000" placeholder="Teaching approaches you are confident using, or approaches where you would like concrete guidance."></textarea></label>
                <label>Cultural and language context<textarea name="culturalContext" rows="3" maxlength="2000" placeholder="Relevant local examples, languages, and cultural context to use respectfully."></textarea></label>
            </div>
            <label class="ilaw-wide-field">Target learning competency<textarea name="competency" rows="3" required maxlength="5000" placeholder="Enter the MATATAG learning competency. Add the official code when available."></textarea></label>
            <label class="ilaw-wide-field">Specific content / topic<textarea name="topic" rows="3" required maxlength="180" placeholder="Describe the knowledge, skills, examples, and boundaries for this lesson."></textarea></label>
            <label class="ilaw-match-toggle"><input type="checkbox" name="strictMatch" checked><span><b>Match objectives and assessments</b><small>Align each assessment task with the action verb and skill in its objective.</small></span></label>
            <div class="ilaw-section-title ilaw-session-heading"><span>02</span><div><h3>Session objectives and assessment</h3><p>Enter one or more objectives for every session. The generator carries them into the plan.</p></div></div>
            <div class="ilaw-session-configs" data-ilaw-session-configs>
                <?php for ($ilawSessionNo = 1; $ilawSessionNo <= 5; $ilawSessionNo++): ?><fieldset class="ilaw-session-config" data-ilaw-session-config="<?= $ilawSessionNo ?>" <?= $ilawSessionNo > 4 ? 'hidden' : '' ?>><legend>Session <?= $ilawSessionNo ?></legend><div class="ilaw-form-grid"><label>Objectives<select data-ilaw-objective-count><option value="1">1 objective</option><option value="2">2 objectives</option><option value="3">3 objectives</option><option value="4">4 objectives</option><option value="5">5 objectives</option></select></label><label>Assessment mode<select data-ilaw-assessment-type><option>Standard Formative Lesson</option><option>Summative Test</option><option>Term Examination</option></select></label></div><div class="ilaw-objective-fields" data-ilaw-objective-fields><?php for ($ilawObjectiveNo = 1; $ilawObjectiveNo <= 5; $ilawObjectiveNo++): ?><label data-ilaw-objective-row="<?= $ilawObjectiveNo ?>" <?= $ilawObjectiveNo > 1 ? 'hidden' : '' ?>>Objective <?= $ilawObjectiveNo ?><input data-ilaw-objective-input maxlength="500" <?= $ilawObjectiveNo === 1 ? 'required' : '' ?> placeholder="Use a measurable verb, e.g. Identify, explain, solve"></label><?php endfor; ?></div></fieldset><?php endfor; ?>
            </div>
            <div class="ilaw-section-title ilaw-session-heading"><span>03</span><div><h3>Optional references</h3><p>Add a text note or PDF guide to ground the draft in your school materials.</p></div></div>
            <label class="ilaw-file-field">Reference file <span class="optional">PDF or text / Markdown, up to 8 MB</span><input type="file" data-ilaw-reference-file accept=".pdf,.txt,.md,application/pdf,text/plain,text/markdown"><small data-ilaw-file-note>Selected reference files are autosaved with this draft and sent to the AI provider and model you select when you generate.</small></label><button class="ilaw-remove-reference" type="button" data-ilaw-remove-reference hidden>Remove saved reference</button>
            <label class="ilaw-wide-field">Reference URLs <span class="optional">Optional</span><textarea name="referenceUrls" rows="2" maxlength="5000" placeholder="Add one reference link per line. Include important excerpts in the topic field for exact alignment."></textarea></label>
            <div class="ilaw-form-actions"><div class="ilaw-form-buttons"><button class="button button-primary" type="button" data-ilaw-generate>Generate ILAW lesson plan <span aria-hidden="true">↗</span></button><button class="button button-quiet" type="button" data-ilaw-cancel hidden>Cancel generation</button><button class="button button-quiet" type="button" data-ilaw-reset>Reset form</button></div><small class="ilaw-format-availability">Generate creates the selected format. Use Blank template to start with empty sections.</small><span data-ilaw-generation-status role="status" aria-live="polite"></span><span class="ilaw-draft-status" data-ilaw-draft-status role="status" aria-live="polite"><?= $ilawDraftSchemaReady ? ($ilawInitialDraft ? 'Autosaved draft restored. Changes save automatically.' : 'Your lesson blueprint saves automatically as you work.') : 'Draft autosave is unavailable until the database update is applied.' ?></span></div>
        </form>
        <section class="ilaw-preview-panel" aria-labelledby="ilaw-preview-heading"><div class="ilaw-preview-toolbar"><div><p class="eyebrow">A4 LANDSCAPE PREVIEW</p><h3 id="ilaw-preview-heading">Lesson plan preview</h3></div><div class="ilaw-preview-actions" data-ilaw-preview-actions><?php if ($openIlawPlanId > 0 && !$ilawFocusEditMode): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php')) ?>">Back to my lesson plans</a><?php endif; ?><button type="button" class="button button-quiet" data-ilaw-fullscreen aria-pressed="false" aria-label="Open lesson plan preview in fullscreen" disabled>Fullscreen</button><button type="button" class="button button-quiet" data-ilaw-edit disabled>Edit</button><button type="button" class="button button-quiet" data-ilaw-print hidden disabled>Print (A4 Landscape)</button><button type="button" class="button button-quiet" data-ilaw-word disabled>Export to Word (MS 365)</button><a class="button button-quiet" data-ilaw-presentation hidden>Create Slide Deck Presentation</a><?php if ($ilawFocusEditMode): ?><button type="button" class="button button-quiet" data-ilaw-word-draft disabled title="Download an editable copy to change this draft in Microsoft Word.">Download</button><?php endif; ?><button type="button" class="button button-primary" data-ilaw-save disabled>Save plan</button></div></div>
            <div class="ilaw-preview-status" data-ilaw-preview-status role="status" aria-live="polite"></div><div class="ilaw-empty-preview" data-ilaw-preview-empty><div class="ilaw-preview-empty-copy" data-ilaw-preview-empty-copy><span aria-hidden="true">✦</span><b>Your plan will appear here</b><p>Fill the blueprint and session objectives, then generate the selected format.</p><small>Quick start: choose a subject and grade, enter a competency, then add objectives for each session.</small></div><div class="ilaw-generation-progress" data-ilaw-generation-progress hidden aria-busy="false"><div class="ilaw-generation-spinner" aria-hidden="true"><span></span></div><p class="eyebrow">AI LESSON PLAN GENERATION</p><b data-ilaw-generation-title role="status" aria-live="polite">Preparing your lesson brief</b><p class="ilaw-generation-detail" data-ilaw-generation-detail></p><div class="ilaw-generation-context"><span class="eyebrow">BLUEPRINT BEING USED</span><strong data-ilaw-generation-summary></strong><p data-ilaw-generation-competency></p><small data-ilaw-generation-topic></small><small data-ilaw-generation-settings></small><small data-ilaw-generation-sessions></small><small data-ilaw-generation-references></small></div><ol class="ilaw-generation-steps" aria-label="Lesson plan generation steps"><li data-ilaw-generation-step="prepare">Prepare lesson details and references</li><li data-ilaw-generation-step="generate">Send the request to your selected AI model</li><li data-ilaw-generation-step="check">Check sessions and required sections</li><li data-ilaw-generation-step="preview">Build the A4 landscape preview</li></ol><small class="ilaw-generation-note">The selected AI provider does not provide a drafting percentage. This indicator follows the planner’s request and preview steps.</small></div></div><div class="ilaw-preview-document" data-ilaw-preview hidden></div>
        </section>
    </div>
    <form method="post" class="ilaw-save-form" data-ilaw-save-form hidden><?= csrf_field() ?><input type="hidden" name="action" value="save_ilaw_lesson" data-ilaw-save-action><input type="hidden" name="lesson_plan_id" value="0" data-ilaw-save-id><input type="hidden" name="ilaw_display_only" value="<?= $ilawViewOnly ? '1' : '0' ?>"><input type="hidden" name="ilaw_plan_json" value="" data-ilaw-save-json></form>
    <dialog class="assessment-option-confirm ilaw-template-dialog" data-ilaw-template-dialog aria-labelledby="ilaw-template-title" aria-describedby="ilaw-template-description"><div class="ilaw-template-dialog-content"><p class="eyebrow">SAVE A BLANK DRAFT</p><h3 id="ilaw-template-title">Choose a lesson-plan template</h3><p id="ilaw-template-description">Create an editable blank template, give it a title, and save it to Recent lesson plans as a draft.</p><label class="ilaw-template-field">Format<select data-ilaw-template-format><option value="ilaw">ILAW Lesson Plan (DO 16, s. 2026)</option><option value="dlp">DLP (Detailed Lesson Plan) — legacy format</option><option value="dll">DLL (Daily Lesson Log) — legacy format</option><option value="matatag_exemplar">MATATAG Lesson Exemplar</option><option value="semi_detailed">Semi-detailed Lesson Plan</option></select></label><p class="ilaw-template-format-note" data-ilaw-template-format-note></p><label class="ilaw-template-field">Lesson-plan title<input type="text" maxlength="180" required data-ilaw-template-title-input placeholder="e.g. Grade 7 Science - Ecosystem"></label><div class="ilaw-template-dialog-actions"><button type="button" class="button button-quiet" data-ilaw-template-cancel>Cancel</button><button type="button" class="button button-primary" data-ilaw-template-create <?= !$ilawLessonPlanSchemaReady ? 'disabled title="Apply database/migrate_ilaw_lesson_plans.sql to enable saved lesson plans."' : '' ?>>Save as draft</button></div></div></dialog>
    <dialog class="assessment-option-confirm ilaw-approval-required-dialog" data-ilaw-planner-approval-dialog aria-labelledby="ilaw-planner-approval-title" aria-describedby="ilaw-planner-approval-message">
        <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
        <h3 id="ilaw-planner-approval-title">Lesson plan required</h3>
        <p id="ilaw-planner-approval-message">Generate and save a lesson plan first.</p>
        <div class="assessment-option-confirm-actions"><button type="button" data-ilaw-planner-approval-close>Got it</button></div>
    </dialog>
    <dialog class="assessment-option-confirm lesson-plan-delete-confirm" data-lesson-delete-dialog aria-labelledby="lesson-plan-delete-title" aria-describedby="lesson-plan-delete-message">
        <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
        <h3 id="lesson-plan-delete-title">Are you sure you want to delete this lesson plan?</h3>
        <p id="lesson-plan-delete-message">Delete <strong data-lesson-delete-name></strong>? This also permanently removes its linked assessments, learner scores, and review history.</p>
        <div class="assessment-option-confirm-actions"><button class="assessment-option-confirm-cancel" type="button" data-lesson-delete-cancel>Cancel</button><button class="assessment-option-confirm-remove" type="button" data-lesson-delete-confirm>Delete lesson plan</button></div>
    </dialog>
    <script type="application/json" id="ilaw-initial-plan"><?= $ilawInitialPlan ? json_encode($ilawInitialPlan, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 'null' ?></script>
    <script type="application/json" id="ilaw-initial-draft"><?= $ilawInitialDraft ? json_encode(['payload' => $ilawInitialDraft, 'referenceFilename' => $ilawDraftReferenceFilename], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 'null' ?></script>
</section>
<?php endif; ?>
<?php if ($activeTeacherTool === 'lesson-plans' && $ilawGeneratorMode): ?>
<section class="dash-panel ilaw-review-list" aria-labelledby="ilaw-review-list-title"><div class="panel-heading"><div><p class="eyebrow">REVIEW WORKFLOW</p><h2 id="ilaw-review-list-title">My saved lesson plans</h2><p>Track each plan through coordinator and school-head review.</p></div><span class="panel-count"><?= count($teacherIlawPlans) ?> plans</span></div>
    <?php if (!$teacherIlawPlans): ?><div class="empty-state"><span class="empty-state-icon">&#9998;</span><b>No generated plans saved yet</b><p>Generate a plan and it will be saved here automatically.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Lesson plan</th><th>Subject / grade</th><th>Status</th><th>Last update</th><th></th></tr></thead><tbody><?php foreach ($teacherIlawPlans as $savedIlawPlan): ?><tr><td><b><?= e($savedIlawPlan['title']) ?></b><?php if (!empty($savedIlawPlan['latest_feedback']) && (string)$savedIlawPlan['workflow_status'] === 'teacher_revision'): ?><small class="table-subtitle">Revision note: <?= e($savedIlawPlan['latest_feedback']) ?></small><?php endif; ?></td><td><?= e($savedIlawPlan['subject']) ?><small class="table-subtitle"><?= e($savedIlawPlan['grade_level']) ?></small></td><td><span class="ilaw-workflow-badge ilaw-workflow-<?= e((string)$savedIlawPlan['workflow_status']) ?>"><?= e(ilaw_lesson_workflow_label((string)$savedIlawPlan['workflow_status'])) ?></span></td><td><?= e(date('M j, Y g:i A', strtotime($savedIlawPlan['updated_at']))) ?></td><td><a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . (int)$savedIlawPlan['id'])) ?>">View plan</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php endif; ?>
<?php if ($activeTeacherTool === 'lesson-plans' && !$ilawGeneratorMode):
    $ilawImportablePlans = [];
    if ($ilawLessonPlanSchemaReady && $ilawWorkflowSchemaReady) {
        foreach ($teacherIlawPlans as $importCandidate) {
            $candidateStatus = (string)($importCandidate['workflow_status'] ?? 'draft');
            $candidateContent = json_decode((string)($importCandidate['ilaw_content'] ?? ''), true);
            if (in_array($candidateStatus, ['draft', 'teacher_revision'], true) && is_array($candidateContent) && empty($candidateContent['meta']['isBlankTemplate']) && !empty($candidateContent['sessions'])) {
                $ilawImportablePlans[] = ['row' => $importCandidate, 'content' => $candidateContent, 'status' => $candidateStatus];
            }
        }
    }
?>
<section class="dash-panel ilaw-review-list ilaw-plan-list-panel" id="ilaw-my-plans" aria-labelledby="ilaw-review-list-title" data-ilaw-plan-list>
    <div class="ilaw-plan-list-heading"><div><h2 id="ilaw-review-list-title">My lesson plans</h2><p>Your lesson plans. Edit drafts and returned plans, then submit them for review.</p></div><div class="ilaw-plan-list-header-actions"><button class="button button-quiet" type="button" data-ilaw-list-import-open <?= $ilawImportablePlans ? '' : 'disabled title="Save a generated lesson-plan draft or returned plan before importing Word edits."' ?>>Import</button><button class="button button-quiet" type="button" data-ilaw-list-template-open <?= $ilawLessonPlanSchemaReady ? '' : 'disabled title="Apply the lesson-plan database update to save blank templates."' ?>>Blank template</button><a class="button button-primary" href="<?= e(tab_url('teacher_lessons.php?create=1')) ?>">Create lesson plan <span aria-hidden="true">&#8594;</span></a></div></div>
    <div class="ilaw-plan-filters"><label><span class="ilaw-visually-hidden">Search lesson plans</span><input type="search" data-ilaw-plan-search placeholder="Search title, subject, teacher..."></label><label><span class="ilaw-visually-hidden">Filter by status</span><select data-ilaw-plan-status><option value="">All statuses</option><option value="draft">Draft</option><option value="coordinator_review">Waiting for subject coordinator</option><option value="teacher_revision">Returned for revision</option><option value="school_head_review">Waiting for school-head approval</option><option value="approved">Finally approved</option></select></label></div>
    <?php if ($ilawLessonPlanSchemaReady && !$ilawWorkflowSchemaReady): ?><p class="ilaw-plan-workflow-note">Coordinator and school-head review will be available after the lesson-plan approval workflow database update is applied.</p><?php endif; ?>
    <?php
        $savedPresentationPlanIds = [];
        if (teacher_lesson_presentation_storage_ready($pdo)) {
            $presentationIdsQuery = $pdo->prepare('SELECT lesson_plan_id FROM teacher_lesson_presentations WHERE teacher_id = ?');
            $presentationIdsQuery->execute([(int)$user['id']]);
            foreach ($presentationIdsQuery->fetchAll(PDO::FETCH_COLUMN) as $presentationPlanId) $savedPresentationPlanIds[(int)$presentationPlanId] = true;
        }
    ?>
    <div class="ilaw-plan-list lesson-list" data-ilaw-plan-items>
        <?php foreach ($teacherIlawPlans as $savedIlawPlan):
            $savedPlanId = (int)$savedIlawPlan['id'];
            $savedPlanContent = json_decode((string)($savedIlawPlan['ilaw_content'] ?? ''), true);
            $savedPlanIsTemplate = is_array($savedPlanContent) && !empty($savedPlanContent['meta']['isBlankTemplate']);
            $savedPlanFormat = is_array($savedPlanContent) ? (string)($savedPlanContent['meta']['formatLabel'] ?? '') : '';
            $savedPlanDetail = $savedPlanIsTemplate
                ? 'Blank template' . ($savedPlanFormat !== '' ? ' · ' . $savedPlanFormat : '')
                : (string)$savedIlawPlan['subject'] . ' · ' . (string)$savedIlawPlan['grade_level'];
            $savedPlanStatus = $ilawWorkflowSchemaReady ? (string)$savedIlawPlan['workflow_status'] : 'draft';
            $savedPlanCanEdit = in_array($savedPlanStatus, ['draft', 'teacher_revision'], true);
            $savedPlanCanDelete = in_array($savedPlanStatus, ['draft', 'teacher_revision'], true);
            $savedPlanCanExport = !$savedPlanIsTemplate && $ilawWorkflowSchemaReady && $savedPlanStatus === 'approved';
            $savedPlanHasPresentation = isset($savedPresentationPlanIds[$savedPlanId]);
            $savedPlanSearch = mb_strtolower(implode(' ', [(string)$savedIlawPlan['title'], (string)$savedIlawPlan['subject'], (string)$savedIlawPlan['grade_level'], $savedPlanFormat, (string)$user['full_name']]));
            $savedPlanWordDraftContent = is_array($savedPlanContent) ? $savedPlanContent : [];
            if (is_array($savedPlanWordDraftContent['meta'] ?? null)) {
                $savedPlanWordDraftContent['meta']['lessonId'] = $savedPlanId;
                $savedPlanWordDraftContent['meta']['lessonTitle'] = (string)$savedIlawPlan['title'];
                $savedPlanWordDraftContent['meta']['subject'] = (string)$savedIlawPlan['subject'];
                $savedPlanWordDraftContent['meta']['gradeLevel'] = (string)$savedIlawPlan['grade_level'];
                $savedPlanWordDraftContent['meta']['topic'] = (string)($savedIlawPlan['topic'] ?? '');
                $savedPlanWordDraftContent['meta']['lessonDate'] = (string)($savedIlawPlan['lesson_date'] ?? '');
                $savedPlanWordDraftContent['meta']['workflowStatus'] = $savedPlanStatus;
            }
            $savedPlanDetailsMeta = is_array($savedPlanContent['meta'] ?? null) ? $savedPlanContent['meta'] : [];
            $savedPlanDetailsPayload = [
                'title' => (string)$savedIlawPlan['title'],
                'subject' => (string)$savedIlawPlan['subject'],
                'gradeLevel' => (string)$savedIlawPlan['grade_level'],
                'topic' => (string)($savedIlawPlan['topic'] ?? ''),
                'lessonDate' => (string)($savedIlawPlan['lesson_date'] ?? ''),
                'formatLabel' => (string)($savedPlanDetailsMeta['formatLabel'] ?? ''),
                'formatType' => (string)($savedPlanDetailsMeta['formatType'] ?? ''),
                'framework' => (string)($savedPlanDetailsMeta['framework'] ?? ''),
                'competency' => (string)($savedPlanDetailsMeta['competency'] ?? ''),
                'readinessProfile' => (string)($savedPlanDetailsMeta['readinessProfile'] ?? 'mixed'),
                'readinessTargets' => is_array($savedPlanDetailsMeta['readinessTargets'] ?? null) ? array_values($savedPlanDetailsMeta['readinessTargets']) : [],
                'readinessEvidence' => (string)($savedPlanDetailsMeta['readinessEvidence'] ?? ''),
                'readinessNeedsSupport' => $savedPlanDetailsMeta['readinessNeedsSupport'] ?? null,
                'readinessOnTrack' => $savedPlanDetailsMeta['readinessOnTrack'] ?? null,
                'readinessExtend' => $savedPlanDetailsMeta['readinessExtend'] ?? null,
                'learningEnvironment' => (string)($savedPlanDetailsMeta['learningEnvironment'] ?? ''),
                'availableTechnology' => (string)($savedPlanDetailsMeta['availableTechnology'] ?? ''),
                'teacherSkills' => (string)($savedPlanDetailsMeta['teacherSkills'] ?? ''),
                'culturalContext' => (string)($savedPlanDetailsMeta['culturalContext'] ?? ''),
                'sessions' => [],
            ];
            foreach (is_array($savedPlanContent['sessions'] ?? null) ? $savedPlanContent['sessions'] : [] as $detailIndex => $detailSession) {
                if (!is_array($detailSession)) continue;
                $savedPlanDetailsPayload['sessions'][] = [
                    'number' => (int)($detailSession['number'] ?? ($detailIndex + 1)),
                    'title' => (string)($detailSession['title'] ?? ''),
                    'duration' => (string)($detailSession['duration'] ?? ''),
                    'assessmentType' => (string)($detailSession['assessmentType'] ?? ''),
                    'objectives' => is_array($detailSession['objectives'] ?? null) ? array_values($detailSession['objectives']) : [],
                    'assessment' => (string)($detailSession['assessment'] ?? ''),
                ];
            }
        ?>
        <article class="ilaw-plan-row" data-ilaw-plan-row data-status="<?= e($savedPlanStatus) ?>" data-search="<?= e($savedPlanSearch) ?>" data-plan-details="<?= e(json_encode($savedPlanDetailsPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>">
            <div class="ilaw-plan-summary"><h3><?= e($savedIlawPlan['title']) ?></h3><p><?= e($savedPlanDetail) ?></p><?php if (!empty($savedIlawPlan['latest_feedback']) && $savedPlanStatus === 'teacher_revision'): ?><small class="ilaw-plan-feedback">Revision note: <?= e($savedIlawPlan['latest_feedback']) ?></small><?php endif; ?><small class="ilaw-plan-updated">Updated <?= e(date('M j, Y g:i A', strtotime($savedIlawPlan['updated_at']))) ?></small></div>
            <span class="ilaw-workflow-badge ilaw-workflow-<?= e($savedPlanStatus) ?>"><?= e(ilaw_lesson_workflow_label($savedPlanStatus)) ?></span>
            <div class="ilaw-plan-actions"><a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . $savedPlanId)) ?>"><?= $savedPlanIsTemplate ? 'View template' : 'View plan' ?></a><?php if ($savedPlanCanEdit): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php?open_ilaw=' . $savedPlanId . '&focus_edit=1')) ?>">Edit</a><?php else: ?><button class="button button-quiet" type="button" disabled title="Editing is locked while this plan is in review or approved">Edit</button><?php endif; ?><?php if (!$savedPlanIsTemplate): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_lesson_presentation.php?lesson_plan_id=' . $savedPlanId)) ?>"><?= $savedPlanHasPresentation ? 'Open saved slide deck' : 'Create slide deck presentation' ?></a><?php endif; ?><?php if (!$savedPlanIsTemplate && $savedPlanCanExport): ?><a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . $savedPlanId . '&ilaw_action=print')) ?>">Print</a><a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . $savedPlanId . '&ilaw_action=word')) ?>">Export to Word</a><?php elseif (!$savedPlanIsTemplate): ?><?php if ($savedPlanCanEdit && $ilawWorkflowSchemaReady): ?><button type="button" class="button button-quiet" data-ilaw-word-draft-download data-plan="<?= e(base64_encode(json_encode($savedPlanWordDraftContent, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR))) ?>" title="Download an editable copy of this draft without leaving the lesson-plans page">Download</button><?php else: ?><button class="button button-quiet ilaw-locked-export" type="button" aria-disabled="true" data-ilaw-approval-required title="A Word editing copy is available while this plan is a draft or returned for revision">Export to Word</button><?php endif; ?><?php endif; ?><?php if (!$savedPlanIsTemplate && $savedPlanCanEdit && $ilawWorkflowSchemaReady): ?><form method="post" class="lesson-submit-review-form"><?= csrf_field() ?><input type="hidden" name="action" value="submit_ilaw_review"><input type="hidden" name="lesson_plan_id" value="<?= $savedPlanId ?>"><button type="submit" class="button button-primary">Submit for review</button></form><?php endif; ?><?php if ($savedPlanCanDelete): ?><form method="post" class="lesson-delete-form" data-lesson-delete-form><?= csrf_field() ?><input type="hidden" name="action" value="delete_lesson_plan"><input type="hidden" name="lesson_plan_id" value="<?= $savedPlanId ?>"><input type="hidden" name="confirm_delete" value="0"><button type="submit" class="button lesson-row-delete" data-confirm-lesson-delete="<?= e((string)$savedIlawPlan['title']) ?>">Delete</button></form><?php else: ?><button type="button" class="button lesson-row-delete" disabled title="A lesson plan cannot be deleted while it is under review or approved">Delete</button><?php endif; ?></div>
        </article>
        <?php endforeach; ?>
    </div>
    <div class="ilaw-plan-empty" data-ilaw-plans-empty <?= $teacherIlawPlans ? 'hidden' : '' ?>><b>Nothing here yet</b><a href="<?= e(tab_url('teacher_lessons.php?create=1')) ?>">Create a lesson plan</a></div>
    <div class="ilaw-plan-empty" data-ilaw-plans-filter-empty hidden><b>No lesson plans match</b><p>Try a different search or status.</p></div>
    <dialog class="ilaw-plan-details-dialog" data-ilaw-plan-details-dialog aria-labelledby="ilaw-plan-details-title" aria-describedby="ilaw-plan-details-subtitle">
        <div class="ilaw-plan-details-shell">
            <header class="ilaw-plan-details-header"><div><p class="eyebrow">SAVED LESSON PLAN DETAILS</p><h2 id="ilaw-plan-details-title" data-ilaw-plan-details-title></h2><p id="ilaw-plan-details-subtitle" data-ilaw-plan-details-subtitle></p></div><button class="ilaw-plan-details-close-icon" type="button" data-ilaw-plan-details-close aria-label="Close lesson plan details">&times;</button></header>
            <div class="ilaw-plan-details-body" data-ilaw-plan-details-content></div>
            <div class="ilaw-plan-details-footer"><button class="button button-primary" type="button" data-ilaw-plan-details-close>Close</button></div>
        </div>
    </dialog>
    <dialog class="assessment-option-confirm lesson-plan-delete-confirm" data-lesson-delete-dialog aria-labelledby="ilaw-delete-title" aria-describedby="ilaw-delete-message">
        <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
        <h3 id="ilaw-delete-title">Are you sure you want to delete this lesson plan?</h3>
        <p id="ilaw-delete-message">Delete <strong data-lesson-delete-name></strong>? This also permanently removes its linked assessments, learner scores, and review history.</p>
        <div class="assessment-option-confirm-actions"><button class="assessment-option-confirm-cancel" type="button" data-lesson-delete-cancel>Cancel</button><button class="assessment-option-confirm-remove" type="button" data-lesson-delete-confirm>Delete lesson plan</button></div>
    </dialog>
    <dialog class="assessment-option-confirm ilaw-template-dialog" data-ilaw-list-template-dialog aria-labelledby="ilaw-list-template-title" aria-describedby="ilaw-list-template-description">
        <div class="ilaw-template-dialog-content"><p class="eyebrow">BLANK LESSON PLAN</p><h3 id="ilaw-list-template-title">Create a blank template</h3><p id="ilaw-list-template-description">Choose a format and title. The template will be saved as a draft on this page.</p>
            <label class="ilaw-template-field">Format<select data-ilaw-list-template-format><option value="ilaw">ILAW Lesson Plan (DO 16, s. 2026)</option><option value="dlp">DLP (Detailed Lesson Plan) — legacy format</option><option value="dll">DLL (Daily Lesson Log) — legacy format</option><option value="matatag_exemplar">MATATAG Lesson Exemplar</option><option value="semi_detailed">Semi-detailed Lesson Plan</option></select></label>
            <label class="ilaw-template-field">Lesson-plan title<input type="text" maxlength="180" required data-ilaw-list-template-title placeholder="e.g. Grade 7 Science - Ecosystem"></label>
            <p class="ilaw-template-save-status" data-ilaw-list-template-status role="status" aria-live="polite"></p>
            <div class="ilaw-template-dialog-actions"><button type="button" class="button button-quiet" data-ilaw-list-template-cancel>Cancel</button><button type="button" class="button button-primary" data-ilaw-list-template-save <?= !$ilawLessonPlanSchemaReady ? 'disabled title="Apply database/migrate_ilaw_lesson_plans.sql to enable saved templates."' : '' ?>>Create template</button></div>
        </div>
    </dialog>
    <form method="post" data-ilaw-list-template-form hidden><?= csrf_field() ?><input type="hidden" name="action" value="save_lesson_template_draft"><input type="hidden" name="lesson_plan_id" value="0"><input type="hidden" name="ilaw_display_only" value="0"><input type="hidden" name="ilaw_plan_json" value="" data-ilaw-list-template-json></form>
    <dialog class="assessment-option-confirm ilaw-word-import-dialog" data-ilaw-list-import-dialog aria-labelledby="ilaw-word-import-title" aria-describedby="ilaw-word-import-description">
        <div class="ilaw-word-import-content"><p class="eyebrow">EDIT IN MICROSOFT WORD</p><h3 id="ilaw-word-import-title">Import edited lesson plan</h3><p id="ilaw-word-import-description">Choose the saved draft that matches your downloaded Word file. Your imported changes will update that draft and keep it in the review workflow.</p>
            <label class="ilaw-word-import-field">Lesson-plan draft<select data-ilaw-import-target required><option value="">Choose a draft</option><?php foreach ($ilawImportablePlans as $importablePlan): $importRow = $importablePlan['row']; ?><option value="<?= (int)$importRow['id'] ?>" data-status="<?= e($importablePlan['status']) ?>" data-plan="<?= e(base64_encode(json_encode($importablePlan['content'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR))) ?>"><?= e((string)$importRow['title'] . ' — ' . (string)$importRow['subject'] . ' · ' . (string)$importRow['grade_level']) ?></option><?php endforeach; ?></select></label>
            <label class="ilaw-word-import-field">Edited Word file<input type="file" data-ilaw-import-file accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required><small>Select the .docx file downloaded from this lesson plan.</small></label>
            <p class="ilaw-word-import-status" data-ilaw-import-status role="status" aria-live="polite"></p>
            <div class="ilaw-word-import-actions"><button class="button button-quiet" type="button" data-ilaw-import-cancel>Cancel</button><button class="button button-primary" type="button" data-ilaw-import-submit>Import edits</button></div>
        </div>
    </dialog>
    <form method="post" data-ilaw-import-save-form hidden><?= csrf_field() ?><input type="hidden" name="action" value="save_ilaw_lesson"><input type="hidden" name="lesson_plan_id" value="0" data-ilaw-import-save-id><input type="hidden" name="ilaw_display_only" value="0"><input type="hidden" name="ilaw_plan_json" value="" data-ilaw-import-save-json></form>
    <dialog class="assessment-option-confirm ilaw-approval-required-dialog" data-ilaw-approval-dialog aria-labelledby="ilaw-approval-dialog-title" aria-describedby="ilaw-approval-dialog-message">
        <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
        <h3 id="ilaw-approval-dialog-title">Approval required</h3>
        <p id="ilaw-approval-dialog-message">Printing and final Word export become available after subject-coordinator review and school-head approval. Draft or returned plans can use Download Word draft for outside editing, then import the .docx back before submitting or resubmitting for review.</p>
        <div class="assessment-option-confirm-actions"><button type="button" data-ilaw-approval-close>Got it</button></div>
    </dialog>
    <span class="ilaw-visually-hidden" data-ilaw-plan-count><?= count($teacherIlawPlans) ?></span>
</section>
<script>
(() => {
  const list = document.querySelector('[data-ilaw-plan-list]');
  if (!list) return;
  const search = list.querySelector('[data-ilaw-plan-search]');
  const status = list.querySelector('[data-ilaw-plan-status]');
  const rows = Array.from(list.querySelectorAll('[data-ilaw-plan-row]'));
  const empty = list.querySelector('[data-ilaw-plans-empty]');
  const filteredEmpty = list.querySelector('[data-ilaw-plans-filter-empty]');
  const count = list.querySelector('[data-ilaw-plan-count]');
  const approvalDialog = list.querySelector('[data-ilaw-approval-dialog]');
  list.querySelectorAll('[data-ilaw-approval-required]').forEach((button) => {
    button.addEventListener('click', () => approvalDialog?.showModal());
  });
  list.querySelector('[data-ilaw-approval-close]')?.addEventListener('click', () => approvalDialog?.close());
  approvalDialog?.addEventListener('click', (event) => {
    if (event.target === approvalDialog) approvalDialog.close();
  });
  const update = () => {
    const query = (search?.value || '').trim().toLocaleLowerCase();
    const selectedStatus = status?.value || '';
    let visible = 0;
    rows.forEach((row) => {
      const matches = (!query || (row.dataset.search || '').includes(query)) && (!selectedStatus || row.dataset.status === selectedStatus);
      row.hidden = !matches;
      if (matches) visible++;
    });
    if (empty) empty.hidden = rows.length > 0;
    if (filteredEmpty) filteredEmpty.hidden = rows.length === 0 || visible > 0;
    if (count) count.textContent = String(visible);
  };
  search?.addEventListener('input', update);
  status?.addEventListener('change', update);
  update();
})();
</script>
<?php endif; ?>
            <?php if ($activeTeacherTool === '' || $activeTeacherTool === 'subjects') include __DIR__ . '/includes/teacher_subject_setup_view.php'; ?>
<?php if ($activeTeacherTool === '' || $activeTeacherTool === 'subject-scorebook'): ?>
<section class="management-grid scorebook-activity-grid" id="subject-score-entry">
<?php if ($activeTeacherTool === 'subject-scorebook'): include __DIR__ . '/includes/teacher_assessment_type_manager.php'; endif; ?>
<section class="dash-panel form-panel"><div class="panel-heading"><div><p class="eyebrow">QUARTERLY ASSESSMENT</p><h2>Create an assessment activity</h2></div><span class="panel-ornament">04</span></div><form method="post" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_score_item"><?php if (!$teacherScoreQuarterSchemaReady): ?><div class="teacher-scorebook-migration-note"><b>Quarter tracking needs a database update.</b><span>Run <code>database/migrate_teacher_score_quarters.sql</code> to create quarter-based activities.</span></div><?php endif; ?><label>Quarter<select name="quarter_number" required <?= !$teacherScoreQuarterSchemaReady ? 'disabled' : '' ?>><option value="">Choose quarter</option><option value="1">1st Quarter</option><option value="2">2nd Quarter</option><option value="3">3rd Quarter</option><option value="4">4th Quarter</option></select></label><label>Subject<select name="subject_id" data-score-subject="score-activity-type" required <?= !$teacherSubjects ? 'disabled' : '' ?>><option value="">Choose a subject</option><?php foreach ($teacherSubjects as $teacherSubject): ?><option value="<?= (int)$teacherSubject['id'] ?>"><?= e($teacherSubject['subject_name']) ?></option><?php endforeach; ?></select></label><label>Assessment type<select name="score_type_id" id="score-activity-type" data-score-type required <?= !$teacherScorebookTypeOptions ? 'disabled' : '' ?>><option value="">Choose a subject first</option><?php foreach ($teacherScorebookTypeOptions as $scoreType): ?><option value="<?= (int)$scoreType['id'] ?>" data-subject-id="<?= (int)$scoreType['subject_id'] ?>"><?= e($scoreType['type_name'] . ' - ' . $scoreType['subject_name']) ?></option><?php endforeach; ?></select></label><label>Activity name<input name="title" required maxlength="180" placeholder="e.g. Quiz 1 â€” Fractions"></label><div class="form-row"><label>Total points<input name="total_points" type="number" min="0.01" max="10000" step="0.01" required placeholder="20"></label><label>Date <span class="optional">Optional</span><input name="activity_date" type="date"></label></div><button class="button button-primary" type="submit" <?= (!$teacherSubjects || !$teacherScorebookTypeOptions || !$teacherScoreQuarterSchemaReady) ? 'disabled' : '' ?>>Create score activity</button></form></section><section class="dash-panel form-panel"><div class="panel-heading"><div><p class="eyebrow">RECORD AN ASSESSMENT RESULT</p><h2>Record an assessment result</h2></div><span class="panel-ornament">05</span></div><form method="post" class="tool-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_subject_score"><label>Subject activity<select name="score_item_id" data-score-item required <?= (!$teacherScoreItems || !$learners) ? 'disabled' : '' ?>><option value="">Choose an activity</option><?php foreach ($teacherScoreItems as $scoreItem): ?><option value="<?= (int)$scoreItem['id'] ?>" data-total-points="<?= e((string)$scoreItem['total_points']) ?>"><?= e($scoreItem['subject_name'] . ' - ' . ($teacherScoreQuarterLabels[(int)($scoreItem['quarter_number'] ?? 0)] ?? 'Quarter not assigned') . ' - ' . $scoreItem['type_name'] . (in_array((string)$scoreItem['type_name'], ['Exam', 'Other'], true) ? ' (legacy)' : '') . ' - ' . $scoreItem['title'] . ' (' . $scoreItem['total_points'] . ' pts)') ?></option><?php endforeach; ?></select></label><div class="form-row"><label>Learner<select name="learner_user_id" required <?= !$learners ? 'disabled' : '' ?>><option value="">Choose learner</option><?php foreach ($learners as $learner): ?><option value="<?= (int)$learner['id'] ?>"><?= e($learner['full_name'] . (($learner['grade_level'] ?? '') ? ' Â· ' . $learner['grade_level'] : '')) ?></option><?php endforeach; ?></select></label><label>Score<input name="score" data-score-value type="number" min="0" max="10000" step="0.01" required placeholder="Enter score"></label></div><label>Remarks <span class="optional">Optional</span><input name="remarks" maxlength="500" placeholder="Add brief feedback"></label><button class="button button-primary" type="submit" <?= (!$teacherScoreItems || !$learners) ? 'disabled' : '' ?>>Save subject score</button></form></section></section>
<section class="dash-panel scorebook-history-panel"><div class="panel-heading"><div><p class="eyebrow">SUBJECT SCOREBOOK</p><h2>Recent subject scores</h2></div><span class="panel-count"><?= count($subjectScoreRecords) ?> recent</span></div><?php if (!$subjectScoreRecords): ?><div class="empty-state compact-empty"><b>No subject scores yet</b><p>Scores you record for subject activities will appear here and in the learner view.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Learner</th><th>Quarter</th><th>Subject</th><th>Type &amp; activity</th><th>Score</th><th>Updated</th></tr></thead><tbody><?php foreach ($subjectScoreRecords as $scoreRecord): ?><tr><td><?= e($scoreRecord['full_name']) ?></td><td><?= e($teacherScoreQuarterLabels[(int)($scoreRecord['quarter_number'] ?? 0)] ?? 'Not assigned') ?></td><td><?= e($scoreRecord['subject_name']) ?></td><td><b><?= e($scoreRecord['title']) ?></b><small class="table-subtitle"><?= e($scoreRecord['type_name'] . (in_array((string)$scoreRecord['type_name'], ['Exam', 'Other'], true) ? ' (legacy)' : '')) ?></small></td><td><?= e((string)$scoreRecord['score']) ?> / <?= e((string)$scoreRecord['total_points']) ?></td><td><?= e(date('M j', strtotime($scoreRecord['updated_at']))) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section><section class="dash-panel form-panel score-entry-panel" id="record-results" aria-labelledby="record-score-title">
    <div class="score-entry-heading">
        <span class="score-entry-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 20V11h4v9M10 20V5h4v15M16 20V8h4v12"/><path d="M3 20.5h18"/></svg></span>
        <div><p class="eyebrow">ASSESSMENT SCOREBOOK</p><h2 id="record-score-title">Record a learner score</h2><p>Choose a class, then select its assessment and learner.</p></div>
        <span class="score-entry-step"><b>03</b><small>Record score</small></span>
    </div>
    <?php
    $teacherLessonScoreOngoingAssessments = array_values(array_filter($assessments, static fn(array $assessment): bool => (!$teacherAssessmentStatusSchemaReady || (string)($assessment['assessment_status'] ?? 'published') === 'published') && (empty($assessment['due_date']) || $assessment['due_date'] >= $today)));
    $teacherLessonScoreAssessmentClassKeys = [];
    foreach ($teacherLessonScoreOngoingAssessments as $classroomAssessment) {
        $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$classroomAssessment['assessment_type']);
        $assessmentClassKeys = [];
        $assessmentHasMatchingType = false;
        $assessmentTypeIsShared = false;
        foreach ($teacherScoreTypes as $candidateType) {
            if (strcasecmp((string)$candidateType['subject_name'], (string)$classroomAssessment['subject']) !== 0 || strcasecmp((string)$candidateType['type_name'], $assessmentTypeLabel) !== 0) continue;
            $assessmentHasMatchingType = true;
            $candidateSections = array_keys($teacherAssessmentTypeSections[(int)$candidateType['id']] ?? []);
            if (!$candidateSections) $assessmentTypeIsShared = true;
            $assessmentClassKeys = array_merge($assessmentClassKeys, $candidateSections);
        }
        $teacherLessonScoreAssessmentClassKeys[(int)$classroomAssessment['id']] = !$assessmentHasMatchingType || $assessmentTypeIsShared ? [] : array_values(array_unique($assessmentClassKeys));
    }
    ?>
    <div class="score-entry-layout">
        <form method="post" class="tool-form score-entry-form" data-lesson-score-entry-form>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_score">
            <input type="hidden" name="score_grade" value="<?= e($lessonScoreGradeFilter) ?>" data-lesson-score-grade>
            <input type="hidden" name="score_section" value="<?= e($lessonScoreSectionFilter) ?>" data-lesson-score-section>
            <label class="score-entry-field score-entry-field-wide">Class<select data-lesson-score-class required <?= !$lessonScoreClassOptions ? 'disabled' : '' ?>><option value=""><?= $lessonScoreClassOptions ? 'Choose grade and section' : 'No learner classes available' ?></option><?php foreach ($lessonScoreClassOptions as $classKey => $classOption): ?><option value="<?= e($classKey) ?>" data-grade="<?= e($classOption['grade_level']) ?>" data-section="<?= e($classOption['section_name']) ?>" <?= $lessonScoreGradeFilter === $classOption['grade_level'] && $lessonScoreSectionFilter === $classOption['section_name'] ? 'selected' : '' ?>><?= e(teacher_subject_section_label($classOption['grade_level'], $classOption['section_name'])) ?></option><?php endforeach; ?></select></label>
            <label class="score-entry-field score-entry-field-wide">Assessment<select name="assessment_id" data-lesson-score-assessment required disabled><option value=""><?= $teacherLessonScoreOngoingAssessments ? 'Choose a class first' : 'No ongoing assessments available' ?></option><?php foreach ($teacherLessonScoreOngoingAssessments as $assessment): $assessmentTypeLabel = teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$assessment['assessment_type']); ?><option value="<?= (int)$assessment['id'] ?>" data-grade="<?= e((string)$assessment['grade_level']) ?>" data-section-keys="<?= e(json_encode($teacherLessonScoreAssessmentClassKeys[(int)$assessment['id']] ?? [], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>" data-total-points="<?= e((string)$assessment['total_points']) ?>" hidden disabled><?= e($assessmentTypeLabel . ' · ' . $assessment['title'] . ' · ' . $assessment['subject'] . ' · ' . $assessment['total_points'] . ' pts') ?></option><?php endforeach; ?></select><small data-lesson-score-assessment-note aria-live="polite">Choose a class to see its ongoing Classroom Tools assessments.</small></label>
            <div class="form-row score-entry-fields-row">
                <label class="score-entry-field">Learner<select name="learner_user_id" data-lesson-score-learner required disabled><option value=""><?= $learners ? 'Choose a class first' : 'No active learners available' ?></option><?php foreach ($learners as $learner): ?><option value="<?= (int)$learner['id'] ?>" data-grade="<?= e((string)($learner['grade_level'] ?? '')) ?>" data-section="<?= e((string)($learner['section_name'] ?? '')) ?>" hidden disabled><?= e($learner['full_name']) ?></option><?php endforeach; ?></select></label>
                <label class="score-entry-field">Score<input name="score" data-lesson-score-value type="number" min="0" max="10000" step="0.01" required placeholder="Enter score"><small>Enter a score up to the assessment total.</small></label>
            </div>
            <div class="score-entry-actions"><button class="button button-primary score-entry-save" type="submit" data-lesson-score-submit disabled><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>Save learner score</button><span>Scores are saved to the learner's assessment record.</span></div>
        </form>
        <aside class="score-entry-guide" aria-labelledby="score-guide-title">
            <div class="score-guide-heading"><span class="score-guide-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5h.01"/></svg></span><div><p class="eyebrow">QUICK GUIDE</p><h3 id="score-guide-title">Enter a score</h3></div></div>
            <ol class="score-guide-steps"><li><span>01</span><div><b>Choose a class</b><small>Grade and section limit the learners and assessments.</small></div></li><li><span>02</span><div><b>Choose an assessment and learner</b><small>Only ongoing assessments and learners for this class are listed.</small></div></li><li><span>03</span><div><b>Enter points earned</b><small>The score cannot exceed the assessment total.</small></div></li></ol>
            <?php if (!$teacherLessonScoreOngoingAssessments): ?><div class="score-entry-notice score-entry-notice-blue"><b>No ongoing assessments available</b><p>Create an assessment in Assignments &amp; Projects or check its due date before recording scores.</p><a href="<?= e(tab_url('teacher_assessments.php')) ?>">Go to Assessments <span aria-hidden="true">&#8599;</span></a></div><?php endif; ?>
            <?php if (!$learners): ?><div class="score-entry-notice score-entry-notice-red"><b>No active learner accounts</b><p>Import your class roster to make learners available here.</p><a href="<?= e(tab_url('teacher_sf1_import.php')) ?>">Import SF1 roster <span aria-hidden="true">&#8599;</span></a></div><?php endif; ?>
            <?php if ($assessments && $learners): ?><div class="score-entry-note"><span aria-hidden="true">i</span><p>Saved scores appear in the learner's progress records.</p></div><?php endif; ?>
        </aside>
    </div>
</section>
<?php endif; ?>
            <?php if ($activeTeacherTool === 'attendance'): require __DIR__ . '/includes/teacher_attendance_view.php'; endif; ?>
            <?php if ($activeTeacherTool === ''): ?><section class="dash-panel" id="recent-lesson-plans" data-teacher-recent-lessons data-mascot-tour="teacher-recent-plans">
                <div class="panel-heading"><div><p class="eyebrow">YOUR PLANNING BOARD</p><h2>Recent lesson plans</h2></div><span class="panel-count" data-recent-lesson-count><?= count($lessons) ?> plans</span></div>
                <?php if (!$lessons): ?><div class="empty-state" data-recent-lessons-empty><span class="empty-state-icon">â–¤</span><b>Your plans will appear here</b><p>Start with a learning objective, then add a topic.</p></div>
                <?php else: ?><div class="lesson-list"><?php foreach (array_slice($lessons, 0, 6) as $lesson):
                    $isIlawRecentPlan = !empty($lesson['ilaw_content']);
                    $recentPlanContent = $isIlawRecentPlan ? json_decode((string)$lesson['ilaw_content'], true) : null;
                    $isBlankTemplate = is_array($recentPlanContent) && !empty($recentPlanContent['meta']['isBlankTemplate']);
                    $blankTemplateLabel = $isBlankTemplate ? (string)($recentPlanContent['meta']['formatLabel'] ?? 'Blank lesson-plan template') : '';
                    $recentFormatLabel = is_array($recentPlanContent) ? (string)($recentPlanContent['meta']['formatLabel'] ?? '') : '';
                    $lessonPlanId = (int)$lesson['id'];
                    $lessonWorkflowStatus = $ilawWorkflowSchemaReady ? (string)($lesson['workflow_status'] ?? 'draft') : 'draft';
                    $canEditIlawPlan = in_array($lessonWorkflowStatus, ['draft', 'teacher_revision'], true);
                    $canDeleteIlawPlan = in_array($lessonWorkflowStatus, ['draft', 'teacher_revision'], true);
                    $canExportIlawPlan = $lessonWorkflowStatus === 'approved';
                    $recentWordDraftContent = is_array($recentPlanContent) ? $recentPlanContent : [];
                    if (is_array($recentWordDraftContent['meta'] ?? null)) {
                        $recentWordDraftContent['meta']['lessonId'] = $lessonPlanId;
                        $recentWordDraftContent['meta']['lessonTitle'] = (string)$lesson['title'];
                        $recentWordDraftContent['meta']['subject'] = (string)$lesson['subject'];
                        $recentWordDraftContent['meta']['gradeLevel'] = (string)$lesson['grade_level'];
                        $recentWordDraftContent['meta']['topic'] = (string)$lesson['topic'];
                        $recentWordDraftContent['meta']['lessonDate'] = (string)$lesson['lesson_date'];
                        $recentWordDraftContent['meta']['workflowStatus'] = $lessonWorkflowStatus;
                    }
                ?><article class="lesson-row" data-lesson-plan-id="<?= $lessonPlanId ?>"><span class="lesson-date"><?= e(date('M j', strtotime($lesson['lesson_date']))) ?><small><?= e(date('Y', strtotime($lesson['lesson_date']))) ?></small></span><div><b><?= e($lesson['title']) ?></b><small><?= $isBlankTemplate ? e($blankTemplateLabel) : e($lesson['subject']) . ' · ' . e($lesson['grade_level']) ?></small><?php if (!$isBlankTemplate && $recentFormatLabel !== ''): ?><small><?= e($recentFormatLabel) ?></small><?php endif; ?><p><?= $isBlankTemplate ? 'Saved as a draft template. Edit it to fill the sections.' : e($lesson['topic']) ?></p></div>
                    <?php if ($isIlawRecentPlan): ?><div class="lesson-row-actions">
                        <?php if ($isBlankTemplate): ?><span class="ilaw-template-type-badge">Blank draft · <?= e($blankTemplateLabel) ?></span><?php elseif ($ilawWorkflowSchemaReady): ?><span class="ilaw-workflow-badge ilaw-workflow-<?= e($lessonWorkflowStatus) ?>"><?= e(ilaw_lesson_workflow_label($lessonWorkflowStatus)) ?></span><?php endif; ?>
                        <a class="button button-quiet" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . $lessonPlanId)) ?>"><?= $isBlankTemplate ? 'View template' : 'View plan' ?></a>
                        <?php if ($canEditIlawPlan): ?><a class="button lesson-row-edit" href="<?= e(tab_url('teacher_lessons.php?open_ilaw=' . $lessonPlanId . '&focus_edit=1')) ?>">Edit</a><?php else: ?><button type="button" class="button lesson-row-edit" disabled title="Editing is locked while this plan is in review or approved">Edit</button><?php endif; ?>
                        <?php if (!$isBlankTemplate && $canExportIlawPlan): ?><a class="button lesson-row-print" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . $lessonPlanId . '&ilaw_action=print')) ?>">Print (A4 Landscape)</a><a class="button lesson-row-word" href="<?= e(tab_url('teacher_lessons.php?view_ilaw=' . $lessonPlanId . '&ilaw_action=word')) ?>">Export to Word (MS 365)</a><?php elseif (!$isBlankTemplate): ?><?php if ($canEditIlawPlan && $ilawWorkflowSchemaReady): ?><button type="button" class="button lesson-row-word" data-ilaw-word-draft-download data-plan="<?= e(base64_encode(json_encode($recentWordDraftContent, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR))) ?>" title="Download an editable copy without leaving this page">Download</button><?php else: ?><button type="button" class="button lesson-row-word" disabled title="Final Word export is available after the school head approval">Export to Word (MS 365)</button><?php endif; ?><?php endif; ?>
                        <?php if (!$isBlankTemplate && $ilawWorkflowSchemaReady && $canEditIlawPlan): ?><form method="post" class="lesson-submit-review-form"><?= csrf_field() ?><input type="hidden" name="action" value="submit_ilaw_review"><input type="hidden" name="lesson_plan_id" value="<?= $lessonPlanId ?>"><button type="submit" class="button button-primary">Submit for review</button></form><?php endif; ?>
                        <?php if ($canDeleteIlawPlan): ?><form method="post" class="lesson-delete-form" data-lesson-delete-form><?= csrf_field() ?><input type="hidden" name="action" value="delete_lesson_plan"><input type="hidden" name="lesson_plan_id" value="<?= $lessonPlanId ?>"><input type="hidden" name="confirm_delete" value="0"><button type="submit" class="button lesson-row-delete" data-confirm-lesson-delete="<?= e($lesson['title']) ?>">Delete</button></form><?php else: ?><button type="button" class="button lesson-row-delete" disabled title="A lesson plan cannot be deleted while it is under review or approved">Delete</button><?php endif; ?>
                    </div><?php else: ?><div class="lesson-row-actions"><form method="post" class="lesson-delete-form" data-lesson-delete-form><?= csrf_field() ?><input type="hidden" name="action" value="delete_lesson_plan"><input type="hidden" name="lesson_plan_id" value="<?= $lessonPlanId ?>"><input type="hidden" name="confirm_delete" value="0"><button type="submit" class="button lesson-row-delete" data-confirm-lesson-delete="<?= e($lesson['title']) ?>">Delete</button></form></div><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?>
                <dialog class="assessment-option-confirm lesson-plan-delete-confirm" data-lesson-delete-dialog aria-labelledby="lesson-plan-delete-title" aria-describedby="lesson-plan-delete-message">
                    <div class="assessment-option-confirm-icon" aria-hidden="true">!</div>
                    <h3 id="lesson-plan-delete-title">Are you sure you want to delete this lesson plan?</h3>
                    <p id="lesson-plan-delete-message">Delete <strong data-lesson-delete-name></strong>? This also permanently removes its linked assessments, learner scores, and review history.</p>
                    <div class="assessment-option-confirm-actions"><button class="assessment-option-confirm-cancel" type="button" data-lesson-delete-cancel>Cancel</button><button class="assessment-option-confirm-remove" type="button" data-lesson-delete-confirm>Delete lesson plan</button></div>
                </dialog>
            </section><?php endif; ?>
<?php if ($activeTeacherTool === ''): ?>
            <section class="dash-panel teacher-assessment-list" data-mascot-tour="teacher-assessment-list"><div class="panel-heading"><div><p class="eyebrow">LINKED TO LEARNING GOALS</p><h2>Assessment list</h2></div><span class="panel-count"><?= count($assessments) ?> total</span></div><?php if (!$assessments): ?><div class="empty-state"><span class="empty-state-icon">âœ³</span><b>No assessments yet</b><p>Create an assessment from one of your lesson plans.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Assessment</th><th>Lesson topic &amp; prompts</th><th>Due</th><th>Scores</th></tr></thead><tbody><?php foreach (array_slice($assessments, 0, 8) as $assessment): $assessmentId = (int)$assessment['id']; ?><tr><td><b><?= e($assessment['title']) ?></b><small class="table-subtitle"><?= e(teacher_assessment_options_label($teacherAssessmentTypeOptionHistory, (string)$assessment['assessment_type'])) ?><?= !empty($assessment['assessment_phase']) && $assessment['assessment_phase'] !== 'practice' ? ' Â· ' . e(teacher_assessment_options_label($teacherAssessmentPhaseOptionHistory, (string)$assessment['assessment_phase'])) : '' ?> Â· <?= e((string)$assessment['total_points']) ?> pts</small></td><td><?= e($assessment['topic']) ?><details class="question-details"><summary>Review <?= count($assessmentItems[$assessmentId] ?? []) ?> draft prompts</summary><ol><?php foreach ($assessmentItems[$assessmentId] ?? [] as $item): ?><li><?= e($item['prompt']) ?><small><?php if (trim((string)$item['objective_focus']) !== ''): ?>Objective: <?= e($item['objective_focus']) ?> · <?= e(ucfirst($item['cognitive_level'])) ?> · <?php endif; ?><?= e((string)$item['points']) ?> pts</small></li><?php endforeach; ?></ol><span>Review and adapt each prompt before using it with learners.</span><?php if (!empty($assessmentTos[$assessmentId])): ?><details class="tos-details"><summary>View Table of Specifications</summary><div class="table-wrap"><table class="tos-table"><thead><tr><th>Learning objective</th><th>Cognitive level</th><th>Items</th><th>Points</th></tr></thead><tbody><?php foreach ($assessmentTos[$assessmentId] ?? [] as $objective => $levels): foreach ($levels as $level => $tos): ?><tr><td><?= e($objective) ?></td><td><?= e(ucfirst($level)) ?></td><td><?= (int)$tos['count'] ?></td><td><?= e(number_format($tos['points'], 2)) ?></td></tr><?php endforeach; endforeach; ?></tbody></table></div><small>Question counts and points are distributed across the lesson objectives and cognitive levels.</small></details><?php endif; ?></details></td><td><?= $assessment['due_date'] ? e(date('M j, Y', strtotime($assessment['due_date']))) : 'â€”' ?></td><td><?= (int)$assessment['score_count'] ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php endif; ?>
            </div></div>
        

        <?php if ($activeTeacherTool === ''): ?>
<div class="teacher-dashboard-panels teacher-dashboard-panels-bottom" aria-label="Recent class updates">
    <section class="dash-panel dashboard-overview-card gradebook-panel activity-overview-card" data-mascot-tour="teacher-activity" aria-labelledby="recent-activity-title">
        <div class="overview-card-heading">
            <span class="overview-heading-icon overview-icon-purple" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 16l9 5 9-5"/></svg></span>
            <div><p class="eyebrow">RECENT GRADEBOOK ACTIVITY</p><h2 id="recent-activity-title">Recent Gradebook Activity</h2><p>Latest updates to your classes and learner records.</p></div>
            <a class="overview-view-link" href="<?= e(tab_url('teacher_subject_scorebook.php')) ?>">View scorebook <span aria-hidden="true">&#8599;</span></a>
        </div>
        <?php if ($teacherActivityRows): ?><div class="activity-timeline">
            <?php foreach ($teacherActivityRows as $activityRow): ?><article class="activity-row"><span class="activity-marker activity-marker-<?= e($activityRow['activity_type']) ?>" aria-hidden="true"><svg viewBox="0 0 24 24"><?php if ($activityRow['activity_type'] === 'attendance'): ?><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 9.5h17M8 14h3M8 17h6"/><?php elseif ($activityRow['activity_type'] === 'lesson'): ?><path d="M6 3.5h8l4 4v13H6z"/><path d="M14 3.5v4h4M9 12h6M9 16h6"/><?php else: ?><path d="M4 20V11h4v9M10 20V5h4v15M16 20V8h4v12"/><?php endif; ?></svg></span><div class="activity-copy"><b><?= e($activityRow['activity_title']) ?></b><small><?= e($activityRow['activity_detail']) ?></small></div><time datetime="<?= e(date(DATE_ATOM, strtotime($activityRow['activity_time']))) ?>"><?= e(date('M j, g:i A', strtotime($activityRow['activity_time']))) ?></time></article><?php endforeach; ?>
        </div><?php else: ?><div class="overview-empty-state activity-empty-state"><span class="overview-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 4h14v17l-7-4-7 4V4Z"/><path d="M9 9h6M9 13h6"/></svg></span><b>No recent activity yet</b><p>Recorded grades, scores, attendance, and new lesson plans will appear here.</p></div><?php endif; ?>
    </section>
    <section class="dash-panel dashboard-overview-card reminders-card" data-mascot-tour="teacher-reminders" aria-labelledby="reminders-title">
        <div class="overview-card-heading">
            <span class="overview-heading-icon overview-icon-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/><path d="M4 4 2.5 2.5M20 4l1.5-1.5"/></svg></span>
            <div><p class="eyebrow">CLASSROOM CHECK-IN</p><h2 id="reminders-title">Announcements &amp; Reminders</h2><p>A helpful note for keeping records current.</p></div>
            <span class="reminder-label">Reminder</span>
        </div>
        <div class="reminder-note"><span class="reminder-note-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 21 20H3L12 3Z"/><path d="M12 9v5m0 3h.01"/></svg></span><div><b>Keep class records up to date</b><p>Regular updates make attendance, assessment scores, and term grades easier to review.</p></div></div>
        <div class="reminder-footer"><span>Schedule items come from dates saved in your classroom tools.</span><a href="<?= e(tab_url('teacher_attendance.php')) ?>">Attendance &amp; QR scanner <span aria-hidden="true">&#8599;</span></a></div>
    </section>
</div>
<?php endif; ?>

        <?php endif; ?>
        <?php include __DIR__ . '/includes/lesson_ai_declaration_dialog.php'; ?>
        <?php if ($lessonReviewSubmitted): ?>
        <dialog class="lesson-ai-declaration-dialog lesson-review-success-dialog" data-lesson-review-success-dialog aria-labelledby="lesson-review-success-title" aria-describedby="lesson-review-success-description">
            <div class="lesson-ai-dialog-content">
                <div class="lesson-ai-dialog-heading">
                    <div>
                        <p class="eyebrow">LESSON PLAN REVIEW</p>
                        <h2 id="lesson-review-success-title">Submitted for review</h2>
                    </div>
                </div>
                <p id="lesson-review-success-description"><?= e($lessonReviewSubmitted) ?> You can track its status in your lesson plans.</p>
                <div class="lesson-ai-dialog-actions">
                    <button class="button button-primary" type="button" data-lesson-review-success-close>Done</button>
                </div>
            </div>
        </dialog>
        <?php endif; ?>
    </div>
</div>

        <?php else:
            $summary = $pdo->query('SELECT COALESCE(SUM(amount),0) allocated FROM budgets')->fetch();
            $spent = $pdo->query('SELECT COALESCE(SUM(amount),0) spent FROM expenses')->fetch();
            $budgetTotal = (float)$summary['allocated']; $spentTotal = (float)$spent['spent']; $remaining = $budgetTotal - $spentTotal; $usage = $budgetTotal > 0 ? min(100, ($spentTotal / $budgetTotal) * 100) : 0;
            $budgets = $pdo->query('SELECT b.*, COALESCE((SELECT SUM(ba.amount) FROM budget_allocations ba WHERE ba.budget_id = b.id),0) allocations, COALESCE((SELECT SUM(ex.amount) FROM expenses ex WHERE ex.budget_id = b.id),0) spent FROM budgets b ORDER BY b.school_year DESC, b.created_at DESC')->fetchAll();
            $expenses = $pdo->query('SELECT ex.*, b.title budget_title FROM expenses ex JOIN budgets b ON b.id = ex.budget_id ORDER BY ex.expense_date DESC, ex.id DESC LIMIT 8')->fetchAll();
            $ilawWorkflowSchemaReady = ilaw_lesson_workflow_ready($pdo);
            $lessonPlanQueue = [];
            if ($ilawWorkflowSchemaReady && $schoolHeadSchoolId !== '') {
                $lessonPlanQueueQuery = $pdo->prepare("SELECT lp.id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.updated_at, u.full_name AS teacher_name FROM lesson_plans lp JOIN users u ON u.id = lp.teacher_id WHERE lp.workflow_status = 'school_head_review' AND lp.ilaw_content IS NOT NULL AND u.school_id = ? ORDER BY lp.updated_at ASC");
                $lessonPlanQueueQuery->execute([$schoolHeadSchoolId]);
                $lessonPlanQueue = $lessonPlanQueueQuery->fetchAll();
            }
            $activeCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
            $allocationRows = $pdo->query('SELECT category, SUM(amount) total FROM budget_allocations GROUP BY category ORDER BY total DESC')->fetchAll();
            $allocationTop = max(array_map(static fn($r) => (float)$r['total'], $allocationRows) ?: [1]);
            $staffAnnouncementsReady = staff_announcements_schema_ready($pdo);
            $schoolHeadAnnouncements = [];
            if ($activeSchoolHeadPage === 'announcements' && $staffAnnouncementsReady) {
                $schoolHeadAnnouncements = $pdo->query("SELECT a.id, a.title, a.body, a.published_at, u.full_name AS author_name, COUNT(r.recipient_user_id) AS recipient_count, COALESCE(SUM(r.read_at IS NULL), 0) AS unread_count FROM school_head_announcements a JOIN users u ON u.id = a.author_user_id LEFT JOIN school_head_announcement_recipients r ON r.announcement_id = a.id GROUP BY a.id, a.title, a.body, a.published_at, u.full_name ORDER BY a.published_at DESC, a.id DESC LIMIT 30")->fetchAll();
            }
        ?>
        <?php include __DIR__ . '/includes/school_head_workspace.php'; ?>
        <?php endif; ?>
    </div>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
