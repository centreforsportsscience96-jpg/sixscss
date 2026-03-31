<?php
/**
 * PHP Router for the FINAL folder, replacing app.py (Flask).
 * Serves the default IT.drawio (1).html file if no specific file is requested.
 */

$request_uri = $_SERVER['REQUEST_URI'];
$base_dir = __DIR__;

// Normalize the request to get the relative path
$script_name = $_SERVER['SCRIPT_NAME'];
$base_path = str_replace('index.php', '', $script_name);
$relative_path = str_replace($base_path, '', $request_uri);

// If root or empty, serve the default IT.drawio (1).html
if (empty($relative_path) || $relative_path === '/') {
    $file = 'IT.drawio (1).html';
} else {
    // Basic sanitization and path resolution
    $file = ltrim(urldecode(parse_url($relative_path, PHP_URL_PATH)), '/');
}

$full_path = realpath($base_dir . '/' . $file);

// Ensure the requested file is within the current directory for security
if ($full_path && strpos($full_path, $base_dir) === 0 && is_file($full_path)) {
    $mime_type = 'text/html';
    $extension = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));

    // Simple MIME type map
    $mimes = [
        'html' => 'text/html',
        'htm'  => 'text/html',
        'js'   => 'application/javascript',
        'css'  => 'text/css',
        'png'  => 'image/png',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
    ];

    if (isset($mimes[$extension])) {
        $mime_type = $mimes[$extension];
    }

    header("Content-Type: $mime_type");
    readfile($full_path);
} else {
    // File not found or forbidden
    http_response_code(404);
    echo "<h1>404 Not Found</h1>";
    echo "<p>The requested resource was not found on this server.</p>";
}
?>
