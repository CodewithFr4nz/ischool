<?php
/**
 * DepEd Southern Leyte – Centralized Database and Automated Validation System
 * database.php: the ONE place for settings, the database connection, the secure
 * session, role definitions and the captcha logic.
 *
 * Every page includes it:   require_once __DIR__ . '/database.php';
 * database.sql creates the roles and users tables; dashboard-specific tables remain under redesign.
 */
declare(strict_types=1);

// Block direct visits to this file.
if (realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/* ---------- Configuration ---------- */
const DB_HOST = 'localhost';
const DB_NAME = 'deped_southern_leyte_db';
const DB_USER = 'root';
const DB_PASS = '';

const ROOT_DIR             = __DIR__;
const LOGO                 = 'assets/logo.png';          // Division logo (optional)
const BANNER               = 'assets/images/banner.jpg'; // wide picture below the navbar

const MAX_ATTEMPTS         = 5;    // wrong passwords before ONE account is locked
const IP_MAX_FAILS         = 10;   // failed sign-ins from ONE computer ...
const IP_WINDOW_MINUTES    = 15;   // ... within this many minutes = temporarily blocked
const SESSION_IDLE_SECONDS = 1800; // sign out after 30 minutes without activity
const CAPTCHA_LENGTH       = 5;
const CAPTCHA_TTL_SECONDS  = 300;  // a captcha image is valid for 5 minutes
const CAPTCHA_PER_MINUTE   = 20;   // max captcha images one IP can request per minute

date_default_timezone_set('Asia/Manila');

/* ---------- Roles, tasks and access privileges ----------
 * 'label'  must match roles.role_name in the database (see database.sql)
 * 'folder' is the folder inside /Dashboards that holds this role's dashboard
 * 'signup' false = cannot be chosen on the public Create account form          */
const ROLES = [
    'teacher' => [
        'label'  => 'Teacher',
        'folder' => 'Teachers',
        'signup' => true,
        'desc'   => 'Apply for opportunities, submit permitted school and monthly reports, and coordinate assigned classroom data work.',
        'tasks'  => ['Apply for teaching and promotion opportunities with the requested evidence', 'Submit school and monthly reports for review at your school', 'Assign classroom data tasks to School Personnel and follow the review feedback'],
    ],
    'school_personnel' => [
        'label'  => 'School Personnel',
        'folder' => 'School Personnel',
        'signup' => true,
        'desc'   => 'Apply for non-teaching opportunities and complete school data tasks assigned to your account.',
        'tasks'  => ['Apply for non-teaching and promotion opportunities with the requested evidence', 'Complete school data tasks assigned by Teachers', 'Track task updates and any review feedback on your submissions'],
    ],
    'school_head' => [
        'label'  => 'School Head',
        'folder' => 'School Heads',
        'signup' => true,
        'desc'   => 'Review school submissions and coordinate reports and data work at your school.',
        'tasks'  => ['Review teachers’ school and monthly reports', 'Submit school-level monthly reports and permitted school records', 'Assign classroom data tasks to Teachers and review their responses'],
    ],
];

/* ---------- Secure session ---------- */
function start_secure_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('DEPED_SL_SESSID');
    session_start();
}
start_secure_session();

/* ---------- Database ---------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+08:00'");   // keep NOW() in Philippine time
    return $pdo;
}

function db_schema_is_incomplete(PDOException $ex): bool {
    return in_array((string)$ex->getCode(), ['42S02', '42S22'], true);
}

/* ---------- General helpers ---------- */
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function check_csrf(): bool { return hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? '')); }

/** Real address of the visitor. X-Forwarded-For is ignored on purpose: visitors can fake it. */
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45); }

