<?php
// Manual Contract Creation Script
// Run this once to create contract for approved tenants

require 'config.php';

try {
    // Get all users with approved payments but no contract
    $stmt = $pdo->query("
        SELECT DISTINCT u.id, u.email, u.username, td.stall_id
        FROM users u
        INNER JOIN payments p ON p.user_id = u.id
        LEFT JOIN tenant_details td ON td.user_id = u.id
        WHERE p.status = 'approved'
        AND u.role = 'tenant'
    ");
    
    $users = $stmt->fetchAll();
    
    echo "<h2>Creating Contracts for Approved Tenants</h2>";
    echo "<pre>";
    
    foreach ($users as $user) {
        echo "\n--- Processing User ID: {$user['id']} ({$user['email']}) ---\n";
        
        // Check if tenant record exists
        $stmtTenant = $pdo->prepare("SELECT id FROM tenants WHERE email = ?");
        $stmtTenant->execute([$user['email']]);
        $tenant = $stmtTenant->fetch();
        
        if (!$tenant) {
            // Create tenant record
            echo "Creating tenant record...\n";
            $stmtCreate = $pdo->prepare("INSERT INTO tenants (username, email, password, role, created_at) 
                                         SELECT username, email, password, 'tenant', NOW() 
                                         FROM users WHERE id = ?");
            $stmtCreate->execute([$user['id']]);
            $tenantId = $pdo->lastInsertId();
            echo "✓ Created tenant ID: $tenantId\n";
        } else {
            $tenantId = $tenant['id'];
            echo "✓ Found existing tenant ID: $tenantId\n";
        }
        
        // Check if contract exists
        $stmtContract = $pdo->prepare("SELECT * FROM tenant_lease_dates WHERE tenant_id = ?");
        $stmtContract->execute([$tenantId]);
        $contract = $stmtContract->fetch();
        
        if (!$contract) {
            // Create contract
            echo "Creating contract...\n";
            
            $contractStart = date('Y-m-d');
            $contractEnd = date('Y-m-d', strtotime('+12 months'));
            
            $stmtInsert = $pdo->prepare("INSERT INTO tenant_lease_dates 
                (tenant_id, lease_start_date, lease_expiration_date, status, renewal_reminder_sent, late_renewal_fee) 
                VALUES (?, ?, ?, 'active', 0, 0.00)");
            $stmtInsert->execute([$tenantId, $contractStart, $contractEnd]);
            
            echo "✓ Contract created: $contractStart to $contractEnd\n";
            
            // Send notification
            $message = "Your contract has been activated! Contract period: " . date('M j, Y', strtotime($contractStart)) . " to " . date('M j, Y', strtotime($contractEnd));
            $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read, created_at) VALUES (?, ?, 0, NOW())");
            $stmtNotif->execute([$user['id'], $message]);
            
            echo "✓ Notification sent\n";
        } else {
            echo "⚠ Contract already exists (Start: {$contract['lease_start_date']}, End: {$contract['lease_expiration_date']})\n";
        }
    }
    
    echo "\n=== DONE ===\n";
    echo "Total users processed: " . count($users) . "\n";
    echo "</pre>";
    
} catch (Exception $e) {
    echo "<pre>ERROR: " . $e->getMessage() . "</pre>";
}
?>
