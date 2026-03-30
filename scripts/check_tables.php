<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';
try {
    $pdo = getDB();
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "Database: " . DB_NAME . "\n";
    echo str_repeat("-", 40) . "\n";
    echo sprintf("%-30s | %s\n", "Table Name", "Rows");
    echo str_repeat("-", 40) . "\n";
    
    foreach ($tables as $table) {
        $countStmt = $pdo->query("SELECT COUNT(*) FROM `$table` ");
        $count = $countStmt->fetchColumn();
        echo sprintf("%-30s | %d\n", $table, $count);
    }
    echo str_repeat("-", 40) . "\n";
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
