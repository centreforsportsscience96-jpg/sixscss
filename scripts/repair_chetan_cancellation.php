<?php
/**
 * Repair script for Chetan Sidaray Munje's 2026-09-18 appointments.
 * Cancels Gayatri's duplicate booking (14:50) across appointments, appointment_requests, and session_allocations,
 * and allows configuring S Shivani's booking (16:00).
 *
 * Usage:
 * - Browser: Visit /scripts/repair_chetan_cancellation.php (IT/Admin session required)
 *   Optional GET parameters:
 *     ?restore_shivani=1  (Restores Shivani's 16:00 booking if it was mistakenly cancelled)
 *     ?restore_shivani=0  (Leaves Shivani's 16:00 booking as Cancelled)
 *     ?dry_run=1          (Preview changes without committing)
 * - CLI: php scripts/repair_chetan_cancellation.php [--restore-shivani=1|0] [--dry-run]
 */
declare(strict_types=1);
require_once __DIR__ . '/../includes/session_init.php';
require_once __DIR__ . '/../includes/appointment_cancellation_sync.php';

$is_cli = (php_sapi_name() === 'cli');
if (!$is_cli) {
    $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
    $effective_role = function_exists('rbac_session_effective_role') ? strtolower(trim(rbac_session_effective_role())) : $role;
    $allowed = ['it support', 'it', 'admin', 'super admin', 'director'];
    if (!in_array($role, $allowed, true) && !in_array($effective_role, $allowed, true)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    if ($is_cli) {
        fwrite(STDERR, "Database connection failed.\n");
        exit(1);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => 'Database connection failed']);
    exit;
}
$conn->set_charset('utf8mb4');

$restore_shivani = false;
$dry_run = false;

if ($is_cli) {
    global $argv;
    $args = $argv ?? [];
    foreach ($args as $arg) {
        if ($arg === '--restore-shivani' || $arg === '--restore-shivani=1') $restore_shivani = true;
        if ($arg === '--dry-run') $dry_run = true;
    }
} else {
    $restore_shivani = isset($_GET['restore_shivani']) && (string)$_GET['restore_shivani'] === '1';
    $dry_run = isset($_GET['dry_run']) && (string)$_GET['dry_run'] === '1';
}

$report = [
    'target_date' => '2026-09-18',
    'dry_run' => $dry_run,
    'restore_shivani' => $restore_shivani,
    'registration' => null,
    'gayatri_cancelled' => [],
    'shivani_updated' => [],
    'registrations_updated' => null,
    'errors' => [],
];

