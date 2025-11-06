<?php
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($username) || empty($email) || empty($password)) {
        die('Please fill all required fields.');
    }

    // Check if username or email already exists
    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :username OR email = :email');
    $stmt->execute(['username' => $username, 'email' => $email]);
    if ($stmt->fetch()) {
        die('Username or email already exists.');
    }

    // Hash the password
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Insert new user with role tenant
    $stmt = $pdo->prepare('INSERT INTO users (username, email, password, role) VALUES (:username, :email, :password, :role)');
    $stmt->execute([
        'username' => $username,
        'email' => $email,
        'password' => $passwordHash,
        'role' => 'tenant'
    ]);

    echo 'Registration successful. You can now <a href="index.php">login</a>.';
} else {
    header('Location: index.php');
    exit;
}
?>
