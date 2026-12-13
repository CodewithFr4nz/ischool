<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';

function app_gemini_api_key_settings(): array
{
    $environmentKey = getenv('GEMINI_API_KEY');
    $environmentKey = $environmentKey !== false ? trim($environmentKey) : '';

    $websiteKeyPath = dirname(__DIR__) . '/private/gemini_api_key.php';
    $websiteKeyValue = is_file($websiteKeyPath) ? require $websiteKeyPath : '';
    $websiteKey = is_string($websiteKeyValue) ? trim($websiteKeyValue) : '';

    $configKey = '';
    $configFile = dirname(__DIR__) . '/private/config.php';
    if (is_file($configFile)) {
        $config = require $configFile;
        $candidate = is_array($config) ? ($config['gemini_api_key'] ?? '') : '';
        $configKey = is_string($candidate) ? trim($candidate) : '';
    }

    if ($environmentKey !== '') {
        $key = $environmentKey;
        $source = 'environment';
    } elseif ($websiteKey !== '') {
        $key = $websiteKey;
        $source = 'website';
    } elseif ($configKey !== '') {
        $key = $configKey;
        $source = 'config';
    } else {
        $key = '';
        $source = '';
    }

    return [
        'key' => $key,
        'source' => $source,
        'website_key_configured' => $websiteKey !== '',
        'environment_key_configured' => $environmentKey !== '',
        'config_key_configured' => $configKey !== '',
    ];
}

function app_gemini_api_key(): string
{
    return (string)app_gemini_api_key_settings()['key'];
}

function app_save_website_gemini_api_key(string $apiKey): void
{
    $apiKey = trim($apiKey);
    if (strlen($apiKey) < 16 || strlen($apiKey) > 512 || preg_match('/\s/', $apiKey)) {
        throw new DomainException('Enter a valid Gemini API key without spaces or line breaks.');
    }

    $privateDirectory = dirname(__DIR__) . '/private';
    $keyPath = $privateDirectory . '/gemini_api_key.php';
    if (!is_dir($privateDirectory) || !is_writable($privateDirectory)) {
        throw new DomainException('The server cannot write to the protected private folder. Ask the server administrator to enable writes for this folder.');
    }

    $written = @file_put_contents($keyPath, "<?php\nreturn " . var_export($apiKey, true) . ";\n", LOCK_EX);
    if ($written === false) {
        throw new DomainException('The Gemini API key could not be saved to the protected private folder.');
    }
    @chmod($keyPath, 0600);
    if (function_exists('opcache_invalidate')) @opcache_invalidate($keyPath, true);
}

function app_remove_website_gemini_api_key(): void
{
    $keyPath = dirname(__DIR__) . '/private/gemini_api_key.php';
    if (!is_file($keyPath)) throw new DomainException('There is no website-saved Gemini key to remove.');
    if (!@unlink($keyPath)) {
        throw new DomainException('The website-saved Gemini key could not be removed. Check the private folder permissions.');
    }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($keyPath, true);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;

    $configFile = dirname(__DIR__) . '/private/config.php';
    $config = is_file($configFile) ? require $configFile : [];
    $hostEnv = getenv('ISCHOOL_DB_HOST');
    $portEnv = getenv('ISCHOOL_DB_PORT');
    $nameEnv = getenv('ISCHOOL_DB_NAME');
    $userEnv = getenv('ISCHOOL_DB_USER');
    $passEnv = getenv('ISCHOOL_DB_PASS');
    $host = $hostEnv !== false && $hostEnv !== '' ? $hostEnv : ($config['host'] ?? '127.0.0.1');
    $port = $portEnv !== false && $portEnv !== '' ? (int)$portEnv : (int)($config['port'] ?? 3306);
    $name = $nameEnv !== false && $nameEnv !== '' ? $nameEnv : ($config['name'] ?? 'ischool_portal');
    $user = $userEnv !== false && $userEnv !== '' ? $userEnv : ($config['user'] ?? 'root');
    $pass = $passEnv !== false ? $passEnv : ($config['pass'] ?? '');
    $charset = $config['charset'] ?? 'utf8mb4';
    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    // Optional CA bundle for hosted MySQL providers that require verified TLS.
    // Store the PEM text in the server environment; local XAMPP connections stay unchanged.
    $sslCaPem = getenv('ISCHOOL_DB_SSL_CA');
    if ($sslCaPem !== false && trim($sslCaPem) !== '') {
        $sslCaPem = str_replace('\\n', "\n", $sslCaPem);
        if (!defined('PDO::MYSQL_ATTR_SSL_CA')) {
            throw new RuntimeException('The PDO MySQL driver is required for a TLS database connection.');
        }

        $caFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'ischool-db-ca-' . substr(hash('sha256', $sslCaPem), 0, 16) . '.pem';
        if (!is_file($caFile) || file_get_contents($caFile) !== $sslCaPem) {
            if (file_put_contents($caFile, $sslCaPem, LOCK_EX) === false) {
                throw new RuntimeException('Could not prepare the database TLS certificate.');
            }
            @chmod($caFile, 0600);
        }

        $options[PDO::MYSQL_ATTR_SSL_CA] = $caFile;
        if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
    }

    $pdo = new PDO($dsn, $user, $pass, $options);
    return $pdo;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('ischool_session');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    if (getenv('ISCHOOL_SESSION_STORE') === 'mysql') {
        require_once __DIR__ . '/mysql_session_handler.php';
        session_set_save_handler(new MySqlSessionHandler(), true);
    }
    session_start();
}

function app_db_ready(): bool
{
    try { db()->query('SELECT 1'); return true; }
    catch (Throwable $e) { return false; }
}
