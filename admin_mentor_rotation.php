<?php
require_once __DIR__ . '/includes/session_init.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super_admin = ($role === 'Super Admin');

if (!$is_super_admin && !rbac_is_super_user_admin_view()) {
    $eff = rbac_session_effective_role();
    header("Location: " . ($eff === 'Admin' ? 'admin_dashboard.php' : 'specialist_dashboard.php'));
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');

require_once __DIR__ . '/includes/mentor_rotation_helper.php';

// Initialize rotation system
mentor_rotation_init($conn);

// Handle manual actions
$action_message = '';
$action_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim($_POST['action'] ?? '');
    
    if ($action === 'rebuild_state') {
        $departments = ['Physiotherapy', 'Strength & Conditioning'];
        $active_mentors = get_active_mentors_by_departments($conn, $departments);
        $result = rebuild_mentor_rotation_state($conn, $active_mentors);
        if ($result['success']) {
            $action_message = $result['message'] . ' - ' . implode(' | ', (array)$result['actions']);
        } else {
            $action_error = $result['message'];
        }
    } elseif ($action === 'manual_reset') {
        $new_pointer = (int)($_POST['mentor_id'] ?? 0);
        if ($new_pointer > 0) {
            if (set_rotation_pointer_manual($conn, $new_pointer)) {
                $action_message = 'Rotation pointer manually set to mentor ID: ' . $new_pointer;
            } else {
                $action_error = 'Failed to set rotation pointer.';
            }
        } else {
            $action_error = 'Invalid mentor ID.';
        }
    }
}

// Get rotation status
$status = get_mentor_rotation_status($conn);
$active_mentors = $status['active_mentors'] ?? [];
$state = $status['state'] ?? [];
$recent = $status['recent_allocations'] ?? [];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mentor Auto-Rotation Dashboard | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .status-badge { @apply inline-block px-3 py-1 rounded-full text-xs font-semibold; }
        .status-active { @apply bg-green-100 text-green-800; }
        .status-inactive { @apply bg-gray-100 text-gray-800; }
        .card { @apply bg-white rounded-lg shadow-sm border border-slate-200; }
    </style>
