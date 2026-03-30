<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';

echo "<h1>🚀 Database Initialization & Fix Script</h1>";
echo "<pre>";

$tables = [
    'bot_settings' => "
        CREATE TABLE IF NOT EXISTS bot_settings (
            id INT PRIMARY KEY DEFAULT 1,
            bot_name VARCHAR(100) DEFAULT 'Shop Bot',
            welcome_style VARCHAR(50) DEFAULT 'modern',
            welcome_message TEXT,
            show_product_images BOOLEAN DEFAULT TRUE,
            items_per_page INT DEFAULT 5,
            payment_timeout_minutes INT DEFAULT 30,
            currency_symbol VARCHAR(10) DEFAULT 'VNĐ',
            support_telegram VARCHAR(100),
            support_zalo VARCHAR(20),
            support_zalo_name VARCHAR(100),
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    
    'payment_settings' => "
        CREATE TABLE IF NOT EXISTS payment_settings (
            id INT PRIMARY KEY DEFAULT 1,
            bank_name VARCHAR(100) DEFAULT 'MB Bank',
            account_number VARCHAR(50),
            account_holder VARCHAR(100),
            transaction_prefix VARCHAR(20) DEFAULT 'ORDER',
            is_enabled BOOLEAN DEFAULT TRUE,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'sepay_settings' => "
        CREATE TABLE IF NOT EXISTS sepay_settings (
            id INT PRIMARY KEY AUTO_INCREMENT,
            api_token VARCHAR(255),
            account_number VARCHAR(50),
            bank_name VARCHAR(50) DEFAULT 'MBBank',
            is_enabled TINYINT(1) DEFAULT 0,
            last_check_time DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'sepay_webhook_logs' => "
        CREATE TABLE IF NOT EXISTS sepay_webhook_logs (
            id INT PRIMARY KEY AUTO_INCREMENT,
            sepay_transaction_id VARCHAR(100) UNIQUE,
            gateway VARCHAR(50),
            account_number VARCHAR(50),
            amount DECIMAL(15,2),
            content TEXT,
            reference_code VARCHAR(100),
            transaction_date DATETIME,
            transfer_type VARCHAR(10),
            status VARCHAR(20) DEFAULT 'pending',
            order_id INT NULL,
            raw_data TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'promo_codes' => "
        CREATE TABLE IF NOT EXISTS promo_codes (
            id INT PRIMARY KEY AUTO_INCREMENT,
            code VARCHAR(50) UNIQUE NOT NULL,
            credit_amount DECIMAL(15,2) NOT NULL,
            description TEXT,
            max_uses INT DEFAULT 50,
            status ENUM('active', 'inactive') DEFAULT 'active',
            created_by INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'promo_code_usage' => "
        CREATE TABLE IF NOT EXISTS promo_code_usage (
            id INT PRIMARY KEY AUTO_INCREMENT,
            promo_code_id INT,
            user_id INT,
            telegram_id BIGINT,
            used_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (promo_code_id) REFERENCES promo_codes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'wallet_topup_requests' => "
        CREATE TABLE IF NOT EXISTS wallet_topup_requests (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            telegram_id BIGINT NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            transaction_code VARCHAR(50) NOT NULL UNIQUE,
            qr_code_url TEXT,
            qr_message_id BIGINT NULL,
            payment_message_id BIGINT NULL,
            payment_status ENUM('pending', 'completed', 'cancelled', 'expired') DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            completed_at TIMESTAMP NULL,
            INDEX idx_telegram_id (telegram_id),
            INDEX idx_transaction_code (transaction_code),
            INDEX idx_payment_status (payment_status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'wallet_transactions' => "
        CREATE TABLE IF NOT EXISTS wallet_transactions (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            telegram_id BIGINT NOT NULL,
            type VARCHAR(20) NOT NULL,
            amount DECIMAL(15,2) NOT NULL,
            balance_before DECIMAL(15,2),
            balance_after DECIMAL(15,2),
            description TEXT,
            reference_id INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_telegram_id (telegram_id),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    'orders' => "
        CREATE TABLE IF NOT EXISTS orders (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NULL,
            telegram_id BIGINT NOT NULL,
            product_id INT NOT NULL,
            account_id INT NULL,
            quantity INT DEFAULT 1,
            price DECIMAL(15,2) NOT NULL,
            total_price DECIMAL(15,2),
            payment_method ENUM('balance', 'telegram', 'manual', 'qr', 'mixed') DEFAULT 'qr',
            payment_status VARCHAR(50) DEFAULT 'pending',
            status ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
            transaction_code VARCHAR(50),
            qr_code_url TEXT,
            qr_message_id BIGINT NULL,
            payment_message_id BIGINT NULL,
            payment_verified_at DATETIME NULL,
            payment_reference VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_telegram_id (telegram_id),
            INDEX idx_payment_status (payment_status),
            INDEX idx_transaction_code (transaction_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];

foreach ($tables as $name => $sql) {
    echo "Creating table $name... ";
    try {
        $pdo->exec($sql);
        echo "✅ OK\n";
    } catch (PDOException $e) {
        echo "❌ Error: " . $e->getMessage() . "\n";
    }
}

// Insert defaults
echo "\nChecking default settings...\n";

$pdo->exec("INSERT IGNORE INTO bot_settings (id, bot_name) VALUES (1, 'Shop Bot')");
$pdo->exec("INSERT IGNORE INTO payment_settings (id, bank_name) VALUES (1, 'MB Bank')");

// Fix bots table column name in check-webhook-status.php
echo "Fixing check-webhook-status.php...\n";
$file = 'c:/xampp/htdocs/botphp/check-webhook-status.php';
if (file_exists($file)) {
    $content = file_get_contents($file);
    $content = str_replace("SELECT token FROM bots", "SELECT bot_token FROM bots", $content);
    $content = str_replace("\$token = \$bot['token']", "\$token = \$bot['bot_token']", $content);
    file_put_contents($file, $content);
    echo "✅ check-webhook-status.php fixed\n";
}

// Migrate data from orders_backup to orders if needed
echo "Checking orders_backup for data migration...\n";
$stmt = $pdo->query("SHOW TABLES LIKE 'orders_backup'");
if ($stmt->fetch()) {
    $count = $pdo->query("SELECT COUNT(*) FROM orders_backup")->fetchColumn();
    if ($count > 0) {
        echo "Migrating $count records from orders_backup... ";
        try {
            // Very basic migration - columns match mostly
            $pdo->exec("INSERT IGNORE INTO orders (id, user_id, telegram_id, product_id, account_id, price, payment_method, status, payment_status, total_price, created_at, quantity, transaction_code, qr_code_url) 
                        SELECT id, user_id, telegram_id, product_id, account_id, price, payment_method, status, payment_status, total_price, created_at, quantity, transaction_code, qr_code_url FROM orders_backup");
            echo "✅ Done\n";
        } catch (Exception $e) {
            echo "❌ Migration failed: " . $e->getMessage() . "\n";
        }
    } else {
        echo "⏭️ No data in orders_backup\n";
    }
}

echo "\n🎉 All tasks completed!\n";
echo "</pre>";
