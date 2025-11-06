<?php
/**
 * Automated Contract Checker
 * Run this script daily via cron job or task scheduler
 * Example: php check_contracts.php
 */

require 'config.php';
require __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Get settings
$stmtSettings = $pdo->prepare("SELECT setting_key, setting_value FROM system_settings");
$stmtSettings->execute();
$settings = [];
while ($row = $stmtSettings->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$renewalReminderDays = $settings['renewal_reminder_days'] ?? 30;
$urgentReminderDays = $settings['urgent_reminder_days'] ?? 7;
$gracePeriodDays = $settings['grace_period_days'] ?? 30;

echo "=== Contract Checker Started at " . date('Y-m-d H:i:s') . " ===\n\n";

// Get all active contracts
$stmtContracts = $pdo->prepare("SELECT tld.*, t.id as tenant_id, t.email, 
                                 td.user_id, td.tradename, td.email as tenant_email
                                 FROM tenant_lease_dates tld
                                 INNER JOIN tenants t ON t.id = tld.tenant_id
                                 INNER JOIN tenant_details td ON td.user_id IN (
                                     SELECT id FROM users WHERE email = t.email
                                 )
                                 WHERE tld.status != 'terminated'");
$stmtContracts->execute();
$contracts = $stmtContracts->fetchAll();

echo "Found " . count($contracts) . " contracts to check\n\n";

foreach ($contracts as $contract) {
    $expirationDate = new DateTime($contract['lease_expiration_date']);
    $today = new DateTime();
    $interval = $today->diff($expirationDate);
    $daysRemaining = $interval->days;
    
    if ($today > $expirationDate) {
        $daysRemaining = -$daysRemaining; // Negative for expired
    }
    
    echo "Tenant: {$contract['tradename']} | Days Remaining: {$daysRemaining}\n";
    
    // Update contract status based on days remaining
    $newStatus = $contract['status'];
    $sendNotification = false;
    $notificationMessage = '';
    $emailSubject = '';
    $emailBody = '';
    
    if ($daysRemaining < 0) {
        // Expired
        $daysOverdue = abs($daysRemaining);
        
        if ($daysOverdue > $gracePeriodDays) {
            // Terminate contract
            $newStatus = 'terminated';
            $sendNotification = true;
            $notificationMessage = "Your contract has been terminated due to non-renewal. Please contact admin.";
            $emailSubject = "Contract Terminated - XentroMall";
            $emailBody = "<h2>Contract Terminated</h2>
                         <p>Dear {$contract['tradename']},</p>
                         <p>Your contract has been <strong>terminated</strong> as it expired more than {$gracePeriodDays} days ago without renewal.</p>
                         <p>Your stall has been released and is now available for other tenants.</p>
                         <p>Please contact the admin if you wish to reapply.</p>
                         <br>
                         <p>Best regards,<br>XentroMall Management</p>";
            
            // Release stall
            $stmtStall = $pdo->prepare("UPDATE stalls s 
                                        INNER JOIN tenant_details td ON td.stall_id = s.id 
                                        SET s.status = 'available' 
                                        WHERE td.user_id = ?");
            $stmtStall->execute([$contract['user_id']]);
            
            echo "  → TERMINATED (Grace period exceeded)\n";
        } else {
            // Grace period
            $newStatus = 'grace_period';
            if ($contract['status'] !== 'grace_period') {
                $sendNotification = true;
                $notificationMessage = "Your contract has expired. You have " . ($gracePeriodDays - $daysOverdue) . " days remaining to renew. Late fee applies.";
                $emailSubject = "Contract Expired - Grace Period - XentroMall";
                $emailBody = "<h2>Contract Expired - Grace Period Active</h2>
                             <p>Dear {$contract['tradename']},</p>
                             <p>Your contract expired {$daysOverdue} days ago.</p>
                             <p>You have <strong>" . ($gracePeriodDays - $daysOverdue) . " days</strong> remaining in the grace period to submit a renewal request.</p>
                             <p><strong>Late renewal fee applies.</strong></p>
                             <p>Please submit your renewal request immediately to avoid contract termination.</p>
                             <br>
                             <p>Best regards,<br>XentroMall Management</p>";
            }
            echo "  → GRACE PERIOD ({$daysOverdue} days overdue)\n";
        }
    } elseif ($daysRemaining <= $urgentReminderDays) {
        // Urgent renewal
        $newStatus = 'expiring_soon';
        if ($contract['renewal_reminder_sent'] == 0) {
            $sendNotification = true;
            $notificationMessage = "URGENT: Your contract expires in {$daysRemaining} days! Please renew immediately.";
            $emailSubject = "URGENT: Contract Expiring Soon - XentroMall";
            $emailBody = "<h2>URGENT: Contract Expiring Soon</h2>
                         <p>Dear {$contract['tradename']},</p>
                         <p>Your contract will expire in <strong>{$daysRemaining} days</strong>!</p>
                         <p>Expiration Date: " . date('F j, Y', strtotime($contract['lease_expiration_date'])) . "</p>
                         <p>Please submit your renewal request immediately to avoid service interruption.</p>
                         <br>
                         <p>Best regards,<br>XentroMall Management</p>";
            
            // Mark reminder as sent
            $stmtUpdate = $pdo->prepare("UPDATE tenant_lease_dates SET renewal_reminder_sent = 1 WHERE tenant_id = ?");
            $stmtUpdate->execute([$contract['tenant_id']]);
        }
        echo "  → URGENT RENEWAL\n";
    } elseif ($daysRemaining <= $renewalReminderDays) {
        // Expiring soon
        $newStatus = 'expiring_soon';
        if ($contract['renewal_reminder_sent'] == 0) {
            $sendNotification = true;
            $notificationMessage = "Your contract expires in {$daysRemaining} days. Please consider renewing soon.";
            $emailSubject = "Contract Renewal Reminder - XentroMall";
            $emailBody = "<h2>Contract Renewal Reminder</h2>
                         <p>Dear {$contract['tradename']},</p>
                         <p>Your contract will expire in <strong>{$daysRemaining} days</strong>.</p>
                         <p>Expiration Date: " . date('F j, Y', strtotime($contract['lease_expiration_date'])) . "</p>
                         <p>We recommend submitting your renewal request soon to ensure continuous service.</p>
                         <br>
                         <p>Best regards,<br>XentroMall Management</p>";
            
            // Mark reminder as sent
            $stmtUpdate = $pdo->prepare("UPDATE tenant_lease_dates SET renewal_reminder_sent = 1 WHERE tenant_id = ?");
            $stmtUpdate->execute([$contract['tenant_id']]);
        }
        echo "  → EXPIRING SOON\n";
    } else {
        // Active
        $newStatus = 'active';
        echo "  → ACTIVE\n";
    }
    
    // Update status if changed
    if ($newStatus !== $contract['status']) {
        $stmtUpdateStatus = $pdo->prepare("UPDATE tenant_lease_dates SET status = ? WHERE tenant_id = ?");
        $stmtUpdateStatus->execute([$newStatus, $contract['tenant_id']]);
        echo "  → Status updated to: {$newStatus}\n";
    }
    
    // Send notification if needed
    if ($sendNotification && $contract['user_id']) {
        // Insert notification
        $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $stmtNotif->execute([$contract['user_id'], $notificationMessage]);
        echo "  → Notification sent\n";
        
        // Send email
        if ($contract['tenant_email']) {
            $mail = new PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = 'smtp.gmail.com';
                $mail->SMTPAuth = true;
                $mail->Username = 'jairopogirobiso@gmail.com';
                $mail->Password = 'wedi stuc gbbz qisl';
                $mail->SMTPSecure = 'tls';
                $mail->Port = 587;
                
                $mail->setFrom('jairopogirobiso@gmail.com', 'XentroMall');
                $mail->addAddress($contract['tenant_email']);
                
                $mail->isHTML(true);
                $mail->Subject = $emailSubject;
                $mail->Body = $emailBody;
                
                $mail->send();
                echo "  → Email sent\n";
            } catch (Exception $e) {
                echo "  → Email failed: " . $mail->ErrorInfo . "\n";
            }
        }
    }
    
    echo "\n";
}

echo "=== Contract Checker Completed ===\n";
?>
