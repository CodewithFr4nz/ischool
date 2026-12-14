<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/ilaw_lesson_plans.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_research_projects.php';
require_once dirname(__DIR__, 2) . '/includes/teacher_school_work_documents.php';
require_once dirname(__DIR__, 2) . '/includes/profile_photo.php';
require_once dirname(__DIR__, 2) . '/includes/school_head_staff_accounts.php';
$user = require_login();
if (($user['role'] ?? '') !== 'subject_coordinator') redirect('dashboard.php');
$pdo = db();
$accountQuery = $pdo->prepare("SELECT id, full_name, gender, email, profile_photo, role, status, school_id FROM users WHERE id = ? LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$coordinatorAccount = $accountQuery->fetch();
if (!$coordinatorAccount || $coordinatorAccount['role'] !== 'subject_coordinator' || $coordinatorAccount['status'] !== 'active') {
    logout_current_tab();
    redirect('login.php');
}
$user['full_name'] = $coordinatorAccount['full_name'];
$user['gender'] = $coordinatorAccount['gender'] ?? null;
$user['email'] = $coordinatorAccount['email'] ?? null;
$user['profile_photo'] = $coordinatorAccount['profile_photo'] ?? null;
$user['school_id'] = $coordinatorAccount['school_id'] ?? null;
set_current_user($user);
$coordinatorSchoolId = trim((string)($coordinatorAccount['school_id'] ?? ''));
$coordinatorAssignmentsReady = school_head_staff_subject_assignments_ready($pdo);
$coordinatorSubjects = [];
if ($coordinatorAssignmentsReady && $coordinatorSchoolId !== '') {
    $coordinatorSubjectsQuery = $pdo->prepare('SELECT subject_name FROM subject_coordinator_subjects WHERE coordinator_id = ? AND school_id = ? ORDER BY subject_name');
    $coordinatorSubjectsQuery->execute([(int)$user['id'], $coordinatorSchoolId]);
    $coordinatorSubjects = array_map('strval', $coordinatorSubjectsQuery->fetchAll(PDO::FETCH_COLUMN));
}
$role = 'subject_coordinator';
$profilePhotoPath = (string)($user['profile_photo'] ?? '');
$profilePhotoPattern = '~\\Auploads/profile_photos/' . (int)$user['id'] . '-[a-z0-9-]+/profile-[a-f0-9]{16}\\.(?:jpg|png|webp)\\z~i';
$profilePhotoFile = dirname(__DIR__, 2) . '/' . $profilePhotoPath;
$hasProfilePhoto = preg_match($profilePhotoPattern, $profilePhotoPath) === 1 && is_file($profilePhotoFile);
$ready = ilaw_lesson_workflow_ready($pdo);
$researchReady = teacher_research_schema_ready($pdo);
$researchWorkflowReady = $researchReady && teacher_research_review_workflow_ready($pdo);
$coordinatorResearchIdentity = teacher_research_identity($pdo, $user);
$error = '';
$notice = flash('notice');
$openId = (int)($_GET['open_plan'] ?? 0);
$openProposalId = (int)($_GET['open_proposal'] ?? 0);
$requestedCoordinatorSection = (string)($_GET['section'] ?? '');
$coordinatorSection = $openProposalId > 0 ? 'research' : ($openId > 0 ? 'plans' : (in_array($requestedCoordinatorSection, ['dashboard', 'plans', 'research', 'documents', 'history'], true) ? $requestedCoordinatorSection : 'dashboard'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ((string)($_POST['action'] ?? '') === 'upload_profile_photo') {
            flash('notice', save_profile_photo($pdo, $user));
            redirect('subject_coordinator_dashboard.php');
        }
        if ((string)($_POST['action'] ?? '') === 'mark_school_work_document_reviewed') {
            school_work_document_mark_reviewed($pdo, $user, (int)($_POST['document_id'] ?? 0));
            flash('notice', 'Document marked as reviewed.');
            redirect('subject_coordinator_dashboard.php?section=documents');
        }
        if ((string)($_POST['action'] ?? '') === 'review_teacher_research_coordinator_proposal') {
            if (!$researchWorkflowReady) throw new DomainException('Apply database/migrate_teacher_research_review_workflow.sql to enable proposal reviews.');
            $proposalId = (int)($_POST['proposal_id'] ?? 0);
            $decision = (string)($_POST['decision'] ?? '');
            $comment = trim((string)($_POST['comment'] ?? ''));
            teacher_research_review_coordinator_proposal($pdo, $user, $proposalId, $decision, $comment);
            flash('notice', $decision === 'approve' ? 'Proposal approved and sent to the school head for approval.' : 'Proposal returned to the teacher with your revision note.');
            redirect('subject_coordinator_dashboard.php?section=research');
        }
        if (!$ready || (string)($_POST['action'] ?? '') !== 'review_ilaw_coordinator') throw new DomainException('The lesson-plan review workflow is unavailable. Ask the school head to apply the database migration.');
        if (!$coordinatorAssignmentsReady) throw new DomainException('Ask the school head to apply the staff-provisioning migration before reviewing subject-specific lesson plans.');
        if ($coordinatorSchoolId === '') throw new DomainException('Add a school ID to your coordinator account before reviewing lesson plans.');
        if (!$coordinatorSubjects) throw new DomainException('Ask the school head to assign at least one subject to your account before reviewing lesson plans.');
        $lessonPlanId = (int)($_POST['lesson_plan_id'] ?? 0);
        $decision = (string)($_POST['decision'] ?? '');
        $comment = trim((string)($_POST['comment'] ?? ''));
        if (!in_array($decision, ['approve', 'return'], true) || ($decision === 'return' && $comment === '') || mb_strlen($comment) > 4000) throw new DomainException('Choose approval or provide a revision note of up to 4,000 characters.');
        $pdo->beginTransaction();
        $planCheck = $pdo->prepare("SELECT lp.workflow_status FROM lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id WHERE lp.id = ? AND lp.workflow_status = 'coordinator_review' AND lp.ilaw_content IS NOT NULL AND teacher.school_id = ? AND EXISTS (SELECT 1 FROM subject_coordinator_subjects assigned WHERE assigned.coordinator_id = ? AND assigned.school_id = ? AND assigned.subject_name COLLATE utf8mb4_unicode_ci = lp.subject COLLATE utf8mb4_unicode_ci) LIMIT 1 FOR UPDATE");
        $planCheck->execute([$lessonPlanId, $coordinatorSchoolId, (int)$user['id'], $coordinatorSchoolId]);
        $fromStatus = $planCheck->fetchColumn();
        if ($fromStatus === false) throw new DomainException('That plan is no longer waiting for coordinator review or is not assigned to your school.');
        $toStatus = $decision === 'approve' ? 'school_head_review' : 'teacher_revision';
        $update = $pdo->prepare("UPDATE lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id SET lp.workflow_status = ? WHERE lp.id = ? AND lp.workflow_status = 'coordinator_review' AND lp.ilaw_content IS NOT NULL AND teacher.school_id = ? AND EXISTS (SELECT 1 FROM subject_coordinator_subjects assigned WHERE assigned.coordinator_id = ? AND assigned.school_id = ? AND assigned.subject_name COLLATE utf8mb4_unicode_ci = lp.subject COLLATE utf8mb4_unicode_ci)");
        $update->execute([$toStatus, $lessonPlanId, $coordinatorSchoolId, (int)$user['id'], $coordinatorSchoolId]);
        if ($update->rowCount() !== 1) throw new DomainException('That plan is no longer available for review by your school.');
        $log = $pdo->prepare('INSERT INTO lesson_plan_reviews (lesson_plan_id, reviewer_id, action, from_status, to_status, comment) VALUES (?, ?, ?, ?, ?, ?)');
        $log->execute([$lessonPlanId, (int)$user['id'], $decision === 'approve' ? 'approved_by_coordinator' : 'returned_by_coordinator', $fromStatus, $toStatus, $comment ?: null]);
        $pdo->commit();
        flash('notice', $decision === 'approve' ? 'Plan approved and sent to the school head for final review.' : 'Plan returned to the teacher with your revision note.');
        redirect('subject_coordinator_dashboard.php');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
        if ((string)($_POST['action'] ?? '') === 'review_teacher_research_coordinator_proposal') {
            $coordinatorSection = 'research';
            $openProposalId = (int)($_POST['proposal_id'] ?? 0);
        } elseif ((string)($_POST['action'] ?? '') === 'mark_school_work_document_reviewed') {
            $coordinatorSection = 'documents';
        }
    } catch (Throwable) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'That review could not be saved. Refresh the page and try again.';
        if ((string)($_POST['action'] ?? '') === 'review_teacher_research_coordinator_proposal') {
            $coordinatorSection = 'research';
            $openProposalId = (int)($_POST['proposal_id'] ?? 0);
        } elseif ((string)($_POST['action'] ?? '') === 'mark_school_work_document_reviewed') {
            $coordinatorSection = 'documents';
        }
    }
}

