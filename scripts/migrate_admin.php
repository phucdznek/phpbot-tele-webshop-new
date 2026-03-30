<?php
/**
 * Automatically migrate admin files to admin/ folder
 * and fix all require/href paths.
 */

$adminFiles = [
    'bot-config.php',
    'bot-customization.php',
    'dashboard.php',
    'mbbank-settings.php',
    'notifications.php',
    'orders.php',
    'product_accounts.php',
    'products.php',
    'promo-codes.php',
    'sepay-settings.php',
    'settings.php',
    'users.php',
    'get_product_accounts.php', // API specific to admin
    'guide.php'
];

$root = __DIR__ . '/../';
$adminDir = $root . 'admin/';
if (!is_dir($adminDir)) {
    mkdir($adminDir, 0777, true);
}

// Ensure includes/auth.php redirects use absolute paths to avoid nesting issues
$authPath = $root . 'includes/auth.php';
if (file_exists($authPath)) {
    $auth = file_get_contents($authPath);
    // Replace relative auth redirects with absolute or correct ones
    $auth = str_replace("header('Location: auth.php');", "header('Location: /botphp/auth.php');", $auth);
    $auth = str_replace("header('Location: dashboard.php');", "header('Location: /botphp/admin/dashboard.php');", $auth);
    file_put_contents($authPath, $auth);
    echo "Secured includes/auth.php\n";
}

// Ensure auth.php login logic redirects to admin/dashboard.php
$loginPath = $root . 'auth.php';
if (file_exists($loginPath)) {
    $login = file_get_contents($loginPath);
    $login = str_replace("header('Location: dashboard.php'", "header('Location: admin/dashboard.php'", $login);
    file_put_contents($loginPath, $login);
    echo "Secured root auth.php\n";
}

// Copy and fix admin files
foreach ($adminFiles as $file) {
    if (file_exists($root . $file)) {
        $content = file_get_contents($root . $file);
        
        // 1. Fix includes paths from root to admin: __DIR__ . '/ -> __DIR__ . '/../
        $content = str_replace("__DIR__ . '/config", "__DIR__ . '/../config", $content);
        $content = str_replace("__DIR__ . '/includes", "__DIR__ . '/../includes", $content);
        $content = str_replace("__DIR__ . '/bot", "__DIR__ . '/../bot", $content);
        $content = str_replace("__DIR__ . '/templates", "__DIR__ . '/../templates", $content);
        
        // Sometimes it is written as `require_once 'includes/...'`
        $content = preg_replace("/(include|require|require_once)\s+['\"]includes\//", "$1 __DIR__ . '/../includes/", $content);
        $content = preg_replace("/(include|require|require_once)\s+['\"]config\//", "$1 __DIR__ . '/../config/", $content);
        
        // 2. Security Upgrade: Replace requireLogin() with requireAdmin() to restrict access!
        $content = str_replace("requireLogin()", "requireAdmin()", $content);
        
        // 3. Fix API calls in JS
        $content = str_replace("fetch('api/", "fetch('../api/", $content);
        $content = str_replace("fetch(\"api/", "fetch(\"../api/", $content);
        
        // 4. Any direct href="bot-config.php" etc. doesn't need to change if they are ALL in admin/
        // Only href="dashboard.php" -> no change since dashboard is also moved!
        
        file_put_contents($adminDir . $file, $content);
        unlink($root . $file);
        echo "Moved & Secured: $file\n";
    }
}

// Fix includes/header.php paths since it's going to be included from admin/
$headerPath = $root . 'includes/header.php';
if (file_exists($headerPath)) {
    $headerContent = file_get_contents($headerPath);
    // Add ../ to assets/css
    $headerContent = str_replace('href="assets/css/', 'href="../assets/css/', $headerContent);
    // Make sure logout points back to root
    $headerContent = str_replace('href="logout.php"', 'href="../logout.php"', $headerContent);
    file_put_contents($headerPath, $headerContent);
    echo "Updated includes/header.php\n";
}

// Fix index.php links
$indexPath = $root . 'index.php';
if (file_exists($indexPath)) {
    $index = file_get_contents($indexPath);
    $index = str_replace('href="dashboard.php"', 'href="admin/dashboard.php"', $index);
    file_put_contents($indexPath, $index);
    echo "Updated index.php\n";
}

echo "\nMigration to Pháo đài Admin hoàn tất!\n";
