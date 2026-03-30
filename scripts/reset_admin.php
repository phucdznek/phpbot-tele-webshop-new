<?php
require_once 'c:/xampp/htdocs/botphp/config/db.php';

$username = 'admin';
$password = 'admin';
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    // Check if admin exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE role = 'admin' OR id = 1 LIMIT 1");
    $stmt->execute();
    $admin = $stmt->fetch();

    if ($admin) {
        $stmt = $pdo->prepare("UPDATE users SET username = ?, password_hash = ?, role = 'admin', is_active = 1 WHERE id = ?");
        $stmt->execute([$username, $passwordHash, $admin['id']]);
        echo "✅ Reset admin (ID: {$admin['id']}) to $username / $password\n";
    } else {
        $stmt = $pdo->prepare("INSERT INTO users (username, email, password_hash, role, is_active) VALUES (?, ?, ?, 'admin', 1)");
        $stmt->execute([$username, 'admin@example.com', $passwordHash]);
        echo "✅ Created new admin: $username / $password\n";
    }
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
