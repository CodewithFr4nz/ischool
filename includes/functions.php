<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function current_tab_id(): string
{
    static $tabId = null;
    if ($tabId !== null) return $tabId;

    $candidate = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
        ? ($_POST['_tab'] ?? $_GET['tab'] ?? '')
        : ($_GET['tab'] ?? '');
    if (!is_string($candidate) || !preg_match('/\A[a-f0-9]{32}\z/i', $candidate)) {
        $headerTab = $_SERVER['HTTP_X_CSRF_TAB'] ?? '';
        if (is_string($headerTab)) $candidate = $headerTab;
    }
    $tabId = is_string($candidate) && preg_match('/\A[a-f0-9]{32}\z/i', $candidate)
        ? strtolower($candidate)
        : bin2hex(random_bytes(16));
    return $tabId;
}

function tab_url(string $path): string
{
    if (preg_match('~\A(?:[a-z][a-z0-9+.-]*:|//)~i', $path)) return $path;

    $fragment = '';
    $fragmentPosition = strpos($path, '#');
    if ($fragmentPosition !== false) {
        $fragment = substr($path, $fragmentPosition);
        $path = substr($path, 0, $fragmentPosition);
    }

    if (preg_match('/([?&])tab=[^&]*/', $path)) {
        $path = preg_replace('/([?&])tab=[^&]*/', '$1tab=' . current_tab_id(), $path, 1) ?? $path;
    } else {
        $path .= (str_contains($path, '?') ? '&' : '?') . 'tab=' . current_tab_id();
    }
    return $path . $fragment;
}

function csrf_token(): string
{
    $tabId = current_tab_id();
    if (empty($_SESSION['_tab_csrf'][$tabId])) $_SESSION['_tab_csrf'][$tabId] = bin2hex(random_bytes(32));
    return $_SESSION['_tab_csrf'][$tabId];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_tab" value="' . e(current_tab_id()) . '"><input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function tab_field(): string
{
    return '<input type="hidden" name="tab" value="' . e(current_tab_id()) . '">';
}

function verify_csrf(bool $jsonResponse = false): void
{
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($token) || !hash_equals($_SESSION['_tab_csrf'][current_tab_id()] ?? '', $token)) {
        http_response_code(419);
        if ($jsonResponse) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['error' => 'Your page security token expired. Refresh the page and try again.']);
            exit;
        }
        exit('Your session expired. Go back, refresh the page, and try again.');
    }
}

function current_user(): ?array
{
    $tabId = current_tab_id();
    if (!isset($_SESSION['_tab_users']) || !is_array($_SESSION['_tab_users'])) $_SESSION['_tab_users'] = [];
    if (isset($_SESSION['user']) && is_array($_SESSION['user'])) {
        $_SESSION['_tab_users'][$tabId] = $_SESSION['user'];
        unset($_SESSION['user']);
    }
    $user = $_SESSION['_tab_users'][$tabId] ?? null;
    return is_array($user) ? $user : null;
}

function set_current_user(array $user): void
{
    $_SESSION['_tab_users'][current_tab_id()] = $user;
}

function logout_current_tab(): void
{
    current_user();
    $tabId = current_tab_id();
    unset($_SESSION['_tab_users'][$tabId], $_SESSION['_tab_csrf'][$tabId], $_SESSION['_tab_flash'][$tabId], $_SESSION['_tab_sf1_previews'][$tabId], $_SESSION['_tab_sf1_credentials'][$tabId], $_SESSION['_tab_qr_gate_verification'][$tabId]);
    if (empty($_SESSION['_tab_users'])) unset($_SESSION['_tab_users']);
    if (empty($_SESSION['_tab_csrf'])) unset($_SESSION['_tab_csrf']);
    if (empty($_SESSION['_tab_flash'])) unset($_SESSION['_tab_flash']);
    if (empty($_SESSION['_tab_sf1_previews'])) unset($_SESSION['_tab_sf1_previews']);
    if (empty($_SESSION['_tab_sf1_credentials'])) unset($_SESSION['_tab_sf1_credentials']);
    if (empty($_SESSION['_tab_qr_gate_verification'])) unset($_SESSION['_tab_qr_gate_verification']);
}

function app_user_must_change_password_schema_ready(): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $query = db()->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'must_change_password'");
        $query->execute();
        $ready = (int)$query->fetchColumn() > 0;
    } catch (Throwable) {
        $ready = false;
    }
    return $ready;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) redirect('login.php');

    $mustChangeColumn = app_user_must_change_password_schema_ready() ? 'must_change_password' : '0 AS must_change_password';
    $accountQuery = db()->prepare("SELECT status, {$mustChangeColumn} FROM users WHERE id = ? LIMIT 1");
    $accountQuery->execute([(int)($user['id'] ?? 0)]);
    $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (!$account || (string)$account['status'] !== 'active') {
        logout_current_tab();
        redirect('login.php');
    }
    $user['must_change_password'] = (int)($account['must_change_password'] ?? 0);
    set_current_user($user);

    if (!empty($user['must_change_password']) && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'account_settings.php') {
        redirect('account_settings.php?section=security&force=1');
    }

    if (in_array((string)($user['role'] ?? ''), ['teacher', 'school_head', 'subject_coordinator', 'gate_guard'], true)) {
        $userId = (int)($user['id'] ?? 0);
        $now = time();
        if ($userId > 0) {
            if (!isset($_SESSION['_user_presence_last_write']) || !is_array($_SESSION['_user_presence_last_write'])) {
                $_SESSION['_user_presence_last_write'] = [];
            }
            $lastWrite = (int)($_SESSION['_user_presence_last_write'][$userId] ?? 0);
            if ($now - $lastWrite >= 30) {
                $_SESSION['_user_presence_last_write'][$userId] = $now;
                try {
                    $presence = db()->prepare(
                        'INSERT INTO user_presence (user_id, last_seen_at) VALUES (?, ?) '
                        . 'ON DUPLICATE KEY UPDATE last_seen_at = VALUES(last_seen_at)'
                    );
                    $presence->execute([$userId, $now]);
                } catch (Throwable) {
                    // Presence tracking is optional until database/migrate_user_presence.sql is applied.
                }
            }
        }
    }

    return $user;
}

