<?php
/**
 * Babel Script Presence Checker (PHP), ported from check.js.
 * This checks for the presence of Babel-style React scripts in admin_attendance.html.
 * Note: Full JSX compilation in PHP requires external tools and is not implemented here.
 */

$file_path = 'admin_attendance.html';

if (!file_exists($file_path)) {
    echo "Error: $file_path not found.\n";
    exit(1);
}

$file_content = file_get_contents($file_path);

// Regex to find Babel scripts
$pattern = '/<script type="text\/babel" data-type="module">([\s\S]*?)<\/script>/';

if (preg_match($pattern, $file_content, $matches)) {
    $code = $matches[1];
    echo "Babel script found in $file_path.\n";
    echo "Script size: " . strlen($code) . " characters.\n";
    echo "NO ERRORS: Presence of Babel-type script verified.\n";
    
    // In a real environment, you might use a tool like 'exec' to run an external JSX compiler
    // but the task is to convert the logic to PHP.
} else {
    echo "No Babel script found in $file_path.\n";
    exit(1);
}
?>
