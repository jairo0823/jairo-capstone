<?php
/**
 * Clean SQL file from null bytes and invalid characters
 */

$inputFile = 'database_export.sql';
$outputFile = 'database_export_cleaned.sql';

echo "Reading file: $inputFile\n";

// Read the file
$content = file_get_contents($inputFile);

if ($content === false) {
    die("Error: Could not read file $inputFile\n");
}

echo "Original file size: " . strlen($content) . " bytes\n";

// Remove null bytes and other problematic characters
$content = str_replace("\0", '', $content);

// Ensure proper line endings (convert to Unix style, then to system style)
$content = str_replace("\r\n", "\n", $content);
$content = str_replace("\r", "\n", $content);

// Remove any BOM (Byte Order Mark)
$content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

echo "Cleaned file size: " . strlen($content) . " bytes\n";

// Write cleaned content
$result = file_put_contents($outputFile, $content);

if ($result === false) {
    die("Error: Could not write to file $outputFile\n");
}

echo "Success! Cleaned SQL saved to: $outputFile\n";
echo "You can now import $outputFile to your database.\n";
?>