// 1. Locate Chetan's registration
$reg_stmt = $conn->prepare("
    SELECT id, full_name, phone, email, allotted_staff_id, appointment_date, appointment_time, appointment_status
    FROM registrations
    WHERE phone = '9686137640'
       OR full_name LIKE '%Chetan%' AND full_name LIKE '%munje%'
    LIMIT 1
");
$reg_stmt->execute();
$reg = $reg_stmt->get_result()->fetch_assoc();
$reg_stmt->close();

if (!$reg) {
    $report['errors'][] = "Athlete registration for Chetan sidaray munje not found.";
    output_result($report, $is_cli);
    exit;
}

$reg_id = (int)$reg['id'];
$report['registration'] = $reg;

if (!$dry_run) {
    $conn->begin_transaction();
}

try {
    // 2. Locate and Cancel Gayatri's records on 2026-09-18 (2:50 PM / 14:50)
    // A) appointments table
    $apt_q = $conn->prepare("
        SELECT a.id, a.staff_id, a.start_time, a.status, s.full_name AS specialist_name
        FROM appointments a
        LEFT JOIN staff s ON s.staff_id = a.staff_id
        WHERE a.registration_id = ?
          AND DATE(a.start_time) = '2026-09-18'
          AND (TIME(a.start_time) BETWEEN '14:40:00' AND '15:10:00' OR s.full_name LIKE '%Gayatri%' OR s.full_name LIKE '%Gayathri%')
    ");
    $apt_q->bind_param("i", $reg_id);
    $apt_q->execute();
    $apts = $apt_q->get_result()->fetch_all(MYSQLI_ASSOC);
    $apt_q->close();

    foreach ($apts as $ap) {
        $apt_id = (int)$ap['id'];
        $report['gayatri_cancelled']['appointments'][] = [
            'id' => $apt_id,
            'specialist' => $ap['specialist_name'] ?? 'Gayatri',
            'start_time' => $ap['start_time'],
            'previous_status' => $ap['status'],
            'new_status' => 'Cancelled'
        ];
        if (!$dry_run) {
            $up = $conn->prepare("UPDATE appointments SET status = 'Cancelled', updated_at = NOW() WHERE id = ?");
            $up->bind_param("i", $apt_id);
            $up->execute();
            $up->close();
        }
    }

    // B) appointment_requests table
    $ar_q = $conn->prepare("
        SELECT ar.id, ar.assigned_staff_id, ar.requested_date, ar.slot_start_time, ar.status, s.full_name AS specialist_name
        FROM appointment_requests ar
        LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
        WHERE ar.registration_id = ?
          AND ar.requested_date = '2026-09-18'
          AND (TIME(ar.slot_start_time) BETWEEN '14:40:00' AND '15:10:00' OR s.full_name LIKE '%Gayatri%' OR s.full_name LIKE '%Gayathri%')
    ");
    $ar_q->bind_param("i", $reg_id);
    $ar_q->execute();
    $ars = $ar_q->get_result()->fetch_all(MYSQLI_ASSOC);
    $ar_q->close();

    foreach ($ars as $req) {
        $req_id = (int)$req['id'];
        $report['gayatri_cancelled']['appointment_requests'][] = [
            'id' => $req_id,
            'specialist' => $req['specialist_name'] ?? 'Gayatri',
            'time' => $req['slot_start_time'],
            'previous_status' => $req['status'],
            'new_status' => 'cancelled'
        ];
        if (!$dry_run) {
            $up = $conn->prepare("UPDATE appointment_requests SET status = 'cancelled' WHERE id = ?");
            $up->bind_param("i", $req_id);
            $up->execute();
            $up->close();
        }
    }

    // C) session_allocations table
    $sa_q = $conn->prepare("
        SELECT sa.id, sa.staff_id, sa.scheduled_date, sa.scheduled_time, sa.status, s.full_name AS specialist_name
        FROM session_allocations sa
        LEFT JOIN staff s ON s.staff_id = sa.staff_id
        WHERE sa.registration_id = ?
          AND sa.scheduled_date = '2026-09-18'
          AND (TIME(sa.scheduled_time) BETWEEN '14:40:00' AND '15:10:00' OR s.full_name LIKE '%Gayatri%' OR s.full_name LIKE '%Gayathri%')
    ");
    $sa_q->bind_param("i", $reg_id);
    $sa_q->execute();
    $sas = $sa_q->get_result()->fetch_all(MYSQLI_ASSOC);
    $sa_q->close();

    foreach ($sas as $sa) {
        $sa_id = (int)$sa['id'];
        $report['gayatri_cancelled']['session_allocations'][] = [
            'id' => $sa_id,
            'specialist' => $sa['specialist_name'] ?? 'Gayatri',
            'time' => $sa['scheduled_time'],
            'previous_status' => $sa['status'],
            'new_status' => 'cancelled'
        ];
        if (!$dry_run) {
            $up = $conn->prepare("UPDATE session_allocations SET status = 'cancelled', updated_at = NOW() WHERE id = ?");
            $up->bind_param("i", $sa_id);
            $up->execute();
            $up->close();
        }
    }

    // 3. Inspect or Restore S Shivani's booking (16:00 / 4:00 PM)
    $shiv_q = $conn->prepare("
        SELECT ar.id, ar.assigned_staff_id, ar.requested_date, ar.slot_start_time, ar.status, s.full_name AS specialist_name
        FROM appointment_requests ar
        LEFT JOIN staff s ON s.staff_id = ar.assigned_staff_id
        WHERE ar.registration_id = ?
          AND ar.requested_date = '2026-09-18'
          AND (TIME(ar.slot_start_time) >= '15:30:00' OR s.full_name LIKE '%Shivani%')
    ");
    $shiv_q->bind_param("i", $reg_id);
    $shiv_q->execute();
    $shiv_requests = $shiv_q->get_result()->fetch_all(MYSQLI_ASSOC);
    $shiv_q->close();

    $shivani_staff_id = 0;
    foreach ($shiv_requests as $s_req) {
        $s_id = (int)$s_req['id'];
        $shivani_staff_id = (int)$s_req['assigned_staff_id'];
        $report['shivani_updated']['appointment_requests'][] = [
            'id' => $s_id,
            'specialist' => $s_req['specialist_name'] ?? 'S Shivani',
            'time' => $s_req['slot_start_time'],
            'current_status' => $s_req['status'],
            'action' => $restore_shivani ? 'Restored to assigned' : 'Unchanged'
        ];
        if ($restore_shivani && !$dry_run) {
            $up_s = $conn->prepare("UPDATE appointment_requests SET status = 'assigned' WHERE id = ?");
            $up_s->bind_param("i", $s_id);
            $up_s->execute();
            $up_s->close();
        }
    }

    if ($restore_shivani && $shivani_staff_id > 0 && !$dry_run) {
        // Restore session allocation for Shivani
        $up_ssa = $conn->prepare("
            UPDATE session_allocations
            SET status = 'scheduled', updated_at = NOW()
            WHERE registration_id = ?
              AND scheduled_date = '2026-09-18'
              AND (staff_id = ? OR TIME(scheduled_time) >= '15:30:00')
        ");
        $up_ssa->bind_param("ii", $reg_id, $shivani_staff_id);
        $up_ssa->execute();
        $up_ssa->close();
    }

    // 4. Update registrations table allotment pointer
    if (!$dry_run) {
        if ($restore_shivani && $shivani_staff_id > 0) {
            $up_r = $conn->prepare("
                UPDATE registrations
                SET allotted_staff_id = ?,
                    appointment_date = '2026-09-18',
                    appointment_time = '16:00:00',
                    appointment_status = 'Allotted'
                WHERE id = ?
            ");
            $up_r->bind_param("ii", $shivani_staff_id, $reg_id);
            $up_r->execute();
            $up_r->close();
            $report['registrations_updated'] = [
                'allotted_staff_id' => $shivani_staff_id,
                'appointment_date' => '2026-09-18',
                'appointment_time' => '16:00:00',
                'appointment_status' => 'Allotted'
            ];
        } else {
            // Gayatri cancelled, Shivani cancelled -> registrations marked Cancelled
            $up_r = $conn->prepare("
                UPDATE registrations
                SET allotted_staff_id = NULL,
                    appointment_date = NULL,
                    appointment_time = NULL,
                    appointment_status = 'Cancelled'
                WHERE id = ?
            ");
            $up_r->bind_param("i", $reg_id);
            $up_r->execute();
            $up_r->close();
            $report['registrations_updated'] = [
                'allotted_staff_id' => null,
                'appointment_date' => null,
                'appointment_time' => null,
                'appointment_status' => 'Cancelled'
            ];
        }
        $conn->commit();
    }

} catch (Throwable $e) {
    if (!$dry_run) $conn->rollback();
    $report['errors'][] = $e->getMessage();
}

$conn->close();
output_result($report, $is_cli);

function output_result(array $report, bool $is_cli): void {
    if ($is_cli) {
        echo json_encode($report, JSON_PRETTY_PRINT) . "\n";
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($report, JSON_PRETTY_PRINT);
}
