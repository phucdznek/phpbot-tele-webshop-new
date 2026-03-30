<?php

* Handle /start command
 */
function handleStartCommand($bot, $chatId, $pdo, $messageId = null, $username = null) {
    // Get bot settings with error handling
    try {
        $settings = $pdo->query("SELECT * FROM bot_settings WHERE id = 1")->fetch();
    } catch (PDOException $e) {
        $settings = false;
    }
    
    $botName = $settings['bot_name'] ?? 'Shop Bot';
    $welcomeStyle = $settings['welcome_style'] ?? 'modern';
    $customMessage = $settings['welcome_message'] ?? null;
    
    // IMPORTANT: Ensure user exists in database first
    // This is critical for promo codes and other features
    try {
        $stmt = $pdo->prepare("
            INSERT INTO users (telegram_id, username, email, role) 
            VALUES (?, ?, ?, 'user')
            ON DUPLICATE KEY UPDATE 
                username = VALUES(username),
                email = VALUES(email)
        ");
        // Use provided username or fallback
        if (!$username) {
            $username = 'user_' . $chatId;
        }
        $email = $chatId . '@telegram.bot';
        $stmt->execute([$chatId, $username, $email]);
    } catch (PDOException $e) {
        error_log("Error saving user in /start: " . $e->getMessage());
    }
    
    // Get user wallet balance
    $stmt = $pdo->prepare("SELECT id, wallet_balance FROM users WHERE telegram_id = ?");
    $stmt->execute([$chatId]);
    $user = $stmt->fetch();
    $walletBalance = $user ? floatval($user['wallet_balance']) : 0;
    
    // Render welcome message
    $message = WelcomeTemplate::render($welcomeStyle, $botName, $customMessage);
    
    // Add wallet balance info
    $message .= "\n\n💰 <b>Số dư ví:</b> " . formatVND($walletBalance);
    
    $keyboard = WelcomeTemplate::getKeyboard($welcomeStyle);
    
    sendWithCleanup($bot, $chatId, $message, $keyboard, $messageId);
}


 * Handle support - Show contact information
 */
function handleSupport($bot, $chatId, $pdo, $messageId = null) {
    try {
        // Get support settings
        $stmt = $pdo->query("SELECT bot_name, support_telegram, support_zalo, support_zalo_name FROM bot_settings WHERE id = 1");
        $settings = $stmt->fetch();
        
        $shopName = $settings['bot_name'] ?? 'Shop';
        $telegram = $settings['support_telegram'] ?? '@admin';
        $zalo = $settings['support_zalo'] ?? '0123456789';
        $zaloName = $settings['support_zalo_name'] ?? 'Admin Support';
        
        $msg = "🆘 <b>HỖ TRỢ KHÁCH HÀNG</b>\n\n";
        $msg .= "📞 <b>Liên hệ Admin:</b>\n";
        $msg .= "• Telegram: <b>$telegram</b>\n\n";
        $msg .= "💬 <b>Zalo:</b>\n";
        $msg .= "• SĐT: <b>$zalo</b>\n";
        $msg .= "• Tên: <b>$zaloName</b>\n\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "⏰ <b>Hỗ trợ bảo hành đơn hàng 24/7</b>\n\n";
        $msg .= "💡 <i>Chúng tôi luôn sẵn sàng hỗ trợ bạn!</i>";
        
        $keyboard = [
            [
                ['text' => '🏠 Trang chủ', 'callback_data' => 'start']
            ]
        ];
        
        if ($messageId) {
            $bot->deleteMessage($chatId, $messageId);
        }
        
        sendMessageWithKeyboard($bot, $chatId, $msg, $keyboard);
        
    } catch (Exception $e) {
        error_log("Support error: " . $e->getMessage());
        $bot->sendMessage($chatId, "❌ Lỗi khi lấy thông tin hỗ trợ!");
    }
}
