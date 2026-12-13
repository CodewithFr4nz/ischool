<?php
declare(strict_types=1);

const TEACHER_ATTENDANCE_SMS_TEMPLATE_KEY = 'attendance_finalized_v1';

function teacher_attendance_timezone(): DateTimeZone
{
    static $timezone = null;
    if ($timezone instanceof DateTimeZone) return $timezone;

    $configFile = dirname(__DIR__) . '/private/config.php';
    $appConfig = is_file($configFile) ? require $configFile : [];
    $environmentZone = getenv('ISCHOOL_ATTENDANCE_TIMEZONE');
    $zone = (string)($environmentZone !== false && $environmentZone !== ''
        ? $environmentZone
        : ($appConfig['attendance_timezone'] ?? 'Asia/Manila'));
    try {
        $timezone = new DateTimeZone($zone);
    } catch (Throwable) {
        $timezone = new DateTimeZone('Asia/Manila');
    }
    return $timezone;
}

function teacher_attendance_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', teacher_attendance_timezone());
}

function teacher_attendance_now_sql(): string
{
    return teacher_attendance_now()->format('Y-m-d H:i:s');
}

function teacher_attendance_config(): array
{
    $configFile = dirname(__DIR__) . '/private/config.php';
    $config = is_file($configFile) ? require $configFile : [];
    return is_array($config) ? $config : [];
}

function teacher_attendance_sms_config(): array
{
    $config = teacher_attendance_config();
    $sms = is_array($config['sms'] ?? null) ? $config['sms'] : [];
    $setting = static function (string $key, string $fallback = ''): string {
        $environmentValue = getenv($key);
        return $environmentValue !== false && $environmentValue !== '' ? $environmentValue : $fallback;
    };
    $enabledValue = getenv('ISCHOOL_SMS_ENABLED');
    $enabled = $enabledValue === false
        ? (bool)($sms['enabled'] ?? false)
        : filter_var($enabledValue, FILTER_VALIDATE_BOOLEAN);
    $endpoint = trim($setting('ISCHOOL_SMS_ENDPOINT', (string)($sms['endpoint'] ?? '')));
    $token = trim($setting('ISCHOOL_SMS_BEARER_TOKEN', (string)($sms['bearer_token'] ?? '')));
    $sender = trim($setting('ISCHOOL_SMS_SENDER_ID', (string)($sms['sender_id'] ?? '')));
    $webhookSecret = trim($setting('ISCHOOL_SMS_WEBHOOK_SECRET', (string)($sms['webhook_secret'] ?? '')));
    $template = trim($setting('ISCHOOL_SMS_TEMPLATE', (string)($sms['attendance_template'] ?? '')));
    if ($template === '') {
        $template = 'Attendance update: {student_name} was marked {status} for {subject}, {class}, on {date} at {time}.';
    }
    $urlParts = $endpoint !== '' ? parse_url($endpoint) : false;
    $httpsEndpoint = is_array($urlParts) && strtolower((string)($urlParts['scheme'] ?? '')) === 'https'
        && !empty($urlParts['host']);
    $missing = [];
    if (!$enabled) $missing[] = 'SMS is disabled';
    if (!$httpsEndpoint) $missing[] = 'an HTTPS provider endpoint';
    if ($token === '') $missing[] = 'a bearer token';
    if ($sender === '') $missing[] = 'a sender ID';
    if (!function_exists('curl_init') || !function_exists('curl_multi_init')) $missing[] = 'the PHP cURL extension';

    return [
        'enabled' => $enabled,
        'configured' => $missing === [],
        'missing' => $missing,
        'endpoint' => $endpoint,
        'bearer_token' => $token,
        'sender_id' => $sender,
        'webhook_secret' => $webhookSecret,
        'template' => mb_substr($template, 0, 500),
        'provider_name' => trim((string)($sms['provider_name'] ?? 'Configured text provider')) ?: 'Configured text provider',
    ];
}

function teacher_attendance_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    $tables = [
        'teacher_classes', 'teacher_class_learners', 'teacher_class_subjects',
        'teacher_attendance_settings', 'teacher_attendance_sessions',
        'teacher_attendance_session_learners', 'learner_guardian_contacts',
        'attendance_audit_log', 'attendance_sms_notifications',
    ];
    try {
        // MariaDB rejects placeholders in SHOW TABLES LIKE, so inspect
        // information_schema with bound values instead.
        $check = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
        foreach ($tables as $table) {
            $check->execute([$table]);
            $exists = (bool)$check->fetchColumn();
            $check->closeCursor();
            if (!$exists) return $ready = false;
        }
        $checkColumn = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
        foreach (['session_id', 'arrival_at'] as $columnName) {
            $checkColumn->execute(['attendance', $columnName]);
            $exists = (bool)$checkColumn->fetchColumn();
            $checkColumn->closeCursor();
            if (!$exists) return $ready = false;
        }
        $ready = true;
    } catch (Throwable) {
        $ready = false;
    }
    return $ready;
}

function teacher_attendance_require_schema(PDO $pdo): void
{
    if (!teacher_attendance_schema_ready($pdo)) {
        throw new DomainException('Attendance setup is not installed yet. Apply database/migrate_teacher_attendance_workflow.sql first.');
    }
}

function teacher_attendance_valid_date(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, teacher_attendance_timezone());
    return $date !== false && $date->format('Y-m-d') === $value;
}

function teacher_attendance_class(PDO $pdo, int $teacherId, int $classId): ?array
{
    $stmt = $pdo->prepare('SELECT id, teacher_id, class_name, grade_level, section_name FROM teacher_classes WHERE id = ? AND teacher_id = ?');
    $stmt->execute([$classId, $teacherId]);
    $class = $stmt->fetch();
    return $class ?: null;
}

function teacher_attendance_session(PDO $pdo, int $teacherId, int $sessionId, bool $forUpdate = false): ?array
{
    $sql = 'SELECT s.*, c.class_name, c.grade_level, c.section_name, sub.subject_name FROM teacher_attendance_sessions s JOIN teacher_classes c ON c.id = s.class_id JOIN teacher_subjects sub ON sub.id = s.subject_id WHERE s.id = ? AND s.teacher_id = ?';
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$sessionId, $teacherId]);
    $session = $stmt->fetch();
    return $session ?: null;
}

