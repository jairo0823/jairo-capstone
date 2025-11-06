<?php
require __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

echo "<h1>Email Test - XentroMall</h1>";
echo "<p>Testing email configuration...</p>";

// Test email address - REPLACE THIS WITH ACTUAL TENANT EMAIL
$testEmail = "test@example.com"; // CHANGE THIS!

$mail = new PHPMailer(true);

try {
    //Server settings
    $mail->SMTPDebug = 2; // Enable verbose debug output
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = 'mallxentro5@gmail.com';
    $mail->Password = 'rkbz qawa xsra ptbq';
    $mail->SMTPSecure = 'tls';
    $mail->Port = 587;

    //Recipients
    $mail->setFrom('mallxentro5@gmail.com', 'XentroMall Test');
    $mail->addAddress($testEmail);

    // Content
    $mail->isHTML(true);
    $mail->Subject = 'Test Email - XentroMall';
    $mail->Body    = '<h2>Test Email</h2><p>If you receive this, email is working!</p>';

    $mail->send();
    echo '<div style="background: #d1fae5; color: #065f46; padding: 20px; margin: 20px 0; border-radius: 8px;">';
    echo '<strong>✅ SUCCESS!</strong> Email sent successfully to ' . htmlspecialchars($testEmail);
    echo '</div>';
    
} catch (Exception $e) {
    echo '<div style="background: #fee2e2; color: #991b1b; padding: 20px; margin: 20px 0; border-radius: 8px;">';
    echo '<strong>❌ ERROR!</strong> Email could not be sent.<br>';
    echo 'Error: ' . $mail->ErrorInfo . '<br>';
    echo 'Exception: ' . $e->getMessage();
    echo '</div>';
}

echo "<hr>";
echo "<h3>Checklist:</h3>";
echo "<ul>";
echo "<li>✓ PHPMailer installed via Composer</li>";
echo "<li>✓ Gmail SMTP settings configured</li>";
echo "<li>? Check if 2-Step Verification is enabled on Gmail</li>";
echo "<li>? Check if App Password is correct</li>";
echo "<li>? Check if internet connection is working</li>";
echo "<li>? Check error logs: d:\\xamp\\php\\logs\\php_error.log</li>";
echo "</ul>";

echo "<p><strong>Note:</strong> Change \$testEmail variable to a real email address before testing!</p>";
?>
