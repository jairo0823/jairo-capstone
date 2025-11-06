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
        $renewalId = $_POST['renewal_id'] ?? null;
        
        if (!$renewalId) {
            $_SESSION['error'] = "Invalid renewal request.";
            header('Location: tenant_dashboard.php?page=renewal');
            exit;
        }
        
        // Verify renewal exists and is approved
        $stmtRenewal = $pdo->prepare("SELECT * FROM contract_renewals WHERE id = ? AND user_id = ? AND status = 'approved'");
        $stmtRenewal->execute([$renewalId, $userId]);
        $renewal = $stmtRenewal->fetch();
        
        if (!$renewal) {
            $_SESSION['error'] = "Renewal request not found or not yet approved.";
            header('Location: tenant_dashboard.php?page=renewal');
            exit;
        }
        
        // Check if already submitted payment
        if ($renewal['payment_proof']) {
            $_SESSION['error'] = "You have already submitted payment proof for this renewal.";
            header('Location: tenant_dashboard.php?page=renewal');
            exit;
        }
        
        // Handle file upload
        $uploadDir = 'uploads/renewal_payments/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $paymentProof = null;
        if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
            $fileName = time() . '_' . $userId . '_' . basename($_FILES['payment_proof']['name']);
            $targetPath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['payment_proof']['tmp_name'], $targetPath)) {
                $paymentProof = $targetPath;
            } else {
                $_SESSION['error'] = "Failed to upload payment proof.";
                header('Location: tenant_dashboard.php?page=renewal');
                exit;
            }
        } else {
            $_SESSION['error'] = "Please upload payment proof.";
            header('Location: tenant_dashboard.php?page=renewal');
            exit;
        }
        
        // Update renewal with payment proof
        $stmtUpdate = $pdo->prepare("UPDATE contract_renewals SET payment_proof = ? WHERE id = ?");
        $stmtUpdate->execute([$paymentProof, $renewalId]);
        
        // Create notification for tenant
        $message = "Your renewal payment proof has been submitted successfully. Waiting for admin verification.";
        $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
        $stmtNotif->execute([$userId, $message]);
        
        // Notify admin
        $stmtTenantName = $pdo->prepare("SELECT tradename FROM tenant_details WHERE user_id = ?");
        $stmtTenantName->execute([$userId]);
        $tenantName = $stmtTenantName->fetchColumn() ?: 'Tenant';
        
        $adminMessage = "Payment proof submitted by " . $tenantName . " for renewal request #" . $renewalId . ". Amount: ₱" . number_format($renewal['total_amount'], 2);
        $stmtAdminNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read) 
                                          SELECT id, ?, 0 FROM users WHERE role = 'admin'");
        $stmtAdminNotif->execute([$adminMessage]);
        
        $_SESSION['success'] = "Payment proof submitted successfully!";
        header('Location: tenant_dashboard.php?page=renewal');
        exit;
        
    } catch (Exception $e) {
        $_SESSION['error'] = "Error submitting payment: " . $e->getMessage();
        header('Location: tenant_dashboard.php?page=renewal');
        exit;
    }
} else {
    header('Location: tenant_dashboard.php?page=renewal');
    exit;
}
?>
