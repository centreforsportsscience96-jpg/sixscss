<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

project_module_print_assets();

try {
    $pdo = project_module_pdo();
    project_module_ensure_schema($pdo);
    $userId = project_module_user_id();
    if ($userId <= 0) {
        echo '<section class="pj-shell"><div class="pj-alert pj-alert--danger">Access Denied. Please log in first.</div></section>';
        return;
    }
    $view = project_module_detect_view($pdo);

    switch ($view) {
        case 'it':
            include __DIR__ . '/it_ui.php';
            break;
        case 'pm':
            include __DIR__ . '/pm_ui.php';
            break;
        case 'pl':
            require_once __DIR__ . '/pl_ui.php';
            break;
        case 'specialist':
            require_once __DIR__ . '/specialist_ui.php';
            break;
        default:
            echo '<section class="pj-shell"><div class="pj-alert pj-alert--danger">Access Denied. You do not have Project Module access yet. Ask IT or Super Admin to grant PM or PL access for your user account.</div></section>';
            break;
    }
} catch (Throwable $e) {
    echo '<section class="pj-shell"><div class="pj-alert pj-alert--danger">Project Module failed to load: ' . project_module_h($e->getMessage()) . '</div></section>';
}
