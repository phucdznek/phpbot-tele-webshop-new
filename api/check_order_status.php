<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

$orderId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($orderId <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid ID']);
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT payment_status FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $status = $stmt->fetchColumn();
    
    if ($status === false) {
        echo json_encode(['success' => false, 'error' => 'Order not found']);
        exit;
    }
    
    echo json_encode(['success' => true, 'status' => $status]);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'DB Error']);
}
