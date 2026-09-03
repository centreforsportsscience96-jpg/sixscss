<?php
// Leave buttons and Apply for Leave / Unscheduled Leave modals for Specialist/Admin/IT Support.
// Set $leave_apply_role before include: 'Specialist' | 'Admin' | 'IT Support'
$leave_apply_role = isset($leave_apply_role) ? $leave_apply_role : 'Specialist';
$is_slate = ($leave_apply_role === 'IT Support');
$btn_class = $is_slate ? 'px-4 py-2 rounded-xl font-medium border-2 transition bg-slate-700 border-slate-600 text-white hover:bg-slate-600' : 'px-5 py-2.5 rounded-xl font-black text-xs uppercase tracking-widest border-2 transition bg-white/80 text-blue-600 border-blue-100 hover:bg-blue-50 shadow-sm';
$modal_bg = $is_slate ? 'bg-slate-800 border-slate-700' : 'bg-white/95 backdrop-blur-3xl border-white/50 shadow-2xl';
$input_class = $is_slate ? 'w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-amber-500 outline-none' : 'w-full px-5 py-3.5 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none';
$label_class = $is_slate ? 'block text-sm font-medium text-slate-400 mb-1' : 'block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1';
$modal_title = $is_slate ? 'text-white border-slate-600' : 'text-slate-800 border-slate-100';
$modal_desc = $is_slate ? 'text-slate-400' : 'text-slate-500';
$btn_primary = $is_slate ? 'bg-amber-600 hover:bg-amber-500 text-white' : 'bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-500/20';
$btn_cancel = $is_slate ? 'bg-slate-600 hover:bg-slate-500 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-200';
$file_class = $is_slate ? 'text-slate-400 file:bg-amber-600 file:text-white' : 'text-slate-500 file:bg-blue-50 file:text-blue-600 file:font-semibold file:px-4 file:py-2 file:rounded-xl file:border-0 file:mr-4';
$border_class = $is_slate ? 'border-slate-600' : 'border-slate-100';

$super_admin_options = [];
$department_people_options = [];
$default_hod_user_id = 0;
$el_balance = 12.00;
$rh_balance = 2.00;
$sl_balance = 8.00;
$cmpl_balance = 0.00;
$cmpl_expires_at = '';
$probation_start = null;
$leave_cycle_label = '';
$leave_policy = [
    'policy_heading' => 'CSSB Consultant Leave Policy',
    'policy_description' => 'Annual entitlement is 12 days, earned gradually at 1 day for every 20 working days. SL 8 days/year (medical certificate mandatory); otherwise UPL.',
    'annual_entitlement_days' => 12.00,
    'working_days_per_leave_day' => 20,
    'entitlement_note' => 'Earned gradually: 1 day of EL for every 20 working days completed. Example: 100 working days = 5 days of EL.',
    'earned_leave_days' => 12.00,
    'earned_leave_notice_days' => 7,
    'restricted_holidays_days' => 2.00,
    'restricted_holidays_note' => 'Restricted holidays: 2 days per year for any two festivals of choice, excluding declared holidays.',
    'sick_leave_days' => 8.00,
    'sick_leave_requirement' => 'medical certificate mandatory',
    'unpaid_leave_text' => 'otherwise UPL',
    'unscheduled_note' => 'Leave without prior notice (EL) or without medical certificate (SL) is treated as Unpaid Leave (UPL) with payout deduction.',
    'leave_cycle_start_month' => 4,
    'leave_cycle_start_day' => 1,
];
$current_user_id = (int)($_SESSION['user_id'] ?? 0);
$leave_role_norm = strtolower(trim((string)$leave_apply_role));
$session_role_norm = strtolower(trim((string)($_SESSION['role'] ?? '')));
$is_admin_attendance_page = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'admin_attendance.php';
$is_frontdesk_leave = ($leave_role_norm === 'frontdesk' || strpos($leave_role_norm, 'frontdesk') !== false || strpos($session_role_norm, 'frontdesk') !== false || strpos($session_role_norm, 'front desk') !== false || $is_admin_attendance_page);
$handover_member_label = $is_frontdesk_leave ? 'Staff Member' : 'Department Member';

