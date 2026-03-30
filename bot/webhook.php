<?php
/**
 * Telegram Bot Webhook Handler - Enhanced UI/UX Version
 * Beautiful interface with customizable templates
 */

// Error handling
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors to Telegram
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/webhook_errors.log');

// Set proper response header
header('Content-Type: application/json');

try {
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/TelegramBot.php';
    require_once __DIR__ . '/../includes/vietqr.php';
    require_once __DIR__ . '/helpers/MessageFormatter.php';
    require_once __DIR__ . '/templates/WelcomeTemplate.php';
    require_once __DIR__ . '/templates/ProductTemplate.php';
    require_once __DIR__ . '/templates/OrderTemplate.php';
    require_once __DIR__ . '/templates/PaymentTemplate.php';
    require_once __DIR__ . '/../includes/promo_helper.php';
    require_once __DIR__ . '/../includes/wallet_helper.php';
    require_once __DIR__ . '/payment_handlers.php';
    require_once __DIR__ . '/handlers/guide_handler.php';
    require_once __DIR__ . '/helpers/MessageHelper.php';
    require_once __DIR__ . '/handlers/SystemHandler.php';
    require_once __DIR__ . '/handlers/ProductHandler.php';
    require_once __DIR__ . '/handlers/OrderHandler.php';
    require_once __DIR__ . '/handlers/PromoHandler.php';
    require_once __DIR__ . '/handlers/WalletHandler.php';
} catch (Exception $e) {
    http_response_code(200);
    error_log("Webhook include error: " . $e->getMessage());
    exit(json_encode(['ok' => false, 'error' => 'Include error']));
}

// Create bot_settings table if not exists
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS bot_settings (
        id INT PRIMARY KEY DEFAULT 1,
        bot_name VARCHAR(100) DEFAULT 'Shop Bot',
        welcome_style VARCHAR(50) DEFAULT 'modern',
        welcome_message TEXT,
        show_product_images BOOLEAN DEFAULT TRUE,
        items_per_page INT DEFAULT 5,
        payment_timeout_minutes INT DEFAULT 30,
        currency_symbol VARCHAR(10) DEFAULT 'VNĐ',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    
    // Insert default settings if not exists
    $pdo->exec("INSERT IGNORE INTO bot_settings (id) VALUES (1)");
} catch (PDOException $e) {
    // Table already exists or error creating
    error_log("Bot settings table error: " . $e->getMessage());
}

// Get bot token from database or use constant
try {
    $botData = $pdo->query("SELECT * FROM bots WHERE is_configured = 1 AND status = 'active' LIMIT 1")->fetch();
    
    // Fallback to constant if no bot in database
    if (!$botData && defined('BOT_TOKEN')) {
        $botToken = BOT_TOKEN;
    } elseif ($botData) {
        $botToken = $botData['bot_token'];
    } else {
        // No token available
        http_response_code(200);
        exit(json_encode(['ok' => false, 'error' => 'Bot not configured']));
    }
} catch (PDOException $e) {
    // Database error, try constant
    if (defined('BOT_TOKEN')) {
        $botToken = BOT_TOKEN;
    } else {
        http_response_code(200);
        error_log("Database error and no BOT_TOKEN constant: " . $e->getMessage());
        exit(json_encode(['ok' => false, 'error' => 'Bot configuration error']));
    }
}

$bot = new TelegramBot($botToken);

// Get webhook update
$input = file_get_contents('php://input');
$update = json_decode($input, true);

if (!$update) {
    http_response_code(200);
    exit(json_encode(['ok' => true, 'message' => 'No update']));
}

// Log update for debugging (optional, comment out in production)
// error_log("Webhook update: " . json_encode($update));

