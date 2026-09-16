<?php
require_once __DIR__ . '/includes/session_init.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$effective = rbac_session_effective_role();
$user_id = (int)($_SESSION['user_id'] ?? 0);

// Only specific roles allowed as per user request
if (!in_array($effective, ['Super Admin', 'IT Support', 'Director'], true)) {
    // If not one of these, maybe redirect back or show error
    header('Location: admin_dashboard.php');
    exit;
}

$servername = 'localhost';
$db_user = 'ilitmysport_admin';
$db_pass = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $db_user, $db_pass, $dbname);
if ($conn->connect_error) {
    die('Database Connection Failed.');
}

// Action Handlers (Return from my items)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    $flash = '';

    if ($action === 'return_my_item') {
        $aid = (int)($_POST['assignment_id'] ?? 0);
        if ($aid > 0) {
            $conn->begin_transaction();
            try {
                $sel = $conn->prepare('
                    SELECT a.item_id, a.quantity, i.category, i.type 
                    FROM frontdesk_inventory_assignments a 
                    INNER JOIN frontdesk_inventory_items i ON i.id = a.item_id 
                    WHERE a.id = ? AND a.specialist_user_id = ? AND a.returned_at IS NULL LIMIT 1');
                $sel->bind_param('ii', $aid, $user_id);
                $sel->execute();
                $rsel = $sel->get_result();
                $row_a = $rsel ? $rsel->fetch_assoc() : null;
                $sel->close();

                if (!$row_a) throw new RuntimeException('gone');

                $is_consumable = (
                    strcasecmp(trim($row_a['category'] ?? ''), 'Consumable') === 0 ||
                    strcasecmp(trim($row_a['type'] ?? ''), 'Consumable') === 0 ||
                    stripos($row_a['category'] ?? '', 'consumable') !== false ||
                    stripos($row_a['type'] ?? '', 'consumable') !== false
                );
                if ($is_consumable) {
                    throw new RuntimeException('consumable');
                }

                $iid = (int)$row_a['item_id'];
                $qback = (int)$row_a['quantity'];

                $up_ret = $conn->prepare('UPDATE frontdesk_inventory_assignments SET returned_at = NOW() WHERE id = ?');
                $up_ret->bind_param('i', $aid);
                $up_ret->execute();
                $up_ret->close();

                $up_stock = $conn->prepare('UPDATE frontdesk_inventory_items SET remaining_quantity = remaining_quantity + ?, returned_quantity = returned_quantity + ?, updated_at = NOW() WHERE id = ?');
                $up_stock->bind_param('iii', $qback, $qback, $iid);
                $up_stock->execute();
                $up_stock->close();

                $conn->commit();
                $flash = 'returned';
            } catch (Throwable $e) {
                $conn->rollback();
                $flash = ($e->getMessage() === 'consumable') ? 'error_consumable' : 'error';
            }
        }
    }

    header('Location: user_inventory.php' . ($flash !== '' ? '?msg=' . $flash : ''));
    exit;
}

$msg = trim((string)($_GET['msg'] ?? ''));

