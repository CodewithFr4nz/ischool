<?php
/** Shared role-aware dashboard. Role folders keep their existing index.php routes. */
declare(strict_types=1);
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/_nav.php';
require_once __DIR__ . '/_avatar.php';
require_once __DIR__ . '/_school_scope.php';

function render_dashboard(string $roleKey): void {
    $me = require_role($roleKey);
    $role = configured_roles()[$roleKey] ?? ROLES[$roleKey];
    $slot = current_slot();
    $uid = (int)$me['id'];

    $avatarAction = (string)($_POST['role_avatar_action'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($avatarAction, ['upload', 'remove'], true)) {
        if (!check_csrf()) {
            $avatarFlash = ['type' => 'error', 'message' => 'Your session expired. Please try again.'];
        } else {
            try {
                if ($avatarAction === 'upload') {
                    $message = role_avatar_save($me, $_FILES['profile_photo'] ?? []);
                    if ($message === '') {
                        audit($uid, 'avatar_updated', 'Role account updated profile photo');
                        $avatarFlash = ['type' => 'success', 'message' => 'Profile photo updated.'];
                    } else {
                        $avatarFlash = ['type' => 'error', 'message' => $message];
                    }
                } elseif (role_avatar_remove($me)) {
                    audit($uid, 'avatar_removed', 'Role account removed profile photo');
                    $avatarFlash = ['type' => 'success', 'message' => 'Profile photo removed.'];
                } else {
                    $avatarFlash = ['type' => 'error', 'message' => 'Could not remove the profile photo.'];
                }
            } catch (Throwable $ex) {
                error_log('CDAVS role profile photo: ' . $ex->getMessage());
                $avatarFlash = ['type' => 'error', 'message' => 'Could not update the profile photo. Please try again.'];
            }
        }
        $_SESSION['role_avatar_flash'][$slot] = $avatarFlash;
        redirect(dashboard_url($roleKey, $slot) . '#profilePicture');
    }

    $avatarFlash = $_SESSION['role_avatar_flash'][$slot] ?? null;
    unset($_SESSION['role_avatar_flash'][$slot]);
    $avatarUrl = role_avatar_url($me);
    $manage = manageable_roles($roleKey);
    $canCreate = user_can($uid, 'submission.create');
    $canReview = user_can($uid, 'submission.review');
    $canValidateReports = user_can($uid, 'report.validate');
    $canNotify = user_can($uid, 'notification.view');
    $canApply = role_can_use_application_workspace($roleKey) && (user_can($uid, 'application.create') || user_can($uid, 'application.view_own'));
    $canAnonymous = user_can($uid, 'application.view_anonymous') || user_can($uid, 'application.rate_anonymous');
    $canDecide = user_can($uid, 'application.final_decision');

    $profile = ['school_id' => null, 'district' => null, 'office' => (string)$me['office'], 'employee_id' => ''];
    try {
        $st = db()->prepare('SELECT school_id,district,office,employee_id FROM users WHERE user_id=? AND deleted_at IS NULL');
        $st->execute([$uid]);
        $profile = array_merge($profile, $st->fetch() ?: []);
    } catch (Throwable $ex) { error_log('CDAVS role dashboard profile: ' . $ex->getMessage()); }

    $school = null;
    $schoolId = (int)($profile['school_id'] ?? 0);
    if (in_array($roleKey, ['teacher', 'school_personnel', 'school_head'], true)) {
        try {
            $school = school_scope_resolve(db(), $profile);
            if ($school) $schoolId = (int)$school['school_id'];
            else $schoolId = 0;
        } catch (Throwable $ex) { error_log('CDAVS role dashboard school: ' . $ex->getMessage()); }
    }
    $district = trim((string)($profile['district'] ?? ''));
    if ($district === '' && $roleKey === 'psds') $district = trim((string)$profile['office']);
    $workOffice = trim((string)($profile['office'] ?? ''));

    $count = static function (string $sql, array $args = []): int {
        try { $st = db()->prepare($sql); $st->execute($args); return (int)$st->fetchColumn(); }
        catch (Throwable $ex) { error_log('CDAVS role dashboard metric: ' . $ex->getMessage()); return 0; }
    };

    $ownRows = [];
    $ownApplications = [];
    $ownByStatus = [];
    if ($canCreate) {
        try {
            $st = db()->prepare('SELECT status,COUNT(*) AS total FROM submissions WHERE submitted_by=? GROUP BY status');
            $st->execute([$uid]);
            foreach ($st->fetchAll() as $row) $ownByStatus[(string)$row['status']] = (int)$row['total'];
            $st = db()->prepare('SELECT submission_id,reference_no,title,submission_type,period,status,remarks,created_at FROM submissions WHERE submitted_by=? ORDER BY created_at DESC LIMIT 6');
            $st->execute([$uid]);
            $ownRows = $st->fetchAll();
        } catch (Throwable $ex) { error_log('CDAVS role dashboard submissions: ' . $ex->getMessage()); }
    }
    if ($canApply) {
        try {
            $st = db()->prepare('SELECT a.applicant_code,a.status,a.eligibility_status,a.final_decision,a.submitted_at,v.reference_no,v.position_title,v.vacancy_type FROM applications a JOIN vacancies v ON v.vacancy_id=a.vacancy_id WHERE a.applicant_user_id=? ORDER BY a.submitted_at DESC');
            $st->execute([$uid]);
            $ownApplications = $st->fetchAll();
        } catch (Throwable $ex) { error_log('CDAVS role dashboard applications: ' . $ex->getMessage()); }
    }
    $ownActivityRows = [];
    foreach ($ownRows as $item) {
        $submissionType = (string)$item['submission_type'];
        $ownActivityRows[] = [
            'activity_kind' => 'report',
            'activity_label' => match ($submissionType) {
                'monthly_report' => 'Monthly report',
                'school_data' => 'School report',
                'personnel_update' => 'Personnel update',
                'supporting_document' => 'Supporting document',
                default => ucwords(str_replace('_', ' ', $submissionType)),
            },
            'reference_no' => (string)$item['reference_no'],
            'title' => (string)$item['title'],
            'status' => (string)$item['status'],
            'created_at' => (string)$item['created_at'],
            'note' => (string)($item['remarks'] ?? ''),
        ];
    }
    foreach ($ownApplications as $item) {
        $vacancyType = (string)$item['vacancy_type'];
        $ownActivityRows[] = [
            'activity_kind' => 'application',
            'activity_label' => ($vacancyType === 'promotion' ? 'Promotion' : 'Recruitment') . ' application',
            'reference_no' => (string)$item['applicant_code'],
            'title' => (string)$item['position_title'],
            'status' => (string)$item['status'],
            'created_at' => (string)$item['submitted_at'],
            'note' => 'Vacancy ' . (string)$item['reference_no'] . ' · Eligibility: ' . ucwords(str_replace('_', ' ', (string)$item['eligibility_status'])) . (!empty($item['final_decision']) ? ' · Decision: ' . ucwords(str_replace('_', ' ', (string)$item['final_decision'])) : ''),
        ];
    }
    usort($ownActivityRows, static fn(array $a, array $b): int => strtotime($b['created_at']) <=> strtotime($a['created_at']));
    $ownActivityRows = array_slice($ownActivityRows, 0, 6);
    $ownTotal = array_sum($ownByStatus);
    $unreadCount = $canNotify ? $count('SELECT COUNT(*) FROM notifications WHERE user_id=? AND read_at IS NULL', [$uid]) : 0;
    $notices = [];
    try { if ($canNotify) {
        $st = db()->prepare('SELECT notification_id,notification_type,message,target_url,created_at FROM notifications WHERE user_id=? AND read_at IS NULL ORDER BY created_at DESC LIMIT 4');
        $st->execute([$uid]);
        $notices = $st->fetchAll();
    }} catch (Throwable $ex) { error_log('CDAVS role dashboard notifications: ' . $ex->getMessage()); }

    $queue = [];
    $queueCount = 0;
    if ($canReview) {
        $scope = '1=1';
        $scopeArgs = [];
        if ($roleKey === 'school_head') {
            $scope = $schoolId ? '(s.school_id=? OR s.assigned_to=?)' : 's.assigned_to=?';
            $scopeArgs = $schoolId ? [$schoolId,$uid] : [$uid];
        } elseif ($roleKey === 'psds') {
            $scope = $district !== '' ? 'COALESCE(sc.district,s.report_scope_district)=?' : 's.assigned_to=?';
            $scopeArgs[] = $district !== '' ? $district : $uid;
        } elseif ($roleKey !== 'division_personnel') {
            $scope = 's.assigned_to=?';
            $scopeArgs[] = $uid;
        }
        $base = "s.status IN ('submitted','under_review') AND s.submitted_by<>? AND (s.assigned_to IS NULL OR s.assigned_to=?) AND (s.submission_type<>'monthly_report' OR ?=1) AND $scope";
        $queueCount = $count("SELECT COUNT(*) FROM submissions s LEFT JOIN schools sc ON sc.school_id=s.school_id WHERE $base", [$uid, $uid, $canValidateReports ? 1 : 0, ...$scopeArgs]);
        try {
            $st = db()->prepare("SELECT s.submission_id,s.reference_no,s.title,s.submission_type,s.period,s.status,s.created_at,sc.school_name FROM submissions s LEFT JOIN schools sc ON sc.school_id=s.school_id WHERE $base ORDER BY s.created_at ASC LIMIT 6");
            $st->execute([$uid, $uid, $canValidateReports ? 1 : 0, ...$scopeArgs]);
            $queue = $st->fetchAll();
        } catch (Throwable $ex) { error_log('CDAVS role dashboard review queue: ' . $ex->getMessage()); }
    }

    $schoolCount = 0;
    $personnelCount = 0;
    $monthlyReportsThisMonth = 0;
    if (in_array($roleKey, ['teacher','school_personnel','school_head'], true) && $schoolId) {
        $schoolCount = 1;
        if ($roleKey === 'teacher') {
            $personnelCount = $count('SELECT COUNT(*) FROM personnel WHERE employee_id=? AND record_status<>\'archived\'', [(string)$profile['employee_id']]);
        } elseif ($roleKey === 'school_head' && user_can($uid,'personnel.view_school')) {
            $personnelCount = $count('SELECT COUNT(*) FROM personnel WHERE school_id=? AND record_status<>\'archived\'', [$schoolId]);
        }
    } elseif ($roleKey === 'psds' && $district !== '') {
        $schoolCount = $count('SELECT COUNT(*) FROM schools WHERE district=? AND status=\'active\'', [$district]);
        $personnelCount = $count('SELECT COUNT(*) FROM personnel p JOIN schools sc ON sc.school_id=p.school_id WHERE sc.district=? AND p.record_status<>\'archived\'', [$district]);
    } elseif ($roleKey === 'division_personnel') {
        $schoolCount = $count('SELECT COUNT(*) FROM schools WHERE status=\'active\'');
        $personnelCount = $count('SELECT COUNT(*) FROM personnel WHERE record_status<>\'archived\'');
    }
    if (in_array($roleKey, ['school_head','psds','division_personnel'], true)) {
        $monthlyReportsThisMonth = $count("SELECT COUNT(*) FROM submissions WHERE submitted_by=? AND submission_type='monthly_report' AND period=?", [$uid, date('Y-m')]);
    }

    $openVacancies = 0;
    $decisionQueue = 0;
    if ($canAnonymous || $canDecide || $canApply) {
        $openVacancies = $count("SELECT COUNT(*) FROM vacancies WHERE status='open' AND opening_date<=CURDATE() AND closing_date>=CURDATE()");
    }
    if ($canDecide) {
        $decisionQueue = $count("SELECT COUNT(*) FROM applications a JOIN application_review_assignments ra ON ra.vacancy_id=a.vacancy_id AND ra.reviewer_id=? AND ra.status='active' WHERE a.final_decision IS NULL AND a.status NOT IN ('withdrawn','appointed','disqualified')", [$uid]);
    }
    $pendingAccounts = [];
    $pendingAccountCount = 0;
    if ($manage) {
        try {
            $labels = array_map(fn($k) => ROLES[$k]['label'], $manage);
            $in = implode(',', array_fill(0, count($labels), '?'));
            $pendingAccountCount = $count("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.account_status IN ('pending','locked') AND u.deleted_at IS NULL AND r.role_name IN ($in)", $labels);
            $st = db()->prepare("SELECT u.user_id,u.full_name,u.username,u.email,u.email_ciphertext,u.email_nonce,u.email_tag,u.employee_id,u.office,u.account_status,r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.account_status IN ('pending','locked') AND u.deleted_at IS NULL AND r.role_name IN ($in) ORDER BY u.created_at LIMIT 8");
            $st->execute($labels);
            $pendingAccounts = $st->fetchAll();
            foreach ($pendingAccounts as &$account) { $account['email'] = account_email($account); unset($account['email_ciphertext'],$account['email_nonce'],$account['email_tag']); }
            unset($account);
        } catch (Throwable $ex) { error_log('CDAVS account queue: ' . $ex->getMessage()); }
    }

    $workflowUrl = url('Dashboards/workflow.php?s=' . rawurlencode($slot));
    $activityUrl = url('Dashboards/activity.php?s=' . rawurlencode($slot));
    $tasksUrl = url('Dashboards/tasks.php?s=' . rawurlencode($slot));
    $recruitmentUrl = url('Applications/index.php?s=' . rawurlencode($slot));
    $reportsUrl = url('Dashboards/reports.php?s=' . rawurlencode($slot));
    $actions = [];
    if ($canCreate) $actions[] = ['title'=>'Create a report','body'=>'Choose the report category available to your role, submit it for review, and follow its status.','url'=>$reportsUrl.'#report-submission','label'=>'Open Reports','icon'=>'file','tone'=>'blue'];
    if ($canReview) $actions[] = ['title'=>'Review submissions','body'=>'Work through records assigned to your school, district, or division.','url'=>url('Dashboards/workflow.php?s='.rawurlencode($slot).'#reviewQueue'),'label'=>'Open review queue','icon'=>'clipboard','tone'=>'purple'];
    if ($canApply && !in_array($roleKey, ['division_personnel', 'authorized_official'], true)) $actions[] = ['title'=>'Recruitment','body'=>'Browse open positions, apply, and track your application.','url'=>$recruitmentUrl,'label'=>'Open Recruitment','icon'=>'users','tone'=>'red'];
    if ($canAnonymous) $actions[] = ['title'=>'Anonymous evaluation','body'=>'Review applicants by unique code using the configured criteria.','url'=>url('Dashboards/evaluations.php?s='.rawurlencode($slot)),'label'=>'Open evaluation','icon'=>'shield','tone'=>'purple'];
    if (in_array($roleKey, ['division_personnel','authorized_official','psds','school_head','teacher','school_personnel'], true)) {
        $startsTask = in_array($roleKey, ['division_personnel','authorized_official'], true);
        $taskBody = $startsTask ? 'Send a data request to a district supervisor and track it through schools and classrooms.' : ($roleKey === 'school_personnel' ? 'Review and complete tasks assigned by Teachers.' : 'Review assigned requests, forward work to the next role, and return your results.');
        $actions[] = ['title'=>$startsTask?'Assign a data request':'Task assignments','body'=>$taskBody,'url'=>$tasksUrl,'label'=>$startsTask?'Create a task':'Open task queue','icon'=>'clipboard','tone'=>'purple'];
    }
    if (user_can($uid, 'report.view_division')) $actions[] = ['title'=>'Division reports','body'=>'Review read-only summaries for reporting progress and recruitment outcomes.','url'=>url('Dashboards/reports.php?s='.rawurlencode($slot)),'label'=>'Open reports','icon'=>'chart','tone'=>'blue'];
    if ($manage) $actions[] = ['title'=>'Account requests','body'=>'Review pending accounts and unlock eligible users.','url'=>'#accountRequests','label'=>'Review accounts','icon'=>'users','tone'=>'amber'];
    if (!$actions) $actions[] = ['title'=>'Your role workspace','body'=>'Your access is limited to the records and decisions assigned to this role.','url'=>'#roleActivity','label'=>'View workspace','icon'=>'grid','tone'=>'blue'];

    $roleIntro = [
        'teacher' => 'Create school-data reports, apply for teaching or promotion opportunities, and coordinate classroom requests with School Personnel.',
        'school_personnel' => 'Create school-data reports, apply for non-teaching or promotion opportunities, and complete school tasks assigned by Teachers.',
        'school_head' => 'Review incoming data requests, assign classroom collection to teachers, and return consolidated school results.',
        'psds' => 'Review division requests, assign them to School Heads in your district, and return consolidated district results.',
        'division_personnel' => 'Create data requests, monitor district and school responses, manage division reporting, and review assigned applications.',
        'authorized_official' => 'Create authorized data requests, review returned district results, and complete assigned recruitment decisions.',
        'applicant' => 'Apply for open recruitment and promotion positions, submit supporting documents, and track your application progress.',
    ][$roleKey] ?? $role['desc'];

    $metrics = [];
    if ($roleKey === 'teacher') {
        $metrics = [['My central record',$personnelCount,'Employee record matched to your DepEd ID'],['My submissions',$ownTotal,'Updates in the validation workflow'],['Unread notices',$unreadCount,'Status updates and reminders']];
    } elseif ($roleKey === 'school_personnel') {
        $metrics = [['Work location',$workOffice !== '' ? 'On file' : 'Missing',$workOffice !== '' ? $workOffice : 'Recorded on your account at signup'],['My submissions',$ownTotal,'Updates sent for review'],['Unread notices',$unreadCount,'Status updates and reminders']];
    } elseif ($roleKey === 'school_head') {
        $metrics = [['School personnel',$personnelCount,'Records in the school matched to your work location'],['Pending review',$queueCount,'Submissions available in your school or office scope'],['Monthly reports submitted',$monthlyReportsThisMonth,'Reports you sent this month'],['Unread notices',$unreadCount,'Review and validation updates']];
    } elseif ($roleKey === 'psds') {
        $metrics = [['District schools',$schoolCount,'Active schools matching your profile district'],['District personnel',$personnelCount,'Non-archived school records'],['Pending review',$queueCount,'Submissions available in your district scope'],['Monthly reports submitted',$monthlyReportsThisMonth,'Reports you sent this month']];
    } elseif ($roleKey === 'division_personnel') {
        $metrics = [['Active schools',$schoolCount,'Division-wide school records'],['Personnel records',$personnelCount,'Non-archived central records'],['Pending review',$queueCount,'Division submissions awaiting action'],['Monthly reports submitted',$monthlyReportsThisMonth,'Reports you sent this month']];
    } elseif ($roleKey === 'authorized_official') {
        $metrics = [['Open opportunities',$openVacancies,'Recruitment or promotion opportunities'],['Awaiting human decision',$decisionQueue,'Applications requiring authorized action'],['Unread notices',$unreadCount,'Decision and assignment updates']];
    }

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/favicon.svg?v=1')) ?>">
  <title><?= e($role['label']) ?> Dashboard | DepEd Southern Leyte</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Allura&family=Cinzel:wght@500;600;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(url('style.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('Dashboards/portal.css?v=10')) ?>">
</head>
<body class="role-dashboard role-home-dashboard role-<?= e($roleKey) ?>">
<?php render_dashboard_nav($me, $slot, 'dashboard'); ?>
<?php render_division_banner(); ?>

<main class="dash portal-shell">
  <section class="portal-hero" data-mascot-tour="welcome">
    <div class="portal-hero-copy">
      <span class="portal-eyebrow">ROLE WORKSPACE <span aria-hidden="true">/</span> SOUTHERN LEYTE</span>
      <h1>Welcome, <?= e((string)$me['name']) ?></h1>
      <p><?= e($roleIntro) ?></p>
      <div class="portal-hero-actions">
        <?php if ($canCreate): ?><a class="btn btn-primary" href="<?= e($reportsUrl . '#report-submission') ?>"><?= portal_icon('file') ?><span>Create a report</span><?= portal_icon('arrow') ?></a><?php endif; ?>
        <?php if ($canReview): ?><a class="btn btn-light" href="<?= e($workflowUrl) ?>#reviewQueue"><span>Review queue</span><span class="portal-action-count"><?= $queueCount ?></span><?= portal_icon('arrow') ?></a><?php endif; ?>
        <?php if ($canAnonymous): ?><a class="btn btn-primary" href="<?= e(url('Dashboards/evaluations.php?s='.rawurlencode($slot))) ?>"><?= portal_icon('clipboard') ?><span>Anonymous evaluations</span><?= portal_icon('arrow') ?></a><?php endif; ?>
      </div>
    </div>
    <aside class="portal-profile" id="profilePicture">
      <form class="portal-avatar-form" method="post" action="<?= e(dashboard_url($roleKey, $slot)) ?>#profilePicture" enctype="multipart/form-data" id="role-avatar-form">
        <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
        <?= slot_field() ?>
        <input type="hidden" name="role_avatar_action" value="upload">
        <label class="portal-avatar-control" for="role-profile-photo" title="Upload a profile photo">
          <?php if ($avatarUrl): ?><img class="portal-avatar-image" src="<?= e($avatarUrl) ?>" alt="Your profile photo">
          <?php else: ?><span class="portal-avatar portal-avatar-initials" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string)$me['name'],0,1))) ?></span><?php endif; ?>
          <span class="portal-avatar-camera" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 8.5h3l1.4-2h7.2l1.4 2h3v10H4v-10Z"/><circle cx="12" cy="13.5" r="3.4"/></svg></span>
          <input id="role-profile-photo" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp" aria-label="Upload a profile photo">
        </label>
      </form>
      <div class="portal-profile-details">
        <span class="portal-profile-label">SIGNED IN AS</span>
        <strong><?= e($role['label']) ?></strong>
        <span class="portal-profile-office"><?= portal_icon('pin') ?><?= e((string)$profile['office']) ?></span>
        <small class="portal-avatar-hint">Click the camera to upload JPG, PNG, or WebP · 3 MB max</small>
        <?php if ($avatarFlash): ?><span class="portal-avatar-message portal-avatar-message-<?= e((string)$avatarFlash['type']) ?>" role="status"><?= e((string)$avatarFlash['message']) ?></span><?php endif; ?>
        <?php if ($avatarUrl): ?>
          <form method="post" action="<?= e(dashboard_url($roleKey, $slot)) ?>#profilePicture" onsubmit="return confirm('Remove your profile photo?')">
            <input type="hidden" name="csrf" value="<?= e(csrf()) ?>">
            <?= slot_field() ?>
            <input type="hidden" name="role_avatar_action" value="remove">
            <button class="portal-avatar-remove" type="submit">Remove photo</button>
          </form>
        <?php endif; ?>
      </div>
    </aside>
  </section>

  <?php if (in_array($roleKey,['teacher','school_personnel','school_head'],true) && trim((string)$profile['office']) === ''): ?>
    <div class="portal-alert" role="status"><strong>School or office missing from your profile.</strong> Contact the Division Office to update the work location recorded on your account before submitting school reports.</div>
  <?php elseif ($roleKey==='psds' && $schoolCount===0): ?>
    <div class="portal-alert" role="status"><strong>District not found in the school directory.</strong> The district or office recorded on your account does not match an active district in the school directory. Ask the Division Office to check the work location recorded in your profile.</div>
  <?php endif; ?>

  <section class="portal-metrics portal-metrics-count-<?= count($metrics) ?>" aria-label="Role dashboard summary" data-mascot-tour="summary">
    <?php foreach ($metrics as $metricIndex => [$label,$value,$caption]):
      $labelKey = strtolower($label);
      $metricIcon = 'file';
      $metricTone = $metricIndex % 2 ? 'green' : 'blue';
      if (strpos($labelKey,'notice') !== false) { $metricIcon = 'bell'; $metricTone = 'red'; }
      elseif (strpos($labelKey,'report') !== false) { $metricIcon = 'chart'; $metricTone = 'green'; }
      elseif (strpos($labelKey,'opportunit') !== false) { $metricIcon = 'briefcase'; $metricTone = 'blue'; }
      elseif (strpos($labelKey,'review') !== false || strpos($labelKey,'rating') !== false || strpos($labelKey,'decision') !== false) { $metricIcon = 'clipboard'; $metricTone = 'amber'; }
      elseif (strpos($labelKey,'personnel') !== false || strpos($labelKey,'account') !== false) { $metricIcon = 'users'; $metricTone = strpos($labelKey,'account') !== false ? 'amber' : 'blue'; }
      elseif (strpos($labelKey,'school') !== false) { $metricIcon = 'school'; $metricTone = 'blue'; }
      elseif (strpos($labelKey,'revision') !== false) { $metricIcon = 'refresh'; $metricTone = 'red'; }
    ?>
      <article class="portal-metric tone-<?= e($metricTone) ?>"><span class="portal-metric-icon"><?= portal_icon($metricIcon) ?></span><div class="portal-metric-copy"><span><?= e($label) ?></span><strong><?= is_numeric($value) ? (int)$value : e((string)$value) ?></strong><small><?= e($caption) ?></small></div><span class="portal-metric-arrow" aria-hidden="true"><?= portal_icon('arrow') ?></span></article>
    <?php endforeach; ?>
  </section>

  <section class="portal-section" data-mascot-tour="quick-access">
    <div class="portal-section-heading"><div><span class="portal-eyebrow">QUICK ACCESS</span><h2>What would you like to do?</h2></div></div>
    <div class="portal-actions">
      <?php foreach ($actions as $action): ?>
        <a class="portal-action" href="<?= e($action['url']) ?>"><span class="portal-action-icon tone-<?= e($action['tone']) ?>"><?= portal_icon($action['icon']) ?></span><span class="portal-action-copy"><strong><?= e($action['title']) ?></strong><span><?= e($action['body']) ?></span><em><?= e($action['label']) ?> <?= portal_icon('arrow') ?></em></span><span class="portal-action-arrow" aria-hidden="true"><?= portal_icon('arrow') ?></span></a>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="portal-columns" id="roleActivity" data-mascot-tour="work">
    <section class="portal-card">
      <?php $showOwnActivity = !$canReview && ($canCreate || $canApply); ?>
      <div class="portal-card-heading"><div><span class="portal-eyebrow"><?= $canReview ? 'SUPERVISORY WORK' : 'YOUR WORK' ?></span><h2><?= $canReview ? 'Items awaiting attention' : ($showOwnActivity ? ($canApply && !$canCreate ? 'Your applications' : ($canCreate && $canApply ? 'Your recent activity' : 'Your recent submissions')) : 'Your assigned work') ?></h2></div>
        <?php if ($canReview || $showOwnActivity): ?><a class="portal-text-link" href="<?= e($canReview ? $workflowUrl : $activityUrl) ?>"><?= $canReview ? 'Open queue' : 'View all' ?> <span aria-hidden="true">→</span></a><?php endif; ?>
      </div>
      <?php $activityRows = $canReview ? $queue : $ownActivityRows; ?>
      <?php if ($activityRows && $canReview): ?>
        <div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>Reference</th><th>Submission</th><th>School</th><th>Status</th><th>Submitted</th></tr></thead><tbody>
          <?php foreach ($activityRows as $item): ?>
            <tr><td><strong><?= e((string)$item['reference_no']) ?></strong></td><td><?= e((string)$item['title']) ?><small><?= e(str_replace('_',' ',(string)$item['submission_type'])) ?><?= !empty($item['period']) ? ' · '.e((string)$item['period']) : '' ?></small></td><td><?= e((string)($item['school_name'] ?? $profile['office'])) ?></td><td><span class="portal-status portal-status-<?= e((string)$item['status']) ?>"><?= e(ucwords(str_replace('_',' ',(string)$item['status']))) ?></span><?php if (!$canReview && !empty($item['remarks'])): ?><small><?= e((string)$item['remarks']) ?></small><?php endif; ?></td><td><?= e(date('M j, Y',strtotime((string)$item['created_at']))) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php elseif ($activityRows && $showOwnActivity): ?>
        <div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>Reference</th><th><?= $canApply && !$canCreate ? 'Opportunity' : 'Activity' ?></th><th>Status</th><th>Date</th></tr></thead><tbody>
          <?php foreach ($activityRows as $item): ?>
            <tr><td><strong><?= e((string)$item['reference_no']) ?></strong></td><td><?= e((string)$item['title']) ?><small><?= e((string)$item['activity_label']) ?></small></td><td><span class="portal-status portal-status-<?= e((string)$item['status']) ?>"><?= e(ucwords(str_replace('_',' ',(string)$item['status']))) ?></span></td><td><?= e(date('M j, Y',strtotime((string)$item['created_at']))) ?></td></tr>
          <?php endforeach; ?>
        </tbody></table></div>
      <?php else: ?>
        <div class="portal-empty"><span aria-hidden="true"><?= portal_icon($canApply ? 'briefcase' : 'inbox') ?></span><strong><?= $canReview ? 'Your review queue is clear' : ($showOwnActivity ? 'No activity yet' : 'No assigned work yet') ?></strong><p><?= $canReview ? 'New items in your assigned scope will appear here.' : ($showOwnActivity ? ($canApply && !$canCreate ? 'Your recruitment and promotion applications will appear here after you apply.' : ($canCreate && $canApply ? 'Your applications and report submissions will appear here.' : 'Your sent reports and updates will appear here.')) : 'New work assigned to your account will appear here.') ?></p><?php if ($canApply && !$canReview): ?><a class="portal-text-link" href="<?= e($recruitmentUrl) ?>">Open Recruitment <span aria-hidden="true">→</span></a><?php endif; ?></div>
      <?php endif; ?>
    </section>

    <aside class="portal-side">
      <?php if ($canNotify): ?>
      <section class="portal-card portal-notices">
        <div class="portal-card-heading"><div><span class="portal-eyebrow">UPDATES</span><h2>Recent notices</h2></div><span class="portal-count-badge"><?= $unreadCount ?></span></div>
        <?php if ($notices): ?><div class="portal-notice-list">
          <?php foreach ($notices as $notice): ?><article class="portal-notice"><span class="portal-notice-dot" aria-hidden="true"></span><div><strong><?= e(ucwords(str_replace('_',' ',(string)$notice['notification_type']))) ?></strong><p><?= e((string)$notice['message']) ?></p><small><?= e(date('M j, g:i a',strtotime((string)$notice['created_at']))) ?></small></div></article><?php endforeach; ?>
        </div><a class="portal-text-link portal-notice-link" href="<?= e($workflowUrl) ?>#notifications">Open notifications <span aria-hidden="true">→</span></a>
        <?php else: ?><div class="portal-empty portal-empty-small"><span class="portal-empty-icon"><?= portal_icon('bell') ?></span><div><strong>You’re all caught up</strong><p>New reminders and validation updates will appear here.</p></div></div><?php endif; ?>
      </section>
      <?php endif; ?>

      <?php if ($roleKey==='authorized_official'): ?>
      <section class="portal-card portal-deadlines"><span class="portal-eyebrow">FAIR REVIEW</span><h2>Identity stays protected</h2><p>Applicants are shown by unique code during initial review. All scoring and human decisions remain recorded for audit.</p><?php if ($canAnonymous): ?><a class="portal-text-link" href="<?= e(url('Dashboards/evaluations.php?s='.rawurlencode($slot))) ?>">Open anonymized work <span aria-hidden="true">→</span></a><?php endif; ?></section>
      <?php endif; ?>
    </aside>
  </div>

  <section class="portal-section portal-task-section" data-mascot-tour="responsibilities">
    <div class="portal-section-heading"><div><span class="portal-eyebrow">RESPONSIBILITIES</span><h2>Your role at a glance</h2></div></div>
    <div class="portal-task-list"><?php foreach ($role['tasks'] as $i => $task): ?><article><span><?= str_pad((string)($i+1),2,'0',STR_PAD_LEFT) ?></span><p><?= e($task) ?></p></article><?php endforeach; ?></div>
  </section>

  <?php if ($manage): ?>
  <section class="portal-card portal-account-queue" id="accountRequests">
    <div class="portal-card-heading"><div><span class="portal-eyebrow">ACCESS MANAGEMENT</span><h2>Account requests</h2><p>Only the account roles assigned to your approval authority are listed here.</p></div><span class="portal-count-badge"><?= count($pendingAccounts) ?></span></div>
    <?php if (!$pendingAccounts): ?><div class="portal-empty portal-empty-small"><strong>No accounts need action</strong><p>Pending approvals and locked accounts in your scope will appear here.</p></div>
    <?php else: ?><div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>Account</th><th>Employee / applicant ID</th><th>School / office</th><th>Requested role</th><th>Status</th><th>Action</th></tr></thead><tbody>
      <?php foreach ($pendingAccounts as $account): ?><tr><td><strong><?= e((string)($account['full_name'] ?: $account['username'])) ?></strong><small><?= e((string)$account['username']) ?> · <?= e((string)$account['email']) ?></small></td><td><?= e((string)$account['employee_id']) ?></td><td><?= e((string)$account['office']) ?></td><td><?= e((string)$account['role_name']) ?></td><td><span class="portal-status portal-status-<?= e((string)$account['account_status']) ?>"><?= e(ucfirst((string)$account['account_status'])) ?></span></td><td><form method="post" action="<?= e(url('Auth/account_actions.php')) ?>" class="portal-account-actions"><input type="hidden" name="csrf" value="<?= csrf() ?>"><?= slot_field() ?><input type="hidden" name="user_id" value="<?= (int)$account['user_id'] ?>"><?php if ($account['account_status']==='pending'): ?><button class="btn btn-primary btn-sm" name="action" value="approve">Approve</button><button class="btn btn-danger btn-sm" name="action" value="reject">Reject</button><?php else: ?><button class="btn btn-primary btn-sm" name="action" value="unlock">Unlock</button><?php endif; ?></form></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif; ?>
  </section>
  <?php endif; ?>
</main>
<footer class="portal-footer">Department of Education · Southern Leyte <span><a href="<?= e(url('privacy.php?return=dashboard&s=' . rawurlencode($slot))) ?>">Privacy notice</a> · Centralized Database and Automated Validation System</span></footer>
<script>
(function () {
  var input = document.getElementById('role-profile-photo');
  if (!input) return;
  input.addEventListener('change', function () {
    var file = input.files && input.files[0];
    if (!file) return;
    if (file.size > 3 * 1024 * 1024) {
      window.alert('Choose a photo smaller than 3 MB.');
      input.value = '';
      return;
    }
    input.form.submit();
  });
})();
</script>
</body>
</html>
<?php
}
