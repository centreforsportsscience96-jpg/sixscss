<?php
require_once __DIR__ . '/includes/session_init.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$session_role = trim((string)($_SESSION['role'] ?? ''));
if ($session_role === 'Super User' && !rbac_is_super_user_admin_view()) {
    header('Location: super_user_dashboard.php');
    exit;
}

$effective = rbac_session_effective_role();
if ($session_role !== 'Super User' && !rbac_user_is_admin_equivalent($effective) && !in_array($effective, ['Super Admin', 'IT Support', 'Director'], true)) {
    header('Location: login.html');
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

$conn->query("CREATE TABLE IF NOT EXISTS frontdesk_inventory_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    sku VARCHAR(64) NULL DEFAULT NULL,
    category VARCHAR(120) NULL DEFAULT NULL,
    quantity INT NOT NULL DEFAULT 0,
    unit VARCHAR(32) NOT NULL DEFAULT 'pcs',
    reorder_level INT NOT NULL DEFAULT 5,
    location VARCHAR(255) NULL DEFAULT NULL,
    notes TEXT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_active (is_active),
    KEY idx_category (category)
)");

$conn->query("CREATE TABLE IF NOT EXISTS frontdesk_inventory_assignments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_id INT NOT NULL,
    specialist_user_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    assigned_by_user_id INT NULL DEFAULT NULL,
    notes VARCHAR(500) NULL DEFAULT NULL,
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    returned_at TIMESTAMP NULL DEFAULT NULL,
    KEY idx_item (item_id),
    KEY idx_specialist (specialist_user_id),
    KEY idx_open (returned_at)
)");

$cr_ufn = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
if (!$cr_ufn || $cr_ufn->num_rows === 0) {
    $conn->query('ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL DEFAULT NULL');
}

$flash = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    if ($action === 'add') {
        $name = trim((string)($_POST['name'] ?? ''));
        $sku = trim((string)($_POST['sku'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        $unit = trim((string)($_POST['unit'] ?? 'pcs'));
        if ($unit === '') {
            $unit = 'pcs';
        }
        $qty = (int)($_POST['quantity'] ?? 0);
        if ($qty < 0) {
            $qty = 0;
        }
        $reorder = (int)($_POST['reorder_level'] ?? 5);
        if ($reorder < 0) {
            $reorder = 0;
        }
        $location = trim((string)($_POST['location'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        if ($name === '') {
            $flash = 'error_name';
        } else {
            $ins = $conn->prepare('INSERT INTO frontdesk_inventory_items (name, sku, category, quantity, unit, reorder_level, location, notes, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)');
            $sku_bind = $sku !== '' ? $sku : '';
            $ins->bind_param('sssisiss', $name, $sku_bind, $category, $qty, $unit, $reorder, $location, $notes);
            if ($ins->execute()) {
                $flash = 'added';
            } else {
                $flash = 'error_db';
            }
            $ins->close();
        }
    } elseif ($action === 'adjust') {
        $id = (int)($_POST['item_id'] ?? 0);
        $delta = (int)($_POST['delta'] ?? 0);
        if ($id > 0 && $delta !== 0) {
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET quantity = GREATEST(0, quantity + ?), updated_at = NOW() WHERE id = ? AND is_active = 1');
            if ($u) {
                $u->bind_param('ii', $delta, $id);
                $u->execute();
                $u->close();
            }
            $flash = 'adjusted';
        }
    } elseif ($action === 'set_qty') {
        $id = (int)($_POST['item_id'] ?? 0);
        $qty = (int)($_POST['quantity'] ?? 0);
        if ($qty < 0) {
            $qty = 0;
        }
        if ($id > 0) {
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET quantity = ?, updated_at = NOW() WHERE id = ? AND is_active = 1');
            $u->bind_param('ii', $qty, $id);
            if ($u->execute()) {
                $flash = 'updated';
            }
            $u->close();
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['item_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $sku = trim((string)($_POST['sku'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        $unit = trim((string)($_POST['unit'] ?? 'pcs'));
        if ($unit === '') {
            $unit = 'pcs';
        }
        $reorder = (int)($_POST['reorder_level'] ?? 5);
        if ($reorder < 0) {
            $reorder = 0;
        }
        $location = trim((string)($_POST['location'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));
        if ($id > 0 && $name !== '') {
            $sku_bind = $sku !== '' ? $sku : '';
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET name = ?, sku = ?, category = ?, unit = ?, reorder_level = ?, location = ?, notes = ?, updated_at = NOW() WHERE id = ? AND is_active = 1');
            $u->bind_param('ssssissi', $name, $sku_bind, $category, $unit, $reorder, $location, $notes, $id);
            if ($u->execute()) {
                $flash = 'saved';
            }
            $u->close();
        } else {
            $flash = 'error_name';
        }
    } elseif ($action === 'deactivate') {
        $id = (int)($_POST['item_id'] ?? 0);
        if ($id > 0) {
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET is_active = 0, updated_at = NOW() WHERE id = ?');
            $u->bind_param('i', $id);
            $u->execute();
            $u->close();
            $flash = 'archived';
        }
    } elseif ($action === 'reactivate') {
        $id = (int)($_POST['item_id'] ?? 0);
        if ($id > 0) {
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET is_active = 1, updated_at = NOW() WHERE id = ?');
            $u->bind_param('i', $id);
            $u->execute();
            $u->close();
            $flash = 'restored';
        }
    } elseif ($action === 'assign_to_specialist') {
        $item_id = (int)($_POST['assign_item_id'] ?? 0);
        $spec_id = (int)($_POST['specialist_user_id'] ?? 0);
        $assign_qty = (int)($_POST['assign_qty'] ?? 0);
        $assign_notes = trim((string)($_POST['assign_notes'] ?? ''));
        if (strlen($assign_notes) > 500) {
            $assign_notes = substr($assign_notes, 0, 500);
        }
        if ($assign_qty < 1) {
            $flash = 'assign_bad_qty';
        } elseif ($item_id <= 0 || $spec_id <= 0) {
            $flash = 'assign_bad_input';
        } else {
            $chk_spec = $conn->prepare("SELECT id FROM users WHERE id = ? AND role IN ('Specialist', 'Centre Head') LIMIT 1");
            $chk_spec->bind_param('i', $spec_id);
            $chk_spec->execute();
            $rs_spec = $chk_spec->get_result();
            $spec_ok = $rs_spec && $rs_spec->num_rows > 0;
            $chk_spec->close();
            if (!$spec_ok) {
                $flash = 'assign_bad_spec';
            } else {
                $conn->begin_transaction();
                try {
                    $upd = $conn->prepare('UPDATE frontdesk_inventory_items SET quantity = quantity - ?, updated_at = NOW() WHERE id = ? AND is_active = 1 AND quantity >= ?');
                    $upd->bind_param('iii', $assign_qty, $item_id, $assign_qty);
                    $upd->execute();
                    if ($upd->affected_rows !== 1) {
                        $upd->close();
                        throw new RuntimeException('short');
                    }
                    $upd->close();
                    $by_uid = (int)($_SESSION['user_id'] ?? 0);
                    if ($by_uid > 0) {
                        $ins = $conn->prepare('INSERT INTO frontdesk_inventory_assignments (item_id, specialist_user_id, quantity, assigned_by_user_id, notes) VALUES (?, ?, ?, ?, ?)');
                        $ins->bind_param('iiiis', $item_id, $spec_id, $assign_qty, $by_uid, $assign_notes);
                    } else {
                        $ins = $conn->prepare('INSERT INTO frontdesk_inventory_assignments (item_id, specialist_user_id, quantity, notes) VALUES (?, ?, ?, ?)');
                        $ins->bind_param('iiis', $item_id, $spec_id, $assign_qty, $assign_notes);
                    }
                    if (!$ins->execute()) {
                        $ins->close();
                        throw new RuntimeException('insert');
                    }
                    $ins->close();
                    $conn->commit();
                    $flash = 'assigned';
                } catch (Throwable $e) {
                    $conn->rollback();
                    $flash = ($e->getMessage() === 'short') ? 'assign_short' : 'assign_error';
                }
            }
        }
    } elseif ($action === 'return_assignment') {
        $aid = (int)($_POST['assignment_id'] ?? 0);
        if ($aid > 0) {
            $conn->begin_transaction();
            try {
                $sel = $conn->prepare('SELECT item_id, quantity FROM frontdesk_inventory_assignments WHERE id = ? AND returned_at IS NULL LIMIT 1');
                $sel->bind_param('i', $aid);
                $sel->execute();
                $rsel = $sel->get_result();
                $row_a = $rsel ? $rsel->fetch_assoc() : null;
                $sel->close();
                if (!$row_a) {
                    throw new RuntimeException('gone');
                }
                $iid = (int)$row_a['item_id'];
                $qback = (int)$row_a['quantity'];
                $up_ret = $conn->prepare('UPDATE frontdesk_inventory_assignments SET returned_at = NOW() WHERE id = ? AND returned_at IS NULL');
                $up_ret->bind_param('i', $aid);
                $up_ret->execute();
                if ($up_ret->affected_rows !== 1) {
                    $up_ret->close();
                    throw new RuntimeException('gone');
                }
                $up_ret->close();
                $up_stock = $conn->prepare('UPDATE frontdesk_inventory_items SET quantity = quantity + ?, updated_at = NOW() WHERE id = ?');
                $up_stock->bind_param('ii', $qback, $iid);
                $up_stock->execute();
                $up_stock->close();
                $conn->commit();
                $flash = 'returned';
            } catch (Throwable $e) {
                $conn->rollback();
                $flash = 'return_error';
            }
        }
    }

    header('Location: frontdesk_inventory.php' . ($flash !== '' ? ('?msg=' . rawurlencode($flash)) : ''));
    exit;
}

$msg = trim((string)($_GET['msg'] ?? ''));
$show_inactive = isset($_GET['show_inactive']) && $_GET['show_inactive'] === '1';

$items = [];
$sql = 'SELECT id, name, sku, category, quantity, unit, reorder_level, location, notes, is_active, updated_at FROM frontdesk_inventory_items WHERE is_active = ' . ($show_inactive ? '0' : '1') . ' ORDER BY name ASC';
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $items[] = $row;
    }
}

$specialists_for_assign = [];
$sp_sql = "SELECT id, username, COALESCE(NULLIF(TRIM(full_name),''), username) AS display_name FROM users WHERE role IN ('Specialist', 'Centre Head')";
$ac_col = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if ($ac_col && $ac_col->num_rows > 0) {
    $sp_sql .= ' AND COALESCE(active, 1) = 1';
}
$sp_sql .= ' ORDER BY display_name ASC';
$sp_res = $conn->query($sp_sql);
if ($sp_res) {
    while ($sr = $sp_res->fetch_assoc()) {
        $specialists_for_assign[] = $sr;
    }
}

$open_assignments = [];
$oa_res = $conn->query("
    SELECT a.id AS assignment_id, a.quantity, a.assigned_at, a.notes,
           i.id AS item_id, i.name AS item_name, i.unit,
           u.id AS specialist_user_id,
           COALESCE(NULLIF(TRIM(u.full_name),''), u.username) AS specialist_name
    FROM frontdesk_inventory_assignments a
    INNER JOIN frontdesk_inventory_items i ON i.id = a.item_id
    INNER JOIN users u ON u.id = a.specialist_user_id
    WHERE a.returned_at IS NULL
    ORDER BY a.assigned_at DESC
");
if ($oa_res) {
    while ($oa = $oa_res->fetch_assoc()) {
        $open_assignments[] = $oa;
    }
}

$admin_user_id = (int)($_SESSION['user_id'] ?? 0);
$admin_has_internship_coordinator = false;
if ($admin_user_id > 0) {
    $ap = $conn->query('SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = ' . $admin_user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
    if ($ap && $ap->num_rows > 0) {
        $admin_has_internship_coordinator = true;
    }
}

$nav_active = 'inventory';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory — Front Desk | Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php require __DIR__ . '/includes/admin_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center border-b border-white/40">
            <button id="mobile-menu-btn" type="button" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none shrink-0" aria-label="Open menu">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="flex items-center justify-between flex-1 min-w-0 gap-4">
                <div class="min-w-0">
                    <h1 class="text-2xl font-bold text-[#0a192f]">Inventory</h1>
                    <p class="text-slate-500 text-sm mt-1">Track consumables, supplies, and front-desk stock. Add items and adjust quantities.</p>
                </div>
                <a href="admin_dashboard.php" class="hidden sm:inline-flex shrink-0 bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm px-5 py-2 rounded-lg font-medium transition text-sm">← Dashboard</a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 space-y-6">
            <?php if ($msg === 'added'): ?>
                <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl text-sm font-semibold">Item added to inventory.</div>
            <?php elseif ($msg === 'adjusted'): ?>
                <div class="p-4 bg-blue-50 border border-blue-200 text-blue-800 rounded-2xl text-sm font-semibold">Quantity updated.</div>
            <?php elseif ($msg === 'updated' || $msg === 'saved'): ?>
                <div class="p-4 bg-blue-50 border border-blue-200 text-blue-800 rounded-2xl text-sm font-semibold">Changes saved.</div>
            <?php elseif ($msg === 'archived'): ?>
                <div class="p-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-2xl text-sm font-semibold">Item archived.</div>
            <?php elseif ($msg === 'restored'): ?>
                <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl text-sm font-semibold">Item restored to active inventory.</div>
            <?php elseif (in_array($msg, ['error_name', 'error_db'], true)): ?>
                <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-semibold">Could not save. Check the item name and try again.</div>
            <?php elseif ($msg === 'assigned'): ?>
                <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl text-sm font-semibold">Items assigned to the specialist. Stock has been reduced.</div>
            <?php elseif ($msg === 'assign_short'): ?>
                <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-semibold">Not enough quantity in stock for that assignment.</div>
            <?php elseif ($msg === 'assign_bad_qty'): ?>
                <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-semibold">Enter a quantity of at least 1.</div>
            <?php elseif (in_array($msg, ['assign_bad_input', 'assign_bad_spec', 'assign_error'], true)): ?>
                <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-semibold">Assignment failed. Check the specialist and item, then try again.</div>
            <?php elseif ($msg === 'returned'): ?>
                <div class="p-4 bg-blue-50 border border-blue-200 text-blue-800 rounded-2xl text-sm font-semibold">Assignment closed and stock returned to inventory.</div>
            <?php elseif ($msg === 'return_error'): ?>
                <div class="p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-semibold">Could not process return. It may have already been returned.</div>
            <?php endif; ?>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6 md:p-8">
                <h2 class="text-lg font-bold text-[#0a192f] mb-4">Add item</h2>
                <form method="post" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <input type="hidden" name="action" value="add">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Item name <span class="text-red-500">*</span></label>
                        <input required type="text" name="name" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="e.g. Elastic bandage rolls">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Starting quantity</label>
                        <input type="number" name="quantity" value="0" min="0" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Unit</label>
                        <input type="text" name="unit" value="pcs" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="pcs, box, bottle">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">SKU / code</label>
                        <input type="text" name="sku" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="Optional">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Category</label>
                        <input type="text" name="category" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="e.g. Medical supplies">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Reorder alert at</label>
                        <input type="number" name="reorder_level" value="5" min="0" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" title="Highlight when quantity is at or below this level">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Storage location</label>
                        <input type="text" name="location" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="Shelf, room, cabinet">
                    </div>
                    <div class="md:col-span-2 lg:col-span-3">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Notes</label>
                        <textarea name="notes" rows="2" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="Optional"></textarea>
                    </div>
                    <div class="md:col-span-2 lg:col-span-3">
                        <button type="submit" class="px-6 py-3 bg-[#005af5] hover:bg-blue-600 text-white font-bold rounded-xl text-sm shadow-lg shadow-blue-500/25 transition">Add to inventory</button>
                    </div>
                </form>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold text-[#0a192f]"><?php echo $show_inactive ? 'Archived items' : 'Current stock'; ?></h2>
                <?php if ($show_inactive): ?>
                    <a href="frontdesk_inventory.php" class="text-sm font-bold text-[#005af5] hover:underline">← Active inventory</a>
                <?php else: ?>
                    <a href="frontdesk_inventory.php?show_inactive=1" class="text-sm font-semibold text-slate-500 hover:text-[#005af5]">View archived</a>
                <?php endif; ?>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <?php if (empty($items)): ?>
                    <p class="p-10 text-center text-slate-500 font-medium"><?php echo $show_inactive ? 'No archived items.' : 'No items yet. Add your first item above.'; ?></p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm border-collapse min-w-[720px]">
                            <thead>
                                <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-100">
                                    <th class="p-4 font-bold">Item</th>
                                    <th class="p-4 font-bold">Category</th>
                                    <th class="p-4 font-bold text-right">Qty</th>
                                    <th class="p-4 font-bold">Location</th>
                                    <th class="p-4 font-bold text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($items as $it): ?>
                                    <?php
                                    $low = (int)($it['quantity'] ?? 0) <= (int)($it['reorder_level'] ?? 0);
                                    ?>
                                    <tr class="hover:bg-slate-50/80 transition <?php echo $low ? 'bg-amber-50/50' : ''; ?>">
                                        <td class="p-4 align-top">
                                            <div class="font-bold text-[#0a192f]"><?php echo htmlspecialchars($it['name']); ?></div>
                                            <?php if (!empty($it['sku'])): ?>
                                                <div class="text-xs text-slate-400 font-mono mt-0.5"><?php echo htmlspecialchars($it['sku']); ?></div>
                                            <?php endif; ?>
                                            <?php if ($low): ?>
                                                <span class="inline-block mt-1 text-[10px] font-black uppercase tracking-wider text-amber-700 bg-amber-100 px-2 py-0.5 rounded">Low stock</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-4 align-top text-slate-600"><?php echo htmlspecialchars($it['category'] ?? '—'); ?></td>
                                        <td class="p-4 align-top text-right">
                                            <span class="font-black text-[#0a192f] text-base"><?php echo (int)($it['quantity'] ?? 0); ?></span>
                                            <span class="text-slate-400 text-xs ml-1"><?php echo htmlspecialchars($it['unit'] ?? 'pcs'); ?></span>
                                        </td>
                                        <td class="p-4 align-top text-slate-600"><?php echo htmlspecialchars($it['location'] ?? '—'); ?></td>
                                        <td class="p-4 align-top text-right space-y-2">
                                            <?php if (!$show_inactive): ?>
                                                <div class="flex flex-wrap justify-end gap-1">
                                                    <form method="post" class="inline">
                                                        <input type="hidden" name="action" value="adjust">
                                                        <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                                        <input type="hidden" name="delta" value="-1">
                                                        <button type="submit" class="px-2 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 text-xs font-bold" title="Remove one">−1</button>
                                                    </form>
                                                    <form method="post" class="inline">
                                                        <input type="hidden" name="action" value="adjust">
                                                        <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                                        <input type="hidden" name="delta" value="1">
                                                        <button type="submit" class="px-2 py-1 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 text-xs font-bold" title="Add one">+1</button>
                                                    </form>
                                                </div>
                                                <form method="post" class="flex items-center justify-end gap-1 flex-wrap">
                                                    <input type="hidden" name="action" value="set_qty">
                                                    <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                                    <input type="number" name="quantity" min="0" value="<?php echo (int)($it['quantity'] ?? 0); ?>" class="w-20 border border-slate-200 rounded-lg px-2 py-1 text-xs font-bold text-center">
                                                    <button type="submit" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-700">Set</button>
                                                </form>
                                                <button type="button" class="text-xs font-bold text-[#005af5] hover:underline js-edit-toggle" data-target="edit-<?php echo (int)$it['id']; ?>">Edit details</button>
                                                <form method="post" class="inline" onsubmit="return confirm('Archive this item? It will be hidden from the main list.');">
                                                    <input type="hidden" name="action" value="deactivate">
                                                    <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                                    <button type="submit" class="text-xs font-bold text-red-600 hover:underline ml-2">Archive</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" class="inline">
                                                    <input type="hidden" name="action" value="reactivate">
                                                    <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">Restore</button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php if (!$show_inactive): ?>
                                        <tr id="edit-<?php echo (int)$it['id']; ?>" class="hidden bg-slate-50/50">
                                            <td colspan="5" class="p-4">
                                                <form method="post" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                                    <input type="hidden" name="action" value="edit">
                                                    <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                                    <div class="md:col-span-2">
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Name</label>
                                                        <input type="text" name="name" required value="<?php echo htmlspecialchars($it['name']); ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">SKU</label>
                                                        <input type="text" name="sku" value="<?php echo htmlspecialchars($it['sku'] ?? ''); ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Category</label>
                                                        <input type="text" name="category" value="<?php echo htmlspecialchars($it['category'] ?? ''); ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Unit</label>
                                                        <input type="text" name="unit" value="<?php echo htmlspecialchars($it['unit'] ?? 'pcs'); ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Reorder at</label>
                                                        <input type="number" name="reorder_level" min="0" value="<?php echo (int)($it['reorder_level'] ?? 0); ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm">
                                                    </div>
                                                    <div class="md:col-span-2">
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Location</label>
                                                        <input type="text" name="location" value="<?php echo htmlspecialchars($it['location'] ?? ''); ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm">
                                                    </div>
                                                    <div class="md:col-span-2 lg:col-span-3">
                                                        <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">Notes</label>
                                                        <textarea name="notes" rows="2" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm"><?php echo htmlspecialchars($it['notes'] ?? ''); ?></textarea>
                                                    </div>
                                                    <div class="md:col-span-2 lg:col-span-3 flex gap-2">
                                                        <button type="submit" class="px-4 py-2 bg-[#005af5] text-white rounded-xl text-xs font-bold">Save details</button>
                                                        <button type="button" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 js-edit-cancel" data-target="edit-<?php echo (int)$it['id']; ?>">Cancel</button>
                                                    </div>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!$show_inactive): ?>
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6 md:p-8">
                <h2 class="text-lg font-bold text-[#0a192f] mb-1">Assign to specialist</h2>
                <p class="text-slate-500 text-sm mb-4">Issue stock from inventory to a Specialist or Centre Head. On-hand quantity is reduced immediately.</p>
                <?php if (empty($specialists_for_assign)): ?>
                    <p class="text-sm text-amber-700 bg-amber-50 border border-amber-100 rounded-xl p-4">No active Specialist or Centre Head accounts found. Add users with those roles first.</p>
                <?php else: ?>
                <form method="post" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                    <input type="hidden" name="action" value="assign_to_specialist">
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Item</label>
                        <select name="assign_item_id" required class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none bg-white">
                            <option value="">Select item…</option>
                            <?php foreach ($items as $it): ?>
                                <?php
                                $iq = (int)($it['quantity'] ?? 0);
                                $disabled = $iq < 1 ? ' disabled' : '';
                                $suffix = $iq < 1 ? ' — add stock first (0 on hand)' : '';
                                ?>
                                <option value="<?php echo (int)$it['id']; ?>"<?php echo $disabled; ?>><?php echo htmlspecialchars($it['name']); ?> (<?php echo $iq; ?> <?php echo htmlspecialchars($it['unit'] ?? 'pcs'); ?>)<?php echo $suffix; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Specialist</label>
                        <select name="specialist_user_id" required class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none bg-white">
                            <option value="">Select specialist…</option>
                            <?php foreach ($specialists_for_assign as $sp): ?>
                                <option value="<?php echo (int)$sp['id']; ?>"><?php echo htmlspecialchars($sp['display_name'] ?? $sp['username']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Quantity</label>
                        <input type="number" name="assign_qty" value="1" min="1" required class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none">
                    </div>
                    <div class="md:col-span-2 lg:col-span-3">
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Note (optional)</label>
                        <input type="text" name="assign_notes" maxlength="500" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none" placeholder="e.g. For taping station">
                    </div>
                    <div class="lg:col-span-4">
                        <button type="submit" class="px-6 py-3 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-xl text-sm transition">Assign stock</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h2 class="text-lg font-bold text-[#0a192f]">Outstanding assignments</h2>
                    <p class="text-slate-500 text-sm mt-1">Stock currently with specialists. Use <strong>Return to stock</strong> when items come back to the front desk.</p>
                </div>
                <?php if (empty($open_assignments)): ?>
                    <p class="p-8 text-center text-slate-500 text-sm">No open assignments.</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm border-collapse min-w-[640px]">
                            <thead>
                                <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-100">
                                    <th class="p-4 font-bold">Assigned</th>
                                    <th class="p-4 font-bold">Specialist</th>
                                    <th class="p-4 font-bold">Item</th>
                                    <th class="p-4 font-bold text-right">Qty</th>
                                    <th class="p-4 font-bold">Note</th>
                                    <th class="p-4 font-bold text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($open_assignments as $oa): ?>
                                <tr class="hover:bg-slate-50/80">
                                    <td class="p-4 text-slate-600 whitespace-nowrap"><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($oa['assigned_at']))); ?></td>
                                    <td class="p-4 font-semibold text-[#0a192f]"><?php echo htmlspecialchars($oa['specialist_name'] ?? ''); ?></td>
                                    <td class="p-4 text-slate-700"><?php echo htmlspecialchars($oa['item_name'] ?? ''); ?></td>
                                    <td class="p-4 text-right font-bold"><?php echo (int)($oa['quantity'] ?? 0); ?> <span class="text-slate-400 font-normal text-xs"><?php echo htmlspecialchars($oa['unit'] ?? 'pcs'); ?></span></td>
                                    <td class="p-4 text-slate-500 text-xs max-w-[200px]"><?php echo htmlspecialchars($oa['notes'] ?? '—'); ?></td>
                                    <td class="p-4 text-right">
                                        <form method="post" class="inline" onsubmit="return confirm('Return this quantity to inventory?');">
                                            <input type="hidden" name="action" value="return_assignment">
                                            <input type="hidden" name="assignment_id" value="<?php echo (int)($oa['assignment_id'] ?? 0); ?>">
                                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-[#005af5] hover:bg-blue-600 text-white text-xs font-bold">Return to stock</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

        </div>
    </main>

    <script>
        document.querySelectorAll('.js-edit-toggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-target');
                var row = id ? document.getElementById(id) : null;
                if (row) row.classList.toggle('hidden');
            });
        });
        document.querySelectorAll('.js-edit-cancel').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-target');
                var row = id ? document.getElementById(id) : null;
                if (row) row.classList.add('hidden');
            });
        });
    </script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>
