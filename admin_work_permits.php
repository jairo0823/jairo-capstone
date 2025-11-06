<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

// Handle permit update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_permit'])) {
    $permitNo = $_POST['permit_no'] ?? '';
    $permitValidFrom = $_POST['permit_valid_from'] ?? '';
    $permitValidTo = $_POST['permit_valid_to'] ?? '';
    $timeFrom = $_POST['time_from'] ?? '';
    $timeTo = $_POST['time_to'] ?? '';
    $status = $_POST['status'] ?? 'pending';
    
    try {
        $stmt = $pdo->prepare("UPDATE work_permits SET permit_valid_from = ?, permit_valid_to = ?, time_from = ?, time_to = ?, status = ?, updated_at = NOW() WHERE permit_no = ?");
        $stmt->execute([$permitValidFrom, $permitValidTo, $timeFrom, $timeTo, $status, $permitNo]);
        
        $_SESSION['success_message'] = "Work permit updated successfully!";
        header("Location: admin_work_permits.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Error updating permit: " . $e->getMessage();
    }
}

// Handle permit approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_permit'])) {
    $permitNo = $_POST['permit_no'] ?? '';
    $action = $_POST['action'] ?? '';
    
    $newStatus = ($action === 'approve') ? 'approved' : 'rejected';
    
    try {
        $stmt = $pdo->prepare("UPDATE work_permits SET status = ?, updated_at = NOW() WHERE permit_no = ?");
        $stmt->execute([$newStatus, $permitNo]);
        
        $_SESSION['success_message'] = "Work permit " . $newStatus . " successfully!";
        header("Location: admin_work_permits.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['error_message'] = "Error updating permit status: " . $e->getMessage();
    }
}

// Fetch all work permits
try {
    $stmt = $pdo->prepare("SELECT * FROM work_permits ORDER BY created_at DESC");
    $stmt->execute();
    $workPermits = $stmt->fetchAll();
} catch (Exception $e) {
    $workPermits = [];
}

