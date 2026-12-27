<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_admin();
    $stmt = $pdo->query(
        'SELECT id, full_name, provider, provider_handle, email, phone, shipping_address, role, created_at
         FROM members
         ORDER BY id DESC'
    );
    api_json(['ok' => true, 'members' => $stmt->fetchAll()]);
}

$input = api_input();

if ($method === 'POST') {
    $fullName = trim((string) ($input['full_name'] ?? ''));
    $provider = strtolower(trim((string) ($input['provider'] ?? 'email')));
    $allowedProviders = ['email', 'phone', 'google', 'facebook', 'whatsapp', 'telegram'];
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $phone = trim((string) ($input['phone'] ?? '')) ?: null;
    $handle = strtolower(trim((string) ($input['provider_handle'] ?? $email)));
    $address = trim((string) ($input['shipping_address'] ?? '')) ?: null;
    $password = (string) ($input['password'] ?? '');

    if (!in_array($provider, $allowedProviders, true)) {
        api_json(['ok' => false, 'error' => 'Metode pendaftaran tidak valid'], 400);
    }

    if ($provider === 'email') {
        $handle = $email;
    } elseif ($handle === '') {
        $handle = $provider === 'google' ? (string) $email : (string) $phone;
    }
    if (
        $fullName === '' || $handle === '' || strlen($password) < 6 ||
        ($provider === 'email' && !filter_var($email, FILTER_VALIDATE_EMAIL))
    ) {
        api_json(['ok' => false, 'error' => 'Nama, email yang valid, dan kata sandi minimal 6 karakter wajib diisi'], 400);
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO members
                (full_name, provider, provider_handle, email, phone, shipping_address, password_hash)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $fullName,
            $provider,
            $handle,
            $email,
            $phone,
            $address,
            password_hash($password, PASSWORD_DEFAULT),
        ]);

        $sessionUser = [
            'id' => (int) $pdo->lastInsertId(),
            'full_name' => $fullName,
            'provider' => $provider,
            'provider_handle' => $handle,
            'shipping_address' => $address,
            'role' => 'member',
        ];
        session_regenerate_id(true);
        $_SESSION['uwahco_user'] = $sessionUser;
        api_json(['ok' => true, 'user' => $sessionUser], 201);
    } catch (PDOException $e) {
        if (($e->errorInfo[0] ?? '') === '23000') {
            api_json(['ok' => false, 'error' => 'Akun dengan email, nomor, atau identitas tersebut sudah terdaftar'], 409);
        }
        error_log('Member registration failed: ' . $e->getMessage());
        api_json(['ok' => false, 'error' => 'Gagal menyimpan member'], 500);
    }
}

if ($method === 'PUT' || $method === 'DELETE') {
    require_admin();
    $id = (int) ($input['id'] ?? 0);
    if ($id <= 0) {
        api_json(['ok' => false, 'error' => 'ID member tidak valid'], 400);
    }

    if ($method === 'DELETE') {
        try {
            $pdo->beginTransaction();

            $memberStmt = $pdo->prepare('SELECT id FROM members WHERE id = ? FOR UPDATE');
            $memberStmt->execute([$id]);
            if (!$memberStmt->fetch()) {
                $pdo->rollBack();
                api_json(['ok' => false, 'error' => 'Member tidak ditemukan'], 404);
            }

            $activeOrderStmt = $pdo->prepare(
                "SELECT id FROM orders
                 WHERE member_id = ? AND status IN ('pending', 'paid')
                 LIMIT 1
                 FOR UPDATE"
            );
            $activeOrderStmt->execute([$id]);
            if ($activeOrderStmt->fetch()) {
                $pdo->rollBack();
                api_json(['ok' => false, 'error' => 'Member masih memiliki pesanan yang belum diselesaikan'], 409);
            }

            $stmt = $pdo->prepare('DELETE FROM members WHERE id = ?');
            $stmt->execute([$id]);
            $pdo->commit();
            api_json(['ok' => true]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (($e->errorInfo[1] ?? null) === 1451) {
                api_json([
                    'ok' => false,
                    'error' => 'Skema database belum mendukung penghapusan anggota dengan riwayat pesanan. Jalankan migrasi api/migrate-order-member-retention.sql',
                ], 409);
            }
            error_log('Member deletion failed: ' . $e->getMessage());
            api_json(['ok' => false, 'error' => 'Gagal menghapus member'], 500);
        }
    }

    $fullName = trim((string) ($input['full_name'] ?? ''));
    $provider = strtolower(trim((string) ($input['provider'] ?? '')));
    $handle = trim((string) ($input['provider_handle'] ?? ''));
    $email = strtolower(trim((string) ($input['email'] ?? ''))) ?: null;
    $phone = trim((string) ($input['phone'] ?? '')) ?: null;
    $address = trim((string) ($input['shipping_address'] ?? '')) ?: null;
    $password = (string) ($input['password'] ?? '');
    if (
        $fullName === '' || $handle === '' ||
        !in_array($provider, ['email', 'phone', 'google', 'facebook', 'whatsapp', 'telegram'], true) ||
        ($provider === 'email' && $email === null) ||
        ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) ||
        ($password !== '' && (strlen($password) < 6 || $email === null))
    ) {
        api_json([
            'ok' => false,
            'error' => $password !== '' && $email === null
                ? 'Atur email login terlebih dahulu sebelum mengubah kata sandi'
                : 'Data member tidak valid',
        ], 400);
    }
    if ($provider === 'email') {
        $handle = $email;
    }

    try {
        $sql = 'UPDATE members
                SET full_name = ?, provider = ?, provider_handle = ?, email = ?, phone = ?, shipping_address = ?';
        $params = [$fullName, $provider, $handle, $email, $phone, $address];
        if ($password !== '') {
            $sql .= ', password_hash = ?';
            $params[] = password_hash($password, PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE id = ?';
        $params[] = $id;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT id FROM members WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetch()) {
                api_json(['ok' => false, 'error' => 'Member tidak ditemukan'], 404);
            }
        }

        if ((int) ($_SESSION['uwahco_user']['id'] ?? 0) === $id) {
            $_SESSION['uwahco_user'] = [
                'id' => $id,
                'full_name' => $fullName,
                'provider' => $provider,
                'provider_handle' => $handle,
                'shipping_address' => $address,
                'role' => 'member',
            ];
        }
        api_json(['ok' => true]);
    } catch (PDOException $e) {
        if (($e->errorInfo[0] ?? '') === '23000') {
            api_json(['ok' => false, 'error' => 'Email, nomor, atau identitas tersebut sudah dipakai akun lain'], 409);
        }
        error_log('Member update failed: ' . $e->getMessage());
        api_json(['ok' => false, 'error' => 'Gagal memperbarui member'], 500);
    }
}

api_json(['ok' => false, 'error' => 'Method tidak diizinkan'], 405);
