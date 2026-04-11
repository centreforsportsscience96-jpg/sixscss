<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || !in_array($_SESSION['role'], ['Director', 'Super Admin'], true)) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

$selected_intern_month_raw = trim($_GET['intern_month'] ?? '');
if (preg_match('/^\d{4}-\d{2}$/', $selected_intern_month_raw)) {
    $selected_intern_month = $selected_intern_month_raw;
} else {
    $selected_intern_month = date('Y-m');
}

$month_start = $selected_intern_month . '-01 00:00:00';
$month_end_date = date('Y-m-t', strtotime($selected_intern_month . '-01'));
$month_end = $month_end_date . ' 23:59:59';

$prev_month = date('Y-m', strtotime($selected_intern_month . '-01 -1 month'));
$next_month = date('Y-m', strtotime($selected_intern_month . '-01 +1 month'));
$display_month = date('M Y', strtotime($selected_intern_month . '-01'));

$batch_counts = [];
$cap_per_batch = 50;

$stmt_batch = $conn->prepare("SELECT COUNT(*) AS c FROM registrations WHERE category = 'intern' AND reg_date >= ? AND reg_date <= ?");
if ($stmt_batch) {
    $stmt_batch->bind_param("ss", $month_start, $month_end);
    $stmt_batch->execute();
    $batch_res = $stmt_batch->get_result();
    if ($r = $batch_res->fetch_assoc()) {
        $total_monthly_interns = (int)$r['c'];
        $remaining = $total_monthly_interns;
        $cluster_idx = 1;
        while ($remaining > 0) {
            $batch_counts[$cluster_idx] = min($cap_per_batch, $remaining);
            $remaining -= $cap_per_batch;
            $cluster_idx++;
        }
    }
    $stmt_batch->close();
}

$intern_reg_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern'")->fetch_row()[0] ?? 0;

ob_start();
if ($intern_reg_count > 0 && !empty($batch_counts)) {
    foreach ($batch_counts as $bn => $cnt) {
        ?>
        <div class="flex items-center justify-between p-3 bg-white/10 border border-white/10 rounded-xl">
            <span class="text-[10px] font-black uppercase tracking-widest">Cluster <?php echo (int)$bn; ?></span>
            <span class="text-xs font-black"><?php echo (int)$cnt; ?>/<?php echo $cap_per_batch; ?></span>
        </div>
        <?php
    }
} else {
    ?>
    <div class="p-3 bg-white/10 border border-white/10 rounded-xl text-xs font-bold text-blue-100">No intern cluster data available.</div>
    <?php
}
$html = ob_get_clean();

$conn->close();

header('Content-Type: application/json');
echo json_encode([
    'display_month' => $display_month,
    'prev_month' => $prev_month,
    'next_month' => $next_month,
    'html' => $html
]);
exit;
