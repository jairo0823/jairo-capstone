<?php
require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$mail = new PHPMailer(true);

try {
    // SMTP server configuration - replace with your SMTP details
    $mail->isSMTP();
    $mail->Host = 'smtp.example.com'; // SMTP server
    $mail->SMTPAuth = true;
    $mail->Username = 'jairopogirobiso@gmail.com'; // SMTP username
    $mail->Password = 'wedi stuc gbbz qisl'; // SMTP password
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Encryption
    $mail->Port = 587; // TCP port

    $mail->setFrom('no-reply@xentromall.com', 'XentroMall Admin');
    $mail->addAddress('your-email@example.com'); // Change to your email for testing

    $mail->Subject = 'SMTP Test Email';
    $mail->Body = 'This is a test email sent to verify SMTP configuration.';

    $mail->SMTPDebug = 2; // Enable verbose debug output
    $mail->Debugoutput = function($str, $level) {
        echo "Debug level $level; message: $str\n";
    };

    $mail->send();
    echo "Test email sent successfully.\n";
} catch (Exception $e) {
    echo "Failed to send test email: " . $e->getMessage() . "\n";
}
?>
