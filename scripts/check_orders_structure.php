<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';
function desc($table) {
    global $pdo;
    try {
        echo "Structure of table: $table\n";
        $stmt = $pdo->query("DESCRIBE `$table` ");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            echo "  - {$row['Field']} ({$row['Type']}) " . ($row['Null'] == 'YES' ? 'NULL' : 'NOT NULL') . " Default: " . ($row['Default'] === null ? 'NULL' : $row['Default']) . "\n";
        }
    } catch (Exception $e) {
        // echo "Error describing $table: " . $e->getMessage() . "\n";
    }
    echo "\n";
}

desc('orders_backup');
desc('orders');
