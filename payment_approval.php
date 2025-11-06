<?php
session_start();
require 'config.php';
require __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$paymentId = $_GET['id'] ?? null;
$status = $_GET['status'] ?? null;

if (!$paymentId || !in_array($status, ['approved', 'declined'])) {
    header('Location: admin_dashboard.php');
    exit;
}

try {
    // Check current payment status
    $stmtCheck = $pdo->prepare("SELECT status, user_id FROM payments WHERE id = ?");
    $stmtCheck->execute([$paymentId]);
    $payment = $stmtCheck->fetch();

    if (!$payment) {
        // Payment not found, redirect
        header('Location: admin_dashboard.php');
        exit;
    }

    if (in_array($payment['status'], ['approved', 'declined'])) {
        // Already approved or declined, do not update again
        $_SESSION['message'] = "Payment has already been " . $payment['status'] . ". No changes were made.";
        header('Location: admin_dashboard.php');
        exit;
    }

    // Update payment status
    $stmt = $pdo->prepare("UPDATE payments SET status = ? WHERE id = ? AND status NOT IN ('approved', 'declined')");
    $stmt->execute([$status, $paymentId]);
    
    if ($stmt->rowCount() === 0) {
        // No rows were updated (another process might have updated it)
        $_SESSION['message'] = "Payment status could not be updated. It may have been already processed.";
        header('Location: admin_dashboard.php');
        exit;
    }

    $userId = $payment['user_id'];

    if ($userId) {
        // Get tenant email from tenant_details
        $stmtTenant = $pdo->prepare("SELECT email, tradename FROM tenant_details WHERE user_id = ?");
        $stmtTenant->execute([$userId]);
        $tenantInfo = $stmtTenant->fetch();
        $tenantEmail = $tenantInfo['email'] ?? null;
        $tradename = $tenantInfo['tradename'] ?? 'Tenant';

        if ($status === 'approved') {
            $message = "Your payment has been completed.";
            $emailSubject = "Payment Approved - XentroMall";
            $emailBody = "<h2>Payment Approved</h2>
                         <p>Dear $tradename,</p>
                         <p>Your payment has been <strong>approved</strong>.</p>
                         <p><strong>Payment ID:</strong> $paymentId</p>
                         <p><strong>Status:</strong> Approved</p>
                         <p>Thank you for your payment!</p>
                         <br>
                         <p>Best regards,<br>XentroMall Management</p>";
            
            // Get the tenant's stall_id and user email
            $stmtStall = $pdo->prepare("SELECT td.stall_id, u.email FROM tenant_details td 
                                        INNER JOIN users u ON u.id = td.user_id
                                        WHERE td.user_id = ?");
            $stmtStall->execute([$userId]);
            $tenant = $stmtStall->fetch();
            
            // Debug log
            error_log("Payment Approval - User ID: $userId, Stall ID: " . ($tenant['stall_id'] ?? 'NULL'));
            
            if ($tenant && !empty($tenant['stall_id'])) {
                // Update the stall status to not_available
                $stmtUpdateStall = $pdo->prepare("UPDATE stalls SET status = 'not_available' WHERE id = ?");
                $stmtUpdateStall->execute([$tenant['stall_id']]);
                
                // Get or create tenant entry in tenants table
                $stmtGetTenant = $pdo->prepare("SELECT id FROM tenants WHERE email = ?");
                $stmtGetTenant->execute([$tenant['email']]);
                $tenantRecord = $stmtGetTenant->fetch();
                
                if (!$tenantRecord) {
                    // Create tenant record if doesn't exist
                    error_log("Creating new tenant record for user ID: $userId");
                    $stmtCreateTenant = $pdo->prepare("INSERT INTO tenants (username, email, password, role, created_at) 
                                                        SELECT username, email, password, 'tenant', NOW() 
                                                        FROM users WHERE id = ?");
                    $stmtCreateTenant->execute([$userId]);
                    $tenantId = $pdo->lastInsertId();
                    error_log("Created tenant ID: $tenantId");
                } else {
                    $tenantId = $tenantRecord['id'];
                    error_log("Found existing tenant ID: $tenantId");
                }
                
                // Check if contract already exists
                $stmtCheckContract = $pdo->prepare("SELECT tenant_id FROM tenant_lease_dates WHERE tenant_id = ?");
                $stmtCheckContract->execute([$tenantId]);
                $existingContract = $stmtCheckContract->fetch();
                
                if (!$existingContract) {
                    // First payment - Create initial contract
                    error_log("Creating new contract for tenant ID: $tenantId");
                    try {
                        // Get contract duration from settings
                        $stmtSettings = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'contract_duration_months'");
                        $stmtSettings->execute();
                        $contractDuration = $stmtSettings->fetchColumn() ?: 12; // Default 12 months
                        
                        error_log("Contract duration: $contractDuration months");
                        
                        // Set contract dates
                        $contractStart = date('Y-m-d'); // Today
                        $contractEnd = date('Y-m-d', strtotime("+{$contractDuration} months"));
                        
                        error_log("Contract dates: $contractStart to $contractEnd");
                        
                        // Insert contract dates
                        $stmtContract = $pdo->prepare("INSERT INTO tenant_lease_dates 
                            (tenant_id, lease_start_date, lease_expiration_date, status, renewal_reminder_sent, late_renewal_fee) 
                            VALUES (?, ?, ?, 'active', 0, 0.00)");
                        $stmtContract->execute([$tenantId, $contractStart, $contractEnd]);
                        
                        error_log("Contract created successfully!");
                        
                        // Send notification about contract
                        $contractMessage = "Your contract has been activated! Contract period: " . date('M j, Y', strtotime($contractStart)) . " to " . date('M j, Y', strtotime($contractEnd));
                        $stmtContractNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read, created_at) VALUES (?, ?, 0, NOW())");
                        $stmtContractNotif->execute([$userId, $contractMessage]);
                    } catch (PDOException $e) {
                        // Log error but don't stop the payment approval
                        error_log("Contract creation error: " . $e->getMessage());
                    }
                } else {
                    error_log("Contract already exists for tenant ID: $tenantId");
                }
            }
            
        } elseif ($status === 'declined') {
            $message = "Your payment has been declined.";
            $emailSubject = "Payment Declined - XentroMall";
            $emailBody = "<h2>Payment Declined</h2>
                         <p>Dear $tradename,</p>
                         <p>Your payment has been <strong>declined</strong>.</p>
                         <p><strong>Payment ID:</strong> $paymentId</p>
                         <p><strong>Status:</strong> Declined</p>
                         <p>Please contact the admin for more information.</p>
                         <br>
                         <p>Best regards,<br>XentroMall Management</p>";
        } else {
            $message = "Your payment status has been updated.";
            $emailSubject = "Payment Status Update - XentroMall";
            $emailBody = "<h2>Payment Status Update</h2>
                         <p>Dear $tradename,</p>
                         <p>Your payment status has been updated.</p>
                         <p><strong>Payment ID:</strong> $paymentId</p>
                         <p><strong>Status:</strong> $status</p>
                         <br>
                         <p>Best regards,<br>XentroMall Management</p>";
        }
        
        // Insert notification
        $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read, created_at) VALUES (?, ?, 0, NOW())");
        $stmtNotif->execute([$userId, $message]);
        
        // Send email notification
        if ($tenantEmail) {
            $mail = new PHPMailer(true);
            try {
                // Server settings
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'mallxentro5@gmail.com';
                $mail->Password = 'rkbz qawa xsra ptbq';
                $mail->SMTPSecure = 'tls';
                $mail->Port = 587;

                // Recipients
                $mail->setFrom('mallxentro5@gmail.com', 'XentroMall');
                $mail->addAddress($tenantEmail);

                // Content
                $mail->isHTML(true);
                $mail->Subject = $emailSubject;
                $mail->Body = $emailBody;

                $mail->send();
            } catch (Exception $e) {
                error_log("Email sending failed: " . $mail->ErrorInfo);
            }
        }
    }
    
    // Set success message for toast notification
    if ($status === 'approved') {
        $_SESSION['payment_success'] = "Payment #$paymentId has been approved successfully! Email notification sent to tenant.";
    } else {
        $_SESSION['payment_success'] = "Payment #$paymentId has been declined. Email notification sent to tenant.";
    }
    
} catch (Exception $e) {
    // Log error or handle as needed
    $_SESSION['payment_error'] = "An error occurred while processing payment #$paymentId. Please try again.";
    error_log("Payment approval error: " . $e->getMessage());
}

header('Location: admin_dashboard.php');
exit;
?>
