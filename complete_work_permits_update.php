<!DOCTYPE html>
<html>
<head>
    <title>Complete Work Permits Table Update - XentroMall</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .success { color: #10b981; background: #ecfdf5; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .error { color: #ef4444; background: #fef2f2; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .warning { color: #f59e0b; background: #fffbeb; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .info { color: #3b82f6; background: #eff6ff; padding: 10px; border-radius: 5px; margin: 10px 0; }
        .btn { background: #10b981; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; display: inline-block; margin: 10px 5px; }
        .btn:hover { background: #059669; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 8px; border: 1px solid #ddd; text-align: left; }
        th { background: #f3f4f6; font-weight: bold; }
        .code { background: #f8f9fa; padding: 15px; border-radius: 5px; font-family: monospace; margin: 10px 0; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Complete Work Permits Table Update</h1>
        <p>This will ensure your work_permits table has all required columns for the admin management system.</p>
        
        <?php
        require 'config.php';
        
        try {
            echo "<h2>📋 Current Table Structure Analysis...</h2>";
            
            // Get current table structure
            $stmt = $pdo->query("SHOW COLUMNS FROM work_permits");
            $existingColumns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo "<div class='info'>📊 Found " . count($existingColumns) . " existing columns</div>";
            
            // Define the complete table structure we want
            $requiredColumns = [
                'permit_no' => 'VARCHAR(50) NOT NULL PRIMARY KEY',
                'date_filed' => 'DATE NOT NULL',
                'tenant_name' => 'VARCHAR(255) NOT NULL',
                'stall_number' => 'VARCHAR(50)',
                'scope_of_work' => 'TEXT NOT NULL',
                'permit_valid_from' => 'DATE',
                'permit_valid_to' => 'DATE', 
                'time_from' => 'TIME',
                'time_to' => 'TIME',
                'security_posting' => 'TINYINT(1) DEFAULT 0',
                'rate_security' => 'DECIMAL(10,2)',
                'charge_security' => 'VARCHAR(20)',
                'janitorial_deployment' => 'TINYINT(1) DEFAULT 0',
                'rate_janitorial' => 'DECIMAL(10,2)',
                'charge_janitorial' => 'VARCHAR(20)',
                'maintenance' => 'TINYINT(1) DEFAULT 0',
                'rate_maintenance' => 'DECIMAL(10,2)',
                'charge_maintenance' => 'VARCHAR(20)',
                'personnel' => 'TEXT NOT NULL',
                'status' => 'VARCHAR(50) DEFAULT \'pending\'',
                'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
            ];
            
            // Check which columns exist
            $existingColumnNames = array_column($existingColumns, 'Field');
            $missingColumns = [];
            
            foreach ($requiredColumns as $columnName => $definition) {
                if (!in_array($columnName, $existingColumnNames)) {
                    $missingColumns[$columnName] = $definition;
                }
            }
            
            echo "<h3>🔍 Analysis Results:</h3>";
            echo "<div class='info'>✅ Existing columns: " . implode(', ', $existingColumnNames) . "</div>";
            
            if (!empty($missingColumns)) {
                echo "<div class='warning'>⚠️ Missing columns: " . implode(', ', array_keys($missingColumns)) . "</div>";
                
                echo "<h3>🔧 Adding Missing Columns...</h3>";
                
                foreach ($missingColumns as $columnName => $definition) {
                    try {
                        // Determine the position for the new column
                        $afterColumn = '';
                        switch ($columnName) {
                            case 'stall_number':
                                $afterColumn = 'AFTER tenant_name';
                                break;
                            case 'permit_valid_from':
                                $afterColumn = 'AFTER scope_of_work';
                                break;
                            case 'permit_valid_to':
                                $afterColumn = 'AFTER permit_valid_from';
                                break;
                            case 'time_from':
                                $afterColumn = 'AFTER permit_valid_to';
                                break;
                            case 'time_to':
                                $afterColumn = 'AFTER time_from';
                                break;
                            case 'status':
                                $afterColumn = 'AFTER personnel';
                                break;
                            case 'updated_at':
                                $afterColumn = 'AFTER created_at';
                                break;
                            default:
                                $afterColumn = '';
                        }
                        
                        $sql = "ALTER TABLE work_permits ADD COLUMN $columnName $definition $afterColumn";
                        $pdo->exec($sql);
                        echo "<div class='success'>✅ Added column: $columnName</div>";
                        
                    } catch (PDOException $e) {
                        echo "<div class='error'>❌ Error adding $columnName: " . $e->getMessage() . "</div>";
                    }
                }
            } else {
                echo "<div class='success'>✅ All required columns already exist!</div>";
            }
            
            // Update permit_no to VARCHAR and ensure it's primary key
            try {
                echo "<h3>🔧 Updating Primary Key...</h3>";
                
                // Check if permit_no is already VARCHAR
                $checkType = $pdo->query("SHOW COLUMNS FROM work_permits WHERE Field = 'permit_no'");
                $permitNoInfo = $checkType->fetch(PDO::FETCH_ASSOC);
                
                if (strpos(strtolower($permitNoInfo['Type']), 'varchar') === false) {
                    $pdo->exec("ALTER TABLE work_permits MODIFY COLUMN permit_no VARCHAR(50) NOT NULL");
                    echo "<div class='success'>✅ Updated permit_no to VARCHAR(50)</div>";
                } else {
                    echo "<div class='info'>ℹ️ permit_no is already VARCHAR</div>";
                }
                
            } catch (PDOException $e) {
                echo "<div class='warning'>⚠️ Primary key update: " . $e->getMessage() . "</div>";
            }
            
            echo "<h2>🎉 Update Process Completed!</h2>";
            echo "<div class='success'>Your work_permits table is now ready for the admin management system.</div>";
            
        } catch (PDOException $e) {
            echo "<div class='error'>❌ Database connection error: " . $e->getMessage() . "</div>";
        }
        ?>
        
        <hr>
        <h3>📊 Final Table Structure:</h3>
        <?php
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM work_permits");
            $columns = $stmt->fetchAll();
            
            echo "<table>";
            echo "<tr><th>Column Name</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
            
            foreach ($columns as $col) {
                echo "<tr>";
                echo "<td><strong>" . htmlspecialchars($col['Field']) . "</strong></td>";
                echo "<td>" . htmlspecialchars($col['Type']) . "</td>";
                echo "<td>" . htmlspecialchars($col['Null']) . "</td>";
                echo "<td>" . htmlspecialchars($col['Key']) . "</td>";
                echo "<td>" . htmlspecialchars($col['Default'] ?? 'NULL') . "</td>";
                echo "<td>" . htmlspecialchars($col['Extra']) . "</td>";
                echo "</tr>";
            }
            echo "</table>";
            
            echo "<div class='info'>📈 Total columns: " . count($columns) . "</div>";
            
        } catch (PDOException $e) {
            echo "<div class='error'>Could not show table structure: " . $e->getMessage() . "</div>";
        }
        ?>
        
        <hr>
        <h3>🚀 Next Steps:</h3>
        <a href="admin_work_permits.php" class="btn">📋 Go to Work Permits Management</a>
        <a href="work_permit_form.php" class="btn">📝 Test Work Permit Form</a>
        <a href="admin_dashboard.php" class="btn">🏠 Back to Admin Dashboard</a>
        
        <hr>
        <h3>📋 Complete SQL Schema (for reference):</h3>
        <div class="code">
CREATE TABLE IF NOT EXISTS `work_permits` (
  `permit_no` VARCHAR(50) NOT NULL PRIMARY KEY,
  `date_filed` DATE NOT NULL,
  `tenant_name` VARCHAR(255) NOT NULL,
  `stall_number` VARCHAR(50),
  `scope_of_work` TEXT NOT NULL,
  `permit_valid_from` DATE,
  `permit_valid_to` DATE,
  `time_from` TIME,
  `time_to` TIME,
  `security_posting` TINYINT(1) DEFAULT 0,
  `rate_security` DECIMAL(10,2),
  `charge_security` VARCHAR(20),
  `janitorial_deployment` TINYINT(1) DEFAULT 0,
  `rate_janitorial` DECIMAL(10,2),
  `charge_janitorial` VARCHAR(20),
  `maintenance` TINYINT(1) DEFAULT 0,
  `rate_maintenance` DECIMAL(10,2),
  `charge_maintenance` VARCHAR(20),
  `personnel` TEXT NOT NULL,
  `status` VARCHAR(50) DEFAULT 'pending',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
        </div>
        
        <div class="info">
            <strong>🎯 What this update provides:</strong><br>
            ✅ All original columns preserved<br>
            ✅ New admin management columns added<br>
            ✅ Proper data types and constraints<br>
            ✅ Default values for status and timestamps<br>
            ✅ Compatible with both tenant and admin interfaces
        </div>
    </div>
</body>
</html>