// Wrap everything in try-catch
try {
    // Check maintenance mode
    if (isMaintenanceMode($pdo)) {
        if (isset($update['message'])) {
            $chatId = $update['message']['chat']['id'];
            $bot->sendMessage($chatId, getMaintenanceMessage($pdo));
        }
        http_response_code(200);
        exit(json_encode(['ok' => true, 'message' => 'Maintenance mode']));
    }

    // Handle message
    if (isset($update['message'])) {
        $message = $update['message'];
        $chatId = $message['chat']['id'];
        $text = $message['text'] ?? '';
        $userId = $message['from']['id'];
        $username = $message['from']['username'] ?? $message['from']['first_name'] ?? 'User';

        // Save/update user
        $stmt = $pdo->prepare("
            INSERT INTO users (telegram_id, username, email, role) 
            VALUES (?, ?, ?, 'user')
            ON DUPLICATE KEY UPDATE username = ?, email = ?
        ");
        $email = $userId . '@telegram.bot';
        $stmt->execute([$userId, $username, $email, $username, $email]);

        // Handle commands
        if ($text === '/start') {
            handleStartCommand($bot, $chatId, $pdo, null, $username);
        } elseif ($text === '/mua') {
            handleProductsCommand($bot, $chatId, $pdo);
        } elseif ($text === '/hdsd' || $text === '/help') {
            // User guide
            handleUserGuide($bot, $chatId, $pdo);
        } elseif (strpos($text, '/promo ') === 0) {
            // Handle promo code activation
            $code = strtoupper(trim(substr($text, 7))); // Remove "/promo "
            error_log("DEBUG: Promo command matched - code='$code'");
            handlePromoActivation($bot, $chatId, $userId, $code, $pdo, $username);
        } elseif ($text === '/sodu' || $text === '/wallet') {
            // Check wallet balance
            handleSoDu($bot, $chatId, $userId, $pdo);
        } elseif ($text === '/naptien' || $text === '/topup') {
            // Wallet top-up
            handleNapTien($bot, $chatId, $userId, $pdo);
        } elseif (is_numeric($text) && intval($text) > 0) {
            // Check if user sent a number - treat as custom top-up amount
            $amount = intval($text);
            
            // Validate amount
            if ($amount < 10000) {
                $bot->sendMessage($chatId, "❌ Số tiền tối thiểu là 10,000 VND!");
            } elseif ($amount > 50000000) {
                $bot->sendMessage($chatId, "❌ Số tiền tối đa là 50,000,000 VND!");
            } else {
                // Valid amount - create top-up request
                error_log("DEBUG: Custom amount from text - amount=$amount, user=$userId");
                handleTopupRequest($bot, $chatId, $userId, $amount, $pdo, null);
            }
        }
    }

// Handle callback query
if (isset($update['callback_query'])) {
    $callbackQuery = $update['callback_query'];
    $chatId = $callbackQuery['message']['chat']['id'];
    $messageId = $callbackQuery['message']['message_id'];
    $data = $callbackQuery['data'];
    $userId = $callbackQuery['from']['id'];

    // Route callbacks
    if ($data === 'start') {
        handleStartCommand($bot, $chatId, $pdo, $messageId);
    } elseif ($data === 'show_products') {
        handleProductsCommand($bot, $chatId, $pdo, $messageId);
    } elseif (strpos($data, 'products_page_') === 0) {
        $page = intval(str_replace('products_page_', '', $data));
        handleProductsCommand($bot, $chatId, $pdo, $messageId, $page);
    } elseif (strpos($data, 'product_') === 0) {
        $productId = intval(str_replace('product_', '', $data));
        handleProductDetail($bot, $chatId, $productId, $pdo, $messageId);
    } elseif (strpos($data, 'buy_') === 0) {
        $productId = intval(str_replace('buy_', '', $data));
        handleQuantitySelection($bot, $chatId, $productId, $pdo, $messageId);
    } elseif (strpos($data, 'qty_') === 0) {
        list(, $productId, $quantity) = explode('_', $data);
        handleQuantitySelection($bot, $chatId, intval($productId), $pdo, $messageId, intval($quantity));
    } elseif (strpos($data, 'confirm_buy_') === 0) {
        // Skip confirmation screen - create order directly
        list(, , $productId, $quantity) = explode('_', $data);
        handleCreateOrder($bot, $chatId, $userId, intval($productId), intval($quantity), $pdo, $messageId);
    } elseif (strpos($data, 'create_order_') === 0) {
        list(, , $productId, $quantity) = explode('_', $data);
        handleCreateOrder($bot, $chatId, $userId, intval($productId), intval($quantity), $pdo, $messageId);
    } elseif ($data === 'my_orders') {
        handleMyOrders($bot, $chatId, $userId, $pdo, $messageId);
    } elseif ($data === 'user_guide') {
        // Delete old message and send guide
        $bot->deleteMessage($chatId, $messageId);
        handleUserGuide($bot, $chatId, $pdo);
    } elseif (strpos($data, 'order_detail_') === 0) {
        $orderId = intval(str_replace('order_detail_', '', $data));
        handleOrderDetail($bot, $chatId, $orderId, $pdo, $messageId);
    } elseif (strpos($data, 'show_qr_') === 0) {
        $orderId = intval(str_replace('show_qr_', '', $data));
        handleShowQR($bot, $chatId, $orderId, $pdo, $messageId);
    } elseif (strpos($data, 'check_payment_') === 0) {
        $orderId = intval(str_replace('check_payment_', '', $data));
        handleCheckPayment($bot, $chatId, $orderId, $pdo, $messageId);
    } elseif (strpos($data, 'cancel_order_') === 0) {
        $orderId = intval(str_replace('cancel_order_', '', $data));
        handleCancelOrder($bot, $chatId, $orderId, $pdo, $messageId);
    } elseif ($data === 'cancel_order') {
        // Cancel order from payment selection
        $bot->deleteMessage($chatId, $messageId);
        $bot->sendMessage($chatId, "❌ Đơn hàng đã bị hủy.");
    } elseif (strpos($data, 'pay_wallet_') === 0) {
        // Wallet payment
        list(, , $productId, $quantity) = explode('_', $data);
        handleWalletPayment($bot, $chatId, $userId, intval($productId), intval($quantity), $pdo, $messageId);
    } elseif (strpos($data, 'pay_qr_') === 0) {
        // QR payment
        list(, , $productId, $quantity) = explode('_', $data);
        handleQRPayment($bot, $chatId, $userId, intval($productId), intval($quantity), $pdo, $messageId);
    } elseif (strpos($data, 'pay_mixed_') === 0) {
        // Mixed payment
        list(, , $productId, $quantity) = explode('_', $data);
        handleMixedPayment($bot, $chatId, $userId, intval($productId), intval($quantity), $pdo, $messageId);
    } elseif ($data === 'topup_wallet') {
        // Wallet top-up from main menu - CHECK BEFORE topup_ pattern!
        error_log("DEBUG: topup_wallet callback triggered for user $userId");
        handleNapTien($bot, $chatId, $userId, $pdo);
    } elseif ($data === 'topup_custom') {
        // Custom amount input - CHECK BEFORE topup_ pattern!
        handleCustomTopup($bot, $chatId, $messageId, $pdo);
    } elseif (strpos($data, 'topup_') === 0) {
        // Wallet top-up with specific amount (e.g., topup_50000)
        $amount = intval(str_replace('topup_', '', $data));
        error_log("DEBUG: topup amount callback - amount=$amount from data=$data");
        handleTopupRequest($bot, $chatId, $userId, $amount, $pdo, $messageId);
    } elseif ($data === 'cancel_topup') {
        $bot->deleteMessage($chatId, $messageId);
        $bot->sendMessage($chatId, "❌ Nạp tiền đã bị hủy.");
    } elseif (strpos($data, 'cancel_topup_') === 0) {
        // Cancel specific topup request
        $bot->deleteMessage($chatId, $messageId);
        $bot->sendMessage($chatId, "❌ Nạp tiền đã bị hủy.");
    } elseif ($data === 'support') {
        // Support info
        handleSupport($bot, $chatId, $pdo, $messageId);
    }

    // Answer callback query
    $bot->answerCallbackQuery($callbackQuery['id']);
}

    // Success response
    http_response_code(200);
    echo json_encode(['ok' => true]);
    
} catch (Exception $e) {
    // Log error
    error_log("Webhook error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
    
    // Return success to Telegram anyway (to avoid retries)
    http_response_code(200);
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}

exit;

