<?php

* Handle /naptien command - Wallet top-up
 */
function handleNapTien($bot, $chatId, $telegramId, $pdo) {
    // Get current balance
    $stmt = $pdo->prepare("SELECT wallet_balance FROM users WHERE telegram_id = ?");
    $stmt->execute([$telegramId]);
    $user = $stmt->fetch();
    $currentBalance = $user ? floatval($user['wallet_balance']) : 0;
    
    $msg = "💰 <b>NẠP TIỀN VÀO VÍ</b>\n\n";
    $msg .= "💳 Số dư hiện tại: <b>" . formatVND($currentBalance) . "</b>\n\n";
    $msg .= "Chọn số tiền muốn nạp:";
    
    $keyboard = [
        [
            ['text' => '30,000 VND', 'callback_data' => 'topup_30000'],
            ['text' => '50,000 VND', 'callback_data' => 'topup_50000']
        ],
        [
            ['text' => '100,000 VND', 'callback_data' => 'topup_100000'],
            ['text' => '200,000 VND', 'callback_data' => 'topup_200000']
        ],
        [
            ['text' => '500,000 VND', 'callback_data' => 'topup_500000'],
            ['text' => '1,000,000 VND', 'callback_data' => 'topup_1000000']
        ],
        [
            ['text' => '3,000,000 VND', 'callback_data' => 'topup_3000000'],
            ['text' => '5,000,000 VND', 'callback_data' => 'topup_5000000']
        ],
        [
            ['text' => '❌ Hủy', 'callback_data' => 'cancel_topup']
        ]
    ];
    
    sendMessageWithKeyboard($bot, $chatId, $msg, $keyboard);
}

/**
 * Handle custom amount input for wallet top-up
 */
function handleCustomTopup($bot, $chatId, $messageId, $pdo) {
    $msg = "💰 <b>NHẬP SỐ TIỀN TÙY CHỈNH</b>\n\n";
    $msg .= "Vui lòng <b>gửi tin nhắn</b> với số tiền bạn muốn nạp (VND)\n\n";
    $msg .= "📝 <b>Lưu ý:</b>\n";
    $msg .= "• Tối thiểu: <b>10,000 VND</b>\n";
    $msg .= "• Tối đa: <b>50,000,000 VND</b>\n";
    $msg .= "• Chỉ nhập số, không cần dấu phẩy\n\n";
    $msg .= "Ví dụ: Gửi tin nhắn <code>150000</code> để nạp 150,000 VND\n\n";
    $msg .= "⚡ Bot sẽ tự động tạo QR code khi nhận được số tiền!";
    
    $keyboard = [
        [
            ['text' => '🔙 Quay lại', 'callback_data' => 'topup_wallet']
        ]
    ];
    
    if ($messageId) {
        $bot->deleteMessage($chatId, $messageId);
    }
    
    sendMessageWithKeyboard($bot, $chatId, $msg, $keyboard);
}

/**
 * Handle wallet top-up request
 */
