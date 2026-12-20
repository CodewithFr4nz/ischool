<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/teacher_attendance.php';

function qr_attendance_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $tables = ['learner_qr_credentials', 'gate_attendance_events', 'learner_guardian_email_contacts', 'gate_attendance_email_notifications'];
        $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        foreach ($tables as $table) {
            $check->execute([$table]);
            if ((int)$check->fetchColumn() !== 1) return $ready = false;
        }
        $credentialCipherCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'learner_qr_credentials' AND column_name = 'credential_ciphertext'");
        $credentialCipherCheck->execute();
        if ((int)$credentialCipherCheck->fetchColumn() !== 1) return $ready = false;
        $roleCheck = $pdo->prepare("SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'role'");
        $roleCheck->execute();
        $roleType = (string)$roleCheck->fetchColumn();
        return $ready = str_contains($roleType, 'gate_guard');
    } catch (Throwable) {
        return $ready = false;
    }
}

function qr_attendance_profile_photo_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $check = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'profile_photo'");
        $check->execute();
        return $ready = (int)$check->fetchColumn() === 1;
    } catch (Throwable) {
        return $ready = false;
    }
}

function qr_attendance_profile_photo_absolute_path(int $learnerId, ?string $relativePath): ?string
{
    if ($learnerId < 1 || !$relativePath) return null;
    $pattern = '~\\Auploads/profile_photos/' . $learnerId . '-[a-z0-9-]+/profile-[a-f0-9]{16}\\.(?:jpg|png|webp)\\z~i';
    if (preg_match($pattern, $relativePath) !== 1) return null;
    $uploadRoot = realpath(dirname(__DIR__) . '/uploads/profile_photos');
    $photoPath = realpath(dirname(__DIR__) . '/' . $relativePath);
    if ($uploadRoot === false || $photoPath === false || !is_file($photoPath)) return null;
    $prefix = rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($photoPath, $prefix)) return null;
    return $photoPath;
}

function qr_attendance_profile_photo_url(int $learnerId, ?string $relativePath): string
{
    if (!qr_attendance_profile_photo_absolute_path($learnerId, $relativePath)) return '';
    return tab_url('guard_learner_photo.php?learner_id=' . $learnerId);
}

function qr_attendance_require_schema(PDO $pdo): void
{
    if (!qr_attendance_schema_ready($pdo)) {
        throw new DomainException('QR attendance is not fully installed yet. Apply database/migrate_qr_attendance.sql and database/migrate_qr_learner_wallet.sql after the teacher attendance and SF1 class migrations.');
    }
}

function qr_attendance_visit_schema_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $check = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
        foreach (['visit_state', 'checked_out_at', 'checked_out_by', 'checkout_source', 'checkout_reason', 'open_visit_learner_id'] as $column) {
            $check->execute(['gate_attendance_events', $column]);
            if ((int)$check->fetchColumn() !== 1) return $ready = false;
        }
        $keyCheck = $pdo->prepare("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND index_name = 'uq_gate_open_visit_learner'");
        $keyCheck->execute();
        return $ready = (int)$keyCheck->fetchColumn() === 1;
    } catch (Throwable) {
        return $ready = false;
    }
}

function qr_attendance_visit_schema_require(PDO $pdo): void
{
    if (!qr_attendance_visit_schema_ready($pdo)) {
        throw new DomainException('Gate check-in/check-out is not installed yet. Apply database/migrate_gate_attendance_visits.sql after database/migrate_qr_attendance.sql.');
    }
}

