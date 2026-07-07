<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

rbac_require_director_dashboard();

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
require_once __DIR__ . '/includes/consultant_leave_helper.php';
consultant_leave_ensure_schema($conn);

$rows = [];
$q = $conn->query(
    "SELECT c.*, COALESCE(u.full_name, u.username) AS applicant_name, u.role AS applicant_role
     FROM consultant_leave_applications c
     INNER JOIN users u ON u.id = c.user_id
     WHERE LOWER(TRIM(c.status)) != 'withdrawn'
     ORDER BY FIELD(c.status, 'pending', 'approved', 'rejected'), c.created_at DESC
     LIMIT 300"
);
if ($q) {
    while ($r = $q->fetch_assoc()) {
        $rows[] = $r;
    }
}

// Fetch staff leave counts for the Leave Count tab
$staff_leaves = [];
require_once __DIR__ . '/includes/leave_policy_settings.php';
$leave_policy = leave_policy_get_settings($conn);
$sick_leave_days = max(8.0, (float)($leave_policy['sick_leave_days'] ?? 8));
$restricted_holidays_days = max(2.0, (float)($leave_policy['restricted_holidays_days'] ?? 2));
$working_days_per_leave_day = max(1, (int)($leave_policy['working_days_per_leave_day'] ?? 20));
$annualEntitlement = max(0.0, (float)($leave_policy['annual_entitlement_days'] ?? ($leave_policy['earned_leave_days'] ?? 12)));
$maxCarryForwardDays = max(0.0, (float)($leave_policy['max_carryforward_days'] ?? 30));

$startMonth = (int)($leave_policy['leave_cycle_start_month'] ?? 4);
$startDay = (int)($leave_policy['leave_cycle_start_day'] ?? 1);

// Find current cycle start year
$today_str = date('Y-m-d');
$current_bounds = leave_policy_leave_year_bounds($today_str, $leave_policy);
$current_cycle_year = (int)$current_bounds['april_start_year'];

// Selected cycle year
$selected_cycle_year = isset($_GET['cycle_year']) ? (int)$_GET['cycle_year'] : $current_cycle_year;
if ($selected_cycle_year <= 0) {
    $selected_cycle_year = $current_cycle_year;
}

// Target reference date YYYY-MM-DD
$ref_date = ($selected_cycle_year === $current_cycle_year) ? date('Y-m-d') : ($selected_cycle_year . date('-m-d'));

$staff_q = $conn->query(
    "SELECT u.id, u.role, COALESCE(up.full_name, u.full_name, u.username) AS staff_name
     FROM users u
     LEFT JOIN user_profiles up ON up.user_id = u.id
     WHERE TRIM(u.role) IN ('Admin', 'Frontdesk', 'Specialist', 'Department Head', 'IT Support', 'IT')
     ORDER BY FIELD(TRIM(u.role), 'IT Support', 'Centre Head', 'Department Head', 'Specialist', 'Admin', 'Frontdesk', 'IT'), staff_name"
);

