<?php
require 'config.php';

// Admin credentials - CHANGE THESE!
$username = 'newadmin';
$email = 'newadmin@xentromall.com';
$password = 'admin123'; // Change this to your desired password

// Hash the password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

try {
    // Check if admin already exists
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ?');
    $stmt->execute([$username, $email]);
    
    if ($stmt->fetch()) {
        echo "❌ User with this username or email already exists!";
        exit;
    }
    
    // Insert new admin into users table with role = 'admin'
    $stmt = $pdo->prepare('INSERT INTO users (username, email, password, role, created_at) VALUES (?, ?, ?, ?, NOW())');
    $stmt->execute([$username, $email, $hashedPassword, 'admin']);
    
    echo "<div style='font-family: Arial; padding: 20px; max-width: 500px; margin: 50px auto; border: 2px solid #10b981; border-radius: 10px; background: #f0fdf4;'>";
    echo "<h2 style='color: #10b981; margin-top: 0;'>✅ Admin Created Successfully!</h2>";
    echo "<div style='background: white; padding: 15px; border-radius: 8px; margin: 15px 0;'>";
    echo "<p style='margin: 5px 0;'><strong>Username:</strong> " . htmlspecialchars($username) . "</p>";
    echo "<p style='margin: 5px 0;'><strong>Email:</strong> " . htmlspecialchars($email) . "</p>";
    echo "<p style='margin: 5px 0;'><strong>Password:</strong> " . htmlspecialchars($password) . "</p>";
    echo "<p style='margin: 5px 0;'><strong>Role:</strong> admin</p>";
    echo "</div>";
    echo "<a href='login.php' style='display: inline-block; background: linear-gradient(to right, #10b981, #3b82f6); color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold;'>Go to Login</a>";
    echo "<p style='color: #dc2626; margin-top: 20px; font-size: 14px;'><strong>⚠️ IMPORTANT:</strong> Delete this file (create_admin.php) after use for security!</p>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div style='font-family: Arial; padding: 20px; max-width: 500px; margin: 50px auto; border: 2px solid #dc2626; border-radius: 10px; background: #fef2f2;'>";
    echo "<h2 style='color: #dc2626;'>❌ Error</h2>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "</div>";
}
?>
