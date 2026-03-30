<?php
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$orderId = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($orderId <= 0) {
    die("Đơn hàng không hợp lệ.");
}

// Lấy thông tin đơn hàng
$stmt = $pdo->prepare("
    SELECT o.*, p.name as product_name, p.login_url, p.custom_message, pa.account_data
    FROM orders o
    JOIN products p ON o.product_id = p.id
    LEFT JOIN product_accounts pa ON o.account_id = pa.id
    WHERE o.id = ? AND o.payment_status = 'completed'
");
$stmt->execute([$orderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header("Location: index.php");
    exit;
}

// BẢO MẬT: Chỉ người mua (trùng Web Session) hoặc Admin mới xem được
$currentSession = session_id();
$isAdmin = isAdmin();
if ($order['order_source'] === 'web' && $order['web_session_token'] !== $currentSession && !$isAdmin) {
    die("<h2 style='color:red;text-align:center;'>🚫 TỪ CHỐI TRUY CẬP: Bạn không phải người tạo đơn hàng này!</h2>");
}

?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giao Dịch Thành Công - Nhận Tài Khoản</title>
    <link rel="stylesheet" href="assets/css/webshop.css?v=<?= time() ?>">
    <style>
        .success-box { max-width: 600px; margin: 40px auto; padding: 30px; text-align: center; }
        .account-info {
            background: #000; padding: 20px; border: 1px solid var(--neon-gold);
            border-radius: 5px; margin: 20px 0; color: var(--neon-gold);
            font-size: 1.2rem; word-break: break-all;
        }
        .instruction-box {
            text-align: left; padding: 15px; background: rgba(255,255,255,0.05);
            border-left: 3px solid var(--neon-gold); font-size: 0.9rem; color: #ccc;
        }
    </style>
</head>
<body>
    <nav class="web-nav"><div class="container"><a href="index.php" class="logo glitch" data-text="<- TRANG CHỦ"><- TRANG CHỦ</a></div></nav>
    <main class="container">
        <div class="cyber-card success-box">
            <h2 class="glitch" data-text="GIAO DỊCH HOÀN TẤT" style="color: #22c55e; margin-bottom: 20px;">GIAO DỊCH HOÀN TẤT</h2>
            <p style="color: #fff;">Cảm ơn bạn đã mua hàng. Đây là thông tin tài khoản của bạn:</p>
            
            <div class="account-info">
                <?php if (!empty($order['account_data'])): ?>
                    <code id="accountText"><?= nl2br(htmlspecialchars($order['account_data'])) ?></code>
                <?php else: ?>
                    <span style="color: #ef4444;">Đơn hàng đã thanh toán nhưng kho hiện chênh lệch. Vui lòng liên hệ Admin!</span>
                <?php endif; ?>
            </div>
            
            <?php if (!empty($order['account_data'])): ?>
            <button onclick="copyToClipboard()" class="btn-cyber" style="margin-bottom: 20px;">[COPY TÀI KHOẢN]</button>
            <?php endif; ?>

            <div class="instruction-box">
                <p><strong>[+] Hướng Dẫn Sử Dụng:</strong></p>
                <ul>
                    <?php if (!empty($order['login_url'])): ?>
                        <li style="margin-top: 10px;">Link Đăng Nhập: <a href="<?= htmlspecialchars($order['login_url']) ?>" target="_blank" style="color: var(--neon-gold);"><?= htmlspecialchars($order['login_url']) ?></a></li>
                    <?php endif; ?>
                    <?php if (!empty($order['custom_message'])): ?>
                        <li style="margin-top: 10px;"><?= nl2br(htmlspecialchars($order['custom_message'])) ?></li>
                    <?php endif; ?>
                    <li style="margin-top: 10px;">Vui lòng lưu lại thông tin tài khoản ở nơi an toàn. Đừng quên đổi mật khẩu (nếu cho phép).</li>
                </ul>
            </div>
        </div>
    </main>

    <script>
        function copyToClipboard() {
            var text = document.getElementById("accountText").innerText;
            navigator.clipboard.writeText(text).then(function() {
                alert("Đã Copy thành công!");
            }).catch(function(err) {
                console.error("Lỗi copy: ", err);
            });
        }
    </script>
</body>
</html>