if ($staff_q) {
    while ($su = $staff_q->fetch_assoc()) {
        $userId = (int)$su['id'];
        $userRole = (string)$su['role'];
        $resolvedRole = leave_policy_resolve_attendance_role($userRole);
        
        // Bounds & cycle label using the reference date
        $bounds = leave_policy_user_leave_year_bounds($conn, $userId, $ref_date, $leave_policy);
        $year_start = $bounds['cycle_start'];
        $year_end = $bounds['cycle_end'];
        $prev_year_start = $bounds['prev_cycle_start'];
        $prev_year_end = $bounds['prev_cycle_end'];
        $cycle_label = leave_policy_format_leave_cycle_range($bounds);
        
        // Compute EL
        // Check probation overrides
        $accOverride = null;
        $skipCarry = false;
        $q_flags = $conn->query("SELECT el_acc_start_override, el_skip_carryforward FROM consultant_leave_quotas WHERE user_id = $userId LIMIT 1");
        if ($q_flags && ($qf = $q_flags->fetch_assoc())) {
            $rawO = $qf['el_acc_start_override'] ?? null;
            if ($rawO !== null && $rawO !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$rawO)) {
                $accOverride = (string)$rawO;
            }
            $skipCarry = !empty($qf['el_skip_carryforward']);
        }
        
        $attendanceFrom = $year_start;
        if ($accOverride !== null && strcmp($accOverride, $attendanceFrom) > 0) {
            $attendanceFrom = $accOverride;
        }
        
        // For the selected year, calculate period end (today if current cycle, else end of that cycle)
        $periodEnd = date('Y-m-d');
        if (strcmp($periodEnd, $year_end) > 0) {
            $periodEnd = $year_end;
        }
        
        $workingDays = 0;
        $st = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND role = ? AND attendance_date BETWEEN ? AND ? AND status = 'Present'");
        if ($st) {
            $st->bind_param('isss', $userId, $resolvedRole, $attendanceFrom, $periodEnd);
            $st->execute();
            $res = $st->get_result();
            if ($res && ($row = $res->fetch_assoc())) {
                $workingDays = (int)($row['c'] ?? 0);
            }
            $st->close();
        }

        $earnedTotal = floor($workingDays / $working_days_per_leave_day);
        if ($annualEntitlement > 0) {
            $earnedTotal = min($earnedTotal, (int)floor($annualEntitlement));
        }

        $prevWorkingDays = 0;
        $stPrev = $conn->prepare("SELECT COUNT(*) AS c FROM staff_attendance WHERE user_id = ? AND role = ? AND attendance_date BETWEEN ? AND ? AND status = 'Present'");
        if ($stPrev) {
            $stPrev->bind_param('isss', $userId, $resolvedRole, $prev_year_start, $prev_year_end);
            $stPrev->execute();
            $resPrev = $stPrev->get_result();
            if ($resPrev && ($rowPrev = $resPrev->fetch_assoc())) {
                $prevWorkingDays = (int)($rowPrev['c'] ?? 0);
            }
            $stPrev->close();
        }

        $prevEarnedTotal = floor($prevWorkingDays / $working_days_per_leave_day);
        if ($annualEntitlement > 0) {
            $prevEarnedTotal = min($prevEarnedTotal, (int)floor($annualEntitlement));
        }

        $prevUsedDays = 0.0;
        $stPrevUsed = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND role = ? AND leave_type = 'EL' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($stPrevUsed) {
            $stPrevUsed->bind_param('isss', $userId, $resolvedRole, $prev_year_start, $prev_year_end);
            $stPrevUsed->execute();
            $resPrevUsed = $stPrevUsed->get_result();
            if ($resPrevUsed && ($rowPrevUsed = $resPrevUsed->fetch_assoc())) {
                $prevUsedDays = (float)($rowPrevUsed['used_days'] ?? 0);
            }
            $stPrevUsed->close();
        }

        $carryForward = 0.0;
        if (!$skipCarry) {
            $carryForward = max(0.0, (float)$prevEarnedTotal - $prevUsedDays);
            if ($maxCarryForwardDays > 0) {
                $carryForward = min($carryForward, $maxCarryForwardDays);
            }
        }

        $usedDays = 0.0;
        $st2 = $conn->prepare("SELECT COALESCE(SUM(COALESCE(no_of_days, 1)), 0) AS used_days FROM consultant_leave_applications WHERE user_id = ? AND role = ? AND leave_type = 'EL' AND status IN ('pending', 'approved') AND start_date BETWEEN ? AND ?");
        if ($st2) {
            $st2->bind_param('isss', $userId, $resolvedRole, $year_start, $periodEnd);
            $st2->execute();
            $res2 = $st2->get_result();
            if ($res2 && ($row2 = $res2->fetch_assoc())) {
                $usedDays = (float)($row2['used_days'] ?? 0);
            }
            $st2->close();
        }

        $el_taken = $usedDays;
        $el_remaining = max(0.0, (float)$carryForward + (float)$earnedTotal - $usedDays);
        
        // SL
        $sl_taken = 0.0;
        $st_sl = $conn->prepare("SELECT COALESCE(SUM(no_of_days), 0) AS used FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'SL' AND status IN ('pending','approved') AND start_date BETWEEN ? AND ?");
        if ($st_sl) {
            $st_sl->bind_param('iss', $userId, $year_start, $year_end);
            $st_sl->execute();
            $sl_row = $st_sl->get_result()->fetch_assoc();
            $st_sl->close();
            $sl_taken = (float)($sl_row['used'] ?? 0);
        }
        $sl_remaining = max(0.0, $sick_leave_days - $sl_taken);
        
        // RH
        $rh_taken = 0.0;
        $st_rh = $conn->prepare("SELECT COALESCE(SUM(no_of_days), 0) AS used FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'RH' AND status IN ('pending','approved') AND start_date BETWEEN ? AND ?");
        if ($st_rh) {
            $st_rh->bind_param('iss', $userId, $year_start, $year_end);
            $st_rh->execute();
            $rh_row = $st_rh->get_result()->fetch_assoc();
            $st_rh->close();
            $rh_taken = (float)($rh_row['used'] ?? 0);
        }
        $rh_remaining = max(0.0, $restricted_holidays_days - $rh_taken);
        
        // CMPL
        $cmpl_remaining = ($selected_cycle_year === $current_cycle_year) ? leave_policy_cmpl_effective_balance($conn, $userId, true) : 0.0;
        $cmpl_taken = 0.0;
        $st_cmpl = $conn->prepare("SELECT COALESCE(SUM(no_of_days), 0) AS used FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'CMPL' AND status IN ('pending','approved') AND start_date BETWEEN ? AND ?");
        if ($st_cmpl) {
            $st_cmpl->bind_param('iss', $userId, $year_start, $year_end);
            $st_cmpl->execute();
            $cmpl_row = $st_cmpl->get_result()->fetch_assoc();
            $st_cmpl->close();
            $cmpl_taken = (float)($cmpl_row['used'] ?? 0);
        }
        
        // UPL
        $upl_taken = 0.0;
        $st_upl = $conn->prepare("SELECT COALESCE(SUM(no_of_days), 0) AS used FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'UPL' AND status IN ('pending','approved') AND start_date BETWEEN ? AND ?");
        if ($st_upl) {
            $st_upl->bind_param('iss', $userId, $year_start, $year_end);
            $st_upl->execute();
            $upl_row = $st_upl->get_result()->fetch_assoc();
            $st_upl->close();
            $upl_taken = (float)($upl_row['used'] ?? 0);
        }
        
        $staff_leaves[] = [
            'staff_name' => $su['staff_name'],
            'role' => $userRole,
            'cycle_label' => $cycle_label,
            'el_taken' => $el_taken,
            'el_remaining' => $el_remaining,
            'sl_taken' => $sl_taken,
            'sl_remaining' => $sl_remaining,
            'rh_taken' => $rh_taken,
            'rh_remaining' => $rh_remaining,
            'cmpl_taken' => $cmpl_taken,
            'cmpl_remaining' => $cmpl_remaining,
            'upl_taken' => $upl_taken,
        ];
    }
}

