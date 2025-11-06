<?php
/**
 * PHPMailer Installation Script
 * This script downloads and installs PHPMailer manually
 */

$vendorDir = __DIR__ . '/vendor';
$phpmailerDir = $vendorDir . '/phpmailer/phpmailer';

// Create vendor directory structure
if (!is_dir($phpmailerDir)) {
    mkdir($phpmailerDir, 0755, true);
}

echo "Downloading PHPMailer...\n";

// Download PHPMailer from GitHub
$zipUrl = 'https://github.com/PHPMailer/PHPMailer/archive/refs/tags/v6.9.1.zip';
$zipFile = $vendorDir . '/phpmailer.zip';

// Download the file
$zipContent = file_get_contents($zipUrl);
if ($zipContent === false) {
    die("Failed to download PHPMailer. Please check your internet connection.\n");
}

file_put_contents($zipFile, $zipContent);
echo "Downloaded PHPMailer archive.\n";

// Extract the ZIP file
$zip = new ZipArchive;
if ($zip->open($zipFile) === TRUE) {
    $zip->extractTo($vendorDir);
    $zip->close();
    echo "Extracted PHPMailer.\n";
    
    // Move files to correct location
    $extractedDir = $vendorDir . '/PHPMailer-6.9.1';
    if (is_dir($extractedDir)) {
        // Copy src directory
        $srcDir = $extractedDir . '/src';
        $destDir = $phpmailerDir . '/src';
        
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }
        
        // Copy all files from src
        $files = scandir($srcDir);
        foreach ($files as $file) {
            if ($file != '.' && $file != '..') {
                copy($srcDir . '/' . $file, $destDir . '/' . $file);
            }
        }
        
        // Clean up
        unlink($zipFile);
        
        // Remove extracted directory
        function deleteDirectory($dir) {
            if (!is_dir($dir)) return;
            $files = array_diff(scandir($dir), ['.', '..']);
            foreach ($files as $file) {
                $path = $dir . '/' . $file;
                is_dir($path) ? deleteDirectory($path) : unlink($path);
            }
            rmdir($dir);
        }
        deleteDirectory($extractedDir);
        
        echo "PHPMailer installed successfully!\n";
        echo "Location: $phpmailerDir/src\n";
    }
} else {
    die("Failed to extract PHPMailer archive.\n");
}

// Create autoload.php
$autoloadContent = <<<'PHP'
<?php
// Composer autoload for PHPMailer

spl_autoload_register(function ($class) {
    // Project-specific namespace prefix
    $prefix = 'PHPMailer\\PHPMailer\\';
    
    // Base directory for the namespace prefix
    $base_dir = __DIR__ . '/phpmailer/phpmailer/src/';
    
    // Does the class use the namespace prefix?
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        // No, move to the next registered autoloader
        return;
    }
    
    // Get the relative class name
    $relative_class = substr($class, $len);
    
    // Replace the namespace prefix with the base directory, replace namespace
    // separators with directory separators in the relative class name, append
    // with .php
    $file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';
    
    // If the file exists, require it
    if (file_exists($file)) {
        require $file;
    }
});
PHP;

file_put_contents($vendorDir . '/autoload.php', $autoloadContent);
echo "Autoload file created.\n";
echo "\nInstallation complete! You can now use PHPMailer in your project.\n";
?>
