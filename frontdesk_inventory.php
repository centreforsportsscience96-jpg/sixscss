<?php
require_once __DIR__ . '/includes/session_init.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$effective = rbac_session_effective_role();
if (!rbac_user_is_admin_equivalent($effective) && !in_array($effective, ['Super Admin', 'IT Support', 'Director'], true)) {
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
    category VARCHAR(120) NULL DEFAULT NULL,
    type VARCHAR(120) NULL DEFAULT NULL,
    total_quantity INT NOT NULL DEFAULT 0,
    issued_quantity INT NOT NULL DEFAULT 0,
    returned_quantity INT NOT NULL DEFAULT 0,
    remaining_quantity INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_category (category),
    KEY idx_type (type)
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
        $category = trim((string)($_POST['category'] ?? ''));
        $type = trim((string)($_POST['type'] ?? ''));
        $qty = (int)($_POST['quantity'] ?? 0);
        if ($qty < 0) { $qty = 0; }
        if ($name === '') {
            $flash = 'error_name';
        } else {
            $ins = $conn->prepare('INSERT INTO frontdesk_inventory_items (name, category, type, total_quantity, remaining_quantity) VALUES (?, ?, ?, ?, ?)');
            $ins->bind_param('sssii', $name, $category, $type, $qty, $qty);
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
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET total_quantity = GREATEST(0, total_quantity + ?), remaining_quantity = GREATEST(0, remaining_quantity + ?), updated_at = NOW() WHERE id = ?');
            if ($u) {
                $u->bind_param('iii', $delta, $delta, $id);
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
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET total_quantity = ?, remaining_quantity = (? - issued_quantity + returned_quantity), updated_at = NOW() WHERE id = ?');
            $u->bind_param('iii', $qty, $qty, $id);
            if ($u->execute()) {
                $flash = 'updated';
            }
            $u->close();
        }
    } elseif ($action === 'edit') {
        $id = (int)($_POST['item_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        $type = trim((string)($_POST['type'] ?? ''));
        if ($id > 0 && $name !== '') {
            $u = $conn->prepare('UPDATE frontdesk_inventory_items SET name = ?, category = ?, type = ?, updated_at = NOW() WHERE id = ?');
            $u->bind_param('sssi', $name, $category, $type, $id);
            if ($u->execute()) {
                $flash = 'saved';
            }
            $u->close();
        } else {
            $flash = 'error_name';
        }
    } elseif ($action === 'deactivate' || $action === 'delete') {
        $id = (int)($_POST['item_id'] ?? 0);
        if ($id > 0) {
            $u = $conn->prepare('DELETE FROM frontdesk_inventory_items WHERE id = ?');
            $u->bind_param('i', $id);
            $u->execute();
            $u->close();
            $flash = 'archived';
        }
    } elseif ($action === 'assign_to_specialist' || $action === 'issue') {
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
            $chk_spec = $conn->prepare("SELECT id FROM users WHERE id = ? AND role NOT IN ('Athlete', 'Special Athlete', 'Coach', 'College', 'Company', 'Visitor', 'Intern', 'Interns') LIMIT 1");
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
                    $upd = $conn->prepare('UPDATE frontdesk_inventory_items SET remaining_quantity = remaining_quantity - ?, issued_quantity = issued_quantity + ?, updated_at = NOW() WHERE id = ? AND remaining_quantity >= ?');
                    $upd->bind_param('iiii', $assign_qty, $assign_qty, $item_id, $assign_qty);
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
                $sel = $conn->prepare('
                    SELECT a.item_id, a.quantity, i.category, i.type 
                    FROM frontdesk_inventory_assignments a 
                    INNER JOIN frontdesk_inventory_items i ON i.id = a.item_id 
                    WHERE a.id = ? AND a.returned_at IS NULL LIMIT 1');
                $sel->bind_param('i', $aid);
                $sel->execute();
                $rsel = $sel->get_result();
                $row_a = $rsel ? $rsel->fetch_assoc() : null;
                $sel->close();
                if (!$row_a) {
                    throw new RuntimeException('gone');
                }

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
                $up_ret = $conn->prepare('UPDATE frontdesk_inventory_assignments SET returned_at = NOW() WHERE id = ? AND returned_at IS NULL');
                $up_ret->bind_param('i', $aid);
                $up_ret->execute();
                if ($up_ret->affected_rows !== 1) {
                    $up_ret->close();
                    throw new RuntimeException('gone');
                }
                $up_ret->close();
                $up_stock = $conn->prepare('UPDATE frontdesk_inventory_items SET remaining_quantity = remaining_quantity + ?, returned_quantity = returned_quantity + ?, updated_at = NOW() WHERE id = ?');
                $up_stock->bind_param('iii', $qback, $qback, $iid);
                $up_stock->execute();
                $up_stock->close();
                $conn->commit();
                $flash = 'returned';
            } catch (Throwable $e) {
                $conn->rollback();
                $flash = ($e->getMessage() === 'consumable') ? 'return_error_consumable' : 'return_error';
            }
        }
    } elseif ($action === 'import') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['csv_file']['tmp_name'];
            $filename = $_FILES['csv_file']['name'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            
            $rows = [];
            $error = false;
            
            if ($ext === 'xlsx') {
                require_once __DIR__ . '/includes/SimpleXLSX.php';
                if ($xlsx = \Shuchkin\SimpleXLSX::parse($file)) {
                    $rows = $xlsx->rows();
                } else {
                    $error = true;
                    $flash = 'error_file';
                }
            } else {
                // Assume CSV
                if (($handle = fopen($file, "r")) !== FALSE) {
                    while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                        $rows[] = $data;
                    }
                    fclose($handle);
                } else {
                    $error = true;
                    $flash = 'error_file';
                }
            }
            
            if (!$error && !empty($rows)) {
                // Skip header row
                array_shift($rows);
                
                $count = 0;
                $stmt = $conn->prepare("INSERT INTO frontdesk_inventory_items (name, category, type, total_quantity, remaining_quantity) VALUES (?, ?, ?, ?, ?)");
                
                foreach ($rows as $data) {
                    if (count($data) < 1 || empty(trim((string)($data[0] ?? '')))) continue;
                    
                    $name = trim((string)$data[0]);
                    $category = isset($data[1]) ? trim((string)$data[1]) : 'General';
                    $type = isset($data[2]) ? trim((string)$data[2]) : '';
                    $qty = isset($data[3]) ? (int)$data[3] : 0;
                    
                    $stmt->bind_param('sssii', $name, $category, $type, $qty, $qty);
                    if ($stmt->execute()) {
                        $count++;
                    }
                }
                $stmt->close();
                $flash = "imported_$count";
            }
        } else {
            $flash = 'error_upload';
        }
    } elseif ($action === 'export') {
        $filename = "inventory_export_" . date('Ymd_His') . ".csv";
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        // CSV Header
        fputcsv($output, ['Serial No', 'Item Name', 'Category', 'Type', 'Total Qty', 'Issued', 'Returned', 'Remaining']);
        
        $items = [];
        $res = $conn->query("SELECT * FROM frontdesk_inventory_items ORDER BY name ASC");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $items[] = $row;
            }
        }

        $sn = 1;
        foreach ($items as $it) {
            fputcsv($output, [
                $sn++,
                $it['name'] ?? '',
                $it['category'] ?? '',
                $it['type'] ?? '',
                $it['total_quantity'] ?? 0,
                $it['issued_quantity'] ?? 0,
                $it['returned_quantity'] ?? 0,
                $it['remaining_quantity'] ?? 0
            ]);
        }
        fclose($output);
        exit;
    } elseif ($action === 'download_template') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="inventory_template.csv"');
        $output = fopen('php://output', 'w');
        fputcsv($output, ['Item Name', 'Category', 'Type', 'Initial Quantity']);
        fputcsv($output, ['Example Item', 'Consumable', 'Physiotherapy', '10']);
        fclose($output);
        exit;
    }

    header('Location: frontdesk_inventory.php' . ($flash !== '' ? ('?msg=' . rawurlencode($flash)) : ''));
    exit;
}

