<?php

* Handle order confirmation
 */
function handleOrderConfirmation($bot, $chatId, $productId, $quantity, $pdo, $messageId) {
    // Get product
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    
    if (!$product) {
        return;
    }
    
    // Render confirmation
    $result = PaymentTemplate::renderConfirmation($product, $quantity);
    $bot->editMessage($chatId, $messageId, $result['message'], $result['keyboard']);
}

/**
 * Handle create order
 */
function handleCreateOrder($bot, $chatId, $userId, $productId, $quantity, $pdo, $messageId) {
    try {
        $pdo->beginTransaction();
        
        // Get product
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? FOR UPDATE");
        $stmt->execute([$productId]);
        $product = $stmt->fetch();
        
        if (!$product) {
            throw new Exception("Sản phẩm không tồn tại!");
        }
        
        // Check stock
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM product_accounts 
            WHERE product_id = ? AND is_sold = 0
        ");
        $stmt->execute([$productId]);
        $availableStock = $stmt->fetchColumn();
        
        if ($availableStock < $quantity) {
            throw new Exception("Không đủ hàng trong kho!");
        }
        
        
        // Get or create user
        $stmt = $pdo->prepare("SELECT id, username, wallet_balance FROM users WHERE telegram_id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            // User doesn't exist, create new user
            $telegramUsername = $update['message']['from']['username'] ?? null;
            $firstName = $update['message']['from']['first_name'] ?? 'User';
            
            // Generate unique username and email for database
            $username = $telegramUsername ?: 'user_' . $userId;
            $email = $userId . '@telegram.user'; // Fake email for Telegram users
            $passwordHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); // Random password
            
            $insertStmt = $pdo->prepare("
                INSERT INTO users (telegram_id, username, email, password_hash, role, created_at) 
                VALUES (?, ?, ?, ?, 'user', NOW())
            ");
            $insertStmt->execute([$userId, $username, $email, $passwordHash]);
            
            $user = [
                'id' => $pdo->lastInsertId(),
                'username' => $username,
                'wallet_balance' => 0
            ];
            
            error_log("Created new user: telegram_id=$userId, username=$username");
        }
        
        
        // Calculate total (prices are already in VND)
        $totalPrice = $product['price'] * $quantity;
        $walletBalance = floatval($user['wallet_balance']);
        
        $pdo->commit();
        
        // Show payment method selection
        $msg = "🛒 <b>XÁC NHẬN ĐƠN HÀNG</b>\n\n";
        $msg .= "📦 Sản phẩm: <b>" . htmlspecialchars($product['name']) . "</b>\n";
        $msg .= "🔢 Số lượng: <b>$quantity</b>\n";
        $msg .= "💰 Tổng tiền: <b>" . formatVND($totalPrice) . "</b>\n\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "💳 Số dư ví: <b>" . formatVND($walletBalance) . "</b>\n\n";
        $msg .= "Chọn phương thức thanh toán:";
        
        $keyboard = [];
        
        // Wallet payment option (if sufficient balance)
        if ($walletBalance >= $totalPrice) {
            $keyboard[] = [
                ['text' => '💰 Thanh toán bằng Ví', 'callback_data' => "pay_wallet_{$productId}_{$quantity}"]
            ];
        }
        
        // QR payment option (always available)
        $keyboard[] = [
            ['text' => '📱 Thanh toán QR Code', 'callback_data' => "pay_qr_{$productId}_{$quantity}"]
        ];
        
        // Mixed payment option (if wallet has some balance but not enough)
        if ($walletBalance > 0 && $walletBalance < $totalPrice) {
            $remaining = $totalPrice - $walletBalance;
            $keyboard[] = [
                ['text' => '🔀 Kết hợp (Ví + QR)', 'callback_data' => "pay_mixed_{$productId}_{$quantity}"]
            ];
        }
        
        $keyboard[] = [
            ['text' => '❌ Hủy', 'callback_data' => 'cancel_order']
        ];
        
        // Delete quantity selector message if exists
        if ($messageId) {
            $bot->deleteMessage($chatId, $messageId);
        }
        
        sendMessageWithKeyboard($bot, $chatId, $msg, $keyboard);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $bot->sendMessage($chatId, "❌ Lỗi: " . $e->getMessage());
    }
}

/**
 * Handle show QR code
 */
