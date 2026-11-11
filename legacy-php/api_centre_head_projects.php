<?php
require_once __DIR__ . '/includes/session_init.php';

// Security Check - Dedicated Centre Head Projects API access
if (!rbac_has_centre_head_dashboard()) {
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

require __DIR__ . '/includes/projects_api_core.php';