$conn_leave_ui = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn_leave_ui->connect_error) {
    require_once __DIR__ . '/leave_policy_settings.php';
    leave_policy_ensure_quota_table($conn_leave_ui);
    leave_policy_ensure_leave_type_cmpl($conn_leave_ui);

    $has_users_active_col = false;
    $users_active_col = $conn_leave_ui->query("SHOW COLUMNS FROM users LIKE 'active'");
    if ($users_active_col && $users_active_col->num_rows > 0) {
        $has_users_active_col = true;
    }
    $has_users_suspended_col = false;
    $users_suspended_col = $conn_leave_ui->query("SHOW COLUMNS FROM users LIKE 'suspended'");
    if ($users_suspended_col && $users_suspended_col->num_rows > 0) {
        $has_users_suspended_col = true;
    }
    // Shared exclusion clause reused by every "who can I hand duties to" query below — a suspended
    // account can't log in to act on a handover, so it must never appear as a candidate here.
    $active_and_not_suspended_clause = ($has_users_active_col ? "u.active = 1 AND " : "")
        . ($has_users_suspended_col ? "(u.suspended IS NULL OR u.suspended = 0) AND " : "");

    if ($current_user_id > 0) {
        $st_role = $conn_leave_ui->prepare("SELECT COALESCE(role, '') AS role_name FROM users WHERE id = ? LIMIT 1");
        if ($st_role) {
            $st_role->bind_param('i', $current_user_id);
            $st_role->execute();
            $role_row = $st_role->get_result()->fetch_assoc();
            $st_role->close();
            $db_role_norm = strtolower(trim((string)($role_row['role_name'] ?? '')));
            if (strpos($db_role_norm, 'frontdesk') !== false || strpos($db_role_norm, 'front desk') !== false) {
                $is_frontdesk_leave = true;
                $handover_member_label = 'Staff Member';
            }
        }
    }

        // Ensure tables exist
    // Schema initialization moved to dedicated management functions

    $saq = $conn_leave_ui->query("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS display_name 
                                  FROM users u 
                                  LEFT JOIN user_profiles up ON up.user_id = u.id
                                  WHERE u.role IN ('Super Admin','Director') 
                                  ORDER BY display_name ASC");
    while ($saq && ($r = $saq->fetch_assoc())) {
        $super_admin_options[] = ['id' => (int)$r['id'], 'name' => (string)$r['display_name']];
    }

    $dept_ids = [];
    if ($current_user_id > 0) {
        // 1. Get all departments for this user (primary and secondary)
        $st_map = $conn_leave_ui->prepare("SELECT department_id FROM user_department_mapping WHERE user_id = ?");
        if ($st_map) {
            $st_map->bind_param("i", $current_user_id);
            $st_map->execute();
            $res_map = $st_map->get_result();
            while ($res_map && ($row = $res_map->fetch_assoc())) {
                $dept_ids[] = (int)$row['department_id'];
            }
            $st_map->close();
        }
        // 2. Fallback to users table department_id if mapping is empty
        if (empty($dept_ids)) {
            $st = $conn_leave_ui->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
            if ($st) {
                $st->bind_param("i", $current_user_id);
                $st->execute();
                $res = $st->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $d_id = (int)($row['department_id'] ?? 0);
                    if ($d_id > 0) $dept_ids[] = $d_id;
                }
                $st->close();
            }
        }
    }

    if ($leave_apply_role === 'IT Support') {
        $department_people_options = [];
        $default_hod_user_id = 0;

        $active_clause = $active_and_not_suspended_clause;
        $st_it = $conn_leave_ui->prepare("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS display_name
                                          FROM users u
                                          LEFT JOIN user_profiles up ON up.user_id = u.id
                                          WHERE " . $active_clause . " u.role = 'IT Support' AND u.id != ?
                                          ORDER BY display_name ASC");
        if ($st_it) {
            $st_it->bind_param('i', $current_user_id);
            $st_it->execute();
            $res_it = $st_it->get_result();
            while ($res_it && ($row_it = $res_it->fetch_assoc())) {
                $department_people_options[] = [
                    'id' => (int)($row_it['id'] ?? 0),
                    'name' => (string)($row_it['display_name'] ?? ''),
                    'is_hod' => false,
                ];
            }
            $st_it->close();
        }
        if (!empty($department_people_options)) {
            $default_hod_user_id = (int)($department_people_options[0]['id'] ?? 0);
        }
    } elseif ($is_frontdesk_leave) {
        $department_people_options = [];
        $default_hod_user_id = 0;

        $staff_table = $conn_leave_ui->query("SHOW TABLES LIKE 'staff'");
        if ($staff_table && $staff_table->num_rows > 0) {
            $active_clause = $active_and_not_suspended_clause;
            $st_all = $conn_leave_ui->prepare("SELECT DISTINCT u.id, COALESCE(up.full_name, u.full_name, u.username) AS display_name
                                              FROM users u
                                              LEFT JOIN staff s ON u.id = s.user_id
                                              LEFT JOIN user_profiles up ON up.user_id = u.id
                                              WHERE " . $active_clause . " u.id != ?
                                              AND (s.user_id IS NOT NULL OR u.role IN ('IT Support', 'Admin', 'Frontdesk', 'Front Desk', 'Admin/Frontdesk', 'Admin / Front Desk'))
                                              ORDER BY display_name ASC");
            if ($st_all) {
                $st_all->bind_param('i', $current_user_id);
                $st_all->execute();
                $res_all = $st_all->get_result();
                while ($res_all && ($row_all = $res_all->fetch_assoc())) {
                    $department_people_options[] = [
                        'id' => (int)($row_all['id'] ?? 0),
                        'name' => (string)($row_all['display_name'] ?? ''),
                        'is_hod' => false,
                    ];
                }
                $st_all->close();
            }
        }

        if (empty($department_people_options)) {
                        $active_clause = $active_and_not_suspended_clause;
            $fb_all = $conn_leave_ui->prepare("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS display_name
                                               FROM users u
                                               LEFT JOIN user_profiles up ON up.user_id = u.id
                                                                                             WHERE " . $active_clause . " u.id != ?
                                                 AND LOWER(TRIM(COALESCE(u.role,''))) NOT IN ('athlete','intern','coach','college','company','visitor','special athlete')
                                               ORDER BY display_name ASC");
            if ($fb_all) {
                $fb_all->bind_param('i', $current_user_id);
                $fb_all->execute();
                $fb_res = $fb_all->get_result();
                while ($fb_res && ($fb_row = $fb_res->fetch_assoc())) {
                    $department_people_options[] = [
                        'id' => (int)($fb_row['id'] ?? 0),
                        'name' => (string)($fb_row['display_name'] ?? ''),
                        'is_hod' => false,
                    ];
                }
                $fb_all->close();
            }
        }

        if (!empty($department_people_options)) {
            $default_hod_user_id = (int)($department_people_options[0]['id'] ?? 0);
        }
    } else {
        // Fetch all active, non-suspended specialists in the organization
        $sql = "SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS display_name, COALESCE(MAX(udm.is_hod), 0) AS is_hod
                FROM users u
                LEFT JOIN user_profiles up ON up.user_id = u.id
                LEFT JOIN user_department_mapping udm ON u.id = udm.user_id
                WHERE u.id != ? AND u.active = 1
                " . ($has_users_suspended_col ? "AND (u.suspended IS NULL OR u.suspended = 0) " : "") . "
                AND u.role = 'Specialist'
                GROUP BY u.id
                ORDER BY is_hod DESC, display_name ASC";
        $dp = $conn_leave_ui->prepare($sql);
        if ($dp) {
            $dp->bind_param("i", $current_user_id);
            $dp->execute();
            $res = $dp->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $uid = (int)($row['id'] ?? 0);
                if ($uid <= 0 || $uid === $current_user_id) continue;
                $is_hod_row = (int)($row['is_hod'] ?? 0) === 1;
                if ($default_hod_user_id === 0 && $is_hod_row) $default_hod_user_id = $uid;
                $department_people_options[] = ['id' => $uid, 'name' => (string)($row['display_name'] ?? ''), 'is_hod' => $is_hod_row];
            }
            $dp->close();
        }
    }
    if ($leave_apply_role !== 'IT Support' && empty($department_people_options)) {
        // Guaranteed fallback: show ALL staff table members + operational users (including IT Support)
        // Fetch from staff table first (primary source for all operational staff)
        $fb = $conn_leave_ui->prepare("SELECT DISTINCT u.id, COALESCE(up.full_name, u.full_name, u.username) AS display_name
                                       FROM staff s
                                       JOIN users u ON s.user_id = u.id
                                       LEFT JOIN user_profiles up ON up.user_id = u.id
                                       WHERE s.user_id != ?
                                       AND " . $active_and_not_suspended_clause . " 1 = 1
                                       ORDER BY display_name ASC");
        if ($fb) {
            $fb->bind_param('i', $current_user_id);
            $fb->execute();
            $fbr = $fb->get_result();
            while ($fbr && ($fr = $fbr->fetch_assoc())) {
                $department_people_options[] = ['id' => (int)$fr['id'], 'name' => (string)($fr['display_name'] ?? ''), 'is_hod' => false];
            }
            $fb->close();
        }
    }

    if ($default_hod_user_id === 0 && !empty($department_people_options)) {
        $default_hod_user_id = (int)$department_people_options[0]['id'];
    }
    // Fetch balances
    if ($current_user_id > 0) {
        $q_bal = $conn_leave_ui->query("SELECT el_balance, rh_balance, sl_balance, COALESCE(cmpl_balance, 0) AS cmpl_balance, cmpl_balance_expires_at FROM consultant_leave_quotas WHERE user_id = $current_user_id LIMIT 1");
        if ($q_bal && ($r_bal = $q_bal->fetch_assoc())) {
            $el_balance = (float)$r_bal['el_balance'];
            $rh_balance = isset($r_bal['rh_balance']) ? (float)$r_bal['rh_balance'] : 2.00;
            $sl_balance = (float)$r_bal['sl_balance'];
            $cmpl_balance = leave_policy_cmpl_effective_balance($conn_leave_ui, $current_user_id, true);
            $cmpl_expires_at = trim((string)($r_bal['cmpl_balance_expires_at'] ?? ''));
        } else {
            $conn_leave_ui->query("INSERT IGNORE INTO consultant_leave_quotas (user_id) VALUES ($current_user_id)");
        }

        require_once __DIR__ . '/leave_policy_settings.php';
        $leave_policy = leave_policy_get_settings($conn_leave_ui);
        $sick_leave_days = max(8.0, (float)($leave_policy['sick_leave_days'] ?? 8));
        $earned_sync = leave_policy_sync_earned_leave_balance($conn_leave_ui, $current_user_id, (string)($_SESSION['role'] ?? ''), $leave_policy);
        $el_balance = (float)($earned_sync['balance'] ?? $el_balance);
        $rh_balance = (float)($earned_sync['restricted_holidays_balance'] ?? $rh_balance);

        // Sync SL/CL remaining balance for the current leave year (global or personal probation cycle)
        $leave_year = leave_policy_user_leave_year_bounds($conn_leave_ui, $current_user_id, date('Y-m-d'), $leave_policy);
        $year_start = $leave_year['cycle_start'];
        $year_end = $leave_year['cycle_end'];
        $probation_start = $leave_year['probation_start'] ?? null;
        $leave_cycle_label = leave_policy_format_leave_cycle_range($leave_year);
        $used_sl = 0.0;
        $st_sl = $conn_leave_ui->prepare("SELECT COALESCE(SUM(no_of_days), 0) AS used FROM consultant_leave_applications WHERE user_id = ? AND leave_type = 'SL' AND status IN ('pending','approved') AND start_date BETWEEN ? AND ?");
        if ($st_sl) {
            $st_sl->bind_param('iss', $current_user_id, $year_start, $year_end);
            $st_sl->execute();
            $sl_row = $st_sl->get_result()->fetch_assoc();
            $st_sl->close();
            $used_sl = (float)($sl_row['used'] ?? 0);
        }
        $sl_balance = max(0.0, $sick_leave_days - $used_sl);
        $conn_leave_ui->query("UPDATE consultant_leave_quotas SET sl_balance = " . (float)$sl_balance . " WHERE user_id = " . (int)$current_user_id);

        // Fetch history
        $leave_history = [];
        $q_hist = $conn_leave_ui->query("SELECT id, leave_type, leave_sub_type, start_date, end_date, no_of_days, status, created_at FROM consultant_leave_applications WHERE user_id = $current_user_id ORDER BY created_at DESC LIMIT 10");
        if ($q_hist) {
            while ($r_h = $q_hist->fetch_assoc()) $leave_history[] = $r_h;
        }
    }

    $conn_leave_ui->close();
}
$default_super_admin_id = !empty($super_admin_options) ? (int)$super_admin_options[0]['id'] : 0;
$policy_heading = (string)($leave_policy['policy_heading'] ?? 'CSSB Consultant Leave Policy');
$policy_description = (string)($leave_policy['policy_description'] ?? 'Annual entitlement is 12 days, earned gradually at 1 day for every 20 working days. SL 8 days/year (medical certificate mandatory); otherwise UPL.');
$annual_entitlement_days = (float)($leave_policy['annual_entitlement_days'] ?? ($leave_policy['earned_leave_days'] ?? 12));
$working_days_per_leave_day = max(1, (int)($leave_policy['working_days_per_leave_day'] ?? 20));
$entitlement_note = (string)($leave_policy['entitlement_note'] ?? 'Earned gradually: 1 day of EL for every 20 working days completed. Example: 100 working days = 5 days of EL.');
$earned_leave_days = (float)($leave_policy['earned_leave_days'] ?? $annual_entitlement_days);
$earned_leave_notice_days = max(0, (int)($leave_policy['earned_leave_notice_days'] ?? 7));
$restricted_holidays_days = max(0, (float)($leave_policy['restricted_holidays_days'] ?? 2));
$restricted_holidays_note = (string)($leave_policy['restricted_holidays_note'] ?? 'Restricted holidays: 2 days per year for any two festivals of choice, excluding declared holidays.');
$sick_leave_days = max(8.0, (float)($leave_policy['sick_leave_days'] ?? 8));
$sick_leave_requirement = trim((string)($leave_policy['sick_leave_requirement'] ?? 'medical certificate mandatory'));
$unpaid_leave_text = trim((string)($leave_policy['unpaid_leave_text'] ?? 'otherwise UPL'));
$unscheduled_note = (string)($leave_policy['unscheduled_note'] ?? 'Leave without prior notice (EL) or without medical certificate (SL) is treated as Unpaid Leave (UPL) with payout deduction.');
?>
<div class="flex flex-wrap gap-3 mb-6">
    <button type="button" id="btnApplyLeave" class="<?php echo $btn_class; ?>">Apply for Leave</button>
    <button type="button" id="btnUnscheduledLeave" class="<?php echo $btn_class; ?>">Unscheduled Leave</button>
    <button type="button" id="btnViewPoliciesPdf" class="<?php echo $btn_class; ?> !bg-green-600 !border-green-500 !text-white hover:!bg-green-700 flex items-center gap-2">
        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20"><path d="M5.5 13a3.5 3.5 0 01-.369-6.98 4 4 0 117.753-1 4.5 4.5 0 11-4.814 6.049zM9.5 13H8v-2h1.5a1.5 1.5 0 110-3H8v2h1.5a1.5 1.5 0 110 3z"></path></svg>
        View Leave Policies
    </button>
</div>

<!-- Leave Status and History Section -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-8 mb-8 animate-in">
    <!-- Balances -->
    <div class="lg:col-span-4 space-y-4">
        <div class="<?php echo $modal_bg; ?> border rounded-[2rem] p-6 shadow-sm">
            <h3 class="text-[0.65rem] font-black <?php echo $modal_desc; ?> uppercase tracking-widest mb-4">Leave Quota Balances</h3>
            <div class="grid grid-cols-2 gap-4">
                <div class="p-4 rounded-2xl <?php echo $is_slate ? 'bg-slate-700/50' : 'bg-blue-50/50'; ?> border <?php echo $is_slate ? 'border-slate-600' : 'border-blue-100'; ?>">
                    <p class="text-[0.55rem] font-black uppercase tracking-widest <?php echo $is_slate ? 'text-slate-400' : 'text-blue-500'; ?> mb-1">Earned (EL)</p>
                    <p class="text-2xl font-black <?php echo $is_slate ? 'text-white' : 'text-slate-800'; ?>"><?php echo number_format($el_balance, 1); ?> <span class="text-[0.65rem] font-bold opacity-50">days</span></p>
                </div>
                <div class="p-4 rounded-2xl <?php echo $is_slate ? 'bg-slate-700/50' : 'bg-emerald-50/50'; ?> border <?php echo $is_slate ? 'border-slate-600' : 'border-emerald-100'; ?>">
                    <p class="text-[0.55rem] font-black uppercase tracking-widest <?php echo $is_slate ? 'text-slate-400' : 'text-emerald-600'; ?> mb-1">Sick/Casual (SL/CL)</p>
                    <p class="text-2xl font-black <?php echo $is_slate ? 'text-white' : 'text-slate-800'; ?>"><?php echo number_format($sl_balance, 1); ?> <span class="text-[0.65rem] font-bold opacity-50">days</span></p>
                </div>
                <div class="p-4 rounded-2xl <?php echo $is_slate ? 'bg-slate-700/50' : 'bg-violet-50/50'; ?> border <?php echo $is_slate ? 'border-slate-600' : 'border-violet-100'; ?> col-span-2">
                    <p class="text-[0.55rem] font-black uppercase tracking-widest <?php echo $is_slate ? 'text-slate-400' : 'text-violet-600'; ?> mb-1">Complimentary (CMPL)</p>
                    <p class="text-2xl font-black <?php echo $is_slate ? 'text-white' : 'text-slate-800'; ?>"><?php echo number_format($cmpl_balance, 1); ?> <span class="text-[0.65rem] font-bold opacity-50">days</span></p>
                    <?php if ($cmpl_balance > 0 && $cmpl_expires_at !== ''): ?>
                    <p class="text-[0.6rem] <?php echo $modal_desc; ?> mt-1">Expires <?php echo htmlspecialchars(date('j M Y', strtotime($cmpl_expires_at))); ?> (1 month from allocation).</p>
                    <?php elseif ($cmpl_balance <= 0): ?>
                    <p class="text-[0.6rem] <?php echo $modal_desc; ?> mt-1">Allocated by IT Support only. Unused balance expires 1 month after allocation.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($probation_start) && $leave_cycle_label !== ''): ?>
            <div class="mt-4 p-3 rounded-xl border <?php echo $is_slate ? 'bg-amber-900/30 border-amber-700/50 text-amber-100' : 'bg-amber-50 border-amber-200 text-amber-900'; ?>">
                <p class="text-[0.65rem] font-bold leading-relaxed">Your leave and attendance cycle started on <?php echo htmlspecialchars(date('j M Y', strtotime((string)$probation_start))); ?>. Earned leave and sick leave for this year use attendance from that date only (current cycle: <?php echo htmlspecialchars($leave_cycle_label); ?>).</p>
            </div>
            <?php endif; ?>
            <p class="text-[0.6rem] <?php echo $modal_desc; ?> mt-4 leading-relaxed"><?php echo htmlspecialchars($entitlement_note); ?></p>
            <p class="text-[0.6rem] <?php echo $modal_desc; ?> mt-2 leading-relaxed">Counts decrease upon application. If rejected, the count is restored.</p>
        </div>
    </div>

    <!-- History -->
    <div class="lg:col-span-8">
        <div class="<?php echo $modal_bg; ?> border rounded-[2rem] p-6 shadow-sm h-full flex flex-col">
            <h3 class="text-[0.65rem] font-black <?php echo $modal_desc; ?> uppercase tracking-widest mb-4">Previous Leaves History</h3>
            <div class="flex-1 overflow-x-auto custom-scrollbar">
                <table class="w-full text-left">
                    <thead>
                        <tr class="text-[0.55rem] font-black uppercase tracking-widest <?php echo $modal_desc; ?> border-b <?php echo $border_class; ?>">
                            <th class="pb-3 px-2">Type</th>
                            <th class="pb-3 px-2">Dates</th>
                            <th class="pb-3 px-2">Days</th>
                            <th class="pb-3 px-2">Status</th>
                            <th class="pb-3 px-2">Applied On</th>
                        </tr>
                    </thead>
                    <tbody class="text-xs">
                        <?php if (empty($leave_history)): ?>
                            <tr>
                                <td colspan="5" class="py-10 text-center <?php echo $modal_desc; ?> italic">No leave applications found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($leave_history as $h): ?>
                                <tr class="border-b <?php echo $border_class; ?>/50 last:border-0 hover:bg-black/5 transition-colors">
                                    <td class="py-3 px-2 font-bold <?php echo $is_slate ? 'text-white' : 'text-slate-800'; ?>">
                                        <?php
                                        $lt = (string)($h['leave_type'] ?? '');
                                        $lst = (string)($h['leave_sub_type'] ?? '');
                                        $lt_label = $lt;
                                        if ($lt === 'SL' && $lst === 'SL') $lt_label = 'SL (Sick)';
                                        if ($lt === 'SL' && $lst === 'CL') $lt_label = 'SL (Casual)';
                                        if ($lt === 'CMPL') $lt_label = 'Complimentary';
                                        echo htmlspecialchars($lt_label);
                                        ?>
                                    </td>
                                    <td class="py-3 px-2 <?php echo $modal_desc; ?>"><?php echo date('M j', strtotime($h['start_date'])); ?> - <?php echo date('M j, Y', strtotime($h['end_date'])); ?></td>
                                    <td class="py-3 px-2 font-bold <?php echo $is_slate ? 'text-slate-300' : 'text-slate-700'; ?>"><?php echo (float)$h['no_of_days']; ?></td>
                                    <td class="py-3 px-2">
                                        <?php
                                        $s = strtolower($h['status']);
                                        $s_cls = 'text-amber-500';
                                        if ($s === 'approved') $s_cls = 'text-emerald-500';
                                        elseif ($s === 'rejected') $s_cls = 'text-rose-500';
                                        elseif ($s === 'withdrawn') $s_cls = 'text-slate-500';
                                        ?>
                                        <span class="font-black uppercase tracking-tighter <?php echo $s_cls; ?>"><?php echo htmlspecialchars($h['status']); ?></span>
                                        <?php if ($s === 'pending' && $leave_apply_role === 'IT Support'): ?>
                                            <button type="button" class="ml-2 px-2 py-0.5 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold btn-withdraw-leave" data-id="<?php echo (int)$h['id']; ?>">Withdraw</button>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 px-2 <?php echo $modal_desc; ?> opacity-60"><?php echo date('M j, g:i A', strtotime($h['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>



<!-- Apply for Leave modal -->
<div id="leaveApplyModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/60" id="leaveApplyModalBackdrop"></div>
        <div class="relative <?php echo $modal_bg; ?> border rounded-2xl shadow-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <h2 class="text-xl font-black border-b pb-4 mb-5 <?php echo $modal_title; ?>">Apply for Leave</h2>
                <p class="text-xs <?php echo $modal_desc; ?> mb-6 leading-relaxed"><?php echo htmlspecialchars($policy_heading . ': ' . $policy_description); ?></p>
                <form id="leaveApplyForm">
                    <input type="hidden" name="leave_type" id="leaveApplyType" value="EL">
                    <input type="hidden" name="application_mode" value="scheduled">
                    <div class="space-y-4">
                        <div>
                            <label class="<?php echo $label_class; ?>">Leave type</label>
                            <select id="leaveTypeSelect" class="<?php echo $input_class; ?>">
                                <option value="EL">Earned Leave (EL) – <?php echo htmlspecialchars(rtrim(rtrim(number_format($annual_entitlement_days, 2, '.', ''), '0'), '.')); ?> days/year, earned 1 day per <?php echo (int)$working_days_per_leave_day; ?> working days</option>
                                <option value="SL">Sick/Casual Leave (SL/CL) – <?php echo htmlspecialchars(rtrim(rtrim(number_format($sick_leave_days, 2, '.', ''), '0'), '.')); ?> days/year, <?php echo htmlspecialchars($sick_leave_requirement); ?></option>
                                <option value="RH">Restricted Holiday (RH) – <?php echo htmlspecialchars(rtrim(rtrim(number_format($restricted_holidays_days, 2, '.', ''), '0'), '.')); ?> days/year, <?php echo htmlspecialchars($restricted_holidays_note); ?></option>
                                <option value="CMPL">Complimentary Leave (CMPL) – <?php echo number_format($cmpl_balance, 1); ?> days available</option>
                                <option value="UPL">Unpaid Leave (UPL)</option>
                            </select>
                            <p id="leaveTypeHintEL" class="text-xs text-amber-400 mt-1">Earned gradually: 1 day for every <?php echo (int)$working_days_per_leave_day; ?> working days. <?php echo (int)$earned_leave_notice_days; ?> days notice required for EL.</p>
                            <p id="leaveTypeHintSL" class="text-xs text-amber-400 mt-1 hidden"><?php echo htmlspecialchars($sick_leave_requirement); ?> Select Sick or Casual below.</p>
                            <p id="leaveTypeHintRH" class="text-xs text-amber-400 mt-1 hidden"><?php echo htmlspecialchars($restricted_holidays_note); ?> Use for festival leave only. Declared holidays cannot be selected.</p>
                            <p id="leaveTypeHintCMPL" class="text-xs text-amber-400 mt-1 hidden">Complimentary leave is allocated by IT Support. No notice or certificate rules apply.</p>
                        </div>
                        <div id="slSubTypeWrap" class="hidden">
                            <label class="<?php echo $label_class; ?>">Sick/Casual choice <span class="text-red-400">*</span></label>
                            <div class="flex flex-wrap gap-4 text-xs font-semibold <?php echo $is_slate ? 'text-slate-200' : 'text-slate-700'; ?>">
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" id="slSubTypeSick" name="sl_sub_type" value="SL" checked>
                                    Sick Leave
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" id="slSubTypeCasual" name="sl_sub_type" value="CL">
                                    Casual Leave
                                </label>
                            </div>
                            <p id="slTimeNote" class="text-xs text-amber-400 mt-1 hidden">Sick Leave for today can be applied before 9:00 AM only.</p>
                        </div>
                        <div>
                            <label for="leaveStartDate" class="<?php echo $label_class; ?>">From date <span class="text-red-400">*</span></label>
                            <input type="date" id="leaveStartDate" name="start_date" required class="<?php echo $input_class; ?>">
                        </div>
                        <div>
                            <label for="leaveEndDate" class="<?php echo $label_class; ?>">To date <span class="text-red-400">*</span></label>
                            <input type="date" id="leaveEndDate" name="end_date" required class="<?php echo $input_class; ?>">
                        </div>
                        <div>
                            <label for="leaveNoOfDays" class="<?php echo $label_class; ?>">No. of days</label>
                            <input type="text" id="leaveNoOfDays" readonly class="<?php echo $input_class; ?> opacity-60 cursor-not-allowed bg-slate-100" value="0">
                        </div>
                        <div>
                            <label for="leaveDurationSelect" class="<?php echo $label_class; ?>">Leave duration</label>
                            <select id="leaveDurationSelect" name="leave_duration" class="<?php echo $input_class; ?>">
                                <option value="full" selected>Full day leave</option>
                                <option value="half">Apply as half day leave</option>
                            </select>
                        </div>
                        <div id="halfDaySessionWrap" class="hidden rounded-2xl border <?php echo $border_class; ?> px-4 py-3 <?php echo $is_slate ? 'bg-slate-700/40' : 'bg-slate-50/70'; ?>">
                            <label class="<?php echo $label_class; ?>">Half day session</label>
                            <div class="flex flex-wrap gap-4 text-xs font-semibold <?php echo $is_slate ? 'text-slate-200' : 'text-slate-700'; ?>">
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" id="halfDaySessionFirst" name="half_day_session" value="first" checked>
                                    First half of the day
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" id="halfDaySessionLast" name="half_day_session" value="last">
                                    Last half of the day
                                </label>
                            </div>
                        </div>
                        <div>
                            <label for="requestLeaveFrom" class="<?php echo $label_class; ?>">Request leave from <span class="text-red-400">*</span></label>
                            <select id="requestLeaveFrom" name="request_leave_from_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select Super Admin -</option>
                                <?php foreach ($super_admin_options as $sa): ?>
                                    <option value="<?php echo (int)$sa['id']; ?>" <?php echo ((int)$sa['id'] === $default_super_admin_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sa['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="handoverDuties" class="<?php echo $label_class; ?>">Handover duties <span class="text-red-400">*</span></label>
                            <select id="handoverDuties" name="handover_duties_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select <?php echo htmlspecialchars($handover_member_label); ?> -</option>
                                <?php foreach ($department_people_options as $dp): ?>
                                    <option value="<?php echo (int)$dp['id']; ?>" <?php echo ((int)$dp['id'] === $default_hod_user_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($dp['name']); ?><?php echo $dp['is_hod'] ? ' (HOD)' : ''; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="medicalCertWrap" class="hidden">
                            <label for="medicalCertificate" class="<?php echo $label_class; ?>">Medical certificate (PDF, JPG, PNG, max 50 KB)</label>
                            <input type="file" id="medicalCertificate" name="medical_certificate" accept=".pdf,.jpg,.jpeg,.png" class="block text-sm w-full <?php echo $file_class; ?>">
                        </div>
                        <div>
                            <label for="leaveReason" class="<?php echo $label_class; ?>">Reason / remarks</label>
                            <textarea id="leaveReason" name="reason" rows="3" class="<?php echo $input_class; ?> resize-none" placeholder="Brief reason for leave"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 mt-7 pt-5 <?php echo $border_class; ?> border-t">
                        <button type="submit" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_primary; ?>">Submit application</button>
                        <button type="button" id="leaveApplyModalClose" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_cancel; ?>">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Unscheduled Leave modal -->
<div id="unscheduledLeaveModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/60" id="unscheduledLeaveModalBackdrop"></div>
        <div class="relative <?php echo $modal_bg; ?> border rounded-2xl shadow-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <h2 class="text-xl font-black border-b pb-4 mb-5 <?php echo $modal_title; ?>">Unscheduled Leave (Unpaid Leave)</h2>
                <p class="text-xs <?php echo $modal_desc; ?> mb-6 leading-relaxed"><?php echo htmlspecialchars($unscheduled_note); ?> Submit a request for record-keeping.</p>
                <form id="unscheduledLeaveForm">
                    <input type="hidden" name="leave_type" value="UPL">
                    <input type="hidden" name="application_mode" value="unscheduled">
                    <div class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="uplDate" class="<?php echo $label_class; ?>">From date <span class="text-red-400">*</span></label>
                                <input type="date" id="uplDate" name="start_date" required class="<?php echo $input_class; ?>">
                            </div>
                            <div>
                                <label for="uplEndDate" class="<?php echo $label_class; ?>">To date <span class="text-red-400">*</span></label>
                                <input type="date" id="uplEndDate" name="end_date" required class="<?php echo $input_class; ?>">
                            </div>
                        </div>
                        <div>
                            <label for="uplLeaveDurationSelect" class="<?php echo $label_class; ?>">Leave duration</label>
                            <select id="uplLeaveDurationSelect" name="leave_duration" class="<?php echo $input_class; ?>">
                                <option value="full" selected>Full day leave</option>
                                <option value="half">Apply as half day leave</option>
                            </select>
                        </div>
                        <div id="uplHalfDaySessionWrap" class="hidden rounded-2xl border <?php echo $border_class; ?> px-4 py-3 <?php echo $is_slate ? 'bg-slate-700/40' : 'bg-slate-50/70'; ?>">
                            <label class="<?php echo $label_class; ?>">Half day session</label>
                            <div class="flex flex-wrap gap-4 text-xs font-semibold <?php echo $is_slate ? 'text-slate-200' : 'text-slate-700'; ?>">
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" id="uplHalfDaySessionFirst" name="half_day_session" value="first" checked>
                                    First half of the day
                                </label>
                                <label class="inline-flex items-center gap-2">
                                    <input type="radio" id="uplHalfDaySessionLast" name="half_day_session" value="last">
                                    Last half of the day
                                </label>
                            </div>
                        </div>
                        <div>
                            <label for="uplRequestLeaveFrom" class="<?php echo $label_class; ?>">Request leave from <span class="text-red-400">*</span></label>
                            <select id="uplRequestLeaveFrom" name="request_leave_from_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select Super Admin -</option>
                                <?php foreach ($super_admin_options as $sa): ?>
                                    <option value="<?php echo (int)$sa['id']; ?>" <?php echo ((int)$sa['id'] === $default_super_admin_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sa['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="uplHandoverDuties" class="<?php echo $label_class; ?>">Handover duties <span class="text-red-400">*</span></label>
                            <select id="uplHandoverDuties" name="handover_duties_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select <?php echo htmlspecialchars($handover_member_label); ?> -</option>
                                <?php foreach ($department_people_options as $dp): ?>
                                    <option value="<?php echo (int)$dp['id']; ?>" <?php echo ((int)$dp['id'] === $default_hod_user_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($dp['name']); ?><?php echo $dp['is_hod'] ? ' (HOD)' : ''; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="uplReason" class="<?php echo $label_class; ?>">Reason</label>
                            <textarea id="uplReason" name="reason" rows="2" class="<?php echo $input_class; ?> resize-none" placeholder="Reason for unscheduled leave"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 mt-7 pt-5 <?php echo $border_class; ?> border-t">
                        <button type="submit" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_primary; ?>">Apply for Unscheduled Leave (Unpaid Leave)</button>
                        <button type="button" id="unscheduledLeaveModalClose" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_cancel; ?>">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var leaveApplyModal = document.getElementById('leaveApplyModal');
    var unscheduledModal = document.getElementById('unscheduledLeaveModal');
    var leaveTypeSelect = document.getElementById('leaveTypeSelect');
    var leaveApplyType = document.getElementById('leaveApplyType');
    var leaveTypeHintEL = document.getElementById('leaveTypeHintEL');
    var leaveTypeHintSL = document.getElementById('leaveTypeHintSL');
    var medicalCertWrap = document.getElementById('medicalCertWrap');
    var slSubTypeWrap = document.getElementById('slSubTypeWrap');
    var slSubTypeSick = document.getElementById('slSubTypeSick');
    var slSubTypeCasual = document.getElementById('slSubTypeCasual');
    var slTimeNote = document.getElementById('slTimeNote');
    var medicalCertificate = document.getElementById('medicalCertificate');
    var leaveStartDate = document.getElementById('leaveStartDate');
    var leaveEndDate = document.getElementById('leaveEndDate');
    var leaveNoOfDays = document.getElementById('leaveNoOfDays');
    var leaveDurationSelect = document.getElementById('leaveDurationSelect');
    var halfDaySessionWrap = document.getElementById('halfDaySessionWrap');
    var halfDaySessionFirst = document.getElementById('halfDaySessionFirst');
    var halfDaySessionLast = document.getElementById('halfDaySessionLast');
    var uplLeaveDurationSelect = document.getElementById('uplLeaveDurationSelect');
    var uplHalfDaySessionWrap = document.getElementById('uplHalfDaySessionWrap');
    var uplHalfDaySessionFirst = document.getElementById('uplHalfDaySessionFirst');
    var uplHalfDaySessionLast = document.getElementById('uplHalfDaySessionLast');
    var uplDate = document.getElementById('uplDate');
    var uplEndDate = document.getElementById('uplEndDate');

    var elBalance = <?php echo (float)$el_balance; ?>;
    var slBalance = <?php echo (float)$sl_balance; ?>;
    var rhBalance = <?php echo (float)($rh_balance ?? 2.0); ?>;
    var cmplBalance = <?php echo (float)$cmpl_balance; ?>;
    var elBalanceShown = <?php echo (float)$el_balance; ?>;

    function checkBalances() {
        if (!leaveTypeSelect) return;
        var options = leaveTypeSelect.options;
        for (var i = 0; i < options.length; i++) {
            if (options[i].value === 'EL' && elBalance <= 0) {
                options[i].disabled = true;
                options[i].text += ' (Insufficient balance)';
            }
            if (options[i].value === 'SL') {
                options[i].disabled = false;
            }
            if (options[i].value === 'RH' && rhBalance <= 0) {
                options[i].disabled = true;
                options[i].text += ' (Insufficient balance)';
            }
            if (options[i].value === 'CMPL' && cmplBalance <= 0) {
                options[i].disabled = true;
                options[i].text += ' (Not allocated)';
            }
        }
    }
    checkBalances();


    function dateOnlyNow() {
        var d = new Date();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function dateOnlyOffset(days) {
        var d = new Date();
        d.setHours(0, 0, 0, 0);
        d.setDate(d.getDate() + days);
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function isAfterSickCutoff() {
        var now = new Date();
        return now.getHours() >= 9;
    }

    function isTodaySelected(dateStr) {
        var today = dateOnlyNow();
        var selected = dateStr || today;
        return selected === today;
    }

    function getSelectedSlSubType() {
        if (!slSubTypeSick || !slSubTypeCasual) return '';
        if (slSubTypeSick.checked) return 'SL';
        if (slSubTypeCasual.checked) return 'CL';
        return '';
    }

    function updateSickRadioAvailability() {
        if (!slSubTypeSick || !slSubTypeCasual || !slTimeNote) return;
        var selectedDate = leaveStartDate && leaveStartDate.value ? leaveStartDate.value : '';
        var afterCutoff = isTodaySelected(selectedDate) && isAfterSickCutoff();
        slSubTypeSick.disabled = afterCutoff;
        slTimeNote.classList.toggle('hidden', !afterCutoff);
        if (afterCutoff && slSubTypeSick.checked) {
            slSubTypeCasual.checked = true;
        }
    }

    function updateMedicalCertVisibility() {
        if (!medicalCertWrap) return;
        var isSl = leaveTypeSelect && leaveTypeSelect.value === 'SL';
        var subType = getSelectedSlSubType();
        var days = parseInt(leaveNoOfDays && leaveNoOfDays.value ? leaveNoOfDays.value : '0', 10) || 0;
        var needsCert = isSl && subType === 'SL' && days > 2;
        medicalCertWrap.classList.toggle('hidden', !needsCert);
        if (medicalCertificate) medicalCertificate.required = needsCert;
    }

    function updateEarnedLeaveDateConstraint() {
        if (!leaveStartDate) return;
        var minDate = (leaveTypeSelect && leaveTypeSelect.value === 'EL') ? dateOnlyOffset(<?php echo (int)$earned_leave_notice_days; ?>) : dateOnlyNow();
        if (leaveTypeSelect && leaveTypeSelect.value === 'CMPL') {
            minDate = dateOnlyNow();
        }
        leaveStartDate.min = minDate;
        if (leaveStartDate.value && leaveStartDate.value < minDate) {
            leaveStartDate.value = minDate;
        }
        if (leaveEndDate) {
            leaveEndDate.min = leaveStartDate.value || minDate;
            if (leaveEndDate.value && leaveEndDate.value < leaveEndDate.min) {
                leaveEndDate.value = leaveEndDate.min;
            }
        }
    }

    function updateNoOfDays() {
        if (!leaveStartDate || !leaveEndDate || !leaveNoOfDays) return;
        if (!leaveStartDate.value || !leaveEndDate.value) { leaveNoOfDays.value = '0'; updateMedicalCertVisibility(); return; }
        var s = new Date(leaveStartDate.value + 'T00:00:00');
        var e = new Date(leaveEndDate.value + 'T00:00:00');
        // Count only non-Sunday calendar days (inclusive) — must match save_leave_application.php's
        // day-counting exactly, so the preview shown here isn't off from what actually gets submitted.
        var count = 0;
        if (e >= s) {
            var walk = new Date(s.getTime());
            while (walk <= e) {
                if (walk.getDay() !== 0) count += 1; // 0 = Sunday
                walk.setDate(walk.getDate() + 1);
            }
        }
        var isHalfDay = leaveDurationSelect && leaveDurationSelect.value === 'half';
        if (isHalfDay) {
            count = 0.5;
            if (leaveEndDate.value !== leaveStartDate.value) {
                leaveEndDate.value = leaveStartDate.value;
            }
        }
        leaveNoOfDays.value = String(count);

        // Balance warning
        var type = leaveTypeSelect ? leaveTypeSelect.value : 'EL';
        var bal = (type === 'EL') ? elBalance : (type === 'SL' ? slBalance : (type === 'CMPL' ? cmplBalance : (type === 'RH' ? rhBalance : 999)));
        if (count > bal && (type === 'EL' || type === 'SL' || type === 'CMPL' || type === 'RH')) {
            leaveNoOfDays.classList.add('text-rose-500', 'border-rose-300');
            leaveNoOfDays.classList.remove('text-slate-700', 'border-slate-200');
        } else {
            leaveNoOfDays.classList.remove('text-rose-500', 'border-rose-300');
            leaveNoOfDays.classList.add('text-slate-700', 'border-slate-200');
        }
        updateMedicalCertVisibility();
    }

    function updateHalfDayRules() {
        if (!leaveDurationSelect || !leaveStartDate || !leaveEndDate) return;
        var isHalfDay = leaveDurationSelect.value === 'half';
        if (isHalfDay && leaveStartDate.value && leaveEndDate.value !== leaveStartDate.value) {
            leaveEndDate.value = leaveStartDate.value;
        }
        if (halfDaySessionWrap) halfDaySessionWrap.classList.toggle('hidden', !isHalfDay);
        updateNoOfDays();
    }

    function updateUplHalfDayRules() {
        if (!uplLeaveDurationSelect || !uplDate || !uplEndDate) return;
        var isHalfDay = uplLeaveDurationSelect.value === 'half';
        if (isHalfDay && uplDate.value && uplEndDate.value !== uplDate.value) {
            uplEndDate.value = uplDate.value;
        }
        if (uplHalfDaySessionWrap) uplHalfDaySessionWrap.classList.toggle('hidden', !isHalfDay);
    }

    function updateLeaveTypeAvailability() {
        if (!leaveTypeSelect) return;
        for (var i = 0; i < leaveTypeSelect.options.length; i++) {
            var opt = leaveTypeSelect.options[i];
            if (opt.value === 'EL') {
                opt.disabled = elBalanceShown <= 0;
                opt.text = 'Earned Leave (EL) – <?php echo htmlspecialchars(rtrim(rtrim(number_format($annual_entitlement_days, 2, '.', ''), '0'), '.')); ?> days/year, earned 1 day per <?php echo (int)$working_days_per_leave_day; ?> working days' + (elBalanceShown <= 0 ? ' (Insufficient balance)' : '');
            }
            if (opt.value === 'SL') {
                opt.disabled = false;
                opt.text = 'Sick/Casual Leave (SL/CL) – <?php echo htmlspecialchars(rtrim(rtrim(number_format($sick_leave_days, 2, '.', ''), '0'), '.')); ?> days/year, <?php echo htmlspecialchars($sick_leave_requirement); ?>';
            }
            if (opt.value === 'CMPL') {
                opt.disabled = cmplBalance <= 0;
                opt.text = 'Complimentary Leave (CMPL) – ' + cmplBalance.toFixed(1) + ' days available' + (cmplBalance <= 0 ? ' (Not allocated)' : '');
            }
        }
    }

    function openApplyModal() {
        updateEarnedLeaveDateConstraint();
        updateSickRadioAvailability();
        updateMedicalCertVisibility();
        if (leaveApplyModal) leaveApplyModal.classList.remove('hidden');
    }
    function closeApplyModal() {
        if (leaveApplyModal) leaveApplyModal.classList.add('hidden');
    }
    function openUnscheduledModal() {
        if (unscheduledModal) unscheduledModal.classList.remove('hidden');
        if (uplDate) {
            var today = dateOnlyNow();
            uplDate.value = today;
            if (uplEndDate) uplEndDate.value = today;
        }
        updateUplHalfDayRules();
    }
    function closeUnscheduledModal() {
        if (unscheduledModal) unscheduledModal.classList.add('hidden');
    }

    if (leaveTypeSelect) {
        function updateLeaveTypeHints() {
            var v = leaveTypeSelect.value;
            if (leaveApplyType) leaveApplyType.value = v;
            if (leaveTypeHintEL) leaveTypeHintEL.classList.toggle('hidden', v !== 'EL');
            if (leaveTypeHintSL) leaveTypeHintSL.classList.toggle('hidden', v !== 'SL');
            var leaveTypeHintRH = document.getElementById('leaveTypeHintRH');
            var leaveTypeHintCMPL = document.getElementById('leaveTypeHintCMPL');
            if (leaveTypeHintRH) leaveTypeHintRH.classList.toggle('hidden', v !== 'RH');
            if (leaveTypeHintCMPL) leaveTypeHintCMPL.classList.toggle('hidden', v !== 'CMPL');
            if (slSubTypeWrap) slSubTypeWrap.classList.toggle('hidden', v !== 'SL');
            updateEarnedLeaveDateConstraint();
            updateSickRadioAvailability();
            updateNoOfDays();
            updateLeaveTypeAvailability();
            updateMedicalCertVisibility();
        }
        leaveTypeSelect.addEventListener('change', updateLeaveTypeHints);
        updateLeaveTypeHints();
    }
    if (leaveDurationSelect) {
        leaveDurationSelect.addEventListener('change', updateHalfDayRules);
        updateHalfDayRules();
    }
    if (halfDaySessionFirst) halfDaySessionFirst.addEventListener('change', updateNoOfDays);
    if (halfDaySessionLast) halfDaySessionLast.addEventListener('change', updateNoOfDays);
    if (slSubTypeSick) slSubTypeSick.addEventListener('change', updateMedicalCertVisibility);
    if (slSubTypeCasual) slSubTypeCasual.addEventListener('change', updateMedicalCertVisibility);
    if (leaveStartDate) leaveStartDate.addEventListener('change', function() {
        updateEarnedLeaveDateConstraint();
        updateSickRadioAvailability();
        updateNoOfDays();
        updateHalfDayRules();
    });
    if (leaveEndDate) leaveEndDate.addEventListener('change', updateNoOfDays);
    if (uplLeaveDurationSelect) {
        uplLeaveDurationSelect.addEventListener('change', updateUplHalfDayRules);
        updateUplHalfDayRules();
    }
    if (uplHalfDaySessionFirst) uplHalfDaySessionFirst.addEventListener('change', updateUplHalfDayRules);
    if (uplHalfDaySessionLast) uplHalfDaySessionLast.addEventListener('change', updateUplHalfDayRules);
    if (medicalCertificate) medicalCertificate.addEventListener('change', function() {
        if (!medicalCertificate.files || medicalCertificate.files.length === 0) return;
        if (medicalCertificate.files[0].size > 51200) {
            alert('Medical certificate must be 50 KB or smaller.');
            medicalCertificate.value = '';
        }
    });
    if (uplDate) {
        uplDate.addEventListener('change', function() {
            if (uplEndDate) {
                uplEndDate.min = uplDate.value || '';
                if (!uplEndDate.value || uplEndDate.value < uplDate.value) {
                    uplEndDate.value = uplDate.value || '';
                }
            }
        });
    }

    document.getElementById('btnApplyLeave') && document.getElementById('btnApplyLeave').addEventListener('click', openApplyModal);
    document.getElementById('btnUnscheduledLeave') && document.getElementById('btnUnscheduledLeave').addEventListener('click', openUnscheduledModal);
    document.getElementById('btnViewPoliciesPdf') && document.getElementById('btnViewPoliciesPdf').addEventListener('click', function() {
        window.open('/assets/policies/leave_policy.pdf', '_blank');
    });
    document.getElementById('leaveApplyModalBackdrop') && document.getElementById('leaveApplyModalBackdrop').addEventListener('click', closeApplyModal);
    document.getElementById('leaveApplyModalClose') && document.getElementById('leaveApplyModalClose').addEventListener('click', closeApplyModal);
    document.getElementById('unscheduledLeaveModalBackdrop') && document.getElementById('unscheduledLeaveModalBackdrop').addEventListener('click', closeUnscheduledModal);
    document.getElementById('unscheduledLeaveModalClose') && document.getElementById('unscheduledLeaveModalClose').addEventListener('click', closeUnscheduledModal);


    function submitLeaveForm(formId, closeFn) {
        var form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            if (formId === 'leaveApplyForm') {
                var selectedType = document.getElementById('leaveTypeSelect').value;
                fd.set('leave_type', selectedType);
                fd.set('leave_duration', (leaveDurationSelect && leaveDurationSelect.value === 'half') ? 'half' : 'full');
                fd.set('half_day', (leaveDurationSelect && leaveDurationSelect.value === 'half') ? '1' : '0');
                if (leaveDurationSelect && leaveDurationSelect.value === 'half') {
                    fd.set('half_day_session', (halfDaySessionLast && halfDaySessionLast.checked) ? 'last' : 'first');
                } else {
                    fd.delete('half_day_session');
                }
                if (selectedType === 'SL') {
                    var subType = getSelectedSlSubType();
                    if (subType) {
                        fd.set('sl_sub_type', subType);
                    }
                } else {
                    fd.delete('sl_sub_type');
                }
            } else {
                fd.set('leave_type', 'UPL');
                fd.set('leave_duration', (uplLeaveDurationSelect && uplLeaveDurationSelect.value === 'half') ? 'half' : 'full');
                fd.set('half_day', (uplLeaveDurationSelect && uplLeaveDurationSelect.value === 'half') ? '1' : '0');
                if (uplLeaveDurationSelect && uplLeaveDurationSelect.value === 'half') {
                    fd.set('half_day_session', (uplHalfDaySessionLast && uplHalfDaySessionLast.checked) ? 'last' : 'first');
                } else {
                    fd.delete('half_day_session');
                }
                fd.delete('sl_sub_type');
            }
            fd.set('start_date', (formId === 'leaveApplyForm' ? document.getElementById('leaveStartDate') : document.getElementById('uplDate')).value);
            fd.set('end_date', (formId === 'leaveApplyForm' ? document.getElementById('leaveEndDate') : document.getElementById('uplEndDate')).value);
            fd.set('reason', (formId === 'leaveApplyForm' ? document.getElementById('leaveReason') : document.getElementById('uplReason')).value);
            if (formId === 'leaveApplyForm') {
                var cert = document.getElementById('medicalCertificate');
                if (cert && cert.files && cert.files.length) fd.append('medical_certificate', cert.files[0]);
            }
            fetch('save_leave_application.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) {
                    return r.text().then(function(text) {
                        var data;
                        try {
                            data = JSON.parse(text);
                        } catch (e) {
                            throw new Error(text && text.length ? text.replace(/<[^>]+>/g, '').slice(0, 300) : ('Server error (HTTP ' + r.status + ')'));
                        }
                        if (!r.ok) {
                            throw new Error(data.message || ('HTTP ' + r.status));
                        }
                        return data;
                    });
                })
                .then(function(data) {
                    alert(data.message || (data.ok ? 'Submitted.' : 'Error.'));
                    if (data.ok) {
                        closeFn();
                        form.reset();
                        if (leaveDurationSelect) leaveDurationSelect.value = 'full';
                        if (uplLeaveDurationSelect) uplLeaveDurationSelect.value = 'full';
                        updateHalfDayRules();
                        updateUplHalfDayRules();
                        updateNoOfDays();
                    }
                })
                .catch(function(err) {
                    alert(err.message ? err.message : 'Request failed.');
                });
        });
    }
    submitLeaveForm('leaveApplyForm', closeApplyModal);
    submitLeaveForm('unscheduledLeaveForm', closeUnscheduledModal);

    document.querySelectorAll('.btn-withdraw-leave').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var appId = btn.getAttribute('data-id');
            if (!appId) return;
            if (!confirm('Are you sure you want to withdraw this leave request?')) return;
            
            var fd = new FormData();
            fd.append('application_id', appId);
            
            fetch('ajax_withdraw_leave.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    alert(data.message || (data.ok ? 'Withdrawn successfully.' : 'Error.'));
                    if (data.ok) {
                        location.reload();
                    }
                })
                .catch(function(err) {
                    alert('Request failed: ' + err.message);
                });
        });
    });
})();
</script>