function handleShowQR($bot, $chatId, $orderId, $pdo, $messageId = null, $isNew = false) {
    // Get order
    $stmt = $pdo->prepare("
        SELECT o.*, p.name as product_name
        FROM orders o
        JOIN products p ON o.product_id = p.id
        WHERE o.id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    
    if (!$order) {
        $bot->sendMessage($chatId, "❌ Đơn hàng không tồn tại!");
        return;
    }
    
    // Get payment settings
    $paymentSettings = $pdo->query("SELECT * FROM payment_settings WHERE id = 1")->fetch();
    
    // Render QR payment
    $result = PaymentTemplate::renderQR($order, $order['qr_code_url'], $paymentSettings);
    
    if ($isNew || !$messageId) {
        // Delete quantity selector message if exists
        if (!empty($order['quantity_message_id'])) {
            try {
                $bot->deleteMessage($chatId, $order['quantity_message_id']);
                error_log("Deleted quantity selector message for Order #{$orderId}");
            } catch (Exception $e) {
                error_log("Could not delete quantity selector: " . $e->getMessage());
            }
        }
        
        // Send QR image ONLY (no caption) - like user's screenshot
        $qrResponse = $bot->sendPhoto($chatId, $result['qr_url'], '');
        $qrMessageId = $qrResponse['result']['message_id'] ?? null;
        
        // Then send payment info with keyboard
        $paymentResponse = sendMessageWithKeyboard($bot, $chatId, $result['message'], $result['keyboard']);
        $paymentMessageId = $paymentResponse['result']['message_id'] ?? null;
        
        // Save message IDs to database for later deletion
        if ($qrMessageId && $paymentMessageId) {
            $stmt = $pdo->prepare("
                UPDATE orders 
                SET qr_message_id = ?, payment_message_id = ? 
                WHERE id = ?
            ");
            $stmt->execute([$qrMessageId, $paymentMessageId, $orderId]);
        }
    } else {
        $bot->editMessage($chatId, $messageId, $result['message'], $result['keyboard']);
    }
}

/**
 * Handle my orders
 */
function handleMyOrders($bot, $chatId, $userId, $pdo, $messageId = null) {
    // Get user
    $stmt = $pdo->prepare("SELECT id FROM users WHERE telegram_id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    
    if (!$user) {
        return;
    }
    
    // Get orders
    $stmt = $pdo->prepare("
        SELECT o.*, p.name as product_name
        FROM orders o
        JOIN products p ON o.product_id = p.id
        WHERE o.user_id = ?
        ORDER BY o.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$user['id']]);
    $orders = $stmt->fetchAll();
    
    // Render order history
    $result = OrderTemplate::renderHistory($orders);
    
    if ($messageId) {
        editMessageWithKeyboard($bot, $chatId, $messageId, $result['message'], $result['keyboard']);
    } else {
        sendMessageWithKeyboard($bot, $chatId, $result['message'], $result['keyboard']);
    }
}

/**
 * Handle order detail
 */
function handleOrderDetail($bot, $chatId, $orderId, $pdo, $messageId) {
    // Get order
    $stmt = $pdo->prepare("
        SELECT o.*, p.name as product_name, pa.account_data
        FROM orders o
        JOIN products p ON o.product_id = p.id
        LEFT JOIN product_accounts pa ON o.account_id = pa.id
        WHERE o.id = ?
    ");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    
    if (!$order) {
        return;
    }
    
    // Render order detail
    $result = OrderTemplate::renderDetail($order);
    $bot->editMessage($chatId, $messageId, $result['message'], $result['keyboard']);
}

/**
 * Handle check payment (manual check)
 */
function handleCheckPayment($bot, $chatId, $orderId, $pdo, $messageId) {
    // Get order
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    
    if (!$order) {
        return;
    }
    
    if ($order['payment_status'] === 'completed') {
        // Already paid
        $bot->answerCallbackQuery($callbackQuery['id'], "✅ Đơn hàng đã được thanh toán!", true);
        handleOrderDetail($bot, $chatId, $orderId, $pdo, $messageId);
    } else {
        // Show pending message
        $result = PaymentTemplate::renderPending($order);
        $bot->editMessage($chatId, $messageId, $result['message'], $result['keyboard']);
    }
}

/**
 * Handle cancel order
 */
function handleCancelOrder($bot, $chatId, $orderId, $pdo, $messageId) {
    // Update order status
    $stmt = $pdo->prepare("
        UPDATE orders 
        SET payment_status = 'cancelled' 
        WHERE id = ? AND payment_status = 'pending'
    ");
    $stmt->execute([$orderId]);
    
    if ($stmt->rowCount() > 0) {
        $bot->sendMessage($chatId, "✅ Đã hủy đơn hàng #{$orderId}");
        handleMyOrders($bot, $chatId, $userId, $pdo, $messageId);
    } else {
        $bot->answerCallbackQuery($callbackQuery['id'], "❌ Không thể hủy đơn hàng này!", true);
    }
}