/** URL prefix of this project, e.g. "/Deped" (works from any sub-folder). */
function base_url(): string {
    static $base = null;
    if ($base !== null) return $base;
    $root   = rtrim(str_replace('\\', '/', ROOT_DIR), '/');
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $depth  = 0;
    if ($root !== '' && stripos($script, $root . '/') === 0) {
        $depth = substr_count(substr($script, strlen($root) + 1), '/');
    }
    $parts = array_values(array_filter(explode('/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), 'strlen'));
    array_pop($parts);                                   // the file name
    $parts = array_slice($parts, 0, max(0, count($parts) - $depth));
    return $base = $parts ? '/' . implode('/', array_map('rawurlencode', $parts)) : '';
}
/** url('style.css') -> "/Deped/style.css". Pass already-encoded paths. */
function url(string $path = ''): string { return base_url() . '/' . ltrim($path, '/'); }

function redirect(string $to): never { header('Location: ' . $to); exit; }

/** One-time message carried to the next page (errors, old form values, which window to open). */
function flash(array $data): void { $_SESSION['flash'] = $data; }

function audit(?int $userId, string $action, ?string $details = null): void {
    try {
        db()->prepare('INSERT INTO audit_logs (user_id, action, details, ip_address, user_agent) VALUES (?,?,?,?,?)')
            ->execute([$userId, $action, $details !== null ? mb_substr($details, 0, 255) : null, client_ip(), substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
    } catch (Throwable $ex) {
        error_log('CDAVS audit: ' . $ex->getMessage());   // never break the page because logging failed
    }
}

/** AES-256-GCM helpers. Localhost creates a protected development key; non-local servers must set APP_ENCRYPTION_KEY. */
function app_encryption_key(): string {
    $appEnv = strtolower(trim((string)getenv('APP_ENV')));
    $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    $host = preg_replace('/:\\d+$/', '', $host) ?? $host;
    $localHost = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
    $encoded = trim((string)getenv('APP_ENCRYPTION_KEY'));
    if ($encoded !== '') {
        $key = base64_decode($encoded, true);
        if ($key !== false && strlen($key) === 32) return $key;
        if (!$localHost || $appEnv === 'production') throw new RuntimeException('APP_ENCRYPTION_KEY must be base64-encoded 32-byte key material.');
        error_log('CDAVS: ignoring an invalid APP_ENCRYPTION_KEY for localhost and using the protected local development key.');
    }

    if ($appEnv === 'production') throw new RuntimeException('Set APP_ENCRYPTION_KEY on the production server.');
    $keyPath = ROOT_DIR . '/storage/.cdavs-local-key';

    if (!is_file($keyPath) && !$localHost && $appEnv !== 'development') {
        throw new RuntimeException('Set APP_ENCRYPTION_KEY on the server, or use localhost for development.');
    }
    if (!is_file($keyPath)) {
        $keyDir = dirname($keyPath);
        if (!is_dir($keyDir) && !mkdir($keyDir, 0700, true)) throw new RuntimeException('Cannot create protected local key storage.');
        $handle = @fopen($keyPath, 'x');
        if ($handle !== false) {
            fwrite($handle, base64_encode(random_bytes(32)) . PHP_EOL);
            fclose($handle);
            @chmod($keyPath, 0600);
        }
    }
    $saved = is_file($keyPath) ? file_get_contents($keyPath) : false;
    $key = is_string($saved) ? base64_decode(trim($saved), true) : false;
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('The protected local development key is missing or invalid.');
    return $key;
}
function encrypt_sensitive(string $plain): array {
    $nonce = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', app_encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) throw new RuntimeException('Sensitive data encryption failed.');
    return ['ciphertext' => $cipher, 'nonce' => $nonce, 'tag' => $tag];
}
function decrypt_sensitive(string $cipher, string $nonce, string $tag): string {
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', app_encryption_key(), OPENSSL_RAW_DATA, $nonce, $tag);
    if ($plain === false) throw new RuntimeException('Sensitive data decryption failed.');
    return $plain;
}
function account_email_hash(string $email): string { return hash_hmac('sha256',mb_strtolower(trim($email)),app_encryption_key()); }
function encrypt_account_email(string $email): array {
    $email=mb_strtolower(trim($email));$enc=encrypt_sensitive($email);$hash=account_email_hash($email);
    return ['hash'=>$hash,'token'=>'vault:'.$hash,'ciphertext'=>$enc['ciphertext'],'nonce'=>$enc['nonce'],'tag'=>$enc['tag']];
}
function account_email(array $row): string {
    if(!empty($row['email_ciphertext'])&&!empty($row['email_nonce'])&&!empty($row['email_tag'])){try{return decrypt_sensitive((string)$row['email_ciphertext'],(string)$row['email_nonce'],(string)$row['email_tag']);}catch(Throwable $ex){error_log('CDAVS email decryption: '.$ex->getMessage());return '';}}
    return (string)($row['email']??'');
}
function submission_private_data(array $submission): array {
    if (!empty($submission['private_data_ciphertext'])) {
        $v=json_decode(decrypt_sensitive((string)$submission['private_data_ciphertext'],(string)$submission['private_data_nonce'],(string)$submission['private_data_tag']),true);
        if(is_array($v))return $v;
    }
    return ['description'=>$submission['description']??null,'payload'=>json_decode((string)($submission['payload_json']??''),true)];
}

/** DB-backed permission grant for the configured roles. */
function user_can(int $userId, string $permission): bool {
    static $cache = [];
    $key = $userId . ':' . $permission;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $st = db()->prepare("SELECT r.role_name, COALESCE(rp.granted,0) AS granted
            FROM users u JOIN roles r ON r.role_id=u.role_id
            LEFT JOIN role_permissions rp ON rp.role_id=r.role_id AND rp.permission_key=?
            WHERE u.user_id=? AND u.account_status='active' AND u.deleted_at IS NULL");
        $st->execute([$permission, $userId]); $r = $st->fetch();
        return $cache[$key] = ($r && (int)$r['granted'] === 1);
    } catch (Throwable $ex) {
        return $cache[$key] = false;
    }
}

/** Role-level access to the public recruitment/application workspace. */
function role_can_use_application_workspace(string $roleKey): bool {
    return in_array($roleKey, ['teacher', 'school_personnel', 'school_head'], true);
}

/** True only while an official's assignment to a vacancy is active. */
function application_review_assigned(int $vacancyId, int $userId): bool {
    if ($vacancyId < 1 || $userId < 1) return false;
    try {
        $st = db()->prepare("SELECT 1 FROM application_review_assignments WHERE vacancy_id=? AND reviewer_id=? AND status='active' LIMIT 1");
        $st->execute([$vacancyId, $userId]);
        return (bool)$st->fetchColumn();
    } catch (Throwable $ex) {
        return false;
    }
}

function active_session_valid(int $userId, string $slot): bool {
    try {
        $st = db()->prepare('SELECT revoked_at FROM active_sessions WHERE user_id=? AND slot_hash=? ORDER BY active_session_id DESC LIMIT 1');
        $st->execute([$userId, hash('sha256', $slot)]); $revoked = $st->fetchColumn();
        return $revoked === null;
    } catch (Throwable $ex) { return false; }
}
function touch_active_session(int $userId, string $slot): void {
    try { db()->prepare('UPDATE active_sessions SET last_seen_at=NOW() WHERE user_id=? AND slot_hash=? AND revoked_at IS NULL')->execute([$userId,hash('sha256',$slot)]); } catch (Throwable $ex) { }
}
function app_setting(string $key, string $fallback = ''): string {
    try { $st=db()->prepare('SELECT setting_value FROM app_settings WHERE setting_key=?');$st->execute([$key]);$v=$st->fetchColumn();return $v===false?$fallback:(string)$v; } catch(Throwable $ex) { return $fallback; }
}
function session_idle_seconds(): int {
    $n=(int)app_setting('session_idle_seconds',(string)SESSION_IDLE_SECONDS);
    return max(60,min(86400,$n));
}
function role_idle_timeout(string $roleKey): int { return $roleKey === 'admin' ? session_idle_seconds() : 0; }

/** Keep the monthly reporting summary synchronized with its latest workflow submission. */
function sync_monthly_report_submission(PDO $pdo, array $submission, string $workflowStatus, ?int $actorId = null, ?string $reason = null, ?array $payloadOverride = null): void {
    if (($submission['submission_type'] ?? '') !== 'monthly_report') return;
    $reportStatus = match ($workflowStatus) {
        'submitted', 'under_review' => 'submitted',
        'returned' => 'returned',
        'approved' => 'validated',
        'rejected' => 'rejected',
        default => null,
    };
    $schoolId = !empty($submission['school_id']) ? (int)$submission['school_id'] : null;
    $period = trim((string)($submission['period'] ?? ''));
    $sourceId = (int)($submission['submission_id'] ?? 0);
    $scopeType = (string)($submission['report_scope_type'] ?? ($schoolId ? 'school' : ''));
    $scopeKey = trim((string)($submission['report_scope_key'] ?? ($schoolId ? 'school:' . $schoolId : '')));
    $scopeLabel = trim((string)($submission['report_scope_label'] ?? ''));
    $scopeDistrict = trim((string)($submission['report_scope_district'] ?? '')) ?: null;
    if ($reportStatus === null || !in_array($scopeType, ['school','district','division'], true) || $scopeKey === '' || !$sourceId || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) return;
    if ($scopeType === 'school' && !$schoolId) return;

    $private = [];
    if (!empty($submission['private_data_ciphertext'])) {
        $private = json_decode(decrypt_sensitive((string)$submission['private_data_ciphertext'], (string)$submission['private_data_nonce'], (string)$submission['private_data_tag']), true) ?: [];
    }
    $payload = $payloadOverride ?? (is_array($private['payload'] ?? null) ? $private['payload'] : json_decode((string)($submission['payload_json'] ?? ''), true));
    if (!is_array($payload)) $payload = [];

    $submittedBy = (int)($submission['submitted_by'] ?? 0);
    $validatedBy = $reportStatus === 'validated' ? $actorId : null;
    $remarks = in_array($workflowStatus, ['returned', 'rejected'], true)
        ? mb_substr(trim((string)$reason), 0, 1000)
        : mb_substr(trim((string)($payload['remarks'] ?? '')), 0, 1000);
    $refreshSubmittedAt = $workflowStatus === 'submitted' ? 1 : 0;
    $teachingValue = $payload['teaching_count'] ?? null;
    $nonTeachingValue = $payload['non_teaching_count'] ?? null;
    $teaching = $teachingValue === null || $teachingValue === '' ? null : max(0, (int)$teachingValue);
    $nonTeaching = $nonTeachingValue === null || $nonTeachingValue === '' ? null : max(0, (int)$nonTeachingValue);
    $sql = "INSERT INTO monthly_reports(school_id,period,scope_type,scope_key,scope_label,scope_district,source_submission_id,status,submitted_by,submitted_at,validated_by,validated_at,teaching_count,non_teaching_count,remarks)
      VALUES(?,?,?,?,?,?,?,?,?,NOW(),?,IF(?='validated',NOW(),NULL),?,?,?)
      ON DUPLICATE KEY UPDATE
        school_id=VALUES(school_id),period=VALUES(period),scope_type=VALUES(scope_type),scope_key=VALUES(scope_key),scope_label=VALUES(scope_label),scope_district=VALUES(scope_district),
        status=VALUES(status),submitted_by=VALUES(submitted_by),submitted_at=IF(?=1,NOW(),submitted_at),validated_by=VALUES(validated_by),validated_at=IF(VALUES(status)='validated',NOW(),NULL),
        teaching_count=VALUES(teaching_count),non_teaching_count=VALUES(non_teaching_count),remarks=VALUES(remarks)";
    $pdo->prepare($sql)->execute([
        $schoolId, $period, $scopeType, $scopeKey, $scopeLabel, $scopeDistrict, $sourceId, $reportStatus, $submittedBy, $validatedBy, $reportStatus, $teaching, $nonTeaching, $remarks,
        $refreshSubmittedAt,
    ]);
}

/** Incorporate an approved submission into its matching central table. */
function apply_approved_submission(PDO $pdo, array $submission, int $actorId): void {
    $private = [];
    if (!empty($submission['private_data_ciphertext'])) {
        $private = json_decode(decrypt_sensitive((string)$submission['private_data_ciphertext'],(string)$submission['private_data_nonce'],(string)$submission['private_data_tag']),true) ?: [];
    }
    $p = is_array($private['payload']??null) ? $private['payload'] : json_decode((string)($submission['payload_json'] ?? ''), true);
    if (!is_array($p)) return;
    if ($submission['submission_type'] === 'personnel_update') {
        $employee = trim((string)($p['employee_id'] ?? '')); $name = trim((string)($p['full_name'] ?? ''));
        $position = trim((string)($p['position'] ?? '')); $school = (int)($submission['school_id'] ?? 0);
        $type = (string)($p['personnel_type'] ?? 'teaching'); $employment = (string)($p['employment_status'] ?? 'permanent');
        if (!$school || $employee === '' || $name === '' || $position === '' || !in_array($type,['teaching','non_teaching'],true) || !in_array($employment,['permanent','temporary','substitute','contractual','other'],true)) return;
        $pii=encrypt_sensitive(json_encode(['birth_date'=>($p['birth_date']??'')?:null,'email'=>($p['email']??'')?:null,'contact_no'=>($p['contact_no']??'')?:null],JSON_UNESCAPED_UNICODE));
        $pdo->prepare("INSERT INTO personnel(employee_id,full_name,sex,birth_date,position,personnel_type,employment_status,school_id,date_hired,email,contact_no,pii_ciphertext,pii_nonce,pii_tag,record_status,created_by,updated_by)
          VALUES(?,?,?,?,?,?,?,?,?,NULL,NULL,?,?,?,'active',?,?) ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),sex=VALUES(sex),birth_date=NULL,position=VALUES(position),personnel_type=VALUES(personnel_type),employment_status=VALUES(employment_status),school_id=VALUES(school_id),date_hired=VALUES(date_hired),email=NULL,contact_no=NULL,pii_ciphertext=VALUES(pii_ciphertext),pii_nonce=VALUES(pii_nonce),pii_tag=VALUES(pii_tag),record_status='active',updated_by=VALUES(updated_by),updated_at=NOW()")
          ->execute([$employee,$name,($p['sex']??'')?:null,null,$position,$type,$employment,$school,($p['date_hired']??'')?:null,$pii['ciphertext'],$pii['nonce'],$pii['tag'],$actorId,$actorId]);
    } elseif ($submission['submission_type'] === 'school_data' && !empty($submission['school_id'])) {
        $pdo->prepare('INSERT INTO school_data(school_id,data_json,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE data_json=VALUES(data_json),updated_by=VALUES(updated_by),updated_at=NOW()')
            ->execute([(int)$submission['school_id'],json_encode($p,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE),$actorId]);
    } elseif ($submission['submission_type'] === 'monthly_report' && !empty($submission['report_scope_key']) && !empty($submission['period'])) {
        sync_monthly_report_submission($pdo, $submission, 'approved', $actorId, null, $p);
    }
}

/* ---------- Roles ---------- */
function role_key(?string $roleName): string {
    foreach (ROLES as $k => $r) if (strcasecmp($r['label'], (string)$roleName) === 0) return $k;
    return '';
}
function configured_roles(): array {
    static $configured = null;
    if ($configured !== null) return $configured;
    $configured = ROLES;
    try {
        $rows = db()->query('SELECT role_key,dashboard_folder,signup_allowed,description FROM role_definitions')->fetchAll();
        foreach ($rows as $row) {
            $key = (string)$row['role_key'];
            if (!isset($configured[$key]) || $configured[$key]['folder'] !== (string)$row['dashboard_folder']) continue;
            $configured[$key]['signup'] = $key !== 'admin' && (int)$row['signup_allowed'] === 1;
            $configured[$key]['desc'] = (string)$row['description'];
        }
    } catch (Throwable $ex) { error_log('CDAVS role definitions: ' . $ex->getMessage()); }
    return $configured;
}
function signup_roles(): array { return array_filter(configured_roles(), fn($r) => $r['signup']); }
function dashboard_url(string $roleKey, string $slot = ''): string {
    $folder = ROLES[$roleKey]['folder'] ?? null;
    if (!$folder) return url('index.php');
    return url('Dashboards/' . rawurlencode($folder) . '/index.php') . ($slot !== '' ? '?s=' . $slot : '');
}
/** Account approval is unavailable until the replacement access workflow is added. */
function manageable_roles(string $actorRole): array {
    return [];
}

/* ---------- Sign in state (several accounts in one browser) ----------
 * Browser cookies are shared by every tab, so one cookie = one PHP session for ALL tabs.
 * To let each tab hold a DIFFERENT account, the session keeps a list of signed-in accounts
 * ("slots"). Every sign-in creates a new slot, and each tab carries its own slot id in the
 * address (?s=...) and in its forms. Signing out removes only that slot.
 *
 *   $_SESSION['accounts'][SLOT] = ['user' => [...], 'last_activity' => timestamp]
 */
const MAX_ACCOUNTS_PER_BROWSER = 8;

/** Slot id sent by this tab (URL or form), or '' when missing or badly formed. */
function slot_from_request(): string {
    $s = $_POST['s'] ?? $_GET['s'] ?? '';
    return is_string($s) && preg_match('/^k[a-f0-9]{32}$/', $s) ? $s : '';
}

/** The slot this request belongs to, or '' when nobody is signed in for it. */
function current_slot(): string {
    $accounts = $_SESSION['accounts'] ?? [];
    $s = slot_from_request();
    if ($s !== '') return isset($accounts[$s]) ? $s : '';
    // Page that does not carry a slot yet: safe only when exactly one account is signed in.
    return count($accounts) === 1 ? (string)array_key_first($accounts) : '';
}

/** Adds an account to the browser's session and returns its new slot id. */
function login_slot(array $user): string {
    $accounts = $_SESSION['accounts'] ?? [];
    uasort($accounts, fn($a, $b) => ($a['last_activity'] ?? 0) <=> ($b['last_activity'] ?? 0));
    while (count($accounts) >= MAX_ACCOUNTS_PER_BROWSER) {
        $oldest=(string)array_key_first($accounts);$oldUser=(int)($accounts[$oldest]['user']['id']??0);
        if($oldUser){try{db()->prepare('UPDATE active_sessions SET revoked_at=COALESCE(revoked_at,NOW()) WHERE user_id=? AND slot_hash=?')->execute([$oldUser,hash('sha256',$oldest)]);}catch(Throwable $ex){}}
        unset($accounts[$oldest]);
    }
    $slot = 'k' . bin2hex(random_bytes(16));
    $accounts[$slot] = ['user' => $user, 'last_activity' => time()];
    $_SESSION['accounts'] = $accounts;
    try {
        db()->prepare('INSERT INTO active_sessions(user_id,session_hash,slot_hash,ip_address,user_agent,last_seen_at) VALUES(?,?,?,?,?,NOW())')
            ->execute([(int)$user['id'], hash('sha256', session_id()), hash('sha256', $slot), client_ip(), substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
    } catch (Throwable $ex) { error_log('CDAVS session registry: ' . $ex->getMessage()); }
    return $slot;
}

/** Hidden input for forms, so a POST stays inside this tab's account. */
function slot_field(): string { $s = current_slot(); return $s !== '' ? '<input type="hidden" name="s" value="' . e($s) . '">' : ''; }

/** Signs out ONE account (default: the one of this tab). Other tabs stay signed in. */
function logout_user(string $slot = ''): void {
    $slot = $slot !== '' ? $slot : current_slot();
    if ($slot !== '' && isset($_SESSION['accounts'][$slot]['user']['id'])) {
        try { db()->prepare('UPDATE active_sessions SET revoked_at=COALESCE(revoked_at,NOW()),last_seen_at=NOW() WHERE user_id=? AND slot_hash=?')
            ->execute([(int)$_SESSION['accounts'][$slot]['user']['id'], hash('sha256', $slot)]); } catch (Throwable $ex) { }
    }
    if ($slot !== '') unset($_SESSION['accounts'][$slot], $_SESSION['admin_flash'][$slot]);
    if (!empty($_SESSION['accounts'])) return;     // someone else is still signed in: keep the session

    $_SESSION = [];                                // last account gone: destroy the whole session
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }
    session_destroy();
    start_secure_session();
}

/** Put at the top of every dashboard. Returns the signed-in user of THIS tab, or sends them away. */
function require_role(string $roleKey): array {
    $home = url('index.php');
    $slot = current_slot();
    if ($slot === '') {
        flash(['modal' => 'login']);
        redirect($home);
    }
    $u = $_SESSION['accounts'][$slot]['user'];

    $idleTimeout = role_idle_timeout((string)$u['role']);
    if ($idleTimeout > 0 && time() - (int)($_SESSION['accounts'][$slot]['last_activity'] ?? 0) > $idleTimeout) {
        logout_user($slot);
        flash(['modal' => 'login', 'notice' => 'You were signed out after 30 minutes of inactivity.']);
        redirect($home);
    }
    $_SESSION['accounts'][$slot]['last_activity'] = time();
    touch_active_session((int)$u['id'], $slot);

    try {   // the account may have been locked or deactivated since sign-in
        $st = db()->prepare('SELECT u.account_status, u.deleted_at, u.must_change_password, r.role_name FROM users u JOIN roles r ON r.role_id=u.role_id WHERE u.user_id = ?');
        $st->execute([$u['id']]);
        $account = $st->fetch();
        if (!$account || $account['account_status'] !== 'active' || $account['deleted_at'] !== null || role_key((string)$account['role_name']) !== (string)$u['role'] || !active_session_valid((int)$u['id'], $slot)) {
            logout_user($slot);
            flash(['modal' => 'login', 'notice' => 'Your account or session is no longer active. Sign in again.']);
            redirect($home);
        }
        if ((int)$account['must_change_password'] === 1 && basename((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) !== 'change_password.php') {
            redirect(url('Auth/change_password.php?s=' . rawurlencode($slot)));
        }
    } catch (Throwable $ex) {
        error_log('CDAVS session check: ' . $ex->getMessage());
        logout_user($slot);
        flash(['modal' => 'login', 'notice' => 'Account security validation is unavailable. Sign in again after the database is available.']);
        redirect($home);
    }

    if ($u['role'] !== $roleKey) redirect(dashboard_url($u['role'], $slot));   // wrong dashboard: send to their own
    return $u;
}

/* ---------- Captcha (stored in the session, no database needed) ---------- */
const CAPTCHA_FORMS    = ['login', 'signup'];
const CAPTCHA_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // no I, O, 0, 1 (easy to confuse)

function captcha_hash(string $salt, string $code): string { return hash('sha256', $salt . '|' . $code); }

/** Create a new challenge for a form, keep only a hash in the session, return the answer so the image can be drawn. */
function captcha_create(string $form): string {
    if (!in_array($form, CAPTCHA_FORMS, true)) throw new InvalidArgumentException('Unknown captcha form');

    // Simple rate limit per browser session
    $now  = time();
    $hits = array_values(array_filter($_SESSION['captcha_hits'] ?? [], fn($t) => $t > $now - 60));
    if (count($hits) >= CAPTCHA_PER_MINUTE) throw new RuntimeException('Too many captcha requests');
    $hits[] = $now;
    $_SESSION['captcha_hits'] = $hits;

    $code = '';
    for ($i = 0; $i < CAPTCHA_LENGTH; $i++) $code .= CAPTCHA_ALPHABET[random_int(0, strlen(CAPTCHA_ALPHABET) - 1)];

    $salt = bin2hex(random_bytes(16));
    $_SESSION['captcha'][$form] = [          // a new image replaces the old one
        'salt'    => $salt,
        'hash'    => captcha_hash($salt, $code),
        'expires' => $now + CAPTCHA_TTL_SECONDS,
    ];
    return $code;
}

/** Check what the person typed. One try per image: it is used up even when the answer is wrong. */
function captcha_verify(string $form, string $answer): bool {
    $c = $_SESSION['captcha'][$form] ?? null;
    unset($_SESSION['captcha'][$form]);
    if (!is_array($c) || (int)($c['expires'] ?? 0) < time()) return false;

    $answer = strtoupper((string)preg_replace('/\s+/', '', $answer));
    return $answer !== '' && hash_equals((string)$c['hash'], captcha_hash((string)$c['salt'], $answer));
}