$msg = trim((string)($_GET['msg'] ?? ''));
$show_inactive = isset($_GET['show_inactive']) && $_GET['show_inactive'] === '1';

$items = [];
// Get items with calculated counts
$sql = "SELECT * FROM frontdesk_inventory_items ORDER BY name ASC";

$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $items[] = $row;
    }
}

// Get out of stock items (quantity = 0)
$out_of_stock_items = [];
$oos_res = $conn->query("SELECT name FROM frontdesk_inventory_items WHERE remaining_quantity = 0 ORDER BY name ASC LIMIT 20");
if ($oos_res) {
    while ($row = $oos_res->fetch_assoc()) {
        $out_of_stock_items[] = $row['name'];
    }
}
$oos_count = count($out_of_stock_items);

// Get departments for the type field
$all_departments = [];
$dept_res = $conn->query("SELECT name FROM departments ORDER BY name ASC");
if ($dept_res) {
    while ($row = $dept_res->fetch_assoc()) {
        $all_departments[] = $row['name'];
    }
}

$users_for_assign = [];
$sp_sql = "SELECT id, username, COALESCE(NULLIF(TRIM(full_name),''), username) AS display_name FROM users WHERE role NOT IN ('Athlete', 'Special Athlete', 'Coach', 'College', 'Company', 'Visitor', 'Intern', 'Interns')";
$ac_col = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if ($ac_col && $ac_col->num_rows > 0) {
    $sp_sql .= ' AND COALESCE(active, 1) = 1';
}
$sp_sql .= ' ORDER BY display_name ASC';
$sp_res = $conn->query($sp_sql);
if ($sp_res) {
    while ($sr = $sp_res->fetch_assoc()) {
        $users_for_assign[] = $sr;
    }
}

