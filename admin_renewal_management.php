<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Handle renewal approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $renewalId = $_POST['renewal_id'] ?? '';
    $action = $_POST['action'] ?? '';
    $permitValidFrom = $_POST['permit_valid_from'] ?? '';
    $permitValidTo = $_POST['permit_valid_to'] ?? '';
    $timeFrom = $_POST['time_from'] ?? '';
    $timeTo = $_POST['time_to'] ?? '';
    
    if ($renewalId && in_array($action, ['approve', 'reject'])) {
        try {
            $pdo->beginTransaction();
            
            if ($action === 'approve') {
                // Update renewal request status
                $stmt = $pdo->prepare("UPDATE renewal_requests SET status = 'approved', permit_valid_from = ?, permit_valid_to = ?, time_from = ?, time_to = ?, processed_at = NOW() WHERE id = ?");
                $stmt->execute([$permitValidFrom, $permitValidTo, $timeFrom, $timeTo, $renewalId]);
                
                // Update tenant lease dates if provided
                if ($permitValidFrom && $permitValidTo) {
                    $renewalStmt = $pdo->prepare("SELECT tenant_id FROM renewal_requests WHERE id = ?");
                    $renewalStmt->execute([$renewalId]);
                    $renewal = $renewalStmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($renewal) {
                        $leaseStmt = $pdo->prepare("INSERT INTO tenant_lease_dates (tenant_id, lease_start_date, lease_expiration_date) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE lease_start_date = VALUES(lease_start_date), lease_expiration_date = VALUES(lease_expiration_date)");
                        $leaseStmt->execute([$renewal['tenant_id'], $permitValidFrom, $permitValidTo]);
                    }
                }
                
                $_SESSION['success_message'] = "Renewal request approved successfully.";
            } else {
                // Reject renewal
                $stmt = $pdo->prepare("UPDATE renewal_requests SET status = 'rejected', processed_at = NOW() WHERE id = ?");
                $stmt->execute([$renewalId]);
                $_SESSION['success_message'] = "Renewal request rejected.";
            }
            
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            $_SESSION['error_message'] = "Database error: " . $e->getMessage();
        }
    }
    
    header("Location: admin_renewal_management.php");
    exit;
}

