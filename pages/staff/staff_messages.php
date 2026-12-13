<?php
require_once dirname(__DIR__, 2) . '/includes/app.php';
require_once dirname(__DIR__, 2) . '/includes/profile_photo.php';
require_once dirname(__DIR__, 2) . '/includes/staff_messaging.php';
$user = require_login();
$staffRoles = staff_messaging_staff_roles();
$messageRoles = [...$staffRoles, 'learner'];
$currentRole = (string)($user['role'] ?? '');
if (!in_array($currentRole, $messageRoles, true)) redirect('dashboard.php');

$pdo = db();
$accountQuery = $pdo->prepare("SELECT id, full_name, profile_photo, role, status FROM users WHERE id = ? AND role IN ('teacher','subject_coordinator','school_head','learner') LIMIT 1");
$accountQuery->execute([(int)$user['id']]);
$currentAccount = $accountQuery->fetch();
if (!$currentAccount || $currentAccount['status'] !== 'active') {
    logout_current_tab();
    redirect('login.php');
}
$user['full_name'] = (string)$currentAccount['full_name'];
$user['profile_photo'] = $currentAccount['profile_photo'] ?? null;
$user['role'] = (string)$currentAccount['role'];
$currentRole = (string)$currentAccount['role'];
set_current_user($user);
$currentUserId = (int)$user['id'];
$profilePhotoPath = (string)($user['profile_photo'] ?? '');
$profilePhotoPattern = '~\\Auploads/profile_photos/' . $currentUserId . '-[a-z0-9-]+/profile-[a-f0-9]{16}\\.(?:jpg|png|webp)\\z~i';
$profilePhotoFile = dirname(__DIR__, 2) . '/' . $profilePhotoPath;
$hasProfilePhoto = preg_match($profilePhotoPattern, $profilePhotoPath) === 1 && is_file($profilePhotoFile);

$schoolHeadDashboardShell = $currentRole === 'school_head';
$subjectCoordinatorDashboardShell = $currentRole === 'subject_coordinator';
$role = $currentRole;
$pageTitle = 'Messages';
$notice = flash('staff_message_notice');
$error = '';
$postedBody = (string)($_POST['body'] ?? '');
$postedRecipientId = (int)($_POST['recipient_user_id'] ?? 0);
$staffMessagingReady = staff_messaging_schema_ready($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if ((string)($_POST['action'] ?? '') === 'upload_profile_photo') {
            flash('staff_message_notice', save_profile_photo($pdo, $user));
            redirect('staff_messages.php');
        }
        if (!$staffMessagingReady) throw new DomainException('Apply database/migrate_staff_messaging.sql to enable staff messaging.');
        $action = (string)($_POST['action'] ?? '');
        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '' || mb_strlen($body, 'UTF-8') > 5000) throw new DomainException('Enter a message of up to 5,000 characters.');

        if ($action === 'send_new') {
            $recipientId = (int)($_POST['recipient_user_id'] ?? 0);
            if ($recipientId < 1 || $recipientId === $currentUserId) throw new DomainException('Choose someone else to message.');
            if (!staff_messaging_contact_allowed($pdo, $currentUserId, $currentRole, $recipientId)) throw new DomainException('That person is not available for messages from your account. Choose a staff member or an enrolled learner.');

            $userOneId = min($currentUserId, $recipientId);
            $userTwoId = max($currentUserId, $recipientId);
            $pdo->beginTransaction();
            $threadInsert = $pdo->prepare('INSERT INTO staff_message_threads (user_one_id, user_two_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), updated_at = CURRENT_TIMESTAMP');
            $threadInsert->execute([$userOneId, $userTwoId]);
            $threadId = (int)$pdo->lastInsertId();
            if ($threadId < 1) {
                $threadQuery = $pdo->prepare('SELECT id FROM staff_message_threads WHERE user_one_id = ? AND user_two_id = ? LIMIT 1');
                $threadQuery->execute([$userOneId, $userTwoId]);
                $threadId = (int)$threadQuery->fetchColumn();
            }
            if ($threadId < 1) throw new RuntimeException('The conversation could not be opened.');
            $messageInsert = $pdo->prepare('INSERT INTO staff_messages (thread_id, sender_user_id, body) VALUES (?, ?, ?)');
            $messageInsert->execute([$threadId, $currentUserId, $body]);
            $pdo->prepare('UPDATE staff_message_threads SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$threadId]);
            $pdo->commit();
            flash('staff_message_notice', 'Message sent.');
            redirect('staff_messages.php?thread_id=' . $threadId . '#conversation');
        }

        if ($action === 'send_reply') {
            $threadId = (int)($_POST['thread_id'] ?? 0);
            $threadContact = staff_messaging_thread_contact($pdo, $threadId, $currentUserId);
            if (!$threadContact || !staff_messaging_contact_allowed($pdo, $currentUserId, $currentRole, (int)$threadContact['contact_id'])) throw new DomainException('That conversation is not available to your account.');
            $pdo->beginTransaction();
            $messageInsert = $pdo->prepare('INSERT INTO staff_messages (thread_id, sender_user_id, body) VALUES (?, ?, ?)');
            $messageInsert->execute([$threadId, $currentUserId, $body]);
            $pdo->prepare('UPDATE staff_message_threads SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')->execute([$threadId]);
            $pdo->commit();
            flash('staff_message_notice', 'Message sent.');
            redirect('staff_messages.php?thread_id=' . $threadId . '#conversation');
        }

        throw new DomainException('Choose a conversation action and try again.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception->getMessage();
    } catch (Throwable) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Your message could not be sent. Refresh the page and try again.';
    }
}

