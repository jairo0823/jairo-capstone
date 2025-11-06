<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'] ?? 0;

// Fetch tenant application status, stall_id, and start date
$stmtTenant = $pdo->prepare("SELECT td.status, td.stall_id, p.payment_date as start_date
                             FROM tenant_details td 
                             LEFT JOIN payments p ON td.user_id = p.user_id AND p.status = 'approved'
                             WHERE td.user_id = ? 
                             ORDER BY p.payment_date ASC 
                             LIMIT 1");
$stmtTenant->execute([$userId]);
$tenantData = $stmtTenant->fetch(PDO::FETCH_ASSOC);

$stallId = $tenantData['stall_id'] ?? null;

// Fetch stall details if stall_id exists
$stallDetails = null;
if ($stallId) {
    $stmtStall = $pdo->prepare("SELECT * FROM stalls WHERE id = ?");
    $stmtStall->execute([$stallId]);
    $stallDetails = $stmtStall->fetch(PDO::FETCH_ASSOC);
}

// Fetch existing work permits for this tenant
$existingPermits = [];
try {
    $stmtPermits = $pdo->prepare("SELECT * FROM work_permits WHERE tenant_name = ? ORDER BY created_at DESC");
    $stmtPermits->execute([$_SESSION['username'] ?? '']);
    $existingPermits = $stmtPermits->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $existingPermits = [];
}

// Get approved permits with admin-filled details
$approvedPermits = array_filter($existingPermits, function($permit) {
    return isset($permit['status']) && $permit['status'] === 'approved' && 
           !empty($permit['permit_valid_from']) && !empty($permit['permit_valid_to']) &&
           !empty($permit['time_from']) && !empty($permit['time_to']);
});

// Get the latest approved permit for displaying in form fields
$latestApprovedPermit = null;
if (!empty($approvedPermits)) {
    $latestApprovedPermit = reset($approvedPermits); // Get the first (most recent) approved permit
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_work_permit'])) {
    $permitNo = $_POST['permit_no'] ?? null;
    $dateFiled = $_POST['date_filed'] ?? null;
    $tenantName = $_SESSION['username'] ?? null;
    $stallNumber = $_POST['stall_number'] ?? null;
    $scopeOfWork = $_POST['scope_of_work'] ?? null;
    $permitValidFrom = $_POST['permit_valid_from'] ?? null;
    $permitValidTo = $_POST['permit_valid_to'] ?? null;
    $timeFrom = $_POST['time_from'] ?? null;
    $timeTo = $_POST['time_to'] ?? null;
    
    // Services
    $securityPosting = isset($_POST['security_posting']) ? 1 : 0;
    $securityRate = $_POST['security_rate'] ?? null;
    $securityCharge = $_POST['security_charge'] ?? null;
    
    $janitorialDeployment = isset($_POST['janitorial_deployment']) ? 1 : 0;
    $janitorialRate = $_POST['janitorial_rate'] ?? null;
    $janitorialCharge = $_POST['janitorial_charge'] ?? null;
    
    $maintenance = isset($_POST['maintenance']) ? 1 : 0;
    $maintenanceRate = $_POST['maintenance_rate'] ?? null;
    $maintenanceCharge = $_POST['maintenance_charge'] ?? null;
    
    $personnel = $_POST['personnel'] ?? null;

    // Check if permit number already exists
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM work_permits WHERE permit_no = ?");
    $checkStmt->execute([$permitNo]);
    $exists = $checkStmt->fetchColumn();

    if ($exists) {
        $_SESSION['work_permit_error_message'] = "Permit No. already exists. Please use a unique Permit No.";
    } else {
        try {
            // Use the complete database structure with all columns
            $stmt = $pdo->prepare("INSERT INTO work_permits (permit_no, date_filed, tenant_name, stall_number, scope_of_work, permit_valid_from, permit_valid_to, time_from, time_to, security_posting, rate_security, charge_security, janitorial_deployment, rate_janitorial, charge_janitorial, maintenance, rate_maintenance, charge_maintenance, personnel, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $permitNo,
                $dateFiled,
                $tenantName,
                $stallNumber,
                $scopeOfWork,
                $permitValidFrom,
                $permitValidTo,
                $timeFrom,
                $timeTo,
                $securityPosting,
                $securityRate,
                $securityCharge,
                $janitorialDeployment,
                $janitorialRate,
                $janitorialCharge,
                $maintenance,
                $maintenanceRate,
                $maintenanceCharge,
                $personnel,
                'pending'
            ]);
            $_SESSION['work_permit_success_message'] = "Work permit submitted successfully.";
            header("Location: work_permit_form.php");
            exit;
        } catch (PDOException $e) {
            $_SESSION['work_permit_error_message'] = "Error submitting work permit: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Work Permit Request - XentroMall</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .gradient-bg { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        .glass-effect { backdrop-filter: blur(10px); background: rgba(255, 255, 255, 0.95); }
        .shadow-custom { box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); }
        .input-focus:focus { transform: translateY(-1px); transition: all 0.2s ease; }
        .service-card { transition: all 0.3s ease; }
        .service-card:hover { transform: translateY(-2px); }
        .signature-line { border-bottom: 2px solid #374151; min-height: 60px; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
        .animate-fade-in-up { animation: fadeInUp 0.6s ease-out; }
        .print-only { display: none; }
        
        /* Long Bond Paper (8.5" x 13") Print Styles */
        @media print {
            @page {
                size: 8.5in 13in;
                margin: 0.4in 0.5in;
            }
            
            .no-print { display: none !important; }
            .print-only { display: block !important; }
            
            body { 
                background: white !important;
                margin: 0;
                padding: 0;
            }
            
            .glass-effect { 
                background: white !important; 
                backdrop-filter: none !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                padding: 0 !important;
            }
            
            .container {
                max-width: 100% !important;
                padding: 0 !important;
            }
            
            main {
                padding: 0 !important;
            }
            
            .max-w-4xl {
                max-width: 100% !important;
            }
            
            /* Compact spacing for print */
            .space-y-8 > * + * {
                margin-top: 0.75rem !important;
            }
            
            .rounded-xl, .rounded-lg {
                border-radius: 0.25rem !important;
            }
            
            .p-6, .p-8 {
                padding: 0.5rem !important;
            }
            
            .mb-8, .mb-6 {
                margin-bottom: 0.5rem !important;
            }
            
            .py-3, .py-4 {
                padding-top: 0.25rem !important;
                padding-bottom: 0.25rem !important;
            }
            
            .px-4 {
                padding-left: 0.5rem !important;
                padding-right: 0.5rem !important;
            }
            
            /* Header adjustments */
            .border-b-4 {
                border-bottom-width: 2px !important;
                padding-bottom: 0.5rem !important;
                margin-bottom: 0.5rem !important;
            }
            
            h2 {
                font-size: 1.25rem !important;
                margin-bottom: 0.25rem !important;
            }
            
            h3 {
                font-size: 1rem !important;
                margin-bottom: 0.5rem !important;
            }
            
            p {
                font-size: 0.75rem !important;
                line-height: 1.2 !important;
            }
            
            /* Form sections */
            .bg-gray-50, .bg-blue-50, .bg-yellow-50, .bg-purple-50 {
                background: white !important;
                border: 1px solid #e5e7eb !important;
                padding: 0.5rem !important;
                margin-bottom: 0.5rem !important;
            }
            
            /* Table adjustments */
            table {
                font-size: 0.75rem !important;
            }
            
            th, td {
                padding: 0.25rem 0.5rem !important;
            }
            
            /* Signature section */
            .signature-line {
                min-height: 40px !important;
                margin-bottom: 0.25rem !important;
            }
            
            .grid-cols-3 > div {
                padding: 0.25rem !important;
            }
            
            /* Input fields */
            input, textarea {
                border: 1px solid #d1d5db !important;
                padding: 0.25rem 0.5rem !important;
                font-size: 0.75rem !important;
            }
            
            textarea {
                min-height: 2rem !important;
            }
            
            /* Logo and header */
            .print-only img {
                width: 2.5rem !important;
                height: 2.5rem !important;
            }
            
            .print-only h1 {
                font-size: 1.5rem !important;
            }
            
            /* Compact grid spacing */
            .gap-6, .gap-8 {
                gap: 0.5rem !important;
            }
            
            .space-y-2 > * + * {
                margin-top: 0.25rem !important;
            }
            
            label {
                font-size: 0.7rem !important;
                margin-bottom: 0.125rem !important;
            }
            
            /* Icon sizing */
            i.fas, i.far {
                font-size: 0.75rem !important;
            }
        }
    </style>
</head>
<body class="min-h-screen gradient-bg">
    <!-- Background Pattern -->
    <div class="fixed inset-0 opacity-10">
        <div class="absolute inset-0" style="background-image: radial-gradient(circle at 25px 25px, rgba(255,255,255,0.2) 2px, transparent 0); background-size: 50px 50px;"></div>
    </div>

    <!-- Header -->
    <header class="relative z-10 no-print">
        <div class="container mx-auto px-4 py-6">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-4">
                    <img src="img/logo.jpg" alt="XentroMall Logo" class="w-12 h-12 rounded-full shadow-lg">
                    <div>
                        <h1 class="text-2xl font-bold text-white">XentroMall</h1>
                        <p class="text-emerald-100 text-sm">Tenant Management System</p>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <a href="tenant_dashboard.php" class="bg-white/20 hover:bg-white/30 text-white px-4 py-2 rounded-lg transition-all duration-200 flex items-center space-x-2">
                        <i class="fas fa-arrow-left"></i>
                        <span>Back to Dashboard</span>
                    </a>
                    <button onclick="window.print()" class="bg-white/20 hover:bg-white/30 text-white px-4 py-2 rounded-lg transition-all duration-200 flex items-center space-x-2">
                        <i class="fas fa-print"></i>
                        <span>Print</span>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="relative z-10 container mx-auto px-4 pb-12">
        <div class="max-w-4xl mx-auto">
            <!-- Form Container -->
            <div class="glass-effect rounded-2xl shadow-custom p-8 animate-fade-in-up">
                <!-- Form Header -->
                <div class="text-center mb-8 print-only">
                    <div class="flex items-center justify-center space-x-4 mb-4">
                        <img src="img/logo.jpg" alt="XentroMall Logo" class="w-16 h-16 rounded-full">
                        <div>
                            <h1 class="text-3xl font-bold text-gray-800">XentroMall</h1>
                            <p class="text-gray-600">Tenant Management System</p>
                        </div>
                    </div>
                </div>

                <div class="border-b-4 border-emerald-500 pb-6 mb-8">
                    <div class="flex items-center space-x-3 mb-2">
                        <div class="bg-emerald-500 p-3 rounded-full">
                            <i class="fas fa-hard-hat text-white text-xl"></i>
                        </div>
                        <div>
                            <h2 class="text-3xl font-bold text-gray-800">Work Permit Request</h2>
                            <p class="text-gray-600 mt-1">Request authorization to conduct construction and related works</p>
                        </div>
                    </div>
                </div>

                <!-- Success/Error Messages -->
                <?php if (!empty($_SESSION['work_permit_error_message'])): ?>
                    <div class="mb-6 bg-red-50 border-l-4 border-red-500 p-4 rounded-r-lg no-print">
                        <div class="flex items-center">
                            <i class="fas fa-exclamation-circle text-red-500 mr-3"></i>
                            <p class="text-red-700"><?php echo htmlspecialchars($_SESSION['work_permit_error_message']); unset($_SESSION['work_permit_error_message']); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($_SESSION['work_permit_success_message'])): ?>
                    <div class="mb-6 bg-emerald-50 border-l-4 border-emerald-500 p-4 rounded-r-lg no-print">
                        <div class="flex items-center">
                            <i class="fas fa-check-circle text-emerald-500 mr-3"></i>
                            <p class="text-emerald-700"><?php echo htmlspecialchars($_SESSION['work_permit_success_message']); unset($_SESSION['work_permit_success_message']); ?></p>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Approved Work Permits Display -->
                <?php if (!empty($approvedPermits)): ?>
                    <div class="mb-8 bg-emerald-50 rounded-xl p-6 border border-emerald-200">
                        <div class="border-b-2 border-emerald-300 pb-4 mb-6">
                            <h3 class="text-2xl font-bold text-emerald-800 flex items-center">
                                <i class="fas fa-check-circle text-emerald-600 mr-3"></i>
                                Your Approved Work Permits
                            </h3>
                            <p class="text-emerald-700 mt-2">Below are your approved work permits with validity periods and working hours set by the Mall Administrator.</p>
                        </div>

                        <div class="space-y-6">
                            <?php foreach ($approvedPermits as $permit): ?>
                                <div class="bg-white rounded-lg p-6 shadow-md border border-emerald-100">
                                    <div class="flex items-center justify-between mb-4">
                                        <div class="flex items-center space-x-3">
                                            <div class="bg-emerald-500 p-2 rounded-full">
                                                <i class="fas fa-hard-hat text-white"></i>
                                            </div>
                                            <div>
                                                <h4 class="text-lg font-bold text-gray-800">Permit No: <?php echo htmlspecialchars($permit['permit_no']); ?></h4>
                                                <p class="text-sm text-gray-600">Filed: <?php echo date('M d, Y', strtotime($permit['date_filed'])); ?></p>
                                            </div>
                                        </div>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-emerald-100 text-emerald-800">
                                            <i class="fas fa-check-circle mr-1"></i>
                                            Approved
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
                                        <div class="bg-blue-50 rounded-lg p-4">
                                            <div class="flex items-center space-x-2 mb-2">
                                                <i class="fas fa-calendar-plus text-blue-500"></i>
                                                <span class="text-sm font-semibold text-blue-700">Valid From</span>
                                            </div>
                                            <p class="text-lg font-bold text-blue-800">
                                                <?php echo date('M d, Y', strtotime($permit['permit_valid_from'])); ?>
                                            </p>
                                        </div>

                                        <div class="bg-red-50 rounded-lg p-4">
                                            <div class="flex items-center space-x-2 mb-2">
                                                <i class="fas fa-calendar-minus text-red-500"></i>
                                                <span class="text-sm font-semibold text-red-700">Valid To</span>
                                            </div>
                                            <p class="text-lg font-bold text-red-800">
                                                <?php echo date('M d, Y', strtotime($permit['permit_valid_to'])); ?>
                                            </p>
                                        </div>

                                        <div class="bg-green-50 rounded-lg p-4">
                                            <div class="flex items-center space-x-2 mb-2">
                                                <i class="fas fa-clock text-green-500"></i>
                                                <span class="text-sm font-semibold text-green-700">Time From</span>
                                            </div>
                                            <p class="text-lg font-bold text-green-800">
                                                <?php echo date('g:i A', strtotime($permit['time_from'])); ?>
                                            </p>
                                        </div>

                                        <div class="bg-purple-50 rounded-lg p-4">
                                            <div class="flex items-center space-x-2 mb-2">
                                                <i class="fas fa-clock text-purple-500"></i>
                                                <span class="text-sm font-semibold text-purple-700">Time To</span>
                                            </div>
                                            <p class="text-lg font-bold text-purple-800">
                                                <?php echo date('g:i A', strtotime($permit['time_to'])); ?>
                                            </p>
                                        </div>
                                    </div>

                                    <div class="bg-gray-50 rounded-lg p-4">
                                        <div class="flex items-center space-x-2 mb-2">
                                            <i class="fas fa-tasks text-gray-600"></i>
                                            <span class="text-sm font-semibold text-gray-700">Scope of Work</span>
                                        </div>
                                        <p class="text-gray-800"><?php echo htmlspecialchars($permit['scope_of_work']); ?></p>
                                    </div>

                                    <?php if (!empty($permit['stall_number'])): ?>
                                        <div class="mt-4 flex items-center space-x-2 text-sm text-gray-600">
                                            <i class="fas fa-store text-gray-500"></i>
                                            <span>Stall: <strong><?php echo htmlspecialchars($permit['stall_number']); ?></strong></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-6 bg-emerald-100 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-lg">
                            <div class="flex items-center">
                                <i class="fas fa-info-circle mr-2"></i>
                                <p class="text-sm font-medium">
                                    <strong>Important:</strong> Please ensure all work is conducted within the approved validity period and working hours. Any work outside these parameters requires a new permit application.
                                </p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Existing Work Permits Status -->
                <?php if (!empty($existingPermits)): ?>
                    <div class="mb-8 bg-gray-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-list text-gray-600 mr-3"></i>
                            Your Work Permit History
                        </h3>
                        
                        <div class="overflow-x-auto">
                            <table class="w-full border border-gray-200 rounded-lg overflow-hidden">
                                <thead class="bg-gray-100">
                                    <tr>
                                        <th class="px-4 py-3 text-left font-semibold text-gray-700">Permit No.</th>
                                        <th class="px-4 py-3 text-left font-semibold text-gray-700">Date Filed</th>
                                        <th class="px-4 py-3 text-left font-semibold text-gray-700">Scope of Work</th>
                                        <th class="px-4 py-3 text-center font-semibold text-gray-700">Status</th>
                                        <th class="px-4 py-3 text-center font-semibold text-gray-700">Validity</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                                    <?php foreach ($existingPermits as $permit): ?>
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-3 font-medium text-gray-900">
                                                <?php echo htmlspecialchars($permit['permit_no']); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-600">
                                                <?php echo date('M d, Y', strtotime($permit['date_filed'])); ?>
                                            </td>
                                            <td class="px-4 py-3 text-sm text-gray-600 max-w-xs truncate">
                                                <?php echo htmlspecialchars(substr($permit['scope_of_work'], 0, 50)) . (strlen($permit['scope_of_work']) > 50 ? '...' : ''); ?>
                                            </td>
                                            <td class="px-4 py-3 text-center">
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
                                            <td class="px-4 py-3 text-center text-sm">
                                                <?php if (isset($permit['permit_valid_from']) && isset($permit['permit_valid_to']) && $permit['permit_valid_from'] && $permit['permit_valid_to']): ?>
                                                    <div class="text-gray-900">
                                                        <?php echo date('M d', strtotime($permit['permit_valid_from'])); ?> - 
                                                        <?php echo date('M d, Y', strtotime($permit['permit_valid_to'])); ?>
                                                    </div>
                                                    <?php if (isset($permit['time_from']) && isset($permit['time_to']) && $permit['time_from'] && $permit['time_to']): ?>
                                                        <div class="text-xs text-gray-500">
                                                            <?php echo date('g:i A', strtotime($permit['time_from'])); ?> - 
                                                            <?php echo date('g:i A', strtotime($permit['time_to'])); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-gray-400 italic">Not set</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Form -->
                <form method="POST" class="space-y-8">
                    <input type="hidden" name="submit_work_permit" value="1">

                    <!-- Basic Information -->
                    <div class="bg-gray-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-info-circle text-emerald-500 mr-3"></i>
                            Basic Information
                        </h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-hashtag text-emerald-500 mr-2"></i>Permit No. *
                                </label>
                                <input type="text" name="permit_no" required 
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-transparent input-focus transition-all duration-200"
                                       placeholder="Enter permit number">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-calendar text-emerald-500 mr-2"></i>Date Filed *
                                </label>
                                <input type="date" name="date_filed" value="<?php echo date('Y-m-d'); ?>" required 
                                       class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-transparent input-focus transition-all duration-200">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-user text-emerald-500 mr-2"></i>Requested By
                                </label>
                                <input type="text" value="<?php echo htmlspecialchars($_SESSION['username'] ?? ''); ?>" 
                                       class="w-full px-4 py-3 border border-gray-200 rounded-lg bg-gray-100 text-gray-600" readonly>
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-store text-emerald-500 mr-2"></i>Stall Number
                                </label>
                                <input type="text" name="stall_number" 
                                       value="<?php echo $stallDetails ? htmlspecialchars($stallDetails['stall_number']) : 'Not Assigned'; ?>" 
                                       class="w-full px-4 py-3 border border-gray-200 rounded-lg bg-gray-100 text-gray-600" readonly>
                            </div>
                        </div>

                        <div class="mt-6 space-y-2">
                            <label class="block text-sm font-semibold text-gray-700">
                                <i class="fas fa-tasks text-emerald-500 mr-2"></i>Scope of Work *
                            </label>
                            <textarea name="scope_of_work" required rows="4"
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-transparent input-focus transition-all duration-200"
                                      placeholder="Describe the construction or maintenance work to be performed..."></textarea>
                        </div>
                    </div>

                    <!-- Permit Validity Period -->
                    <div class="bg-blue-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-4 flex items-center">
                            <i class="fas fa-clock text-blue-500 mr-3"></i>
                            Permit Validity Period
                        </h3>
                        
                        <?php if ($latestApprovedPermit): ?>
                            <div class="bg-emerald-100 border border-emerald-300 text-emerald-800 px-4 py-3 rounded-lg mb-6">
                                <div class="flex items-center">
                                    <i class="fas fa-check-circle mr-2"></i>
                                    <p class="text-sm font-medium">
                                        <strong>Admin Approved:</strong> The following permit validity period and working hours have been set by the Mall Administrator for your latest approved permit.
                                    </p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="bg-blue-100 border border-blue-300 text-blue-800 px-4 py-3 rounded-lg mb-6">
                                <div class="flex items-center">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <p class="text-sm font-medium">
                                        <strong>Note:</strong> The permit validity period and working hours will be determined and filled by the Mall Administrator after review.
                                    </p>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-calendar-plus text-blue-500 mr-2"></i>Permit Valid From
                                    <?php if ($latestApprovedPermit): ?>
                                        <span class="text-xs text-emerald-600 font-medium">(Set by Admin)</span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-500">(To be filled by Admin)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="date" name="permit_valid_from" 
                                       value="<?php echo $latestApprovedPermit ? htmlspecialchars($latestApprovedPermit['permit_valid_from']) : ''; ?>"
                                       class="w-full px-4 py-3 border <?php echo $latestApprovedPermit ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-gray-200 bg-gray-100 text-gray-600'; ?> rounded-lg cursor-not-allowed" 
                                       readonly placeholder="To be determined by admin">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-calendar-minus text-blue-500 mr-2"></i>Permit Valid To
                                    <?php if ($latestApprovedPermit): ?>
                                        <span class="text-xs text-emerald-600 font-medium">(Set by Admin)</span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-500">(To be filled by Admin)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="date" name="permit_valid_to" 
                                       value="<?php echo $latestApprovedPermit ? htmlspecialchars($latestApprovedPermit['permit_valid_to']) : ''; ?>"
                                       class="w-full px-4 py-3 border <?php echo $latestApprovedPermit ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-gray-200 bg-gray-100 text-gray-600'; ?> rounded-lg cursor-not-allowed" 
                                       readonly placeholder="To be determined by admin">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-clock text-blue-500 mr-2"></i>Time From
                                    <?php if ($latestApprovedPermit): ?>
                                        <span class="text-xs text-emerald-600 font-medium">(Set by Admin)</span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-500">(To be filled by Admin)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="time" name="time_from" 
                                       value="<?php echo $latestApprovedPermit ? htmlspecialchars($latestApprovedPermit['time_from']) : ''; ?>"
                                       class="w-full px-4 py-3 border <?php echo $latestApprovedPermit ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-gray-200 bg-gray-100 text-gray-600'; ?> rounded-lg cursor-not-allowed" 
                                       readonly placeholder="To be determined by admin">
                            </div>

                            <div class="space-y-2">
                                <label class="block text-sm font-semibold text-gray-700">
                                    <i class="fas fa-clock text-blue-500 mr-2"></i>Time To
                                    <?php if ($latestApprovedPermit): ?>
                                        <span class="text-xs text-emerald-600 font-medium">(Set by Admin)</span>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-500">(To be filled by Admin)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="time" name="time_to" 
                                       value="<?php echo $latestApprovedPermit ? htmlspecialchars($latestApprovedPermit['time_to']) : ''; ?>"
                                       class="w-full px-4 py-3 border <?php echo $latestApprovedPermit ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-gray-200 bg-gray-100 text-gray-600'; ?> rounded-lg cursor-not-allowed" 
                                       readonly placeholder="To be determined by admin">
                            </div>
                        </div>

                        <?php if ($latestApprovedPermit): ?>
                            <div class="mt-6 bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-lg">
                                <div class="flex items-center">
                                    <i class="fas fa-info-circle mr-2"></i>
                                    <p class="text-sm">
                                        <strong>Reference Permit:</strong> <?php echo htmlspecialchars($latestApprovedPermit['permit_no']); ?> 
                                        (Approved on <?php echo date('M d, Y', strtotime($latestApprovedPermit['created_at'] ?? $latestApprovedPermit['date_filed'])); ?>)
                                    </p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Services Needed -->
                    <div class="bg-yellow-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-concierge-bell text-yellow-500 mr-3"></i>
                            Services Needed
                        </h3>
                        
                        <div class="overflow-x-auto">
                            <table class="w-full border border-gray-300 rounded-lg overflow-hidden shadow-sm">
                                <thead class="bg-gray-100">
                                    <tr>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-700 border-b">Service</th>
                                        <th class="text-left px-4 py-3 font-semibold text-gray-700 border-b">Rate/hr</th>
                                        <th class="text-center px-4 py-3 font-semibold text-gray-700 border-b">With Charge</th>
                                        <th class="text-center px-4 py-3 font-semibold text-gray-700 border-b">No Charge</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white">
                                    <!-- Security Posting -->
                                    <tr class="service-card hover:bg-gray-50">
                                        <td class="px-4 py-4 border-b">
                                            <label class="flex items-center space-x-3 cursor-pointer">
                                                <input type="checkbox" name="security_posting" value="1" 
                                                       class="w-5 h-5 text-emerald-600 border-gray-300 rounded focus:ring-emerald-500">
                                                <div class="flex items-center space-x-2">
                                                    <i class="fas fa-shield-alt text-emerald-500"></i>
                                                    <span class="font-medium text-gray-700">Security Posting</span>
                                                </div>
                                            </label>
                                        </td>
                                        <td class="px-4 py-4 border-b">
                                            <input type="number" name="security_rate" step="0.01" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-emerald-500 focus:border-transparent"
                                                   placeholder="0.00">
                                        </td>
                                        <td class="px-4 py-4 border-b text-center">
                                            <input type="radio" name="security_charge" value="with_charge" 
                                                   class="w-4 h-4 text-emerald-600 border-gray-300 focus:ring-emerald-500">
                                        </td>
                                        <td class="px-4 py-4 border-b text-center">
                                            <input type="radio" name="security_charge" value="no_charge" 
                                                   class="w-4 h-4 text-emerald-600 border-gray-300 focus:ring-emerald-500">
                                        </td>
                                    </tr>

                                    <!-- Janitorial Deployment -->
                                    <tr class="service-card hover:bg-gray-50">
                                        <td class="px-4 py-4 border-b">
                                            <label class="flex items-center space-x-3 cursor-pointer">
                                                <input type="checkbox" name="janitorial_deployment" value="1" 
                                                       class="w-5 h-5 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                                                <div class="flex items-center space-x-2">
                                                    <i class="fas fa-broom text-blue-500"></i>
                                                    <span class="font-medium text-gray-700">Janitorial Deployment</span>
                                                </div>
                                            </label>
                                        </td>
                                        <td class="px-4 py-4 border-b">
                                            <input type="number" name="janitorial_rate" step="0.01" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                                   placeholder="0.00">
                                        </td>
                                        <td class="px-4 py-4 border-b text-center">
                                            <input type="radio" name="janitorial_charge" value="with_charge" 
                                                   class="w-4 h-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                                        </td>
                                        <td class="px-4 py-4 border-b text-center">
                                            <input type="radio" name="janitorial_charge" value="no_charge" 
                                                   class="w-4 h-4 text-blue-600 border-gray-300 focus:ring-blue-500">
                                        </td>
                                    </tr>

                                    <!-- Maintenance -->
                                    <tr class="service-card hover:bg-gray-50">
                                        <td class="px-4 py-4">
                                            <label class="flex items-center space-x-3 cursor-pointer">
                                                <input type="checkbox" name="maintenance" value="1" 
                                                       class="w-5 h-5 text-orange-600 border-gray-300 rounded focus:ring-orange-500">
                                                <div class="flex items-center space-x-2">
                                                    <i class="fas fa-tools text-orange-500"></i>
                                                    <span class="font-medium text-gray-700">Maintenance</span>
                                                </div>
                                            </label>
                                        </td>
                                        <td class="px-4 py-4">
                                            <input type="number" name="maintenance_rate" step="0.01" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:ring-2 focus:ring-orange-500 focus:border-transparent"
                                                   placeholder="0.00">
                                        </td>
                                        <td class="px-4 py-4 text-center">
                                            <input type="radio" name="maintenance_charge" value="with_charge" 
                                                   class="w-4 h-4 text-orange-600 border-gray-300 focus:ring-orange-500">
                                        </td>
                                        <td class="px-4 py-4 text-center">
                                            <input type="radio" name="maintenance_charge" value="no_charge" 
                                                   class="w-4 h-4 text-orange-600 border-gray-300 focus:ring-orange-500">
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Personnel Information -->
                    <div class="bg-purple-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-users text-purple-500 mr-3"></i>
                            Name of Personnel
                        </h3>
                        
                        <div class="space-y-2">
                            <label class="block text-sm font-semibold text-gray-700">
                                <i class="fas fa-user-friends text-purple-500 mr-2"></i>Personnel Details *
                            </label>
                            <textarea name="personnel" required rows="4"
                                      class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent input-focus transition-all duration-200"
                                      placeholder="List the names and roles of personnel involved in the work..."></textarea>
                        </div>
                    </div>

                    <!-- Signature Section -->
                    <div class="bg-gray-50 rounded-xl p-6">
                        <h3 class="text-xl font-semibold text-gray-800 mb-6 flex items-center">
                            <i class="fas fa-signature text-gray-600 mr-3"></i>
                            Authorized Signatures
                        </h3>
                        
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                            <div class="text-center">
                                <div class="signature-line mb-3 flex items-end justify-center min-h-[80px] border-b-2 border-gray-400">
                                    <span class="text-gray-400 text-sm mb-2">Signature</span>
                                </div>
                                <div class="space-y-1">
                                    <p class="font-semibold text-gray-700">Tenant/Contractor</p>
                                    <p class="text-sm text-gray-600">Authorized Signatory</p>
                                </div>
                            </div>

                            <div class="text-center">
                                <div class="signature-line mb-3 flex items-end justify-center min-h-[80px] border-b-2 border-gray-400">
                                    <span class="text-gray-400 text-sm mb-2">Signature</span>
                                </div>
                                <div class="space-y-1">
                                    <p class="font-semibold text-gray-700">Mall Admin</p>
                                    <p class="text-sm text-gray-600">Authorized Signatory</p>
                                </div>
                            </div>

                            <div class="text-center">
                                <div class="signature-line mb-3 flex items-end justify-center min-h-[80px] border-b-2 border-gray-400">
                                    <span class="text-gray-400 text-sm mb-2">Signature</span>
                                </div>
                                <div class="space-y-1">
                                    <p class="font-semibold text-gray-700">OIC Guard</p>
                                    <p class="text-sm text-gray-600">on Duty</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="flex justify-center pt-6 no-print">
                        <button type="submit" 
                                class="bg-gradient-to-r from-emerald-500 to-emerald-600 hover:from-emerald-600 hover:to-emerald-700 text-white font-semibold px-8 py-4 rounded-xl shadow-lg hover:shadow-xl transform hover:scale-105 transition-all duration-200 flex items-center space-x-3">
                            <i class="fas fa-paper-plane"></i>
                            <span>Submit Work Permit Request</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="relative z-10 text-center py-6 text-white/80 text-sm no-print">
        <p>&copy; <?php echo date('Y'); ?> XentroMall. All rights reserved.</p>
    </footer>

    <script>
        // Auto-generate permit number if empty
        document.addEventListener('DOMContentLoaded', function() {
            const permitNoInput = document.querySelector('input[name="permit_no"]');
            if (permitNoInput && !permitNoInput.value) {
                const now = new Date();
                const year = now.getFullYear();
                const month = String(now.getMonth() + 1).padStart(2, '0');
                const day = String(now.getDate()).padStart(2, '0');
                const time = String(now.getHours()).padStart(2, '0') + String(now.getMinutes()).padStart(2, '0');
                permitNoInput.value = `WP-${year}${month}${day}-${time}`;
            }
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let isValid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.classList.add('border-red-500');
                    isValid = false;
                } else {
                    field.classList.remove('border-red-500');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                alert('Please fill in all required fields.');
            }
        });

        // Service checkbox interactions
        document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const row = this.closest('tr');
                const inputs = row.querySelectorAll('input[type="number"], input[type="radio"]');
                
                if (this.checked) {
                    inputs.forEach(input => input.disabled = false);
                    row.classList.add('bg-emerald-50');
                } else {
                    inputs.forEach(input => {
                        input.disabled = true;
                        if (input.type === 'radio') input.checked = false;
                        if (input.type === 'number') input.value = '';
                    });
                    row.classList.remove('bg-emerald-50');
                }
            });
        });

        // Initialize disabled state
        document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
            checkbox.dispatchEvent(new Event('change'));
        });
    </script>
</body>
</html>