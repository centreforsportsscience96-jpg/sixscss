<?php
/**
 * Keep appointment cancellation consistent across appointments, appointment_requests,
 * registrations, and session_allocations (used by front desk, specialist workspace, scheduler).
 */
declare(strict_types=1);

/**
 * Resolve physio/snc/psych credit column from a department label.
 */
function appointment_cancellation_credit_type_from_department(string $deptLabel): ?string
{
    $label = strtolower(trim($deptLabel));
    if ($label === '') {
        return null;
    }
    if (strpos($label, 'physio') !== false) {
        return 'physio';
    }
    if (
        strpos($label, 'strength') !== false
        || strpos($label, 'conditioning') !== false
        || strpos($label, 's and c') !== false
        || strpos($label, 's&c') !== false
        || $label === 'snc'
    ) {
        return 'snc';
    }
    if (strpos($label, 'psych') !== false) {
        return 'psych';
    }
    return null;
}

/**
 * @param array{id:int,registration_id?:int,staff_id?:int,department_id?:int,start_time?:string,end_time?:string} $appointmentRow
 */
function appointment_cancellation_sync_related_records(mysqli $conn, array $appointmentRow): void
{
    $appointment_id = (int)($appointmentRow['id'] ?? 0);
    $reg_id = (int)($appointmentRow['registration_id'] ?? 0);
    $staff_id = (int)($appointmentRow['staff_id'] ?? 0);
    $dept_id = (int)($appointmentRow['department_id'] ?? 0);
    $start_sql = trim((string)($appointmentRow['start_time'] ?? ''));

    if ($appointment_id <= 0 || $reg_id <= 0 || $start_sql === '') {
        return;
    }

    $start_ts = strtotime($start_sql);
    if (!$start_ts) {
        return;
    }

    $slot_date = date('Y-m-d', $start_ts);
    $slot_time = date('H:i:s', $start_ts);

    // 1. appointment_requests (front desk Booked Appointments + specialist Appointments tab)
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0) {
        if ($staff_id > 0) {
            $ar_up = $conn->prepare("
                UPDATE appointment_requests
                SET status = 'cancelled'
                WHERE registration_id = ?
                  AND assigned_staff_id = ?
                  AND requested_date = ?
                  AND TIME(slot_start_time) = TIME(?)
                  AND LOWER(TRIM(COALESCE(status,''))) NOT IN ('cancelled','rejected')
            ");
            if ($ar_up) {
                $ar_up->bind_param('iiss', $reg_id, $staff_id, $slot_date, $slot_time);
                $ar_up->execute();
                $ar_up->close();
            }
        }
        $ar_up2 = $conn->prepare("
            UPDATE appointment_requests
            SET status = 'cancelled'
            WHERE registration_id = ?
              AND requested_date = ?
              AND TIME(slot_start_time) = TIME(?)
              AND LOWER(TRIM(COALESCE(status,''))) NOT IN ('cancelled','rejected')
        ");
        if ($ar_up2) {
            $ar_up2->bind_param('iss', $reg_id, $slot_date, $slot_time);
            $ar_up2->execute();
            $ar_up2->close();
        }
    }

    // 2. registrations (specialist Today's Queue / My Clients — Allotted + appointment_date/time)
    $reg_cols_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'");
    $reg_cols_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'");
    if ($reg_cols_date && $reg_cols_date->num_rows > 0 && $reg_cols_time && $reg_cols_time->num_rows > 0) {
        if ($staff_id > 0) {
            $up_reg = $conn->prepare("
                UPDATE registrations
                SET appointment_status = 'Cancelled',
                    appointment_date = NULL,
                    appointment_time = NULL
                WHERE id = ?
                  AND allotted_staff_id = ?
                  AND appointment_date = ?
                  AND TIME(appointment_time) = TIME(?)
            ");
            if ($up_reg) {
                $up_reg->bind_param('iiss', $reg_id, $staff_id, $slot_date, $slot_time);
                $up_reg->execute();
                $up_reg->close();
            }
        } else {
            $up_reg = $conn->prepare("
                UPDATE registrations
                SET appointment_status = 'Cancelled',
                    appointment_date = NULL,
                    appointment_time = NULL
                WHERE id = ?
                  AND appointment_date = ?
                  AND TIME(appointment_time) = TIME(?)
            ");
            if ($up_reg) {
                $up_reg->bind_param('iss', $reg_id, $slot_date, $slot_time);
                $up_reg->execute();
                $up_reg->close();
            }
        }
    }

    // 3. session_allocations
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0) {
        $has_updated = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'updated_at'");
        if ($staff_id > 0) {
            if ($has_updated && $has_updated->num_rows > 0) {
                $up_sa = $conn->prepare("
                    UPDATE session_allocations
                    SET status = 'cancelled', updated_at = NOW()
                    WHERE registration_id = ?
                      AND staff_id = ?
                      AND scheduled_date = ?
                      AND TIME(scheduled_time) = TIME(?)
                      AND LOWER(TRIM(COALESCE(status,''))) != 'cancelled'
                ");
            } else {
                $up_sa = $conn->prepare("
                    UPDATE session_allocations
                    SET status = 'cancelled'
                    WHERE registration_id = ?
                      AND staff_id = ?
                      AND scheduled_date = ?
                      AND TIME(scheduled_time) = TIME(?)
                      AND LOWER(TRIM(COALESCE(status,''))) != 'cancelled'
                ");
            }
            if ($up_sa) {
                $up_sa->bind_param('iiss', $reg_id, $staff_id, $slot_date, $slot_time);
                $up_sa->execute();
                $up_sa->close();
            }
        }
    }

    // 4. DYES Session Counter: decrement when a booked DYES session is cancelled, symmetric with the
    // increment in book_appointment.php (the counter tracks sessions actually booked, not bills).
    require_once __DIR__ . '/../billing_calculator.php';
    try {
        if (detect_billing_category($conn, $reg_id) === 'DYES') {
            ensure_billing_schema($conn);
            $current_dyes_count = get_dyes_session_count($conn);
            if ($current_dyes_count > 0) {
                set_dyes_session_count($conn, $current_dyes_count - 1);
            }
        }
    } catch (Throwable $e) {
        // Registration lookup failed (e.g. already deleted) — nothing to decrement.
    }

    // 5. Refund one package credit when applicable
    $tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if (!$tbl_pp || $tbl_pp->num_rows === 0) {
        return;
    }

    $dept_label = '';
    if ($dept_id > 0) {
        $dn = $conn->prepare('SELECT name FROM departments WHERE id = ? LIMIT 1');
        if ($dn) {
            $dn->bind_param('i', $dept_id);
            $dn->execute();
            $dnr = $dn->get_result()->fetch_assoc();
            $dn->close();
            if ($dnr) {
                $dept_label = (string)($dnr['name'] ?? '');
            }
        }
    }
    if ($dept_label === '' && $staff_id > 0) {
        $st_dept = $conn->prepare('SELECT department FROM staff WHERE staff_id = ? LIMIT 1');
        if ($st_dept) {
            $st_dept->bind_param('i', $staff_id);
            $st_dept->execute();
            $sd_res = $st_dept->get_result()->fetch_assoc();
            $st_dept->close();
            if ($sd_res) {
                $dept_label = (string)($sd_res['department'] ?? '');
            }
        }
    }

    $cType = appointment_cancellation_credit_type_from_department($dept_label);
    if ($cType === null) {
        return;
    }

    // Refund into a row that actually has usage on this credit type — refunding the newest package
    // row unconditionally (regardless of type) was a no-op via GREATEST(0, 0-1) whenever the newest
    // row happened to be a different package type than the one the cancelled session consumed,
    // silently losing the credit instead of returning it to the row it was really taken from.
    $today_date = date('Y-m-d');
    $updPP = $conn->prepare("
        UPDATE patient_packages
        SET {$cType}_used = GREATEST(0, CAST({$cType}_used AS SIGNED) - 1),
            status = 'Active'
        WHERE registration_id = ?
          AND status IN ('Active','Completed')
          AND validity_end_date >= ?
          AND {$cType}_used > 0
        ORDER BY id DESC
        LIMIT 1
    ");
    if ($updPP) {
        $updPP->bind_param('is', $reg_id, $today_date);
        $updPP->execute();
        $updPP->close();
    }
}
