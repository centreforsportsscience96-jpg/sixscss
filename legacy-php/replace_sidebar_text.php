<?php
$directory = __DIR__;

function processDirectory(string $dir) {
    global $directory;
    $files = scandir($dir);
    
    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        
        $path = $dir . '/' . $file;
        
        if (is_dir($path)) {
            // Ignore hidden directories and vendor/node_modules if any
            if ($file[0] === '.' || $file === 'vendor' || $file === 'node_modules') continue;
            processDirectory($path);
        } else if (is_file($path) && pathinfo($path, PATHINFO_EXTENSION) === 'php') {
            $content = file_get_contents($path);
            
            $count = 0;
            $updatedContent = preg_replace_callback('/<aside[^>]*id="mobile-sidebar"[^>]*>.*?<\/aside>/is', function($matches) {
                // Replace case-insensitively just in case
                return str_ireplace('Sports Science Engine', 'Sports Science Engine', $matches[0]);
            }, $content, -1, $count);
            
            if ($count > 0 && $updatedContent !== $content) {
                file_put_contents($path, $updatedContent);
                echo "Updated: $path\n";
            }
        }
    }
}

// Special check for headers if they are somehow considered "sidebar" or if the user meant globally.
// The user explicitly specified "in the sidebar". 
// But what about files that use different HTML blocks for sidebar? 
// In our survey, they all use `<aside id="mobile-sidebar"...>`.

processDirectory($directory);
echo "Done!\n";