// Get specific permit for editing
$editPermit = null;
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $editPermitNo = $_GET['edit'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM work_permits WHERE permit_no = ?");
        $stmt->execute([$editPermitNo]);
        $editPermit = $stmt->fetch();
    } catch (Exception $e) {
        $editPermit = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Work Permit Management - Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .gradient-bg { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        .glass-effect { backdrop-filter: blur(10px); background: rgba(255, 255, 255, 0.95); }
        .shadow-custom { box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); }
        .hover-lift { transition: all 0.3s ease; }
        .hover-lift:hover { transform: translateY(-2px); }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in-up { animation: fadeInUp 0.6s ease-out; }
    </style>
</head>
<body class="min-h-screen gradient-bg">
    <!-- Background Pattern -->
    <div class="fixed inset-0 opacity-10">
        <div class="absolute inset-0" style="background-image: radial-gradient(circle at 25px 25px, rgba(255,255,255,0.2) 2px, transparent 0); background-size: 50px 50px;"></div>
    </div>

    <!-- Header -->
    <header class="relative z-10">
        <div class="container mx-auto px-4 py-6">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <img src="img/logo.jpg" alt="XentroMall Logo" class="w-12 h-12 rounded-full shadow-lg">
                    <div>
                        <h1 class="text-2xl font-bold text-white">XentroMall Admin</h1>
                        <p class="text-emerald-100 text-sm">Work Permit Management</p>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="admin_dashboard.php" class="bg-white/20 hover:bg-white/30 text-white px-4 py-2 rounded-lg transition-all duration-200 flex items-center space-x-2">
                        <i class="fas fa-arrow-left"></i>
                        <span>Back to Dashboard</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="relative z-10 container mx-auto px-4 pb-12">
        <div class="max-w-7xl mx-auto">
            <!-- Success/Error Messages -->
            <?php if (!empty($_SESSION['success_message'])): ?>
                <div class="mb-6 bg-emerald-50 border-l-4 border-emerald-500 p-4 rounded-r-lg animate-fade-in-up">
                    <div class="flex items-center">
                        <i class="fas fa-check-circle text-emerald-500 mr-3"></i>
                        <p class="text-emerald-700"><?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($_SESSION['error_message'])): ?>
                <div class="mb-6 bg-red-50 border-l-4 border-red-500 p-4 rounded-r-lg animate-fade-in-up">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                        <p class="text-red-700"><?php echo htmlspecialchars($_SESSION['error_message']); unset($_SESSION['error_message']); ?></p>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Edit Form Modal -->
            <?php if ($editPermit): ?>
            <div class="glass-effect rounded-2xl shadow-custom p-8 mb-8 animate-fade-in-up">
                <div class="border-b-4 border-emerald-500 pb-6 mb-8">
                    <div class="flex items-center space-x-3 mb-2">
                        <div class="bg-emerald-500 p-3 rounded-full">
                            <i class="fas fa-edit text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-3xl font-bold text-gray-800">Edit Work Permit</h2>
                            <p class="text-gray-600 mt-1">Update permit validity period and status</p>
                        </div>
                    </div>
                </div>

                <form method="POST" class="space-y-6">
                    <input type="hidden" name="update_permit" value="1">
                    <input type="hidden" name="permit_no" value="<?php echo htmlspecialchars($editPermit['permit_no']); ?>">

                    <!-- Permit Info Display -->
                    <div class="bg-gray-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-4">Permit Information</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                            <div>
                                <span class="text-gray-500">Permit No:</span>
                                <span class="font-medium text-gray-900 ml-2"><?php echo htmlspecialchars($editPermit['permit_no']); ?></span>
                            </div>
                            <div>
                                <span class="text-gray-500">Tenant:</span>
                                <span class="font-medium text-gray-900 ml-2"><?php echo htmlspecialchars($editPermit['tenant_name']); ?></span>
                            </div>
                            <div>
                                <span class="text-gray-500">Date Filed:</span>
                                <span class="font-medium text-gray-900 ml-2"><?php echo htmlspecialchars($editPermit['date_filed']); ?></span>
                            </div>
                            <div>
                                <span class="text-gray-500">Stall:</span>
                                <span class="font-medium text-gray-900 ml-2"><?php echo htmlspecialchars($editPermit['stall_number'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="md:col-span-2">
                                <span class="text-gray-500">Scope of Work:</span>
                                <p class="font-medium text-gray-900 mt-1"><?php echo htmlspecialchars($editPermit['scope_of_work']); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Permit Validity Period -->
                    <div class="bg-blue-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-clock text-blue-500 mr-3"></i>
                            Set Permit Validity Period
                        </h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-calendar-plus text-blue-500 mr-2"></i>Permit Valid From *
                                </label>
                                <input type="date" name="permit_valid_from" required 
                                       value="<?php echo htmlspecialchars($editPermit['permit_valid_from'] ?? ''); ?>"
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-calendar-minus text-blue-500 mr-2"></i>Permit Valid To *
                                </label>
                                <input type="date" name="permit_valid_to" required 
                                       value="<?php echo htmlspecialchars($editPermit['permit_valid_to'] ?? ''); ?>"
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-clock text-blue-500 mr-2"></i>Time From *
                                </label>
                                <input type="time" name="time_from" required 
                                       value="<?php echo htmlspecialchars($editPermit['time_from'] ?? ''); ?>"
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-clock text-blue-500 mr-2"></i>Time To *
                                </label>
                                <input type="time" name="time_to" required 
                                       value="<?php echo htmlspecialchars($editPermit['time_to'] ?? ''); ?>"
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>
                        </div>
                    </div>

                    <!-- Status Selection -->
                    <div class="bg-yellow-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-flag text-yellow-500 mr-3"></i>
                            Permit Status
                        </h3>
                        
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-gray-700">
                                <i class="fas fa-check-circle text-yellow-500 mr-2"></i>Status *
                            </label>
                            <select name="status" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-yellow-500 focus:border-transparent">
                                <?php $currentStatus = isset($editPermit['status']) ? $editPermit['status'] : 'pending'; ?>
                                <option value="pending" <?php echo ($currentStatus === 'pending') ? 'selected' : ''; ?>>Pending Review</option>
                                <option value="approved" <?php echo ($currentStatus === 'approved') ? 'selected' : ''; ?>>Approved</option>
                                <option value="rejected" <?php echo ($currentStatus === 'rejected') ? 'selected' : ''; ?>>Rejected</option>
                            </select>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex justify-between pt-6">
                        <a href="admin_work_permits.php" class="bg-gray-500 hover:bg-gray-600 text-white font-semibold px-6 py-3 rounded-xl transition-all duration-200 flex items-center space-x-2">
                            <i class="fas fa-times"></i>
                            <span>Cancel</span>
                        </a>
                        <button type="submit" class="bg-gradient-to-r from-emerald-500 to-emerald-600 hover:from-emerald-600 hover:to-emerald-700 text-white font-semibold px-8 py-3 rounded-xl shadow-lg hover:shadow-xl transform hover:scale-105 transition-all duration-200 flex items-center space-x-3">
                            <i class="fas fa-save"></i>
                            <span>Update Permit</span>
                        </button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Work Permits List -->
            <div class="glass-effect rounded-2xl shadow-custom p-8 animate-fade-in-up">
                <div class="border-b-4 border-emerald-500 pb-6 mb-8">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-3">
                            <div class="bg-emerald-500 p-3 rounded-full">
                                <i class="fas fa-hard-hat text-white text-xl"></i>
                            </div>
                            <div>
                                <h2 class="text-3xl font-bold text-gray-800">Work Permits</h2>
                                <p class="text-gray-600 mt-1">Manage all work permit requests</p>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-2xl font-bold text-gray-800"><?php echo count($workPermits); ?></div>
                            <div class="text-sm text-gray-600">Total Permits</div>
                        </div>
                    </div>
                </div>

                <?php if (empty($workPermits)): ?>
                    <div class="text-center py-12">
                        <div class="mx-auto w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                            <i class="fas fa-hard-hat text-3xl text-gray-400"></i>
                        </div>
                        <h3 class="text-xl font-semibold text-gray-700 mb-2">No Work Permits Found</h3>
                        <p class="text-gray-500">No work permit requests have been submitted yet.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full border border-gray-200 rounded-lg overflow-hidden">
                            <thead class="bg-gradient-to-r from-emerald-500 to-emerald-600 text-white">
                                <tr>
                                    <th class="px-4 py-3 text-left font-semibold">Permit No.</th>
                                    <th class="px-4 py-3 text-left font-semibold">Tenant</th>
                                    <th class="px-4 py-3 text-left font-semibold">Date Filed</th>
                                    <th class="px-4 py-3 text-left font-semibold">Scope of Work</th>
                                    <th class="px-4 py-3 text-center font-semibold">Valid From</th>
                                    <th class="px-4 py-3 text-center font-semibold">Valid To</th>
                                    <th class="px-4 py-3 text-center font-semibold">Time</th>
                                    <th class="px-4 py-3 text-center font-semibold">Status</th>
                                    <th class="px-4 py-3 text-center font-semibold">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($workPermits as $permit): ?>
                                    <tr class="hover:bg-emerald-50 transition-colors duration-200">
                                        <td class="px-4 py-4">
                                            <div class="font-medium text-gray-900"><?php echo htmlspecialchars($permit['permit_no']); ?></div>
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="font-medium text-gray-900"><?php echo htmlspecialchars($permit['tenant_name']); ?></div>
                                            <div class="text-sm text-gray-500"><?php echo htmlspecialchars($permit['stall_number'] ?? 'N/A'); ?></div>
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-600">
                                            <?php echo date('M d, Y', strtotime($permit['date_filed'])); ?>
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="text-sm text-gray-900 max-w-xs truncate" title="<?php echo htmlspecialchars($permit['scope_of_work']); ?>">
                                                <?php echo htmlspecialchars(substr($permit['scope_of_work'], 0, 50)) . (strlen($permit['scope_of_work']) > 50 ? '...' : ''); ?>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 text-center text-sm">
                                            <?php if (isset($permit['permit_valid_from']) && $permit['permit_valid_from']): ?>
                                                <span class="text-gray-900"><?php echo date('M d, Y', strtotime($permit['permit_valid_from'])); ?></span>
                                            <?php else: ?>
                                                <span class="text-gray-400 italic">Not set</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-4 text-center text-sm">
                                            <?php if (isset($permit['permit_valid_to']) && $permit['permit_valid_to']): ?>
                                                <span class="text-gray-900"><?php echo date('M d, Y', strtotime($permit['permit_valid_to'])); ?></span>
                                            <?php else: ?>
                                                <span class="text-gray-400 italic">Not set</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-4 text-center text-sm">
                                            <?php if (isset($permit['time_from']) && isset($permit['time_to']) && $permit['time_from'] && $permit['time_to']): ?>
                                                <div class="text-gray-900">
                                                    <?php echo date('g:i A', strtotime($permit['time_from'])); ?> - 
                                                    <?php echo date('g:i A', strtotime($permit['time_to'])); ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-400 italic">Not set</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-4 text-center">
                                            <?php
                                            $status = isset($permit['status']) ? $permit['status'] : 'pending';
                                            $statusClass = '';
                                            $statusIcon = '';
                                            switch ($status) {
                                                case 'approved':
                                                    $statusClass = 'bg-emerald-100 text-emerald-800';
                                                    $statusIcon = 'fas fa-check-circle';
                                                    break;
                                                case 'rejected':
                                                    $statusClass = 'bg-red-100 text-red-800';
                                                    $statusIcon = 'fas fa-times-circle';
                                                    break;
                                                default:
                                                    $statusClass = 'bg-yellow-100 text-yellow-800';
                                                    $statusIcon = 'fas fa-clock';
                                            }
                                            ?>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $statusClass; ?>">
                                                <i class="<?php echo $statusIcon; ?> mr-1"></i>
                                                <?php echo ucfirst($status); ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-center">
                                            <div class="flex items-center justify-center space-x-2">
                                                <a href="?edit=<?php echo urlencode($permit['permit_no']); ?>" 
                                                   class="bg-blue-500 hover:bg-blue-600 text-white px-3 py-1 rounded-lg text-sm transition-colors duration-200 flex items-center space-x-1">
                                                    <i class="fas fa-edit"></i>
                                                    <span>Edit</span>
                                                </a>
                                                
                                                <?php if (isset($permit['status']) && $permit['status'] === 'pending'): ?>
                                                    <form method="POST" class="inline-block">
                                                        <input type="hidden" name="approve_permit" value="1">
                                                        <input type="hidden" name="permit_no" value="<?php echo htmlspecialchars($permit['permit_no']); ?>">
                                                        <input type="hidden" name="action" value="approve">
                                                        <button type="submit" onclick="return confirm('Are you sure you want to approve this permit?')"
                                                                class="bg-emerald-500 hover:bg-emerald-600 text-white px-3 py-1 rounded-lg text-sm transition-colors duration-200 flex items-center space-x-1">
                                                            <i class="fas fa-check"></i>
                                                            <span>Approve</span>
                                                        </button>
                                                    </form>
                                                    
                                                    <form method="POST" class="inline-block">
                                                        <input type="hidden" name="approve_permit" value="1">
                                                        <input type="hidden" name="permit_no" value="<?php echo htmlspecialchars($permit['permit_no']); ?>">
                                                        <input type="hidden" name="action" value="reject">
                                                        <button type="submit" onclick="return confirm('Are you sure you want to reject this permit?')"
                                                                class="bg-red-500 hover:bg-red-600 text-white px-3 py-1 rounded-lg text-sm transition-colors duration-200 flex items-center space-x-1">
                                                            <i class="fas fa-times"></i>
                                                            <span>Reject</span>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="relative z-10 text-center py-6 text-white/80 text-sm">
        <p>&copy; <?php echo date('Y'); ?> XentroMall. All rights reserved.</p>
    </footer>
</body>
</html>