<?php
session_start();
require 'config.php';

$message = '';

// Debug output for session user_id
$debug_session_user_id = $_SESSION['user_id'] ?? 'not set';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tenantId = $_POST['tenant_id'] ?? '';
    $renewalDate = $_POST['renewal_date'] ?? '';

    // Debug output for tenantId from POST
    $debug_post_tenant_id = $tenantId;

    if ($tenantId && $renewalDate) {
        // Check if tenant_id exists in tenants table
        $checkStmt = $pdo->prepare("SELECT id FROM tenants WHERE id = ?");
        $checkStmt->execute([$tenantId]);
        $tenantExists = $checkStmt->fetchColumn();

        if ($tenantExists) {
            try {
                $stmt = $pdo->prepare("INSERT INTO renewal_requests (tenant_id, renewal_date) VALUES (?, ?)");
                $stmt->execute([$tenantId, $renewalDate]);
                $message = "Renewal request submitted successfully.";
            } catch (PDOException $e) {
                $message = "Database error: " . $e->getMessage();
            }
        } else {
            $message = "Invalid tenant ID.";
        }
    } else {
        $message = "Please provide all required fields.";
    }
}

$tenant_id = $_SESSION['user_id'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Lease Renewal Request</title>
    <style>
        .container {
            max-width: 600px;
            margin: 2rem auto;
            padding: 1rem;
            border: 1px solid #ccc;
            border-radius: 8px;
            font-family: Arial, sans-serif;
        }
        .message {
            margin-bottom: 1rem;
            padding: 0.5rem;
            border-radius: 4px;
            background-color: #d4edda;
            color: #155724;
        }
        label {
            display: block;
            margin-top: 1rem;
            font-weight: bold;
        }
        input[type="date"], input[type="hidden"] {
            width: 100%;
            padding: 0.5rem;
            margin-top: 0.25rem;
            box-sizing: border-box;
        }
        button {
            margin-top: 1.5rem;
            padding: 0.75rem 1.5rem;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }
        button:hover {
            background-color: #0056b3;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Lease Renewal Request</h1>
        <?php if ($message): ?>
            <div class="message"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <form action="" method="post">
            <!-- Display tenant_id automatically -->
            <input type="hidden" id="tenant_id" name="tenant_id" value="<?php echo htmlspecialchars($tenant_id); ?>" readonly />
            <label for="renewal_date">Desired Renewal Date:</label>
            <input type="date" id="renewal_date" name="renewal_date" required />
            <button type="submit">Submit Request</button>
        </form>
    </div>
</body>
</html>