$queue = [];
$approvedReviewCount = 0;
$returnedReviewCount = 0;
$reviewActivity = [];
$selectedPlan = null;
$selectedContent = null;
$researchQueue = [];
$selectedResearchProposal = null;
$researchTemplates = teacher_research_template_definitions();
if ($researchWorkflowReady) {
    $researchQueue = teacher_research_list_proposals($pdo, $user);
    if ($openProposalId > 0) $selectedResearchProposal = teacher_research_get_proposal($pdo, $user, $openProposalId);
}
if ($ready) {
    $queue = [];
    if ($coordinatorSchoolId !== '' && $coordinatorAssignmentsReady && $coordinatorSubjects) {
        $queueQuery = $pdo->prepare("SELECT lp.id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.updated_at, teacher.full_name AS teacher_name FROM lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id WHERE lp.workflow_status = 'coordinator_review' AND lp.ilaw_content IS NOT NULL AND teacher.school_id = ? AND EXISTS (SELECT 1 FROM subject_coordinator_subjects assigned WHERE assigned.coordinator_id = ? AND assigned.school_id = ? AND assigned.subject_name COLLATE utf8mb4_unicode_ci = lp.subject COLLATE utf8mb4_unicode_ci) ORDER BY lp.updated_at ASC, lp.id ASC");
        $queueQuery->execute([$coordinatorSchoolId, (int)$user['id'], $coordinatorSchoolId]);
        $queue = $queueQuery->fetchAll();
    }
    if ($coordinatorSchoolId !== '') {
        $reviewSummaryQuery = $pdo->prepare("SELECT SUM(r.action = 'approved_by_coordinator') AS approved_count, SUM(r.action = 'returned_by_coordinator') AS returned_count FROM lesson_plan_reviews r JOIN lesson_plans lp ON lp.id = r.lesson_plan_id JOIN users teacher ON teacher.id = lp.teacher_id WHERE r.reviewer_id = ? AND teacher.school_id = ? AND r.action IN ('approved_by_coordinator','returned_by_coordinator')");
        $reviewSummaryQuery->execute([(int)$user['id'], $coordinatorSchoolId]);
        $reviewSummary = $reviewSummaryQuery->fetch() ?: [];
        $approvedReviewCount = (int)($reviewSummary['approved_count'] ?? 0);
        $returnedReviewCount = (int)($reviewSummary['returned_count'] ?? 0);
        $reviewActivityQuery = $pdo->prepare("SELECT r.action, r.comment, r.created_at, lp.id AS lesson_plan_id, lp.title, lp.subject, lp.grade_level, lp.workflow_status, teacher.full_name AS teacher_name FROM lesson_plan_reviews r JOIN lesson_plans lp ON lp.id = r.lesson_plan_id JOIN users teacher ON teacher.id = lp.teacher_id WHERE r.reviewer_id = ? AND teacher.school_id = ? AND r.action IN ('approved_by_coordinator','returned_by_coordinator') ORDER BY r.created_at DESC, r.id DESC LIMIT 8");
        $reviewActivityQuery->execute([(int)$user['id'], $coordinatorSchoolId]);
        $reviewActivity = $reviewActivityQuery->fetchAll();
    }
    if ($openId > 0 && $coordinatorSchoolId !== '' && $coordinatorAssignmentsReady && $coordinatorSubjects) {
        $selectedQuery = $pdo->prepare("SELECT lp.id, lp.title, lp.subject, lp.grade_level, lp.topic, lp.lesson_date, lp.ilaw_content, teacher.full_name AS teacher_name FROM lesson_plans lp JOIN users teacher ON teacher.id = lp.teacher_id WHERE lp.id = ? AND lp.workflow_status = 'coordinator_review' AND lp.ilaw_content IS NOT NULL AND teacher.school_id = ? AND EXISTS (SELECT 1 FROM subject_coordinator_subjects assigned WHERE assigned.coordinator_id = ? AND assigned.school_id = ? AND assigned.subject_name COLLATE utf8mb4_unicode_ci = lp.subject COLLATE utf8mb4_unicode_ci) LIMIT 1");
        $selectedQuery->execute([$openId, $coordinatorSchoolId, (int)$user['id'], $coordinatorSchoolId]);
        $selectedPlan = $selectedQuery->fetch() ?: null;
        if ($selectedPlan) $selectedContent = json_decode((string)$selectedPlan['ilaw_content'], true);
    }
}
$subjectCoordinatorDashboardShell = true;
$greetingHour = (int)date('G');
$timeGreeting = $greetingHour >= 5 && $greetingHour < 12 ? 'Good morning' : ($greetingHour >= 12 && $greetingHour < 18 ? 'Good afternoon' : 'Good evening');
$pageTitle = 'Subject coordinator dashboard';
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="division-masthead" aria-label="Schools Division of Southern Leyte"><div class="division-masthead-inner"><span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div></section>
<main class="dashboard-page teacher-portal-page"><div class="dash-topline"><div class="wrap dash-top-inner teacher-dash-top-inner"><span><i class="live-dot"></i> Review workspace</span><span><?= date('l, F j, Y') ?></span></div></div><div class="wrap teacher-dashboard-wrap">
    <?php if ($notice): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($coordinatorSection !== 'documents' && $coordinatorSchoolId === ''): ?><div class="alert alert-error" role="alert">Add a school ID to this subject-coordinator account before reviewing lesson plans. The review queue is limited to plans from your school.</div><?php elseif ($coordinatorSection !== 'documents' && !$coordinatorAssignmentsReady): ?><div class="alert alert-error" role="alert">Ask the school head to apply <code>database/migrate_school_head_staff_provisioning.sql</code> before opening subject-specific lesson-plan review.</div><?php elseif ($coordinatorSection !== 'documents' && !$coordinatorSubjects): ?><div class="alert alert-error" role="alert">No subjects are assigned to your coordinator account yet. Ask the school head to assign your subject areas in Staff accounts.</div><?php elseif ($coordinatorSection !== 'documents' && $coordinatorSubjects): ?><div class="coordinator-assigned-subjects"><b>Your assigned subjects:</b> <?= e(implode(', ', $coordinatorSubjects)) ?></div><?php endif; ?>
    <div class="teacher-workspace subject-coordinator-workspace">
        <aside class="tool-sidebar subject-coordinator-sidebar" id="subject-coordinator-sidebar">
            <button class="teacher-sidebar-toggle" type="button" data-teacher-sidebar-toggle aria-controls="subject-coordinator-sidebar" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
            <div class="sidebar-profile"><?php include dirname(__DIR__, 2) . '/includes/profile_photo_picker.php'; ?><div class="sidebar-profile-details"><b><?= e($user['full_name']) ?></b><small>Subject coordinator</small><span class="sidebar-online"><i aria-hidden="true"></i>Online</span></div></div>
            <nav class="tool-sidebar-nav" aria-label="Subject coordinator dashboard navigation">
                <p class="eyebrow">MAIN</p>
                <a class="tool-nav-item dashboard-nav-item<?= $coordinatorSection === 'dashboard' ? ' active' : '' ?>" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=dashboard#coordinator-dashboard')) ?>"<?= $coordinatorSection === 'dashboard' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 10 9-7 9 7M5.5 9v11h13V9M9.5 20v-6h5v6"/></svg></span>Dashboard</a>
                <p class="eyebrow">REVIEW</p>
                <a class="tool-nav-item<?= $coordinatorSection === 'plans' ? ' active' : '' ?>" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=plans#review-queue')) ?>"<?= $coordinatorSection === 'plans' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/><path d="m8 8 1.4 1.4L12 7"/></svg></span>Lesson plans<?php if ($ready && count($queue) > 0): ?> <span class="coordinator-nav-count" aria-label="<?= count($queue) ?> lesson plans pending review"><?= count($queue) ?></span><?php endif; ?></a>
                <a class="tool-nav-item<?= $coordinatorSection === 'research' ? ' active' : '' ?>" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=research#research-review-queue')) ?>"<?= $coordinatorSection === 'research' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><circle cx="17" cy="16" r="3.5"/><path d="m19.5 18.5 2 2"/></svg></span>Research proposals <span class="coordinator-nav-count"><?= $researchWorkflowReady ? count($researchQueue) : '!' ?></span></a>
                <a class="tool-nav-item<?= $coordinatorSection === 'documents' ? ' active' : '' ?>" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=documents#school-work-document-inbox-list')) ?>"<?= $coordinatorSection === 'documents' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><path d="M14 17h6m-3-3 3 3-3 3"/></svg></span>Document Submissions</a>
                <a class="tool-nav-item<?= $coordinatorSection === 'history' ? ' active' : '' ?>" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=history#review-activity')) ?>"<?= $coordinatorSection === 'history' ? ' aria-current="page"' : '' ?>><span class="tool-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4zM8 9h8m-8 4h8m-8 4h5"/></svg></span>Review history</a>
            </nav>
        </aside>
        <div class="teacher-main subject-coordinator-main">
            <?php if ($coordinatorSection === 'dashboard'): ?>
                <div class="dashboard-heading coordinator-dashboard-heading" id="coordinator-dashboard"><div><p class="eyebrow">SUBJECT COORDINATOR PORTAL</p><h1><?= e($timeGreeting) ?>, <?= ($user['gender'] ?? '') === 'male' ? 'Mr. ' : (($user['gender'] ?? '') === 'female' ? 'Ms. ' : '') ?><?= e($user['full_name']) ?><span class="hello-mark" aria-hidden="true">&#10035;</span></h1><p class="dashboard-subtitle">Review teacher lesson plans, track your decisions, and help each plan move to its next stage.</p><p class="dashboard-updated"><svg viewBox="0 0 16 16" aria-hidden="true" focusable="false"><circle cx="8" cy="8" r="6.25"/><path d="M8 4.5v3.8l2.5 1.5"/></svg><span>Updated <?= e(date('M j, Y, g:i A')) ?></span></p></div><?php if ($ready): ?><div class="teacher-hero-quick-actions coordinator-greeting-quick-actions"><nav class="teacher-quick-actions" aria-label="Coordinator quick actions"><a class="teacher-quick-action" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=plans#review-queue')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h8"/><path d="m8 8 1.4 1.4L12 7"/></svg></span><span><b>Review lesson plans</b><small>Open the teacher review queue</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a><a class="teacher-quick-action" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=research#research-review-queue')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><circle cx="17" cy="16" r="3.5"/><path d="m19.5 18.5 2 2"/></svg></span><span><b>Research proposals</b><small>Review submitted proposals</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a><a class="teacher-quick-action" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=documents#school-work-document-inbox-list')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 3.5h10l4 4V21H5zM15 3.5v4h4M8 12h8M8 16h5"/><path d="M14 17h6m-3-3 3 3-3 3"/></svg></span><span><b>Document submissions</b><small>Review school documents</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a><a class="teacher-quick-action" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=history#review-activity')) ?>"><span class="teacher-quick-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5h16v14H4zM8 9h8m-8 4h8m-8 4h5"/></svg></span><span><b>Review history</b><small>See your past decisions</small></span><span class="teacher-quick-arrow" aria-hidden="true">&#8599;</span></a></nav></div><?php endif; ?></div>
                <?php if ($ready): ?>
                    <div class="dash-summary-grid teacher-stats coordinator-dashboard-stats">
                        <a class="summary-card teacher-stat-card" data-mascot-tour="coordinator-waiting" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=plans#review-queue')) ?>"><div class="summary-card-head"><span>Waiting for review</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span></div><strong><?= count($queue) ?></strong><small>Teacher submissions in your queue</small><div class="summary-bottom">Open review queue<span aria-hidden="true">&#8599;</span></div></a>
                        <a class="summary-card teacher-stat-card" data-mascot-tour="coordinator-approved" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=history#review-activity')) ?>"><div class="summary-card-head"><span>Approved for school head</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4.5 4.5L19 7"/></svg></span></div><strong><?= $approvedReviewCount ?></strong><small>Plans approved in your reviews</small><div class="summary-bottom">See review history<span aria-hidden="true">&#8599;</span></div></a>
                        <a class="summary-card teacher-stat-card" data-mascot-tour="coordinator-returned" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=history#review-activity')) ?>"><div class="summary-card-head"><span>Returned for revision</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 14 4 9l5-5M4 9h10a6 6 0 0 1 0 12h-2"/></svg></span></div><strong><?= $returnedReviewCount ?></strong><small>Plans sent back to teachers</small><div class="summary-bottom">See review notes<span aria-hidden="true">&#8599;</span></div></a>
                        <a class="summary-card teacher-stat-card" data-mascot-tour="coordinator-completed" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=history#review-activity')) ?>"><div class="summary-card-head"><span>Completed reviews</span><span class="summary-icon teacher-stat-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4.5h14v15H5zM8.5 9l2 2 5-5M8.5 15h7"/></svg></span></div><strong><?= $approvedReviewCount + $returnedReviewCount ?></strong><small>Plans reviewed by you</small><div class="summary-bottom">View review history<span aria-hidden="true">&#8599;</span></div></a>
                    </div>
                <?php endif; ?>
                <ol class="coordinator-review-flow" data-mascot-tour="coordinator-flow" aria-label="Lesson plan review stages">
                    <li class="is-complete"><span class="coordinator-review-step-number" aria-hidden="true">&#10003;</span><span><small>STEP 1</small><b>Teacher submission</b></span></li>
                    <li class="is-current" aria-current="step"><span class="coordinator-review-step-number" aria-hidden="true">2</span><span><small>STEP 2</small><b>Coordinator review</b></span></li>
                    <li><span class="coordinator-review-step-number" aria-hidden="true">3</span><span><small>STEP 3</small><b>School head approval</b></span></li>
                </ol>
                <?php if (!$ready): ?>
                    <section class="dash-panel"><div class="inline-hint"><b>Review workflow is not enabled yet.</b> Apply <code>database/migrate_ilaw_lesson_plans.sql</code>, then <code>database/migrate_lesson_plan_approval_workflow.sql</code>.</div></section>
                <?php elseif ($coordinatorSchoolId === ''): ?>
                    <section class="dash-panel"><div class="inline-hint"><b>School assignment required.</b> Add a school ID to this coordinator account to load its lesson-plan queue.</div></section>
                <?php else: ?>
                    <section class="dash-panel lesson-workflow-panel coordinator-dashboard-next-step" data-mascot-tour="coordinator-next-action"><div class="panel-heading"><div><p class="eyebrow">NEXT ACTION</p><h2>Review teacher lesson plans</h2><p><?= count($queue) ?> <?= count($queue) === 1 ? 'plan is' : 'plans are' ?> waiting in your review queue.</p></div><a class="button button-primary" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=plans#review-queue')) ?>">Open review queue</a></div></section>
                    <section class="dash-panel lesson-workflow-panel coordinator-dashboard-next-step"><div class="panel-heading"><div><p class="eyebrow">PROPOSAL FIRST REVIEW</p><h2>Review research proposals</h2><p><?= $researchWorkflowReady ? count($researchQueue) . ' ' . (count($researchQueue) === 1 ? 'proposal is' : 'proposals are') . ' waiting for coordinator review.' : 'Set up the proposal review workflow to receive teacher submissions.' ?></p></div><a class="button button-primary" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=research#research-review-queue')) ?>">Open proposal queue</a></div></section>
                <?php endif; ?>
            <?php elseif ($coordinatorSection === 'plans'): ?>
                <div class="teacher-tool-page-heading"><p class="eyebrow">LESSON PLAN REVIEW</p><h1>Plans waiting for you</h1><p>Review submissions from your school before approved plans move to the school head for final approval.</p></div>
                <?php if (!$ready): ?>
                    <section class="dash-panel"><div class="inline-hint"><b>Review workflow is not enabled yet.</b> Apply <code>database/migrate_ilaw_lesson_plans.sql</code>, then <code>database/migrate_lesson_plan_approval_workflow.sql</code>.</div></section>
                <?php else: ?>
                    <section class="dash-panel lesson-workflow-panel" id="review-queue"><div class="panel-heading"><div><p class="eyebrow">FIRST REVIEW</p><h2>Plans waiting for you</h2><p>Approving a plan sends it to the school head for final approval.</p></div><span class="panel-count"><?= count($queue) ?> waiting</span></div><?php if (!$queue): ?><div class="empty-state"><span class="empty-state-icon">&#10003;</span><b>Review queue is clear</b><p>New teacher submissions will appear here.</p></div><?php else: ?><div class="table-wrap"><table><thead><tr><th>Lesson plan</th><th>Teacher</th><th>Subject / grade</th><th>Submitted</th><th></th></tr></thead><tbody><?php foreach ($queue as $plan): ?><tr><td><b><?= e($plan['title']) ?></b><small class="table-subtitle"><?= e($plan['topic']) ?></small></td><td><?= e($plan['teacher_name']) ?></td><td><?= e($plan['subject']) ?><small class="table-subtitle"><?= e($plan['grade_level']) ?></small></td><td><?= e(date('M j, Y g:i A', strtotime($plan['updated_at']))) ?></td><td><a class="button button-quiet" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=plans&open_plan=' . (int)$plan['id'] . '#selected-plan-review')) ?>">Review</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
                    <?php if ($selectedPlan && is_array($selectedContent) && is_array($selectedContent['sessions'] ?? null)): ?>
                        <section class="dash-panel lesson-workflow-panel lesson-review-detail" id="selected-plan-review"><div class="panel-heading"><div><p class="eyebrow">COORDINATOR REVIEW &middot; <?= e((string)($selectedContent['meta']['formatLabel'] ?? 'ILAW Lesson Plan')) ?></p><h2><?= e($selectedPlan['title']) ?></h2><p><?= e($selectedPlan['teacher_name']) ?> &middot; <?= e($selectedPlan['subject']) ?> &middot; <?= e($selectedPlan['grade_level']) ?> &middot; <?= e($selectedPlan['topic']) ?></p></div></div><?php $lessonAiDeclaration = $selectedContent['meta']['aiUseDeclaration'] ?? null; include dirname(__DIR__, 2) . '/includes/lesson_ai_declaration_review.php'; ?><div class="lesson-review-session-grid"><?php foreach ($selectedContent['sessions'] as $index => $session): ?><article class="lesson-review-session"><h3>Session <?= (int)($session['number'] ?? ($index + 1)) ?> &middot; <?= e((string)($session['duration'] ?? '')) ?></h3><?php foreach (ilaw_lesson_plan_session_field_labels((string)($selectedContent['meta']['formatType'] ?? 'ilaw')) as $field => $label): $value = $session[$field] ?? ''; ?><div><b><?= e($label) ?></b><?php if (is_array($value)): ?><ul><?php foreach ($value as $line): ?><li><?= e((string)$line) ?></li><?php endforeach; ?></ul><?php else: ?><p><?= nl2br(e((string)$value)) ?></p><?php endif; ?></div><?php endforeach; ?></article><?php endforeach; ?></div><div class="lesson-review-decision"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review_ilaw_coordinator"><input type="hidden" name="lesson_plan_id" value="<?= (int)$selectedPlan['id'] ?>"><input type="hidden" name="decision" value="approve"><button class="button button-primary" type="submit">Approve for school head</button></form><form method="post" class="tool-form lesson-return-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_ilaw_coordinator"><input type="hidden" name="lesson_plan_id" value="<?= (int)$selectedPlan['id'] ?>"><input type="hidden" name="decision" value="return"><label>Revision note to teacher<textarea name="comment" rows="3" maxlength="4000" required placeholder="Explain what needs revision before this plan can move forward."></textarea></label><button class="button button-quiet" type="submit">Return for revision</button></form></div></section>
                    <?php elseif ($openId > 0): ?>
                        <div class="inline-hint">That plan is no longer waiting for coordinator review.</div>
                    <?php endif; ?>
                <?php endif; ?>
                <dialog class="coordinator-review-confirm-dialog" data-coordinator-review-confirm aria-labelledby="coordinator-review-confirm-title" aria-describedby="coordinator-review-confirm-message">
                    <div class="coordinator-review-confirm-content">
                        <p class="eyebrow">CONFIRM LESSON PLAN ACTION</p>
                        <h2 id="coordinator-review-confirm-title">Confirm your action</h2>
                        <p id="coordinator-review-confirm-message" data-coordinator-review-confirm-message></p>
                        <div class="coordinator-review-confirm-actions">
                            <button class="button button-quiet" type="button" data-coordinator-review-cancel>Cancel</button>
                            <button class="button button-primary" type="button" data-coordinator-review-submit>Continue</button>
                        </div>
                    </div>
                </dialog>
            <?php elseif ($coordinatorSection === 'research'): ?>
                <div class="teacher-tool-page-heading"><p class="eyebrow">RESEARCH &amp; PROJECT PROPOSALS</p><h1>Coordinator first review</h1><p>Review the complete proposal and attachments. Approving sends it to the school head; returning it places it on the teacher dashboard for revision.</p></div>
                <?php if (!$researchWorkflowReady): ?>
                    <section class="dash-panel lesson-workflow-panel"><div class="inline-hint"><b>Proposal review is not enabled yet.</b> Apply <code>database/migrate_teacher_research_projects.sql</code>, <code>database/migrate_teacher_research_template_ai.sql</code>, and <code>database/migrate_teacher_research_review_workflow.sql</code>.</div></section>
                <?php else: ?>
                    <?php if ($coordinatorResearchIdentity['school_id'] === '' && $coordinatorResearchIdentity['school_name'] === ''): ?><div class="inline-hint">Add your school ID or school name to your coordinator account so proposals can be matched to your school.</div><?php endif; ?>
                    <section class="dash-panel lesson-workflow-panel" id="research-review-queue"><div class="panel-heading"><div><p class="eyebrow">FIRST REVIEW</p><h2>Proposals waiting for you</h2><p>Only proposals from your school are shown. Approved proposals move to the school head for school approval.</p></div><span class="panel-count"><?= count($researchQueue) ?> waiting</span></div>
                        <?php if (!$researchQueue): ?><div class="empty-state"><span class="empty-state-icon">&#10003;</span><b>Proposal queue is clear</b><p>Teacher submissions for your school will appear here.</p></div>
                        <?php else: ?><div class="table-wrap"><table><thead><tr><th>Proposal</th><th>Teacher</th><th>Type</th><th>Submitted</th><th></th></tr></thead><tbody><?php foreach ($researchQueue as $proposal): ?><tr><td><b><?= e($proposal['title']) ?></b><small class="table-subtitle"><?= e(mb_strimwidth((string)$proposal['summary'], 0, 125, '…', 'UTF-8')) ?></small></td><td><?= e($proposal['teacher_name']) ?></td><td><?= e(teacher_research_template_label((string)$proposal['template_type'])) ?></td><td><?= e(date('M j, Y g:i A', strtotime((string)$proposal['submitted_at']))) ?></td><td><a class="button button-quiet" href="<?= e(tab_url('subject_coordinator_dashboard.php?section=research&open_proposal=' . (int)$proposal['id'] . '#selected-research-review')) ?>">Review</a></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
                    </section>
                    <?php if ($selectedResearchProposal): $selectedTemplateType = (string)$selectedResearchProposal['template_type']; $selectedTemplate = $researchTemplates[$selectedTemplateType] ?? null; ?>
                        <section class="dash-panel lesson-workflow-panel lesson-review-detail coordinator-research-detail" id="selected-research-review">
                            <div class="panel-heading"><div><p class="eyebrow">COORDINATOR REVIEW &middot; <?= e(teacher_research_template_label($selectedTemplateType)) ?></p><h2><?= e($selectedResearchProposal['title']) ?></h2><p>Submitted by <?= e($selectedResearchProposal['teacher_name']) ?> &middot; Version <?= (int)$selectedResearchProposal['version_number'] ?> &middot; <?= count($selectedResearchProposal['files']) ?> attachment<?= count($selectedResearchProposal['files']) === 1 ? '' : 's' ?></p></div><a class="button button-quiet" target="_blank" rel="opener" data-preserve-tab-context href="<?= e(tab_url('teacher_research_proposal_export.php?proposal=' . (int)$selectedResearchProposal['id'] . '&print=1')) ?>">Print proposal</a></div>
                            <div class="research-detail-main research-template-detail coordinator-research-content">
                                <?php foreach (($selectedTemplate['sections'] ?? []) as $section): $sectionValues = $selectedResearchProposal['template_content']['sections'][$section['id']] ?? []; ?><section><h3><?= e($section['title']) ?></h3><?php foreach ($section['fields'] ?? [] as $field): $value = trim((string)($sectionValues[$field['id']] ?? '')); if ($value !== ''): ?><p><b><?= e($field['label']) ?></b><br><?= nl2br(e($value)) ?></p><?php endif; endforeach; ?><?php if (isset($section['table'])): $rows = $sectionValues['rows'] ?? []; if ($rows): ?><div class="research-table-scroll"><table><thead><tr><?php foreach ($section['table']['columns'] as $column): ?><th><?= e($column['label']) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($section['table']['columns'] as $column): ?><td><?= nl2br(e((string)($row[$column['id']] ?? ''))) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="research-muted">No rows added.</p><?php endif; endif; ?></section><?php endforeach; ?>
                                <?php if ($selectedTemplateType === 'project_innovation'): ?><section class="research-regional-checklist"><h3>Region VIII submission reminders</h3><ul><li>Attach the Anti-Plagiarism Declaration (Annex B).</li><li>Attach the Absence of Conflict of Interest Declaration (Annex C).</li><li>Route through the Schools Division Office’s designated Secretariat before Innovation Review Committee evaluation.</li></ul></section><?php endif; ?>
                                <section class="research-detail-files"><h3>Supporting attachments</h3><?php if (!$selectedResearchProposal['files']): ?><p class="research-muted">No attachments submitted.</p><?php else: ?><ul><?php foreach ($selectedResearchProposal['files'] as $proposalFile): ?><li><span><b><?= e($proposalFile['title']) ?></b><small><?= e($proposalFile['original_filename']) ?> · <?= e(teacher_research_format_size((int)$proposalFile['file_size'])) ?></small></span><a class="button button-quiet" href="<?= e(tab_url('teacher_research_file.php?document=' . (int)$proposalFile['id'])) ?>">Download</a></li><?php endforeach; ?></ul><?php endif; ?></section>
                                <section class="research-history"><h3>Submission history</h3><ol><?php foreach ($selectedResearchProposal['events'] as $event): ?><li><span class="research-history-dot"></span><div><b><?= e(teacher_research_event_label((string)$event['event_type'])) ?></b><small><?= e($event['actor_name'] ?: 'System') ?> · <?= e(date('M j, Y g:i A', strtotime((string)$event['created_at']))) ?></small><?php if ($event['comment']): ?><p><?= nl2br(e((string)$event['comment'])) ?></p><?php endif; ?></div></li><?php endforeach; ?></ol></section>
                            </div>
                            <div class="lesson-review-decision coordinator-research-decision"><form method="post" data-confirm="Approve this proposal and send it to the school head for approval?"><?= csrf_field() ?><input type="hidden" name="action" value="review_teacher_research_coordinator_proposal"><input type="hidden" name="proposal_id" value="<?= (int)$selectedResearchProposal['id'] ?>"><input type="hidden" name="decision" value="approve"><button class="button button-primary" type="submit">Approve for school head</button></form><form method="post" class="tool-form lesson-return-form"><?= csrf_field() ?><input type="hidden" name="action" value="review_teacher_research_coordinator_proposal"><input type="hidden" name="proposal_id" value="<?= (int)$selectedResearchProposal['id'] ?>"><input type="hidden" name="decision" value="return"><label>Revision note to teacher<textarea name="comment" rows="3" maxlength="4000" required placeholder="Explain what needs revision before approval."></textarea></label><button class="button button-quiet" type="submit">Return to teacher</button></form></div>
                        </section>
                    <?php elseif ($openProposalId > 0): ?><div class="inline-hint">That proposal is no longer waiting for coordinator review.</div><?php endif; ?>
                <?php endif; ?>
            <?php elseif ($coordinatorSection === 'documents'): ?>
                <?php require dirname(__DIR__, 2) . '/includes/school_work_document_inbox_view.php'; ?>
            <?php else: ?>
                <div class="teacher-tool-page-heading"><p class="eyebrow">YOUR DECISIONS</p><h1>Review history</h1><p>See what you approved for the school head and what you returned to teachers, including revision notes.</p></div>
                <?php if (!$ready): ?>
                    <section class="dash-panel"><div class="inline-hint"><b>Review workflow is not enabled yet.</b> Apply <code>database/migrate_ilaw_lesson_plans.sql</code>, then <code>database/migrate_lesson_plan_approval_workflow.sql</code>.</div></section>
                <?php else: ?>
                    <section class="dash-panel lesson-workflow-panel coordinator-activity-panel" id="review-activity" aria-labelledby="coordinator-review-activity-title">
                        <div class="panel-heading"><div><p class="eyebrow">YOUR DECISIONS</p><h2 id="coordinator-review-activity-title">Recent review history</h2><p>See what you approved for the school head and what you returned to teachers, including revision notes.</p></div><span class="panel-count"><?= count($reviewActivity) ?> recent</span></div>
                        <?php if (!$reviewActivity): ?><div class="empty-state"><span class="empty-state-icon">&#9783;</span><b>No review decisions yet</b><p>Approvals and returned plans will appear here after you review your first submission.</p></div>
                        <?php else: ?><div class="table-wrap"><table class="coordinator-review-history-table"><thead><tr><th>Decision</th><th>Lesson plan</th><th>Teacher</th><th>Reviewed</th><th>Review note</th></tr></thead><tbody><?php foreach ($reviewActivity as $activity): $wasReturned = $activity['action'] === 'returned_by_coordinator'; ?><tr><td><span class="coordinator-activity-badge<?= $wasReturned ? ' is-returned' : ' is-approved' ?>"><?= $wasReturned ? 'Returned to teacher' : 'Approved for school head' ?></span></td><td><b><?= e($activity['title']) ?></b><small class="table-subtitle"><?= e($activity['subject']) ?> &middot; <?= e($activity['grade_level']) ?></small></td><td><?= e($activity['teacher_name']) ?></td><td><?= e(date('M j, Y g:i A', strtotime($activity['created_at']))) ?></td><td class="coordinator-review-note"><?= trim((string)($activity['comment'] ?? '')) !== '' ? nl2br(e((string)$activity['comment'])) : '<span>No note added.</span>' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div></main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
