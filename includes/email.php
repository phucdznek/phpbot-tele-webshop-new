<?php
/**
 * Simple Email Sender for Account Delivery
 */
function sendEmailAccount($toEmail, $orderData) {
    if (empty($toEmail)) return false;

    // TODO: In the future, integrate PHPMailer or SMTP if the server blocking native mail().
    // For now, uses basic PHP mail()
    
    $subject = "BOTPHP UG_NODE - Thông tin tài khoản #" . $orderData['transaction_code'];
    
    $message = "Thanh toán thành công đơn hàng: " . htmlspecialchars($orderData['product_name']) . "\r\n";
    $message .= "Mã Giao Dịch: " . htmlspecialchars($orderData['transaction_code']) . "\r\n";
    $message .= "Nền tảng thanh toán: SePay API / VietQR\r\n";
    $message .= "=============================\r\n\r\n";
    
    $message .= "=> KHO TÀI KHOẢN <= \r\n";
    $message .= $orderData['account_data'] . "\r\n\r\n";
    
    if (!empty($orderData['login_url'])) {
        $message .= "Link Đăng Nhập: " . $orderData['login_url'] . "\r\n";
    }
    if (!empty($orderData['custom_message'])) {
        $message .= "Lưu ý: " . $orderData['custom_message'] . "\r\n";
    }
    
    $message .= "\r\nBạn cũng có thể xem tại trình duyệt Webshop nếu chưa tắt trang Success.";
    
    $headers = "From: no-reply@" . $_SERVER['HTTP_HOST'] . "\r\n" .
               "Reply-To: no-reply@" . $_SERVER['HTTP_HOST'] . "\r\n" .
               "X-Mailer: PHP/" . phpversion();

    @mail($toEmail, $subject, $message, $headers);
    return true;
}
