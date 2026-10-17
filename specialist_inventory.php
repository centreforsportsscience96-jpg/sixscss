<?php
require_once __DIR__ . '/includes/session_init.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($user_id <= 0) {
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

$rows = [];
$t = $conn->query("SHOW TABLES LIKE 'frontdesk_inventory_assignments'");
if ($t && $t->num_rows > 0) {
    $st = $conn->prepare("
        SELECT a.id AS assignment_id, a.quantity, a.assigned_at, a.notes,
               i.name AS item_name, i.category, i.type
        FROM frontdesk_inventory_assignments a
        INNER JOIN frontdesk_inventory_items i ON i.id = a.item_id
        WHERE a.specialist_user_id = ? AND a.returned_at IS NULL
        ORDER BY a.assigned_at DESC
    ");
    if ($st) {
        $st->bind_param('i', $user_id);
        $st->execute();
        $rs = $st->get_result();
        if ($rs) {
            while ($r = $rs->fetch_assoc()) {
                $rows[] = $r;
            }
        }
        $st->close();
    }
}

$nav_active = 'inventory';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My inventory | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php require __DIR__ . '/includes/specialist_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="h-[100px] min-h-[100px] specialist-header bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative px-6 flex justify-between items-center shrink-0" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" type="button" class="md:hidden text-slate-500 hover:text-[#005af5] shrink-0" aria-label="Open menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Inventory assigned to you</h1>
                        <?php if (!empty($specialist_display_dept_name)): ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100">
                                🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Items issued from front desk. Return unused non-consumable stock to the front desk when finished so it can be checked back in.</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl overflow-hidden">
                <?php if (empty($rows)): ?>
                    <p class="p-10 text-center text-slate-500 font-medium">No items are currently assigned to you.</p>
                <?php else: ?>
                    <!-- Desktop Table View -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="w-full text-left text-sm border-collapse">
                            <thead>
                                <tr class="bg-slate-50/80 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-100">
                                    <th class="p-4 font-bold">Item</th>
                                    <th class="p-4 font-bold text-right">Quantity</th>
                                    <th class="p-4 font-bold">Issued</th>
                                    <th class="p-4 font-bold">Note</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($rows as $r): ?>
                                <tr class="hover:bg-slate-50/80">
                                    <td class="p-4">
                                        <div class="font-bold text-[#0a192f]"><?php echo htmlspecialchars($r['item_name'] ?? ''); ?></div>
                                        <?php 
                                            $cat_type = array_filter([$r['category'] ?? '', $r['type'] ?? '']);
                                            if (!empty($cat_type)): 
                                        ?>
                                            <div class="text-xs text-slate-400 mt-0.5"><?php echo htmlspecialchars(implode(' • ', $cat_type)); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-4 text-right font-black text-[#0a192f]"><?php echo (int)($r['quantity'] ?? 0); ?> <span class="text-slate-400 font-normal text-xs">pcs</span></td>
                                    <td class="p-4 text-slate-600 whitespace-nowrap"><?php echo htmlspecialchars(date('M j, Y g:i A', strtotime($r['assigned_at']))); ?></td>
                                    <td class="p-4 text-slate-500 text-xs"><?php echo htmlspecialchars($r['notes'] ?? '—'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Card View -->
                    <div class="md:hidden divide-y divide-slate-100">
                        <?php foreach ($rows as $r): ?>
                        <div class="p-4 space-y-3">
                            <div class="flex justify-between items-start gap-3">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 leading-tight"><?php echo htmlspecialchars($r['item_name'] ?? ''); ?></p>
                                    <?php 
                                        $cat_type = array_filter([$r['category'] ?? '', $r['type'] ?? '']);
                                        if (!empty($cat_type)): 
                                    ?>
                                        <p class="text-[0.65rem] text-slate-400 mt-1"><?php echo htmlspecialchars(implode(' • ', $cat_type)); ?></p>
                                    <?php endif; ?>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="font-black text-blue-600 text-lg leading-none"><?php echo (int)($r['quantity'] ?? 0); ?></p>
                                    <p class="text-[0.6rem] text-slate-400 uppercase font-bold">pcs</p>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-3">
                                <div class="bg-slate-50 p-2 rounded-lg border border-slate-100">
                                    <p class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest mb-1">Issued At</p>
                                    <p class="text-[0.65rem] text-slate-700 font-bold"><?php echo htmlspecialchars(date('D, M j, g:i A', strtotime($r['assigned_at']))); ?></p>
                                </div>
                                <div class="bg-slate-50 p-2 rounded-lg border border-slate-100">
                                    <p class="text-[0.55rem] font-black text-slate-400 uppercase tracking-widest mb-1">Note</p>
                                    <p class="text-[0.65rem] text-slate-700 font-bold truncate"><?php echo !empty($r['notes']) ? htmlspecialchars($r['notes']) : '—'; ?></p>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</body>
</html>
