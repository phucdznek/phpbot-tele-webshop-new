<?php

* Handle products list
 */
function handleProductsCommand($bot, $chatId, $pdo, $messageId = null, $page = 1) {
    // Get settings with error handling
    try {
        $settings = $pdo->query("SELECT * FROM bot_settings WHERE id = 1")->fetch();
        $itemsPerPage = $settings['items_per_page'] ?? 10;
    } catch (PDOException $e) {
        $itemsPerPage = 10;
    }
    
    // Get total products
    $total = $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $totalPages = ceil($total / $itemsPerPage);
    
    // Get products for current page
    $offset = ($page - 1) * $itemsPerPage;
    $stmt = $pdo->prepare("
        SELECT p.*, COUNT(CASE WHEN pa.is_sold = 0 THEN 1 END) as stock
        FROM products p
        LEFT JOIN product_accounts pa ON p.id = pa.product_id
        WHERE p.status = 'active'
        GROUP BY p.id
        ORDER BY p.display_order ASC, p.id ASC
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$itemsPerPage, $offset]);
    $products = $stmt->fetchAll();
    
    // Render product list
    $result = ProductTemplate::renderList($products, $page, $totalPages);
    
    sendWithCleanup($bot, $chatId, $result['message'], $result['keyboard'], $messageId);
}

/**
 * Handle product detail
 */
function handleProductDetail($bot, $chatId, $productId, $pdo, $messageId) {
    // Get product with stock
    $stmt = $pdo->prepare("
        SELECT p.*, COUNT(CASE WHEN pa.is_sold = 0 THEN 1 END) as stock
        FROM products p
        LEFT JOIN product_accounts pa ON p.id = pa.product_id
        WHERE p.id = ?
        GROUP BY p.id
    ");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    
    if (!$product) {
        $bot->sendMessage($chatId, "❌ Sản phẩm không tồn tại!");
        return;
    }
    
    // Render product detail
    $result = ProductTemplate::renderDetail($product);
    sendWithCleanup($bot, $chatId, $result['message'], $result['keyboard'], $messageId);
}

/**
 * Handle quantity selection
 */
function handleQuantitySelection($bot, $chatId, $productId, $pdo, $messageId, $selectedQty = 1) {
    // Get product
    $stmt = $pdo->prepare("
        SELECT p.*, COUNT(CASE WHEN pa.is_sold = 0 THEN 1 END) as stock
        FROM products p
        LEFT JOIN product_accounts pa ON p.id = pa.product_id
        WHERE p.id = ?
        GROUP BY p.id
    ");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    
    if (!$product || $product['stock'] == 0) {
        $bot->answerCallbackQuery($callbackQuery['id'], "❌ Sản phẩm hết hàng!", true);
        return;
    }
    
    // Render quantity selector
    $result = ProductTemplate::renderQuantitySelector($product, $selectedQty);
    sendWithCleanup($bot, $chatId, $result['message'], $result['keyboard'], $messageId);
}
