<?php
// Debug script to check why contract is not showing
require 'config.php';
session_start();

$userId = $_SESSION['user_id'] ?? null;

if (!$userId) {
    die("Please login first");
}

echo "<h2>Contract Debug Info</h2>";
echo "<pre>";

// Check user info
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();
echo "=== USER INFO ===\n";
print_r($user);

// Check tenant_details
$stmt = $pdo->prepare("SELECT * FROM tenant_details WHERE user_id = ?");
$stmt->execute([$userId]);
$tenantDetails = $stmt->fetch();
echo "\n=== TENANT DETAILS ===\n";
print_r($tenantDetails);

// Check tenants table
$stmt = $pdo->prepare("SELECT * FROM tenants WHERE email = ?");
$stmt->execute([$user['email']]);
$tenant = $stmt->fetch();
echo "\n=== TENANTS TABLE ===\n";
print_r($tenant);

// Check contract
if ($tenant) {
    $stmt = $pdo->prepare("SELECT * FROM tenant_lease_dates WHERE tenant_id = ?");
    $stmt->execute([$tenant['id']]);
    $contract = $stmt->fetch();
    echo "\n=== CONTRACT ===\n";
    print_r($contract);
} else {
    echo "\n⚠ NO TENANT RECORD FOUND!\n";
}

// Check the join query used in tenant_dashboard
$stmtTenantId = $pdo->prepare("SELECT t.id as tenant_id FROM tenants t 
                                INNER JOIN tenant_details td ON t.email = td.email 
                                WHERE td.user_id = ?");
$stmtTenantId->execute([$userId]);
$tenantIdData = $stmtTenantId->fetch();
echo "\n=== JOIN QUERY RESULT ===\n";
print_r($tenantIdData);

echo "</pre>";
?>