function current_portal_admin(): ?array
{
    $tabId = current_tab_id();
    if (!isset($_SESSION['_tab_admins']) || !is_array($_SESSION['_tab_admins'])) $_SESSION['_tab_admins'] = [];
    $admin = $_SESSION['_tab_admins'][$tabId] ?? null;
    return is_array($admin) ? $admin : null;
}

function set_current_portal_admin(array $admin): void
{
    $_SESSION['_tab_admins'][current_tab_id()] = $admin;
}

function logout_current_portal_admin(): void
{
    $tabId = current_tab_id();
    unset($_SESSION['_tab_admins'][$tabId]);
    if (empty($_SESSION['_tab_admins'])) unset($_SESSION['_tab_admins']);
}

function require_portal_admin(): array
{
    $admin = current_portal_admin();
    if (!$admin) redirect('login.php');

    $query = db()->prepare('SELECT id, username, is_active, must_change_password FROM portal_admins WHERE id = ? LIMIT 1');
    $query->execute([(int)($admin['id'] ?? 0)]);
    $record = $query->fetch();
    if (!$record || !(bool)$record['is_active']) {
        logout_current_portal_admin();
        redirect('login.php');
    }
    set_current_portal_admin($record);
    return $record;
}

function redirect(string $path): void
{
    header('Location: ' . tab_url($path));
    exit;
}

function flash(string $key, ?string $message = null): ?string
{
    $tabId = current_tab_id();
    if ($message !== null) { $_SESSION['_tab_flash'][$tabId][$key] = $message; return null; }
    $value = $_SESSION['_tab_flash'][$tabId][$key] ?? null;
    unset($_SESSION['_tab_flash'][$tabId][$key]);
    return $value;
}

function role_label(string $role): string
{
    return match ($role) {
        'school_head' => 'School head', 'subject_coordinator' => 'Subject coordinator', 'gate_guard' => 'Gate guard', 'teacher' => 'Teacher', default => 'Learner'
    };
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $result = '';
    foreach (array_slice($parts, 0, 2) as $part) $result .= mb_strtoupper(mb_substr($part, 0, 1));
    return $result ?: 'U';
}

function format_money(float|int|string|null $amount): string
{
    return '₱' . number_format((float)$amount, 2);
}

function regenerate_assessment_items(PDO $pdo, int $assessmentId, string $topic, string $objectivesText, float $totalPoints): void
{
    $builderColumnCheck = $pdo->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    $builderColumnCheck->execute(['assessment_items', 'generation_source']);
    $assessmentBuilderReady = (bool)$builderColumnCheck->fetchColumn();
    $builderColumnCheck->closeCursor();
    if ($assessmentBuilderReady) {
        $manualItems = $pdo->prepare("SELECT COUNT(*) FROM assessment_items WHERE assessment_id = ? AND generation_source IN ('manual','gemini')");
        $manualItems->execute([$assessmentId]);
        if ((int)$manualItems->fetchColumn() > 0) return;
    }
    $parts = preg_split('/[\r\n]+|(?<=[.!?])\s+/u', trim($objectivesText)) ?: [];
    $objectives = array_values(array_filter(array_map('trim', $parts)));
    if (!$objectives) $objectives = [$topic];
    $prompts = [
        ['In your own words, explain "' . $topic . '" using a key idea from the lesson.', 'understand'],
        ['Apply the learning objective to a familiar example. What happens, and why?', 'apply'],
        ['Identify one detail that supports the objective and explain why it matters.', 'analyze'],
        ['Compare two ideas related to "' . $topic . '". How are they alike or different?', 'analyze'],
        ['Create an example that demonstrates the learning objective and explain your reasoning.', 'create'],
    ];
    $pdo->prepare('DELETE FROM assessment_items WHERE assessment_id = ?')->execute([$assessmentId]);
    $pointsPerItem = round($totalPoints / count($prompts), 2);
    $insert = $pdo->prepare('INSERT INTO assessment_items (assessment_id, item_order, prompt, objective_focus, cognitive_level, points) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($prompts as $index => [$prompt, $level]) {
        $points = $index === count($prompts) - 1 ? $totalPoints - ($pointsPerItem * (count($prompts) - 1)) : $pointsPerItem;
        $insert->execute([$assessmentId, $index + 1, $prompt, $objectives[$index % count($objectives)], $level, number_format($points, 2, '.', '')]);
    }
}
