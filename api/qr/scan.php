<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/qr_attendance.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function qr_scan_reply(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function qr_gate_clear_pending_verification(string $tabId): void
{
    if (isset($_SESSION['_tab_qr_gate_verification'][$tabId])) unset($_SESSION['_tab_qr_gate_verification'][$tabId]);
    if (empty($_SESSION['_tab_qr_gate_verification'])) unset($_SESSION['_tab_qr_gate_verification']);
}

function qr_gate_reply_data(array $learner, array $event, string $movement, bool $duplicate, string $message, string $source = 'qr'): array
{
    $checkInAt = !empty($event['scanned_at']) ? date('g:i A', strtotime((string)$event['scanned_at'])) : '';
    $checkOutAt = !empty($event['checked_out_at']) ? date('g:i A', strtotime((string)$event['checked_out_at'])) : '';
    return [
        'ok' => true,
        'duplicate' => $duplicate,
        'movement' => $movement,
        'visit_state' => (string)($event['visit_state'] ?? 'legacy'),
        'message' => $message,
        'learner' => [
            'id' => (int)$learner['id'],
            'name' => (string)$learner['full_name'],
            'gender' => !empty($learner['gender']) ? ucfirst((string)$learner['gender']) : 'Not set',
            'grade' => (string)($learner['grade_level'] ?: 'Grade not set'),
            'section' => (string)($learner['section_name'] ?: 'Section not set'),
            'photo_url' => qr_attendance_profile_photo_url((int)$learner['id'], isset($learner['profile_photo']) ? (string)$learner['profile_photo'] : null),
        ],
        'check_in_at' => $checkInAt,
        'check_out_at' => $checkOutAt,
        'scanned_at' => $movement === 'check_out' ? $checkOutAt : $checkInAt,
        'source' => $source,
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') qr_scan_reply(405, ['ok' => false, 'message' => 'Use POST to record an attendance scan.']);
$user = current_user();
if (!$user) qr_scan_reply(401, ['ok' => false, 'message' => 'Sign in again to continue.']);
try {
    verify_csrf();
    $pdo = db();
    $mustChangeColumn = app_user_must_change_password_schema_ready() ? 'must_change_password' : '0 AS must_change_password';
    $accountQuery = $pdo->prepare("SELECT status, {$mustChangeColumn} FROM users WHERE id = ? LIMIT 1");
    $accountQuery->execute([(int)$user['id']]);
    $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (!$account || $account['status'] !== 'active') qr_scan_reply(401, ['ok' => false, 'message' => 'This account is no longer active. Sign in again.']);
    if (!empty($account['must_change_password'])) qr_scan_reply(403, ['ok' => false, 'message' => 'Change your temporary password before using the portal.', 'password_change_required' => true]);
    qr_attendance_require_schema($pdo);
    $mode = (string)($_POST['mode'] ?? '');
    $rawToken = trim((string)($_POST['credential'] ?? ''));
    if ($rawToken !== '' && !preg_match('/\A[A-Za-z0-9_-]{40,48}\z/', $rawToken)) qr_scan_reply(422, ['ok' => false, 'message' => 'That QR code is not a valid learner credential.']);
    if (in_array($mode, ['gate', 'gate_checkout'], true)) qr_scan_reply(409, ['ok' => false, 'message' => 'Refresh the gate scanner to review the learner photo before recording attendance.']);
    $now = teacher_attendance_now();
    $nowSql = $now->format('Y-m-d H:i:s');
    $attendanceDate = $now->format('Y-m-d');

    if (in_array($mode, ['gate_preview', 'gate_confirm', 'manual_gate', 'manual_gate_checkout'], true)) {
        if (($user['role'] ?? '') !== 'gate_guard') qr_scan_reply(403, ['ok' => false, 'message' => 'Only a gate guard can record school arrivals.']);
        qr_attendance_visit_schema_require($pdo);
        $guardQuery = $pdo->prepare("SELECT id, school_id FROM users WHERE id = ? AND role = 'gate_guard' AND status = 'active' LIMIT 1");
        $guardQuery->execute([(int)$user['id']]);
        $guard = $guardQuery->fetch();
        $schoolId = trim((string)($guard['school_id'] ?? ''));
        if (!$guard || $schoolId === '') qr_scan_reply(403, ['ok' => false, 'message' => 'This guard account is not linked to an active school. Ask the school head to update the account.']);

        $manual = str_starts_with($mode, 'manual_gate');
        $isPreview = $mode === 'gate_preview';
        $isConfirm = $mode === 'gate_confirm';
        $movement = in_array($mode, ['gate_checkout', 'manual_gate_checkout'], true)
            ? 'check_out'
            : (string)($_POST['movement'] ?? 'check_in');
        if (!in_array($movement, ['check_in', 'check_out'], true)) qr_scan_reply(422, ['ok' => false, 'message' => 'Choose check in or check out first.']);
        $source = $manual ? 'manual' : 'qr';
        $reason = trim((string)($_POST['reason'] ?? ''));
        $credentialId = null;

        if (!$manual && $rawToken === '') qr_scan_reply(422, ['ok' => false, 'message' => $movement === 'check_out' ? 'Scan a learner QR code to check out.' : 'Scan a learner QR code first.']);

        $hasPhotoColumn = qr_attendance_profile_photo_schema_ready($pdo);
        $photoColumn = $hasPhotoColumn ? ', u.profile_photo' : ', NULL AS profile_photo';
        $tabId = current_tab_id();
        $pendingVerification = null;
        if ($isPreview) {
            $learnerQuery = $pdo->prepare("SELECT q.id AS credential_id, u.id, u.full_name, u.gender, u.school_id, lp.grade_level, lp.section_name{$photoColumn} FROM learner_qr_credentials q JOIN users u ON u.id = q.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id WHERE q.credential_hash = ? AND q.revoked_at IS NULL AND u.role = 'learner' AND u.status = 'active' AND u.school_id = ? LIMIT 1");
            $learnerQuery->execute([hash('sha256', $rawToken), $schoolId]);
            $learner = $learnerQuery->fetch();
            if (!$learner) qr_scan_reply(404, ['ok' => false, 'message' => 'This learner QR is invalid, revoked, or belongs to another school.']);
            $photoUrl = qr_attendance_profile_photo_url((int)$learner['id'], isset($learner['profile_photo']) ? (string)$learner['profile_photo'] : null);
            $verificationToken = bin2hex(random_bytes(32));
            if (!isset($_SESSION['_tab_qr_gate_verification']) || !is_array($_SESSION['_tab_qr_gate_verification'])) $_SESSION['_tab_qr_gate_verification'] = [];
            $_SESSION['_tab_qr_gate_verification'][$tabId] = [
                'token_hash' => hash('sha256', $verificationToken),
                'credential_hash' => hash('sha256', $rawToken),
                'learner_id' => (int)$learner['id'],
                'school_id' => $schoolId,
                'movement' => $movement,
                'photo_hash' => hash('sha256', (string)($learner['profile_photo'] ?? '')),
                'expires_at' => time() + 120,
            ];
            qr_scan_reply(200, [
                'ok' => true,
                'preview' => true,
                'movement' => $movement,
                'verification_token' => $verificationToken,
                'message' => 'Compare the learner with the photo before recording attendance.',
                'learner' => [
                    'id' => (int)$learner['id'],
                    'name' => (string)$learner['full_name'],
                    'gender' => !empty($learner['gender']) ? ucfirst((string)$learner['gender']) : 'Not set',
                    'grade' => (string)($learner['grade_level'] ?: 'Grade not set'),
                    'section' => (string)($learner['section_name'] ?: 'Section not set'),
                    'photo_url' => $photoUrl,
                ],
            ]);
        }

        if ($isConfirm) {
            $pendingVerification = $_SESSION['_tab_qr_gate_verification'][$tabId] ?? null;
            $postedVerificationToken = trim((string)($_POST['verification_token'] ?? ''));
            $validPending = is_array($pendingVerification)
                && strlen($postedVerificationToken) === 64
                && (int)($pendingVerification['expires_at'] ?? 0) >= time()
                && hash_equals((string)($pendingVerification['token_hash'] ?? ''), hash('sha256', $postedVerificationToken))
                && hash_equals((string)($pendingVerification['credential_hash'] ?? ''), hash('sha256', $rawToken))
                && (int)($pendingVerification['learner_id'] ?? 0) > 0
                && (string)($pendingVerification['school_id'] ?? '') === $schoolId
                && (string)($pendingVerification['movement'] ?? '') === $movement;
            if (!$validPending) qr_scan_reply(409, ['ok' => false, 'message' => 'This identity check expired. Scan the learner’s QR again to review the current photo.']);
        }

        $pdo->beginTransaction();
        if ($manual) {
            $lrn = trim((string)($_POST['lrn'] ?? ''));
            if ($lrn === '' || strlen($lrn) > 40 || mb_strlen($reason) < 8 || mb_strlen($reason) > 500) {
                $pdo->rollBack();
                qr_scan_reply(422, ['ok' => false, 'message' => 'Enter the learner LRN and a reason of at least 8 characters for a manual attendance scan.']);
            }
            $learnerQuery = $pdo->prepare("SELECT u.id, u.full_name, u.gender, u.school_id, lp.grade_level, lp.section_name{$photoColumn} FROM users u JOIN learner_profiles lp ON lp.user_id = u.id WHERE u.role = 'learner' AND u.status = 'active' AND u.school_id = ? AND lp.learner_reference = ? LIMIT 1 FOR UPDATE");
            $learnerQuery->execute([$schoolId, $lrn]);
            $learner = $learnerQuery->fetch();
            if (!$learner) { $pdo->rollBack(); qr_scan_reply(404, ['ok' => false, 'message' => 'No active learner in this school matches that LRN.']); }
        } else {
            $learnerQuery = $pdo->prepare("SELECT q.id AS credential_id, u.id, u.full_name, u.gender, u.school_id, lp.grade_level, lp.section_name{$photoColumn} FROM learner_qr_credentials q JOIN users u ON u.id = q.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id WHERE q.credential_hash = ? AND q.revoked_at IS NULL AND u.role = 'learner' AND u.status = 'active' AND u.school_id = ? LIMIT 1 FOR UPDATE");
            $learnerQuery->execute([hash('sha256', $rawToken), $schoolId]);
            $learner = $learnerQuery->fetch();
            if (!$learner) { $pdo->rollBack(); qr_scan_reply(404, ['ok' => false, 'message' => 'This learner QR is invalid, revoked, or belongs to another school.']); }
            if ($isConfirm) {
                $currentPhotoHash = hash('sha256', (string)($learner['profile_photo'] ?? ''));
                $photoPath = qr_attendance_profile_photo_absolute_path((int)$learner['id'], isset($learner['profile_photo']) ? (string)$learner['profile_photo'] : null);
                if (!$photoPath || !hash_equals((string)($pendingVerification['photo_hash'] ?? ''), $currentPhotoHash)) {
                    $pdo->rollBack();
                    qr_scan_reply(409, ['ok' => false, 'message' => 'This learner has no current profile photo to compare. Use the manual attendance process after checking the learner’s school ID.']);
                }
                if ((int)$learner['id'] !== (int)$pendingVerification['learner_id']) {
                    $pdo->rollBack();
                    qr_scan_reply(409, ['ok' => false, 'message' => 'The learner identity changed. Scan the QR again before recording attendance.']);
                }
            }
            $credentialId = (int)$learner['credential_id'];
        }

        if ($movement === 'check_in') {
            $existingQuery = $pdo->prepare("SELECT * FROM gate_attendance_events WHERE learner_user_id = ? AND (visit_state = 'open' OR (visit_state = 'legacy' AND attendance_date = ?)) ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $existingQuery->execute([(int)$learner['id'], $attendanceDate]);
            $existing = $existingQuery->fetch();
            if ($existing) {
                $pdo->commit();
                qr_gate_clear_pending_verification($tabId);
                qr_scan_reply(200, qr_gate_reply_data($learner, $existing, 'check_in', true, 'Already checked in. Check this learner out before starting another visit.', (string)$existing['source']));
            }

            $insert = $pdo->prepare("INSERT INTO gate_attendance_events (learner_user_id, school_id, attendance_date, scanned_at, scanned_by, credential_id, source, exception_reason, visit_state) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'open')
            ");
            try {
                $insert->execute([(int)$learner['id'], $schoolId, $attendanceDate, $nowSql, (int)$user['id'], $credentialId, $source, $manual ? $reason : null]);
            } catch (PDOException $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ($error->getCode() !== '23000') throw $error;
                $openQuery = $pdo->prepare("SELECT * FROM gate_attendance_events WHERE learner_user_id = ? AND (visit_state = 'open' OR (visit_state = 'legacy' AND attendance_date = ?)) ORDER BY id DESC LIMIT 1");
                $openQuery->execute([(int)$learner['id'], $attendanceDate]);
                $existing = $openQuery->fetch();
                if (!$existing) throw $error;
                qr_gate_clear_pending_verification($tabId);
                qr_scan_reply(200, qr_gate_reply_data($learner, $existing, 'check_in', true, 'Already checked in. Check this learner out before starting another visit.', (string)$existing['source']));
            }
            $eventId = (int)$pdo->lastInsertId();
            $event = ['visit_state' => 'open', 'scanned_at' => $nowSql, 'checked_out_at' => null];
            $pdo->commit();

            // Arrival notices are queued only for a newly committed check-in.
            try {
                $contactQuery = $pdo->prepare('SELECT id, email_ciphertext FROM learner_guardian_email_contacts WHERE learner_user_id = ? AND is_active = 1 AND verified_at IS NOT NULL AND arrival_notices = 1');
                $contactQuery->execute([(int)$learner['id']]);
                foreach ($contactQuery->fetchAll() as $contact) {
                    $email = qr_attendance_decrypt((string)$contact['email_ciphertext']);
                    $schoolNameQuery = $pdo->prepare('SELECT school_name FROM users WHERE id = ?');
                    $schoolNameQuery->execute([(int)$user['id']]);
                    $schoolName = trim((string)$schoolNameQuery->fetchColumn()) ?: 'your school';
                    $body = $learner['full_name'] . ' arrived at ' . $schoolName . ' at ' . $now->format('g:i A') . ' on ' . $now->format('F j, Y') . '. Contact the school directly if you have questions.';
                    qr_attendance_queue_email($pdo, $eventId, (int)$contact['id'], $email, 'gate_arrival', 'School arrival notice', $body);
                }
            } catch (Throwable) {
                // Attendance remains saved if email configuration is unavailable.
            }
            qr_gate_clear_pending_verification($tabId);
            qr_scan_reply(200, qr_gate_reply_data($learner, $event, 'check_in', false, $source === 'manual' ? 'Manual check-in recorded.' : 'Check-in recorded.', $source));
        }

        $openQuery = $pdo->prepare("SELECT * FROM gate_attendance_events WHERE learner_user_id = ? AND (visit_state = 'open' OR (visit_state = 'legacy' AND attendance_date = ?)) ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $openQuery->execute([(int)$learner['id'], $attendanceDate]);
        $openEvent = $openQuery->fetch();
        if (!$openEvent) {
            $pdo->commit();
            $recentQuery = $pdo->prepare('SELECT * FROM gate_attendance_events WHERE learner_user_id = ? AND school_id = ? AND attendance_date = ? AND visit_state = \'closed\' ORDER BY id DESC LIMIT 1');
            $recentQuery->execute([(int)$learner['id'], $schoolId, $attendanceDate]);
            $recent = $recentQuery->fetch();
            if ($recent) {
                qr_gate_clear_pending_verification($tabId);
                qr_scan_reply(200, qr_gate_reply_data($learner, $recent, 'check_out', true, 'Already checked out today.', (string)($recent['checkout_source'] ?? 'qr')));
            }
            qr_gate_clear_pending_verification($tabId);
            qr_scan_reply(409, ['ok' => false, 'message' => 'No active check-in was found for this learner. Record a check-in first.']);
        }

        if ((string)$openEvent['school_id'] !== $schoolId) {
            $pdo->commit();
            qr_gate_clear_pending_verification($tabId);
            qr_scan_reply(409, ['ok' => false, 'message' => 'This learner has an open visit that must be resolved by the school that recorded it.']);
        }
        $checkoutUpdate = $pdo->prepare("UPDATE gate_attendance_events SET visit_state = 'closed', checked_out_at = ?, checked_out_by = ?, checkout_source = ?, checkout_reason = ? WHERE id = ? AND visit_state IN ('open','legacy')");
        $checkoutUpdate->execute([$nowSql, (int)$user['id'], $source, $manual ? $reason : null, (int)$openEvent['id']]);
        $openEvent['visit_state'] = 'closed';
        $openEvent['checked_out_at'] = $nowSql;
        $openEvent['checkout_source'] = $source;
        $pdo->commit();
        qr_gate_clear_pending_verification($tabId);
        qr_scan_reply(200, qr_gate_reply_data($learner, $openEvent, 'check_out', false, $source === 'manual' ? 'Manual check-out recorded.' : 'Check-out recorded.', $source));
    }

    if ($mode === 'class') {
        if (($user['role'] ?? '') !== 'teacher') qr_scan_reply(403, ['ok' => false, 'message' => 'Only the assigned teacher can record class attendance.']);
        if ($rawToken === '') qr_scan_reply(422, ['ok' => false, 'message' => 'Scan a learner QR code first.']);
        $teacherId = (int)$user['id'];
        $sessionId = filter_var($_POST['session_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $pdo->beginTransaction();
        $session = teacher_attendance_session($pdo, $teacherId, $sessionId, true);
        if (!$session || $session['session_state'] !== 'open' || $session['session_date'] !== $attendanceDate) { $pdo->rollBack(); qr_scan_reply(409, ['ok' => false, 'message' => 'Choose an open attendance session for today.']); }
        $learnerQuery = $pdo->prepare("SELECT q.id AS credential_id, u.id, u.full_name, u.gender, u.school_id, lp.grade_level, lp.section_name FROM learner_qr_credentials q JOIN users u ON u.id = q.learner_user_id JOIN learner_profiles lp ON lp.user_id = u.id JOIN teacher_attendance_session_learners sl ON sl.learner_user_id = u.id AND sl.session_id = ? WHERE q.credential_hash = ? AND q.revoked_at IS NULL AND u.role = 'learner' AND u.status = 'active' LIMIT 1 FOR UPDATE");
        $learnerQuery->execute([$sessionId, hash('sha256', $rawToken)]);
        $learner = $learnerQuery->fetch();
        if (!$learner) { $pdo->rollBack(); qr_scan_reply(404, ['ok' => false, 'message' => 'That QR is not assigned to a learner on this session’s roster.']); }
        if (!empty($user['school_id']) && !empty($learner['school_id']) && (string)$user['school_id'] !== (string)$learner['school_id']) { $pdo->rollBack(); qr_scan_reply(403, ['ok' => false, 'message' => 'That learner belongs to another school.']); }
        $existingQuery = $pdo->prepare('SELECT id, status, recorded_at FROM attendance WHERE session_id = ? AND learner_user_id = ? LIMIT 1 FOR UPDATE');
        $existingQuery->execute([$sessionId, (int)$learner['id']]);
        $existing = $existingQuery->fetch();
        if ($existing) {
            $pdo->commit();
            qr_scan_reply(200, ['ok' => true, 'duplicate' => true, 'movement' => 'class', 'message' => 'Attendance already recorded for this session.', 'subject' => (string)$session['subject_name'], 'session' => (string)$session['session_name'], 'learner' => ['id' => (int)$learner['id'], 'name' => $learner['full_name'], 'gender' => $learner['gender'] ? ucfirst((string)$learner['gender']) : 'Not set', 'grade' => $learner['grade_level'] ?: 'Grade not set', 'section' => $learner['section_name'] ?: 'Section not set'], 'status' => ucfirst((string)$existing['status']), 'scanned_at' => $existing['recorded_at'] ? date('g:i A', strtotime((string)$existing['recorded_at'])) : '']);
        }
        $settingQuery = $pdo->prepare('SELECT late_after_minutes FROM teacher_attendance_settings WHERE teacher_id = ?');
        $settingQuery->execute([$teacherId]);
        $lateValue = $settingQuery->fetchColumn();
        $lateAfter = $lateValue === false ? 15 : max(0, (int)$lateValue);
        $cutoff = new DateTimeImmutable($attendanceDate . ' ' . (string)$session['starts_at'], teacher_attendance_timezone());
        $status = $now > $cutoff->modify('+' . $lateAfter . ' minutes') ? 'late' : 'present';
        $insert = $pdo->prepare("INSERT INTO attendance (learner_user_id, session_id, recorded_by, attendance_date, recorded_at, arrival_at, source_system, status) VALUES (?, ?, ?, ?, ?, ?, 'qr', ?)");
        $insert->execute([(int)$learner['id'], $sessionId, $teacherId, $attendanceDate, $nowSql, $nowSql, $status]);
        teacher_attendance_record_audit($pdo, (int)$pdo->lastInsertId(), null, $status, null, $nowSql, 'QR scan attendance entry', $teacherId, $nowSql);
        $pdo->commit();
        qr_scan_reply(200, ['ok' => true, 'duplicate' => false, 'movement' => 'class', 'message' => ucfirst($status) . ' attendance recorded.', 'subject' => (string)$session['subject_name'], 'session' => (string)$session['session_name'], 'learner' => ['id' => (int)$learner['id'], 'name' => $learner['full_name'], 'gender' => $learner['gender'] ? ucfirst((string)$learner['gender']) : 'Not set', 'grade' => $learner['grade_level'] ?: 'Grade not set', 'section' => $learner['section_name'] ?: 'Section not set'], 'status' => ucfirst($status), 'scanned_at' => $now->format('g:i A')]);
    }
    qr_scan_reply(422, ['ok' => false, 'message' => 'Choose a supported attendance scan type.']);
} catch (DomainException $error) {
    qr_scan_reply(409, ['ok' => false, 'message' => $error->getMessage()]);
} catch (Throwable) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    qr_scan_reply(500, ['ok' => false, 'message' => 'The scan could not be saved. Check the connection and try again.']);
}