// Fetch Items Issued to ME
$my_items = [];
$my_res = $conn->query("
    SELECT a.*, i.name AS item_name, i.category, i.type
    FROM frontdesk_inventory_assignments a
    INNER JOIN frontdesk_inventory_items i ON i.id = a.item_id
    WHERE a.specialist_user_id = $user_id AND a.returned_at IS NULL
    ORDER BY a.assigned_at DESC
");
if ($my_res) {
    while ($r = $my_res->fetch_assoc()) $my_items[] = $r;
}

// Fetch ALL Inventory Items
$all_items = [];
$res = $conn->query("SELECT * FROM frontdesk_inventory_items ORDER BY name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) $all_items[] = $row;
}

// Fetch ALL Issued Items (Global)
$all_assignments = [];
$oa_res = $conn->query("
    SELECT a.*, i.name AS item_name,
           u.id AS user_id,
           COALESCE(NULLIF(TRIM(u.full_name),''), u.username) AS user_display_name
    FROM frontdesk_inventory_assignments a
    INNER JOIN frontdesk_inventory_items i ON i.id = a.item_id
    INNER JOIN users u ON u.id = a.specialist_user_id
    WHERE a.returned_at IS NULL
    ORDER BY a.assigned_at DESC
");
if ($oa_res) {
    while ($oa = $oa_res->fetch_assoc()) $all_assignments[] = $oa;
}

$nav_active = 'inventory';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory — Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        .card { background: white; border-radius: 1.5rem; border: 1px solid #f1f5f9; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); }
        .tab-btn { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .tab-btn.active { color: #2563eb; background: #eff6ff; border-color: #bfdbfe; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    
    <?php 
    $nav_active = 'inventory';
    $it_nav_active = 'inventory'; // for it_sidebar.php
    
    if ($effective === 'IT Support') {
        include __DIR__ . '/includes/it_sidebar.php';
    } elseif ($effective === 'Super Admin') {
        include __DIR__ . '/includes/super_admin_sidebar.php';
    } elseif ($effective === 'Director') {
        include __DIR__ . '/includes/director_sidebar.php';
    } else {
        include __DIR__ . '/includes/admin_sidebar.php';
    }
    ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Inventory';
        $it_header_subtitle = 'Manage and track your issued items and global inventory.';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto custom-scrollbar p-6 lg:p-10 relative">
            <div class="fixed top-0 right-0 w-96 h-96 bg-blue-50/50 rounded-full blur-3xl -z-10 -mr-48 -mt-48"></div>
            
            <div class="max-w-7xl mx-auto">
                <!-- Alerts -->
                <?php if ($msg !== ''): ?>
                <div class="mb-6 animate-in slide-in-from-top duration-300">
                    <?php if ($msg === 'returned'): ?>
                        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm font-bold text-sm">
                            <svg class="w-5 h-5 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <span>Item has been successfully returned to inventory.</span>
                        </div>
                    <?php elseif ($msg === 'error_consumable'): ?>
                        <div class="bg-red-50 border border-red-200 text-red-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm font-bold text-sm">
                            <svg class="w-5 h-5 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Error: Consumable items cannot be returned once issued.</span>
                        </div>
                    <?php elseif ($msg === 'error'): ?>
                        <div class="bg-red-50 border border-red-200 text-red-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm font-bold text-sm">
                            <svg class="w-5 h-5 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Error: Failed to process item return.</span>
                        </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            <!-- Tabs Navigation -->
            <div class="flex gap-2 p-1.5 bg-slate-100 rounded-2xl mb-8 w-fit">
                <button onclick="switchTab('my-items')" id="tab-my-items" class="tab-btn active px-6 py-2.5 rounded-xl text-sm font-bold border border-transparent shadow-sm">
                    Items Issued to You
                </button>
                <button onclick="switchTab('inventory-items')" id="tab-inventory-items" class="tab-btn px-6 py-2.5 rounded-xl text-sm font-bold border border-transparent text-slate-500 hover:bg-white/50">
                    Inventory Items
                </button>
            </div>

            <!-- Tab 1: Items Issued to You -->
            <div id="content-my-items" class="tab-content animate-in fade-in slide-in-from-bottom-4 duration-500">
                <div class="card overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h2 class="text-lg font-bold text-[#0a192f]">Your Issued Items</h2>
                        <span class="px-3 py-1 bg-blue-50 text-blue-600 rounded-full text-xs font-bold"><?php echo count($my_items); ?> Active</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead class="bg-slate-50 text-slate-500 text-[10px] uppercase font-bold tracking-wider">
                                <tr>
                                    <th class="px-6 py-4">Item Name</th>
                                    <th class="px-6 py-4">Category / Type</th>
                                    <th class="px-6 py-4">Qty</th>
                                    <th class="px-6 py-4">Issued At</th>
                                    <th class="px-6 py-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (empty($my_items)): ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-10 text-center text-slate-400">No items currently issued to you.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($my_items as $it): 
                                        $is_consumable = (
                                            strcasecmp(trim($it['category'] ?? ''), 'Consumable') === 0 ||
                                            strcasecmp(trim($it['type'] ?? ''), 'Consumable') === 0 ||
                                            stripos($it['category'] ?? '', 'consumable') !== false ||
                                            stripos($it['type'] ?? '', 'consumable') !== false
                                        );
                                    ?>
                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                        <td class="px-6 py-5 font-bold text-slate-800"><?php echo htmlspecialchars($it['item_name']); ?></td>
                                        <td class="px-6 py-5">
                                            <div class="text-xs font-semibold text-slate-600"><?php echo htmlspecialchars($it['category'] ?? '—'); ?></div>
                                            <div class="text-[10px] text-slate-400"><?php echo htmlspecialchars($it['type'] ?? '—'); ?></div>
                                        </td>
                                        <td class="px-6 py-5 font-mono text-sm font-bold"><?php echo $it['quantity']; ?></td>
                                        <td class="px-6 py-5 text-sm text-slate-500"><?php echo date('M j, Y', strtotime($it['assigned_at'])); ?></td>
                                        <td class="px-6 py-5 text-right">
                                            <?php if ($is_consumable): ?>
                                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200/70">
                                                    <svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                                    Not Returnable
                                                </span>
                                            <?php else: ?>
                                                <form method="post" onsubmit="return confirm('Confirm returning this item?');">
                                                    <input type="hidden" name="action" value="return_my_item">
                                                    <input type="hidden" name="assignment_id" value="<?php echo $it['id']; ?>">
                                                    <button type="submit" class="text-blue-600 hover:text-blue-800 font-bold text-xs uppercase tracking-wider">Return Item</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Inventory Items -->
            <div id="content-inventory-items" class="tab-content hidden animate-in fade-in slide-in-from-bottom-4 duration-500">
                <!-- Section A: Inventory Items List -->
                <div class="card overflow-hidden mb-8">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                        <h2 class="text-lg font-bold text-[#0a192f]">Inventory Items List</h2>
                    </div>
                    <div class="overflow-x-auto max-h-[400px] overflow-y-auto custom-scrollbar">
                        <table class="w-full text-left">
                            <thead class="bg-white sticky top-0 z-10 text-slate-500 text-[10px] uppercase font-bold tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="px-6 py-4">Item Name</th>
                                    <th class="px-6 py-4">Category</th>
                                    <th class="px-6 py-4 text-center">Total</th>
                                    <th class="px-6 py-4 text-center text-blue-600">Issued</th>
                                    <th class="px-6 py-4 text-center text-emerald-600">Returned</th>
                                    <th class="px-6 py-4 text-center font-black">Remaining</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($all_items as $it): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="px-6 py-4 font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($it['name']); ?></td>
                                    <td class="px-6 py-4 text-sm text-slate-500"><?php echo htmlspecialchars($it['category'] ?? '—'); ?></td>
                                    <td class="px-6 py-4 text-center text-sm font-bold text-slate-600"><?php echo $it['total_quantity']; ?></td>
                                    <td class="px-6 py-4 text-center text-sm font-bold text-blue-600"><?php echo $it['issued_quantity']; ?></td>
                                    <td class="px-6 py-4 text-center text-sm font-bold text-emerald-600"><?php echo $it['returned_quantity']; ?></td>
                                    <td class="px-6 py-4 text-center text-sm font-black <?php echo $it['remaining_quantity'] <= 5 ? 'text-rose-600' : 'text-slate-900'; ?>"><?php echo $it['remaining_quantity']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Section B: All Issued Items (Global) -->
                <div class="card overflow-hidden">
                    <div class="p-6 border-b border-slate-100 bg-slate-50/50">
                        <h2 class="text-lg font-bold text-[#0a192f]">All Issued Items (History)</h2>
                    </div>
                    <div class="overflow-x-auto max-h-[400px] overflow-y-auto custom-scrollbar">
                        <table class="w-full text-left">
                            <thead class="bg-white sticky top-0 z-10 text-slate-500 text-[10px] uppercase font-bold tracking-wider border-b border-slate-100">
                                <tr>
                                    <th class="px-6 py-4">User</th>
                                    <th class="px-6 py-4">Item Name</th>
                                    <th class="px-6 py-4">Qty</th>
                                    <th class="px-6 py-4">Issued On</th>
                                    <th class="px-6 py-4">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($all_assignments as $oa): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="px-6 py-4">
                                        <div class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($oa['user_display_name']); ?></div>
                                    </td>
                                    <td class="px-6 py-4 font-semibold text-slate-600 text-sm"><?php echo htmlspecialchars($oa['item_name']); ?></td>
                                    <td class="px-6 py-4 font-mono text-sm font-bold"><?php echo $oa['quantity']; ?></td>
                                    <td class="px-6 py-4 text-sm text-slate-500"><?php echo date('M j, Y', strtotime($oa['assigned_at'])); ?></td>
                                    <td class="px-6 py-4">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-blue-100 text-blue-700">Issued</span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        function switchTab(tabId) {
            // Update buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active', 'text-blue-600', 'bg-blue-50', 'border-blue-200');
                btn.classList.add('text-slate-500');
            });
            const activeBtn = document.getElementById('tab-' + tabId);
            activeBtn.classList.add('active');
            activeBtn.classList.remove('text-slate-500');

            // Update content
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });
            document.getElementById('content-' + tabId).classList.remove('hidden');
        }
    </script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>