</head>
<body class="bg-slate-50">
    <nav class="bg-white border-b border-slate-200 shadow-sm">
        <div class="max-w-7xl mx-auto px-4 py-4 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-bold text-slate-800">🔄 Mentor Auto-Rotation</h1>
            </div>
            <a href="admin_dashboard.php" class="text-sm font-semibold text-slate-600 hover:text-slate-900">← Back to Dashboard</a>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 py-8">
        <?php if ($action_message): ?>
        <div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg text-green-800 text-sm">
            ✓ <?php echo htmlspecialchars($action_message); ?>
        </div>
        <?php endif; ?>

        <?php if ($action_error): ?>
        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg text-red-800 text-sm">
            ✗ <?php echo htmlspecialchars($action_error); ?>
        </div>
        <?php endif; ?>

        <!-- Current State -->
        <div class="card p-6 mb-6">
            <h2 class="text-xl font-bold text-slate-800 mb-4">📊 Current Rotation State</h2>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-slate-50 p-4 rounded-lg">
                    <p class="text-xs font-semibold text-slate-600 uppercase mb-1">Total Active Mentors</p>
                    <p class="text-3xl font-bold text-slate-800"><?php echo $state['total_active'] ?? 0; ?></p>
                </div>
                <div class="bg-slate-50 p-4 rounded-lg">
                    <p class="text-xs font-semibold text-slate-600 uppercase mb-1">Current Position</p>
                    <p class="text-3xl font-bold text-slate-800"><?php echo ($state['current_pointer'] ?? 0) + 1; ?></p>
                </div>
                <div class="bg-blue-50 p-4 rounded-lg col-span-2">
                    <p class="text-xs font-semibold text-slate-600 uppercase mb-1">Current Mentor (Next Assignment)</p>
                    <p class="text-lg font-bold text-blue-900"><?php echo htmlspecialchars($state['current_mentor_name'] ?? 'N/A'); ?></p>
                    <p class="text-xs text-blue-700 mt-1">ID: <?php echo $state['current_mentor_id'] ?? 'N/A'; ?></p>
                </div>
            </div>
        </div>

        <!-- Active Mentors -->
        <div class="card p-6 mb-6">
            <h2 class="text-xl font-bold text-slate-800 mb-4">👥 Active Mentors (Physio + S&C)</h2>
            <?php if (empty($active_mentors)): ?>
            <p class="text-slate-600 py-4">No active mentors found in Physio or S&C departments.</p>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">#</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">ID</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Name</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Department</th>
                            <th class="px-4 py-3 text-center font-semibold text-slate-700">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $mentor_ids = array_keys($active_mentors);
                        $current_id = $state['current_mentor_id'] ?? 0;
                        foreach ($mentor_ids as $idx => $mentor_id):
                            $mentor = $active_mentors[$mentor_id];
                            $is_current = ($mentor_id === $current_id);
                        ?>
                        <tr class="border-b border-slate-100 hover:bg-slate-50 <?php echo $is_current ? 'bg-blue-50' : ''; ?>">
                            <td class="px-4 py-3 font-semibold text-slate-700"><?php echo $idx + 1; ?><?php if ($is_current) echo ' 👈'; ?></td>
                            <td class="px-4 py-3 text-slate-700"><?php echo $mentor_id; ?></td>
                            <td class="px-4 py-3 font-semibold text-slate-800"><?php echo htmlspecialchars($mentor['name']); ?></td>
                            <td class="px-4 py-3 text-slate-700"><?php echo htmlspecialchars($mentor['department']); ?></td>
                            <td class="px-4 py-3 text-center">
                                <span class="status-badge status-active">Active</span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- Admin Actions -->
        <div class="card p-6 mb-6">
            <h2 class="text-xl font-bold text-slate-800 mb-4">⚙️ Admin Actions</h2>
            <div class="space-y-4">
                <div class="p-4 bg-slate-50 rounded-lg">
                    <p class="text-sm font-semibold text-slate-700 mb-3">Rebuild Rotation State</p>
                    <p class="text-xs text-slate-600 mb-3">Audits current mentors and adjusts rotation if needed (e.g., if a mentor was deactivated).</p>
                    <form method="POST" class="inline">
                        <input type="hidden" name="action" value="rebuild_state">
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition">Rebuild State</button>
                    </form>
                </div>

                <div class="p-4 bg-slate-50 rounded-lg">
                    <p class="text-sm font-semibold text-slate-700 mb-3">Manual Pointer Reset</p>
                    <p class="text-xs text-slate-600 mb-3">Set the rotation pointer to a specific mentor. Next registration will assign the following mentor.</p>
                    <form method="POST" class="flex gap-3">
                        <input type="hidden" name="action" value="manual_reset">
                        <select name="mentor_id" required class="flex-1 px-3 py-2 border border-slate-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">-- Select Mentor --</option>
                            <?php foreach ($active_mentors as $mid => $m): ?>
                            <option value="<?php echo $mid; ?>"><?php echo htmlspecialchars($m['name']); ?> (ID: <?php echo $mid; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-lg transition">Set Pointer</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Recent Allocations -->
        <div class="card p-6">
            <h2 class="text-xl font-bold text-slate-800 mb-4">📋 Recent Allocations</h2>
            <?php if (empty($recent)): ?>
            <p class="text-slate-600 py-4">No allocations yet.</p>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200">
                        <tr>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Timestamp</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Intern</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Assigned Mentor</th>
                            <th class="px-4 py-3 text-left font-semibold text-slate-700">Batch</th>
                            <th class="px-4 py-3 text-center font-semibold text-slate-700">Position</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $allocation): ?>
                        <tr class="border-b border-slate-100 hover:bg-slate-50">
                            <td class="px-4 py-3 text-slate-700 whitespace-nowrap"><?php echo htmlspecialchars(date('M d, H:i', strtotime($allocation['timestamp'] ?? 'now'))); ?></td>
                            <td class="px-4 py-3 font-semibold text-slate-800"><?php echo htmlspecialchars($allocation['intern_name'] ?? 'N/A'); ?></td>
                            <td class="px-4 py-3 text-slate-700"><?php echo htmlspecialchars($allocation['mentor_name'] ?? 'N/A'); ?></td>
                            <td class="px-4 py-3 text-slate-700"><?php echo htmlspecialchars($allocation['batch_month'] ?? 'N/A'); ?></td>
                            <td class="px-4 py-3 text-center text-slate-700"><?php echo ($allocation['pointer_position'] ?? 0) + 1; ?>/<?php echo $allocation['active_mentor_count'] ?? 'N/A'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
