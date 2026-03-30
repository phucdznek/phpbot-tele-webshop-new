<?php
session_start();
require_once __DIR__ . '/config/db.php';

$orderId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($orderId <= 0) {
    die("Đơn hàng không hợp lệ.");
}

// Lấy thông tin đơn hàng
$stmt = $pdo->prepare("
    SELECT o.*, p.name as product_name
    FROM orders o
    JOIN products p ON o.product_id = p.id
    WHERE o.id = ?
");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    die("Không tìm thấy đơn hàng.");
}

// Nếu đã thanh toán, chuyển thẳng sang success
if ($order['payment_status'] === 'completed') {
    header("Location: success.php?id=" . $orderId);
    exit;
}

// Lấy cài đặt ngân hàng
$settingsStmt = $pdo->query("SELECT * FROM payment_settings WHERE id = 1");
$bankSettings = $settingsStmt->fetch(PDO::FETCH_ASSOC) ?: [
    'bank_name' => 'MBBank',
    'account_number' => '',
    'account_holder' => ''
];

// Tạo QR Code
$amount = $order['total_price'];
$content = $order['transaction_code'];
$qrUrl = "https://img.vietqr.io/image/" . urlencode(trim($bankSettings['bank_name'])) . "-" . urlencode(trim($bankSettings['account_number'])) . "-compact2.jpg?amount=" . $amount . "&addInfo=" . urlencode($content) . "&accountName=" . urlencode(trim($bankSettings['account_holder']));

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thanh Toán - <?= htmlspecialchars($order['product_name']) ?></title>
    <link rel="stylesheet" href="assets/css/webshop.css?v=<?= time() ?>">
    <style>
        .payment-box { max-width: 600px; margin: 40px auto; padding: 30px; text-align: center; }
        .qr-container { padding: 15px; background: #fff; display: inline-block; border-radius: 8px; margin: 20px 0; }
        .qr-container img { max-width: 300px; width: 100%; height: auto; }
        .info-row { display: flex; justify-content: space-between; border-bottom: 1px dotted var(--neon-gold-dim); padding: 10px 0; text-align: left; }
        .info-label { color: var(--text-muted); }
        .info-value { color: var(--neon-gold); font-weight: bold; }
        
        .loader {
            display: inline-block;
            width: 20px; height: 20px;
            border: 3px solid rgba(255,215,0,0.3);
            border-radius: 50%;
            border-top-color: var(--neon-gold);
            animation: spin 1s ease-in-out infinite;
            vertical-align: middle; margin-right: 10px;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
    </style>
</head>
<body>
    <nav class="web-nav"><div class="container"><a href="index.php" class="logo glitch" data-text="<- TRANG CHỦ"><- TRANG CHỦ</a></div></nav>
    <main class="container">
        <div class="cyber-card payment-box">
            <h2 class="glitch" data-text="QUÉT MÃ THANH TOÁN" style="color: #fff; margin-bottom: 10px;">QUÉT MÃ THANH TOÁN</h2>
            <p style="color: var(--text-muted); font-size: 0.9rem;">Hệ thống sẽ tự động gửi tài khoản sau khi nhận được chuyển khoản.</p>
            
            <div class="qr-container">
                <img src="<?= htmlspecialchars($qrUrl) ?>" alt="QR Code Thanh Toán">
            </div>

            <div style="background: rgba(0,0,0,0.5); padding: 15px; border-radius: 5px; margin-bottom: 20px;">
                <div class="info-row">
                    <span class="info-label">Ngân hàng:</span>
                    <span class="info-value" style="color: #fff;"><?= htmlspecialchars($bankSettings['bank_name']) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Số tài khoản:</span>
                    <span class="info-value" style="color: #fff;"><?= htmlspecialchars($bankSettings['account_number']) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Chủ tài khoản:</span>
                    <span class="info-value" style="color: #fff;"><?= htmlspecialchars($bankSettings['account_holder']) ?></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Số tiền:</span>
                    <span class="info-value" style="font-size:1.2rem;"><?= number_format($amount, 0, ',', '.') ?> VNĐ</span>
                </div>
                <div class="info-row" style="border-bottom: none;">
                    <span class="info-label">Nội dung CK:</span>
                    <span class="info-value">
                        <code style="background: #333; padding: 4px 8px; border-radius: 4px;"><?= htmlspecialchars($content) ?></code>
                    </span>
                </div>
            </div>

            <div style="padding: 15px; border: 1px solid var(--neon-gold-dim); background: rgba(255,215,0,0.05); color: #fff;">
                <div class="loader"></div> Đang chờ thanh toán (Realtime)...
            </div>
            
            <p style="margin-top:20px; font-size:0.8rem; color: #ef4444;">[!] Vui lòng nhập đúng NỘI DUNG CHUYỂN KHOẢN để hệ thống tự quét.</p>
        </div>
    </main>

    <script>
        const orderId = <?= $orderId ?>;
        
        function checkPaymentStatus() {
            fetch('api/check_order_status.php?id=' + orderId)
                .then(req => req.json())
                .then(res => {
                    if (res.success && res.status === 'completed') {
                        window.location.href = 'success.php?id=' + orderId;
                    }
                })
                .catch(err => console.error("Polling error:", err));
        }
        
        // Scan every 3 seconds
        setInterval(checkPaymentStatus, 3000);
    </script>
</body>
</html>
