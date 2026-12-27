<?php
require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    api_json(['ok' => true, 'user' => $_SESSION['uwahco_user'] ?? null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method tidak diizinkan'], 405);
}

$input = api_input();
if (($input['action'] ?? '') === 'logout') {
    unset($_SESSION['uwahco_user']);
    session_regenerate_id(true);
    api_json(['ok' => true]);
}

$email = strtolower(trim((string) ($input['email'] ?? '')));
$password = (string) ($input['password'] ?? '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    api_json(['ok' => false, 'error' => 'Alamat email dan kata sandi wajib valid'], 400);
}

$stmt = $pdo->prepare(
    'SELECT id, full_name, provider, provider_handle, email, phone, shipping_address, role, password_hash
     FROM members
     WHERE email = ?
     LIMIT 1'
);
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || empty($user['password_hash']) || !password_verify($password, $user['password_hash'])) {
    api_json(['ok' => false, 'error' => 'Email atau kata sandi salah'], 401);
}

$sessionUser = [
    'id' => (int) $user['id'],
    'full_name' => $user['full_name'],
    'provider' => $user['provider'],
    'provider_handle' => $user['provider_handle'],
    'shipping_address' => $user['shipping_address'],
    'role' => $user['role'],
];
session_regenerate_id(true);
$_SESSION['uwahco_user'] = $sessionUser;

api_json(['ok' => true, 'user' => $sessionUser]);