function handleTopupRequest($bot, $chatId, $telegramId, $amount, $pdo, $messageId) {
    try {
        $pdo->beginTransaction();
        
        // Get or create user
        $stmt = $pdo->prepare("SELECT id FROM users WHERE telegram_id = ?");
        $stmt->execute([$telegramId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            throw new Exception("User not found!");
        }
        
        // Generate transaction code
        $transactionCode = generateTransactionCode($pdo, 'TOPUP');
        
        // Get payment settings
        $paymentSettings = $pdo->query("SELECT * FROM payment_settings WHERE id = 1")->fetch();
        
        // Generate VietQR URL
        $qrUrl = generateVietQRUrl(
            $paymentSettings['bank_code'],
            $paymentSettings['account_number'],
            $amount,
            $transactionCode,
            $paymentSettings['account_holder']
        );
        
        // Create topup request
        $stmt = $pdo->prepare("
            INSERT INTO wallet_topup_requests (
                user_id, telegram_id, amount, transaction_code, qr_code_url, payment_status
            ) VALUES (?, ?, ?, ?, ?, 'pending')
        ");
        $stmt->execute([$user['id'], $telegramId, $amount, $transactionCode, $qrUrl]);
        
        $topupId = $pdo->lastInsertId();
        
        // Add to payment check queue
        $queueStmt = $pdo->prepare("
            INSERT INTO payment_check_queue (topup_id, transaction_code, amount, max_checks)
            VALUES (?, ?, ?, 40)
        ");
        $queueStmt->execute([$topupId, $transactionCode, $amount]);
        
        $pdo->commit();
        
        // Send QR code
        $msg = "💰 <b>NẠP TIỀN VÀO VÍ</b>\n\n";
        $msg .= "💵 Số tiền: <b>" . formatVND($amount) . "</b>\n";
        $msg .= "📋 Mã GD: <code>$transactionCode</code>\n\n";
        $msg .= "━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "🏦 <b>Thông tin chuyển khoản:</b>\n";
        $msg .= "• Ngân hàng: <b>" . $paymentSettings['bank_code'] . "</b>\n";
        $msg .= "• STK: <code>" . $paymentSettings['account_number'] . "</code>\n";
        $msg .= "• Chủ TK: <b>" . $paymentSettings['account_holder'] . "</b>\n";
        $msg .= "• Số tiền: <b>" . formatVND($amount) . "</b>\n";
        $msg .= "• Nội dung: <code>$transactionCode</code>\n\n";
        $msg .= "⚠️ <i>Vui lòng chuyển khoản ĐÚNG nội dung để được cộng tiền tự động!</i>";
        
        $keyboard = [
            [
                ['text' => '🔄 Kiểm tra thanh toán', 'callback_data' => "check_topup_$topupId"]
            ],
            [
                ['text' => '❌ Hủy', 'callback_data' => "cancel_topup_$topupId"]
            ]
        ];
        
        // Send QR image and get message ID
        $qrResponse = $bot->sendPhoto($chatId, $qrUrl, "Quét mã QR để chuyển khoản");
        $qrMessageId = $qrResponse['result']['message_id'] ?? null;
        
        // Send payment info and get message ID
        $paymentResponse = $bot->sendMessage($chatId, $msg, ['reply_markup' => ['inline_keyboard' => $keyboard]]);
        $paymentMessageId = $paymentResponse['result']['message_id'] ?? null;
        
        // Save message IDs to database
        if ($qrMessageId || $paymentMessageId) {
            $stmt = $pdo->prepare("
                UPDATE wallet_topup_requests 
                SET qr_message_id = ?, payment_message_id = ?
                WHERE id = ?
            ");
            $stmt->execute([$qrMessageId, $paymentMessageId, $topupId]);
        }
        
        // Delete the original message
        if ($messageId) {
            $bot->deleteMessage($chatId, $messageId);
        }
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $bot->editMessage($chatId, $messageId, "❌ Lỗi: " . $e->getMessage());
    }
}

/**
 * Handle /sodu command - Check wallet balance
 */
function handleSoDu($bot, $chatId, $telegramId, $pdo) {
    try {
        // Get user balance
        $stmt = $pdo->prepare("SELECT wallet_balance FROM users WHERE telegram_id = ?");
        $stmt->execute([$telegramId]);
        $user = $stmt->fetch();
        
        if (!$user) {
            // User not found, show 0 balance
            $msg = "💰 <b>SỐ DƯ VÍ</b>\n\n";
            $msg .= "💳 Số dư hiện tại: <b>" . formatVND(0) . "</b>\n\n";
            $msg .= "ℹ️ <i>Bạn chưa có giao dịch nào.</i>\n\n";
            $msg .= "Sử dụng /naptien để nạp tiền vào ví!";
            $bot->sendMessage($chatId, $msg, ['parse_mode' => 'HTML']);
            return;
        }
        
        $balance = floatval($user['wallet_balance']);
        
        // Get recent transactions
        $stmt = $pdo->prepare("
            SELECT type, amount, description, created_at 
            FROM wallet_transactions 
            WHERE telegram_id = ? 
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $stmt->execute([$telegramId]);
        $transactions = $stmt->fetchAll();
        
        $msg = "💰 <b>SỐ DƯ VÍ</b>\n\n";
        $msg .= "💳 Số dư hiện tại: <b>" . formatVND($balance) . "</b>\n\n";
        
        if (!empty($transactions)) {
            $msg .= "📊 <b>Giao dịch gần đây:</b>\n";
            foreach ($transactions as $tx) {
                $icon = $tx['amount'] > 0 ? '➕' : '➖';
                $msg .= "\n$icon " . formatVND(abs($tx['amount']));
                $msg .= " - " . htmlspecialchars($tx['description']);
                $msg .= "\n<i>" . date('d/m H:i', strtotime($tx['created_at'])) . "</i>";
            }
        } else {
            $msg .= "ℹ️ <i>Chưa có giao dịch nào.</i>";
        }
        
        $msg .= "\n\n━━━━━━━━━━━━━━━━━━━\n";
        $msg .= "💡 Dùng /naptien để nạp tiền\n";
        $msg .= "🛒 Dùng /mua để mua hàng";
        
        $bot->sendMessage($chatId, $msg, ['parse_mode' => 'HTML']);
        
    } catch (Exception $e) {
        error_log("Check balance error: " . $e->getMessage());
        $bot->sendMessage($chatId, "❌ Lỗi khi kiểm tra số dư!");
    }
}
