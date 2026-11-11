<?php
declare(strict_types=1);

$projects_tab_file_map = [
    'manage' => 'manage_projects_tab.php',
    'importer' => 'csv_importer_tab.php',
    'coordination' => 'coordination_tab.php',
    'project-library' => 'project_library_tab.php',
    'setup' => 'parameter_setup_tab.php',
    'entry' => 'data_entry_tab.php',
    'explorer' => 'data_explorer_tab.php',
    'live-registry' => 'live_registry_tab.php',
    'it-view' => 'it_view_tab.php',
];

$projects_role_directory_candidates = [];
switch ((string) ($projects_effective_role ?? 'specialist')) {
    case 'centre_head':
        $projects_role_directory_candidates[] = __DIR__ . '/../../../projects/centre_head_projects_files';
        break;
    case 'it_support':
        $projects_role_directory_candidates[] = __DIR__ . '/../../../projects/it_projects_files';
        break;
    case 'hod':
        $projects_role_directory_candidates[] = __DIR__ . '/../../../projects/hod_projects_files';
        break;
    default:
        $projects_role_directory_candidates[] = __DIR__ . '/../../../projects/specialist_projects_files';
        break;
}

$projects_role_directory_candidates[] = __DIR__ . '/../../../projects/shared_projects_files';
?>
<div id="tab-contents" class="mt-6">
    <?php foreach ($projects_tab_catalog as $tab_id => $tab_meta): ?>
        <?php
        if (!isset($projects_visible_tabs[$tab_id])) {
            continue;
        }

        $tab_file = $projects_tab_file_map[$tab_id] ?? '';
        if ($tab_file === '') {
            continue;
        }

        $resolved_file = '';
        foreach ($projects_role_directory_candidates as $candidate_dir) {
            $candidate_file = $candidate_dir . '/' . $tab_file;
            if (is_file($candidate_file)) {
                $resolved_file = $candidate_file;
                break;
            }
        }

        if ($resolved_file === '') {
            continue;
        }

        include $resolved_file;
        ?>
    <?php endforeach; ?>
</div>
