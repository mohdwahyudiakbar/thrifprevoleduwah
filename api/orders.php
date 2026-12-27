<?php
require_once __DIR__ . '/config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    require_admin();
    $stmt = $pdo->query(
        'SELECT o.id, o.order_code, o.member_id, COALESCE(m.full_name, \'Anggota dihapus\') AS member_name,
                o.payment_method, o.total_amount, o.status, o.created_at,
                (SELECT GROUP_CONCAT(p.title ORDER BY oi.id SEPARATOR ", ")
                 FROM order_items oi
                 JOIN products p ON p.id = oi.product_id
                 WHERE oi.order_id = o.id) AS item_names
         FROM orders o
         LEFT JOIN members m ON m.id = o.member_id
         ORDER BY o.id DESC'
    );
    api_json(['ok' => true, 'orders' => $stmt->fetchAll()]);
}

if ($method !== 'POST') {
    api_json(['ok' => false, 'error' => 'Method tidak diizinkan'], 405);
}

$input = api_input();
if (($input['action'] ?? '') === 'cancel') {
    require_admin();

    $orderId = (int) ($input['order_id'] ?? 0);
    $refundConfirmed = ($input['refund_confirmed'] ?? false) === true;
    if ($orderId <= 0) {
        api_json(['ok' => false, 'error' => 'ID pesanan tidak valid'], 400);
    }

    try {
        $pdo->beginTransaction();

        $orderStmt = $pdo->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE');
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch();
        if (!$order) {
            $pdo->rollBack();
            api_json(['ok' => false, 'error' => 'Pesanan tidak ditemukan'], 404);
        }
        if (!in_array($order['status'], ['pending', 'paid'], true)) {
            $pdo->rollBack();
            api_json(['ok' => false, 'error' => 'Pesanan ini sudah dibatalkan'], 409);
        }
        if ($order['status'] === 'paid' && !$refundConfirmed) {
            $pdo->rollBack();
            api_json(['ok' => false, 'error' => 'Konfirmasi refund manual sebelum membatalkan pesanan yang sudah dibayar'], 400);
        }

        $itemStmt = $pdo->prepare(
            'SELECT product_id, SUM(qty) AS quantity
             FROM order_items
             WHERE order_id = ?
             GROUP BY product_id
             ORDER BY product_id'
        );
        $itemStmt->execute([$orderId]);
        $productStmt = $pdo->prepare(
            'SELECT id, stock, status, is_archived
             FROM products
             WHERE id = ?
             FOR UPDATE'
        );
        $updateProduct = $pdo->prepare('UPDATE products SET stock = ?, status = ? WHERE id = ?');

        foreach ($itemStmt->fetchAll() as $item) {
            $productStmt->execute([(int) $item['product_id']]);
            $product = $productStmt->fetch();
            if (!$product) {
                throw new RuntimeException('Order item references a missing product.');
            }

            $currentStock = (int) $product['stock'];
            $restoredStock = $currentStock + (int) $item['quantity'];
            $status = $product['status'];
            if (
                $status === 'sold' &&
                $currentStock === 0 &&
                $restoredStock > 0 &&
                (int) $product['is_archived'] === 0
            ) {
                $status = 'available';
            }
            $updateProduct->execute([$restoredStock, $status, (int) $product['id']]);
        }

        $cancelStmt = $pdo->prepare(
            "UPDATE orders SET status = 'cancelled' WHERE id = ? AND status IN ('pending', 'paid')"
        );
        $cancelStmt->execute([$orderId]);
        if ($cancelStmt->rowCount() !== 1) {
            throw new RuntimeException('Order status changed while cancellation was being processed.');
        }

        $pdo->commit();
        api_json(['ok' => true, 'status' => 'cancelled']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Order cancellation failed: ' . $e->getMessage());
        api_json(['ok' => false, 'error' => 'Gagal membatalkan pesanan'], 500);
    }
}

$memberId = (int) ($_SESSION['uwahco_user']['id'] ?? 0);
if ($memberId <= 0) {
    api_json(['ok' => false, 'error' => 'Masuk sebagai anggota sebelum checkout'], 401);
}

$paymentMethod = strtolower(trim((string) ($input['payment_method'] ?? '')));
$items = $input['items'] ?? [];
$allowedMethods = ['cod'];
if (!in_array($paymentMethod, $allowedMethods, true) || !is_array($items) || count($items) === 0) {
    api_json(['ok' => false, 'error' => 'Data checkout belum lengkap'], 400);
}

try {
    $pdo->beginTransaction();

    $totalAmount = 0.0;
    $resolvedItems = [];
    $prodStmt = $pdo->prepare(
        'SELECT id, title, price, stock, cod_eligible, cod_max_price, is_archived, status
         FROM products WHERE id = ? FOR UPDATE'
    );

    foreach ($items as $item) {
        $pid = (int) ($item['product_id'] ?? 0);
        $qty = (int) ($item['qty'] ?? 0);
        if ($pid <= 0 || $qty <= 0) {
            $pdo->rollBack();
            api_json(['ok' => false, 'error' => 'Item checkout tidak valid'], 400);
        }

        $prodStmt->execute([$pid]);
        $prod = $prodStmt->fetch();
        if (!$prod || (int) $prod['is_archived'] === 1 || $prod['status'] !== 'available') {
            $pdo->rollBack();
            api_json(['ok' => false, 'error' => "Produk #{$pid} tidak tersedia"], 400);
        }
        if ((int) $prod['stock'] < $qty) {
            $pdo->rollBack();
            api_json(['ok' => false, 'error' => "Stok {$prod['title']} tidak mencukupi"], 409);
        }

        $unitPrice = (float) $prod['price'];
        $subtotal = $unitPrice * $qty;
        if (
            $paymentMethod === 'cod' &&
            ((int) $prod['cod_eligible'] !== 1 || $subtotal > (float) $prod['cod_max_price'])
        ) {
            $pdo->rollBack();
            api_json([
                'ok' => false,
                'error' => "Metode COD tidak tersedia untuk {$prod['title']} (cek syarat item & batas harga)",
            ], 422);
        }

        $totalAmount += $subtotal;
        $resolvedItems[] = ['product_id' => $pid, 'qty' => $qty, 'unit_price' => $unitPrice];
    }

    $orderCode = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $status = 'pending';
    $insOrder = $pdo->prepare(
        'INSERT INTO orders (order_code, member_id, payment_method, total_amount, status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $insOrder->execute([$orderCode, $memberId, $paymentMethod, $totalAmount, $status]);
    $orderId = (int) $pdo->lastInsertId();

    $insItem = $pdo->prepare(
        'INSERT INTO order_items (order_id, product_id, qty, unit_price) VALUES (?, ?, ?, ?)'
    );
    $updStock = $pdo->prepare(
        "UPDATE products
         SET stock = stock - ?, status = IF(stock <= 0, 'sold', status)
         WHERE id = ?"
    );
    foreach ($resolvedItems as $resolvedItem) {
        $insItem->execute([
            $orderId,
            $resolvedItem['product_id'],
            $resolvedItem['qty'],
            $resolvedItem['unit_price'],
        ]);
        $updStock->execute([
            $resolvedItem['qty'],
            $resolvedItem['product_id'],
        ]);
    }

    $pdo->commit();
    api_json([
        'ok' => true,
        'order_id' => $orderId,
        'order_code' => $orderCode,
        'total_amount' => $totalAmount,
        'status' => $status,
    ], 201);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Order creation failed: ' . $e->getMessage());
    api_json(['ok' => false, 'error' => 'Gagal memproses pesanan'], 500);
}
