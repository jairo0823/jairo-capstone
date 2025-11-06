<?php
session_start();
require 'config.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: login.php');
    exit;
}

$success_message = '';
$error_message = '';

// Fetch admin info
try {
    $stmt = $pdo->prepare('SELECT username, email FROM users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['user_id']]);
    $admin = $stmt->fetch();
    if (!$admin) {
        // Try admins table if not found in users table
        $stmt = $pdo->prepare('SELECT username, email FROM admins WHERE id = :id');
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $admin = $stmt->fetch();
        
        if (!$admin) {
            header('Location: login.php');
            exit;
        }
    }
} catch (Exception $e) {
    $error_message = 'Error fetching admin data: ' . $e->getMessage();
}

// Handle Profile Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    
    if (empty($username) || empty($email)) {
        $error_message = 'Username and email are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Invalid email format.';
    } else {
        try {
            // Try updating users table first
            $stmt = $pdo->prepare('UPDATE users SET username = :username, email = :email WHERE id = :id');
            $result = $stmt->execute([
                'username' => $username,
                'email' => $email,
                'id' => $_SESSION['user_id']
            ]);
            
            // If no rows affected, try admins table
            if ($stmt->rowCount() === 0) {
                $stmt = $pdo->prepare('UPDATE admins SET username = :username, email = :email WHERE id = :id');
                $stmt->execute([
                    'username' => $username,
                    'email' => $email,
                    'id' => $_SESSION['user_id']
                ]);
            }
            
            $success_message = 'Profile updated successfully!';
            $admin['username'] = $username;
            $admin['email'] = $email;
            $_SESSION['username'] = $username;
        } catch (Exception $e) {
            $error_message = 'Error updating profile: ' . $e->getMessage();
        }
    }
}

