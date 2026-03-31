<?php
/**
 * Mobile Optimization Script (PHP), ported from mobile_optimize.py.
 * Optimizes HTML files for mobile devices.
 */

function optimize_html($file_path) {
    if (!file_exists($file_path)) return;
    
    $content = file_get_contents($file_path);

    // Calculate relative path to root for IT.drawio (1).html
    $file_norm = str_replace('\\', '/', $file_path);
    $depth = substr_count(ltrim($file_norm, './'), '/');
    $rel_path = str_repeat('../', $depth) . 'IT.drawio (1).html';

    // 1. Clean up old navigation bars and styles from previous scripts
    $content = preg_replace('/<div class="nav-container">.*?<\/div>/s', '', $content);
    $content = preg_replace('/<style>\s*\/\*\s*Modern Glassmorphism Navigation Bar\s*\*\/.*?<\/style>/s', '', $content);
    $content = preg_replace('/<style>\s*\/\*\s*Navigation Bar Styling\s*\*\/.*?<\/style>/s', '', $content);
    
    // 1.1 Special Cleanup for previous double-optimizations
    $content = str_replace('grid-cols-1 md:grid-cols-1 md:grid-cols-', 'grid-cols-1 md:grid-cols-', $content);
    $content = str_replace('flex-col md:flex-col md:flex-row', 'flex-col md:flex-row', $content);

    // 2. Inject Meta Viewport if missing or incomplete
    if (strpos($content, '<meta name="viewport"') === false) {
        $viewport_tag = '<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">';
        if (strpos($content, '<head>') !== false) {
            $content = str_replace('<head>', "<head>\n    $viewport_tag", $content);
        }
    }

    // 3. Inject CSS and JS links
    $css_link = '    <link rel="stylesheet" href="mobile-opt.css">';
    $js_link = '    <script src="mobile-opt.js" defer></script>';
    
    if (strpos($content, '</head>') !== false) {
        if (strpos($content, 'mobile-opt.css') === false) {
            $content = str_replace('</head>', "$css_link\n</head>", $content);
        }
        if (strpos($content, 'mobile-opt.js') === false) {
            $content = str_replace('</head>', "$js_link\n</head>", $content);
        }
    }

    // 4. Inject Mobile Header (Hamburger Menu) only if no hamburger exists
    $mobile_header = '
    <header class="mobile-header">
        <div class="flex items-center gap-3">
            <button id="mobile-menu-btn-injected" class="p-2 text-slate-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <span class="font-bold text-sm tracking-tight text-slate-800 uppercase">I Lit My Sport</span>
        </div>
        <div class="flex gap-2">
             <a href="' . $rel_path . '" class="p-2 text-blue-600">🏠</a>
        </div>
    </header>
    <div id="sidebar-backdrop-injected" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[999] hidden"></div>
';
    
    if (strpos($content, '<body>') !== false && strpos($content, 'mobile-header') === false && strpos($content, 'mobile-menu-btn') === false) {
        $content = str_replace('<body>', "<body>\n$mobile_header", $content);
    }

    // 5. Transform Tailwind Layouts (Multi-column to Single-column)
    // Avoid double application by checking for 'md:' prefix
    $content = preg_replace('/(?<!md:)grid-cols-([2-9])/', 'grid-cols-1 md:grid-cols-$1', $content);
    // Replaces flex-row with responsive versions, avoiding double application
    $content = preg_replace('/(?<!md:)flex-row/', 'flex-col md:flex-row', $content);
    
    // 6. Ensure mxGraph diagrams are responsive (Handling escaped quotes correctly)
    if (strpos($content, 'class="mxgraph"') !== false) {
        // First, clean up ANY previous broken injections from the last run
        $content = preg_replace('/,?("resize":true|"fit":true|"resize":true,"fit":true)}/', '}', $content);
        $content = preg_replace('/,?(&quot;resize&quot;:true|&quot;fit&quot;:true|&quot;resize&quot;:true,&quot;fit&quot;:true)}/', '}', $content);

        $add_resize = function($match) {
            $json_str = $match[1];
            // Only add if not already there (check both literal and escaped)
            if (strpos($json_str, 'resize') === false) {
                // We use &quot; to be safe within the HTML attribute
                $json_str = rtrim($json_str, '}') . ',&quot;resize&quot;:true,&quot;fit&quot;:true}';
            }
            return 'data-mxgraph="' . $json_str . '"';
        };
            
        $content = preg_replace_callback('/data-mxgraph="({.*?})"/', $add_resize, $content);
    }

    // 7. Add priority class to known training elements
    $content = preg_replace('/(?i)(training|learning|step)/', '$1', $content); // Placeholder for more complex logic

    file_put_contents($file_path, $content);
}

function main() {
    $it = new RecursiveDirectoryIterator('.');
    $it = new RecursiveIteratorIterator($it);
    $count = 0;
    foreach ($it as $fileinfo) {
        if ($fileinfo->isDir() || $fileinfo->getExtension() !== 'html') continue;
        
        $file = $fileinfo->getPathname();
        if (strpos($file, 'node_modules') !== false) continue;
        
        echo "Optimizing $file...\n";
        optimize_html($file);
        $count++;
    }
    echo "Finished optimizing $count files for mobile.\n";
}

if (php_sapi_name() === 'cli' || isset($_GET['run'])) {
    main();
} else {
    echo "<h1>Mobile Optimization (PHP Script)</h1>";
    echo "<p>This script is designed to be run from the command line.</p>";
}
?>
