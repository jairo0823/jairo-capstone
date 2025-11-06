<?php
require 'config.php';

try {
    // Read the SQL file
    $sql = file_get_contents('update_work_permits_table.sql');
    
    // Split into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    
    foreach ($statements as $statement) {
        if (!empty($statement) && !str_starts_with($statement, '--')) {
            $pdo->exec($statement);
            echo "Executed: " . substr($statement, 0, 50) . "...\n<br>";
        }
    }
    
    echo "<br><strong>Database update completed successfully!</strong><br>";
    echo "<a href='work_permit_form.php'>Go to Work Permit Form</a>";
    
} catch (PDOException $e) {
    echo "Error updating database: " . $e->getMessage();
}
?>