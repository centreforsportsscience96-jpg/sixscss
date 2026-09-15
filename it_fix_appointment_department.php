<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/rbac.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$currentUser = strtolower(trim((string) ($_SESSION['login_username'] ?? '')));
$sessionRole = rbac_session_effective_role();
$canFix = rbac_user_is_admin_equivalent($sessionRole)
    || in_array($sessionRole, ['Super Admin', 'Director', 'IT Support'], true)
    || in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true);

if (!$canFix) {
    header('Location: login.html');
    exit;
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');

function pv($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

$registration_id = (int) ($_GET['registration_id'] ?? $_POST['registration_id'] ?? 806);
$appointment_id = (int) ($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 1663);

$message = '';
$messageOk = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_department_id'])) {
    $new_dept_id = (int) $_POST['new_department_id'];
    if ($new_dept_id <= 0) {
        $message = 'Please choose a department.';
    } else {
        $conn->begin_transaction();
        try {
            $touched = [];

            // 1) appointments row (if an appointment_id was supplied)
            if ($appointment_id > 0) {
                $st = $conn->prepare("SELECT id, registration_id, staff_id, DATE(start_time) AS d, TIME(start_time) AS t FROM appointments WHERE id = ? LIMIT 1");
                $st->bind_param('i', $appointment_id);
                $st->execute();
                $apptRow = $st->get_result()->fetch_assoc();
                $st->close();
                if ($apptRow) {
                    $upd = $conn->prepare("UPDATE appointments SET department_id = ? WHERE id = ?");
                    $upd->bind_param('ii', $new_dept_id, $appointment_id);
                    $upd->execute();
                    $touched[] = 'appointments (id ' . $appointment_id . ')';

                    // 2) matching session_allocations row (same registration+staff+date+time)
                    $sa = $conn->prepare("UPDATE session_allocations SET department_id = ? WHERE registration_id = ? AND staff_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = ?");
                    $sa->bind_param('iiiss', $new_dept_id, $apptRow['registration_id'], $apptRow['staff_id'], $apptRow['d'], $apptRow['t']);
                    $sa->execute();
                    if ($sa->affected_rows > 0) {
                        $touched[] = 'session_allocations (' . $sa->affected_rows . ' row(s))';
                    }
                    $sa->close();
                }
            }

            // 3) registrations.allotted_department_id, only if this registration is the one we're targeting
            if ($registration_id > 0) {
                $rd = $conn->prepare("UPDATE registrations SET allotted_department_id = ? WHERE id = ?");
                $rd->bind_param('ii', $new_dept_id, $registration_id);
                $rd->execute();
                if ($rd->affected_rows > 0) {
                    $touched[] = 'registrations.allotted_department_id (reg ' . $registration_id . ')';
                }
                $rd->close();
            }

            $conn->commit();
            $messageOk = true;
            $message = empty($touched) ? 'No matching rows found to update.' : ('Updated: ' . implode(', ', $touched) . '.');
        } catch (Exception $e) {
            $conn->rollback();
            $message = 'Failed: ' . $e->getMessage();
        }
    }
}

// Load current state
$current = [
    'reg_allotted_dept' => null,
    'appt_dept' => null,
    'appt_dept_name' => null,
    'reg_name' => null,
    'staff_name' => null,
];

$rq = $conn->prepare("SELECT r.full_name, r.allotted_department_id, d.name AS dept_name FROM registrations r LEFT JOIN departments d ON d.id = r.allotted_department_id WHERE r.id = ? LIMIT 1");
$rq->bind_param('i', $registration_id);
$rq->execute();
$rr = $rq->get_result()->fetch_assoc();
$rq->close();
if ($rr) {
    $current['reg_name'] = $rr['full_name'];
    $current['reg_allotted_dept'] = $rr['dept_name'];
}

if ($appointment_id > 0) {
    $aq = $conn->prepare("SELECT a.department_id, d.name AS dept_name, s.full_name AS staff_name, a.start_time
        FROM appointments a
        LEFT JOIN departments d ON d.id = a.department_id
        LEFT JOIN staff s ON s.staff_id = a.staff_id
        WHERE a.id = ? LIMIT 1");
    $aq->bind_param('i', $appointment_id);
    $aq->execute();
    $ar = $aq->get_result()->fetch_assoc();
    $aq->close();
    if ($ar) {
        $current['appt_dept'] = $ar['department_id'];
        $current['appt_dept_name'] = $ar['dept_name'];
        $current['staff_name'] = $ar['staff_name'];
        $current['appt_start'] = $ar['start_time'];
    }
}

$departments = [];
$dq = $conn->query("SELECT id, name FROM departments WHERE (is_bookable = 1 OR is_bookable IS NULL) ORDER BY name");
if ($dq) {
    while ($d = $dq->fetch_assoc()) {
        $departments[] = $d;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Fix Appointment Department</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen p-8">
<div class="max-w-xl mx-auto bg-white rounded-2xl shadow p-6 space-y-5">
    <h1 class="text-lg font-black text-slate-800">Fix Appointment / Registration Department</h1>
    <p class="text-xs text-slate-500">One-off correction tool: use this to fix a mismatched department on an appointment (e.g. booked under the wrong department for a specialist mapped to multiple departments). Updates the appointments row, its matching session_allocations row, and the registration's allotted_department_id.</p>

    <?php if ($message !== ''): ?>
        <div class="rounded-xl px-4 py-3 text-sm font-medium <?php echo $messageOk ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200'; ?>">
            <?php echo pv($message); ?>
        </div>
    <?php endif; ?>

    <form method="get" class="flex gap-3">
        <div>
            <label class="block text-[10px] font-black text-slate-400 uppercase mb-1">Registration ID</label>
            <input type="number" name="registration_id" value="<?php echo pv($registration_id); ?>" class="border border-slate-200 rounded-lg px-3 py-2 text-sm w-32">
        </div>
        <div>
            <label class="block text-[10px] font-black text-slate-400 uppercase mb-1">Appointment ID</label>
            <input type="number" name="appointment_id" value="<?php echo pv($appointment_id); ?>" class="border border-slate-200 rounded-lg px-3 py-2 text-sm w-32">
        </div>
        <div class="self-end">
            <button type="submit" class="px-4 py-2 bg-slate-700 hover:bg-slate-800 text-white rounded-lg font-bold text-xs">Load</button>
        </div>
    </form>

    <div class="rounded-xl border border-slate-200 p-4 text-sm space-y-1">
        <p><span class="font-bold text-slate-600">Patient:</span> <?php echo pv($current['reg_name'] ?? '—'); ?></p>
        <p><span class="font-bold text-slate-600">Registration's current allotted department:</span> <?php echo pv($current['reg_allotted_dept'] ?? '—'); ?></p>
        <p><span class="font-bold text-slate-600">Appointment #<?php echo pv($appointment_id); ?> current department:</span> <?php echo pv($current['appt_dept_name'] ?? '—'); ?></p>
        <p><span class="font-bold text-slate-600">Specialist:</span> <?php echo pv($current['staff_name'] ?? '—'); ?></p>
        <p><span class="font-bold text-slate-600">Scheduled:</span> <?php echo pv($current['appt_start'] ?? '—'); ?></p>
    </div>

    <form method="post" class="space-y-3">
        <input type="hidden" name="registration_id" value="<?php echo pv($registration_id); ?>">
        <input type="hidden" name="appointment_id" value="<?php echo pv($appointment_id); ?>">
        <div>
            <label class="block text-[10px] font-black text-slate-400 uppercase mb-1">Correct department</label>
            <select name="new_department_id" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm">
                <option value="">— Choose department —</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?php echo (int) $d['id']; ?>"><?php echo pv($d['name']); ?> (id <?php echo (int) $d['id']; ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm">Apply Fix</button>
    </form>
</div>
</body>
</html>
<?php $conn->close(); ?>
