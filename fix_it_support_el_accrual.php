<?php
/**
 * One-time repair script: Fix EL accrual for IT Support staff.
 *
 * Root cause: save_it_staff_attendance.php stored all non-specialist
 * attendance rows with role='Admin', but leave_policy_sync_earned_leave_balance()
 * queries by the user's actual role. IT Support records were invisible to the
 * EL counter → 0 working days → 0 EL even with 21 days present.
 *
 * This script:
 *  1. Finds all IT Support users.
 *  2. Updates staff_attendance rows for those users from role='Admin' → role='IT Support'.
 *  3. Re-syncs the EL balance for every IT Support user.
 *
 * Run ONCE from the browser (must be logged in as IT Support / Admin).
 * Access: https://yoursite/fix_it_support_el_accrual.php
 */

require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/includes/leave_policy_settings.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("DB connection failed.");
}
$conn->query("SET time_zone = '+05:30'");

$policy = leave_policy_get_settings($conn);

// ── Step 1: Find all IT Support users ──────────────────────────────────────
$itUsers = [];
$res = $conn->query("SELECT id, role, COALESCE(full_name, username) AS name FROM users WHERE role = 'IT Support' AND is_active = 1");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $itUsers[] = $r;
    }
}

echo "<h2>IT Support EL Accrual Repair</h2>";
echo "<pre style='font-family:monospace;background:#f4f8fb;padding:16px;border-radius:8px;'>";

if (empty($itUsers)) {
    echo "No active IT Support users found.\n";
} else {
    echo "Found " . count($itUsers) . " IT Support user(s).\n\n";

    foreach ($itUsers as $user) {
        $uid = (int) $user['id'];
        $name = $user['name'];

        // ── Step 2: Fix wrongly-stored role='Admin' rows ──────────────────
        $upd = $conn->prepare(
            "UPDATE staff_attendance SET role = 'IT Support', updated_at = NOW()
             WHERE user_id = ? AND role = 'Admin'"
        );
        $upd->bind_param("i", $uid);
        $upd->execute();
        $fixed = $upd->affected_rows;
        $upd->close();

        echo "[$uid] $name — corrected $fixed attendance row(s) from role='Admin' → 'IT Support'\n";

        // ── Step 3: Re-sync EL balance ────────────────────────────────────
        $result = leave_policy_sync_earned_leave_balance($conn, $uid, 'IT Support', $policy);

        echo "       Working days (cycle-to-date): {$result['working_days']}\n";
        echo "       EL Earned:      {$result['earned_total']} day(s)\n";
        echo "       EL Used:        {$result['used_days']} day(s)\n";
        echo "       Carry Forward:  {$result['carry_forward']} day(s)\n";
        echo "       EL Balance NOW: {$result['balance']} day(s)\n\n";
    }

    echo "── Done. Reload the My Attendance page to see the updated balance. ──\n";
}

echo "</pre>";

$conn->close();
?>