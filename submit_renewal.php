<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'tenant') {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get user email first
        $stmtUser = $pdo->prepare("SELECT email FROM users WHERE id = ?");
        $stmtUser->execute([$userId]);
        $userEmail = $stmtUser->fetchColumn();
        
        if (!$userEmail) {
            $_SESSION['error'] = "User not found.";
            header('Location: tenant_dashboard.php?page=renewal');
            exit;
        }
        
        // Get or create tenant record
        $stmtTenant = $pdo->prepare("SELECT id FROM tenants WHERE email = ?");
        $stmtTenant->execute([$userEmail]);
        $tenantRecord = $stmtTenant->fetch();
        
        if (!$tenantRecord) {
            // Create tenant record if doesn't exist
            $stmtCreate = $pdo->prepare("INSERT INTO tenants (username, email, password, role, created_at) 
                                         SELECT username, email, password, 'tenant', NOW() 
                                         FROM users WHERE id = ?");
            $stmtCreate->execute([$userId]);
            $tenantId = $pdo->lastInsertId();
        } else {
            $tenantId = $tenantRecord['id'];
        }
        
        // Get tenant details
        $stmtDetails = $pdo->prepare("SELECT tradename FROM tenant_details WHERE user_id = ?");
        $stmtDetails->execute([$userId]);
        $tenantDetails = $stmtDetails->fetch();
        $tradename = $tenantDetails['tradename'] ?? 'Tenant';
        
        // Get current contract
        $stmtContract = $pdo->prepare("SELECT lease_expiration_date, status FROM tenant_lease_dates WHERE tenant_id = ?");
        $stmtContract->execute([$tenantId]);
        $contract = $stmtContract->fetch();
        
        if (!$contract) {
            $_SESSION['error'] = "No active contract found.";
            header('Location: tenant_dashboard.php');
            exit;
        }
        
        // Check if already has pending renewal
        $stmtCheck = $pdo->prepare("SELECT id FROM contract_renewals WHERE tenant_id = ? AND status = 'pending'");
        $stmtCheck->execute([$tenantId]);
        if ($stmtCheck->fetch()) {
            $_SESSION['error'] = "You already have a pending renewal request.";
            header('Location: tenant_dashboard.php');
            exit;
        }
        
        // Calculate late fee if expired
        $expirationDate = new DateTime($contract['lease_expiration_date']);
        $today = new DateTime();
        $daysAfterExpiration = 0;
        $lateFee = 0;
        
        if ($today > $expirationDate) {
            $interval = $today->diff($expirationDate);
            $daysAfterExpiration = $interval->days;
            
            // Get late fee from settings
            $stmtFee = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'late_renewal_fee'");
            $stmtFee->execute();
            $lateFee = $stmtFee->fetchColumn() ?: 500;
        }
        
        // Get monthly rate from stall
        $stmtStall = $pdo->prepare("SELECT s.monthly_rate FROM stalls s 
                                     INNER JOIN tenant_details td ON td.stall_id = s.id 
                                     WHERE td.user_id = ?");
        $stmtStall->execute([$userId]);
        $stall = $stmtStall->fetch();
        $monthlyRate = $stall['monthly_rate'] ?? 0;
        
        // Total amount = (monthly rate * 12 months) + late fee
        $totalAmount = ($monthlyRate * 12) + $lateFee;
        
        // NO PAYMENT PROOF UPLOAD - Just request
        // Payment will be submitted AFTER admin approval
        
        // Insert renewal request (without payment proof)
        $stmtInsert = $pdo->prepare("INSERT INTO contract_renewals 
            (tenant_id, user_id, old_contract_end, payment_proof, late_renewal_fee, total_amount, status) 
            VALUES (?, ?, ?, NULL, ?, ?, 'pending')");
        $stmtInsert->execute([
            $tenantId,
            $userId,
            $contract['lease_expiration_date'],
            $lateFee,
            $totalAmount
        ]);
        
        // Create notification for tenant
        $message = "Your contract renewal request has been submitted and is awaiting admin approval. Total amount: ₱" . number_format($totalAmount, 2);
        $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $stmtNotif->execute([$userId, $message]);
        
        // Notify admin about new renewal request
        $adminMessage = "New contract renewal request from " . $tradename . ". Amount: ₱" . number_format($totalAmount, 2);
        $stmtAdminNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read) 
                                          SELECT id, ?, 0 FROM users WHERE role = 'admin'");
        $stmtAdminNotif->execute([$adminMessage]);
        
        $_SESSION['success'] = "Renewal request submitted successfully!";
        header('Location: tenant_dashboard.php');
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error'] = "Error submitting renewal request: " . $e->getMessage();
        header('Location: tenant_dashboard.php');
        exit;
    }
} else {
    header('Location: tenant_dashboard.php');
    exit;
}
?>
