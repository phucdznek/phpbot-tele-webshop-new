<?php
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$productId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($productId <= 0) {
    die("Sản phẩm không hợp lệ.");
}

// Fetch product & check stock
$stmt = $pdo->prepare("
    SELECT p.*, 
           (SELECT COUNT(*) FROM product_accounts pa WHERE pa.product_id = p.id AND pa.is_sold = 0) as stock
    FROM products p WHERE p.id = ? AND p.status = 'active'
");
$stmt->execute([$productId]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product || $product['stock'] <= 0) {
    die("Sản phẩm hiện đang tạm hết hàng !");
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    
    // Validate Email
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Vui lòng nhập Email hợp lệ để nhận Account!';
    } else {
        // Create Order
        $userId = isLoggedIn() ? $_SESSION['user_id'] : null;
        $sessionToken = session_id();
        
        // Fetch Prefix
        $prefixStmt = $pdo->query("SELECT transaction_prefix FROM payment_settings WHERE id = 1");
        $prefix = $prefixStmt->fetchColumn() ?: 'ORDER';
        $code = $prefix . 'W' . strtoupper(substr(md5(uniqid()), 0, 5)); // Add W to differentiate Web Orders
        
        try {
            $insert = $pdo->prepare("
                INSERT INTO orders (user_id, telegram_id, product_id, quantity, price, total_price, payment_method, payment_status, status, transaction_code, order_source, customer_email, web_session_token)
                VALUES (?, NULL, ?, 1, ?, ?, 'qr', 'pending', 'pending', ?, 'web', ?, ?)
            ");
            $insert->execute([
                $userId,
                $productId,
                $product['price'],
                $product['price'],
                $code,
                $email,
                $sessionToken
            ]);
            
            $orderId = $pdo->lastInsertId();
            header("Location: payment.php?id=" . $orderId);
            exit;
        } catch (PDOException $e) {
            $error = 'Lỗi hệ thống khi tạo đơn hàng: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thanh Toán - <?= htmlspecialchars($product['name']) ?></title>
    <link rel="stylesheet" href="assets/css/webshop.css?v=<?= time() ?>">
    <style>
        .checkout-box { max-width: 600px; margin: 50px auto; padding: 30px; }
        .form-group { margin-bottom: 20px; }
        .form-control { width: 100%; padding: 12px; background: rgba(0,0,0,0.5); border: 1px solid var(--neon-gold-dim); color: #fff; font-family: 'Fira Code', monospace; }
        .form-control:focus { outline: none; border-color: var(--neon-gold); box-shadow: 0 0 5px rgba(255,215,0,0.3); }
        .alert { padding: 15px; background: rgba(239,68,68,0.1); border: 1px dashed #ef4444; color: #ef4444; margin-bottom: 20px; }
    </style>
</head>
<body>
    <nav class="web-nav"><div class="container"><a href="index.php" class="logo glitch" data-text="<- QUAY LẠI"><- QUAY LẠI</a></div></nav>
    <main class="container">
        <div class="cyber-card checkout-box">
            <h2 class="text-center mb-8 glitch" data-text="// KHỞI_TẠO_GIAO_DỊCH">// KHỞI_TẠO_GIAO_DỊCH</h2>
            
            <?php if ($error): ?>
                <div class="alert"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div style="border: 1px dashed var(--neon-gold-dim); padding: 20px; margin-bottom: 30px;">
                <h3 style="color: var(--neon-gold); margin-bottom: 10px;">> Sản Phẩm: <?= htmlspecialchars($product['name']) ?></h3>
                <p style="color: var(--text-muted); margin-bottom: 15px;">Mô tả: <?= htmlspecialchars(substr($product['description'], 0, 100)) ?>...</p>
                <div style="display: flex; justify-content: space-between; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 15px;">
                    <span>Tổng Thanh Toán:</span>
                    <strong style="color: #fff; font-size: 1.2rem;"><?= number_format($product['price'], 0, ',', '.') ?> VNĐ</strong>
                </div>
            </div>

            <form method="POST">
                <div class="form-group">
                    <label style="display: block; margin-bottom: 8px; color: var(--neon-gold);">[NHẬP_EMAIL_NHẬN_TÀI_KHOẢN]*</label>
                    <input type="email" name="email" class="form-control" placeholder="example@gmail.com" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    <small style="color: var(--text-muted); margin-top: 8px; display: block;">Email sẽ dùng để gửi cấp lại mớ Backup Account nếu lỡ tắt trình duyệt.</small>
                </div>
                
                <button type="submit" class="btn-cyber text-center" style="width: 100%; font-size: 1.1rem; padding: 15px;">[TIẾN_HÀNH_THANH_TOÁN]</button>
            </form>
        </div>
    </main>
</body>
</html>
