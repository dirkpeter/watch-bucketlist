<?php
/**
 * Server check: reports PHP version, settings, extensions, writable folders
 * and the MySQL connection as JSON.
 *
 * This file is a template. The "Server check" workflow replaces the CONFIG
 * placeholder with the DB credentials and a token hash, uploads it under a
 * random name, calls it once and deletes it again. Never deploy it as is.
 */

declare(strict_types=1);

$CFG = /*CONFIG*/ [];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$token = $_SERVER['HTTP_X_CHECK_TOKEN'] ?? '';
if (empty($CFG['token_hash']) || !hash_equals($CFG['token_hash'], hash('sha256', $token))) {
    http_response_code(404);
    exit;
}

function writable_probe(string $dir): array
{
    $real = realpath($dir);
    $result = ['path' => $real ?: $dir, 'exists' => is_dir($dir), 'writable' => false];
    if (!$result['exists']) {
        return $result;
    }
    $probe = rtrim($dir, '/') . '/.write-probe-' . bin2hex(random_bytes(6));
    $ok = @file_put_contents($probe, 'x') === 1;
    if ($ok) {
        @unlink($probe);
    }
    $result['writable'] = $ok;
    return $result;
}

$extensions = [
    // needed
    'pdo', 'pdo_mysql', 'openssl', 'curl', 'mbstring', 'json', 'fileinfo',
    // nice to have
    'intl', 'sodium', 'zip', 'exif', 'mysqli', 'opcache', 'Zend OPcache',
];

$report = [
    'php' => [
        'version' => PHP_VERSION,
        'sapi' => PHP_SAPI,
        'os' => PHP_OS_FAMILY . ' ' . php_uname('r'),
        'int_size' => PHP_INT_SIZE,
    ],
    'ini' => [],
    'extensions' => [],
    'tmdb' => null,
    'paths' => [
        'script_dir' => __DIR__,
        'docroot' => $_SERVER['DOCUMENT_ROOT'] ?? null,
        'docroot_writable' => writable_probe(__DIR__),
        'parent_writable' => writable_probe(dirname(__DIR__)),
        'sys_temp_dir' => sys_get_temp_dir(),
    ],
    'server' => [
        'software' => $_SERVER['SERVER_SOFTWARE'] ?? null,
        'https' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'time_utc' => gmdate('c'),
        'date_default_timezone' => date_default_timezone_get(),
    ],
    'mysql' => null,
];

foreach ([
    'memory_limit', 'upload_max_filesize', 'post_max_size', 'max_execution_time',
    'max_input_time', 'file_uploads', 'allow_url_fopen', 'open_basedir',
    'disable_functions', 'date.timezone', 'session.save_path',
    'session.cookie_secure', 'display_errors', 'error_log', 'default_charset',
] as $key) {
    $report['ini'][$key] = ini_get($key);
}

foreach ($extensions as $ext) {
    $report['extensions'][$ext] = extension_loaded($ext);
}
$report['extensions_all'] = get_loaded_extensions();
sort($report['extensions_all']);

// Outbound HTTPS to TMDB: without a token the API answers 401, which proves it is reachable.
if (function_exists('curl_init')) {
    $ch = curl_init('https://api.themoviedb.org/3/configuration');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_NOBODY => false]);
    $started = microtime(true);
    $ok = curl_exec($ch) !== false;
    $report['tmdb'] = [
        'reachable' => $ok,
        'http_status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
        'ms' => (int) round((microtime(true) - $started) * 1000),
        'error' => $ok ? null : curl_error($ch),
    ];
}

// MySQL
$db = $CFG['db'] ?? [];
$mysql = [
    'host' => $db['host'] ?? null,
    // Diagnostics without revealing values: are the credentials filled in at all?
    'name_set' => ($db['name'] ?? '') !== '',
    'user_set' => ($db['user'] ?? '') !== '',
    'pass_set' => ($db['pass'] ?? '') !== '',
    'connected' => false,
];
if (!extension_loaded('pdo_mysql')) {
    $mysql['error'] = 'pdo_mysql not loaded';
} else {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $db['host'] ?? '', $db['name'] ?? ''),
            $db['user'] ?? '',
            $db['pass'] ?? '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
        $mysql['connected'] = true;
        $row = $pdo->query(
            'SELECT VERSION() AS version, DATABASE() AS db, USER() AS seen_as, CURRENT_USER() AS matched_account, @@character_set_server AS charset_server,
                    @@collation_server AS collation_server, @@character_set_database AS charset_db,
                    @@sql_mode AS sql_mode, @@time_zone AS time_zone, @@system_time_zone AS system_time_zone'
        )->fetch(PDO::FETCH_ASSOC);
        $mysql += $row;
        $mysql['grants'] = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        $mysql['tables'] = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        // Can we create tables with utf8mb4 and InnoDB? (temporary, vanishes with the connection)
        try {
            $pdo->exec('CREATE TEMPORARY TABLE _flimmer_check (id INT PRIMARY KEY, t VARCHAR(10))
                        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec("INSERT INTO _flimmer_check VALUES (1, 'Ä🍿')");
            $mysql['utf8mb4_roundtrip'] =
                $pdo->query('SELECT t FROM _flimmer_check')->fetchColumn() === 'Ä🍿';
        } catch (Throwable $e) {
            $mysql['utf8mb4_roundtrip'] = 'failed: ' . $e->getMessage();
        }
    } catch (Throwable $e) {
        // PDO messages can contain the user name, not the password.
        $mysql['error'] = $e->getMessage();
    }
}
$report['mysql'] = $mysql;

// Client address as PHP sees it behind nginx: the rate limits per IP rely on REMOTE_ADDR
// being the visitor (the workflow compares it with the runner's public address).
$report['client_ip'] = [
    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? null,
    'x_forwarded_for' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
    'x_real_ip' => $_SERVER['HTTP_X_REAL_IP'] ?? null,
    'server_addr' => $_SERVER['SERVER_ADDR'] ?? null,
    'apache_remoteip' => function_exists('apache_get_modules') ? in_array('mod_remoteip', apache_get_modules(), true) : 'unknown (FastCGI)',
];

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
