<?php
session_start();
require 'config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Fetch admin username and email from database
try {
    $stmt = $pdo->prepare('SELECT username, email FROM users WHERE id = :id AND role = :role');
    $stmt->execute(['id' => $_SESSION['user_id'], 'role' => 'admin']);
    $admin = $stmt->fetch();
    if ($admin) {
        $admin_username = $admin['username'];
        $admin_email = $admin['email'];
    } else {
        $admin_username = 'Admin';
        $admin_email = 'admin@xentromall.com';
    }
} catch (Exception $e) {
    $admin_username = 'Admin';
    $admin_email = 'admin@xentromall.com';
}

try {
    $stmtApps = $pdo->prepare("SELECT id, user_id, tradename, store_premises, store_location, ownership, company_name, business_address, tin, office_tel, tenant_representative, contact_person, position, contact_tel, mobile, email, prepared_by, business_type, documents, created_at FROM tenant_details WHERE status != 'approved' OR status IS NULL ORDER BY created_at DESC");
    $stmtApps->execute();
    $applications = $stmtApps->fetchAll();

    // Fetch total tenants count
    $stmtTotalTenants = $pdo->prepare("SELECT COUNT(*) as total FROM tenant_details");
    $stmtTotalTenants->execute();
    $totalTenants = $stmtTotalTenants->fetchColumn();

    // Fetch unpaid tenants count
    $stmtUnpaidTenants = $pdo->prepare("SELECT COUNT(DISTINCT td.id) FROM tenant_details td LEFT JOIN payments p ON td.user_id = p.user_id AND p.status = 'approved' WHERE p.id IS NULL");
    $stmtUnpaidTenants->execute();
    $unpaidTenants = $stmtUnpaidTenants->fetchColumn();

    // Fetch paid tenants count
    $stmtPaidTenants = $pdo->prepare("SELECT COUNT(DISTINCT p.user_id) FROM payments p WHERE p.status = 'approved'");
    $stmtPaidTenants->execute();
    $paidTenants = $stmtPaidTenants->fetchColumn();

    // Fetch overall tenants paid count (total approved payments)
    $stmtOverallTenantsPaid = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE status = 'approved'");
    $stmtOverallTenantsPaid->execute();
    $overallTenantsPaid = $stmtOverallTenantsPaid->fetchColumn();
    
    // Fetch all approved tenants with stall and contract info
    $stmtAllTenants = $pdo->prepare("
        SELECT 
            td.id, td.user_id, td.tradename, td.store_premises, td.store_location, 
            td.company_name, td.business_address, td.tin, td.office_tel, 
            td.contact_person, td.mobile, td.email, td.business_type, td.created_at,
            s.stall_number, s.monthly_rate,
            tld.lease_start_date, tld.lease_expiration_date, tld.status as contract_status
        FROM tenant_details td
        LEFT JOIN stalls s ON s.id = td.stall_id
        LEFT JOIN tenants t ON t.email = td.email
        LEFT JOIN tenant_lease_dates tld ON tld.tenant_id = t.id
        WHERE td.status = 'approved' 
        ORDER BY td.created_at DESC
    ");
    $stmtAllTenants->execute();
    $allTenants = $stmtAllTenants->fetchAll();
} catch (Exception $e) {
    $applications = [];
    $totalTenants = 0;
    $unpaidTenants = 0;
    $allTenants = [];
}

try {
    $stmtMaint = $pdo->prepare("SELECT permit_no, date_filed, tenant_name, scope_of_work, security_posting, rate_security, charge_security, janitorial_deployment, rate_janitorial, charge_janitorial, maintenance, rate_maintenance, charge_maintenance, personnel, created_at FROM work_permits ORDER BY created_at DESC");
    $stmtMaint->execute();
    $maintenanceRequests = $stmtMaint->fetchAll();
} catch (Exception $e) {
    $maintenanceRequests = [];
}

// Fetch contract renewal requests (new system)
try {
    $stmtContractRenewals = $pdo->prepare("SELECT cr.*, td.tradename, td.email, td.mobile, s.stall_number, s.monthly_rate,
                                    tld.lease_expiration_date as old_expiration
                                    FROM contract_renewals cr
                                    INNER JOIN tenant_details td ON td.user_id = cr.user_id
                                    LEFT JOIN stalls s ON s.id = td.stall_id
                                    LEFT JOIN tenant_lease_dates tld ON tld.tenant_id = cr.tenant_id
                                    WHERE cr.status = 'pending'
                                    ORDER BY cr.submitted_at DESC");
    $stmtContractRenewals->execute();
    $contractRenewals = $stmtContractRenewals->fetchAll();
    
    // Fetch expiring contracts (within 30 days)
    $stmtExpiring = $pdo->prepare("SELECT tld.*, td.tradename, td.email, td.mobile, td.user_id, s.stall_number,
                                    DATEDIFF(tld.lease_expiration_date, CURDATE()) as days_remaining
                                    FROM tenant_lease_dates tld
                                    INNER JOIN tenants t ON t.id = tld.tenant_id
                                    INNER JOIN tenant_details td ON td.user_id IN (
                                        SELECT id FROM users WHERE email = t.email
                                    )
                                    LEFT JOIN stalls s ON s.id = td.stall_id
                                    WHERE tld.status IN ('active', 'expiring_soon', 'grace_period')
                                    AND DATEDIFF(tld.lease_expiration_date, CURDATE()) <= 30
                                    ORDER BY tld.lease_expiration_date ASC");
    $stmtExpiring->execute();
    $expiringContracts = $stmtExpiring->fetchAll();
} catch (Exception $e) {
    $contractRenewals = [];
    $expiringContracts = [];
}

// Fetch old renewal requests (for backward compatibility)
try {
    $stmtRenewal = $pdo->prepare("SELECT rr.id, rr.tenant_id, rr.renewal_date, rr.submitted_at, u.username FROM renewal_requests rr JOIN users u ON rr.tenant_id = u.id ORDER BY rr.submitted_at DESC");
    $stmtRenewal->execute();
    $renewalRequests = $stmtRenewal->fetchAll();
} catch (Exception $e) {
    $renewalRequests = [];
}

// Fetch payments with username
try {
    $stmtPayments = $pdo->prepare("SELECT p.id, p.user_id, p.payment_image, p.payment_date, p.status, u.username FROM payments p JOIN users u ON p.user_id = u.id ORDER BY p.payment_date DESC");
    $stmtPayments->execute();
    $payments = $stmtPayments->fetchAll();
} catch (Exception $e) {
    $payments = [];
}

// Fetch Extended BIR submissions
try {
    $stmtBIR = $pdo->prepare("SELECT eb.*, td.tradename, td.email, td.mobile, cr.total_amount, cr.old_contract_end
                              FROM extended_bir_submissions eb
                              INNER JOIN contract_renewals cr ON cr.id = eb.renewal_id
                              INNER JOIN tenant_details td ON td.user_id = eb.user_id
                              ORDER BY eb.submitted_at DESC");
    $stmtBIR->execute();
    $birSubmissions = $stmtBIR->fetchAll();
} catch (Exception $e) {
    $birSubmissions = [];
}

// Fetch History Data - Approved Applications
try {
    $stmtApproved = $pdo->prepare("SELECT td.*, s.stall_number, s.monthly_rate, td.created_at as approved_date
                                   FROM tenant_details td
                                   LEFT JOIN stalls s ON s.id = td.stall_id
                                   WHERE td.status = 'approved'
                                   ORDER BY td.created_at DESC");
    $stmtApproved->execute();
    $approvedApplications = $stmtApproved->fetchAll();
} catch (Exception $e) {
    $approvedApplications = [];
}

// Fetch History Data - Declined Applications
try {
    $stmtDeclined = $pdo->prepare("SELECT td.*, td.created_at as declined_date
                                   FROM tenant_details td
                                   WHERE td.status = 'declined'
                                   ORDER BY td.created_at DESC");
    $stmtDeclined->execute();
    $declinedApplications = $stmtDeclined->fetchAll();
} catch (Exception $e) {
    $declinedApplications = [];
}

// Fetch History Data - Paid Tenants
try {
    $stmtPaidHistory = $pdo->prepare("SELECT p.*, td.tradename, td.company_name, td.email, td.mobile, s.stall_number, u.username
                                      FROM payments p
                                      INNER JOIN users u ON p.user_id = u.id
                                      LEFT JOIN tenant_details td ON td.user_id = p.user_id
                                      LEFT JOIN stalls s ON s.id = td.stall_id
                                      WHERE p.status = 'approved'
                                      ORDER BY p.payment_date DESC");
    $stmtPaidHistory->execute();
    $paidHistory = $stmtPaidHistory->fetchAll();
} catch (Exception $e) {
    $paidHistory = [];
}

// Fetch History Data - Unpaid Tenants
try {
    $stmtUnpaidHistory = $pdo->prepare("SELECT td.*, s.stall_number, s.monthly_rate
                                        FROM tenant_details td
                                        LEFT JOIN stalls s ON s.id = td.stall_id
                                        LEFT JOIN payments p ON td.user_id = p.user_id AND p.status = 'approved'
                                        WHERE td.status = 'approved' AND p.id IS NULL
                                        ORDER BY td.created_at DESC");
    $stmtUnpaidHistory->execute();
    $unpaidHistory = $stmtUnpaidHistory->fetchAll();
} catch (Exception $e) {
    $unpaidHistory = [];
}

// Dashboard analytics datasets
$monthsKeys = [];
$monthsLabels = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime(date('Y-m-01') . " -$i months");
    $key = date('Y-m', $ts);
    $monthsKeys[] = $key;
    $monthsLabels[] = date('M', $ts);
}
$paymentsApprovedSeries = array_fill(0, count($monthsKeys), 0);
$paymentsOtherSeries = array_fill(0, count($monthsKeys), 0);
foreach ($payments as $p) {
    $key = date('Y-m', strtotime($p['payment_date']));
    $idx = array_search($key, $monthsKeys);
    if ($idx !== false) {
        if (strtolower($p['status']) === 'approved') {
            $paymentsApprovedSeries[$idx]++;
        } else {
            $paymentsOtherSeries[$idx]++;
        }
    }
}
$applicationsSeries = array_fill(0, count($monthsKeys), 0);
foreach ($applications as $a) {
    $key = date('Y-m', strtotime($a['created_at']));
    $idx = array_search($key, $monthsKeys);
    if ($idx !== false) {
        $applicationsSeries[$idx]++;
    }
}
$renewalsSeries = array_fill(0, count($monthsKeys), 0);
foreach ($renewalRequests as $r) {
    $key = date('Y-m', strtotime($r['submitted_at']));
    $idx = array_search($key, $monthsKeys);
    if ($idx !== false) {
        $renewalsSeries[$idx]++;
    }
}

// Billing: handle per-tenant bill updates and fetch list
$billingSuccessMessage = '';
$billingErrorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bills'])) {
    $billingMonthRaw = trim($_POST['billing_month'] ?? '');
    if ($billingMonthRaw !== '' && preg_match('/^\d{4}-\d{2}$/', $billingMonthRaw)) {
        $billingMonth = $billingMonthRaw . '-01';
        $waterBills = $_POST['water_bill'] ?? [];
        $electricBills = $_POST['electric_bill'] ?? [];
        try {
            $pdo->beginTransaction();
            $sql = "INSERT INTO tenant_expenses (user_id, water_bill, electric_bill, billing_month)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE water_bill = VALUES(water_bill), electric_bill = VALUES(electric_bill)";
            $stmt = $pdo->prepare($sql);
            $updatedCount = 0;
            $notifiedTenants = [];
            
            foreach ($waterBills as $uid => $wb) {
                $uid = (int)$uid;
                $wbVal = trim((string)$wb);
                $ebVal = trim((string)($electricBills[$uid] ?? ''));
                $hasWB = $wbVal !== '' && is_numeric($wbVal);
                $hasEB = $ebVal !== '' && is_numeric($ebVal);
                if (!$hasWB && !$hasEB) continue;
                $wbFloat = $hasWB ? (float)$wbVal : 0.00;
                $ebFloat = $hasEB ? (float)$ebVal : 0.00;
                $stmt->execute([$uid, $wbFloat, $ebFloat, $billingMonth]);
                $updatedCount++;
                
                // Store tenant info for notifications
                $notifiedTenants[] = [
                    'user_id' => $uid,
                    'water_bill' => $wbFloat,
                    'electric_bill' => $ebFloat
                ];
            }
            $pdo->commit();
            
            // Send notifications and emails to updated tenants
            foreach ($notifiedTenants as $tenant) {
                $userId = $tenant['user_id'];
                $waterBill = number_format($tenant['water_bill'], 2);
                $electricBill = number_format($tenant['electric_bill'], 2);
                $totalBill = number_format($tenant['water_bill'] + $tenant['electric_bill'], 2);
                
                // Get tenant email and username
                $stmtUser = $pdo->prepare("SELECT email, username FROM users WHERE id = ?");
                $stmtUser->execute([$userId]);
                $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
                
                if ($user) {
                    // Insert in-app notification
                    $notificationMessage = "Your utility bills for " . date('F Y', strtotime($billingMonth)) . " have been updated: Water Bill: ₱{$waterBill}, Electric Bill: ₱{$electricBill}, Total: ₱{$totalBill}";
                    $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read, created_at) VALUES (?, ?, 0, NOW())");
                    $stmtNotif->execute([$userId, $notificationMessage]);
                    
                    // Send email notification
                    $mail = new PHPMailer(true);
                    try {
                        $mail->isSMTP();
                        $mail->Host = 'smtp.gmail.com';
                        $mail->SMTPAuth = true;
                        $mail->Username = 'mallxentro5@gmail.com';
                        $mail->Password = 'rkbz qawa xsra ptbq';
                        $mail->SMTPSecure = 'tls';
                        $mail->Port = 587;
                        
                        $mail->setFrom('mallxentro5@gmail.com', 'XentroMall');
                        $mail->addAddress($user['email']);
                        
                        $mail->isHTML(true);
                        $mail->Subject = '💰 Utility Bills Updated - ' . date('F Y', strtotime($billingMonth)) . ' | XentroMall';
                        $mail->Body = "
                        <!DOCTYPE html>
                        <html>
                        <head>
                            <meta charset='UTF-8'>
                            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                        </head>
                        <body style='margin: 0; padding: 0; background-color: #f0f9ff; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", Roboto, \"Helvetica Neue\", Arial, sans-serif;'>
                            <table width='100%' cellpadding='0' cellspacing='0' style='background-color: #f0f9ff; padding: 40px 20px;'>
                                <tr>
                                    <td align='center'>
                                        <table width='600' cellpadding='0' cellspacing='0' style='background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%); border-radius: 24px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1); overflow: hidden;'>
                                            <!-- Header with gradient -->
                                            <tr>
                                                <td style='background: linear-gradient(135deg, #059669 0%, #0ea5e9 100%); padding: 40px 30px; text-align: center;'>
                                                    <h1 style='color: #ffffff; margin: 0; font-size: 28px; font-weight: 700; letter-spacing: -0.5px;'>
                                                        💰 Utility Bills Update
                                                    </h1>
                                                    <p style='color: rgba(255, 255, 255, 0.9); margin: 10px 0 0 0; font-size: 16px;'>
                                                        " . date('F Y', strtotime($billingMonth)) . "
                                                    </p>
                                                </td>
                                            </tr>
                                            
                                            <!-- Content -->
                                            <tr>
                                                <td style='padding: 40px 30px;'>
                                                    <!-- Greeting -->
                                                    <p style='color: #1f2937; font-size: 16px; line-height: 1.6; margin: 0 0 20px 0;'>
                                                        Dear <strong style='color: #059669;'>{$user['username']}</strong>,
                                                    </p>
                                                    
                                                    <p style='color: #4b5563; font-size: 15px; line-height: 1.6; margin: 0 0 30px 0;'>
                                                        Your utility bills for <strong>" . date('F Y', strtotime($billingMonth)) . "</strong> have been updated and are now available in your account.
                                                    </p>
                                                    
                                                    <!-- Bills Card -->
                                                    <table width='100%' cellpadding='0' cellspacing='0' style='background: linear-gradient(135deg, #ecfdf5 0%, #f0f9ff 100%); border-radius: 16px; border: 2px solid #d1fae5; margin: 0 0 30px 0;'>
                                                        <tr>
                                                            <td style='padding: 30px;'>
                                                                <!-- Water Bill -->
                                                                <table width='100%' cellpadding='0' cellspacing='0' style='margin-bottom: 20px;'>
                                                                    <tr>
                                                                        <td style='padding: 15px; background: #ffffff; border-radius: 12px; border-left: 4px solid #0ea5e9;'>
                                                                            <table width='100%'>
                                                                                <tr>
                                                                                    <td style='width: 50px; vertical-align: middle;'>
                                                                                        <div style='width: 48px; height: 48px; background: linear-gradient(135deg, #0ea5e9, #06b6d4); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;'>
                                                                                            💧
                                                                                        </div>
                                                                                    </td>
                                                                                    <td style='padding-left: 15px; vertical-align: middle;'>
                                                                                        <p style='margin: 0; color: #6b7280; font-size: 13px; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px;'>Water Bill</p>
                                                                                        <p style='margin: 5px 0 0 0; color: #1f2937; font-size: 24px; font-weight: 700;'>₱{$waterBill}</p>
                                                                                    </td>
                                                                                </tr>
                                                                            </table>
                                                                        </td>
                                                                    </tr>
                                                                </table>
                                                                
                                                                <!-- Electric Bill -->
                                                                <table width='100%' cellpadding='0' cellspacing='0' style='margin-bottom: 20px;'>
                                                                    <tr>
                                                                        <td style='padding: 15px; background: #ffffff; border-radius: 12px; border-left: 4px solid #f59e0b;'>
                                                                            <table width='100%'>
                                                                                <tr>
                                                                                    <td style='width: 50px; vertical-align: middle;'>
                                                                                        <div style='width: 48px; height: 48px; background: linear-gradient(135deg, #f59e0b, #fbbf24); border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px;'>
                                                                                            ⚡
                                                                                        </div>
                                                                                    </td>
                                                                                    <td style='padding-left: 15px; vertical-align: middle;'>
                                                                                        <p style='margin: 0; color: #6b7280; font-size: 13px; font-weight: 500; text-transform: uppercase; letter-spacing: 0.5px;'>Electric Bill</p>
                                                                                        <p style='margin: 5px 0 0 0; color: #1f2937; font-size: 24px; font-weight: 700;'>₱{$electricBill}</p>
                                                                                    </td>
                                                                                </tr>
                                                                            </table>
                                                                        </td>
                                                                    </tr>
                                                                </table>
                                                                
                                                                <!-- Divider -->
                                                                <div style='height: 2px; background: linear-gradient(to right, #d1fae5, #bfdbfe); margin: 20px 0;'></div>
                                                                
                                                                <!-- Total -->
                                                                <table width='100%' cellpadding='0' cellspacing='0'>
                                                                    <tr>
                                                                        <td style='padding: 20px; background: linear-gradient(135deg, #059669, #0ea5e9); border-radius: 12px; text-align: center;'>
                                                                            <p style='margin: 0; color: rgba(255, 255, 255, 0.9); font-size: 14px; font-weight: 500; text-transform: uppercase; letter-spacing: 1px;'>Total Utilities</p>
                                                                            <p style='margin: 8px 0 0 0; color: #ffffff; font-size: 32px; font-weight: 800;'>₱{$totalBill}</p>
                                                                        </td>
                                                                    </tr>
                                                                </table>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                    
                                                    <!-- Call to Action -->
                                                    <table width='100%' cellpadding='0' cellspacing='0' style='margin: 0 0 30px 0;'>
                                                        <tr>
                                                            <td style='background: #fef3c7; border-left: 4px solid #f59e0b; padding: 20px; border-radius: 12px;'>
                                                                <p style='margin: 0; color: #92400e; font-size: 14px; line-height: 1.6;'>
                                                                    <strong>📌 Action Required:</strong> Please log in to your tenant dashboard to view complete billing details and process your payment.
                                                                </p>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                    
                                                    <!-- Button -->
                                                    <table width='100%' cellpadding='0' cellspacing='0'>
                                                        <tr>
                                                            <td align='center' style='padding: 10px 0;'>
                                                                <a href='http://localhost/Jai/XentroMall/tenant_dashboard.php' style='display: inline-block; background: linear-gradient(135deg, #059669, #0ea5e9); color: #ffffff; text-decoration: none; padding: 16px 40px; border-radius: 12px; font-weight: 600; font-size: 16px; box-shadow: 0 10px 15px -3px rgba(5, 150, 105, 0.3);'>
                                                                    View Dashboard →
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    </table>
                                                </td>
                                            </tr>
                                            
                                            <!-- Footer -->
                                            <tr>
                                                <td style='background: #f8fafc; padding: 30px; text-align: center; border-top: 1px solid #e5e7eb;'>
                                                    <p style='margin: 0 0 10px 0; color: #6b7280; font-size: 13px; line-height: 1.6;'>
                                                        <strong style='color: #059669;'>XentroMall Management System</strong>
                                                    </p>
                                                    <p style='margin: 0; color: #9ca3af; font-size: 12px; line-height: 1.6;'>
                                                        This is an automated notification. Please do not reply to this email.<br>
                                                        For assistance, please contact the mall administration office.
                                                    </p>
                                                    <p style='margin: 15px 0 0 0; color: #d1d5db; font-size: 11px;'>
                                                        © " . date('Y') . " XentroMall. All rights reserved.
                                                    </p>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>
                        </body>
                        </html>
                        ";
                        
                        $mail->send();
                    } catch (Exception $e) {
                        error_log("Failed to send email to user {$userId}: " . $mail->ErrorInfo);
                    }
                }
            }
            
            $billingSuccessMessage = '✅ Successfully distributed bills to ' . $updatedCount . ' tenant(s) for ' . date('F Y', strtotime($billingMonth)) . '. Email notifications and in-app alerts have been sent to all affected tenants. Bills are now available in their dashboards.';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $billingErrorMessage = 'Database error: ' . $e->getMessage();
        }
    } else {
        $billingErrorMessage = 'Invalid billing month. Use YYYY-MM.';
    }
}

// Fetch tenants with latest bills (if table exists)
$billingTenants = [];
try {
    $latestBillsSql = "
        SELECT te1.user_id, te1.water_bill, te1.electric_bill
        FROM tenant_expenses te1
        JOIN (
          SELECT user_id, MAX(id) AS max_id
          FROM tenant_expenses
          GROUP BY user_id
        ) t2 ON te1.user_id = t2.user_id AND te1.id = t2.max_id
    ";
    $sql = "
      SELECT u.id, u.username,
             COALESCE(tb.water_bill, NULL) AS current_water,
             COALESCE(tb.electric_bill, NULL) AS current_electric
      FROM users u
      LEFT JOIN ($latestBillsSql) tb ON tb.user_id = u.id
      WHERE u.role = 'tenant'
      ORDER BY u.username ASC
    ";
    $stmt = $pdo->query($sql);
    $billingTenants = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // fallback if tenant_expenses not present yet
    $stmt = $pdo->prepare("SELECT id, username FROM users WHERE role = 'tenant' ORDER BY username ASC");
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $billingTenants[] = [
            'id' => $r['id'],
            'username' => $r['username'],
            'current_water' => null,
            'current_electric' => null,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
 <head>
  <meta charset="utf-8"/>
  <meta content="width=device-width, initial-scale=1" name="viewport"/>
  <title>Admin Dashboard - XentroMall</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
  <style>
    :root {
      --primary: #059669;
      --primary-dark: #047857;
      --secondary: #0ea5e9;
      --accent: #f59e0b;
      --surface: #ffffff;
      --background: #f8fafc;
    }
    
    body {
      font-family: "Inter", sans-serif;
      background: linear-gradient(135deg, #f0f9ff 0%, #ecfdf5 100%);
    }
    
    .glass-effect {
      background: rgba(255, 255, 255, 0.25);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255, 255, 255, 0.18);
    }
    
    .gradient-primary {
      background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
    }
    
    .gradient-card {
      background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
    }
    
    .hover-lift {
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    .hover-lift:hover {
      transform: translateY(-4px);
      box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
    }
    
    .nav-item {
      position: relative;
      overflow: hidden;
      font-family: 'Poppins', sans-serif;
      font-weight: 500;
      letter-spacing: 0.3px;
    }
    
    .nav-item::before {
      content: '';
      position: absolute;
      top: 0;
      left: -100%;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
      transition: left 0.5s;
    }
    
    .nav-item:hover::before {
      left: 100%;
    }
    
    .nav-item span {
      font-size: 15px;
      text-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
    }
    
    .nav-item i {
      text-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
    }
    
    aside {
      font-family: 'Poppins', sans-serif;
    }
    
    .scrollbar-custom::-webkit-scrollbar {
      width: 6px;
    }
    
    .scrollbar-custom::-webkit-scrollbar-track {
      background: #f1f5f9;
      border-radius: 3px;
    }
    
    .scrollbar-custom::-webkit-scrollbar-thumb {
      background: linear-gradient(135deg, var(--primary), var(--secondary));
      border-radius: 3px;
    }
    
    .table-modern {
      border-collapse: separate;
      border-spacing: 0;
    }
    
    .table-modern thead th {
      background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
      color: white;
      font-weight: 600;
      text-transform: uppercase;
      font-size: 0.75rem;
      letter-spacing: 0.05em;
      padding: 1rem;
      border: none;
    }
    
    .table-modern thead th:first-child {
      border-top-left-radius: 12px;
    }
    
    .table-modern thead th:last-child {
      border-top-right-radius: 12px;
    }
    
    .table-modern tbody tr {
      background: white;
      transition: all 0.2s ease;
    }
    
    .table-modern tbody tr:hover {
      background: #f0fdf4;
      transform: scale(1.01);
    }
    
    .table-modern tbody td {
      padding: 1rem;
      border-bottom: 1px solid #e2e8f0;
    }
    
    .status-badge {
      display: inline-flex;
      align-items: center;
      padding: 0.25rem 0.75rem;
      border-radius: 9999px;
      font-size: 0.75rem;
      font-weight: 500;
    }
    
    .animate-fade-in {
      animation: fadeIn 0.5s ease-in-out;
    }
    
    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(20px); }
      to { opacity: 1; transform: translateY(0); }
    }
    
    .floating-action {
      position: fixed;
      bottom: 2rem;
      right: 2rem;
      z-index: 50;
    }
  </style>
 </head>
 <body class="min-h-screen">
  <!-- Top Header -->
  <header class="gradient-primary shadow-2xl sticky top-0 z-50">
    <div class="max-w-[1400px] mx-auto px-4 lg:px-6 py-4">
      <div class="flex items-center justify-between">
        <!-- Logo and Brand -->
        <div class="flex items-center gap-4">
          <div class="bg-white/20 p-2 rounded-2xl backdrop-blur-sm">
            <img src="img/logo.jpg" alt="XentroMall Logo" class="w-12 h-12 object-contain rounded-lg" />
          </div>
          <div>
            <h1 class="font-bold text-2xl text-white select-none">XentroMall</h1>
            <p class="text-white/80 text-sm">Admin Management System</p>
          </div>
        </div>
        
        <!-- Admin Info and Menu -->
        <div class="flex items-center gap-4">
          <div class="bg-white rounded-2xl px-5 py-3 flex items-center gap-3 shadow-lg border-2 border-emerald-100">
            <div class="w-11 h-11 rounded-full bg-gradient-to-br from-emerald-500 to-blue-500 flex items-center justify-center shadow-md">
              <i class="fas fa-user-shield text-white text-lg"></i>
            </div>
            <div class="flex flex-col">
              <span class="text-xs text-gray-500 font-medium uppercase tracking-wide">Logged in as</span>
              <p class="font-bold text-gray-900 text-base leading-tight"><?php echo htmlspecialchars($admin_username); ?></p>
              <p class="text-emerald-600 text-xs font-medium"><?php echo htmlspecialchars($admin_email); ?></p>
            </div>
          </div>
          
          <div class="relative">
            <button aria-label="Toggle menu" class="glass-effect text-white hover:bg-white/20 transition-colors p-3 rounded-xl" id="adminSettingsToggle">
              <i class="fas fa-ellipsis-v text-lg"></i>
            </button>
            <div id="adminSettingsMenu" class="hidden absolute right-0 top-14 bg-white rounded-2xl shadow-2xl w-56 z-50 overflow-hidden border border-gray-100">
              <a href="admin_settings.php" class="block px-4 py-3 text-gray-700 hover:bg-emerald-50 hover:text-emerald-700 transition-colors border-b border-gray-50">
                <i class="fas fa-cog mr-3"></i>Settings & Profile
              </a>
              <a href="logout.php" class="block px-4 py-3 text-red-600 hover:bg-red-50 transition-colors">
                <i class="fas fa-sign-out-alt mr-3"></i>Logout
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </header>

  <div class="flex gap-6 max-w-[1400px] mx-auto px-4 lg:px-6 py-6">
   <!-- Sidebar -->
   <aside class="gradient-primary rounded-3xl w-72 p-6 flex flex-col gap-6 shadow-2xl text-white relative overflow-hidden">
    <!-- Background decoration -->
    <div class="absolute -top-20 -right-20 w-40 h-40 bg-white/10 rounded-full"></div>
    <div class="absolute -bottom-10 -left-10 w-32 h-32 bg-white/5 rounded-full"></div>
    
    <!-- Navigation -->
    <nav class="flex flex-col gap-2 relative z-10">
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewDashboardLink">
        <i class="fas fa-chart-pie text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Dashboard</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewTenantsLink">
        <i class="fas fa-users text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Tenants</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewApplicationsLink">
        <i class="fas fa-file-alt text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Applications</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all group" href="stall_page.php">
        <i class="fas fa-store text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Stall Management</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all group" href="admin_work_permits.php">
        <i class="fas fa-hard-hat text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Work Permits</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewRenewalLink">
        <i class="fas fa-sync-alt text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Renewal</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewPaymentsLink">
        <i class="fas fa-credit-card text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Payments</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewBillingLink">
        <i class="fas fa-file-invoice-dollar text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Billing</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all cursor-pointer group" id="viewHistoryLink">
        <i class="fas fa-history text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">History</span>
      </a>
      
      <div class="h-px bg-white/30 my-2 mx-4"></div>
      
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all group" href="posting.php">
        <i class="fas fa-bullhorn text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Announcements</span>
      </a>
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl hover:bg-white/15 transition-all group" href="admin_register.php">
        <i class="fas fa-user-plus text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Register Admin</span>
      </a>
      
      <div class="mt-2"></div>
      
      <a class="nav-item flex items-center gap-4 px-5 py-3.5 rounded-xl bg-red-500/20 hover:bg-red-500/30 text-red-50 hover:text-white transition-all group" href="logout.php">
        <i class="fas fa-sign-out-alt text-xl group-hover:scale-110 transition-transform"></i>
        <span class="font-semibold">Logout</span>
      </a>
    </nav>
   </aside>
   <!-- Main content -->
   <main class="flex-1 flex flex-col gap-6 overflow-auto scrollbar-custom" style="max-height: 90vh;">
    <!-- Success/Error Messages -->
    <?php if (isset($_SESSION['success_message'])): ?>
      <div class="bg-gradient-to-r from-emerald-50 to-green-50 border-l-4 border-emerald-500 text-emerald-700 px-6 py-4 rounded-2xl shadow-md animate-fade-in flex items-center gap-3">
        <i class="fas fa-check-circle text-2xl"></i>
        <span class="font-medium"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></span>
      </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error_message'])): ?>
      <div class="bg-gradient-to-r from-red-50 to-pink-50 border-l-4 border-red-500 text-red-700 px-6 py-4 rounded-2xl shadow-md animate-fade-in flex items-center gap-3">
        <i class="fas fa-exclamation-circle text-2xl"></i>
        <span class="font-medium"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></span>
      </div>
    <?php endif; ?>
    
    <header class="animate-fade-in">
     <div class="flex items-center justify-between mb-2">
       <div>
         <h2 class="font-bold text-3xl text-gray-900" id="sectionTitle">Dashboard</h2>
         <p class="text-gray-600 mt-1">Welcome back! Here's what's happening with your mall today.</p>
       </div>
       <div class="flex items-center gap-3">
         <div class="bg-white rounded-2xl px-4 py-2 shadow-sm border border-gray-100">
           <span class="text-sm text-gray-600">Today: </span>
           <span class="font-semibold text-gray-900" id="currentDate"></span>
         </div>
       </div>
     </div>
    </header>

    <section id="dashboardSection" class="space-y-6 animate-fade-in">
      <!-- Stats Cards -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        <div id="totalTenantsBox" class="cursor-pointer hover-lift gradient-card rounded-3xl p-6 shadow-lg border border-gray-100 relative overflow-hidden group">
          <div class="absolute -top-4 -right-4 w-24 h-24 bg-emerald-100 rounded-full opacity-50 group-hover:scale-110 transition-transform duration-500"></div>
          <div class="relative z-10">
            <div class="flex items-center justify-between mb-4">
              <div class="w-14 h-14 bg-emerald-500 rounded-2xl flex items-center justify-center shadow-lg">
                <i class="fas fa-users text-white text-xl"></i>
              </div>
              <div class="text-right">
                <div class="text-3xl font-bold text-gray-900 mb-1">
                  <?php echo htmlspecialchars($totalTenants); ?>
                </div>
                <div class="text-emerald-600 text-sm font-medium">+12% from last month</div>
              </div>
            </div>
            <h3 class="text-gray-700 font-semibold">Total Tenants</h3>
            <p class="text-gray-500 text-sm mt-1">Active tenant accounts</p>
          </div>
        </div>

        <div class="hover-lift gradient-card rounded-3xl p-6 shadow-lg border border-gray-100 relative overflow-hidden group">
          <div class="absolute -top-4 -right-4 w-24 h-24 bg-blue-100 rounded-full opacity-50 group-hover:scale-110 transition-transform duration-500"></div>
          <div class="relative z-10">
            <div class="flex items-center justify-between mb-4">
              <div class="w-14 h-14 bg-blue-500 rounded-2xl flex items-center justify-center shadow-lg">
                <i class="fas fa-check-circle text-white text-xl"></i>
              </div>
              <div class="text-right">
                <div class="text-3xl font-bold text-gray-900 mb-1">
                  <?php echo htmlspecialchars($paidTenants); ?>
                </div>
                <div class="text-blue-600 text-sm font-medium">+8% from last month</div>
              </div>
            </div>
            <h3 class="text-gray-700 font-semibold">Paid Tenants</h3>
            <p class="text-gray-500 text-sm mt-1">Up-to-date payments</p>
          </div>
        </div>

        <div class="hover-lift gradient-card rounded-3xl p-6 shadow-lg border border-gray-100 relative overflow-hidden group">
          <div class="absolute -top-4 -right-4 w-24 h-24 bg-red-100 rounded-full opacity-50 group-hover:scale-110 transition-transform duration-500"></div>
          <div class="relative z-10">
            <div class="flex items-center justify-between mb-4">
              <div class="w-14 h-14 bg-red-500 rounded-2xl flex items-center justify-center shadow-lg">
                <i class="fas fa-exclamation-triangle text-white text-xl"></i>
              </div>
              <div class="text-right">
                <div class="text-3xl font-bold text-gray-900 mb-1">
                  <?php echo htmlspecialchars($unpaidTenants); ?>
                </div>
                <div class="text-red-600 text-sm font-medium">-5% from last month</div>
              </div>
            </div>
            <h3 class="text-gray-700 font-semibold">Unpaid Tenants</h3>
            <p class="text-gray-500 text-sm mt-1">Pending payments</p>
          </div>
        </div>

        <div class="hover-lift gradient-card rounded-3xl p-6 shadow-lg border border-gray-100 relative overflow-hidden group">
          <div class="absolute -top-4 -right-4 w-24 h-24 bg-amber-100 rounded-full opacity-50 group-hover:scale-110 transition-transform duration-500"></div>
          <div class="relative z-10">
            <div class="flex items-center justify-between mb-4">
              <div class="w-14 h-14 bg-amber-500 rounded-2xl flex items-center justify-center shadow-lg">
                <i class="fas fa-chart-line text-white text-xl"></i>
              </div>
              <div class="text-right">
                <div class="text-3xl font-bold text-gray-900 mb-1">
                  <?php echo htmlspecialchars($overallTenantsPaid); ?>
                </div>
                <div class="text-amber-600 text-sm font-medium">+15% from last month</div>
              </div>
            </div>
            <h3 class="text-gray-700 font-semibold">Total Payments</h3>
            <p class="text-gray-500 text-sm mt-1">Overall transactions</p>
          </div>
        </div>
      </div>

      <!-- Charts Section -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="gradient-card rounded-3xl p-6 shadow-lg border border-gray-100">
          <div class="flex items-center justify-between mb-6">
            <div>
              <h3 class="text-lg font-bold text-gray-900">Tenant Status</h3>
              <p class="text-gray-500 text-sm">Payment status breakdown</p>
            </div>
            <div class="w-3 h-3 bg-emerald-500 rounded-full animate-pulse"></div>
          </div>
          <div class="h-64 flex items-center justify-center">
            <canvas id="tenantsDoughnut"></canvas>
          </div>
        </div>

        <div class="gradient-card rounded-3xl p-6 shadow-lg border border-gray-100">
          <div class="flex items-center justify-between mb-6">
            <div>
              <h3 class="text-lg font-bold text-gray-900">Payment Trends</h3>
              <p class="text-gray-500 text-sm">Last 6 months overview</p>
            </div>
            <div class="flex items-center gap-4">
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 bg-emerald-500 rounded-full"></div>
                <span class="text-sm text-gray-600">Approved</span>
              </div>
              <div class="flex items-center gap-2">
                <div class="w-3 h-3 bg-amber-500 rounded-full"></div>
                <span class="text-sm text-gray-600">Pending</span>
              </div>
            </div>
          </div>
          <div class="h-64">
            <canvas id="paymentsBar"></canvas>
          </div>
        </div>
      </div>

      <!-- Quick Actions -->
      <div class="gradient-card rounded-3xl p-6 shadow-lg border border-gray-100">
        <h3 class="text-lg font-bold text-gray-900 mb-4">Quick Actions</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
          <button class="flex flex-col items-center gap-3 p-4 rounded-2xl bg-emerald-50 hover:bg-emerald-100 transition-colors group" id="quickApplications">
            <div class="w-12 h-12 bg-emerald-500 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
              <i class="fas fa-file-alt text-white"></i>
            </div>
            <span class="text-sm font-medium text-gray-700">View Applications</span>
          </button>
          <button class="flex flex-col items-center gap-3 p-4 rounded-2xl bg-blue-50 hover:bg-blue-100 transition-colors group" id="quickPayments">
            <div class="w-12 h-12 bg-blue-500 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
              <i class="fas fa-credit-card text-white"></i>
            </div>
            <span class="text-sm font-medium text-gray-700">Manage Payments</span>
          </button>
          <button class="flex flex-col items-center gap-3 p-4 rounded-2xl bg-purple-50 hover:bg-purple-100 transition-colors group" id="quickMaintenance">
            <div class="w-12 h-12 bg-purple-500 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
              <i class="fas fa-tools text-white"></i>
            </div>
            <span class="text-sm font-medium text-gray-700">Maintenance</span>
          </button>
          <button class="flex flex-col items-center gap-3 p-4 rounded-2xl bg-amber-50 hover:bg-amber-100 transition-colors group" id="quickBilling">
            <div class="w-12 h-12 bg-amber-500 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
              <i class="fas fa-file-invoice-dollar text-white"></i>
            </div>
            <span class="text-sm font-medium text-gray-700">Billing</span>
          </button>
        </div>
      </div>
    </section>

    <!-- Tenants Section -->
    <section id="tenantsSection" class="hidden space-y-6 animate-fade-in">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">👥 All Tenants</h1>
          <p class="text-gray-600 mt-1">View and manage all approved tenants</p>
        </div>
        <div class="bg-gradient-to-br from-emerald-100 to-blue-100 text-emerald-700 px-5 py-3 rounded-2xl font-semibold shadow-md border border-emerald-200">
          <i class="fas fa-users mr-2"></i>
          <?php echo count($allTenants); ?> Tenants
        </div>
      </div>

      <?php if ($allTenants): ?>
        <div class="grid grid-cols-1 gap-3">
          <?php foreach ($allTenants as $index => $tenant): ?>
            <div class="gradient-card rounded-2xl shadow-lg overflow-hidden border border-gray-100">
              <!-- Collapsed View - Name Only -->
              <div class="p-5 flex items-center justify-between cursor-pointer hover:bg-gray-50 transition-colors" onclick="toggleTenantDetails(<?php echo $index; ?>)">
                <div class="flex items-center gap-4 flex-1">
                  <div class="w-12 h-12 bg-gradient-to-br from-emerald-400 to-blue-500 rounded-xl flex items-center justify-center text-white font-bold text-lg shadow-lg">
                    <?php echo strtoupper(substr($tenant['tradename'], 0, 2)); ?>
                  </div>
                  <div class="flex-1">
                    <h3 class="text-lg font-bold text-gray-900"><?php echo htmlspecialchars($tenant['tradename']); ?></h3>
                    <p class="text-sm text-gray-500">
                      <i class="fas fa-building mr-1"></i>
                      <?php echo htmlspecialchars($tenant['company_name']); ?>
                    </p>
                  </div>
                  <div class="flex items-center gap-3">
                    <?php if ($tenant['stall_number']): ?>
                      <span class="px-3 py-1 rounded-lg text-sm font-semibold bg-blue-100 text-blue-700">
                        <i class="fas fa-store mr-1"></i><?php echo htmlspecialchars($tenant['stall_number']); ?>
                      </span>
                    <?php endif; ?>
                    <button class="px-4 py-2 bg-gradient-to-r from-emerald-500 to-blue-500 text-white rounded-xl hover:from-emerald-600 hover:to-blue-600 transition-all font-medium shadow-md">
                      <i class="fas fa-chevron-down mr-2" id="chevron-<?php echo $index; ?>"></i>View Details
                    </button>
                  </div>
                </div>
              </div>

              <!-- Expanded View - Full Details (Hidden by default) -->
              <div id="tenant-details-<?php echo $index; ?>" class="hidden border-t border-gray-200 bg-gray-50 p-6">
                <!-- Stall & Contract Info -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                  <div class="bg-gradient-to-br from-blue-50 to-cyan-50 p-4 rounded-xl border-2 border-blue-200">
                    <div class="flex items-center gap-3 mb-2">
                      <div class="w-10 h-10 bg-blue-500 rounded-xl flex items-center justify-center">
                        <i class="fas fa-store text-white"></i>
                      </div>
                      <div>
                        <p class="text-xs text-blue-600 font-semibold uppercase">Stall Number</p>
                        <p class="text-2xl font-bold text-blue-900">
                          <?php echo $tenant['stall_number'] ? htmlspecialchars($tenant['stall_number']) : 'Not Assigned'; ?>
                        </p>
                      </div>
                    </div>
                    <?php if ($tenant['monthly_rate']): ?>
                      <p class="text-sm text-blue-700 mt-2">
                        <i class="fas fa-money-bill-wave mr-1"></i>
                        Monthly Rate: <span class="font-bold">₱<?php echo number_format($tenant['monthly_rate'], 2); ?></span>
                      </p>
                    <?php endif; ?>
                  </div>

                  <div class="bg-gradient-to-br from-purple-50 to-pink-50 p-4 rounded-xl border-2 border-purple-200">
                    <div class="flex items-center gap-3 mb-2">
                      <div class="w-10 h-10 bg-purple-500 rounded-xl flex items-center justify-center">
                        <i class="fas fa-file-contract text-white"></i>
                      </div>
                      <div class="flex-1">
                        <p class="text-xs text-purple-600 font-semibold uppercase">Contract Status</p>
                        <?php if ($tenant['lease_start_date'] && $tenant['lease_expiration_date']): ?>
                          <?php 
                            $today = new DateTime();
                            $expiration = new DateTime($tenant['lease_expiration_date']);
                            $daysLeft = $today->diff($expiration)->days;
                            $isExpired = $today > $expiration;
                          ?>
                          <p class="text-lg font-bold <?php echo $isExpired ? 'text-red-600' : 'text-purple-900'; ?>">
                            <?php echo $isExpired ? 'Expired' : ucfirst($tenant['contract_status'] ?? 'Active'); ?>
                          </p>
                        <?php else: ?>
                          <p class="text-lg font-bold text-gray-500">No Contract</p>
                        <?php endif; ?>
                      </div>
                    </div>
                    <?php if ($tenant['lease_start_date'] && $tenant['lease_expiration_date']): ?>
                      <div class="text-xs text-purple-700 space-y-1 mt-2">
                        <p><i class="fas fa-calendar-check mr-1"></i>Start: <span class="font-semibold"><?php echo date('M d, Y', strtotime($tenant['lease_start_date'])); ?></span></p>
                        <p><i class="fas fa-calendar-times mr-1"></i>End: <span class="font-semibold"><?php echo date('M d, Y', strtotime($tenant['lease_expiration_date'])); ?></span></p>
                        <?php if (!$isExpired): ?>
                          <p class="text-purple-900 font-bold mt-2">
                            <i class="fas fa-hourglass-half mr-1"></i><?php echo $daysLeft; ?> days remaining
                          </p>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                  <div class="bg-white p-3 rounded-xl border border-gray-200">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-briefcase mr-1"></i>Business Type</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['business_type']); ?></p>
                  </div>
                  <div class="bg-white p-3 rounded-xl border border-gray-200">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-user mr-1"></i>Contact Person</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['contact_person']); ?></p>
                  </div>
                  <div class="bg-white p-3 rounded-xl border border-gray-200">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-phone mr-1"></i>Mobile</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['mobile']); ?></p>
                  </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  <div class="bg-white p-3 rounded-xl border border-gray-200">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                    <p class="font-semibold text-gray-900 text-sm truncate"><?php echo htmlspecialchars($tenant['email']); ?></p>
                  </div>
                  <div class="bg-white p-3 rounded-xl border border-gray-200">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-map-marker-alt mr-1"></i>Location</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($tenant['store_location']); ?></p>
                  </div>
                </div>

                <div class="flex items-center justify-between pt-4 mt-4 border-t border-gray-300">
                  <div class="text-sm text-gray-600">
                    <i class="fas fa-calendar mr-1"></i>
                    Joined: <?php echo date('M d, Y', strtotime($tenant['created_at'])); ?>
                  </div>
                  <div class="flex gap-2">
                    <button onclick="openEditContractModal(<?php echo $tenant['id']; ?>, '<?php echo htmlspecialchars($tenant['tradename']); ?>', '<?php echo $tenant['lease_start_date'] ?? ''; ?>', '<?php echo $tenant['lease_expiration_date'] ?? ''; ?>')" class="px-4 py-2 bg-purple-500 text-white rounded-xl hover:bg-purple-600 transition-colors font-medium">
                      <i class="fas fa-edit mr-2"></i>Edit Contract
                    </button>
                    <button class="px-4 py-2 bg-emerald-500 text-white rounded-xl hover:bg-emerald-600 transition-colors font-medium">
                      <i class="fas fa-envelope mr-2"></i>Contact
                    </button>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="gradient-card rounded-2xl p-12 text-center shadow-lg border border-gray-100">
          <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-users text-gray-400 text-3xl"></i>
          </div>
          <h3 class="text-xl font-bold text-gray-900 mb-2">No Tenants Found</h3>
          <p class="text-gray-600">There are currently no approved tenants in the system.</p>
        </div>
      <?php endif; ?>
    </section>

    <section id="applicationsSection" class="hidden space-y-6 animate-fade-in">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">Application Submissions</h1>
          <p class="text-gray-600 mt-1">Review and manage tenant applications</p>
        </div>
        <div class="bg-emerald-100 text-emerald-700 px-4 py-2 rounded-xl font-semibold">
          <i class="fas fa-file-alt mr-2"></i>
          <?php echo count($applications); ?> Applications
        </div>
      </div>

      <!-- Success/Warning Messages -->
      <?php if (isset($_SESSION['success'])): ?>
        <div class="mb-4 rounded-2xl bg-gradient-to-r from-emerald-50 to-green-50 text-emerald-700 px-6 py-4 border-l-4 border-emerald-500 shadow-md flex items-center gap-3">
          <i class="fas fa-check-circle text-2xl"></i>
          <span class="font-medium"><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></span>
        </div>
      <?php endif; ?>
      <?php if (isset($_SESSION['warning'])): ?>
        <div class="mb-4 rounded-2xl bg-gradient-to-r from-amber-50 to-orange-50 text-amber-700 px-6 py-4 border-l-4 border-amber-500 shadow-md flex items-center gap-3">
          <i class="fas fa-exclamation-triangle text-2xl"></i>
          <span class="font-medium"><?php echo htmlspecialchars($_SESSION['warning']); unset($_SESSION['warning']); ?></span>
        </div>
      <?php endif; ?>
      <?php if (isset($_SESSION['error'])): ?>
        <div class="mb-4 rounded-2xl bg-gradient-to-r from-red-50 to-pink-50 text-red-700 px-6 py-4 border-l-4 border-red-500 shadow-md flex items-center gap-3">
          <i class="fas fa-exclamation-circle text-2xl"></i>
          <span class="font-medium"><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></span>
        </div>
      <?php endif; ?>

      <?php if ($applications): ?>
        <div class="grid grid-cols-1 gap-4">
          <?php foreach ($applications as $app): ?>
            <div class="gradient-card rounded-2xl shadow-lg overflow-hidden hover-lift border border-gray-100">
              <div class="p-6">
                <!-- Header Row -->
                <div class="flex items-start justify-between mb-4">
                  <div class="flex-1">
                    <div class="flex items-center gap-3 mb-2">
                      <div class="w-12 h-12 bg-gradient-to-br from-emerald-400 to-blue-500 rounded-xl flex items-center justify-center text-white font-bold text-lg">
                        <?php echo strtoupper(substr($app['tradename'], 0, 2)); ?>
                      </div>
                      <div>
                        <h3 class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($app['tradename']); ?></h3>
                        <p class="text-sm text-gray-500">
                          <i class="fas fa-user mr-1"></i>
                          User ID: <?php echo htmlspecialchars($app['user_id']); ?>
                          <span class="mx-2">•</span>
                          <i class="fas fa-calendar mr-1"></i>
                          <?php echo date('M d, Y', strtotime($app['created_at'])); ?>
                        </p>
                      </div>
                    </div>
                  </div>
                  <div class="flex gap-2">
                    <a href="approval.php?id=<?php echo urlencode($app['id']); ?>&status=approved" class="bg-green-500 hover:bg-green-600 text-white px-4 py-2 rounded-xl transition-all flex items-center gap-2 font-medium shadow-sm">
                      <i class="fas fa-check-circle"></i>
                      <span>Approve</span>
                    </a>
                    <a href="approval.php?id=<?php echo urlencode($app['id']); ?>&status=declined" class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-xl transition-all flex items-center gap-2 font-medium shadow-sm">
                      <i class="fas fa-times-circle"></i>
                      <span>Decline</span>
                    </a>
                  </div>
                </div>

                <!-- Details Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-building mr-1"></i>Company</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($app['company_name']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-briefcase mr-1"></i>Business Type</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($app['business_type']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-map-marker-alt mr-1"></i>Location</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($app['store_location']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-phone mr-1"></i>Contact</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($app['mobile']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                    <p class="font-semibold text-gray-900 text-sm truncate"><?php echo htmlspecialchars($app['email']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-id-card mr-1"></i>TIN</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($app['tin']); ?></p>
                  </div>
                </div>

                <!-- Expandable Details -->
                <details class="group">
                  <summary class="cursor-pointer text-emerald-600 font-medium hover:text-emerald-700 flex items-center gap-2">
                    <i class="fas fa-chevron-right group-open:rotate-90 transition-transform"></i>
                    View More Details
                  </summary>
                  <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-3 pl-6">
                    <div>
                      <p class="text-xs text-gray-500">Store Premises</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['store_premises']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Ownership</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['ownership']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Business Address</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['business_address']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Tenant Representative</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['tenant_representative']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Contact Person</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['contact_person']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Position</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['position']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Office Tel</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['office_tel']); ?></p>
                    </div>
                    <div>
                      <p class="text-xs text-gray-500">Prepared By</p>
                      <p class="font-medium text-gray-900"><?php echo htmlspecialchars($app['prepared_by']); ?></p>
                    </div>
                  </div>
                </details>

                <!-- Documents Section -->
                <div class="mt-4 pt-4 border-t border-gray-200">
                  <?php if (!empty($app['documents'])): ?>
                    <a href="view_documents.php?id=<?php echo urlencode($app['id']); ?>" target="_blank" class="inline-flex items-center gap-2 bg-blue-500 hover:bg-blue-600 text-white px-6 py-3 rounded-xl transition-all font-medium shadow-sm">
                      <i class="fas fa-folder-open"></i>
                      <span>View Documents</span>
                      <i class="fas fa-external-link-alt text-xs"></i>
                    </a>
                  <?php else: ?>
                    <div class="inline-flex items-center gap-2 bg-gray-100 text-gray-500 px-6 py-3 rounded-xl">
                      <i class="fas fa-folder-open"></i>
                      <span>No Documents</span>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="gradient-card rounded-3xl shadow-lg p-12 text-center">
          <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <i class="fas fa-inbox text-5xl text-gray-400"></i>
          </div>
          <h2 class="text-2xl font-bold text-gray-900 mb-2">No Applications Yet</h2>
          <p class="text-gray-600">Application submissions will appear here for review.</p>
        </div>
      <?php endif; ?>
    </section>

    <section id="renewalSection" class="hidden space-y-6 animate-fade-in">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">Contract Renewals</h1>
          <p class="text-gray-600 mt-1">Manage contract renewal requests and expiring contracts</p>
        </div>
        <div class="bg-purple-100 text-purple-700 px-4 py-2 rounded-xl font-semibold">
          <i class="fas fa-sync-alt mr-2"></i>
          <?php echo count($contractRenewals); ?> Pending Renewals
        </div>
      </div>

      <!-- Pending Renewal Requests -->
      <?php if ($contractRenewals): ?>
        <div class="mb-8">
          <h2 class="text-xl font-bold text-gray-900 mb-4">
            <i class="fas fa-clock text-purple-600 mr-2"></i>Pending Renewal Requests
          </h2>
          <div class="grid grid-cols-1 gap-4">
            <?php foreach ($contractRenewals as $renewal): ?>
              <div class="gradient-card rounded-2xl shadow-lg overflow-hidden hover-lift border border-gray-100">
                <div class="p-6">
                  <div class="flex items-start justify-between mb-4">
                    <div class="flex-1">
                      <div class="flex items-center gap-3 mb-2">
                        <div class="w-12 h-12 bg-gradient-to-br from-purple-400 to-pink-500 rounded-xl flex items-center justify-center text-white font-bold text-lg">
                          <?php echo strtoupper(substr($renewal['tradename'], 0, 2)); ?>
                        </div>
                        <div>
                          <h3 class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($renewal['tradename']); ?></h3>
                          <p class="text-sm text-gray-500">
                            <i class="fas fa-store mr-1"></i>
                            Stall: <?php echo htmlspecialchars($renewal['stall_number'] ?? 'N/A'); ?>
                            <span class="mx-2">•</span>
                            <i class="fas fa-calendar mr-1"></i>
                            Submitted: <?php echo date('M d, Y', strtotime($renewal['submitted_at'])); ?>
                          </p>
                        </div>
                      </div>
                    </div>
                    <span class="px-3 py-1 rounded-full text-sm font-semibold bg-amber-100 text-amber-700">
                      <i class="fas fa-clock mr-1"></i>Pending
                    </span>
                  </div>

                  <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div class="bg-gray-50 p-3 rounded-xl">
                      <p class="text-xs text-gray-500 mb-1"><i class="fas fa-calendar-times mr-1"></i>Old Contract End</p>
                      <p class="font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($renewal['old_expiration'])); ?></p>
                    </div>
                    <div class="bg-gray-50 p-3 rounded-xl">
                      <p class="text-xs text-gray-500 mb-1"><i class="fas fa-money-bill-wave mr-1"></i>Monthly Rate</p>
                      <p class="font-semibold text-gray-900">₱<?php echo number_format($renewal['monthly_rate'], 2); ?></p>
                    </div>
                    <div class="bg-gray-50 p-3 rounded-xl">
                      <p class="text-xs text-gray-500 mb-1"><i class="fas fa-receipt mr-1"></i>Total Amount</p>
                      <p class="font-semibold text-emerald-600 text-lg">₱<?php echo number_format($renewal['total_amount'], 2); ?></p>
                    </div>
                  </div>

                  <?php if ($renewal['late_renewal_fee'] > 0): ?>
                    <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-xl">
                      <p class="text-sm text-red-700">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        <strong>Late Renewal Fee:</strong> ₱<?php echo number_format($renewal['late_renewal_fee'], 2); ?>
                      </p>
                    </div>
                  <?php endif; ?>

                  <?php if ($renewal['payment_proof']): ?>
                    <div class="mb-4 p-3 bg-blue-50 border border-blue-200 rounded-xl">
                      <div class="flex items-center justify-between">
                        <p class="text-sm text-blue-700">
                          <i class="fas fa-file-image mr-2"></i>Payment proof uploaded
                        </p>
                        <a href="<?php echo htmlspecialchars($renewal['payment_proof']); ?>" target="_blank" class="text-blue-600 hover:text-blue-700 font-medium text-sm">
                          <i class="fas fa-external-link-alt mr-1"></i>View
                        </a>
                      </div>
                    </div>
                  <?php endif; ?>

                  <div class="flex gap-3 pt-4 border-t border-gray-200">
                    <a href="renewal_approval.php?id=<?php echo $renewal['id']; ?>&action=approve" class="flex-1 bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-semibold shadow-md">
                      <i class="fas fa-check-circle text-lg"></i>
                      <span>Approve Renewal</span>
                    </a>
                    <a href="renewal_approval.php?id=<?php echo $renewal['id']; ?>&action=decline" class="flex-1 bg-red-500 hover:bg-red-600 text-white px-6 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-semibold shadow-md">
                      <i class="fas fa-times-circle text-lg"></i>
                      <span>Decline</span>
                    </a>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Expiring Contracts -->
      <?php if ($expiringContracts): ?>
        <div>
          <h2 class="text-xl font-bold text-gray-900 mb-4">
            <i class="fas fa-exclamation-triangle text-orange-600 mr-2"></i>Expiring Contracts (Next 30 Days)
          </h2>
          <div class="grid grid-cols-1 gap-4">
            <?php foreach ($expiringContracts as $contract): ?>
              <?php 
                $daysLeft = $contract['days_remaining'];
                $statusColor = $daysLeft <= 7 ? 'red' : ($daysLeft <= 14 ? 'orange' : 'yellow');
                $statusText = $daysLeft < 0 ? 'Expired' : ($daysLeft == 0 ? 'Expires Today' : $daysLeft . ' days left');
              ?>
              <div class="gradient-card rounded-2xl shadow-lg overflow-hidden border-l-4 border-<?php echo $statusColor; ?>-500">
                <div class="p-6">
                  <div class="flex items-start justify-between">
                    <div class="flex-1">
                      <div class="flex items-center gap-3 mb-2">
                        <div class="w-10 h-10 bg-gradient-to-br from-orange-400 to-red-500 rounded-lg flex items-center justify-center text-white font-bold">
                          <?php echo strtoupper(substr($contract['tradename'], 0, 2)); ?>
                        </div>
                        <div>
                          <h3 class="text-lg font-bold text-gray-900"><?php echo htmlspecialchars($contract['tradename']); ?></h3>
                          <p class="text-sm text-gray-500">
                            <i class="fas fa-store mr-1"></i>
                            Stall: <?php echo htmlspecialchars($contract['stall_number'] ?? 'N/A'); ?>
                          </p>
                        </div>
                      </div>
                    </div>
                    <span class="px-3 py-1 rounded-full text-sm font-semibold bg-<?php echo $statusColor; ?>-100 text-<?php echo $statusColor; ?>-700">
                      <?php echo $statusText; ?>
                    </span>
                  </div>

                  <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mt-4">
                    <div class="bg-gray-50 p-3 rounded-lg">
                      <p class="text-xs text-gray-500">Contract Start</p>
                      <p class="font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($contract['lease_start_date'])); ?></p>
                    </div>
                    <div class="bg-gray-50 p-3 rounded-lg">
                      <p class="text-xs text-gray-500">Contract End</p>
                      <p class="font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($contract['lease_expiration_date'])); ?></p>
                    </div>
                    <div class="bg-gray-50 p-3 rounded-lg">
                      <p class="text-xs text-gray-500">Contact</p>
                      <p class="font-semibold text-gray-900 text-sm"><?php echo htmlspecialchars($contract['mobile'] ?? $contract['email']); ?></p>
                    </div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if (!$contractRenewals && !$expiringContracts): ?>
        <div class="gradient-card rounded-3xl shadow-lg p-12 text-center">
          <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <i class="fas fa-sync-alt text-5xl text-gray-400"></i>
          </div>
          <h2 class="text-2xl font-bold text-gray-900 mb-2">No Renewal Requests</h2>
          <p class="text-gray-600">Contract renewal requests will appear here for review.</p>
        </div>
      <?php endif; ?>
    </section>

    <section id="paymentsSection" class="hidden space-y-6 animate-fade-in">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">Payment Management</h1>
          <p class="text-gray-600 mt-1">Review and approve tenant payment submissions</p>
        </div>
        <div class="bg-blue-100 text-blue-700 px-4 py-2 rounded-xl font-semibold">
          <i class="fas fa-credit-card mr-2"></i>
          <?php echo count($payments); ?> Payments
        </div>
      </div>

      <?php if ($payments): ?>
        <div class="grid grid-cols-1 gap-4">
          <?php foreach ($payments as $pay): ?>
            <?php 
              $statusColor = strtolower($pay['status']) === 'approved' ? 'emerald' : 
                            (strtolower($pay['status']) === 'declined' ? 'red' : 'amber');
              $statusIcon = strtolower($pay['status']) === 'approved' ? 'check-circle' : 
                           (strtolower($pay['status']) === 'declined' ? 'times-circle' : 'clock');
            ?>
            <div class="gradient-card rounded-2xl shadow-lg overflow-hidden hover-lift border border-gray-100">
              <div class="p-6">
                <!-- Header Row -->
                <div class="flex items-start justify-between mb-4">
                  <div class="flex-1">
                    <div class="flex items-center gap-3 mb-2">
                      <div class="w-12 h-12 bg-gradient-to-br from-blue-400 to-purple-500 rounded-xl flex items-center justify-center text-white font-bold text-lg">
                        <?php echo strtoupper(substr($pay['username'], 0, 2)); ?>
                      </div>
                      <div>
                        <h3 class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($pay['username']); ?></h3>
                        <p class="text-sm text-gray-500">
                          <i class="fas fa-hashtag mr-1"></i>
                          Payment ID: <?php echo htmlspecialchars($pay['id']); ?>
                          <span class="mx-2">•</span>
                          <i class="fas fa-calendar mr-1"></i>
                          <?php echo date('M d, Y', strtotime($pay['payment_date'])); ?>
                        </p>
                      </div>
                    </div>
                  </div>
                  <div class="flex items-center gap-2">
                    <span class="status-badge bg-<?php echo $statusColor; ?>-100 text-<?php echo $statusColor; ?>-700">
                      <i class="fas fa-<?php echo $statusIcon; ?> mr-1"></i>
                      <?php echo htmlspecialchars(ucfirst($pay['status'])); ?>
                    </span>
                  </div>
                </div>

                <!-- Payment Details Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                  <div class="bg-gray-50 p-4 rounded-xl">
                    <p class="text-xs text-gray-500 mb-2"><i class="fas fa-user mr-1"></i>Tenant Information</p>
                    <p class="font-semibold text-gray-900 text-lg"><?php echo htmlspecialchars($pay['username']); ?></p>
                    <p class="text-sm text-gray-600 mt-1">User ID: <?php echo htmlspecialchars($pay['user_id']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-4 rounded-xl">
                    <p class="text-xs text-gray-500 mb-2"><i class="fas fa-calendar-alt mr-1"></i>Payment Date</p>
                    <p class="font-semibold text-gray-900 text-lg"><?php echo date('F d, Y', strtotime($pay['payment_date'])); ?></p>
                    <p class="text-sm text-gray-600 mt-1"><?php echo date('h:i A', strtotime($pay['payment_date'])); ?></p>
                  </div>
                </div>

                <!-- Payment Proof -->
                <div class="bg-gradient-to-br from-blue-50 to-purple-50 p-4 rounded-xl mb-4">
                  <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 bg-blue-500 rounded-lg flex items-center justify-center">
                        <i class="fas fa-image text-white"></i>
                      </div>
                      <div>
                        <p class="font-semibold text-gray-900">Payment Proof</p>
                        <p class="text-sm text-gray-600">Click to view full image</p>
                      </div>
                    </div>
                    <a href="<?php echo htmlspecialchars($pay['payment_image']); ?>" target="_blank" class="bg-white hover:bg-gray-50 text-blue-600 px-4 py-2 rounded-xl transition-all flex items-center gap-2 font-medium shadow-sm border border-blue-200">
                      <i class="fas fa-external-link-alt"></i>
                      <span>View Image</span>
                    </a>
                  </div>
                </div>

                <!-- Action Buttons -->
                <?php if (strtolower($pay['status']) !== 'approved' && strtolower($pay['status']) !== 'declined'): ?>
                  <div class="flex gap-3 pt-4 border-t border-gray-200">
                    <button onclick="confirmPaymentAction(<?php echo $pay['id']; ?>, 'approved', '<?php echo htmlspecialchars($pay['username']); ?>')" class="flex-1 bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-semibold shadow-md hover:shadow-lg">
                      <i class="fas fa-check-circle text-lg"></i>
                      <span>Approve Payment</span>
                    </button>
                    <button onclick="confirmPaymentAction(<?php echo $pay['id']; ?>, 'declined', '<?php echo htmlspecialchars($pay['username']); ?>')" class="flex-1 bg-red-500 hover:bg-red-600 text-white px-6 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-semibold shadow-md hover:shadow-lg">
                      <i class="fas fa-times-circle text-lg"></i>
                      <span>Decline Payment</span>
                    </button>
                  </div>
                <?php else: ?>
                  <div class="pt-4 border-t border-gray-200">
                    <div class="bg-gray-100 text-gray-600 px-6 py-3 rounded-xl text-center font-medium">
                      <i class="fas fa-info-circle mr-2"></i>
                      This payment has been <?php echo strtolower($pay['status']); ?>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="gradient-card rounded-2xl p-12 text-center shadow-lg border border-gray-100">
          <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-credit-card text-gray-400 text-3xl"></i>
          </div>
          <h3 class="text-xl font-bold text-gray-900 mb-2">No Payments Found</h3>
          <p class="text-gray-600">There are currently no payment submissions to review.</p>
        </div>
      <?php endif; ?>
    </section>

    <section id="billingSection" class="hidden space-y-6 animate-fade-in">
      <!-- Header -->
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">💰 Billing Management</h1>
          <p class="text-gray-600 mt-1">Manage water and electric bills for all tenants</p>
        </div>
        <div class="bg-gradient-to-br from-emerald-100 to-blue-100 text-emerald-700 px-5 py-3 rounded-2xl font-semibold shadow-md border border-emerald-200">
          <i class="fas fa-users mr-2"></i>
          <?php echo count($billingTenants); ?> Tenants
        </div>
      </div>

      <!-- Alert Messages -->
      <?php if (!empty($billingSuccessMessage)): ?>
        <div class="mb-4 rounded-2xl bg-gradient-to-r from-emerald-50 to-green-50 text-emerald-700 px-6 py-4 border-l-4 border-emerald-500 shadow-md flex items-center gap-3">
          <i class="fas fa-check-circle text-2xl"></i>
          <span class="font-medium"><?php echo $billingSuccessMessage; ?></span>
        </div>
      <?php endif; ?>
      <?php if (!empty($billingErrorMessage)): ?>
        <div class="mb-4 rounded-2xl bg-gradient-to-r from-red-50 to-pink-50 text-red-700 px-6 py-4 border-l-4 border-red-500 shadow-md flex items-center gap-3">
          <i class="fas fa-exclamation-circle text-2xl"></i>
          <span class="font-medium"><?php echo htmlspecialchars($billingErrorMessage); ?></span>
        </div>
      <?php endif; ?>

      <!-- Billing Form Card -->
      <div class="gradient-card rounded-3xl shadow-xl border border-gray-100 overflow-hidden">
        <div class="bg-gradient-to-r from-emerald-500 to-blue-500 px-6 py-4">
          <h2 class="text-white font-bold text-xl flex items-center gap-2">
            <i class="fas fa-file-invoice-dollar"></i>
            Update Utility Bills
          </h2>
        </div>

        <form method="post" class="p-6 space-y-6">
          <input type="hidden" name="save_bills" value="1" />
          
          <!-- Billing Month Selection -->
          <div class="bg-gradient-to-br from-blue-50 to-cyan-50 rounded-2xl p-6 border border-blue-200">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-end">
              <div>
                <label class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
                  <i class="fas fa-calendar-alt text-blue-600"></i>
                  Billing Month
                </label>
                <input type="month" name="billing_month" required 
                  class="w-full px-4 py-3 border-2 border-blue-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all font-medium" 
                  value="<?php echo htmlspecialchars(date('Y-m')); ?>" />
                <p class="text-xs text-gray-600 mt-2 flex items-center gap-1">
                  <i class="fas fa-info-circle"></i>
                  This month applies to all bill updates below
                </p>
              </div>
              <div class="text-right">
                <button type="submit" class="inline-flex items-center gap-2 px-6 py-3 bg-gradient-to-r from-emerald-500 to-blue-500 text-white rounded-xl hover:from-emerald-600 hover:to-blue-600 font-bold shadow-lg hover:shadow-xl transition-all transform hover:scale-105">
                  <i class="fas fa-save"></i> Save All Bills
                </button>
              </div>
            </div>
          </div>

          <!-- Tenants Billing Table -->
          <div class="overflow-hidden rounded-2xl border-2 border-gray-200 shadow-lg">
            <div class="overflow-x-auto">
              <table class="w-full table-modern">
                <thead>
                  <tr>
                    <th class="text-left">
                      <i class="fas fa-user mr-2"></i>Tenant
                    </th>
                    <th class="text-center">
                      <i class="fas fa-tint mr-2"></i>Current Water
                    </th>
                    <th class="text-center">
                      <i class="fas fa-bolt mr-2"></i>Current Electric
                    </th>
                    <th class="text-center">
                      <i class="fas fa-tint mr-2"></i>New Water Bill
                    </th>
                    <th class="text-center">
                      <i class="fas fa-bolt mr-2"></i>New Electric Bill
                    </th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($billingTenants)): ?>
                    <tr>
                      <td colspan="5" class="px-6 py-12 text-center">
                        <div class="flex flex-col items-center gap-3">
                          <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center">
                            <i class="fas fa-users text-gray-400 text-2xl"></i>
                          </div>
                          <p class="text-gray-500 font-medium">No tenants found</p>
                        </div>
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($billingTenants as $t): ?>
                      <tr>
                        <td class="font-semibold text-gray-900">
                          <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-gradient-to-br from-emerald-400 to-blue-500 rounded-xl flex items-center justify-center text-white font-bold">
                              <?php echo strtoupper(substr($t['username'], 0, 2)); ?>
                            </div>
                            <div>
                              <p class="font-bold"><?php echo htmlspecialchars($t['username']); ?></p>
                              <p class="text-xs text-gray-500">ID: <?php echo (int)$t['id']; ?></p>
                            </div>
                          </div>
                        </td>
                        <td class="text-center">
                          <span class="inline-flex items-center gap-1 px-3 py-1 bg-blue-100 text-blue-700 rounded-lg font-semibold">
                            <?php echo is_null($t['current_water']) ? '-' : ('₱' . number_format((float)$t['current_water'], 2)); ?>
                          </span>
                        </td>
                        <td class="text-center">
                          <span class="inline-flex items-center gap-1 px-3 py-1 bg-amber-100 text-amber-700 rounded-lg font-semibold">
                            <?php echo is_null($t['current_electric']) ? '-' : ('₱' . number_format((float)$t['current_electric'], 2)); ?>
                          </span>
                        </td>
                        <td class="text-center">
                          <div class="flex items-center justify-center gap-1">
                            <span class="text-gray-600 font-bold">₱</span>
                            <input type="number" step="0.01" min="0" 
                              name="water_bill[<?php echo (int)$t['id']; ?>]" 
                              placeholder="0.00" 
                              class="w-32 px-3 py-2 border-2 border-blue-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-all text-center font-semibold" />
                          </div>
                        </td>
                        <td class="text-center">
                          <div class="flex items-center justify-center gap-1">
                            <span class="text-gray-600 font-bold">₱</span>
                            <input type="number" step="0.01" min="0" 
                              name="electric_bill[<?php echo (int)$t['id']; ?>]" 
                              placeholder="0.00" 
                              class="w-32 px-3 py-2 border-2 border-amber-300 rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 transition-all text-center font-semibold" />
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Bottom Save Button -->
          <div class="flex justify-end gap-3">
            <button type="submit" class="inline-flex items-center gap-2 px-8 py-4 bg-gradient-to-r from-emerald-500 to-blue-500 text-white rounded-xl hover:from-emerald-600 hover:to-blue-600 font-bold text-lg shadow-lg hover:shadow-xl transition-all transform hover:scale-105">
              <i class="fas fa-paper-plane"></i> Save & Notify Tenants
            </button>
          </div>
        </form>
      </div>
    </section>

    <!-- History Section -->
    <section id="historySection" class="hidden space-y-6 animate-fade-in">
      <!-- Header -->
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">📜 History</h1>
          <p class="text-gray-600 mt-1">View approved/declined applications and payment history</p>
        </div>
      </div>

      <!-- Tabs -->
      <div class="bg-white rounded-2xl shadow-lg border border-gray-100 overflow-hidden">
        <div class="flex border-b border-gray-200 bg-gradient-to-r from-gray-50 to-white">
          <button class="history-tab flex-1 px-6 py-4 font-semibold text-gray-700 hover:bg-blue-50 transition-all border-b-2 border-transparent hover:border-blue-500" data-tab="approved">
            <i class="fas fa-check-circle text-emerald-600 mr-2"></i>Approved Applications
          </button>
          <button class="history-tab flex-1 px-6 py-4 font-semibold text-gray-700 hover:bg-red-50 transition-all border-b-2 border-transparent hover:border-red-500" data-tab="declined">
            <i class="fas fa-times-circle text-red-600 mr-2"></i>Declined Applications
          </button>
          <button class="history-tab flex-1 px-6 py-4 font-semibold text-gray-700 hover:bg-emerald-50 transition-all border-b-2 border-transparent hover:border-emerald-500" data-tab="paid">
            <i class="fas fa-money-bill-wave text-emerald-600 mr-2"></i>Paid Tenants
          </button>
          <button class="history-tab flex-1 px-6 py-4 font-semibold text-gray-700 hover:bg-orange-50 transition-all border-b-2 border-transparent hover:border-orange-500" data-tab="unpaid">
            <i class="fas fa-exclamation-triangle text-orange-600 mr-2"></i>Unpaid Tenants
          </button>
        </div>

        <!-- Approved Applications Tab -->
        <div id="approvedTab" class="history-tab-content p-6">
          <div class="mb-4 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800">
              <i class="fas fa-check-circle text-emerald-600 mr-2"></i>
              Approved Applications (<?php echo count($approvedApplications); ?>)
            </h3>
          </div>
          
          <?php if (empty($approvedApplications)): ?>
            <div class="text-center py-12">
              <div class="w-20 h-20 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                <i class="fas fa-inbox text-gray-400 text-3xl"></i>
              </div>
              <p class="text-gray-500 font-medium">No approved applications yet</p>
            </div>
          <?php else: ?>
            <div class="space-y-4">
              <?php foreach ($approvedApplications as $app): ?>
                <div class="bg-gradient-to-r from-emerald-50 to-green-50 rounded-xl p-5 border-l-4 border-emerald-500 shadow-sm hover:shadow-md transition">
                  <div class="flex items-start justify-between">
                    <div class="flex-1">
                      <div class="flex items-center gap-3 mb-2">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-br from-emerald-600 to-green-500 text-white flex items-center justify-center font-bold text-lg shadow-lg">
                          <?php echo strtoupper(substr($app['tradename'] ?? 'T', 0, 1)); ?>
                        </div>
                        <div>
                          <h4 class="font-bold text-lg text-gray-900"><?php echo htmlspecialchars($app['tradename'] ?? 'N/A'); ?></h4>
                          <p class="text-sm text-gray-600"><?php echo htmlspecialchars($app['company_name'] ?? 'N/A'); ?></p>
                        </div>
                      </div>
                      <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-3">
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-store mr-1"></i>Stall</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($app['stall_number'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-briefcase mr-1"></i>Business Type</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars(ucfirst($app['business_type'] ?? 'N/A')); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                          <p class="font-semibold text-gray-800 text-sm"><?php echo htmlspecialchars($app['email'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-calendar mr-1"></i>Approved Date</p>
                          <p class="font-semibold text-gray-800"><?php echo date('M d, Y', strtotime($app['approved_date'])); ?></p>
                        </div>
                      </div>
                    </div>
                    <div class="ml-4">
                      <span class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-100 text-emerald-700 rounded-full font-semibold text-sm">
                        <i class="fas fa-check-circle"></i> Approved
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Declined Applications Tab -->
        <div id="declinedTab" class="history-tab-content hidden p-6">
          <div class="mb-4 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800">
              <i class="fas fa-times-circle text-red-600 mr-2"></i>
              Declined Applications (<?php echo count($declinedApplications); ?>)
            </h3>
          </div>
          
          <?php if (empty($declinedApplications)): ?>
            <div class="text-center py-12">
              <div class="w-20 h-20 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                <i class="fas fa-inbox text-gray-400 text-3xl"></i>
              </div>
              <p class="text-gray-500 font-medium">No declined applications</p>
            </div>
          <?php else: ?>
            <div class="space-y-4">
              <?php foreach ($declinedApplications as $app): ?>
                <div class="bg-gradient-to-r from-red-50 to-pink-50 rounded-xl p-5 border-l-4 border-red-500 shadow-sm hover:shadow-md transition">
                  <div class="flex items-start justify-between">
                    <div class="flex-1">
                      <div class="flex items-center gap-3 mb-2">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-br from-red-600 to-pink-500 text-white flex items-center justify-center font-bold text-lg shadow-lg">
                          <?php echo strtoupper(substr($app['tradename'] ?? 'T', 0, 1)); ?>
                        </div>
                        <div>
                          <h4 class="font-bold text-lg text-gray-900"><?php echo htmlspecialchars($app['tradename'] ?? 'N/A'); ?></h4>
                          <p class="text-sm text-gray-600"><?php echo htmlspecialchars($app['company_name'] ?? 'N/A'); ?></p>
                        </div>
                      </div>
                      <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mt-3">
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-briefcase mr-1"></i>Business Type</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars(ucfirst($app['business_type'] ?? 'N/A')); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                          <p class="font-semibold text-gray-800 text-sm"><?php echo htmlspecialchars($app['email'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-calendar mr-1"></i>Declined Date</p>
                          <p class="font-semibold text-gray-800"><?php echo date('M d, Y', strtotime($app['declined_date'])); ?></p>
                        </div>
                      </div>
                    </div>
                    <div class="ml-4">
                      <span class="inline-flex items-center gap-2 px-4 py-2 bg-red-100 text-red-700 rounded-full font-semibold text-sm">
                        <i class="fas fa-times-circle"></i> Declined
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Paid Tenants Tab -->
        <div id="paidTab" class="history-tab-content hidden p-6">
          <div class="mb-4 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800">
              <i class="fas fa-money-bill-wave text-emerald-600 mr-2"></i>
              Paid Tenants (<?php echo count($paidHistory); ?>)
            </h3>
          </div>
          
          <?php if (empty($paidHistory)): ?>
            <div class="text-center py-12">
              <div class="w-20 h-20 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                <i class="fas fa-inbox text-gray-400 text-3xl"></i>
              </div>
              <p class="text-gray-500 font-medium">No payment history yet</p>
            </div>
          <?php else: ?>
            <div class="space-y-4">
              <?php foreach ($paidHistory as $payment): ?>
                <div class="bg-gradient-to-r from-emerald-50 to-teal-50 rounded-xl p-5 border-l-4 border-emerald-500 shadow-sm hover:shadow-md transition">
                  <div class="flex items-start justify-between">
                    <div class="flex-1">
                      <div class="flex items-center gap-3 mb-2">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-br from-emerald-600 to-teal-500 text-white flex items-center justify-center font-bold text-lg shadow-lg">
                          <?php echo strtoupper(substr($payment['tradename'] ?? 'T', 0, 1)); ?>
                        </div>
                        <div>
                          <h4 class="font-bold text-lg text-gray-900"><?php echo htmlspecialchars($payment['tradename'] ?? $payment['username'] ?? 'N/A'); ?></h4>
                          <p class="text-sm text-gray-600"><?php echo htmlspecialchars($payment['company_name'] ?? 'N/A'); ?></p>
                        </div>
                      </div>
                      <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-3">
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-store mr-1"></i>Stall</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($payment['stall_number'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                          <p class="font-semibold text-gray-800 text-sm"><?php echo htmlspecialchars($payment['email'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-phone mr-1"></i>Mobile</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($payment['mobile'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-calendar mr-1"></i>Payment Date</p>
                          <p class="font-semibold text-gray-800"><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></p>
                        </div>
                      </div>
                    </div>
                    <div class="ml-4">
                      <span class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-100 text-emerald-700 rounded-full font-semibold text-sm">
                        <i class="fas fa-check-circle"></i> Paid
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <!-- Unpaid Tenants Tab -->
        <div id="unpaidTab" class="history-tab-content hidden p-6">
          <div class="mb-4 flex items-center justify-between">
            <h3 class="text-xl font-bold text-gray-800">
              <i class="fas fa-exclamation-triangle text-orange-600 mr-2"></i>
              Unpaid Tenants (<?php echo count($unpaidHistory); ?>)
            </h3>
          </div>
          
          <?php if (empty($unpaidHistory)): ?>
            <div class="text-center py-12">
              <div class="w-20 h-20 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                <i class="fas fa-inbox text-gray-400 text-3xl"></i>
              </div>
              <p class="text-gray-500 font-medium">All tenants have paid!</p>
            </div>
          <?php else: ?>
            <div class="space-y-4">
              <?php foreach ($unpaidHistory as $tenant): ?>
                <div class="bg-gradient-to-r from-orange-50 to-yellow-50 rounded-xl p-5 border-l-4 border-orange-500 shadow-sm hover:shadow-md transition">
                  <div class="flex items-start justify-between">
                    <div class="flex-1">
                      <div class="flex items-center gap-3 mb-2">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-br from-orange-600 to-yellow-500 text-white flex items-center justify-center font-bold text-lg shadow-lg">
                          <?php echo strtoupper(substr($tenant['tradename'] ?? 'T', 0, 1)); ?>
                        </div>
                        <div>
                          <h4 class="font-bold text-lg text-gray-900"><?php echo htmlspecialchars($tenant['tradename'] ?? 'N/A'); ?></h4>
                          <p class="text-sm text-gray-600"><?php echo htmlspecialchars($tenant['company_name'] ?? 'N/A'); ?></p>
                        </div>
                      </div>
                      <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-3">
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-store mr-1"></i>Stall</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($tenant['stall_number'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-peso-sign mr-1"></i>Monthly Rate</p>
                          <p class="font-semibold text-gray-800">₱<?php echo number_format($tenant['monthly_rate'] ?? 0, 2); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                          <p class="font-semibold text-gray-800 text-sm"><?php echo htmlspecialchars($tenant['email'] ?? 'N/A'); ?></p>
                        </div>
                        <div>
                          <p class="text-xs text-gray-500 mb-1"><i class="fas fa-phone mr-1"></i>Mobile</p>
                          <p class="font-semibold text-gray-800"><?php echo htmlspecialchars($tenant['mobile'] ?? 'N/A'); ?></p>
                        </div>
                      </div>
                    </div>
                    <div class="ml-4">
                      <span class="inline-flex items-center gap-2 px-4 py-2 bg-orange-100 text-orange-700 rounded-full font-semibold text-sm">
                        <i class="fas fa-exclamation-triangle"></i> Unpaid
                      </span>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section id="extendedBIRSection" class="hidden space-y-6 animate-fade-in">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h1 class="font-bold text-3xl text-gray-900">Extended BIR Submissions</h1>
          <p class="text-gray-600 mt-1">Review and manage Extended BIR document submissions</p>
        </div>
        <div class="bg-purple-100 text-purple-700 px-4 py-2 rounded-xl font-semibold">
          <i class="fas fa-file-invoice mr-2"></i>
          <?php echo count($birSubmissions); ?> Submissions
        </div>
      </div>

      <?php if ($birSubmissions): ?>
        <div class="grid grid-cols-1 gap-4">
          <?php foreach ($birSubmissions as $bir): ?>
            <?php 
              $statusColor = $bir['status'] === 'approved' ? 'emerald' : 
                            ($bir['status'] === 'declined' ? 'red' : 'amber');
              $statusIcon = $bir['status'] === 'approved' ? 'check-circle' : 
                           ($bir['status'] === 'declined' ? 'times-circle' : 'clock');
            ?>
            <div class="gradient-card rounded-2xl shadow-lg overflow-hidden hover-lift border border-gray-100">
              <div class="p-6">
                <div class="flex items-start justify-between mb-4">
                  <div class="flex-1">
                    <div class="flex items-center gap-3 mb-2">
                      <div class="w-12 h-12 bg-gradient-to-br from-purple-400 to-pink-500 rounded-xl flex items-center justify-center text-white font-bold text-lg">
                        <?php echo strtoupper(substr($bir['tradename'], 0, 2)); ?>
                      </div>
                      <div>
                        <h3 class="text-xl font-bold text-gray-900"><?php echo htmlspecialchars($bir['tradename']); ?></h3>
                        <p class="text-sm text-gray-500">
                          <i class="fas fa-hashtag mr-1"></i>
                          Renewal ID: <?php echo $bir['renewal_id']; ?>
                          <span class="mx-2">•</span>
                          <i class="fas fa-calendar mr-1"></i>
                          Submitted: <?php echo date('M d, Y', strtotime($bir['submitted_at'])); ?>
                        </p>
                      </div>
                    </div>
                  </div>
                  <span class="px-3 py-1 rounded-full text-sm font-semibold bg-<?php echo $statusColor; ?>-100 text-<?php echo $statusColor; ?>-700">
                    <i class="fas fa-<?php echo $statusIcon; ?> mr-1"></i><?php echo ucfirst($bir['status']); ?>
                  </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-envelope mr-1"></i>Email</p>
                    <p class="font-semibold text-gray-900 text-sm truncate"><?php echo htmlspecialchars($bir['email']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-phone mr-1"></i>Mobile</p>
                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($bir['mobile']); ?></p>
                  </div>
                  <div class="bg-gray-50 p-3 rounded-xl">
                    <p class="text-xs text-gray-500 mb-1"><i class="fas fa-money-bill-wave mr-1"></i>Renewal Amount</p>
                    <p class="font-semibold text-emerald-600">₱<?php echo number_format($bir['total_amount'], 2); ?></p>
                  </div>
                </div>

                <!-- Payment Proof -->
                <?php
                  // Get payment proof from contract_renewals
                  $stmtPayment = $pdo->prepare("SELECT payment_proof FROM contract_renewals WHERE id = ?");
                  $stmtPayment->execute([$bir['renewal_id']]);
                  $paymentProof = $stmtPayment->fetchColumn();
                ?>
                <?php if ($paymentProof): ?>
                  <div class="mb-4 p-4 bg-gradient-to-br from-blue-50 to-cyan-50 border border-blue-200 rounded-xl">
                    <div class="flex items-center justify-between">
                      <div class="flex items-center gap-3">
                        <div class="w-10 h-10 bg-blue-500 rounded-lg flex items-center justify-center">
                          <i class="fas fa-receipt text-white"></i>
                        </div>
                        <div>
                          <p class="font-semibold text-gray-900">Payment Proof</p>
                          <p class="text-sm text-gray-600">Click to view payment receipt</p>
                        </div>
                      </div>
                      <a href="<?php echo htmlspecialchars($paymentProof); ?>" target="_blank" class="bg-white hover:bg-gray-50 text-blue-600 px-4 py-2 rounded-xl transition-all flex items-center gap-2 font-medium shadow-sm border border-blue-200">
                        <i class="fas fa-external-link-alt"></i>
                        <span>View Payment</span>
                      </a>
                    </div>
                  </div>
                <?php endif; ?>

                <!-- BIR Document -->
                <div class="mb-4 p-4 bg-gradient-to-br from-purple-50 to-pink-50 border border-purple-200 rounded-xl">
                  <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                      <div class="w-10 h-10 bg-purple-500 rounded-lg flex items-center justify-center">
                        <i class="fas fa-file-pdf text-white"></i>
                      </div>
                      <div>
                        <p class="font-semibold text-gray-900">Extended BIR Document</p>
                        <p class="text-sm text-gray-600">Click to view document</p>
                      </div>
                    </div>
                    <a href="<?php echo htmlspecialchars($bir['bir_document']); ?>" target="_blank" class="bg-white hover:bg-gray-50 text-purple-600 px-4 py-2 rounded-xl transition-all flex items-center gap-2 font-medium shadow-sm border border-purple-200">
                      <i class="fas fa-external-link-alt"></i>
                      <span>View Document</span>
                    </a>
                  </div>
                </div>

                <?php if ($bir['admin_notes']): ?>
                  <div class="mb-4 p-3 bg-blue-50 border border-blue-200 rounded-xl">
                    <p class="text-sm text-blue-700">
                      <i class="fas fa-sticky-note mr-2"></i>
                      <strong>Admin Notes:</strong> <?php echo htmlspecialchars($bir['admin_notes']); ?>
                    </p>
                  </div>
                <?php endif; ?>

                <?php if ($bir['status'] === 'pending'): ?>
                  <div class="flex gap-3 pt-4 border-t border-gray-200">
                    <a href="bir_approval.php?id=<?php echo $bir['id']; ?>&action=approve" class="flex-1 bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-semibold shadow-md">
                      <i class="fas fa-check-circle text-lg"></i>
                      <span>Approve</span>
                    </a>
                    <a href="bir_approval.php?id=<?php echo $bir['id']; ?>&action=decline" class="flex-1 bg-red-500 hover:bg-red-600 text-white px-6 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-semibold shadow-md">
                      <i class="fas fa-times-circle text-lg"></i>
                      <span>Decline</span>
                    </a>
                  </div>
                <?php else: ?>
                  <div class="pt-4 border-t border-gray-200">
                    <div class="bg-gray-100 text-gray-600 px-6 py-3 rounded-xl text-center font-medium">
                      <i class="fas fa-info-circle mr-2"></i>
                      This submission has been <?php echo $bir['status']; ?>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="gradient-card rounded-3xl shadow-lg p-12 text-center">
          <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
            <i class="fas fa-file-invoice text-5xl text-gray-400"></i>
          </div>
          <h2 class="text-2xl font-bold text-gray-900 mb-2">No BIR Submissions</h2>
          <p class="text-gray-600">Extended BIR document submissions will appear here for review.</p>
        </div>
      <?php endif; ?>
    </section>

  </main>
  </div>

  <!-- Edit Contract Modal -->
  <div id="editContractModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-2xl w-full p-8 animate-fade-in">
      <div class="flex items-center justify-between mb-6">
        <div>
          <h2 class="text-3xl font-bold text-gray-900" style="font-family: 'Poppins', sans-serif;">
            <i class="fas fa-file-contract text-purple-600 mr-3"></i>Edit Contract
          </h2>
          <p class="text-gray-600 mt-1" id="modalTenantName"></p>
        </div>
        <button onclick="closeEditContractModal()" class="text-gray-400 hover:text-gray-600 transition-colors">
          <i class="fas fa-times text-2xl"></i>
        </button>
      </div>

      <form id="editContractForm" method="post" action="update_contract.php" class="space-y-5">
        <input type="hidden" name="tenant_id" id="modalTenantId">
        
        <div>
          <label for="lease_start_date" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
            <i class="fas fa-calendar-check text-emerald-600"></i>
            Contract Start Date
          </label>
          <input
            type="date"
            id="lease_start_date"
            name="lease_start_date"
            required
            class="w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
          />
        </div>

        <div>
          <label for="lease_expiration_date" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
            <i class="fas fa-calendar-times text-red-600"></i>
            Contract End Date
          </label>
          <input
            type="date"
            id="lease_expiration_date"
            name="lease_expiration_date"
            required
            class="w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
          />
        </div>

        <div class="bg-blue-50 border-2 border-blue-200 rounded-xl p-4">
          <div class="flex items-start gap-3">
            <i class="fas fa-info-circle text-blue-600 text-xl mt-0.5"></i>
            <div class="text-sm text-blue-700">
              <p class="font-bold mb-1">Quick Actions:</p>
              <div class="flex gap-2 mt-2">
                <button type="button" onclick="extendContract(6)" class="px-3 py-1 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-colors text-xs font-medium">
                  +6 Months
                </button>
                <button type="button" onclick="extendContract(12)" class="px-3 py-1 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-colors text-xs font-medium">
                  +1 Year
                </button>
                <button type="button" onclick="extendContract(24)" class="px-3 py-1 bg-blue-500 text-white rounded-lg hover:bg-blue-600 transition-colors text-xs font-medium">
                  +2 Years
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="flex gap-3 pt-4">
          <button
            type="button"
            onclick="closeEditContractModal()"
            class="flex-1 px-6 py-4 bg-gray-200 text-gray-700 rounded-xl hover:bg-gray-300 transition-colors font-bold"
          >
            Cancel
          </button>
          <button
            type="submit"
            class="flex-1 px-6 py-4 bg-gradient-to-r from-purple-500 to-purple-600 text-white rounded-xl hover:from-purple-600 hover:to-purple-700 transition-all font-bold shadow-lg"
          >
            <i class="fas fa-save mr-2"></i>Save Changes
          </button>
        </div>
      </form>
    </div>
  </div>

  <script>
    const viewDashboardLink = document.getElementById('viewDashboardLink');
    const viewTenantsLink = document.getElementById('viewTenantsLink');
    const viewApplicationsLink = document.getElementById('viewApplicationsLink');
    const viewRenewalLink = document.getElementById('viewRenewalLink');
    const viewPaymentsLink = document.getElementById('viewPaymentsLink');
    const viewBillingLink = document.getElementById('viewBillingLink');
    const viewExtendedBIRLink = document.getElementById('viewExtendedBIRLink');

    const dashboardSection = document.getElementById('dashboardSection');
    const tenantsSection = document.getElementById('tenantsSection');
    const applicationsSection = document.getElementById('applicationsSection');
    const renewalSection = document.getElementById('renewalSection');
    const paymentsSection = document.getElementById('paymentsSection');
    const billingSection = document.getElementById('billingSection');
    const extendedBIRSection = document.getElementById('extendedBIRSection');
    const sectionTitle = document.getElementById('sectionTitle');

    function hideAllSections() {
      dashboardSection.classList.add('hidden');
      tenantsSection.classList.add('hidden');
      applicationsSection.classList.add('hidden');
      renewalSection.classList.add('hidden');
      paymentsSection.classList.add('hidden');
      billingSection.classList.add('hidden');
      extendedBIRSection.classList.add('hidden');
    }

    viewDashboardLink.addEventListener('click', () => {
      hideAllSections();
      dashboardSection.classList.remove('hidden');
      sectionTitle.textContent = 'Dashboard';
    });

    viewTenantsLink.addEventListener('click', () => {
      hideAllSections();
      tenantsSection.classList.remove('hidden');
      sectionTitle.textContent = 'All Tenants';
    });

    viewApplicationsLink.addEventListener('click', () => {
      hideAllSections();
      applicationsSection.classList.remove('hidden');
      sectionTitle.textContent = 'Application Submissions';
    });

    viewRenewalLink.addEventListener('click', () => {
      hideAllSections();
      renewalSection.classList.remove('hidden');
      sectionTitle.textContent = 'Renewal Requests';
    });

    viewPaymentsLink.addEventListener('click', () => {
      hideAllSections();
      paymentsSection.classList.remove('hidden');
      sectionTitle.textContent = 'Payments';
    });

    viewBillingLink.addEventListener('click', () => {
      hideAllSections();
      billingSection.classList.remove('hidden');
      sectionTitle.textContent = 'Billing';
    });

    const viewHistoryLink = document.getElementById('viewHistoryLink');
    const historySection = document.getElementById('historySection');
    
    viewHistoryLink.addEventListener('click', () => {
      hideAllSections();
      historySection.classList.remove('hidden');
      sectionTitle.textContent = 'History';
    });

    // History tab switching
    const historyTabs = document.querySelectorAll('.history-tab');
    const historyTabContents = document.querySelectorAll('.history-tab-content');
    
    historyTabs.forEach(tab => {
      tab.addEventListener('click', () => {
        const tabName = tab.getAttribute('data-tab');
        
        // Remove active state from all tabs
        historyTabs.forEach(t => {
          t.classList.remove('border-b-2', 'border-blue-500', 'bg-blue-50');
          t.classList.add('border-transparent');
        });
        
        // Add active state to clicked tab
        tab.classList.remove('border-transparent');
        tab.classList.add('border-b-2');
        
        if (tabName === 'approved') {
          tab.classList.add('border-emerald-500', 'bg-emerald-50');
        } else if (tabName === 'declined') {
          tab.classList.add('border-red-500', 'bg-red-50');
        } else if (tabName === 'paid') {
          tab.classList.add('border-emerald-500', 'bg-emerald-50');
        } else if (tabName === 'unpaid') {
          tab.classList.add('border-orange-500', 'bg-orange-50');
        }
        
        // Hide all tab contents
        historyTabContents.forEach(content => {
          content.classList.add('hidden');
        });
        
        // Show selected tab content
        document.getElementById(tabName + 'Tab').classList.remove('hidden');
      });
    });
    
    // Set default active tab (approved)
    if (historyTabs.length > 0) {
      historyTabs[0].click();
    }

    viewExtendedBIRLink.addEventListener('click', () => {
      hideAllSections();
      extendedBIRSection.classList.remove('hidden');
      sectionTitle.textContent = 'Extended BIR Submissions';
    });

    // Add click event listener for total tenants box
    const totalTenantsBox = document.getElementById('totalTenantsBox');
    totalTenantsBox.addEventListener('click', () => {
      hideAllSections();
      applicationsSection.classList.remove('hidden');
      sectionTitle.textContent = 'Tenant Representatives';
    });

    // Load Chart.js library
    const script = document.createElement('script');
    script.src = 'https://cdn.jsdelivr.net/npm/chart.js';
    script.onload = () => {
      // Pie: Tenants Breakdown (extra compact)
      const doughnutCtx = document.getElementById('tenantsDoughnut').getContext('2d');
      new Chart(doughnutCtx, {
        type: 'pie',
        data: {
          labels: ['Paid', 'Unpaid'],
          datasets: [{
            data: [<?php echo (int)$paidTenants; ?>, <?php echo (int)$unpaidTenants; ?>],
            backgroundColor: ['#10b981', '#ef4444'],
            borderWidth: 0,
            hoverOffset: 4
          }]
        },
        options: {
          responsive: true,
          layout: { padding: 2 },
          plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#111827', titleColor: '#f9fafb', bodyColor: '#e5e7eb', padding: 6 }
          }
        }
      });

      // Line: Payments last 6 months (extra compact)
      const paymentsBarCtx = document.getElementById('paymentsBar').getContext('2d');
      new Chart(paymentsBarCtx, {
        type: 'line',
        data: {
          labels: <?php echo json_encode($monthsLabels); ?>,
          datasets: [
            {
              label: 'Approved',
              data: <?php echo json_encode($paymentsApprovedSeries); ?>,
              borderColor: '#10b981',
              backgroundColor: 'transparent',
              tension: 0.35,
              borderWidth: 2,
              pointRadius: 0,
              pointHoverRadius: 2,
              fill: false
            },
            {
              label: 'Other',
              data: <?php echo json_encode($paymentsOtherSeries); ?>,
              borderColor: '#f59e0b',
              backgroundColor: 'transparent',
              tension: 0.35,
              borderWidth: 2,
              pointRadius: 0,
              pointHoverRadius: 2,
              fill: false
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          scales: {
            x: { grid: { display: false }, ticks: { color: '#6b7280' } },
            y: { beginAtZero: true, grid: { color: '#e5e7eb', borderDash: [3,3] }, ticks: { stepSize: 1, color: '#6b7280' } }
          },
          plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#111827', titleColor: '#f9fafb', bodyColor: '#e5e7eb', padding: 6 }
          }
        }
      });

          };
    document.head.appendChild(script);
  </script>
  <script>
    // Toggle tenant details
    function toggleTenantDetails(index) {
      const detailsDiv = document.getElementById('tenant-details-' + index);
      const chevron = document.getElementById('chevron-' + index);
      
      if (detailsDiv.classList.contains('hidden')) {
        detailsDiv.classList.remove('hidden');
        chevron.classList.remove('fa-chevron-down');
        chevron.classList.add('fa-chevron-up');
      } else {
        detailsDiv.classList.add('hidden');
        chevron.classList.remove('fa-chevron-up');
        chevron.classList.add('fa-chevron-down');
      }
    }

    // Set current date
    document.getElementById('currentDate').textContent = new Date().toLocaleDateString('en-US', {
      weekday: 'short',
      year: 'numeric',
      month: 'short',
      day: 'numeric'
    });

    // Quick action buttons
    document.getElementById('quickApplications').addEventListener('click', () => {
      hideAllSections();
      applicationsSection.classList.remove('hidden');
      sectionTitle.textContent = 'Application Submissions';
    });

    document.getElementById('quickPayments').addEventListener('click', () => {
      hideAllSections();
      paymentsSection.classList.remove('hidden');
      sectionTitle.textContent = 'Payments';
    });

    document.getElementById('quickMaintenance').addEventListener('click', () => {
      hideAllSections();
      maintenanceSection.classList.remove('hidden');
      sectionTitle.textContent = 'Maintenance Requests';
    });

    document.getElementById('quickBilling').addEventListener('click', () => {
      hideAllSections();
      billingSection.classList.remove('hidden');
      sectionTitle.textContent = 'Billing';
    });

    // Toggle admin settings menu
    const adminSettingsToggle = document.getElementById('adminSettingsToggle');
    const adminSettingsMenu = document.getElementById('adminSettingsMenu');

    adminSettingsToggle.addEventListener('click', () => {
      adminSettingsMenu.classList.toggle('hidden');
    });

    // Close menu when clicking outside
    document.addEventListener('click', (event) => {
      if (!adminSettingsToggle.contains(event.target) && !adminSettingsMenu.contains(event.target)) {
        adminSettingsMenu.classList.add('hidden');
      }
    });

    // Edit Contract Modal Functions
    function openEditContractModal(tenantId, tenantName, startDate, endDate) {
      document.getElementById('editContractModal').classList.remove('hidden');
      document.getElementById('modalTenantId').value = tenantId;
      document.getElementById('modalTenantName').textContent = 'Tenant: ' + tenantName;
      document.getElementById('lease_start_date').value = startDate;
      document.getElementById('lease_expiration_date').value = endDate;
    }

    function closeEditContractModal() {
      document.getElementById('editContractModal').classList.add('hidden');
    }

    function extendContract(months) {
      const endDateInput = document.getElementById('lease_expiration_date');
      const currentEndDate = endDateInput.value ? new Date(endDateInput.value) : new Date();
      
      // Add months to the date
      currentEndDate.setMonth(currentEndDate.getMonth() + months);
      
      // Format date as YYYY-MM-DD
      const year = currentEndDate.getFullYear();
      const month = String(currentEndDate.getMonth() + 1).padStart(2, '0');
      const day = String(currentEndDate.getDate()).padStart(2, '0');
      
      endDateInput.value = `${year}-${month}-${day}`;
    }

    // Close modal on ESC key
    document.addEventListener('keydown', function(event) {
      if (event.key === 'Escape') {
        closeEditContractModal();
      }
    });

    // Payment Action Confirmation Modal Functions
    function confirmPaymentAction(paymentId, status, username) {
      const modal = document.getElementById('paymentConfirmModal');
      const modalTitle = document.getElementById('confirmModalTitle');
      const modalMessage = document.getElementById('confirmModalMessage');
      const confirmBtn = document.getElementById('confirmPaymentBtn');
      
      if (status === 'approved') {
        modalTitle.innerHTML = '<i class="fas fa-check-circle text-emerald-500 mr-2"></i>Approve Payment?';
        modalMessage.textContent = `Are you sure you want to approve the payment from ${username}?`;
        confirmBtn.className = 'px-6 py-3 bg-emerald-500 hover:bg-emerald-600 text-white rounded-xl font-semibold transition-all';
        confirmBtn.innerHTML = '<i class="fas fa-check mr-2"></i>Yes, Approve';
      } else {
        modalTitle.innerHTML = '<i class="fas fa-times-circle text-red-500 mr-2"></i>Decline Payment?';
        modalMessage.textContent = `Are you sure you want to decline the payment from ${username}?`;
        confirmBtn.className = 'px-6 py-3 bg-red-500 hover:bg-red-600 text-white rounded-xl font-semibold transition-all';
        confirmBtn.innerHTML = '<i class="fas fa-times mr-2"></i>Yes, Decline';
      }
      
      confirmBtn.onclick = function() {
        window.location.href = `payment_approval.php?id=${paymentId}&status=${status}`;
      };
      
      modal.classList.remove('hidden');
    }

    function closePaymentConfirmModal() {
      document.getElementById('paymentConfirmModal').classList.add('hidden');
    }

    // Check for success/error messages in session and show toast
    window.addEventListener('DOMContentLoaded', function() {
      <?php if (isset($_SESSION['payment_success'])): ?>
        showToast('success', '<?php echo addslashes($_SESSION['payment_success']); unset($_SESSION['payment_success']); ?>');
      <?php endif; ?>
      
      <?php if (isset($_SESSION['payment_error'])): ?>
        showToast('error', '<?php echo addslashes($_SESSION['payment_error']); unset($_SESSION['payment_error']); ?>');
      <?php endif; ?>
    });

    function showToast(type, message) {
      const toast = document.createElement('div');
      toast.className = 'toast-notification';
      
      if (type === 'success') {
        toast.innerHTML = `
          <div class="toast-content toast-success">
            <div class="toast-icon">
              <div class="xentro-logo">
                <i class="fas fa-store"></i>
              </div>
            </div>
            <div class="toast-body">
              <div class="toast-header">
                <span class="toast-title">XentroMall</span>
                <span class="toast-badge">Success</span>
              </div>
              <p class="toast-message">${message}</p>
            </div>
            <button onclick="this.parentElement.parentElement.remove()" class="toast-close">
              <i class="fas fa-times"></i>
            </button>
          </div>
        `;
      } else {
        toast.innerHTML = `
          <div class="toast-content toast-error">
            <div class="toast-icon">
              <div class="xentro-logo error">
                <i class="fas fa-store"></i>
              </div>
            </div>
            <div class="toast-body">
              <div class="toast-header">
                <span class="toast-title">XentroMall</span>
                <span class="toast-badge error">Error</span>
              </div>
              <p class="toast-message">${message}</p>
            </div>
            <button onclick="this.parentElement.parentElement.remove()" class="toast-close">
              <i class="fas fa-times"></i>
            </button>
          </div>
        `;
      }
      
      document.body.appendChild(toast);
      
      // Trigger slide-in animation
      setTimeout(() => {
        toast.classList.add('show');
      }, 100);
      
      // Auto dismiss after 5 seconds with fade-out
      setTimeout(() => {
        toast.classList.add('fade-out');
        setTimeout(() => {
          toast.remove();
        }, 500);
      }, 5000);
    }
  </script>

  <!-- Payment Confirmation Modal -->
  <div id="paymentConfirmModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full mx-4 transform transition-all">
      <div class="p-8">
        <h2 id="confirmModalTitle" class="text-2xl font-bold text-gray-900 mb-4"></h2>
        <p id="confirmModalMessage" class="text-gray-600 mb-6"></p>
        
        <div class="flex gap-3">
          <button onclick="closePaymentConfirmModal()" class="flex-1 px-6 py-3 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl font-semibold transition-all">
            <i class="fas fa-times mr-2"></i>Cancel
          </button>
          <button id="confirmPaymentBtn" class="flex-1"></button>
        </div>
      </div>
    </div>
  </div>

  <!-- Toast Container will be added dynamically -->

  <style>
    /* Toast Notification Styles */
    .toast-notification {
      position: fixed;
      top: 20px;
      right: -400px;
      z-index: 9999;
      transition: right 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55);
    }
    
    .toast-notification.show {
      right: 20px;
    }
    
    .toast-notification.fade-out {
      opacity: 0;
      transform: translateX(100px);
      transition: all 0.5s ease-out;
    }
    
    .toast-content {
      display: flex;
      align-items: center;
      gap: 15px;
      background: white;
      padding: 20px;
      border-radius: 16px;
      box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
      min-width: 350px;
      max-width: 450px;
      border-left: 5px solid;
    }
    
    .toast-content.toast-success {
      border-left-color: #10b981;
    }
    
    .toast-content.toast-error {
      border-left-color: #ef4444;
    }
    
    .toast-icon {
      flex-shrink: 0;
    }
    
    .xentro-logo {
      width: 50px;
      height: 50px;
      background: linear-gradient(135deg, #10b981, #059669);
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 24px;
      color: white;
      box-shadow: 0 4px 15px rgba(16, 185, 129, 0.3);
      animation: pulse-logo 2s infinite;
    }
    
    .xentro-logo.error {
      background: linear-gradient(135deg, #ef4444, #dc2626);
      box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
    }
    
    @keyframes pulse-logo {
      0%, 100% {
        transform: scale(1);
      }
      50% {
        transform: scale(1.05);
      }
    }
    
    .toast-body {
      flex: 1;
    }
    
    .toast-header {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 8px;
    }
    
    .toast-title {
      font-weight: 700;
      font-size: 16px;
      color: #1f2937;
      letter-spacing: -0.5px;
    }
    
    .toast-badge {
      background: linear-gradient(135deg, #10b981, #059669);
      color: white;
      padding: 3px 10px;
      border-radius: 20px;
      font-size: 11px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }
    
    .toast-badge.error {
      background: linear-gradient(135deg, #ef4444, #dc2626);
    }
    
    .toast-message {
      color: #6b7280;
      font-size: 14px;
      line-height: 1.5;
      margin: 0;
    }
    
    .toast-close {
      flex-shrink: 0;
      width: 30px;
      height: 30px;
      border-radius: 8px;
      background: #f3f4f6;
      border: none;
      color: #6b7280;
      cursor: pointer;
      transition: all 0.2s;
      display: flex;
      align-items: center;
      justify-content: center;
    }
    
    .toast-close:hover {
      background: #e5e7eb;
      color: #1f2937;
      transform: scale(1.1);
    }
    
    /* Progress bar animation */
    .toast-content::after {
      content: '';
      position: absolute;
      bottom: 0;
      left: 0;
      height: 3px;
      background: linear-gradient(90deg, #10b981, #059669);
      animation: progress 5s linear;
      border-radius: 0 0 0 16px;
    }
    
    .toast-content.toast-error::after {
      background: linear-gradient(90deg, #ef4444, #dc2626);
    }
    
    @keyframes progress {
      from {
        width: 100%;
      }
      to {
        width: 0%;
      }
    }
  </style>
 </body>
</html>