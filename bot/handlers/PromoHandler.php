<?php

* Credits wallet instead of activating discount session
 */
function handlePromoActivation($bot, $chatId, $telegramId, $code, $pdo, $telegramUsername = null) {
    error_log("DEBUG: handlePromoActivation called - code=$code, chatId=$chatId, telegramId=$telegramId");
    
    try {
        // Get user - if not exists, create it
        $stmt = $pdo->prepare("SELECT id, wallet_balance, username FROM users WHERE telegram_id = ?");
        $stmt->execute([$telegramId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            
            // Create user with real Telegram username
            $username = $telegramUsername ?? 'user_' . $telegramId;
            $email = $telegramId . '@telegram.bot';
            $stmt = $pdo->prepare("
                INSERT INTO users (telegram_id, username, email, role, wallet_balance) 
                VALUES (?, ?, ?, 'user', 0)
            ");
            $stmt->execute([$telegramId, $username, $email]);
            
            // Get the newly created user
            $stmt = $pdo->prepare("SELECT id, wallet_balance, username FROM users WHERE telegram_id = ?");
            $stmt->execute([$telegramId]);
            $user = $stmt->fetch();
            
            if (!$user) {
                $bot->sendMessage($chatId, "❌ Lỗi: Không thể tạo tài khoản! Vui lòng thử lại sau.");
                return;
            }
        }

        $userId = $user['id'];
        $currentBalance = floatval($user['wallet_balance']);
        
        // Get promo code
        $stmt = $pdo->prepare("
            SELECT * FROM promo_codes 
            WHERE code = ? AND status = 'active'
        ");
        $stmt->execute([$code]);
        $promo = $stmt->fetch();
        
        if (!$promo) {
            $bot->sendMessage($chatId, "❌ Mã <b>$code</b> không tồn tại hoặc đã hết hạn!", ['parse_mode' => 'HTML']);
            return;
        }
        
        // Check if code has reached max uses
        $actualUses = $pdo->prepare("SELECT COUNT(*) FROM promo_code_usage WHERE promo_code_id = ?");
        $actualUses->execute([$promo['id']]);
        $usedCount = $actualUses->fetchColumn();
        
        if ($usedCount >= $promo['max_uses']) {
            $bot->sendMessage($chatId, "❌ Mã <b>$code</b> đã hết lượt sử dụng!", ['parse_mode' => 'HTML']);
            return;
        }
        
        // Check if user already used this code
        $stmt = $pdo->prepare("
            SELECT * FROM promo_code_usage 
            WHERE promo_code_id = ? AND user_id = ?
        ");
        $stmt->execute([$promo['id'], $userId]);
        if ($stmt->fetch()) {
            $bot->sendMessage($chatId, "❌ Bạn đã sử dụng mã <b>$code</b> rồi!", ['parse_mode' => 'HTML']);
            return;
        }
        
        // Credit wallet
        $creditAmount = floatval($promo['credit_amount']);
        
        $success = addToWallet(
            $userId,
            $telegramId,
            $creditAmount,
            'promo',
            "Mã khuyến mãi: $code",
            $promo['id'],
            $pdo
        );
        
        if (!$success) {
            $bot->sendMessage($chatId, "❌ Lỗi khi cộng tiền vào ví!");
            return;
        }
        
        // Record usage
        $stmt = $pdo->prepare("
            INSERT INTO promo_code_usage 
            (promo_code_id, user_id, telegram_id, credit_amount) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$promo['id'], $userId, $telegramId, $creditAmount]);
        
        // Update promo used_count
        $pdo->prepare("UPDATE promo_codes SET used_count = used_count + 1 WHERE id = ?")
            ->execute([$promo['id']]);
        
        // Get bot/shop name
        $botSettings = $pdo->query("SELECT bot_name FROM bot_settings WHERE id = 1")->fetch();
        $shopName = $botSettings['bot_name'] ?? 'Shop';
        
        // Get user info from database
        $stmt = $pdo->prepare("SELECT username FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $userDb = $stmt->fetch();
        $username = $userDb['username'] ?? 'User';
        
        // Success message
        $newBalance = $currentBalance + $creditAmount;
        $msg = "✅ <b>NHẬP MÃ KHUYẾN MÃI THÀNH CÔNG!</b>\n\n";
        $msg .= "👤 User: <b>$username</b>\n";
        $msg .= "🎟️ Mã: <b>$code</b>\n\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "💰 Cộng: <b>+" . formatVND($creditAmount) . "</b>\n";
        $msg .= "📝 Được sử dụng vào việc mua hàng trực tiếp tại <b>$shopName</b>\n";
        if ($promo['description']) {
            $msg .= "\n💬 " . htmlspecialchars($promo['description']) . "\n";
        }
        $msg .= "\n━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "💳 Số dư mới: <b>" . formatVND($newBalance) . "</b>";
        $bot->sendMessage($chatId, $msg, ['parse_mode' => 'HTML']);
        
    } catch (Exception $e) {
        error_log("Promo activation error: " . $e->getMessage());
        $bot->sendMessage($chatId, "❌ Lỗi khi kích hoạt mã: " . $e->getMessage());
    }
}
