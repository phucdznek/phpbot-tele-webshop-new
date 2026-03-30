<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';
function desc($table) {
    global $pdo;
    try {
        echo "Structure of table: $table\n";
        $stmt = $pdo->query("DESCRIBE `$table` ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            echo "  - {$row['Field']} ({$row['Type']})\n";
        }
    } catch (Exception $e) {
        echo "Error describing $table: " . $e->getMessage() . "\n";
    }
    echo "\n";
}

desc('bots');
desc('users');
desc('products');
desc('product_accounts');
desc('orders_backup');