$contacts = [];
$threads = [];
$selectedThread = null;
$messages = [];
if ($staffMessagingReady) {
    $contacts = staff_messaging_allowed_contacts($pdo, $currentUserId, $currentRole);
    $allowedContactIds = array_fill_keys(array_map(static fn(array $contact): int => (int)$contact['id'], $contacts), true);

    $selectedThreadId = max(0, (int)($_GET['thread_id'] ?? 0));
    if ($selectedThreadId > 0) {
        $selectedThread = staff_messaging_thread_contact($pdo, $selectedThreadId, $currentUserId);
        if ($selectedThread && !isset($allowedContactIds[(int)$selectedThread['contact_id']])) $selectedThread = null;
        if ($selectedThread) {
            $pdo->prepare('UPDATE staff_messages SET read_at = CURRENT_TIMESTAMP WHERE thread_id = ? AND sender_user_id <> ? AND read_at IS NULL')->execute([$selectedThreadId, $currentUserId]);
            $messagesQuery = $pdo->prepare('SELECT m.id, m.sender_user_id, m.body, m.created_at, sender.full_name AS sender_name, sender.role AS sender_role FROM staff_messages m JOIN users sender ON sender.id = m.sender_user_id WHERE m.thread_id = ? ORDER BY m.id ASC');
            $messagesQuery->execute([$selectedThreadId]);
            $messages = $messagesQuery->fetchAll();
        } else {
            $error = $error !== '' ? $error : 'That conversation is not available to your account.';
        }
    }

    $threadsQuery = $pdo->prepare("SELECT t.id, u.id AS contact_id, u.full_name AS contact_name, u.role AS contact_role, t.updated_at, (SELECT m.body FROM staff_messages m WHERE m.thread_id = t.id ORDER BY m.id DESC LIMIT 1) AS latest_message, (SELECT COUNT(*) FROM staff_messages m WHERE m.thread_id = t.id AND m.sender_user_id <> ? AND m.read_at IS NULL) AS unread_count FROM staff_message_threads t JOIN users u ON u.id = CASE WHEN t.user_one_id = ? THEN t.user_two_id ELSE t.user_one_id END AND u.status = 'active' WHERE t.user_one_id = ? OR t.user_two_id = ? ORDER BY t.updated_at DESC, t.id DESC");
    $threadsQuery->execute([$currentUserId, $currentUserId, $currentUserId, $currentUserId]);
    $threads = array_values(array_filter($threadsQuery->fetchAll(), static fn(array $thread): bool => isset($allowedContactIds[(int)$thread['contact_id']])));
}