$open_assignments = [];
$oa_res = $conn->query("
    SELECT a.id AS assignment_id, a.quantity, a.assigned_at, a.notes,
           i.id AS item_id, i.name AS item_name, i.category, i.type,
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

$categories = [];
$types = [];
foreach ($items as $it) {
    if (!empty($it['category'])) $categories[] = $it['category'];
    if (!empty($it['type'])) $types[] = $it['type'];
}
$categories = array_unique($categories);
sort($categories);
$types = array_unique($types);
sort($types);

$nav_active = 'inventory';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management — Front Desk</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        .card { background: white; border-radius: 1.5rem; border: 1px solid #f1f5f9; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1); }
        .btn-green { background-color: #10b981; color: white; }
        .btn-green:hover { background-color: #059669; }
        .btn-blue { background-color: #2563eb; color: white; }
        .btn-blue:hover { background-color: #1d4ed8; }
        .btn-purple { background-color: #8b5cf6; color: white; }
        .btn-purple:hover { background-color: #7c3aed; }
        .btn-red { background-color: #ef4444; color: white; }
        .btn-red:hover { background-color: #dc2626; }
        .badge-consumable { background-color: #ffedd5; color: #ea580c; border: 1px solid #fed7aa; }
        .badge-non-consumable { background-color: #dbeafe; color: #2563eb; border: 1px solid #bfdbfe; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    </style>
</head>
<body class="text-slate-800 antialiased flex h-screen overflow-hidden">
    
    <?php require __DIR__ . '/includes/admin_sidebar.php'; ?>

    <main class="flex-1 overflow-y-auto custom-scrollbar p-6 lg:p-10 relative">
        <!-- Background Decorations -->
        <div class="fixed top-0 right-0 w-96 h-96 bg-blue-50/50 rounded-full blur-3xl -z-10 -mr-48 -mt-48"></div>
        <div class="fixed bottom-0 left-0 w-96 h-96 bg-purple-50/50 rounded-full blur-3xl -z-10 -ml-48 -mb-48"></div>

        <div class="max-w-7xl mx-auto">
            <!-- Alerts -->
            <?php if ($msg !== ''): ?>
            <div class="mb-6 animate-in slide-in-from-top duration-300">
                <?php if (strpos($msg, 'imported_') === 0): 
                    $c = str_replace('imported_', '', $msg); ?>
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="font-bold">Successfully imported <?php echo $c; ?> items from CSV!</span>
                    </div>
                <?php elseif ($msg === 'added'): ?>
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span class="font-bold">New item has been added to inventory.</span>
                    </div>
                <?php elseif ($msg === 'saved'): ?>
                    <div class="bg-blue-50 border border-blue-200 text-blue-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span class="font-bold">Changes saved successfully.</span>
                    </div>
                <?php elseif ($msg === 'returned'): ?>
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <span class="font-bold">Item has been returned to stock.</span>
                    </div>
                <?php elseif ($msg === 'return_error_consumable'): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="font-bold">Error: Consumable items cannot be returned once issued.</span>
                    </div>
                <?php elseif ($msg === 'return_error'): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="font-bold">Error: Failed to process item return.</span>
                    </div>
                <?php elseif ($msg === 'archived'): ?>
                    <div class="bg-amber-50 border border-amber-200 text-amber-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        <span class="font-bold">Item has been archived.</span>
                    </div>
                <?php elseif ($msg === 'error_file' || $msg === 'error_upload'): ?>
                    <div class="bg-red-50 border border-red-200 text-red-700 px-6 py-4 rounded-2xl flex items-center gap-3 shadow-sm">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="font-bold">Error: Failed to process the file. Please ensure it is a valid CSV.</span>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Header Section -->
            <div class="flex flex-col lg:flex-row justify-between items-start gap-8 mb-8">
                <div>
                    <h1 class="text-3xl font-extrabold text-[#0a192f] tracking-tight">Inventory Management</h1>
                    <div class="flex gap-3 mt-6">
                        <button onclick="document.getElementById('import-modal').classList.remove('hidden')" class="btn-green px-5 py-2.5 rounded-xl font-bold text-sm flex items-center gap-2 shadow-lg shadow-emerald-500/20 transition-all hover:-translate-y-0.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a2 2 0 002 2h12a2 2 0 002-2v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                            Import Excel/CSV
                        </button>
                        <button onclick="document.getElementById('add-item-modal').classList.remove('hidden')" class="btn-blue px-5 py-2.5 rounded-xl font-bold text-sm flex items-center gap-2 shadow-lg shadow-blue-500/20 transition-all hover:-translate-y-0.5">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            Add New Item
                        </button>
                    </div>
                </div>

                <!-- Out of Stock Card -->
                <div class="w-full lg:w-80 bg-white rounded-2xl border border-red-100 shadow-xl overflow-hidden">
                    <div class="bg-white p-4 border-b border-red-50 flex items-center gap-2">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <span class="font-bold text-red-600 text-sm">Out of Stock (<?php echo $oos_count; ?>)</span>
                    </div>
                    <div class="p-3 space-y-2 max-h-48 overflow-y-auto custom-scrollbar">
                        <?php if (empty($out_of_stock_items)): ?>
                            <p class="text-slate-400 text-xs text-center py-4 italic">All items are in stock</p>
                        <?php else: ?>
                            <?php foreach ($out_of_stock_items as $name): ?>
                            <div class="flex items-center gap-3 p-2 rounded-lg border border-red-50">
                                <div class="w-2 h-2 rounded-full bg-red-500"></div>
                                <span class="text-sm text-slate-700 font-medium truncate"><?php echo htmlspecialchars($name); ?></span>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="p-3">
                        <button onclick="window.location.href='?action=export'" class="w-full bg-red-600 hover:bg-red-700 text-white text-xs font-bold py-2.5 rounded-lg flex items-center justify-center gap-2 transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            Export Excel/CSV
                        </button>
                    </div>
                </div>
            </div>

            <!-- Main Content Card -->
            <div class="card p-6 lg:p-8">
                <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-8">
                    <h2 class="text-xl font-bold text-[#0a192f]">Inventory Items</h2>
                    <div class="flex gap-3 w-full lg:w-auto">
                        <button onclick="window.location.href='?action=export'" class="btn-green px-5 py-2.5 rounded-xl font-bold text-sm flex items-center gap-2 shadow-lg shadow-emerald-500/20 transition-all hover:scale-105">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            Export Excel
                        </button>
                        <button onclick="document.getElementById('issue-item-modal').classList.remove('hidden')" class="btn-purple px-5 py-2.5 rounded-xl font-bold text-sm flex items-center gap-2 shadow-lg shadow-purple-500/20">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                            Issue Items
                        </button>
                    </div>
                </div>

                <!-- Filters -->
                <div class="flex flex-wrap items-center gap-6 mb-6">
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-semibold text-slate-500">Category:</span>
                        <select class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 outline-none">
                            <option>All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo htmlspecialchars($cat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="text-sm font-semibold text-slate-500">Type:</span>
                        <select class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 outline-none">
                            <option>All Types</option>
                            <?php foreach ($types as $type): ?>
                            <option value="<?php echo htmlspecialchars($type); ?>"><?php echo htmlspecialchars($type); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Search Bar -->
                <div class="relative mb-8">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" placeholder="Search items by name, category, or type..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl pl-12 pr-4 py-4 text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-300 outline-none transition-all">
                </div>

                <!-- Table -->
                <div class="overflow-x-auto overflow-y-auto custom-scrollbar -mx-6 lg:-mx-8 max-h-[600px]">
                    <table id="inventory-table" class="w-full text-left border-separate border-spacing-0 min-w-[1000px]">
                        <thead class="sticky top-0 z-10">
                            <tr class="bg-slate-50 text-slate-500 text-[11px] font-bold uppercase tracking-wider border-b border-slate-100">
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Serial No</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Item Name</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Category</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Type</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-center">Total Quantity</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-center">Issued</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-center">Returned</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-center">Remaining</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php $sn = 1; foreach ($items as $it): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors inventory-row" 
                                data-name="<?php echo htmlspecialchars(strtolower($it['name'])); ?>" 
                                data-category="<?php echo htmlspecialchars($it['category'] ?? ''); ?>" 
                                data-type="<?php echo htmlspecialchars($it['type'] ?? ''); ?>">
                                <td class="px-6 py-5 text-sm font-medium text-slate-500"><?php echo $sn++; ?></td>
                                <td class="px-6 py-5">
                                    <div class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($it['name']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase <?php echo strtolower($it['category'] ?? '') === 'consumable' ? 'badge-consumable' : 'badge-non-consumable'; ?>">
                                        <?php echo htmlspecialchars($it['category'] ?? 'General'); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-5 text-sm text-slate-600"><?php echo htmlspecialchars($it['type'] ?? '—'); ?></td>
                                <td class="px-6 py-5 text-center text-sm font-bold text-slate-700"><?php echo (int)$it['total_quantity']; ?></td>
                                <td class="px-6 py-5 text-center text-sm font-bold text-blue-600"><?php echo (int)$it['issued_quantity']; ?></td>
                                <td class="px-6 py-5 text-center text-sm font-bold text-emerald-600"><?php echo (int)$it['returned_quantity']; ?></td>
                                <td class="px-6 py-5 text-center text-sm font-black text-slate-900"><?php echo (int)$it['remaining_quantity']; ?></td>
                                <td class="px-6 py-5">
                                    <div class="flex justify-end gap-2">
                                        <button onclick='openEditModal(<?php echo json_encode($it); ?>)' class="btn-blue p-2 rounded-lg hover:scale-110 transition-transform shadow-md shadow-blue-500/20" title="Edit">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                        <?php if ((int)$it['remaining_quantity'] > 0): ?>
                                        <button onclick='openIssueModal(<?php echo json_encode($it); ?>)' class="btn-purple p-2 rounded-lg hover:scale-110 transition-transform shadow-md shadow-purple-500/20" title="Issue">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                        </button>
                                        <?php endif; ?>
                                        <form method="post" onsubmit="return confirm('Archive this item?');" class="inline">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="item_id" value="<?php echo (int)$it['id']; ?>">
                                            <button type="submit" class="btn-red p-2 rounded-lg hover:scale-110 transition-transform shadow-md shadow-red-500/20" title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <!-- Issued Items Section -->
            <div class="card p-6 lg:p-8 mt-10">
                <div class="flex justify-between items-center mb-8">
                    <div>
                        <h2 class="text-2xl font-black text-slate-800 tracking-tight">Issued Items</h2>
                        <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mt-1">Track and manage issued inventory</p>
                    </div>
                </div>

                <!-- Search Bar for Issued Items -->
                <div class="relative mb-8">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <svg class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" id="issued-search" placeholder="Search issued items by item name, user, or notes..." class="w-full bg-slate-50 border border-slate-200 rounded-2xl pl-12 pr-4 py-4 text-sm focus:ring-2 focus:ring-purple-500/20 focus:border-purple-300 outline-none transition-all">
                </div>

                <div class="overflow-x-auto overflow-y-auto custom-scrollbar -mx-6 lg:-mx-8 max-h-[500px]">
                    <table id="issued-table" class="w-full text-left border-separate border-spacing-0 min-w-[1000px]">
                        <thead class="sticky top-0 z-10">
                            <tr class="bg-slate-50 text-slate-500 text-[11px] font-bold uppercase tracking-wider border-b border-slate-100">
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Date Issued</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Item Name</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Issued To</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-center">Quantity</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0">Notes</th>
                                <th class="px-6 py-4 bg-slate-50 border-b border-slate-100 sticky top-0 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($open_assignments as $oa): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors issued-row" 
                                data-item="<?php echo htmlspecialchars(strtolower($oa['item_name'])); ?>" 
                                data-user="<?php echo htmlspecialchars(strtolower($oa['specialist_name'])); ?>"
                                data-notes="<?php echo htmlspecialchars(strtolower($oa['notes'] ?? '')); ?>">
                                <td class="px-6 py-5 text-sm text-slate-500"><?php echo date('d M Y, h:i A', strtotime($oa['assigned_at'])); ?></td>
                                <td class="px-6 py-5">
                                    <div class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($oa['item_name']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="text-sm font-medium text-slate-700"><?php echo htmlspecialchars($oa['specialist_name']); ?></div>
                                </td>
                                <td class="px-6 py-5 text-center text-sm font-bold text-purple-600"><?php echo (int)$oa['quantity']; ?></td>
                                <td class="px-6 py-5">
                                    <div class="text-xs text-slate-500 max-w-xs truncate" title="<?php echo htmlspecialchars($oa['notes'] ?? ''); ?>">
                                        <?php echo htmlspecialchars($oa['notes'] ?? '—'); ?>
                                    </div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="flex justify-end">
                                        <?php 
                                        $is_consumable = (
                                            strcasecmp(trim($oa['category'] ?? ''), 'Consumable') === 0 ||
                                            strcasecmp(trim($oa['type'] ?? ''), 'Consumable') === 0 ||
                                            stripos($oa['category'] ?? '', 'consumable') !== false ||
                                            stripos($oa['type'] ?? '', 'consumable') !== false
                                        );
                                        ?>
                                        <?php if ($is_consumable): ?>
                                            <span class="px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200/70 inline-flex items-center gap-1.5">
                                                <svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                                Not Returnable
                                            </span>
                                        <?php else: ?>
                                            <form method="post" onsubmit="return confirm('Confirm return of this item?');">
                                                <input type="hidden" name="action" value="return_assignment">
                                                <input type="hidden" name="assignment_id" value="<?php echo (int)$oa['assignment_id']; ?>">
                                                <button type="submit" class="btn-purple px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-2 shadow-lg shadow-purple-500/20 transition-all hover:-translate-y-0.5">
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                                                    Return Item
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($open_assignments)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-400 text-sm">No items currently issued</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Modals -->
    <!-- Add Item Modal -->
    <div id="add-item-modal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden animate-in fade-in zoom-in duration-200">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                <h3 class="font-bold text-lg text-slate-800">Add New Inventory Item</h3>
                <button onclick="closeModal('add-item-modal')" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <form method="post" class="p-8 space-y-5">
                <input type="hidden" name="action" value="add">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Item Name</label>
                    <input required type="text" name="name" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-blue-500/20 outline-none" placeholder="e.g. VBAND Premium Exercise band">
                </div>
                <div class="space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-3">Category</label>
                        <div class="flex gap-6">
                            <label class="flex items-center gap-2 cursor-pointer group">
                                <input type="radio" name="category" value="Consumable" checked class="w-4 h-4 text-blue-600 focus:ring-blue-500 border-slate-300">
                                <span class="text-sm font-medium text-slate-700 group-hover:text-blue-600 transition-colors">Consumable</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer group">
                                <input type="radio" name="category" value="Non-Consumable" class="w-4 h-4 text-blue-600 focus:ring-blue-500 border-slate-300">
                                <span class="text-sm font-medium text-slate-700 group-hover:text-blue-600 transition-colors">Non-Consumable</span>
                            </label>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Type</label>
                        <select name="type" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none bg-white">
                            <option value="">Select Type</option>
                            <?php foreach ($all_departments as $dept_name): ?>
                                <option value="<?php echo htmlspecialchars($dept_name); ?>"><?php echo htmlspecialchars($dept_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Initial Quantity</label>
                    <input type="number" name="quantity" value="1" min="0" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none">
                </div>
                <button type="submit" class="w-full btn-blue py-4 rounded-2xl font-bold shadow-lg shadow-blue-500/25 transition-all">Add Item to Stock</button>
            </form>
        </div>
    </div>

    <!-- Import Modal -->
    <div id="import-modal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                <h3 class="font-bold text-lg text-slate-800">Import Inventory</h3>
                <button onclick="closeModal('import-modal')" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <form method="post" enctype="multipart/form-data" class="p-8 space-y-6">
                <input type="hidden" name="action" value="import">
                <div class="bg-blue-50 border border-blue-100 rounded-2xl p-5">
                    <p class="text-xs text-blue-700 leading-relaxed">
                        <strong>Instructions:</strong> Please upload a CSV or Excel (.xlsx) file with the following columns in order: <br>
                        <span class="font-mono text-[10px]">Name, Category, Type, Initial Quantity</span>
                    </p>
                    <a href="?action=download_template" class="inline-block mt-3 text-xs font-bold text-blue-600 hover:underline">Download CSV Template &darr;</a>
                </div>
                <div class="border-2 border-dashed border-slate-200 rounded-2xl p-8 text-center hover:border-blue-400 transition-colors">
                    <input type="file" name="csv_file" accept=".csv, .xlsx" required class="hidden" id="csv-upload">
                    <label for="csv-upload" class="cursor-pointer block">
                        <svg class="w-10 h-10 text-slate-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                        <p class="text-sm font-bold text-slate-600">Click to select CSV or Excel file</p>
                        <p class="text-[10px] text-slate-400 mt-1">Maximum size: 2MB</p>
                    </label>
                    <div id="file-name-display" class="mt-4 text-xs font-bold text-blue-600 hidden"></div>
                </div>
                <button type="submit" class="w-full btn-blue py-4 rounded-2xl font-bold shadow-lg shadow-blue-500/25 transition-all">Start Import</button>
            </form>
        </div>
    </div>
    <div id="edit-item-modal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                <h3 class="font-bold text-lg text-slate-800">Edit Inventory Item</h3>
                <button onclick="closeModal('edit-item-modal')" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <form method="post" class="p-8 space-y-5">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="item_id" id="edit-item-id">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Item Name</label>
                    <input required type="text" name="name" id="edit-name" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none">
                </div>
                <div class="space-y-5">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-3">Category</label>
                        <div class="flex gap-6">
                            <label class="flex items-center gap-2 cursor-pointer group">
                                <input type="radio" name="category" value="Consumable" id="edit-cat-consumable" class="w-4 h-4 text-blue-600 focus:ring-blue-500 border-slate-300">
                                <span class="text-sm font-medium text-slate-700 group-hover:text-blue-600 transition-colors">Consumable</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer group">
                                <input type="radio" name="category" value="Non-Consumable" id="edit-cat-non-consumable" class="w-4 h-4 text-blue-600 focus:ring-blue-500 border-slate-300">
                                <span class="text-sm font-medium text-slate-700 group-hover:text-blue-600 transition-colors">Non-Consumable</span>
                            </label>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Type</label>
                        <select name="type" id="edit-type" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none bg-white">
                            <option value="">Select Type</option>
                            <?php foreach ($all_departments as $dept_name): ?>
                                <option value="<?php echo htmlspecialchars($dept_name); ?>"><?php echo htmlspecialchars($dept_name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="w-full btn-blue py-4 rounded-2xl font-bold shadow-lg shadow-blue-500/25 transition-all">Save Changes</button>
            </form>
        </div>
    </div>

    <!-- Issue Item Modal -->
    <div id="issue-item-modal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-[100] flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-lg shadow-2xl overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                <h3 class="font-bold text-lg text-slate-800">Issue Item</h3>
                <button onclick="closeModal('issue-item-modal')" class="text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <form method="post" class="p-8 space-y-5">
                <input type="hidden" name="action" value="issue">
                <input type="hidden" name="assign_item_id" id="issue-item-id">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Item</label>
                    <div id="issue-item-name" class="text-sm font-bold text-slate-700 bg-slate-50 p-3 rounded-xl border border-slate-100"></div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Issue to User</label>
                    <select name="specialist_user_id" required class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none">
                        <option value="">Select user...</option>
                        <?php foreach ($users_for_assign as $sp): ?>
                            <option value="<?php echo (int)$sp['id']; ?>"><?php echo htmlspecialchars($sp['display_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Quantity</label>
                        <input type="number" name="assign_qty" id="issue-qty" value="1" min="1" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none">
                    </div>
                    <div class="flex flex-col justify-end">
                        <span id="issue-available" class="text-xs text-slate-500 mb-2">Available: 0 pcs</span>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Notes/Remarks (Optional)</label>
                    <textarea name="assign_notes" rows="3" maxlength="500" class="w-full border border-slate-200 rounded-xl px-4 py-3 text-sm outline-none resize-none" placeholder="Enter any additional details..."></textarea>
                </div>
                <button type="submit" class="w-full btn-purple py-4 rounded-2xl font-bold shadow-lg shadow-purple-500/25 transition-all">Complete Issue</button>
            </form>
        </div>
    </div>

    <script>
        function closeModal(id) {
            document.getElementById(id).classList.add('hidden');
        }

        function openEditModal(item) {
            document.getElementById('edit-item-id').value = item.id;
            document.getElementById('edit-name').value = item.name;
            
            // Handle category radio buttons
            if (item.category === 'Consumable') {
                document.getElementById('edit-cat-consumable').checked = true;
            } else if (item.category === 'Non-Consumable') {
                document.getElementById('edit-cat-non-consumable').checked = true;
            }
            
            document.getElementById('edit-type').value = item.type;
            document.getElementById('edit-item-modal').classList.remove('hidden');
        }

        function openIssueModal(item) {
            document.getElementById('issue-item-id').value = item.id;
            document.getElementById('issue-item-name').innerText = item.name;
            document.getElementById('issue-qty').max = item.remaining_quantity;
            document.getElementById('issue-available').innerText = 'Available: ' + item.remaining_quantity;
            document.getElementById('issue-item-modal').classList.remove('hidden');
        }

        // Search and Filter Logic
        const searchInput = document.querySelector('input[placeholder*="Search items"]');
        const categorySelect = document.querySelector('select:first-of-type'); // Category
        const typeSelect = document.querySelector('select:last-of-type'); // Type
        const rows = document.querySelectorAll('.inventory-row');

        function filterTable() {
            const searchTerm = searchInput.value.toLowerCase();
            const categoryFilter = categorySelect.value;
            const typeFilter = typeSelect.value;

            rows.forEach(row => {
                const name = row.getAttribute('data-name');
                const category = row.getAttribute('data-category');
                const type = row.getAttribute('data-type');

                const matchesSearch = name.includes(searchTerm);
                const matchesCategory = categoryFilter === 'All Categories' || category === categoryFilter;
                const matchesType = typeFilter === 'All Types' || type === typeFilter;

                if (matchesSearch && matchesCategory && matchesType) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        searchInput.addEventListener('input', filterTable);
        categorySelect.addEventListener('change', filterTable);
        typeSelect.addEventListener('change', filterTable);

        // Background click to close modals
        window.onclick = function(event) {
            if (event.target.id.includes('modal')) {
                event.target.classList.add('hidden');
            }
        }

        // CSV File name display
        const csvUpload = document.getElementById('csv-upload');
        const fileNameDisplay = document.getElementById('file-name-display');
        if (csvUpload) {
            csvUpload.addEventListener('change', function() {
                if (this.files && this.files.length > 0) {
                    fileNameDisplay.innerText = "Selected: " + this.files[0].name;
                    fileNameDisplay.classList.remove('hidden');
                }
            });
        }
        document.getElementById('csv-upload').addEventListener('change', function(e) {
            const fileName = e.target.files[0] ? e.target.files[0].name : '';
            const display = document.getElementById('file-name-display');
            if (fileName) {
                display.textContent = 'Selected: ' + fileName;
                display.classList.remove('hidden');
            } else {
                display.classList.add('hidden');
            }
        });

        // Issued items search
        document.getElementById('issued-search').addEventListener('input', function(e) {
            const term = e.target.value.toLowerCase();
            const rows = document.querySelectorAll('.issued-row');
            rows.forEach(row => {
                const text = row.getAttribute('data-item') + ' ' + row.getAttribute('data-user') + ' ' + row.getAttribute('data-notes');
                row.style.display = text.includes(term) ? '' : 'none';
            });
        });
    </script>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>
