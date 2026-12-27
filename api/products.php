<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $isAdmin = !empty($_SESSION['uwahco_admin']);
    $where = $isAdmin ? 'WHERE is_archived = 0' : "WHERE is_archived = 0 AND status = 'available'";
    $stmt = $pdo->query(
        'SELECT id, sku, title AS judul, brand, category AS kategori,
                condition_grade AS kondisi, tag_size AS ukuranTag,
                length_cm AS panjang, width_cm AS lebar, notes AS minus,
                price AS harga, stock, status, cod_eligible, cod_max_price,
                photo_path AS foto, updated_at
         FROM products ' . $where . ' ORDER BY id DESC'
    );
    api_json(['ok' => true, 'products' => $stmt->fetchAll()]);
}

if ($method !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method tidak diizinkan'], 405);
}
require_admin();

$action = (string) ($_POST['action'] ?? 'save');
$id = (int) ($_POST['id'] ?? 0);

if ($action === 'archive') {
    if ($id <= 0) {
        api_json(['ok' => false, 'error' => 'ID produk tidak valid'], 400);
    }
    $stmt = $pdo->prepare('UPDATE products SET is_archived = 1 WHERE id = ?');
    $stmt->execute([$id]);
    api_json(['ok' => true]);
}

if ($action === 'status') {
    $status = (string) ($_POST['status'] ?? '');
    if ($id <= 0 || !in_array($status, ['available', 'sold'], true)) {
        api_json(['ok' => false, 'error' => 'Status produk tidak valid'], 400);
    }
    $stock = $status === 'available' ? 1 : 0;
    $stmt = $pdo->prepare('UPDATE products SET status = ?, stock = ? WHERE id = ? AND is_archived = 0');
    $stmt->execute([$status, $stock, $id]);
    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_archived = 0');
        $check->execute([$id]);
        if (!$check->fetch()) {
            api_json(['ok' => false, 'error' => 'Produk tidak ditemukan'], 404);
        }
    }
    api_json(['ok' => true]);
}

$title = trim((string) ($_POST['title'] ?? ''));
$brand = trim((string) ($_POST['brand'] ?? ''));
$category = trim((string) ($_POST['category'] ?? 'Preloved'));
$condition = trim((string) ($_POST['condition_grade'] ?? 'Preloved Good'));
$tagSize = trim((string) ($_POST['tag_size'] ?? ''));
$length = ($_POST['length_cm'] ?? '') !== '' ? (float) $_POST['length_cm'] : null;
$width = ($_POST['width_cm'] ?? '') !== '' ? (float) $_POST['width_cm'] : null;
$notes = trim((string) ($_POST['notes'] ?? ''));
$price = (float) ($_POST['price'] ?? 0);
$stock = max(0, (int) ($_POST['stock'] ?? 1));
$status = (string) ($_POST['status'] ?? 'available');
$codEligible = isset($_POST['cod_eligible']) ? (int) ((bool) $_POST['cod_eligible']) : 1;
$codMaxPrice = (float) ($_POST['cod_max_price'] ?? 500000);

if (
    $title === '' || $brand === '' || $tagSize === '' || $notes === '' ||
    $price <= 0 || !in_array($status, ['available', 'sold'], true)
) {
    api_json(['ok' => false, 'error' => 'Nama, brand, ukuran, catatan kondisi, harga, dan status produk wajib valid'], 400);
}

$photoPath = trim((string) ($_POST['existing_photo'] ?? '')) ?: null;
if ($photoPath !== null && (strpos($photoPath, 'uploads/') !== 0 || strpos($photoPath, '..') !== false)) {
    api_json(['ok' => false, 'error' => 'Path foto produk tidak valid'], 400);
}

if (isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
    if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK || $_FILES['photo']['size'] > 2 * 1024 * 1024) {
        api_json(['ok' => false, 'error' => 'Foto gagal diunggah atau melebihi 2 MB'], 400);
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['photo']['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extensions[$mime])) {
        api_json(['ok' => false, 'error' => 'Foto harus JPG, PNG, atau WebP'], 400);
    }

    $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        api_json(['ok' => false, 'error' => 'Folder uploads tidak dapat dibuat'], 500);
    }
    $fileName = 'prod_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $fileName)) {
        api_json(['ok' => false, 'error' => 'Foto gagal disimpan'], 500);
    }
    $photoPath = 'uploads/' . $fileName;
}

if ($id > 0) {
    $stmt = $pdo->prepare(
        'UPDATE products
         SET title = ?, brand = ?, category = ?, condition_grade = ?, tag_size = ?,
             length_cm = ?, width_cm = ?, notes = ?, price = ?, stock = ?,
             status = ?, cod_eligible = ?, cod_max_price = ?, photo_path = ?
         WHERE id = ? AND is_archived = 0'
    );
    $stmt->execute([
        $title, $brand, $category, $condition, $tagSize, $length, $width, $notes,
        $price, $stock, $status, $codEligible, $codMaxPrice, $photoPath, $id,
    ]);
    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_archived = 0');
        $check->execute([$id]);
        if (!$check->fetch()) {
            api_json(['ok' => false, 'error' => 'Produk tidak ditemukan'], 404);
        }
    }
    api_json(['ok' => true, 'id' => $id, 'photo_path' => $photoPath]);
}

$sku = trim((string) ($_POST['sku'] ?? ''));
if ($sku === '') {
    $sku = 'UWAH-' . strtoupper(bin2hex(random_bytes(4)));
}
$stmt = $pdo->prepare(
    'INSERT INTO products
        (sku, title, brand, category, condition_grade, tag_size, length_cm, width_cm,
         notes, price, stock, status, cod_eligible, cod_max_price, photo_path)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$stmt->execute([
    $sku, $title, $brand, $category, $condition, $tagSize, $length, $width, $notes,
    $price, $stock, $status, $codEligible, $codMaxPrice, $photoPath,
]);
api_json(['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'photo_path' => $photoPath], 201);