function teacher_attendance_mobile_scanner_data(PDO $pdo, array $user, int $requestedSessionId = 0): array
{
    if (!teacher_attendance_schema_ready($pdo)) {
        return [
            'ready' => false,
            'sessions' => [],
            'selected_session' => null,
            'requested_session_invalid' => false,
        ];
    }

    $teacherId = (int)($user['id'] ?? 0);
    if ($teacherId < 1) {
        return [
            'ready' => true,
            'sessions' => [],
            'selected_session' => null,
            'requested_session_invalid' => $requestedSessionId > 0,
        ];
    }

    $today = teacher_attendance_now()->format('Y-m-d');
    $query = $pdo->prepare("SELECT s.id, s.class_id, s.subject_id, s.session_date, s.session_name, s.starts_at, s.cutoff_at, s.session_state, c.class_name, c.grade_level, c.section_name, sub.subject_name,
        (SELECT COUNT(*) FROM teacher_attendance_session_learners sl WHERE sl.session_id = s.id) AS roster_count,
        (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS recorded_count
        FROM teacher_attendance_sessions s
        JOIN teacher_classes c ON c.id = s.class_id AND c.teacher_id = s.teacher_id
        JOIN teacher_subjects sub ON sub.id = s.subject_id AND sub.teacher_id = s.teacher_id
        WHERE s.teacher_id = ? AND s.session_date = ? AND s.session_state = 'open'
        ORDER BY s.starts_at, c.grade_level, c.section_name, sub.subject_name, s.session_name, s.id");
    $query->execute([$teacherId, $today]);
    $sessions = $query->fetchAll();

    $selectedSession = null;
    if ($requestedSessionId > 0) {
        foreach ($sessions as $session) {
            if ((int)$session['id'] === $requestedSessionId) {
                $selectedSession = $session;
                break;
            }
        }
    } elseif ($sessions) {
        $selectedSession = $sessions[0];
    }

    return [
        'ready' => true,
        'sessions' => $sessions,
        'selected_session' => $selectedSession,
        'requested_session_invalid' => $requestedSessionId > 0 && $selectedSession === null,
    ];
}

function teacher_attendance_return_url(array $values = []): string
{
    $allowed = ['subject_id', 'class_id', 'session_date', 'session_id', 'manage_class_id'];
    $params = [];
    foreach ($allowed as $key) {
        if (isset($values[$key]) && (string)$values[$key] !== '') $params[$key] = $values[$key];
    }
    return 'teacher_attendance.php' . ($params ? '?' . http_build_query($params) : '');
}

function teacher_attendance_post_return_url(array $post, array $overrides = []): string
{
    $values = [
        'subject_id' => (int)($post['return_subject_id'] ?? 0),
        'class_id' => (int)($post['return_class_id'] ?? 0),
        'session_date' => (string)($post['return_session_date'] ?? ''),
        'session_id' => (int)($post['return_session_id'] ?? 0),
        'manage_class_id' => (int)($post['return_manage_class_id'] ?? 0),
    ];
    return teacher_attendance_return_url(array_merge($values, $overrides));
}

function teacher_attendance_context_fields(array $data): string
{
    $values = [
        'return_subject_id' => (int)($data['selected_subject_id'] ?? 0),
        'return_class_id' => (int)($data['selected_class_id'] ?? 0),
        'return_session_date' => (string)($data['session_date'] ?? ''),
        'return_session_id' => (int)($data['selected_session_id'] ?? 0),
        'return_manage_class_id' => (int)($data['manage_class_id'] ?? 0),
    ];
    $html = csrf_field();
    foreach ($values as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e((string)$value) . '">';
    }
    return $html;
}

function teacher_attendance_record_audit(PDO $pdo, int $attendanceId, ?string $oldStatus, string $newStatus, ?string $oldArrivalAt, ?string $newArrivalAt, string $reason, int $teacherId, string $now): void
{
    $stmt = $pdo->prepare('INSERT INTO attendance_audit_log (attendance_id, previous_status, new_status, previous_arrival_at, new_arrival_at, reason, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$attendanceId, $oldStatus, $newStatus, $oldArrivalAt, $newArrivalAt, $reason, $teacherId, $now]);
}

function teacher_attendance_handle_action(PDO $pdo, array $user, string $action): array
{
    if (str_starts_with($action, 'attendance_sf2_')) {
        require_once __DIR__ . '/teacher_attendance_sf2.php';
        return teacher_sf2_handle_action($pdo, $user, $action, $_POST);
    }
    teacher_attendance_require_schema($pdo);
    $teacherId = (int)$user['id'];
    $post = $_POST;
    $returnUrl = teacher_attendance_post_return_url($post);

    if ($action === 'attendance_save_guardian_email') {
        require_once __DIR__ . '/qr_attendance.php';
        $message = qr_attendance_save_guardian_email($pdo, $user, $post);
        return ['message' => $message, 'redirect' => teacher_attendance_post_return_url($post, ['manage_class_id' => (int)($post['class_id'] ?? 0)])];
    }

    if ($action === 'attendance_disable_guardian_email') {
        require_once __DIR__ . '/qr_attendance.php';
        qr_attendance_require_schema($pdo);
        $classId = (int)($post['class_id'] ?? 0);
        $contactId = (int)($post['guardian_email_contact_id'] ?? 0);
        if (!teacher_attendance_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
        $disable = $pdo->prepare('UPDATE learner_guardian_email_contacts contact JOIN teacher_class_learners cl ON cl.learner_user_id = contact.learner_user_id AND cl.class_id = ? SET contact.is_active = 0, contact.arrival_notices = 0, contact.verification_token_hash = NULL, contact.verification_expires_at = NULL, contact.updated_by = ?, contact.updated_at = ? WHERE contact.id = ?');
        $disable->execute([$classId, $teacherId, teacher_attendance_now_sql(), $contactId]);
        if ($disable->rowCount() === 0) throw new DomainException('That guardian email was not found in this class.');
        return ['message' => 'Guardian email disabled for future arrival notices.', 'redirect' => teacher_attendance_post_return_url($post, ['manage_class_id' => $classId])];
    }

    if ($action === 'attendance_save_settings') {
        $minutes = filter_var($post['late_after_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($minutes === false || $minutes < 0 || $minutes > 180) throw new DomainException('Set the late threshold to a whole number from 0 to 180 minutes.');
        $stmt = $pdo->prepare('INSERT INTO teacher_attendance_settings (teacher_id, late_after_minutes) VALUES (?, ?) ON DUPLICATE KEY UPDATE late_after_minutes = VALUES(late_after_minutes)');
        $stmt->execute([$teacherId, $minutes]);
        return ['message' => 'Late threshold saved.', 'redirect' => $returnUrl];
    }

    if ($action === 'attendance_create_class') {
        $className = trim((string)($post['class_name'] ?? ''));
        $gradeLevel = trim((string)($post['grade_level'] ?? ''));
        $sectionName = trim((string)($post['section_name'] ?? ''));
        $subjectId = (int)($post['subject_id'] ?? 0);
        if ($className === '' || mb_strlen($className) > 120 || $gradeLevel === '' || mb_strlen($gradeLevel) > 40 || $sectionName === '' || mb_strlen($sectionName) > 80) {
            throw new DomainException('Enter a class name, grade level, and section.');
        }
        $subjectCheck = $pdo->prepare('SELECT id FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
        $subjectCheck->execute([$subjectId, $teacherId]);
        if (!$subjectCheck->fetchColumn()) throw new DomainException('Choose a subject that belongs to your account.');
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO teacher_classes (teacher_id, class_name, grade_level, section_name) VALUES (?, ?, ?, ?)');
            $stmt->execute([$teacherId, $className, $gradeLevel, $sectionName]);
            $classId = (int)$pdo->lastInsertId();
            $link = $pdo->prepare('INSERT INTO teacher_class_subjects (class_id, subject_id, teacher_id) VALUES (?, ?, ?)');
            $link->execute([$classId, $subjectId, $teacherId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && (string)$e->getCode() === '23000') throw new DomainException('A class with that name already exists, or the subject could not be linked.');
            throw $e;
        }
        return ['message' => 'Class created and linked to the selected subject. Add its learners to prepare an attendance roster.', 'redirect' => teacher_attendance_return_url(['subject_id' => $subjectId, 'class_id' => $classId, 'manage_class_id' => $classId, 'session_date' => $post['return_session_date'] ?? teacher_attendance_now()->format('Y-m-d')])];
    }

    if ($action === 'attendance_link_subject') {
        $classId = (int)($post['class_id'] ?? 0);
        $subjectId = (int)($post['subject_id'] ?? 0);
        if (!teacher_attendance_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
        $subjectCheck = $pdo->prepare('SELECT id FROM teacher_subjects WHERE id = ? AND teacher_id = ?');
        $subjectCheck->execute([$subjectId, $teacherId]);
        if (!$subjectCheck->fetchColumn()) throw new DomainException('Choose a subject that belongs to your account.');
        try {
            $stmt = $pdo->prepare('INSERT INTO teacher_class_subjects (class_id, subject_id, teacher_id) VALUES (?, ?, ?)');
            $stmt->execute([$classId, $subjectId, $teacherId]);
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') throw new DomainException('That subject is already linked to this class.');
            throw $e;
        }
        return ['message' => 'Subject linked to the selected class.', 'redirect' => teacher_attendance_return_url(['subject_id' => $subjectId, 'class_id' => $classId, 'manage_class_id' => $classId, 'session_date' => $post['return_session_date'] ?? teacher_attendance_now()->format('Y-m-d')])];
    }

    if ($action === 'attendance_enroll_student') {
        $classId = (int)($post['class_id'] ?? 0);
        $learnerId = (int)($post['learner_user_id'] ?? 0);
        $class = teacher_attendance_class($pdo, $teacherId, $classId);
        if (!$class) throw new DomainException('Choose a class that belongs to your account.');
        $learnerCheck = $pdo->prepare("SELECT u.id, lp.grade_level, lp.section_name FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.id = ? AND u.role = 'learner' AND u.status = 'active'");
        $learnerCheck->execute([$learnerId]);
        $learner = $learnerCheck->fetch();
        if (!$learner) throw new DomainException('Choose an active learner with a saved grade and section.');
        if (trim((string)$learner['grade_level']) !== $class['grade_level'] || trim((string)$learner['section_name']) !== $class['section_name']) {
            throw new DomainException('The learner grade and section must match this class before enrollment.');
        }
        $stmt = $pdo->prepare('INSERT INTO teacher_class_learners (class_id, learner_user_id, is_active, enrolled_by, enrolled_at, ended_at) VALUES (?, ?, 1, ?, ?, NULL) ON DUPLICATE KEY UPDATE is_active = 1, enrolled_by = VALUES(enrolled_by), enrolled_at = VALUES(enrolled_at), ended_at = NULL');
        $stmt->execute([$classId, $learnerId, $teacherId, teacher_attendance_now_sql()]);
        return ['message' => 'Learner added to the class roster.', 'redirect' => teacher_attendance_post_return_url($post, ['manage_class_id' => $classId])];
    }

    if ($action === 'attendance_remove_student') {
        $classId = (int)($post['class_id'] ?? 0);
        $learnerId = (int)($post['learner_user_id'] ?? 0);
        if (!teacher_attendance_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
        $stmt = $pdo->prepare('UPDATE teacher_class_learners SET is_active = 0, ended_at = ? WHERE class_id = ? AND learner_user_id = ? AND is_active = 1');
        $stmt->execute([teacher_attendance_now_sql(), $classId, $learnerId]);
        if ($stmt->rowCount() === 0) throw new DomainException('That learner is not on this active class roster.');
        return ['message' => 'Learner removed from future class rosters. Existing session records were kept.', 'redirect' => teacher_attendance_post_return_url($post, ['manage_class_id' => $classId])];
    }

    if ($action === 'attendance_save_guardian') {
        $classId = (int)($post['class_id'] ?? 0);
        $learnerId = (int)($post['learner_user_id'] ?? 0);
        $guardianName = trim((string)($post['guardian_name'] ?? ''));
        $phone = trim((string)($post['phone_e164'] ?? ''));
        $optIn = isset($post['sms_opt_in']) && (string)$post['sms_opt_in'] === '1' ? 1 : 0;
        if (!teacher_attendance_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
        if ($guardianName === '' || mb_strlen($guardianName) > 120) throw new DomainException('Enter the parent or guardian name.');
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $phone)) throw new DomainException('Enter the parent or guardian phone in international format, for example +639171234567.');
        $member = $pdo->prepare("SELECT 1 FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND cl.learner_user_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'");
        $member->execute([$classId, $learnerId]);
        if (!$member->fetchColumn()) throw new DomainException('Choose an active learner currently enrolled in this class.');
        $now = teacher_attendance_now_sql();
        $stmt = $pdo->prepare('INSERT INTO learner_guardian_contacts (learner_user_id, guardian_name, phone_e164, sms_opt_in, is_active, consent_updated_at, created_by) VALUES (?, ?, ?, ?, 1, ?, ?) ON DUPLICATE KEY UPDATE guardian_name = VALUES(guardian_name), sms_opt_in = VALUES(sms_opt_in), is_active = 1, consent_updated_at = VALUES(consent_updated_at)');
        $stmt->execute([$learnerId, $guardianName, $phone, $optIn, $now, $teacherId]);
        return ['message' => $optIn ? 'Guardian contact saved with SMS consent.' : 'Guardian contact saved. SMS notifications remain off for this contact.', 'redirect' => teacher_attendance_post_return_url($post, ['manage_class_id' => $classId])];
    }

    if ($action === 'attendance_disable_guardian') {
        $classId = (int)($post['class_id'] ?? 0);
        $contactId = (int)($post['guardian_contact_id'] ?? 0);
        if (!teacher_attendance_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
        $stmt = $pdo->prepare('UPDATE learner_guardian_contacts gc JOIN teacher_class_learners cl ON cl.learner_user_id = gc.learner_user_id AND cl.class_id = ? AND cl.is_active = 1 SET gc.is_active = 0, gc.sms_opt_in = 0, gc.consent_updated_at = ? WHERE gc.id = ?');
        $stmt->execute([$classId, teacher_attendance_now_sql(), $contactId]);
        if ($stmt->rowCount() === 0) throw new DomainException('That guardian contact was not found in this class.');
        return ['message' => 'Guardian contact disabled for future notifications.', 'redirect' => teacher_attendance_post_return_url($post, ['manage_class_id' => $classId])];
    }

    if ($action === 'attendance_create_session') {
        $classId = (int)($post['class_id'] ?? 0);
        $subjectId = (int)($post['subject_id'] ?? 0);
        $sessionDate = trim((string)($post['session_date'] ?? ''));
        $sessionName = trim((string)($post['session_name'] ?? ''));
        $startsAt = trim((string)($post['starts_at'] ?? ''));
        $cutoffAt = trim((string)($post['cutoff_at'] ?? ''));
        if (!teacher_attendance_class($pdo, $teacherId, $classId)) throw new DomainException('Choose a class that belongs to your account.');
        if (!teacher_attendance_valid_date($sessionDate) || $sessionName === '' || mb_strlen($sessionName) > 100) throw new DomainException('Enter a valid session date and session name.');
        if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $startsAt) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $cutoffAt) || $cutoffAt <= $startsAt) {
            throw new DomainException('Enter a valid start time and a later session cutoff time.');
        }
        $linked = $pdo->prepare('SELECT 1 FROM teacher_class_subjects WHERE class_id = ? AND subject_id = ? AND teacher_id = ?');
        $linked->execute([$classId, $subjectId, $teacherId]);
        if (!$linked->fetchColumn()) throw new DomainException('Link this subject to the class before scheduling its session.');
        $count = $pdo->prepare("SELECT COUNT(*) FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'");
        $count->execute([$classId]);
        if ((int)$count->fetchColumn() === 0) throw new DomainException('Add at least one active learner to this class before scheduling a session.');
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('INSERT INTO teacher_attendance_sessions (teacher_id, class_id, subject_id, session_date, session_name, starts_at, cutoff_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$teacherId, $classId, $subjectId, $sessionDate, $sessionName, $startsAt . ':00', $cutoffAt . ':00', $teacherId]);
            $sessionId = (int)$pdo->lastInsertId();
            $snapshot = $pdo->prepare("INSERT INTO teacher_attendance_session_learners (session_id, learner_user_id, rostered_at) SELECT ?, cl.learner_user_id, ? FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'");
            $snapshot->execute([$sessionId, teacher_attendance_now_sql(), $classId]);
            if ($snapshot->rowCount() === 0) throw new DomainException('No active learners are available for this class session.');
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && (string)$e->getCode() === '23000') throw new DomainException('A session with that name already exists for this subject, class, and date.');
            throw $e;
        }
        return ['message' => 'Scheduled session created with a snapshot of the current class roster.', 'redirect' => teacher_attendance_return_url(['subject_id' => $subjectId, 'class_id' => $classId, 'session_date' => $sessionDate, 'session_id' => $sessionId, 'manage_class_id' => $classId])];
    }

    if ($action === 'attendance_mark') {
        $sessionId = (int)($post['session_id'] ?? 0);
        $learnerId = (int)($post['learner_user_id'] ?? 0);
        $requestedStatus = (string)($post['attendance_status'] ?? '');
        $arrivalTime = trim((string)($post['arrival_time'] ?? ''));
        $reason = trim((string)($post['reason'] ?? ''));
        if (!in_array($requestedStatus, ['present', 'late', 'absent'], true)) throw new DomainException('Choose Present, Late, or Absent.');
        $session = teacher_attendance_session($pdo, $teacherId, $sessionId);
        if (!$session) throw new DomainException('Choose a scheduled session that belongs to your account.');
        if ($session['session_state'] !== 'open') throw new DomainException('This session is finalized and its attendance is locked.');
        $member = $pdo->prepare("SELECT 1 FROM teacher_attendance_session_learners sl JOIN users u ON u.id = sl.learner_user_id WHERE sl.session_id = ? AND sl.learner_user_id = ? AND u.role = 'learner'");
        $member->execute([$sessionId, $learnerId]);
        if (!$member->fetchColumn()) throw new DomainException('That learner is not on this session roster.');
        $now = teacher_attendance_now();
        $cutoff = new DateTimeImmutable($session['session_date'] . ' ' . $session['cutoff_at'], teacher_attendance_timezone());
        if ($requestedStatus === 'absent' && $now < $cutoff) throw new DomainException('A learner cannot be marked absent before the scheduled session cutoff.');
        $newStatus = $requestedStatus;
        $arrivalAt = null;
        if (in_array($requestedStatus, ['present', 'late'], true)) {
            if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $arrivalTime)) throw new DomainException('Enter the learner arrival time.');
            $arrival = new DateTimeImmutable($session['session_date'] . ' ' . $arrivalTime, teacher_attendance_timezone());
            if ($arrival > $now) throw new DomainException('Arrival time cannot be later than the current time.');
            $start = new DateTimeImmutable($session['session_date'] . ' ' . $session['starts_at'], teacher_attendance_timezone());
            $threshold = $pdo->prepare('SELECT late_after_minutes FROM teacher_attendance_settings WHERE teacher_id = ?');
            $threshold->execute([$teacherId]);
            $thresholdValue = $threshold->fetchColumn();
            $lateAfter = $thresholdValue === false ? 15 : (int)$thresholdValue;
            if ($requestedStatus === 'present' && $arrival > $start->modify('+' . $lateAfter . ' minutes')) $newStatus = 'late';
            $arrivalAt = $arrival->format('Y-m-d H:i:s');
        }
        if ($reason !== '' && mb_strlen($reason) > 500) throw new DomainException('Keep the correction reason under 500 characters.');

        try {
            $pdo->beginTransaction();
            $session = teacher_attendance_session($pdo, $teacherId, $sessionId, true);
            if (!$session || $session['session_state'] !== 'open') throw new DomainException('This session was finalized while you were editing it. Reload the session before making changes.');
            $now = teacher_attendance_now();
            if ($arrivalAt !== null && new DateTimeImmutable($arrivalAt, teacher_attendance_timezone()) > $now) throw new DomainException('Arrival time cannot be later than the current time.');
            if ($requestedStatus === 'absent' && $now < new DateTimeImmutable($session['session_date'] . ' ' . $session['cutoff_at'], teacher_attendance_timezone())) {
                throw new DomainException('A learner cannot be marked absent before the scheduled session cutoff.');
            }
            $existingQuery = $pdo->prepare('SELECT id, status, arrival_at FROM attendance WHERE session_id = ? AND learner_user_id = ? FOR UPDATE');
            $existingQuery->execute([$sessionId, $learnerId]);
            $existing = $existingQuery->fetch();
            $changed = !$existing || $existing['status'] !== $newStatus || (string)($existing['arrival_at'] ?? '') !== (string)($arrivalAt ?? '');
            if (!$changed) {
                $pdo->commit();
                return ['message' => 'Attendance already matches this entry; no correction was needed.', 'redirect' => $returnUrl];
            }
            if ($existing && ($reason === '' || mb_strlen($reason) < 5)) throw new DomainException('Enter a brief reason of at least five characters for an attendance correction.');
            if ($existing) {
                $attendanceId = (int)$existing['id'];
                $update = $pdo->prepare('UPDATE attendance SET status = ?, recorded_by = ?, recorded_at = ?, arrival_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND session_id = ?');
                $update->execute([$newStatus, $teacherId, $now->format('Y-m-d H:i:s'), $arrivalAt, $attendanceId, $sessionId]);
                $auditReason = $reason;
            } else {
                $insert = $pdo->prepare('INSERT INTO attendance (learner_user_id, session_id, recorded_by, attendance_date, recorded_at, arrival_at, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $insert->execute([$learnerId, $sessionId, $teacherId, $session['session_date'], $now->format('Y-m-d H:i:s'), $arrivalAt, $newStatus]);
                $attendanceId = (int)$pdo->lastInsertId();
                $auditReason = 'Manual entry';
            }
            teacher_attendance_record_audit($pdo, $attendanceId, $existing['status'] ?? null, $newStatus, $existing['arrival_at'] ?? null, $arrivalAt, $auditReason, $teacherId, $now->format('Y-m-d H:i:s'));
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && (string)$e->getCode() === '23000') throw new DomainException('Attendance for this learner and session already exists. Reload the session before editing it.');
            throw $e;
        }
        $statusLabel = ucfirst($newStatus);
        $message = $existing ? 'Attendance correction saved as ' . $statusLabel . '.' : 'Manual attendance recorded as ' . $statusLabel . '.';
        if ($requestedStatus === 'present' && $newStatus === 'late') $message .= ' The arrival time is past your late threshold.';
        return ['message' => $message, 'redirect' => $returnUrl];
    }

    if ($action === 'attendance_finalize') {
        $sessionId = (int)($post['session_id'] ?? 0);
        if (!isset($post['confirm_finalize']) || (string)$post['confirm_finalize'] !== '1') throw new DomainException('Review the roster and confirm before finalizing attendance.');
        $now = teacher_attendance_now();
        $nowSql = $now->format('Y-m-d H:i:s');
        try {
            $pdo->beginTransaction();
            $session = teacher_attendance_session($pdo, $teacherId, $sessionId, true);
            if (!$session) throw new DomainException('Choose a scheduled session that belongs to your account.');
            if ($session['session_state'] !== 'open') throw new DomainException('This attendance session is already finalized.');
            $cutoff = new DateTimeImmutable($session['session_date'] . ' ' . $session['cutoff_at'], teacher_attendance_timezone());
            if ($now < $cutoff) throw new DomainException('You can finalize attendance only after the scheduled session cutoff.');
            $missing = $pdo->prepare('SELECT sl.learner_user_id FROM teacher_attendance_session_learners sl LEFT JOIN attendance a ON a.session_id = sl.session_id AND a.learner_user_id = sl.learner_user_id WHERE sl.session_id = ? AND a.id IS NULL');
            $missing->execute([$sessionId]);
            $missingLearners = $missing->fetchAll(PDO::FETCH_COLUMN);
            foreach ($missingLearners as $learnerId) {
                $insert = $pdo->prepare('INSERT INTO attendance (learner_user_id, session_id, recorded_by, attendance_date, recorded_at, status) VALUES (?, ?, ?, ?, ?, \'absent\')');
                $insert->execute([(int)$learnerId, $sessionId, $teacherId, $session['session_date'], $nowSql]);
                teacher_attendance_record_audit($pdo, (int)$pdo->lastInsertId(), null, 'absent', null, null, 'Session cutoff reached; teacher reviewed and finalized the unrecorded roster entry.', $teacherId, $nowSql);
            }
            $close = $pdo->prepare("UPDATE teacher_attendance_sessions SET session_state = 'finalized', finalized_by = ?, finalized_at = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND teacher_id = ? AND session_state = 'open'");
            $close->execute([$teacherId, $nowSql, $sessionId, $teacherId]);
            if ($close->rowCount() !== 1) throw new DomainException('The session could not be finalized. Reload and review its current status.');

            $notificationInsert = $pdo->prepare("INSERT IGNORE INTO attendance_sms_notifications (attendance_id, guardian_contact_id, template_key, recipient_phone, delivery_status, created_at, updated_at) SELECT a.id, gc.id, ?, gc.phone_e164, 'pending', ?, ? FROM attendance a JOIN teacher_attendance_session_learners sl ON sl.session_id = a.session_id AND sl.learner_user_id = a.learner_user_id JOIN learner_guardian_contacts gc ON gc.learner_user_id = a.learner_user_id AND gc.is_active = 1 AND gc.sms_opt_in = 1 WHERE a.session_id = ? AND a.status IN ('present','late','absent')");
            $notificationInsert->execute([TEACHER_ATTENDANCE_SMS_TEMPLATE_KEY, $nowSql, $nowSql, $sessionId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        teacher_attendance_dispatch_notifications_safely($pdo, $sessionId);
        $stats = teacher_attendance_notification_counts($pdo, $sessionId);
        $roster = $pdo->prepare('SELECT COUNT(*) FROM teacher_attendance_session_learners WHERE session_id = ?');
        $roster->execute([$sessionId]);
        $rosterCount = (int)$roster->fetchColumn();
        $noContactQuery = $pdo->prepare('SELECT COUNT(*) FROM teacher_attendance_session_learners sl WHERE sl.session_id = ? AND NOT EXISTS (SELECT 1 FROM attendance a JOIN attendance_sms_notifications n ON n.attendance_id = a.id WHERE a.session_id = sl.session_id AND a.learner_user_id = sl.learner_user_id)');
        $noContactQuery->execute([$sessionId]);
        $noContact = (int)$noContactQuery->fetchColumn();
        $message = 'Attendance finalized for ' . $rosterCount . ' learners. ';
        if ($stats['not_configured'] > 0) $message .= $stats['not_configured'] . ' text notification(s) need SMS setup; no messages were sent for those contacts. ';
        if ($stats['accepted'] > 0) $message .= $stats['accepted'] . ' message(s) were accepted by the SMS provider. ';
        if ($stats['delivered'] > 0) $message .= $stats['delivered'] . ' delivery confirmation(s) received. ';
        if ($stats['failed'] > 0) $message .= $stats['failed'] . ' message(s) failed. ';
        if ($stats['cancelled'] > 0) $message .= $stats['cancelled'] . ' notification(s) were cancelled because contact details or SMS consent changed before sending. ';
        if ($stats['pending'] > 0) $message .= $stats['pending'] . ' message(s) are awaiting a provider response. ';
        if ($noContact > 0) $message .= $noContact . ' learner(s) have no active, opted-in guardian contact.';
        return ['message' => trim($message), 'redirect' => $returnUrl];
    }

    if ($action === 'attendance_retry_sms') {
        $sessionId = (int)($post['session_id'] ?? 0);
        $session = teacher_attendance_session($pdo, $teacherId, $sessionId);
        if (!$session || $session['session_state'] !== 'finalized') throw new DomainException('Only notifications for a finalized session can be retried.');
        $config = teacher_attendance_sms_config();
        if (!$config['configured']) throw new DomainException('SMS setup is incomplete. Configure the provider in private/config.php before retrying notifications.');
        $cancelStale = $pdo->prepare("UPDATE attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id LEFT JOIN learner_guardian_contacts gc ON gc.id = n.guardian_contact_id SET n.delivery_status = 'cancelled', n.error_detail = 'guardian_contact_or_consent_changed', n.updated_at = ? WHERE a.session_id = ? AND n.delivery_status IN ('failed','not_configured') AND (gc.id IS NULL OR gc.is_active <> 1 OR gc.sms_opt_in <> 1 OR gc.phone_e164 <> n.recipient_phone)");
        $cancelStale->execute([teacher_attendance_now_sql(), $sessionId]);
        $eligible = $pdo->prepare("SELECT n.id FROM attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id JOIN learner_guardian_contacts gc ON gc.id = n.guardian_contact_id AND gc.phone_e164 = n.recipient_phone WHERE a.session_id = ? AND n.delivery_status IN ('failed','not_configured') AND gc.is_active = 1 AND gc.sms_opt_in = 1");
        $eligible->execute([$sessionId]);
        $retryIds = array_map('intval', $eligible->fetchAll(PDO::FETCH_COLUMN));
        $claimedIds = [];
        foreach ($retryIds as $retryId) {
            $retry = $pdo->prepare("UPDATE attendance_sms_notifications SET delivery_status = 'pending', error_detail = NULL, updated_at = ? WHERE id = ? AND delivery_status IN ('failed','not_configured')");
            $retry->execute([teacher_attendance_now_sql(), $retryId]);
            if ($retry->rowCount() === 1) $claimedIds[] = $retryId;
        }
        if ($claimedIds) teacher_attendance_dispatch_notifications_safely($pdo, $sessionId, $claimedIds);
        $stats = teacher_attendance_notification_counts($pdo, $sessionId);
        $message = count($claimedIds) . ' eligible notification(s) retried. ' . $stats['accepted'] . ' accepted, ' . $stats['delivered'] . ' delivery-confirmed, ' . $stats['failed'] . ' failed, and ' . $stats['pending'] . ' awaiting provider response.';
        return ['message' => $message, 'redirect' => $returnUrl];
    }

    throw new DomainException('Choose an available attendance action.');
}

function teacher_attendance_notification_counts(PDO $pdo, int $sessionId): array
{
    $counts = ['pending' => 0, 'accepted' => 0, 'delivered' => 0, 'failed' => 0, 'not_configured' => 0, 'cancelled' => 0];
    $stmt = $pdo->prepare('SELECT n.delivery_status, COUNT(*) AS total FROM attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id WHERE a.session_id = ? GROUP BY n.delivery_status');
    $stmt->execute([$sessionId]);
    foreach ($stmt->fetchAll() as $row) $counts[$row['delivery_status']] = (int)$row['total'];
    return $counts;
}

function teacher_attendance_dispatch_notifications_safely(PDO $pdo, int $sessionId, array $notificationIds = []): void
{
    try {
        teacher_attendance_dispatch_notifications($pdo, $sessionId, $notificationIds);
    } catch (Throwable) {
        try {
            $now = teacher_attendance_now_sql();
            if ($notificationIds) {
                $marks = implode(',', array_fill(0, count($notificationIds), '?'));
                $stmt = $pdo->prepare("UPDATE attendance_sms_notifications SET error_detail = 'provider_dispatch_unconfirmed', updated_at = ? WHERE id IN ($marks) AND delivery_status = 'pending'");
                $stmt->execute(array_merge([$now], array_map('intval', $notificationIds)));
            } else {
                $stmt = $pdo->prepare("UPDATE attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id SET n.error_detail = 'provider_dispatch_unconfirmed', n.updated_at = ? WHERE a.session_id = ? AND n.delivery_status = 'pending'");
                $stmt->execute([$now, $sessionId]);
            }
        } catch (Throwable) {
            // Leave queued rows pending; a delivery status must not be invented on error.
        }
    }
}

function teacher_attendance_dispatch_notifications(PDO $pdo, int $sessionId, array $notificationIds = []): void
{
    $config = teacher_attendance_sms_config();
    $now = teacher_attendance_now_sql();
    if (!$config['configured']) {
        $stmt = $pdo->prepare("UPDATE attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id SET n.delivery_status = 'not_configured', n.error_detail = 'sms_setup_required', n.updated_at = ? WHERE a.session_id = ? AND n.delivery_status = 'pending'");
        $stmt->execute([$now, $sessionId]);
        return;
    }

    $cancelStale = $pdo->prepare("UPDATE attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id LEFT JOIN learner_guardian_contacts gc ON gc.id = n.guardian_contact_id SET n.delivery_status = 'cancelled', n.error_detail = 'guardian_contact_or_consent_changed', n.updated_at = ? WHERE a.session_id = ? AND n.delivery_status = 'pending' AND (gc.id IS NULL OR gc.is_active <> 1 OR gc.sms_opt_in <> 1 OR gc.phone_e164 <> n.recipient_phone)");
    $cancelStale->execute([$now, $sessionId]);

    $idFilter = '';
    $queryValues = [$sessionId];
    if ($notificationIds) {
        $idFilter = ' AND n.id IN (' . implode(',', array_fill(0, count($notificationIds), '?')) . ')';
        $queryValues = array_merge($queryValues, array_map('intval', $notificationIds));
    }
    $query = $pdo->prepare("SELECT n.id, n.recipient_phone, n.attempts, a.status, a.recorded_at, a.arrival_at, s.session_date, s.starts_at, c.class_name, sub.subject_name, u.full_name FROM attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id JOIN teacher_attendance_sessions s ON s.id = a.session_id JOIN teacher_classes c ON c.id = s.class_id JOIN teacher_subjects sub ON sub.id = s.subject_id JOIN users u ON u.id = a.learner_user_id JOIN learner_guardian_contacts gc ON gc.id = n.guardian_contact_id AND gc.is_active = 1 AND gc.sms_opt_in = 1 AND gc.phone_e164 = n.recipient_phone WHERE s.id = ? AND n.delivery_status = 'pending'" . $idFilter . ' ORDER BY n.id');
    $query->execute($queryValues);
    $notifications = $query->fetchAll();
    if (!$notifications) return;

    foreach (array_chunk($notifications, 8) as $batch) {
        $multi = curl_multi_init();
        $handles = [];
        $now = teacher_attendance_now_sql();
        foreach ($batch as $notification) {
            $notificationId = (int)$notification['id'];
            $timeSource = $notification['arrival_at'] ?: ($notification['recorded_at'] ?: $notification['starts_at']);
            $timeSource = (string)$timeSource;
            $time = strlen($timeSource) >= 16 && $timeSource[10] === ' '
                ? substr($timeSource, 11, 5)
                : substr($timeSource, 0, 5);
            if (preg_match('/^\d{2}:\d{2}$/', $time)) {
                $time = (new DateTimeImmutable($notification['session_date'] . ' ' . $time, teacher_attendance_timezone()))->format('g:i A');
            }
            $message = strtr($config['template'], [
                '{student_name}' => (string)$notification['full_name'],
                '{status}' => ucfirst((string)$notification['status']),
                '{subject}' => (string)$notification['subject_name'],
                '{class}' => (string)$notification['class_name'],
                '{date}' => (new DateTimeImmutable($notification['session_date'], teacher_attendance_timezone()))->format('M j, Y'),
                '{time}' => $time,
            ]);
            $payload = json_encode(['to' => $notification['recipient_phone'], 'from' => $config['sender_id'], 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $handle = curl_init($config['endpoint']);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $config['bearer_token'],
                    'Idempotency-Key: attendance-notification-' . $notificationId,
                ],
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[$notificationId] = ['handle' => $handle, 'notification' => $notification];
            $attempt = $pdo->prepare('UPDATE attendance_sms_notifications SET attempts = attempts + 1, last_attempt_at = ?, updated_at = ? WHERE id = ? AND delivery_status = \'pending\'');
            $attempt->execute([$now, $now, $notificationId]);
        }

        do {
            $multiStatus = curl_multi_exec($multi, $running);
            if ($running > 0) curl_multi_select($multi, 1.0);
        } while ($running > 0 && $multiStatus === CURLM_OK);

        foreach ($handles as $notificationId => $entry) {
            $handle = $entry['handle'];
            $responseBody = (string)curl_multi_getcontent($handle);
            $httpCode = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $transportError = curl_errno($handle) !== 0;
            $status = 'pending';
            $messageId = null;
            $error = 'provider_response_unconfirmed';
            $decoded = json_decode($responseBody, true);
            if ($transportError) {
                $error = curl_errno($handle) === CURLE_OPERATION_TIMEOUTED ? 'provider_timeout_check_delivery_before_retry' : 'provider_transport_unconfirmed_check_before_retry';
            } elseif ($httpCode < 200 || $httpCode >= 300) {
                $status = 'failed';
                $error = 'provider_http_' . $httpCode;
            } elseif (is_array($decoded) && array_key_exists('accepted', $decoded) && $decoded['accepted'] === false) {
                $status = 'failed';
                $error = 'provider_rejected';
            } elseif (is_array($decoded) && (($decoded['accepted'] ?? false) === true || !empty($decoded['message_id']))) {
                $status = 'accepted';
                $messageId = isset($decoded['message_id']) ? mb_substr((string)$decoded['message_id'], 0, 191) : null;
                $providerStatus = strtolower((string)($decoded['status'] ?? ''));
                if ($providerStatus === 'delivered') $status = 'delivered';
                elseif (in_array($providerStatus, ['failed', 'undelivered'], true)) $status = 'failed';
                $error = null;
            }
            $updatedAt = teacher_attendance_now_sql();
            $acceptedAt = in_array($status, ['accepted', 'delivered'], true) ? $updatedAt : null;
            $deliveredAt = $status === 'delivered' ? $updatedAt : null;
            $update = $pdo->prepare('UPDATE attendance_sms_notifications SET delivery_status = ?, provider_message_id = ?, accepted_at = COALESCE(?, accepted_at), delivered_at = COALESCE(?, delivered_at), error_detail = ?, updated_at = ? WHERE id = ? AND delivery_status = \'pending\'');
            try {
                $update->execute([$status, $messageId, $acceptedAt, $deliveredAt, $error, $updatedAt, $notificationId]);
            } catch (PDOException $e) {
                if ((string)$e->getCode() !== '23000') throw $e;
                $pdo->prepare("UPDATE attendance_sms_notifications SET delivery_status = 'pending', error_detail = 'provider_message_id_conflict', updated_at = ? WHERE id = ?")->execute([$updatedAt, $notificationId]);
            }
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
        }
        curl_multi_close($multi);
    }
}

function teacher_attendance_handle_sms_webhook(PDO $pdo, string $rawBody, string $signature): bool
{
    teacher_attendance_require_schema($pdo);
    $config = teacher_attendance_sms_config();
    $secret = $config['webhook_secret'];
    if ($secret === '' || $rawBody === '') return false;
    $signature = trim($signature);
    if (str_starts_with(strtolower($signature), 'sha256=')) $signature = substr($signature, 7);
    $expected = hash_hmac('sha256', $rawBody, $secret);
    if (!preg_match('/^[a-f0-9]{64}$/i', $signature) || !hash_equals($expected, strtolower($signature))) return false;
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) return false;
    $providerId = trim((string)($payload['message_id'] ?? ''));
    $providerStatus = strtolower(trim((string)($payload['status'] ?? '')));
    if ($providerId === '' || mb_strlen($providerId) > 191) return false;
    $status = match ($providerStatus) {
        'delivered' => 'delivered',
        'failed', 'undelivered', 'rejected' => 'failed',
        'accepted', 'queued', 'sent' => 'accepted',
        default => null,
    };
    if ($status === null) return false;
    $now = teacher_attendance_now_sql();
    $find = $pdo->prepare('SELECT id, delivery_status FROM attendance_sms_notifications WHERE provider_message_id = ?');
    $find->execute([$providerId]);
    $notification = $find->fetch();
    if (!$notification) return false;
    if ($notification['delivery_status'] === 'delivered' && $status !== 'delivered') return true;
    $error = $status === 'failed' ? 'provider_delivery_failed' : null;
    $update = $pdo->prepare('UPDATE attendance_sms_notifications SET delivery_status = ?, accepted_at = CASE WHEN ? IN (\'accepted\',\'delivered\') THEN COALESCE(accepted_at, ?) ELSE accepted_at END, delivered_at = CASE WHEN ? = \'delivered\' THEN ? ELSE delivered_at END, error_detail = ?, updated_at = ? WHERE id = ?');
    $update->execute([$status, $status, $now, $status, $now, $error, $now, $notification['id']]);
    return true;
}

function teacher_attendance_mask_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    return '+' . str_repeat('•', max(0, strlen($digits) - 4)) . substr($digits, -4);
}

function teacher_attendance_dashboard_data(PDO $pdo, array $user): array
{
    $teacherId = (int)$user['id'];
    if (!teacher_attendance_schema_ready($pdo)) return ['ready' => false];
    $settings = $pdo->prepare('INSERT IGNORE INTO teacher_attendance_settings (teacher_id) VALUES (?)');
    $settings->execute([$teacherId]);
    $thresholdQuery = $pdo->prepare('SELECT late_after_minutes FROM teacher_attendance_settings WHERE teacher_id = ?');
    $thresholdQuery->execute([$teacherId]);
    $thresholdValue = $thresholdQuery->fetchColumn();
    $lateAfter = $thresholdValue === false ? 15 : (int)$thresholdValue;

    $subjectQuery = $pdo->prepare('SELECT id, subject_name FROM teacher_subjects WHERE teacher_id = ? ORDER BY subject_name');
    $subjectQuery->execute([$teacherId]);
    $subjects = $subjectQuery->fetchAll();
    $classQuery = $pdo->prepare('SELECT c.id, c.class_name, c.grade_level, c.section_name, COUNT(DISTINCT CASE WHEN cl.is_active = 1 AND u.status = \'active\' THEN cl.learner_user_id END) AS learner_count, COUNT(DISTINCT cs.subject_id) AS subject_count FROM teacher_classes c LEFT JOIN teacher_class_learners cl ON cl.class_id = c.id LEFT JOIN users u ON u.id = cl.learner_user_id LEFT JOIN teacher_class_subjects cs ON cs.class_id = c.id WHERE c.teacher_id = ? GROUP BY c.id ORDER BY c.grade_level, c.section_name, c.class_name');
    $classQuery->execute([$teacherId]);
    $classes = $classQuery->fetchAll();

    $subjectId = filter_var($_GET['subject_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $classId = filter_var($_GET['class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $sessionDate = trim((string)($_GET['session_date'] ?? teacher_attendance_now()->format('Y-m-d')));
    if (!teacher_attendance_valid_date($sessionDate)) $sessionDate = teacher_attendance_now()->format('Y-m-d');
    if ($subjectId && !in_array($subjectId, array_map(static fn($row) => (int)$row['id'], $subjects), true)) $subjectId = 0;
    if ($subjectId === 0 && $subjects) $subjectId = (int)$subjects[0]['id'];

    $linkedClasses = [];
    if ($subjectId > 0) {
        $stmt = $pdo->prepare('SELECT c.id, c.class_name, c.grade_level, c.section_name, (SELECT COUNT(*) FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = c.id AND cl.is_active = 1 AND u.role = \'learner\' AND u.status = \'active\') AS learner_count FROM teacher_classes c JOIN teacher_class_subjects cs ON cs.class_id = c.id AND cs.teacher_id = c.teacher_id WHERE c.teacher_id = ? AND cs.subject_id = ? ORDER BY c.grade_level, c.section_name, c.class_name');
        $stmt->execute([$teacherId, $subjectId]);
        $linkedClasses = $stmt->fetchAll();
    }
    if ($classId && !in_array($classId, array_map(static fn($row) => (int)$row['id'], $linkedClasses), true)) $classId = 0;
    if ($classId === 0 && $linkedClasses) $classId = (int)$linkedClasses[0]['id'];

    $sessions = [];
        if ($classId && $subjectId) {
        $stmt = $pdo->prepare('SELECT id, session_date, session_name, starts_at, cutoff_at, session_state, finalized_at FROM teacher_attendance_sessions WHERE teacher_id = ? AND class_id = ? AND subject_id = ? AND session_date = ? ORDER BY starts_at, session_name');
        $stmt->execute([$teacherId, $classId, $subjectId, $sessionDate]);
        $sessions = $stmt->fetchAll();
    }
    $sessionId = filter_var($_GET['session_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if ($sessionId && !in_array($sessionId, array_map(static fn($row) => (int)$row['id'], $sessions), true)) $sessionId = 0;
    if ($sessionId === 0 && $sessions) $sessionId = (int)$sessions[0]['id'];
    $selectedSession = $sessionId ? teacher_attendance_session($pdo, $teacherId, $sessionId) : null;

    $manageClassId = filter_var($_GET['manage_class_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    if ($manageClassId && !in_array($manageClassId, array_map(static fn($row) => (int)$row['id'], $classes), true)) $manageClassId = 0;
    if ($manageClassId === 0 && $classes) $manageClassId = (int)$classes[0]['id'];
    $manageClass = $manageClassId ? teacher_attendance_class($pdo, $teacherId, $manageClassId) : null;

    $roster = [];
    $summary = ['present' => 0, 'late' => 0, 'absent' => 0, 'not_recorded' => 0, 'total' => 0];
    $cutoffReached = false;
    $canFinalize = false;
    $audit = [];
    $notificationRows = [];
    $notificationCounts = ['pending' => 0, 'accepted' => 0, 'delivered' => 0, 'failed' => 0, 'not_configured' => 0];
    if ($selectedSession) {
        $rosterQuery = $pdo->prepare('SELECT sl.learner_user_id, u.full_name, lp.grade_level, lp.section_name, a.id AS attendance_id, a.status, COALESCE(a.recorded_at, a.created_at) AS attendance_recorded_at, a.arrival_at FROM teacher_attendance_session_learners sl JOIN users u ON u.id = sl.learner_user_id LEFT JOIN learner_profiles lp ON lp.user_id = u.id LEFT JOIN attendance a ON a.session_id = sl.session_id AND a.learner_user_id = sl.learner_user_id WHERE sl.session_id = ? AND u.role = \'learner\' ORDER BY u.full_name');
        $rosterQuery->execute([$sessionId]);
        $roster = $rosterQuery->fetchAll();
        foreach ($roster as $row) {
            $state = $row['status'] ?: 'not_recorded';
            if (!array_key_exists($state, $summary)) $state = 'not_recorded';
            $summary[$state]++;
            $summary['total']++;
        }
        $cutoff = new DateTimeImmutable($selectedSession['session_date'] . ' ' . $selectedSession['cutoff_at'], teacher_attendance_timezone());
        $cutoffReached = teacher_attendance_now() >= $cutoff;
        $canFinalize = $selectedSession['session_state'] === 'open' && $cutoffReached;

        $auditQuery = $pdo->prepare('SELECT al.previous_status, al.new_status, al.previous_arrival_at, al.new_arrival_at, al.reason, al.changed_at, learner.full_name AS learner_name, actor.full_name AS actor_name FROM attendance_audit_log al JOIN attendance a ON a.id = al.attendance_id JOIN users learner ON learner.id = a.learner_user_id JOIN users actor ON actor.id = al.changed_by WHERE a.session_id = ? ORDER BY al.changed_at DESC, al.id DESC LIMIT 40');
        $auditQuery->execute([$sessionId]);
        $audit = $auditQuery->fetchAll();

        $notificationQuery = $pdo->prepare('SELECT n.delivery_status, n.error_detail, n.updated_at, learner.full_name AS learner_name, gc.guardian_name FROM attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id JOIN users learner ON learner.id = a.learner_user_id JOIN learner_guardian_contacts gc ON gc.id = n.guardian_contact_id WHERE a.session_id = ? ORDER BY learner.full_name, gc.guardian_name');
        $notificationQuery->execute([$sessionId]);
        $notificationRows = $notificationQuery->fetchAll();
        $notificationCounts = teacher_attendance_notification_counts($pdo, $sessionId);
    }

    $historyQuery = $pdo->prepare("SELECT s.id, s.class_id, s.subject_id, s.session_date, s.session_name, s.starts_at, s.cutoff_at, s.session_state, s.finalized_at, c.class_name, sub.subject_name, (SELECT COUNT(*) FROM teacher_attendance_session_learners sl WHERE sl.session_id = s.id) AS roster_count, (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS recorded_count, (SELECT COUNT(*) FROM attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id WHERE a.session_id = s.id AND n.delivery_status = 'delivered') AS delivered_count, (SELECT COUNT(*) FROM attendance_sms_notifications n JOIN attendance a ON a.id = n.attendance_id WHERE a.session_id = s.id AND n.delivery_status IN ('failed','not_configured','pending','cancelled')) AS attention_count FROM teacher_attendance_sessions s JOIN teacher_classes c ON c.id = s.class_id JOIN teacher_subjects sub ON sub.id = s.subject_id WHERE s.teacher_id = ? ORDER BY s.session_date DESC, s.starts_at DESC, s.id DESC LIMIT 12");
    $historyQuery->execute([$teacherId]);
    $history = $historyQuery->fetchAll();

    $candidateLearners = [];
    $classRoster = [];
    $guardianContacts = [];
    $guardianEmailContacts = [];
    if ($manageClass) {
        $candidateQuery = $pdo->prepare("SELECT u.id, u.full_name, lp.grade_level, lp.section_name FROM users u JOIN learner_profiles lp ON lp.user_id = u.id LEFT JOIN teacher_class_learners cl ON cl.class_id = ? AND cl.learner_user_id = u.id AND cl.is_active = 1 WHERE u.role = 'learner' AND u.status = 'active' AND lp.grade_level = ? AND lp.section_name = ? AND cl.learner_user_id IS NULL ORDER BY u.full_name");
        $candidateQuery->execute([$manageClass['id'], $manageClass['grade_level'], $manageClass['section_name']]);
        $candidateLearners = $candidateQuery->fetchAll();
        $rosterQuery = $pdo->prepare("SELECT u.id, u.full_name, lp.grade_level, lp.section_name FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id WHERE cl.class_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active' ORDER BY u.full_name");
        $rosterQuery->execute([$manageClass['id']]);
        $classRoster = $rosterQuery->fetchAll();
        $contactQuery = $pdo->prepare('SELECT gc.id, gc.learner_user_id, gc.guardian_name, gc.phone_e164, gc.sms_opt_in, gc.is_active, u.full_name AS learner_name FROM learner_guardian_contacts gc JOIN users u ON u.id = gc.learner_user_id JOIN teacher_class_learners cl ON cl.learner_user_id = gc.learner_user_id AND cl.class_id = ? WHERE cl.is_active = 1 ORDER BY u.full_name, gc.guardian_name');
        $contactQuery->execute([$manageClass['id']]);
        $guardianContacts = $contactQuery->fetchAll();
        if (function_exists('qr_attendance_schema_ready') && qr_attendance_schema_ready($pdo)) {
            $emailQuery = $pdo->prepare('SELECT ec.id, ec.guardian_name, ec.email_ciphertext, ec.verified_at, ec.arrival_notices, ec.is_active, u.full_name AS learner_name FROM learner_guardian_email_contacts ec JOIN users u ON u.id = ec.learner_user_id JOIN teacher_class_learners cl ON cl.learner_user_id = ec.learner_user_id AND cl.class_id = ? WHERE cl.is_active = 1 ORDER BY u.full_name, ec.guardian_name');
            $emailQuery->execute([$manageClass['id']]);
            foreach ($emailQuery->fetchAll() as $contact) {
                try { $contact['masked_email'] = qr_attendance_mask_email(qr_attendance_decrypt((string)$contact['email_ciphertext'])); }
                catch (Throwable) { $contact['masked_email'] = 'Protected email'; }
                unset($contact['email_ciphertext']);
                $guardianEmailContacts[] = $contact;
            }
        }
    }

    $smsConfig = teacher_attendance_sms_config();
    return [
        'ready' => true, 'subjects' => $subjects, 'classes' => $classes, 'linked_classes' => $linkedClasses,
        'selected_subject_id' => $subjectId, 'selected_class_id' => $classId, 'session_date' => $sessionDate,
        'sessions' => $sessions, 'selected_session' => $selectedSession, 'selected_session_id' => $sessionId,
        'summary' => $summary, 'roster' => $roster, 'cutoff_reached' => $cutoffReached, 'can_finalize' => $canFinalize,
        'late_after_minutes' => $lateAfter, 'history' => $history, 'audit' => $audit,
        'notification_rows' => $notificationRows, 'notification_counts' => $notificationCounts,
        'manage_class_id' => $manageClassId, 'manage_class' => $manageClass,
        'candidate_learners' => $candidateLearners, 'class_roster' => $classRoster,
        'guardian_contacts' => $guardianContacts, 'guardian_email_contacts' => $guardianEmailContacts, 'sms_config' => $smsConfig,
    ];
}
