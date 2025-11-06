<?php
session_start();
require 'config.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenant_id = $_POST['tenant_id'] ?? '';
    $lease_start_date = $_POST['lease_start_date'] ?? '';
    $lease_expiration_date = $_POST['lease_expiration_date'] ?? '';
    
    // Debug logging
    error_log("Contract Update - Tenant ID: $tenant_id, Start: $lease_start_date, End: $lease_expiration_date");
    
    if (empty($tenant_id) || empty($lease_start_date) || empty($lease_expiration_date)) {
        $_SESSION['error_message'] = 'All fields are required.';
        header('Location: admin_dashboard.php');
        exit;
    }
    
    // Validate dates
    $start = new DateTime($lease_start_date);
    $end = new DateTime($lease_expiration_date);
    
    if ($end <= $start) {
        $_SESSION['error_message'] = 'End date must be after start date.';
        header('Location: admin_dashboard.php');
        exit;
    }
    
    try {
        // Get tenant email from tenant_details
        $stmt = $pdo->prepare('SELECT email FROM tenant_details WHERE id = :id');
        $stmt->execute(['id' => $tenant_id]);
        $tenant = $stmt->fetch();
        
        if (!$tenant) {
            $_SESSION['error_message'] = 'Tenant not found.';
            header('Location: admin_dashboard.php');
            exit;
        }
        
        // Get tenant ID from tenants table, or create if not exists
        $stmt = $pdo->prepare('SELECT id FROM tenants WHERE email = :email');
        $stmt->execute(['email' => $tenant['email']]);
        $tenant_record = $stmt->fetch();
        
        if (!$tenant_record) {
            // Create tenant record if it doesn't exist
            $username = explode('@', $tenant['email'])[0]; // Use email prefix as username
            $stmt = $pdo->prepare('INSERT INTO tenants (username, email, password, role, created_at) VALUES (:username, :email, :password, :role, NOW())');
            $stmt->execute([
                'username' => $username,
                'email' => $tenant['email'],
                'password' => password_hash('default123', PASSWORD_DEFAULT), // temporary password
                'role' => 'tenant'
            ]);
            $tenant_lease_id = $pdo->lastInsertId();
            error_log("Created new tenant record for email: {$tenant['email']}, ID: $tenant_lease_id");
        } else {
            $tenant_lease_id = $tenant_record['id'];
        }
        
        if ($tenant_lease_id) {
            
            // Check if lease record exists
            $stmt = $pdo->prepare('SELECT tenant_id FROM tenant_lease_dates WHERE tenant_id = :tenant_id');
            $stmt->execute(['tenant_id' => $tenant_lease_id]);
            $lease = $stmt->fetch();
            
            if ($lease) {
                // Update existing lease
                $stmt = $pdo->prepare('
                    UPDATE tenant_lease_dates 
                    SET lease_start_date = :start_date, 
                        lease_expiration_date = :end_date,
                        status = :status
                    WHERE tenant_id = :tenant_id
                ');
                $stmt->execute([
                    'start_date' => $lease_start_date,
                    'end_date' => $lease_expiration_date,
                    'status' => 'active',
                    'tenant_id' => $tenant_lease_id
                ]);
                error_log("Contract UPDATED for tenant_id: $tenant_lease_id - Start: $lease_start_date, End: $lease_expiration_date");
            } else {
                // Insert new lease record
                $stmt = $pdo->prepare('
                    INSERT INTO tenant_lease_dates (tenant_id, lease_start_date, lease_expiration_date, status) 
                    VALUES (:tenant_id, :start_date, :end_date, :status)
                ');
                $stmt->execute([
                    'tenant_id' => $tenant_lease_id,
                    'start_date' => $lease_start_date,
                    'end_date' => $lease_expiration_date,
                    'status' => 'active'
                ]);
                error_log("Contract INSERTED for tenant_id: $tenant_lease_id - Start: $lease_start_date, End: $lease_expiration_date");
            }
            
            $_SESSION['success_message'] = 'Contract dates updated successfully!';
        } else {
            $_SESSION['error_message'] = 'Tenant lease record not found.';
        }
        
    } catch (Exception $e) {
        $_SESSION['error_message'] = 'Error updating contract: ' . $e->getMessage();
    }
    
    header('Location: admin_dashboard.php');
    exit;
} else {
    header('Location: admin_dashboard.php');
    exit;
}
?>
