<?php
/**
 * Navigation Injection Script (PHP), ported from script.py.
 * Injects glassmorphism navigation and styles into HTML files.
 */

$style_injection = '
    <style>
        /* Modern Glassmorphism Navigation Bar */
        .nav-container {
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1000;
            display: flex;
            gap: 15px;
            font-family: \'Inter\', \'Segoe UI\', Tahoma, Geneva, Verdana, sans-serif;
        }

        .nav-btn {
            padding: 10px 20px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 8px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05), inset 0 1px 0 rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.1);
        }

        .home-btn {
            background: linear-gradient(135deg, rgba(0, 123, 255, 0.85), rgba(0, 86, 179, 0.85));
        }

        .home-btn:hover {
            background: linear-gradient(135deg, rgba(0, 123, 255, 1), rgba(0, 86, 179, 1));
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(0, 123, 255, 0.3);
        }

        .back-btn {
            background: linear-gradient(135deg, rgba(108, 117, 125, 0.85), rgba(90, 98, 104, 0.85));
        }

        .back-btn:hover {
            background: linear-gradient(135deg, rgba(108, 117, 125, 1), rgba(90, 98, 104, 1));
            transform: translateY(-2px);
            box-shadow: 0 8px 15px rgba(108, 117, 125, 0.3);
        }

        .btn-icon {
            margin-right: 8px;
            font-size: 1.2em;
        }

        /* Image Styling */
        img {
            max-width: 100%;
            height: auto;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.12);
            object-fit: cover;
            display: block;
            margin: 20px auto;
            transition: transform 0.3s ease;
        }

        img:hover {
            transform: scale(1.02);
        }
    </style>
';

$nav_injection_template = '
    <div class="nav-container">
        <button onclick="window.history.back()" class="nav-btn back-btn">
            <span class="btn-icon">←</span> Back
        </button>

        <a href="IT.drawio (1).html" class="nav-btn home-btn">
            <span class="btn-icon">🏠</span> Home
        </a>
    </div>
';

function main($style_injection, $nav_injection_template) {
    $it = new RecursiveDirectoryIterator('.');
    $it = new RecursiveIteratorIterator($it);
    // Filter for .html files (using a RegexIterator on the path)
    $count = 0;
    foreach ($it as $fileinfo) {
        if ($fileinfo->isDir() || $fileinfo->getExtension() !== 'html') continue;
        
        $file = $fileinfo->getPathname();
        // Normalize slashes
        $file = str_replace('\\', '/', $file);
        
        // Skip node_modules
        if (strpos($file, 'node_modules') !== false) continue;

        $content = file_get_contents($file);
        
        // Calculate relative path to root for IT.drawio (1).html
        // Path is like './subdir/file.html' or './file.html'
        $depth = substr_count(ltrim($file, './'), '/');
        $rel_path = str_repeat('../', $depth) . 'IT.drawio (1).html';
        
        $nav_injection = str_replace('IT.drawio (1).html', $rel_path, $nav_injection_template);

        // Remove existing nav-container if it's there
        $content = preg_replace('/<div class="nav-container">.*?<\/div>/s', '', $content);
        $content = preg_replace('/<style>\s*\/\*\s*Navigation Bar Styling\s*\*\/.*?<\/style>/s', '', $content);
        $content = preg_replace('/<style>\s*\/\*\s*Modern Glassmorphism Navigation Bar\s*\*\/.*?<\/style>/s', '', $content);

        if (strpos($content, '</head>') !== false) {
            $content = str_replace('</head>', $style_injection . "\n</head>", $content);
        } elseif (strpos($content, '<body>') !== false) {
            $content = str_replace('<body>', "<head>\n" . $style_injection . "\n</head>\n<body>", $content);
        }
        
        $content = str_replace('<body>', "<body>\n" . $nav_injection, $content);

        file_put_contents($file, $content);
        echo "Processed $file.\n";
        $count++;
    }
    echo "Finished processing $count HTML files.\n";
}

if (php_sapi_name() === 'cli' || isset($_GET['run'])) {
    main($style_injection, $nav_injection_template);
} else {
    echo "<h1>Navigation Styling (PHP Script)</h1>";
    echo "<p>This script is designed to be run from the command line.</p>";
}
?>
