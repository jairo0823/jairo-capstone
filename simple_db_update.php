<!DOCTYPE html>
<html>
<head>
    <title>Database Update - XentroMall</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .success { color: #10b981; background: #ecfdf5; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .error { color: #ef4444; background: #fef2f2; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .warning { color: #f59e0b; background: #fffbeb; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .btn { background: #10b981; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; margin: 10px 5px; }
        .btn:hover { background: #059669; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 XentroMall Database Update</h1>
        <p>This will add the missing columns to your work_permits table.</p>
        
        <?php
        require 'config.php';
        
        try {
            echo "<h2>📋 Updating work_permits table...</h2>";
            
            // List of columns to add
            $columns = [
                "stall_number VARCHAR(50) AFTER tenant_name",
                "permit_valid_from DATE AFTER scope_of_work", 
                "permit_valid_to DATE AFTER permit_valid_from",
                "time_from TIME AFTER permit_valid_to",
                "time_to TIME AFTER time_from",
                "status VARCHAR(50) DEFAULT 'pending' AFTER personnel",
                "updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at"
            ];
            
            foreach ($columns as $column) {
                $columnName = explode(' ', $column)[0];
                
                try {
                    // Check if column already exists
                    $checkStmt = $pdo->query("SHOW COLUMNS FROM work_permits LIKE '$columnName'");
                    if ($checkStmt->rowCount() > 0) {
                        echo "<div class='warning'>⚠️ Column '$columnName' already exists - skipping</div>";
                        continue;
                    }
                    
                    // Add the column
                    $pdo->exec("ALTER TABLE work_permits ADD COLUMN $column");
                    echo "<div class='success'>✅ Successfully added column: $columnName</div>";
                    
                } catch (PDOException $e) {
                    echo "<div class='error'>❌ Error adding $columnName: " . $e->getMessage() . "</div>";
                }
            }
            
            // Update permit_no to VARCHAR if needed
            try {
                $pdo->exec("ALTER TABLE work_permits MODIFY COLUMN permit_no VARCHAR(50) NOT NULL");
                echo "<div class='success'>✅ Updated permit_no column to VARCHAR</div>";
            } catch (PDOException $e) {
                echo "<div class='warning'>⚠️ permit_no column: " . $e->getMessage() . "</div>";
            }
            
            echo "<h2>🎉 Database update completed!</h2>";
            echo "<p>Your work_permits table now has all the required columns.</p>";
            
        } catch (PDOException $e) {
            echo "<div class='error'>❌ Database connection error: " . $e->getMessage() . "</div>";
        }
        ?>
        
        <hr>
        <h3>🚀 Next Steps:</h3>
        <a href="admin_work_permits.php" class="btn">📋 Go to Work Permits Management</a>
        <a href="admin_dashboard.php" class="btn">🏠 Back to Admin Dashboard</a>
        
        <hr>
        <h3>📊 Current Database Structure:</h3>
        <?php
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM work_permits");
            $columns = $stmt->fetchAll();
            
            echo "<table border='1' style='width:100%; border-collapse: collapse; margin-top: 10px;'>";
            echo "<tr style='background: #f3f4f6;'><th style='padding: 8px;'>Column Name</th><th style='padding: 8px;'>Type</th><th style='padding: 8px;'>Default</th></tr>";
            
            foreach ($columns as $col) {
                echo "<tr>";
                echo "<td style='padding: 8px;'>" . htmlspecialchars($col['Field']) . "</td>";
                echo "<td style='padding: 8px;'>" . htmlspecialchars($col['Type']) . "</td>";
                echo "<td style='padding: 8px;'>" . htmlspecialchars($col['Default'] ?? 'NULL') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
            
        } catch (PDOException $e) {
            echo "<div class='error'>Could not show table structure: " . $e->getMessage() . "</div>";
        }
        ?>
    </div>
</body>
</html>