// Fetch renewal requests with tenant details and Extended BIR
try {
    $stmt = $pdo->prepare("
        SELECT 
            rr.id,
            rr.tenant_id,
            rr.renewal_date,
            rr.submitted_at,
            rr.status,
            rr.permit_valid_from,
            rr.permit_valid_to,
            rr.time_from,
            rr.time_to,
            rr.processed_at,
            u.username,
            u.email,
            td.tradename,
            td.company_name,
            td.business_address,
            td.contact_person,
            td.mobile,
            s.stall_number,
            s.monthly_rate,
            s.floor_area,
            tld.lease_start_date,
            tld.lease_expiration_date,
            app_sub.extended_bir_registration,
            MIN(p.payment_date) as first_payment_date,
            MAX(p.payment_date) as last_payment_date
        FROM renewal_requests rr
        JOIN users u ON rr.tenant_id = u.id
        LEFT JOIN tenant_details td ON rr.tenant_id = td.user_id
        LEFT JOIN stalls s ON td.stall_id = s.id
        LEFT JOIN tenant_lease_dates tld ON rr.tenant_id = tld.tenant_id
        LEFT JOIN application_submissions app_sub ON rr.tenant_id = app_sub.user_id
        LEFT JOIN payments p ON rr.tenant_id = p.user_id AND p.status = 'approved'
        GROUP BY rr.id
        ORDER BY rr.submitted_at DESC
    ");
    $stmt->execute();
    $renewalRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $renewalRequests = [];
    $error_message = "Error fetching renewal requests: " . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <title>Renewal Management - Admin Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .scrollbar-thin::-webkit-scrollbar { width: 6px; }
        .scrollbar-thin::-webkit-scrollbar-thumb { background-color: #10b981; border-radius: 8px; }
    </style>
</head>
<body class="bg-gray-50 text-gray-900">
    <div class="min-h-screen">
        <!-- Header -->
        <header class="bg-gradient-to-r from-emerald-600 to-emerald-500 text-white shadow-lg">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-16">
                    <div class="flex items-center gap-4">
                        <a href="admin_dashboard.php" class="flex items-center gap-2 text-white hover:text-emerald-100 transition-colors">
                            <i class="fas fa-arrow-left"></i>
                            <span>Back to Dashboard</span>
                        </a>
                        <div class="h-6 w-px bg-emerald-400"></div>
                        <h1 class="text-xl font-semibold">Renewal Management</h1>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="text-emerald-100">Admin Panel</span>
                        <div class="w-8 h-8 bg-emerald-700 rounded-full flex items-center justify-center">
                            <i class="fas fa-user text-sm"></i>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <!-- Success/Error Messages -->
            <?php if (isset($_SESSION['success_message'])): ?>
                <div class="mb-6 rounded-lg bg-emerald-50 text-emerald-700 px-4 py-3 border border-emerald-200">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-check-circle"></i>
                        <span><?php echo htmlspecialchars($_SESSION['success_message']); ?></span>
                    </div>
                </div>
                <?php unset($_SESSION['success_message']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['error_message'])): ?>
                <div class="mb-6 rounded-lg bg-red-50 text-red-700 px-4 py-3 border border-red-200">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?php echo htmlspecialchars($_SESSION['error_message']); ?></span>
                    </div>
                </div>
                <?php unset($_SESSION['error_message']); ?>
            <?php endif; ?>

            <!-- Statistics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="bg-white rounded-xl shadow border border-gray-100 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Total Requests</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo count($renewalRequests); ?></p>
                        </div>
                        <div class="w-12 h-12 bg-blue-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-sync-alt text-blue-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow border border-gray-100 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Pending</p>
                            <p class="text-2xl font-bold text-yellow-600">
                                <?php echo count(array_filter($renewalRequests, fn($r) => empty($r['status']) || $r['status'] === 'pending')); ?>
                            </p>
                        </div>
                        <div class="w-12 h-12 bg-yellow-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-clock text-yellow-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow border border-gray-100 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Approved</p>
                            <p class="text-2xl font-bold text-emerald-600">
                                <?php echo count(array_filter($renewalRequests, fn($r) => $r['status'] === 'approved')); ?>
                            </p>
                        </div>
                        <div class="w-12 h-12 bg-emerald-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-check-circle text-emerald-600 text-xl"></i>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl shadow border border-gray-100 p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm text-gray-500">Rejected</p>
                            <p class="text-2xl font-bold text-red-600">
                                <?php echo count(array_filter($renewalRequests, fn($r) => $r['status'] === 'rejected')); ?>
                            </p>
                        </div>
                        <div class="w-12 h-12 bg-red-100 rounded-lg flex items-center justify-center">
                            <i class="fas fa-times-circle text-red-600 text-xl"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Renewal Requests Table -->
            <div class="bg-white rounded-xl shadow border border-gray-100 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-900">Renewal Requests</h2>
                    <p class="text-sm text-gray-500 mt-1">Manage tenant renewal requests and Extended BIR submissions</p>
                </div>

                <div class="overflow-x-auto">
                    <?php if (empty($renewalRequests)): ?>
                        <div class="p-8 text-center">
                            <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                <i class="fas fa-sync-alt text-gray-400 text-2xl"></i>
                            </div>
                            <h3 class="text-lg font-medium text-gray-900 mb-2">No Renewal Requests</h3>
                            <p class="text-gray-500">There are no renewal requests to display at this time.</p>
                        </div>
                    <?php else: ?>
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tenant Info</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stall Details</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Current Lease</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Renewal Request</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Extended BIR</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($renewalRequests as $request): ?>
                                    <tr class="hover:bg-gray-50">
                                        <!-- Tenant Info -->
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="flex items-center">
                                                <div class="w-10 h-10 bg-emerald-100 rounded-full flex items-center justify-center">
                                                    <i class="fas fa-user text-emerald-600"></i>
                                                </div>
                                                <div class="ml-4">
                                                    <div class="text-sm font-medium text-gray-900">
                                                        <?php echo htmlspecialchars($request['username']); ?>
                                                    </div>
                                                    <div class="text-sm text-gray-500">
                                                        <?php echo htmlspecialchars($request['email']); ?>
                                                    </div>
                                                    <?php if ($request['contact_person']): ?>
                                                        <div class="text-xs text-gray-400">
                                                            <?php echo htmlspecialchars($request['contact_person']); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>

                                        <!-- Stall Details -->
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm text-gray-900">
                                                <div class="font-medium">
                                                    <?php echo $request['stall_number'] ? htmlspecialchars($request['stall_number']) : 'Not Assigned'; ?>
                                                </div>
                                                <?php if ($request['floor_area']): ?>
                                                    <div class="text-gray-500"><?php echo htmlspecialchars($request['floor_area']); ?></div>
                                                <?php endif; ?>
                                                <?php if ($request['monthly_rate']): ?>
                                                    <div class="text-emerald-600 font-medium">₱<?php echo number_format($request['monthly_rate'], 2); ?>/month</div>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <!-- Current Lease -->
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm">
                                                <?php if ($request['lease_start_date'] && $request['lease_expiration_date']): ?>
                                                    <div class="text-gray-900">
                                                        <div><strong>Start:</strong> <?php echo date('M j, Y', strtotime($request['lease_start_date'])); ?></div>
                                                        <div><strong>End:</strong> <?php echo date('M j, Y', strtotime($request['lease_expiration_date'])); ?></div>
                                                    </div>
                                                    <?php 
                                                        $daysRemaining = ceil((strtotime($request['lease_expiration_date']) - time()) / (60 * 60 * 24));
                                                        $statusColor = $daysRemaining <= 30 ? 'text-red-600' : ($daysRemaining <= 90 ? 'text-yellow-600' : 'text-green-600');
                                                    ?>
                                                    <div class="<?php echo $statusColor; ?> font-medium text-xs mt-1">
                                                        <?php echo $daysRemaining > 0 ? $daysRemaining . ' days left' : 'Expired'; ?>
                                                    </div>
                                                <?php elseif ($request['first_payment_date']): ?>
                                                    <div class="text-gray-500">
                                                        <div><strong>Started:</strong> <?php echo date('M j, Y', strtotime($request['first_payment_date'])); ?></div>
                                                        <?php if ($request['last_payment_date'] !== $request['first_payment_date']): ?>
                                                            <div><strong>Last Payment:</strong> <?php echo date('M j, Y', strtotime($request['last_payment_date'])); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="text-gray-400 text-xs">No lease data</div>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <!-- Renewal Request -->
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm">
                                                <div class="text-gray-900 font-medium">
                                                    <?php echo date('M j, Y', strtotime($request['renewal_date'])); ?>
                                                </div>
                                                <div class="text-gray-500 text-xs">
                                                    Requested: <?php echo date('M j, Y g:i A', strtotime($request['submitted_at'])); ?>
                                                </div>
                                                <?php if ($request['permit_valid_from'] && $request['permit_valid_to']): ?>
                                                    <div class="text-emerald-600 text-xs mt-1">
                                                        <div><strong>Valid:</strong> <?php echo date('M j, Y', strtotime($request['permit_valid_from'])); ?> - <?php echo date('M j, Y', strtotime($request['permit_valid_to'])); ?></div>
                                                        <?php if ($request['time_from'] && $request['time_to']): ?>
                                                            <div><strong>Time:</strong> <?php echo date('g:i A', strtotime($request['time_from'])); ?> - <?php echo date('g:i A', strtotime($request['time_to'])); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <!-- Extended BIR -->
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php if ($request['extended_bir_registration']): ?>
                                                <a href="<?php echo htmlspecialchars($request['extended_bir_registration']); ?>" 
                                                   target="_blank" 
                                                   class="inline-flex items-center gap-2 px-3 py-1 bg-blue-100 text-blue-700 rounded-full text-xs font-medium hover:bg-blue-200 transition-colors">
                                                    <i class="fas fa-file-alt"></i>
                                                    <span>View BIR</span>
                                                </a>
                                            <?php else: ?>
                                                <span class="inline-flex items-center gap-2 px-3 py-1 bg-gray-100 text-gray-500 rounded-full text-xs">
                                                    <i class="fas fa-minus"></i>
                                                    <span>No BIR</span>
                                                </span>
                                            <?php endif; ?>
                                        </td>

                                        <!-- Status -->
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <?php
                                                $status = $request['status'] ?? 'pending';
                                                $statusClasses = [
                                                    'pending' => 'bg-yellow-100 text-yellow-800',
                                                    'approved' => 'bg-emerald-100 text-emerald-800',
                                                    'rejected' => 'bg-red-100 text-red-800'
                                                ];
                                                $statusIcons = [
                                                    'pending' => 'fas fa-clock',
                                                    'approved' => 'fas fa-check-circle',
                                                    'rejected' => 'fas fa-times-circle'
                                                ];
                                            ?>
                                            <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-medium <?php echo $statusClasses[$status]; ?>">
                                                <i class="<?php echo $statusIcons[$status]; ?>"></i>
                                                <span><?php echo ucfirst($status); ?></span>
                                            </span>
                                        </td>

                                        <!-- Actions -->
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                            <?php if (empty($request['status']) || $request['status'] === 'pending'): ?>
                                                <div class="flex items-center gap-2">
                                                    <button onclick="openApprovalModal(<?php echo htmlspecialchars(json_encode($request)); ?>)" 
                                                            class="inline-flex items-center gap-1 px-3 py-1 bg-emerald-600 text-white rounded-md hover:bg-emerald-700 transition-colors">
                                                        <i class="fas fa-check text-xs"></i>
                                                        <span>Approve</span>
                                                    </button>
                                                    <form method="POST" class="inline" onsubmit="return confirm('Are you sure you want to reject this renewal request?')">
                                                        <input type="hidden" name="renewal_id" value="<?php echo $request['id']; ?>">
                                                        <input type="hidden" name="action" value="reject">
                                                        <button type="submit" class="inline-flex items-center gap-1 px-3 py-1 bg-red-600 text-white rounded-md hover:bg-red-700 transition-colors">
                                                            <i class="fas fa-times text-xs"></i>
                                                            <span>Reject</span>
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-400 text-xs">
                                                    <?php echo $request['processed_at'] ? 'Processed: ' . date('M j, Y', strtotime($request['processed_at'])) : 'Processed'; ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- Approval Modal -->
    <div id="approvalModal" class="hidden fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-xl w-full max-w-md overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-200">
                <h3 class="text-lg font-semibold text-gray-900">Approve Renewal Request</h3>
                <p class="text-sm text-gray-500 mt-1">Set permit validity dates and times</p>
            </div>
            
            <form method="POST" class="p-6 space-y-4">
                <input type="hidden" name="renewal_id" id="modalRenewalId">
                <input type="hidden" name="action" value="approve">
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="permit_valid_from" class="block text-sm font-medium text-gray-700 mb-1">Permit Valid From</label>
                        <input type="date" name="permit_valid_from" id="permit_valid_from" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                    </div>
                    <div>
                        <label for="permit_valid_to" class="block text-sm font-medium text-gray-700 mb-1">Permit Valid To</label>
                        <input type="date" name="permit_valid_to" id="permit_valid_to" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="time_from" class="block text-sm font-medium text-gray-700 mb-1">Time From</label>
                        <input type="time" name="time_from" id="time_from" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                    </div>
                    <div>
                        <label for="time_to" class="block text-sm font-medium text-gray-700 mb-1">Time To</label>
                        <input type="time" name="time_to" id="time_to" required 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                    </div>
                </div>
                
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                    <h4 class="text-sm font-medium text-blue-900 mb-2">Tenant Information</h4>
                    <div id="modalTenantInfo" class="text-sm text-blue-800"></div>
                </div>
                
                <div class="flex items-center justify-end gap-3 pt-4">
                    <button type="button" onclick="closeApprovalModal()" 
                            class="px-4 py-2 text-gray-700 bg-gray-100 rounded-md hover:bg-gray-200 transition-colors">
                        Cancel
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 bg-emerald-600 text-white rounded-md hover:bg-emerald-700 transition-colors">
                        Approve Renewal
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openApprovalModal(request) {
            document.getElementById('modalRenewalId').value = request.id;
            
            // Set default dates (current date to 1 year from now)
            const today = new Date();
            const nextYear = new Date(today.getFullYear() + 1, today.getMonth(), today.getDate());
            
            document.getElementById('permit_valid_from').value = today.toISOString().split('T')[0];
            document.getElementById('permit_valid_to').value = nextYear.toISOString().split('T')[0];
            
            // Set default times
            document.getElementById('time_from').value = '08:00';
            document.getElementById('time_to').value = '18:00';
            
            // Display tenant info
            const tenantInfo = `
                <div><strong>Tenant:</strong> ${request.username}</div>
                <div><strong>Email:</strong> ${request.email}</div>
                <div><strong>Stall:</strong> ${request.stall_number || 'Not Assigned'}</div>
                <div><strong>Requested Date:</strong> ${new Date(request.renewal_date).toLocaleDateString()}</div>
            `;
            document.getElementById('modalTenantInfo').innerHTML = tenantInfo;
            
            document.getElementById('approvalModal').classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }
        
        function closeApprovalModal() {
            document.getElementById('approvalModal').classList.add('hidden');
            document.body.style.overflow = 'auto';
        }
        
        // Close modal when clicking outside
        document.getElementById('approvalModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeApprovalModal();
            }
        });
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeApprovalModal();
            }
        });
    </script>
</body>
</html>