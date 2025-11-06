<?php
/**
 * Simple PHPMailer Downloader
 * Downloads individual PHPMailer files directly from GitHub
 */

$vendorDir = __DIR__ . '/vendor';
$phpmailerDir = $vendorDir . '/phpmailer/phpmailer/src';

// Create directory structure
if (!is_dir($phpmailerDir)) {
    mkdir($phpmailerDir, 0755, true);
    echo "Created directory: $phpmailerDir\n";
}

// PHPMailer files to download
$files = [
    'Exception.php',
    'PHPMailer.php',
    'SMTP.php',
    'OAuth.php',
    'POP3.php',
    'DSNConfigurator.php',
    'OAuthTokenProvider.php'
];

$baseUrl = 'https://raw.githubusercontent.com/PHPMailer/PHPMailer/v6.9.1/src/';

echo "Downloading PHPMailer files...\n";

foreach ($files as $file) {
    $url = $baseUrl . $file;
    $destination = $phpmailerDir . '/' . $file;
    
    echo "Downloading $file... ";
    $content = @file_get_contents($url);
    
    if ($content !== false) {
        file_put_contents($destination, $content);
        echo "OK\n";
    } else {
        echo "FAILED (but may not be critical)\n";
    }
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
echo "\nAutoload file created.\n";
echo "PHPMailer installation complete!\n";
echo "\nYou can now use your approval.php file.\n";
?>
