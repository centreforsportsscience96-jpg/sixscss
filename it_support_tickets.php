<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$effective_role = rbac_session_effective_role();
if ($effective_role !== 'IT Support' && $effective_role !== 'Super Admin' && !rbac_is_super_user_super_admin_view() && !rbac_is_super_user_it_support_view()) {
    header('Location: login.html');
    exit;
}

// Database connection
$servername = 'localhost';
$db_user = 'ilitmysport_admin';
$db_pass = 'CSSsixs@123';
$dbname = 'ilitmysport_sportdb';
$conn = new mysqli($servername, $db_user, $db_pass, $dbname);
if ($conn->connect_error) {
    die('Database Connection Failed.');
}

// Handle AJAX Completion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'complete_ticket') {
    $ticket_id = (int)($_POST['ticket_id'] ?? 0);
    if ($ticket_id > 0) {
        $stmt = $conn->prepare("UPDATE it_tickets SET status = 'Completed' WHERE id = ?");
        $stmt->bind_param("i", $ticket_id);
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Database error.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid ticket ID.']);
    }
    exit;
}

$it_nav_active = 'it_tickets';
$it_on_dashboard = false;

// Fetch all tickets with user names
$tickets = [];
$res = $conn->query("
    SELECT t.*, u.full_name, u.username 
    FROM it_tickets t 
    JOIN users u ON t.user_id = u.id 
    ORDER BY CASE WHEN t.status = 'Pending' THEN 0 ELSE 1 END, t.created_at DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $tickets[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Tickets | IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Outfit', sans-serif; background: #f4f7fb; }
        .card { background: white; border-radius: 20px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05); }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    </style>
</head>
<body class="text-slate-800 antialiased flex h-screen overflow-hidden">
    
    <?php require 'includes/it_sidebar.php'; ?>

    <main class="flex-1 overflow-y-auto custom-scrollbar p-6 lg:p-10">
        <div class="max-w-7xl mx-auto">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-6 mb-10">
                <div>
                    <h1 class="text-3xl font-black text-slate-800 tracking-tight">IT Support Tickets</h1>
                    <p class="text-sm font-bold text-slate-400 uppercase tracking-widest mt-1">Manage and resolve user technical issues</p>
                </div>
            </div>

            <!-- Tickets Table -->
            <div class="card overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <h2 class="font-bold text-slate-700">All Raised Tickets</h2>
                    <div class="flex gap-2">
                        <span class="px-3 py-1 bg-amber-100 text-amber-700 text-[10px] font-bold uppercase rounded-full">Pending: <?php 
                            echo count(array_filter($tickets, function($t) { return $t['status'] === 'Pending'; })); 
                        ?></span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 text-slate-500 text-[10px] font-bold uppercase tracking-widest border-b border-slate-100">
                                <th class="px-6 py-4">Raised By</th>
                                <th class="px-6 py-4">Subject</th>
                                <th class="px-6 py-4">Description</th>
                                <th class="px-6 py-4">Date</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($tickets as $t): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-6 py-5">
                                    <div class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($t['full_name'] ?: $t['username']); ?></div>
                                    <div class="text-[10px] font-bold text-blue-500 uppercase"><?php echo htmlspecialchars($t['user_role']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="text-sm font-semibold text-slate-700"><?php echo htmlspecialchars($t['subject']); ?></div>
                                </td>
                                <td class="px-6 py-5">
                                    <div class="text-xs text-slate-500 max-w-sm"><?php echo nl2br(htmlspecialchars($t['reason'])); ?></div>
                                </td>
                                <td class="px-6 py-5 text-xs text-slate-400">
                                    <?php echo date('d M Y', strtotime($t['created_at'])); ?><br>
                                    <?php echo date('h:i A', strtotime($t['created_at'])); ?>
                                </td>
                                <td class="px-6 py-5">
                                    <?php if ($t['status'] === 'Completed'): ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 text-emerald-600 text-[10px] font-bold uppercase rounded-lg border border-emerald-100">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Completed
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-amber-50 text-amber-600 text-[10px] font-bold uppercase rounded-lg border border-amber-100">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                            Pending
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-5 text-right">
                                    <?php if ($t['status'] === 'Pending'): ?>
                                    <button onclick="completeTicket(<?php echo $t['id']; ?>)" class="px-4 py-2 bg-blue-600 text-white text-[10px] font-bold uppercase rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/20 transition-all">Mark Complete</button>
                                    <?php else: ?>
                                    <span class="text-[10px] font-bold text-slate-400 italic">Resolved</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($tickets)): ?>
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-slate-400 text-sm italic">No tickets found in the system.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        function completeTicket(id) {
            if (!confirm('Mark this ticket as completed?')) return;
            
            const formData = new FormData();
            formData.append('action', 'complete_ticket');
            formData.append('ticket_id', id);
            
            fetch('it_support_tickets.php', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Unknown error'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('An error occurred.');
            });
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>
