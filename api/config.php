<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$envPath = __DIR__ . '/.env';
if (is_file($envPath) && is_readable($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($name !== '' && getenv($name) === false) {
            putenv($name . '=' . trim($value, "\"'"));
        }
    }
}

$allowedOrigin = rtrim(getenv('FRONTEND_ORIGIN') ?: '', '/');
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($requestOrigin !== '') {
    $expectedOrigin = $allowedOrigin;
    if ($expectedOrigin === '' && isset($_SERVER['HTTP_HOST'])) {
        $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $expectedOrigin = $scheme . '://' . $_SERVER['HTTP_HOST'];
    }

    if ($expectedOrigin === '' || !hash_equals($expectedOrigin, $requestOrigin)) {
        api_json(['ok' => false, 'error' => 'Origin tidak diizinkan'], 403);
    }

    if ($allowedOrigin !== '') {
        header('Access-Control-Allow-Origin: ' . $allowedOrigin);
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    if ($allowedOrigin === '' || $requestOrigin === '' || !hash_equals($allowedOrigin, $requestOrigin)) {
        api_json(['ok' => false, 'error' => 'Origin tidak diizinkan'], 403);
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(204);
    exit;
}

$cookieOptions = [
    'httponly' => true,
    'samesite' => getenv('SESSION_COOKIE_SAMESITE') ?: 'Lax',
    'secure' => (getenv('SESSION_COOKIE_SECURE') === '1')
        || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
];
if (!in_array($cookieOptions['samesite'], ['Strict', 'Lax', 'None'], true)) {
    api_json(['ok' => false, 'error' => 'SESSION_COOKIE_SAMESITE tidak valid'], 500);
}
if ($cookieOptions['samesite'] === 'None' && !$cookieOptions['secure']) {
    api_json(['ok' => false, 'error' => 'Cookie SameSite=None memerlukan SESSION_COOKIE_SECURE=1'], 500);
}
session_set_cookie_params($cookieOptions);
session_start();

function api_json(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_input(): array
{
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);

    return is_array($input) ? $input : $_POST;
}

function require_admin(): void
{
    if (empty($_SESSION['uwahco_admin'])) {
        api_json(['ok' => false, 'error' => 'Akses admin diperlukan'], 403);
    }
}

$host = getenv('DB_HOST');
$port = getenv('DB_PORT');
$db = getenv('DB_NAME');
$user = getenv('DB_USER');
$pass = getenv('DB_PASS');
if ($host === false || $host === '' || $db === false || $db === '' || $user === false || $user === '' || $pass === false) {
    api_json(['ok' => false, 'error' => 'Konfigurasi database belum lengkap'], 503);
}

$port = $port === false || $port === '' ? '3306' : $port;
if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
    api_json(['ok' => false, 'error' => 'DB_PORT harus berupa port database yang valid'], 503);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('Uwah&Co database connection failed: ' . $e->getMessage());
    api_json(['ok' => false, 'error' => 'Koneksi database gagal. Periksa konfigurasi api/.env.'], 500);
}