$conn->close();

$nav_active = 'leave_requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave requests — Director</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: Inter, system-ui, sans-serif; }</style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/director_sidebar.php'; ?>
    <main class="flex-1 flex flex-col min-w-0 overflow-hidden">
        <?php
        $it_header_title = 'Leave Requests';
        $it_header_subtitle = 'Approve or reject applications to automatically update scheduler allocation.';
        $it_header_extra = '<a href="director_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>
        <div class="flex-1 overflow-y-auto p-4 md:p-8">
            <!-- Premium Tabs -->
            <div class="max-w-7xl mx-auto mb-6 bg-white/60 backdrop-blur-md p-1.5 rounded-2xl border border-slate-200 flex gap-2">
                <button onclick="switchTab('applications')" id="tab-btn-applications" class="flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2 bg-blue-600 text-white shadow-sm shadow-blue-500/20 hover:bg-blue-700">
                    📋 Leave Applications
                </button>
                <button onclick="switchTab('leave-count')" id="tab-btn-leave-count" class="flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2 text-slate-600 hover:bg-slate-100 hover:text-slate-800">
                    📊 Leave Count
                </button>
            </div>

            <!-- Tab Content 1: Applications -->
            <div id="tab-pane-applications" class="tab-pane max-w-7xl mx-auto">
                <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                    <th class="px-3 py-3">Applicant</th>
                                    <th class="px-3 py-3">Role</th>
                                    <th class="px-3 py-3">Type</th>
                                    <th class="px-3 py-3">From</th>
                                    <th class="px-3 py-3">To</th>
                                    <th class="px-3 py-3">Days</th>
                                    <th class="px-3 py-3">Status</th>
                                    <th class="px-3 py-3">Reason</th>
                                    <th class="px-3 py-3">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $R): ?>
                                    <?php
                                    $st = strtolower((string) ($R['status'] ?? ''));
                                    $pid = (int) ($R['id'] ?? 0);
                                    $detailPayload = [
                                        'id' => $pid,
                                        'applicant_name' => (string) ($R['applicant_name'] ?? ''),
                                        'applicant_role' => (string) ($R['applicant_role'] ?? ''),
                                        'leave_type' => (string) ($R['leave_type'] ?? ''),
                                        'start_date' => (string) ($R['start_date'] ?? ''),
                                        'end_date' => (string) ($R['end_date'] ?? ''),
                                        'no_of_days' => (float) ($R['no_of_days'] ?? 0),
                                        'status' => (string) ($R['status'] ?? ''),
                                        'reason' => (string) ($R['reason'] ?? ''),
                                        'created_at' => (string) ($R['created_at'] ?? ''),
                                        'updated_at' => (string) ($R['updated_at'] ?? ''),
                                        'reviewed_by' => isset($R['reviewed_by']) ? (string) $R['reviewed_by'] : '',
                                        'reviewed_at' => isset($R['reviewed_at']) ? (string) $R['reviewed_at'] : '',
                                    ];
                                    $detailJson = htmlspecialchars(json_encode($detailPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <tr class="lv-row border-b border-slate-100 hover:bg-slate-50/80 cursor-pointer" data-request="<?php echo $detailJson; ?>" tabindex="0" role="button" aria-label="View leave request details">
                                        <td class="px-3 py-2 font-semibold"><?php echo htmlspecialchars((string) ($R['applicant_name'] ?? '')); ?></td>
                                        <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string) ($R['applicant_role'] ?? '')); ?></td>
                                        <td class="px-3 py-2"><?php echo htmlspecialchars((string) ($R['leave_type'] ?? '')); ?></td>
                                        <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string) ($R['start_date'] ?? '')); ?></td>
                                        <td class="px-3 py-2 text-slate-600"><?php echo htmlspecialchars((string) ($R['end_date'] ?? '')); ?></td>
                                        <td class="px-3 py-2"><?php echo htmlspecialchars(leave_policy_format_days_value($R['no_of_days'] ?? 0)); ?></td>
                                        <td class="px-3 py-2">
                                            <span class="font-bold <?php echo $st === 'approved' ? 'text-emerald-600' : ($st === 'rejected' ? 'text-rose-600' : 'text-amber-600'); ?>"><?php echo htmlspecialchars((string) ($R['status'] ?? '')); ?></span>
                                        </td>
                                        <td class="px-3 py-2 text-slate-600 max-w-xs truncate" title="<?php echo htmlspecialchars((string) ($R['reason'] ?? '')); ?>"><?php echo htmlspecialchars((string) ($R['reason'] ?? '')); ?></td>
                                        <td class="px-3 py-2 whitespace-nowrap">
                                            <?php if ($st === 'pending'): ?>
                                                <button type="button" class="lv-act px-2 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-500" data-id="<?php echo $pid; ?>" data-act="approve">Approve</button>
                                                <button type="button" class="lv-act px-2 py-1 rounded-lg bg-rose-600 text-white text-xs font-bold hover:bg-rose-500 ml-1" data-id="<?php echo $pid; ?>" data-act="reject">Reject</button>
                                            <?php else: ?>
                                                <span class="text-slate-400 text-xs">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($rows)): ?>
                                    <tr><td colspan="9" class="px-3 py-10 text-center text-slate-500">No applications.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tab Content 2: Leave Count -->
            <div id="tab-pane-leave-count" class="tab-pane hidden max-w-7xl mx-auto">
                <div class="mb-4 flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <label for="cycle_year_select" class="text-xs font-black text-slate-500 uppercase tracking-widest">Leave Cycle:</label>
                        <select id="cycle_year_select" onchange="changeLeaveCycle(this.value)" class="px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700 outline-none focus:ring-2 focus:ring-blue-500 shadow-sm cursor-pointer">
                            <?php
                            for ($y = $current_cycle_year; $y >= $current_cycle_year; $y--) {
                                $b = leave_policy_leave_year_bounds(leave_policy_cycle_anchor_date($y, $startMonth, $startDay), $leave_policy);
                                $label = leave_policy_format_leave_cycle_range($b);
                                $sel = ($y === $selected_cycle_year) ? ' selected' : '';
                                $suffix = ($y === $current_cycle_year) ? ' (Current)' : '';
                                echo '<option value="' . $y . '"' . $sel . '>' . htmlspecialchars($label) . $suffix . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="bg-white/90 border border-slate-200 rounded-2xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs font-black uppercase tracking-wider text-slate-500 border-b border-slate-200 bg-slate-50">
                                    <th class="px-4 py-3">Staff Member</th>
                                    <th class="px-4 py-3">Role</th>
                                    <th class="px-4 py-3">Leave Cycle</th>
                                    <th class="px-4 py-3 text-center">EL (Taken / Remaining)</th>
                                    <th class="px-4 py-3 text-center">SL/CL (Taken / Remaining)</th>
                                    <th class="px-4 py-3 text-center">RH (Taken / Remaining)</th>
                                    <th class="px-4 py-3 text-center">CMPL (Taken / Remaining)</th>
                                    <th class="px-4 py-3 text-center">UPL (Taken)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($staff_leaves as $SL): ?>
                                <tr class="border-b border-slate-100 hover:bg-slate-50/80">
                                    <td class="px-4 py-3 font-semibold text-slate-800"><?php echo htmlspecialchars($SL['staff_name']); ?></td>
                                    <td class="px-4 py-3 text-slate-600"><?php echo htmlspecialchars($SL['role']); ?></td>
                                    <td class="px-4 py-3 text-xs text-slate-500 font-medium"><?php echo htmlspecialchars($SL['cycle_label']); ?></td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="text-slate-600 font-medium"><?php echo number_format($SL['el_taken'], 1); ?></span>
                                        <span class="text-slate-300 mx-1">/</span>
                                        <span class="text-blue-600 font-bold"><?php echo number_format($SL['el_remaining'], 1); ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="text-slate-600 font-medium"><?php echo number_format($SL['sl_taken'], 1); ?></span>
                                        <span class="text-slate-300 mx-1">/</span>
                                        <span class="text-emerald-600 font-bold"><?php echo number_format($SL['sl_remaining'], 1); ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="text-slate-600 font-medium"><?php echo number_format($SL['rh_taken'], 1); ?></span>
                                        <span class="text-slate-300 mx-1">/</span>
                                        <span class="text-violet-600 font-bold"><?php echo number_format($SL['rh_remaining'], 1); ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="text-slate-600 font-medium"><?php echo number_format($SL['cmpl_taken'], 1); ?></span>
                                        <span class="text-slate-300 mx-1">/</span>
                                        <span class="text-pink-600 font-bold"><?php echo number_format($SL['cmpl_remaining'], 1); ?></span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span class="text-amber-700 font-bold"><?php echo number_format($SL['upl_taken'], 1); ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($staff_leaves)): ?>
                                <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">No staff records found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <div id="leaveDetailModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/40 p-4">
        <div class="w-full max-w-2xl rounded-2xl border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h2 class="text-lg font-extrabold text-slate-800">Leave Request Details</h2>
                <button type="button" id="leaveDetailClose" class="rounded-lg px-3 py-1 text-sm font-bold text-slate-600 hover:bg-slate-100">Close</button>
            </div>
            <div class="grid grid-cols-1 gap-3 px-5 py-4 text-sm text-slate-700 md:grid-cols-2">
                <div><span class="font-bold text-slate-500">Application ID:</span> <span id="lvd-id">—</span></div>
                <div><span class="font-bold text-slate-500">Status:</span> <span id="lvd-status">—</span></div>
                <div><span class="font-bold text-slate-500">Applicant:</span> <span id="lvd-applicant">—</span></div>
                <div><span class="font-bold text-slate-500">Role:</span> <span id="lvd-role">—</span></div>
                <div><span class="font-bold text-slate-500">Leave Type:</span> <span id="lvd-type">—</span></div>
                <div><span class="font-bold text-slate-500">Days:</span> <span id="lvd-days">—</span></div>
                <div><span class="font-bold text-slate-500">From:</span> <span id="lvd-from">—</span></div>
                <div><span class="font-bold text-slate-500">To:</span> <span id="lvd-to">—</span></div>
                <div><span class="font-bold text-slate-500">Requested At:</span> <span id="lvd-created">—</span></div>
                <div><span class="font-bold text-slate-500">Last Updated:</span> <span id="lvd-updated">—</span></div>
                <div><span class="font-bold text-slate-500">Reviewed By:</span> <span id="lvd-reviewed-by">—</span></div>
                <div><span class="font-bold text-slate-500">Reviewed At:</span> <span id="lvd-reviewed-at">—</span></div>
                <div class="md:col-span-2"><span class="font-bold text-slate-500">Reason:</span> <div id="lvd-reason" class="mt-1 rounded-lg border border-slate-200 bg-slate-50 p-3 whitespace-pre-wrap">—</div></div>
            </div>
        </div>
    </div>
    <script>
        var leaveDetailModal = document.getElementById('leaveDetailModal');
        var leaveDetailClose = document.getElementById('leaveDetailClose');
        var detailMap = {
            id: document.getElementById('lvd-id'),
            status: document.getElementById('lvd-status'),
            applicant: document.getElementById('lvd-applicant'),
            role: document.getElementById('lvd-role'),
            type: document.getElementById('lvd-type'),
            days: document.getElementById('lvd-days'),
            from: document.getElementById('lvd-from'),
            to: document.getElementById('lvd-to'),
            created: document.getElementById('lvd-created'),
            updated: document.getElementById('lvd-updated'),
            reviewedBy: document.getElementById('lvd-reviewed-by'),
            reviewedAt: document.getElementById('lvd-reviewed-at'),
            reason: document.getElementById('lvd-reason')
        };

        function showLeaveDetails(data) {
            detailMap.id.textContent = data.id || '—';
            detailMap.status.textContent = data.status || '—';
            detailMap.applicant.textContent = data.applicant_name || '—';
            detailMap.role.textContent = data.applicant_role || '—';
            detailMap.type.textContent = data.leave_type || '—';
            detailMap.days.textContent = (typeof data.no_of_days !== 'undefined' ? data.no_of_days : '—');
            detailMap.from.textContent = data.start_date || '—';
            detailMap.to.textContent = data.end_date || '—';
            detailMap.created.textContent = data.created_at || '—';
            detailMap.updated.textContent = data.updated_at || '—';
            detailMap.reviewedBy.textContent = data.reviewed_by || '—';
            detailMap.reviewedAt.textContent = data.reviewed_at || '—';
            detailMap.reason.textContent = data.reason || '—';

            leaveDetailModal.classList.remove('hidden');
            leaveDetailModal.classList.add('flex');
        }

        function hideLeaveDetails() {
            leaveDetailModal.classList.add('hidden');
            leaveDetailModal.classList.remove('flex');
        }

        document.querySelectorAll('.lv-row').forEach(function(row) {
            row.addEventListener('click', function() {
                var raw = row.getAttribute('data-request');
                if (!raw) return;
                try {
                    showLeaveDetails(JSON.parse(raw));
                } catch (e) {}
            });
            row.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    row.click();
                }
            });
        });

        leaveDetailClose.addEventListener('click', hideLeaveDetails);
        leaveDetailModal.addEventListener('click', function(e) {
            if (e.target === leaveDetailModal) hideLeaveDetails();
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !leaveDetailModal.classList.contains('hidden')) {
                hideLeaveDetails();
            }
        });

        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.lv-act');
            if (!btn) return;
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt(btn.getAttribute('data-id'), 10);
            var act = btn.getAttribute('data-act');
            if (!confirm(act === 'approve' ? 'Approve this leave?' : 'Reject this leave?')) return;
            fetch('ajax_consultant_leave_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: new URLSearchParams({ application_id: String(id), action: String(act) }),
                credentials: 'same-origin'
            }).then(function(r) {
                return r.text().then(function(text) {
                    try {
                        return JSON.parse(text);
                    } catch (err) {
                        return { ok: false, message: text || 'Unexpected response from server.' };
                    }
                });
            }).then(function(d) {
                alert(d.message || (d.ok ? 'Updated' : 'Failed'));
                if (d.ok) location.reload();
            }).catch(function() { alert('Network error'); });
        });

        window.changeLeaveCycle = function(year) {
            const url = new URL(window.location);
            url.searchParams.set('cycle_year', year);
            url.searchParams.set('tab', 'leave-count');
            window.location.href = url.toString();
        };

        window.switchTab = function(tabId) {
            document.querySelectorAll('.tab-pane').forEach(el => el.classList.add('hidden'));
            var targetPane = document.getElementById('tab-pane-' + tabId);
            if (targetPane) targetPane.classList.remove('hidden');

            var btnApps = document.getElementById('tab-btn-applications');
            var btnCount = document.getElementById('tab-btn-leave-count');

            const activeClass = "flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2 bg-blue-600 text-white shadow-sm shadow-blue-500/20 hover:bg-blue-700";
            const inactiveClass = "flex-1 py-3 px-4 rounded-xl font-bold text-sm transition-all focus:outline-none flex items-center justify-center gap-2 text-slate-600 hover:bg-slate-100 hover:text-slate-800";

            if (tabId === 'applications') {
                if (btnApps) btnApps.className = activeClass;
                if (btnCount) btnCount.className = inactiveClass;
            } else {
                if (btnApps) btnApps.className = inactiveClass;
                if (btnCount) btnCount.className = activeClass;
            }

            // Update URL query parameters dynamically
            const url = new URL(window.location);
            url.searchParams.set('tab', tabId);
            window.history.pushState({}, '', url);
        };

        document.addEventListener('DOMContentLoaded', () => {
            const params = new URLSearchParams(window.location.search);
            let tab = params.get('tab') || 'applications';
            if (!['applications', 'leave-count'].includes(tab)) {
                tab = 'applications';
            }
            window.switchTab(tab);
        });
    </script>
</body>
</html>

