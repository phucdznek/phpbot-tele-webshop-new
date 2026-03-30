<?php
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// Fetch Webshop Settings
$webSettings = [
    'logo_text' => 'BOTPHP//UG_NODE',
    'hero_title' => 'KHO_TÀI_KHOẢN_PREMIUM',
    'footer_text' => 'HỆ_THỐNG: ONLINE // BẢO MẬT DỮ LIỆU // ĐỒNG_BỘ_TELEGRAM',
    'seo_title' => 'BOTPHP [SECURE_NODE] - The Underground Shop',
    'seo_desc' => 'Kho tài khoản Premium chất lượng cao, giao dịch an toàn và nhanh chóng.'
];

try {
    $stmt = $pdo->query("SELECT * FROM web_settings WHERE id = 1");
    if ($stmt) {
        $settingsFallback = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($settingsFallback) {
            $webSettings = array_merge($webSettings, array_filter($settingsFallback));
        }
    }
} catch (PDOException $e) {
    // Ignore error if table doesn't exist yet, we have fallbacks.
}

// Fetch Active Products and their available stock
$stmt = $pdo->query("
    SELECT p.*, 
           (SELECT COUNT(*) FROM product_accounts pa WHERE pa.product_id = p.id AND pa.is_sold = 0) as stock
    FROM products p
    WHERE p.status = 'active'
    ORDER BY p.display_order ASC, p.id DESC
");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get currently logged-in user if available
$isUserLoggedIn = isLoggedIn();
$userName = $isUserLoggedIn ? $_SESSION['username'] : '';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($webSettings['seo_title']) ?></title>
    <meta name="description" content="<?= htmlspecialchars($webSettings['seo_desc']) ?>">
    <!-- UG Cyberpunk Theme -->
    <link rel="stylesheet" href="assets/css/webshop.css?v=<?= time() ?>">
</head>
<body>

    <!-- Terminal Web Navbar -->
    <nav class="web-nav">
        <div class="container">
            <a href="index.php" class="logo glitch" data-text="<?= htmlspecialchars($webSettings['logo_text']) ?>"><?= htmlspecialchars($webSettings['logo_text']) ?></a>
            <div>
                <?php if ($isUserLoggedIn): ?>
                    <span style="color:#64748b; margin-right: 15px; font-family: 'Fira Code', monospace; font-size: 0.9em;">
                        sys.user: <strong style="color:var(--neon-gold);"><?= htmlspecialchars($userName) ?></strong>
                    </span>
                    <a href="admin/dashboard.php" class="btn-cyber" style="padding: 8px 16px; font-size: 0.8rem;">[BẢNG_ĐIỀU_KHIỂN]</a>
                <?php else: ?>
                    <a href="auth.php" class="btn-cyber" style="padding: 8px 16px; font-size: 0.8rem;">[ĐĂNG_NHẬP]</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Hack / Hero Section -->
    <header class="hero container">
        <div class="terminal-title">
            <span class="prompt-sign">root@botphp:~#</span> ./start_market.sh --lang=vi --secure=true
        </div>
        <h1 class="glitch" data-text="<?= htmlspecialchars($webSettings['hero_title']) ?>" style="font-size: 2.5rem; margin-bottom: 20px; text-shadow: var(--gold-glow); color: transparent; -webkit-text-stroke: 1px var(--neon-gold);">
            <?= htmlspecialchars($webSettings['hero_title']) ?>
        </h1>
        <div class="typewriter">
            <p style="color: #cbd5e1; font-size: 1rem;">> KHỞI TẠO KẾT NỐI BẢO MẬT ĐẾN MÁY CHỦ... HOÀN TẤT.</p>
        </div>
        <div class="typewriter" style="animation-delay: 3.5s; width: 0; animation-fill-mode: forwards; margin-bottom: 30px; margin-top: 5px;">
            <p style="color: #cbd5e1; font-size: 1rem;">> ĐANG TẢI DỮ LIỆU TÀI KHOẢN CLC... ĐÃ THIẾT LẬP.</p>
        </div>
    </header>

    <!-- Cyber Grid -->
    <main id="products" class="container">
        <h2 class="text-center mb-8 glitch" data-text="// DANH_SÁCH_SẢN_PHẨM" style="font-size: 1.5rem; letter-spacing: 3px; color: #fff; font-family: 'Fira Code', monospace;">// DANH_SÁCH_SẢN_PHẨM</h2>
        
        <?php if (empty($products)): ?>
            <div class="cyber-card text-center" style="padding: 50px;">
                <p style="font-size: 1.2rem; color: #ef4444;">[LỖI]: KHO HIỆN TẠI TRỐNG. HÃY QUAY LẠI SAU.</p>
            </div>
        <?php else: ?>
            <div class="product-grid">
                <?php foreach ($products as $p): ?>
                    <div class="cyber-card">
                        <div class="cyber-card-decor"></div>
                        <div class="cyber-card-decor-bot"></div>
                        
                        <div class="product-image-placeholder">
                            <?= !empty($p['image_url']) ? '<img class="product-img" src="'.htmlspecialchars($p['image_url']).'">' : '<span class="product-img-empty">[HÌNH_ẢNH_TRỐNG]</span>' ?>
                        </div>
                        
                        <h3 class="product-title" title="<?= htmlspecialchars($p['name']) ?>">> <?= htmlspecialchars($p['name']) ?></h3>
                        <p class="product-desc"><?= nl2br(htmlspecialchars($p['description'] ?? 'Không có mô tả.')) ?></p>
                        
                        <div class="product-meta">
                            <div class="product-price">
                                <?= number_format($p['price'], 0, ',', '.') ?> <span style="font-size: 0.8rem; color: var(--neon-gold);">VNĐ</span>
                            </div>
                            <div class="product-stock <?= $p['stock'] == 0 ? 'out' : '' ?>">
                                <?php if ($p['stock'] > 0): ?>
                                    KHO: <?= sprintf("%03d", $p['stock']) ?>
                                <?php else: ?>
                                    [HẾT_HÀNG]
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($p['stock'] > 0): ?>
                            <a href="checkout.php?id=<?= $p['id'] ?>" class="btn-cyber text-center" style="width: 100%; display: block; text-decoration: none;">[MUA_NGAY]</a>
                        <?php else: ?>
                            <button disabled class="btn-cyber text-center" style="width: 100%;">[TẠM_HẾT]</button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Terminal Footer -->
    <footer style="margin-top:auto; padding: 25px 0; border-top: 1px dotted var(--neon-gold-dim); background: #050505; text-align: center;">
        <div class="container">
            <p style="color: var(--text-muted); font-size: 0.85rem; font-family: 'Fira Code', monospace;">
                <?= htmlspecialchars($webSettings['footer_text']) ?>
            </p>
        </div>
    </footer>

</body>
</html>
