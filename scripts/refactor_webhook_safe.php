<?php
/**
 * Script to safely refactor webhook.php into separate handlers
 */

$webhookPath = __DIR__ . '/../bot/webhook.php';
$lines = file($webhookPath);

if (!$lines) {
    die("Error: Cannot read webhook.php\n");
}

function extractLines($lines, $start, $end) {
    $res = "";
    for ($i = $start - 1; $i <= $end - 1; $i++) {
        if (isset($lines[$i])) {
            $res .= $lines[$i];
        }
    }
    return $res;
}

$files = [
    'MessageHelper.php' => extractLines($lines, 271, 312),
    'SystemHandler.php' => extractLines($lines, 314, 363) . "\n\n" . extractLines($lines, 1104, 1143),
    'ProductHandler.php' => extractLines($lines, 366, 450),
    'OrderHandler.php' => extractLines($lines, 452, 743),
    'PromoHandler.php' => extractLines($lines, 746, 875),
    'WalletHandler.php' => extractLines($lines, 878, 1101),
];

foreach ($files as $name => $content) {
    $path = strpos($name, 'Helper') !== false ? __DIR__ . '/../bot/helpers/' : __DIR__ . '/../bot/handlers/';
    
    // Create directory if not exists
    if (!is_dir($path)) {
        mkdir($path, 0777, true);
    }
    
    file_put_contents($path . $name, "<?php\n\n" . trim($content) . "\n");
    echo "Created: $path$name\n";
}

$mainBody = "";
for ($i = 0; $i < 28; $i++) {
    $mainBody .= $lines[$i];
}
$mainBody .= "    require_once __DIR__ . '/helpers/MessageHelper.php';\n";
$mainBody .= "    require_once __DIR__ . '/handlers/SystemHandler.php';\n";
$mainBody .= "    require_once __DIR__ . '/handlers/ProductHandler.php';\n";
$mainBody .= "    require_once __DIR__ . '/handlers/OrderHandler.php';\n";
$mainBody .= "    require_once __DIR__ . '/handlers/PromoHandler.php';\n";
$mainBody .= "    require_once __DIR__ . '/handlers/WalletHandler.php';\n";

for ($i = 28; $i < 268; $i++) { // End at exit;
    $mainBody .= $lines[$i];
}

// Keep a backup of original webhook just in case
copy($webhookPath, $webhookPath . '.backup.' . time());

// Write new webhook
file_put_contents($webhookPath, $mainBody);
echo "Webhook refactored successfully.\n";