function qr_attendance_new_token(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

function qr_attendance_issue_credential(PDO $pdo, int $learnerId, int $issuerId): array
{
    qr_attendance_require_schema($pdo);
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $learner = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'learner' AND status = 'active' FOR UPDATE");
        $learner->execute([$learnerId]);
        if (!$learner->fetchColumn()) throw new DomainException('The learner account is not active.');
        $now = teacher_attendance_now_sql();
        $pdo->prepare('UPDATE learner_qr_credentials SET revoked_at = ?, credential_ciphertext = NULL WHERE learner_user_id = ? AND revoked_at IS NULL')->execute([$now, $learnerId]);
        $token = qr_attendance_new_token();
        $encryptedToken = qr_attendance_encrypt($token);
        $insert = $pdo->prepare('INSERT INTO learner_qr_credentials (learner_user_id, credential_hash, credential_ciphertext, issued_by, issued_at) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([$learnerId, hash('sha256', $token), $encryptedToken, $issuerId, $now]);
        if ($ownsTransaction) $pdo->commit();
        return ['token' => $token, 'credential_id' => (int)$pdo->lastInsertId()];
    } catch (Throwable $error) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function qr_attendance_private_config(): array
{
    static $config = null;
    if ($config !== null) return $config;
    $file = dirname(__DIR__) . '/private/config.php';
    $root = is_file($file) ? require $file : [];
    $qr = is_array($root) && is_array($root['qr_attendance'] ?? null) ? $root['qr_attendance'] : [];
    return $config = $qr;
}

function qr_attendance_pii_key(): string
{
    $value = getenv('ISCHOOL_QR_PII_KEY');
    $value = $value !== false && trim($value) !== '' ? trim($value) : trim((string)(qr_attendance_private_config()['pii_key'] ?? ''));
    if ($value === '') {
        $keyFile = dirname(__DIR__) . '/private/qr_attendance_pii_key.php';
        $storedKey = is_file($keyFile) ? require $keyFile : '';
        $value = is_string($storedKey) ? trim($storedKey) : '';
    }
    if (!preg_match('/\A[a-f0-9]{64}\z/i', $value)) {
        throw new DomainException('QR attendance encryption is not configured. Set ISCHOOL_QR_PII_KEY or qr_attendance.pii_key in private/config.php, or provide private/qr_attendance_pii_key.php.');
    }
    return hex2bin($value) ?: throw new RuntimeException('The guardian email encryption key is invalid.');
}

function qr_attendance_encrypt(string $plainText): string
{
    $key = qr_attendance_pii_key();
    $nonce = random_bytes(12);
    $tag = '';
    $cipherText = openssl_encrypt($plainText, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'ischool-qr-attendance-v1', 16);
    if (!is_string($cipherText)) throw new RuntimeException('Guardian contact data could not be protected.');
    return base64_encode($nonce . $tag . $cipherText);
}

function qr_attendance_decrypt(string $encoded): string
{
    $payload = base64_decode($encoded, true);
    if (!is_string($payload) || strlen($payload) < 29) throw new RuntimeException('A queued email payload is invalid.');
    $plainText = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', qr_attendance_pii_key(), OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16), 'ischool-qr-attendance-v1');
    if (!is_string($plainText)) throw new RuntimeException('A queued email payload could not be decrypted. Check the QR attendance encryption key.');
    return $plainText;
}

function qr_attendance_email_hash(string $email): string
{
    return hash_hmac('sha256', mb_strtolower(trim($email), 'UTF-8'), qr_attendance_pii_key());
}

function qr_attendance_mask_email(string $email): string
{
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    if ($local === '' || $domain === '') return 'Protected email';
    return mb_substr($local, 0, 1, 'UTF-8') . str_repeat('•', min(5, max(3, mb_strlen($local, 'UTF-8') - 1))) . '@' . $domain;
}

function qr_attendance_base_url(): string
{
    $env = getenv('ISCHOOL_APP_BASE_URL');
    $value = $env !== false && trim($env) !== '' ? trim($env) : trim((string)(qr_attendance_private_config()['base_url'] ?? ''));
    $value = rtrim($value, '/');
    if (!filter_var($value, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['https', 'http'], true)) {
        throw new DomainException('Set qr_attendance.base_url in private/config.php to the website’s public URL before saving guardian emails.');
    }
    return $value;
}

function qr_attendance_email_settings(): array
{
    $config = qr_attendance_private_config();
    $apiKey = getenv('ISCHOOL_EMAIL_API_KEY');
    $fromEmail = getenv('ISCHOOL_EMAIL_FROM');
    $fromName = getenv('ISCHOOL_EMAIL_FROM_NAME');
    $apiKey = $apiKey !== false && trim($apiKey) !== '' ? trim($apiKey) : trim((string)($config['email_api_key'] ?? ''));
    $fromEmail = $fromEmail !== false && trim($fromEmail) !== '' ? trim($fromEmail) : trim((string)($config['from_email'] ?? ''));
    $fromName = $fromName !== false && trim($fromName) !== '' ? trim($fromName) : trim((string)($config['from_name'] ?? 'DepEd School Portal'));
    return ['api_key' => $apiKey, 'from_email' => $fromEmail, 'from_name' => $fromName, 'configured' => $apiKey !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL) !== false];
}

function qr_attendance_email_setup_status(): array
{
    $piiReady = false;
    $baseReady = false;
    try { qr_attendance_pii_key(); $piiReady = true; } catch (Throwable) {}
    try { qr_attendance_base_url(); $baseReady = true; } catch (Throwable) {}
    return ['pii_key' => $piiReady, 'base_url' => $baseReady, 'sender' => qr_attendance_email_settings()['configured']];
}

function qr_attendance_queue_email(PDO $pdo, int $eventId, int $contactId, string $email, string $template, string $subject, string $text): void
{
    $now = teacher_attendance_now_sql();
    $payload = json_encode(['subject' => $subject, 'text' => $text], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($payload)) throw new RuntimeException('The email could not be prepared.');
    $insert = $pdo->prepare("INSERT IGNORE INTO gate_attendance_email_notifications (gate_event_id, guardian_contact_id, template_key, recipient_ciphertext, payload_ciphertext, delivery_status, available_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'pending', ?, ?, ?)");
    $insert->execute([$eventId, $contactId, $template, qr_attendance_encrypt($email), qr_attendance_encrypt($payload), $now, $now, $now]);
}

function qr_attendance_save_guardian_email(PDO $pdo, array $teacher, array $post): string
{
    qr_attendance_require_schema($pdo);
    $classId = (int)($post['class_id'] ?? 0);
    $learnerId = (int)($post['learner_user_id'] ?? 0);
    $name = trim((string)($post['guardian_name'] ?? ''));
    $relationship = trim((string)($post['relationship'] ?? ''));
    $email = mb_strtolower(trim((string)($post['guardian_email'] ?? '')), 'UTF-8');
    $consent = (string)($post['arrival_email_consent'] ?? '') === '1';
    if (!teacher_attendance_class($pdo, (int)$teacher['id'], $classId)) throw new DomainException('Choose a class that belongs to your account.');
    $member = $pdo->prepare("SELECT 1 FROM teacher_class_learners cl JOIN users u ON u.id = cl.learner_user_id WHERE cl.class_id = ? AND cl.learner_user_id = ? AND cl.is_active = 1 AND u.role = 'learner' AND u.status = 'active'");
    $member->execute([$classId, $learnerId]);
    if (!$member->fetchColumn()) throw new DomainException('Choose an active learner currently enrolled in this class.');
    if ($name === '' || mb_strlen($name) > 120 || mb_strlen($relationship) > 80) throw new DomainException('Enter the parent or guardian’s name and a relationship of up to 80 characters.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) throw new DomainException('Enter a valid parent or guardian email address.');
    if (!$consent) throw new DomainException('Confirm that the parent or guardian agreed to receive school-arrival email notices.');

    $token = qr_attendance_new_token();
    $tokenHash = hash('sha256', $token);
    $expires = teacher_attendance_now()->modify('+48 hours')->format('Y-m-d H:i:s');
    $now = teacher_attendance_now_sql();
    $hash = qr_attendance_email_hash($email);
    $encryptedEmail = qr_attendance_encrypt($email);
    $verificationUrl = qr_attendance_base_url() . '/verify_guardian_email.php?token=' . rawurlencode($token);
    $pdo->beginTransaction();
    try {
        $upsert = $pdo->prepare('INSERT INTO learner_guardian_email_contacts (learner_user_id, guardian_name, relationship, email_ciphertext, email_lookup_hash, arrival_notices, verification_token_hash, verification_expires_at, verified_at, is_active, created_by, updated_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 1, ?, ?, NULL, 1, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE guardian_name = VALUES(guardian_name), relationship = VALUES(relationship), email_ciphertext = VALUES(email_ciphertext), arrival_notices = 1, verification_token_hash = VALUES(verification_token_hash), verification_expires_at = VALUES(verification_expires_at), verified_at = NULL, is_active = 1, updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)');
        $upsert->execute([$learnerId, $name, $relationship ?: null, $encryptedEmail, $hash, $tokenHash, $expires, (int)$teacher['id'], (int)$teacher['id'], $now, $now]);
        $contactQuery = $pdo->prepare('SELECT id FROM learner_guardian_email_contacts WHERE learner_user_id = ? AND email_lookup_hash = ? LIMIT 1');
        $contactQuery->execute([$learnerId, $hash]);
        $contactId = (int)$contactQuery->fetchColumn();
        $learnerQuery = $pdo->prepare('SELECT full_name, school_name FROM users WHERE id = ?');
        $learnerQuery->execute([$learnerId]);
        $learner = $learnerQuery->fetch() ?: [];
        $schoolName = trim((string)($teacher['school_name'] ?? $learner['school_name'] ?? '')) ?: 'your school';
        $body = "A school-arrival notice was requested for " . (string)($learner['full_name'] ?? 'your learner') . ". Confirm this email address within 48 hours to receive notices from " . $schoolName . ":\n\n" . $verificationUrl . "\n\nIf you did not expect this message, you can ignore it.";
        $outbox = $pdo->prepare("INSERT INTO gate_attendance_email_notifications (gate_event_id, guardian_contact_id, template_key, recipient_ciphertext, payload_ciphertext, delivery_status, available_at, created_at, updated_at) VALUES (NULL, ?, 'guardian_verify', ?, ?, 'pending', ?, ?, ?)");
        $payload = json_encode(['subject' => 'Confirm school-arrival email notices', 'text' => $body, 'purpose' => 'verify', 'token' => $token], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) throw new RuntimeException('The verification email could not be prepared.');
        $outbox->execute([$contactId, $encryptedEmail, qr_attendance_encrypt($payload), $now, $now, $now]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    return 'Guardian email saved. A verification link is queued; arrival notices start after the parent confirms the address.';
}

function qr_attendance_dispatch_email_queue(PDO $pdo, int $limit = 20): array
{
    if (PHP_SAPI !== 'cli') throw new RuntimeException('The QR attendance email worker can only be run from the command line.');
    qr_attendance_require_schema($pdo);
    $settings = qr_attendance_email_settings();
    if (!$settings['configured']) throw new RuntimeException('Email is not configured. Set ISCHOOL_EMAIL_API_KEY and ISCHOOL_EMAIL_FROM, or add email_api_key and from_email under qr_attendance in private/config.php.');
    if (!function_exists('curl_init')) throw new RuntimeException('The cURL PHP extension is required for the email worker.');
    $limit = max(1, min(100, $limit));
    $now = teacher_attendance_now_sql();
    $pdo->prepare("UPDATE gate_attendance_email_notifications SET delivery_status = 'pending', updated_at = ? WHERE delivery_status = 'processing' AND updated_at < DATE_SUB(?, INTERVAL 15 MINUTE)")->execute([$now, $now]);
    $select = $pdo->prepare("SELECT id FROM gate_attendance_email_notifications WHERE delivery_status = 'pending' AND available_at <= ? ORDER BY id LIMIT {$limit}");
    $select->execute([$now]);
    $ids = array_map('intval', $select->fetchAll(PDO::FETCH_COLUMN));
    $stats = ['sent' => 0, 'retrying' => 0, 'failed' => 0, 'skipped' => 0];
    foreach ($ids as $id) {
        $pdo->beginTransaction();
        $rowQuery = $pdo->prepare("SELECT n.*, c.is_active, c.arrival_notices, c.verified_at, c.verification_token_hash FROM gate_attendance_email_notifications n JOIN learner_guardian_email_contacts c ON c.id = n.guardian_contact_id WHERE n.id = ? AND n.delivery_status = 'pending' FOR UPDATE");
        $rowQuery->execute([$id]);
        $row = $rowQuery->fetch();
        if (!$row) { $pdo->rollBack(); continue; }
        $purposeData = json_decode(qr_attendance_decrypt((string)$row['payload_ciphertext']), true);
        $isVerify = (string)$row['template_key'] === 'guardian_verify';
        $isEligible = (int)$row['is_active'] === 1 && ($isVerify
            ? is_array($purposeData) && isset($purposeData['token']) && hash_equals((string)$row['verification_token_hash'], hash('sha256', (string)$purposeData['token']))
            : (int)$row['arrival_notices'] === 1 && $row['verified_at'] !== null);
        if (!$isEligible || !is_array($purposeData)) {
            $pdo->prepare("UPDATE gate_attendance_email_notifications SET delivery_status = 'failed', error_detail = 'contact_disabled_or_verification_replaced', updated_at = ? WHERE id = ?")->execute([$now, $id]);
            $pdo->commit();
            $stats['skipped']++;
            continue;
        }
        $claim = $pdo->prepare("UPDATE gate_attendance_email_notifications SET delivery_status = 'processing', attempts = attempts + 1, updated_at = ? WHERE id = ? AND delivery_status = 'pending'");
        $claim->execute([$now, $id]);
        $attempt = (int)$row['attempts'] + 1;
        $pdo->commit();

        $recipient = qr_attendance_decrypt((string)$row['recipient_ciphertext']);
        $payload = json_decode(qr_attendance_decrypt((string)$row['payload_ciphertext']), true);
        $requestBody = json_encode(['from' => $settings['from_name'] . ' <' . $settings['from_email'] . '>', 'to' => [$recipient], 'subject' => (string)($payload['subject'] ?? 'School arrival notice'), 'text' => (string)($payload['text'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $settings['api_key'], 'Content-Type: application/json', 'Idempotency-Key: ischool-qr-attendance-' . $id], CURLOPT_POSTFIELDS => $requestBody]);
        $responseBody = curl_exec($ch);
        $statusCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        $response = is_string($responseBody) ? json_decode($responseBody, true) : null;
        $sent = $statusCode >= 200 && $statusCode < 300 && is_array($response) && !empty($response['id']);
        $now = teacher_attendance_now_sql();
        if ($sent) {
            $pdo->prepare("UPDATE gate_attendance_email_notifications SET delivery_status = 'sent', provider_message_id = ?, error_detail = NULL, sent_at = ?, updated_at = ? WHERE id = ? AND delivery_status = 'processing'")->execute([(string)$response['id'], $now, $now, $id]);
            $stats['sent']++;
        } else {
            $error = mb_substr($curlError !== '' ? $curlError : ('provider_http_' . $statusCode), 0, 500);
            $retry = $attempt < 5 && ($statusCode === 0 || $statusCode === 408 || $statusCode === 429 || $statusCode >= 500);
            $delay = [1 => 60, 2 => 300, 3 => 1800, 4 => 7200][$attempt] ?? 86400;
            if ($retry) {
                $update = $pdo->prepare("UPDATE gate_attendance_email_notifications SET delivery_status = 'pending', available_at = DATE_ADD(?, INTERVAL ? SECOND), error_detail = ?, updated_at = ? WHERE id = ? AND delivery_status = 'processing'");
                $update->execute([$now, $delay, $error, $now, $id]);
                $stats['retrying']++;
            } else {
                $pdo->prepare("UPDATE gate_attendance_email_notifications SET delivery_status = 'failed', error_detail = ?, updated_at = ? WHERE id = ? AND delivery_status = 'processing'")->execute([$error, $now, $id]);
                $stats['failed']++;
            }
        }
    }
    return $stats;
}
