<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';
$stmt = $pdo->query("SELECT * FROM bots");
$bots = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($bots as $bot) {
    echo "ID: " . $bot['id'] . "\n";
    echo "  Name: " . $bot['bot_name'] . "\n";
    echo "  Username: " . $bot['bot_username'] . "\n";
    echo "  Status: " . $bot['status'] . "\n";
    echo "  Is Configured: " . $bot['is_configured'] . "\n";
    echo "  Token length: " . strlen($bot['bot_token']) . "\n";
    echo str_repeat("-", 30) . "\n";
}
