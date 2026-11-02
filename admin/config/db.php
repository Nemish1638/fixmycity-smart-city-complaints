<?php
/**
 * FixMyCity - Managed database connection.
 * Uses DATABASE_URL when hosted by Manus and local DB_* values for local development.
 */
function fmcDatabaseSettings(): array {
    $dsn = getenv('DATABASE_URL');
    if ($dsn) {
        $parts = parse_url($dsn);
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        return [
            'host' => $parts['host'] ?? '127.0.0.1',
            'user' => rawurldecode($parts['user'] ?? ''),
            'pass' => rawurldecode($parts['pass'] ?? ''),
            'name' => ltrim($parts['path'] ?? '', '/'),
            'port' => (int)($parts['port'] ?? 3306),
            'ssl' => array_key_exists('ssl', $query) || getenv('DB_SSL') === '1',
        ];
    }
    return [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
        'name' => getenv('DB_NAME') ?: 'fixmycity',
        'port' => (int)(getenv('DB_PORT') ?: 3306),
        'ssl' => getenv('DB_SSL') === '1',
    ];
}

$fmcDb = fmcDatabaseSettings();
define('DB_HOST', $fmcDb['host']);
define('DB_USER', $fmcDb['user']);
define('DB_PASS', $fmcDb['pass']);
define('DB_NAME', $fmcDb['name']);
define('DB_PORT', $fmcDb['port']);
define('BASE_URL', rtrim(getenv('FIXMYCITY_BASE_URL') ?: '', '/'));
define('UPLOAD_COMPLAINT_DIR', __DIR__ . '/../uploads/complaints/');
define('UPLOAD_RESOLUTION_DIR', __DIR__ . '/../uploads/resolutions/');
define('UPLOAD_COMPLAINT_URL', BASE_URL . '/uploads/complaints/');
define('UPLOAD_RESOLUTION_URL', BASE_URL . '/uploads/resolutions/');
define('AI_SERVICE_URL', rtrim(getenv('AI_SERVICE_URL') ?: '', '/'));

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = mysqli_init();
    if ($fmcDb['ssl']) {
        mysqli_ssl_set($conn, null, null, null, null, null);
    }
    mysqli_real_connect($conn, DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT, null, $fmcDb['ssl'] ? MYSQLI_CLIENT_SSL : 0);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'Database connection is not ready: ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
    http_response_code(503);
    die('Database connection is not ready. Please try again shortly.');
}
