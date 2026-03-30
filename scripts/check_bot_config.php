<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';
$stmt = $pdo->query("SELECT * FROM bots WHERE is_configured = 1 AND status = 'active' ");
$bot = $stmt->fetch();
if ($bot) {
    echo "Found configured bot: " . $bot['bot_name'] . " (@" . $bot['bot_username'] . ")\n";
} else {
    echo "No configured bot found!\n";
}
