<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    api_json(['ok' => true, 'authenticated' => !empty($_SESSION['uwahco_admin'])]);
}

if ($method !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method tidak diizinkan'], 405);
}

$input = api_input();
if (($input['action'] ?? '') === 'logout') {
    unset($_SESSION['uwahco_admin']);
    session_regenerate_id(true);
    api_json(['ok' => true]);
}

$username = trim((string) ($input['username'] ?? ''));
$password = (string) ($input['password'] ?? '');
$expectedUsername = getenv('ADMIN_USERNAME');
$passwordHash = getenv('ADMIN_PASSWORD_HASH');

if ($expectedUsername === false || $expectedUsername === '' || $passwordHash === false || $passwordHash === '') {
    api_json(['ok' => false, 'error' => 'Konfigurasi login admin belum lengkap'], 503);
}

if ($username === '' || $password === ''
    || !hash_equals($expectedUsername, $username)
    || !password_verify($password, $passwordHash)) {
    api_json(['ok' => false, 'error' => 'Username atau password admin salah'], 401);
}

session_regenerate_id(true);
$_SESSION['uwahco_admin'] = true;
api_json(['ok' => true, 'authenticated' => true]);
