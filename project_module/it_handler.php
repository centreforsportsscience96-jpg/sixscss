<?php
declare(strict_types=1);
require_once __DIR__ . '/project_bootstrap.php';

$pdo = project_module_pdo();
project_module_ensure_schema($pdo);

$sessionRole = project_module_user_role();
if (!project_module_is_access_admin()) {
    project_module_json([
        'ok' => false,
        'message' => 'Only IT Support or Super Admin users can manage Project Module access. Current role: ' . ($sessionRole !== '' ? $sessionRole : 'Unknown'),
    ], 403);
}

$action = trim((string) ($_POST['action'] ?? ''));
$currentUserId = project_module_user_id();

try {
    if ($currentUserId <= 0) {
        project_module_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
    }

    if (!in_array($action, ['toggle_project_role', 'delete_project'], true)) {
        project_module_json(['ok' => false, 'message' => 'Invalid action.'], 400);
    }

    if ($action === 'delete_project') {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        if ($projectId <= 0) {
            project_module_json(['ok' => false, 'message' => 'Project ID required for deletion.'], 422);
        }
        project_module_delete_project($pdo, $projectId);
        project_module_json(['ok' => true, 'message' => 'Project deleted successfully. Data has been wiped across all dashboards.']);
    }

    $userId = (int) ($_POST['user_id'] ?? 0);
    $isActive = (int) ($_POST['is_active'] ?? 0);
    $roleCode = strtoupper(trim((string) ($_POST['role_code'] ?? 'PM')));

    if ($userId <= 0) {
        project_module_json(['ok' => false, 'message' => 'Select a user before saving access.'], 422);
    }
    if (!in_array($roleCode, ['PM', 'PL'], true)) {
        project_module_json(['ok' => false, 'message' => 'Choose either PM or PL access.'], 422);
    }
    if (!in_array($isActive, [0, 1], true)) {
        project_module_json(['ok' => false, 'message' => 'Invalid access state received.'], 422);
    }
    if (!project_module_user_exists($pdo, $userId)) {
        project_module_json(['ok' => false, 'message' => 'That user record could not be found.'], 404);
    }

    $userStmt = $pdo->prepare('SELECT username, role FROM users WHERE id = :id LIMIT 1');
    $userStmt->execute(['id' => $userId]);
    $targetUser = $userStmt->fetch();
    if (!$targetUser) {
        project_module_json(['ok' => false, 'message' => 'That user record could not be found.'], 404);
    }

    project_module_set_role_active($pdo, $userId, $roleCode, $isActive, $currentUserId);

    $roleLabel = $roleCode === 'PL' ? 'Project Lead' : 'Project Manager';
    $verb = $isActive === 1 ? 'enabled' : 'revoked';
    project_module_json([
        'ok' => true,
        'message' => $roleLabel . ' access ' . $verb . ' for ' . (string) $targetUser['username'] . '.',
    ]);
} catch (Throwable $e) {
    project_module_json(['ok' => false, 'message' => $e->getMessage()], 500);
}
