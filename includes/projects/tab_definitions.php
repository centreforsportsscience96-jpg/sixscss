<?php
declare(strict_types=1);

$projects_role_flags = [
    'is_centre_head' => (bool) ($is_centre_head ?? false),
    'is_it_support' => (bool) ($is_it_support ?? false),
    'is_hod' => (bool) ($is_hod ?? false),
    'is_specialist' => rbac_user_is_specialist_equivalent(),
];

// Roles are labels only; access is granted only by explicit IT-managed permissions.
$projects_effective_role = 'specialist';
if ($projects_role_flags['is_it_support']) {
    $projects_effective_role = 'it_support';
} elseif ($projects_role_flags['is_centre_head']) {
    $projects_effective_role = 'centre_head';
} elseif ($projects_role_flags['is_hod']) {
    $projects_effective_role = 'hod';
}

$projects_tab_catalog = [
    'manage' => ['label' => 'Manage Projects', 'permission' => 'projects_tab_manage'],
    'importer' => ['label' => 'CSV Importer', 'permission' => 'projects_tab_importer'],
    'coordination' => ['label' => 'Coordination', 'permission' => 'projects_tab_coordination'],
    'project-library' => ['label' => 'Project Library', 'permission' => 'projects_tab_project_library'],
    'setup' => ['label' => 'Parameter Setup', 'permission' => 'projects_tab_setup'],
    'entry' => ['label' => 'Data Entry', 'permission' => 'projects_tab_entry'],
    'explorer' => ['label' => 'Data Explorer', 'permission' => 'projects_tab_explorer'],
    'live-registry' => ['label' => 'Live Registry', 'permission' => 'projects_tab_live_registry'],
    'it-view' => ['label' => 'IT View', 'permission' => 'projects_tab_it_view'],
];

$projects_permission_labels = [
    'projects_tab_manage' => 'Projects: Manage tab',
    'projects_tab_importer' => 'Projects: CSV Importer tab',
    'projects_tab_coordination' => 'Projects: Coordination tab',
    'projects_tab_project_library' => 'Projects: Project Library tab',
    'projects_tab_setup' => 'Projects: Parameter Setup tab',
    'projects_tab_entry' => 'Projects: Data Entry tab',
    'projects_tab_explorer' => 'Projects: Data Explorer tab',
    'projects_tab_live_registry' => 'Projects: Live Registry tab',
    'projects_tab_it_view' => 'Projects: IT View tab',
];

$projects_user_permissions = [];
if (isset($conn) && $conn instanceof mysqli && isset($user_id) && $user_id > 0) {
    // Register permissions so IT can grant them from the permission-management UI.
    $permissions_table_exists = $conn->query("SHOW TABLES LIKE 'permissions'");
    if ($permissions_table_exists && $permissions_table_exists->num_rows > 0) {
        foreach ($projects_permission_labels as $permission_name => $permission_label) {
            $esc_name = $conn->real_escape_string($permission_name);
            $esc_label = $conn->real_escape_string($permission_label);
            $conn->query("INSERT IGNORE INTO permissions (name, display_label) VALUES ('{$esc_name}', '{$esc_label}')");
        }
    }

    $user_permissions_table_exists = $conn->query("SHOW TABLES LIKE 'user_permissions'");
    if ($permissions_table_exists && $permissions_table_exists->num_rows > 0
        && $user_permissions_table_exists && $user_permissions_table_exists->num_rows > 0) {
        $perm_stmt = $conn->prepare(
            "SELECT p.name
             FROM user_permissions up
             INNER JOIN permissions p ON p.id = up.permission_id
             WHERE up.user_id = ?"
        );
        if ($perm_stmt) {
            $perm_stmt->bind_param('i', $user_id);
            $perm_stmt->execute();
            $perm_result = $perm_stmt->get_result();
            while ($perm_row = $perm_result->fetch_assoc()) {
                $perm_name = (string) ($perm_row['name'] ?? '');
                if ($perm_name !== '') {
                    $projects_user_permissions[$perm_name] = true;
                }
            }
            $perm_stmt->close();
        }
    }
}

$projects_visible_tabs = [];
foreach ($projects_tab_catalog as $tab_id => $tab_meta) {
    $perm_name = (string) ($tab_meta['permission'] ?? '');
    if ($perm_name !== '' && !empty($projects_user_permissions[$perm_name])) {
        $projects_visible_tabs[$tab_id] = ['label' => $tab_meta['label'], 'permission' => $perm_name];
    }
}

if ($projects_visible_tabs === []) {
    // Backward-compatible fallback for accounts that predate per-tab permissions.
    $legacy_visible_tabs = [
        'coordination' => true,
        'project-library' => true,
        'entry' => true,
        'explorer' => true,
        'live-registry' => true,
    ];

    if ($projects_role_flags['is_centre_head'] || $projects_role_flags['is_it_support']) {
        $legacy_visible_tabs['manage'] = true;
        $legacy_visible_tabs['importer'] = true;
        $legacy_visible_tabs['setup'] = true;
    } elseif ($projects_role_flags['is_hod']) {
        $legacy_visible_tabs['setup'] = true;
    }

    if ($projects_role_flags['is_it_support']) {
        $legacy_visible_tabs['it-view'] = true;
    }

    foreach ($projects_tab_catalog as $tab_id => $tab_meta) {
        if (!empty($legacy_visible_tabs[$tab_id])) {
            $projects_visible_tabs[$tab_id] = [
                'label' => $tab_meta['label'],
                'permission' => (string) ($tab_meta['permission'] ?? ''),
            ];
        }
    }
}

$projects_default_tab = '';
foreach (['coordination', 'manage', 'entry', 'project-library', 'setup', 'explorer', 'live-registry', 'importer', 'it-view'] as $candidate_tab) {
    if (isset($projects_visible_tabs[$candidate_tab])) {
        $projects_default_tab = $candidate_tab;
        break;
    }
}

if ($projects_default_tab === '' && $projects_visible_tabs !== []) {
    $projects_default_tab = (string) array_key_first($projects_visible_tabs);
}
