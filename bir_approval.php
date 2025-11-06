<?php
session_start();
require 'config.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$id = $_GET['id'] ?? null;
$action = $_GET['action'] ?? null;

if (!$id || !$action || !in_array($action, ['approve', 'decline'])) {
    $_SESSION['error'] = "Invalid request.";
    header('Location: admin_dashboard.php');
    exit;
}

try {
    // Get BIR submission details with tenant email from tenant_details
    $stmt = $pdo->prepare("SELECT eb.*, td.tradename, td.email, td.mobile
                           FROM extended_bir_submissions eb
                           INNER JOIN tenant_details td ON td.user_id = eb.user_id
                           WHERE eb.id = ?");
    $stmt->execute([$id]);
    $birSubmission = $stmt->fetch();
    
    if (!$birSubmission) {
        $_SESSION['error'] = "BIR submission not found.";
        header('Location: admin_dashboard.php');
        exit;
    }
    
    $tenantEmail = $birSubmission['email'];
    $tenantName = $birSubmission['tradename'];
    
    // Update status
    $newStatus = $action === 'approve' ? 'approved' : 'declined';
    $stmtUpdate = $pdo->prepare("UPDATE extended_bir_submissions 
                                 SET status = ?, processed_at = NOW() 
                                 WHERE id = ?");
    $stmtUpdate->execute([$newStatus, $id]);
    
    // Create notification for tenant
    $message = $action === 'approve' 
        ? "Your Extended BIR documents have been approved by the admin."
        : "Your Extended BIR documents have been declined. Please contact admin for more information.";
    
    $stmtNotif = $pdo->prepare("INSERT INTO notifications (user_id, message, is_read) VALUES (?, ?, 0)");
    $stmtNotif->execute([$birSubmission['user_id'], $message]);
    
    // Send email notification
    $emailSubject = $action === 'approve' 
        ? "Extended BIR Documents Approved - XentroMall"
        : "Extended BIR Documents Declined - XentroMall";
    
    $emailBody = $action === 'approve'
        ? "<h2>Extended BIR Documents Approved</h2>
           <p>Dear {$tenantName},</p>
           <p>Your Extended BIR documents have been <strong>approved</strong>.</p>
           <p>Your contract renewal process is now complete.</p>
           <br>
           <p>Best regards,<br>XentroMall Management</p>"
        : "<h2>Extended BIR Documents Declined</h2>
           <p>Dear {$tenantName},</p>
           <p>Your Extended BIR documents have been <strong>declined</strong>.</p>
           <p>Please contact the admin office for more information.</p>
           <br>
           <p>Best regards,<br>XentroMall Management</p>";
    
    // Send email (using mail function - configure your mail server)
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: XentroMall <noreply@xentromall.com>" . "\r\n";
    
    @mail($tenantEmail, $emailSubject, $emailBody, $headers);
    
    $successMessage = $action === 'approve' 
        ? "Extended BIR documents approved successfully!"
        : "Extended BIR documents declined.";
    
    $_SESSION['success'] = $successMessage;
    header('Location: admin_dashboard.php');
    exit;
    
} catch (Exception $e) {
    $_SESSION['error'] = "Error processing request: " . $e->getMessage();
    header('Location: admin_dashboard.php');
    exit;
}
?>