// Handle Password Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error_message = 'All password fields are required.';
    } elseif ($new_password !== $confirm_password) {
        $error_message = 'New passwords do not match.';
    } elseif (strlen($new_password) < 6) {
        $error_message = 'Password must be at least 6 characters long.';
    } else {
        try {
            // Try users table first
            $stmt = $pdo->prepare('SELECT password FROM users WHERE id = :id');
            $stmt->execute(['id' => $_SESSION['user_id']]);
            $user = $stmt->fetch();
            
            // If not found, try admins table
            if (!$user) {
                $stmt = $pdo->prepare('SELECT password FROM admins WHERE id = :id');
                $stmt->execute(['id' => $_SESSION['user_id']]);
                $user = $stmt->fetch();
            }
            
            if ($user && password_verify($current_password, $user['password'])) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Update in users table
                $stmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                $result = $stmt->execute([
                    'password' => $hashed_password,
                    'id' => $_SESSION['user_id']
                ]);
                
                // If no rows affected, update admins table
                if ($stmt->rowCount() === 0) {
                    $stmt = $pdo->prepare('UPDATE admins SET password = :password WHERE id = :id');
                    $stmt->execute([
                        'password' => $hashed_password,
                        'id' => $_SESSION['user_id']
                    ]);
                }
                
                $success_message = 'Password changed successfully!';
            } else {
                $error_message = 'Current password is incorrect.';
            }
        } catch (Exception $e) {
            $error_message = 'Error changing password: ' . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Admin Settings - XentroMall</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet"/>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #f0f9ff 0%, #ecfdf5 100%);
        }
        
        .gradient-primary {
            background: linear-gradient(135deg, #059669 0%, #0ea5e9 100%);
        }
        
        .tab-button {
            transition: all 0.3s ease;
        }
        
        .tab-button.active {
            background: linear-gradient(135deg, #059669 0%, #0ea5e9 100%);
            color: white;
        }
        
        .form-input {
            transition: all 0.3s ease;
        }
        
        .form-input:focus {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(5, 150, 105, 0.2);
        }
    </style>
</head>
<body class="min-h-screen p-6">
    <div class="max-w-5xl mx-auto">
        <!-- Header -->
        <div class="mb-8">
            <div class="flex items-center gap-4 mb-4">
                <a href="admin_dashboard.php" class="w-12 h-12 bg-white rounded-xl flex items-center justify-center hover:bg-gray-50 transition-colors shadow-md">
                    <i class="fas fa-arrow-left text-gray-700"></i>
                </a>
                <div>
                    <h1 class="text-4xl font-bold text-gray-900" style="font-family: 'Poppins', sans-serif;">⚙️ Settings</h1>
                    <p class="text-gray-600 mt-1">Manage your profile and account settings</p>
                </div>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if ($success_message): ?>
            <div class="mb-6 rounded-2xl border-l-4 border-emerald-500 bg-gradient-to-r from-emerald-50 to-green-50 text-emerald-700 px-5 py-4 flex items-center gap-3 shadow-md animate-fade-in">
                <i class="fas fa-check-circle text-2xl"></i>
                <span class="font-medium"><?php echo htmlspecialchars($success_message); ?></span>
            </div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="mb-6 rounded-2xl border-l-4 border-red-500 bg-gradient-to-r from-red-50 to-pink-50 text-red-700 px-5 py-4 flex items-center gap-3 shadow-md animate-fade-in">
                <i class="fas fa-exclamation-circle text-2xl"></i>
                <span class="font-medium"><?php echo htmlspecialchars($error_message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Main Card -->
        <div class="bg-white rounded-3xl shadow-2xl overflow-hidden">
            <!-- Tabs -->
            <div class="flex border-b border-gray-200 bg-gray-50">
                <button onclick="switchTab('profile')" id="tab-profile" class="tab-button active flex-1 px-6 py-4 font-semibold text-center transition-all">
                    <i class="fas fa-user mr-2"></i>Profile
                </button>
                <button onclick="switchTab('password')" id="tab-password" class="tab-button flex-1 px-6 py-4 font-semibold text-center text-gray-600 hover:bg-gray-100 transition-all">
                    <i class="fas fa-lock mr-2"></i>Change Password
                </button>
            </div>

            <!-- Profile Tab -->
            <div id="content-profile" class="p-8">
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-900 mb-2" style="font-family: 'Poppins', sans-serif;">Profile Information</h2>
                    <p class="text-gray-600">Update your account profile information</p>
                </div>

                <form method="post" class="space-y-5">
                    <div>
                        <label for="username" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
                            <i class="fas fa-user text-emerald-600"></i>
                            Username
                        </label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            required
                            value="<?php echo htmlspecialchars($admin['username']); ?>"
                            class="form-input w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 placeholder-gray-400 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
                        />
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
                            <i class="fas fa-envelope text-blue-600"></i>
                            Email Address
                        </label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            required
                            value="<?php echo htmlspecialchars($admin['email']); ?>"
                            class="form-input w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 placeholder-gray-400 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
                        />
                    </div>

                    <button
                        type="submit"
                        name="update_profile"
                        class="w-full inline-flex items-center justify-center gap-3 rounded-xl gradient-primary px-6 py-4 text-white font-bold text-lg shadow-xl hover:shadow-2xl focus:outline-none focus:ring-4 focus:ring-emerald-600/30 active:scale-[.98] transition-all mt-6"
                    >
                        <i class="fas fa-save text-xl"></i>
                        <span>Update Profile</span>
                    </button>
                </form>
            </div>

            <!-- Change Password Tab -->
            <div id="content-password" class="hidden p-8">
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-900 mb-2" style="font-family: 'Poppins', sans-serif;">Change Password</h2>
                    <p class="text-gray-600">Update your account password</p>
                </div>

                <form method="post" class="space-y-5">
                    <div>
                        <label for="current_password" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
                            <i class="fas fa-lock text-amber-600"></i>
                            Current Password
                        </label>
                        <input
                            type="password"
                            id="current_password"
                            name="current_password"
                            required
                            placeholder="Enter your current password"
                            class="form-input w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 placeholder-gray-400 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
                        />
                    </div>

                    <div>
                        <label for="new_password" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
                            <i class="fas fa-key text-emerald-600"></i>
                            New Password
                        </label>
                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            required
                            placeholder="Enter new password (min 6 characters)"
                            class="form-input w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 placeholder-gray-400 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
                        />
                    </div>

                    <div>
                        <label for="confirm_password" class="block text-sm font-bold text-gray-800 mb-2 flex items-center gap-2">
                            <i class="fas fa-check-circle text-purple-600"></i>
                            Confirm New Password
                        </label>
                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            required
                            placeholder="Re-enter your new password"
                            class="form-input w-full rounded-xl border-2 border-gray-300 bg-white px-4 py-3.5 text-gray-900 placeholder-gray-400 outline-none focus:border-emerald-500 focus:ring-4 focus:ring-emerald-500/20 transition-all font-medium"
                        />
                    </div>

                    <button
                        type="submit"
                        name="change_password"
                        class="w-full inline-flex items-center justify-center gap-3 rounded-xl gradient-primary px-6 py-4 text-white font-bold text-lg shadow-xl hover:shadow-2xl focus:outline-none focus:ring-4 focus:ring-emerald-600/30 active:scale-[.98] transition-all mt-6"
                    >
                        <i class="fas fa-shield-alt text-xl"></i>
                        <span>Change Password</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Footer -->
        <p class="mt-8 text-center text-sm text-gray-500">
            © <?php echo date('Y'); ?> XentroMall Management System • All rights reserved
        </p>
    </div>

    <script>
        function switchTab(tab) {
            // Hide all content
            document.getElementById('content-profile').classList.add('hidden');
            document.getElementById('content-password').classList.add('hidden');
            
            // Remove active class from all tabs
            document.getElementById('tab-profile').classList.remove('active');
            document.getElementById('tab-password').classList.remove('active');
            document.getElementById('tab-profile').classList.add('text-gray-600', 'hover:bg-gray-100');
            document.getElementById('tab-password').classList.add('text-gray-600', 'hover:bg-gray-100');
            
            // Show selected content and activate tab
            if (tab === 'profile') {
                document.getElementById('content-profile').classList.remove('hidden');
                document.getElementById('tab-profile').classList.add('active');
                document.getElementById('tab-profile').classList.remove('text-gray-600', 'hover:bg-gray-100');
            } else if (tab === 'password') {
                document.getElementById('content-password').classList.remove('hidden');
                document.getElementById('tab-password').classList.add('active');
                document.getElementById('tab-password').classList.remove('text-gray-600', 'hover:bg-gray-100');
            }
        }
    </script>
</body>
</html>