$dashboardUrl = match ($currentRole) {
    'subject_coordinator' => 'subject_coordinator_dashboard.php?section=dashboard',
    default => 'dashboard.php',
};
$contactGroups = [];
foreach ($contacts as $contact) {
    $group = match ($currentRole) {
        'teacher' => $contact['role'] === 'learner' ? 'Students' : 'Staff',
        'learner' => 'Teachers',
        default => 'Staff',
    };
    $contactGroups[$group][] = $contact;
}
$postedContactLabel = '';
foreach ($contacts as $contact) {
    if ((int)$contact['id'] !== $postedRecipientId) continue;
    $postedContactLabel = (string)$contact['full_name'];
    $contactPlacement = trim((string)($contact['grade_level'] ?? '') . ' ' . (string)($contact['section_name'] ?? ''));
    if ($currentRole === 'teacher' && $contact['role'] === 'learner' && $contactPlacement !== '') $postedContactLabel .= ' · ' . $contactPlacement;
    break;
}
$contactSearchPlaceholder = match ($currentRole) {
    'teacher' => 'Search...',
    'learner' => 'Search...',
    default => 'Search...',
};
$latestMessageId = $messages ? max(array_map(static fn(array $message): int => (int)$message['id'], $messages)) : 0;
$messageInitials = initials((string)$user['full_name']);
include dirname(__DIR__, 2) . '/includes/header.php';
?>
<?php if (in_array($currentRole, ['teacher', 'school_head', 'subject_coordinator', 'learner'], true)): ?><section class="division-masthead" aria-label="Schools Division of Southern Leyte"><div class="division-masthead-inner"><span class="division-masthead-seal"><img src="assets/images/southern-leyte-division-seal.jpg" width="1260" height="146" alt="Schools Division of Southern Leyte seal"></span><div class="division-masthead-copy"><p class="division-masthead-kicker">Department of Education</p><h2>Schools Division of Southern Leyte</h2><div class="division-masthead-tagline-row"><p>Abante Southern Leyte!</p><span aria-hidden="true"></span></div></div></div></section><?php endif; ?>
<main class="dashboard-page teacher-portal-page staff-message-page" data-teacher-tool="staff-messages" data-staff-messages-page data-current-user-id="<?= $currentUserId ?>" data-current-thread-id="<?= (int)($selectedThread['id'] ?? 0) ?>" data-after-message-id="<?= $latestMessageId ?>">
    <div class="wrap teacher-dashboard-wrap staff-message-wrap">
      <div class="teacher-workspace<?= $currentRole === 'learner' ? ' learner-workspace' : '' ?> staff-messages-workspace">
        <?php if ($currentRole === 'learner'): include dirname(__DIR__, 2) . '/includes/learner_sidebar.php'; else: include dirname(__DIR__, 2) . '/includes/staff_dashboard_sidebar.php'; endif; ?>
        <div class="teacher-main<?= $currentRole === 'subject_coordinator' ? ' subject-coordinator-main' : ($currentRole === 'learner' ? ' learner-main' : '') ?> staff-message-main">
        <div class="staff-message-heading">
            <p class="eyebrow">PRIVATE MESSAGES</p>
            <h1>Messages</h1>
            <p><?= $currentRole === 'teacher' ? 'Message colleagues or students in your active class rosters.' : ($currentRole === 'learner' ? 'Message your teachers about your classes and learning.' : 'Choose a teacher, subject coordinator, or school head to start a private conversation.') ?></p>
        </div>
        <?php if ($notice): ?><div class="alert alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$staffMessagingReady): ?>
            <section class="dash-panel staff-message-setup"><span class="staff-message-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5h16v11H9l-5 4v-15Z"/><path d="M8 10h8m-8 3h5"/></svg></span><div><h2>Staff messaging setup required</h2><p>Import <code>database/migrate_staff_messaging.sql</code> into <code>ischool_portal</code> to enable private messages between staff accounts.</p></div></section>
        <?php else: ?>
            <div class="staff-message-layout<?= $threads ? ' has-conversations' : ' is-empty' ?><?= ($selectedThread || ($postedRecipientId > 0 && $postedContactLabel !== '')) ? ' has-recipient' : ($contacts ? ' awaiting-recipient' : ' no-contacts') ?>" data-staff-message-layout>
                <section class="dash-panel staff-message-directory" aria-labelledby="staff-conversations-title">
                    <div class="staff-message-section-heading">
                        <div><p class="eyebrow">YOUR INBOX</p><h2 id="staff-conversations-title">Conversations</h2></div>
                        <div class="staff-message-heading-tools">
                            <?php if (!$selectedThread && $contacts): ?>
                                <div class="staff-message-header-picker">
                                    <label for="staff-recipient-search"><?= $currentRole === 'teacher' ? 'Staff or student' : ($currentRole === 'learner' ? 'Teacher' : 'Staff member') ?></label>
                                    <div class="staff-contact-picker" data-staff-contact-picker>
                                        <div class="staff-contact-search-wrap">
                                            <input id="staff-recipient-search" type="search" role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-required="true" aria-expanded="false" aria-controls="staff-recipient-results" aria-describedby="staff-recipient-feedback" autocomplete="off" placeholder="<?= e($contactSearchPlaceholder) ?>" value="<?= e($postedContactLabel) ?>" data-staff-contact-search>
                                            <button class="staff-contact-toggle" type="button" data-staff-contact-toggle aria-label="Show available contacts" aria-controls="staff-recipient-results" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
                                        </div>
                                        <input type="hidden" name="recipient_user_id" form="staff-new-message-form" value="<?= $postedRecipientId > 0 && $postedContactLabel !== '' ? $postedRecipientId : '' ?>" data-staff-recipient-value>
                                        <div class="staff-contact-results" id="staff-recipient-results" role="listbox" aria-label="Available message contacts" data-staff-contact-results hidden>
                                            <?php foreach ($contactGroups as $groupLabel => $groupContacts): ?>
                                                <div class="staff-contact-group" role="group" aria-label="<?= e($groupLabel) ?>"><p role="presentation"><?= e($groupLabel) ?></p>
                                                    <?php foreach ($groupContacts as $contact): $contactPlacement = trim((string)($contact['grade_level'] ?? '') . ' ' . (string)($contact['section_name'] ?? '')); $contactLabel = (string)$contact['full_name']; if ($currentRole === 'teacher' && $contact['role'] === 'learner' && $contactPlacement !== '') $contactLabel .= ' · ' . $contactPlacement; ?>
                                                        <button class="staff-contact-option" type="button" role="option" aria-selected="<?= $postedRecipientId === (int)$contact['id'] ? 'true' : 'false' ?>" data-staff-contact-option data-contact-id="<?= (int)$contact['id'] ?>" data-contact-label="<?= e($contactLabel) ?>" data-contact-search-text="<?= e(mb_strtolower($contactLabel . ' ' . role_label((string)$contact['role']))) ?>"><span class="staff-contact-avatar" aria-hidden="true"><?= e(initials((string)$contact['full_name'])) ?></span><span><b><?= e($contact['full_name']) ?></b><small><?= e(role_label((string)$contact['role'])) ?><?= $contactPlacement !== '' && $contact['role'] === 'learner' ? ' · ' . e($contactPlacement) : '' ?></small></span></button>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endforeach; ?>
                                            <p class="staff-contact-no-results" data-staff-contact-no-results hidden>No names match your search.</p>
                                        </div>
                                        <p class="staff-contact-feedback" id="staff-recipient-feedback" role="status" data-staff-contact-feedback hidden></p>
                                        <p class="staff-contact-selected" data-staff-contact-selected<?= $postedContactLabel === '' ? ' hidden' : '' ?>>Selected: <b><?= e($postedContactLabel) ?></b></p>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <span class="staff-message-count"><?= count($threads) ?></span>
                        </div>
                    </div>
                    <?php if ($threads): ?>
                        <div class="staff-thread-list" data-staff-thread-list>
                            <?php foreach ($threads as $thread): ?>
                                <a data-staff-thread-id="<?= (int)$thread['id'] ?>" class="staff-thread-link<?= $selectedThread && (int)$selectedThread['id'] === (int)$thread['id'] ? ' is-selected' : '' ?>" href="<?= e(tab_url('staff_messages.php?thread_id=' . (int)$thread['id'] . '#conversation')) ?>">
                                    <span class="staff-thread-avatar" aria-hidden="true"><?= e(initials((string)$thread['contact_name'])) ?></span>
                                    <span class="staff-thread-copy"><b><?= e($thread['contact_name']) ?></b><small><?= e(role_label((string)$thread['contact_role'])) ?></small><span><?= e(mb_strimwidth((string)($thread['latest_message'] ?? ''), 0, 72, '…')) ?></span></span>
                                    <?php if ((int)$thread['unread_count'] > 0): ?><span class="staff-thread-unread" aria-label="<?= (int)$thread['unread_count'] ?> unread messages"><?= (int)$thread['unread_count'] ?></span><?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?><div class="staff-message-empty-list" data-staff-thread-empty><span class="staff-message-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5h16v11H9l-5 4v-15Z"/><path d="M8 10h8m-8 3h5"/></svg></span><b>No conversation yet</b><p><?= $contacts ? ($currentRole === 'learner' ? 'Please select a recipient first.' : ($currentRole === 'teacher' ? 'Select a colleague or student first.' : 'Select a staff member first.')) : ($currentRole === 'learner' ? 'Your teachers will appear here when you are enrolled in a class.' : 'No message recipients are available yet.') ?></p></div><?php endif; ?>
                </section>
                <section class="dash-panel staff-message-conversation" id="conversation" aria-label="Message conversation">
                    <?php if ($selectedThread): ?>
                        <div class="staff-conversation-heading"><span class="staff-thread-avatar" aria-hidden="true"><?= e(initials((string)$selectedThread['contact_name'])) ?></span><div><h2><?= e($selectedThread['contact_name']) ?></h2><p><?= e(role_label((string)$selectedThread['contact_role'])) ?></p></div><a class="staff-message-new-link" href="<?= e(tab_url('staff_messages.php')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>New message</a></div>
                        <div class="staff-message-stream" aria-live="polite" data-staff-message-stream>
                            <?php foreach ($messages as $message): $isOwnMessage = (int)$message['sender_user_id'] === $currentUserId; ?>
                                <article data-message-id="<?= (int)$message['id'] ?>" class="staff-message-bubble<?= $isOwnMessage ? ' is-own' : '' ?>"><div><b><?= $isOwnMessage ? 'You' : e($message['sender_name']) ?></b><small><?= e(date('M j, Y · g:i A', strtotime($message['created_at']))) ?></small></div><p><?= nl2br(e($message['body'])) ?></p></article>
                            <?php endforeach; ?>
                        </div>
                            <form method="post" class="staff-message-compose"><?= csrf_field() ?><input type="hidden" name="action" value="send_reply"><input type="hidden" name="thread_id" value="<?= (int)$selectedThread['id'] ?>"><label for="staff-reply-body">Write a message</label><textarea id="staff-reply-body" name="body" rows="3" maxlength="5000" required placeholder="Type your message..."><?= e($postedBody) ?></textarea><div><small>Private between you and <?= e($selectedThread['contact_name']) ?>.</small><button class="button button-primary" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-7.5 18-3.6-7.9L2 9.5 21 3Z"/><path d="M10 13.1 21 3"/></svg>Send message</button></div></form>
                    <?php else: ?>
                        <?php if ($contacts): ?>
                            <div class="staff-message-recipient-prompt" data-staff-message-recipient-prompt<?= $postedRecipientId > 0 && $postedContactLabel !== '' ? ' hidden' : '' ?>><span class="staff-message-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 5.5h16v11H9l-5 4v-15Z"/><path d="M8 10h8m-8 3h5"/></svg></span><b>No conversation yet</b><p>Please select a recipient first.</p></div>
                            <div class="staff-message-composer-stage" data-staff-message-composer<?= $postedRecipientId > 0 && $postedContactLabel !== '' ? '' : ' hidden' ?>><div class="staff-new-message-heading"><p class="eyebrow">NEW MESSAGE</p><h2>New message</h2><p><?= $currentRole === 'teacher' ? 'Send a private message to a colleague or student in one of your classes.' : ($currentRole === 'learner' ? 'Send a private message to one of your teachers.' : 'Send a private message to the staff member you selected.') ?></p></div>
                                <form id="staff-new-message-form" method="post" class="staff-message-compose staff-message-new-compose" data-staff-new-message-form><?= csrf_field() ?><input type="hidden" name="action" value="send_new"><?php if ($currentRole === 'teacher' && empty($contactGroups['Students'])): ?><small class="staff-contact-roster-note">No students are linked to your active class roster or assigned subject sections yet. Import your roster or set up a subject section to add learners.</small><?php endif; ?><label for="staff-new-body">Message</label><textarea id="staff-new-body" name="body" rows="5" maxlength="5000" required placeholder="Type your message..."><?= e($postedBody) ?></textarea><div><small>Up to 5,000 characters.</small><button class="button button-primary" type="submit"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m21 3-7.5 18-3.6-7.9L2 9.5 21 3Z"/><path d="M10 13.1 21 3"/></svg>Send message</button></div></form>
                            </div>
                        <?php else: ?><div class="staff-message-no-contacts"><b><?= $currentRole === 'learner' ? 'No teachers linked yet' : ($currentRole === 'teacher' ? 'No available contacts yet' : 'No other active staff accounts') ?></b><p><?= $currentRole === 'learner' ? 'Your teachers will appear here when you are enrolled in their class roster or an assigned subject section.' : ($currentRole === 'teacher' ? 'Active colleagues and students in your assigned class rosters or subject sections will appear here.' : 'Active teachers, subject coordinators, and school heads will appear here.') ?></p></div><?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
        <p class="staff-message-signed-in"><span class="staff-signed-in-avatar"><?= e($messageInitials) ?></span>Signed in as <b><?= e($user['full_name']) ?></b> · <?= e(role_label($currentRole)) ?></p>
        </div>
      </div>
    </div>
</main>
<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
