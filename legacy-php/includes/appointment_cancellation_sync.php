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
        } else {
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
    }

    // 2. registrations (specialist Today's Queue / My Clients — Allotted + appointment_date/time)
    $reg_cols_date = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_date'");
    $reg_cols_time = $conn->query("SHOW COLUMNS FROM registrations LIKE 'appointment_time'");
    if ($reg_cols_date && $reg_cols_date->num_rows > 0 && $reg_cols_time && $reg_cols_time->num_rows > 0) {
        appointment_cancellation_realign_registration_allotment($conn, $reg_id, $staff_id, $slot_date, $slot_time);
    }

    // 3. session_allocations
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0) {
        $has_updated = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'updated_at'");
        if ($staff_id > 0) {
            $sa_sql = ($has_updated && $has_updated->num_rows > 0)
                ? "UPDATE session_allocations SET status = 'cancelled', updated_at = NOW() WHERE registration_id = ? AND staff_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = TIME(?) AND LOWER(TRIM(COALESCE(status,''))) != 'cancelled'"
                : "UPDATE session_allocations SET status = 'cancelled' WHERE registration_id = ? AND staff_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = TIME(?) AND LOWER(TRIM(COALESCE(status,''))) != 'cancelled'";
            $up_sa = $conn->prepare($sa_sql);
            if ($up_sa) {
                $up_sa->bind_param('iiss', $reg_id, $staff_id, $slot_date, $slot_time);
                $up_sa->execute();
                $up_sa->close();
            }
        } else {
            $sa_sql = ($has_updated && $has_updated->num_rows > 0)
                ? "UPDATE session_allocations SET status = 'cancelled', updated_at = NOW() WHERE registration_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = TIME(?) AND LOWER(TRIM(COALESCE(status,''))) != 'cancelled'"
                : "UPDATE session_allocations SET status = 'cancelled' WHERE registration_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = TIME(?) AND LOWER(TRIM(COALESCE(status,''))) != 'cancelled'";
            $up_sa = $conn->prepare($sa_sql);
            if ($up_sa) {
                $up_sa->bind_param('iss', $reg_id, $slot_date, $slot_time);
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

/**
 * Safely update registrations allotment pointer:
 * - If current allotment matches the cancelled session:
 *   Check if this registration has ANOTHER active booking in appointment_requests or session_allocations.
 *   If another active booking exists, re-point registrations to that active booking.
 *   If no active booking remains, set appointment_status = 'Cancelled', appointment_date = NULL, appointment_time = NULL, allotted_staff_id = NULL.
 */
function appointment_cancellation_realign_registration_allotment(
    mysqli $conn,
    int $reg_id,
    int $staff_id,
    string $slot_date,
    string $slot_time
): void {
    if ($reg_id <= 0) return;

    $stmt = $conn->prepare("SELECT allotted_staff_id, appointment_date, appointment_time FROM registrations WHERE id = ? LIMIT 1");
    if (!$stmt) return;
    $stmt->bind_param("i", $reg_id);
    $stmt->execute();
    $curr = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$curr) return;

    $curr_staff = (int)($curr['allotted_staff_id'] ?? 0);
    $curr_date = trim((string)($curr['appointment_date'] ?? ''));
    $curr_time = trim((string)($curr['appointment_time'] ?? ''));
    if (strlen($curr_time) === 5) $curr_time .= ':00';
    if (strlen($slot_time) === 5) $slot_time .= ':00';

    $matches = false;
    if ($curr_date !== '' && $curr_date === $slot_date && substr($curr_time, 0, 5) === substr($slot_time, 0, 5)) {
        if ($staff_id <= 0 || $curr_staff === $staff_id) {
            $matches = true;
        }
    }

    if (!$matches && $curr_staff > 0 && $staff_id > 0 && $curr_staff === $staff_id && $slot_date === '') {
        $matches = true;
    }

    if (!$matches) {
        // Registration is already pointing to a different session / specialist. Do not overwrite it!
        return;
    }

    // Current pointer matches the session being cancelled. Look for another active booking.
    $next_booking = null;
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0) {
        $next_stmt = $conn->prepare("
            SELECT assigned_staff_id, requested_date, slot_start_time
            FROM appointment_requests
            WHERE registration_id = ?
              AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'rejected')
              AND NOT (requested_date = ? AND TIME(slot_start_time) = TIME(?))
            ORDER BY requested_date ASC, slot_start_time ASC
            LIMIT 1
        ");
        if ($next_stmt) {
            $next_stmt->bind_param("iss", $reg_id, $slot_date, $slot_time);
            $next_stmt->execute();
            $next_booking = $next_stmt->get_result()->fetch_assoc();
            $next_stmt->close();
        }
    }

    if (!$next_booking) {
        $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
        if ($sa_tbl && $sa_tbl->num_rows > 0) {
            $next_sa = $conn->prepare("
                SELECT staff_id AS assigned_staff_id, scheduled_date AS requested_date, scheduled_time AS slot_start_time
                FROM session_allocations
                WHERE registration_id = ?
                  AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelled'
                  AND NOT (scheduled_date = ? AND TIME(scheduled_time) = TIME(?))
                ORDER BY scheduled_date ASC, scheduled_time ASC
                LIMIT 1
            ");
            if ($next_sa) {
                $next_sa->bind_param("iss", $reg_id, $slot_date, $slot_time);
                $next_sa->execute();
                $next_booking = $next_sa->get_result()->fetch_assoc();
                $next_sa->close();
            }
        }
    }

    if ($next_booking && !empty($next_booking['requested_date'])) {
        $n_staff = (int)($next_booking['assigned_staff_id'] ?? 0);
        $n_date = (string)$next_booking['requested_date'];
        $n_time = (string)$next_booking['slot_start_time'];
        $up = $conn->prepare("
            UPDATE registrations
            SET allotted_staff_id = ?,
                appointment_date = ?,
                appointment_time = ?,
                appointment_status = 'Allotted'
            WHERE id = ?
        ");
        if ($up) {
            $up->bind_param("issi", $n_staff, $n_date, $n_time, $reg_id);
            $up->execute();
            $up->close();
        }
    } else {
        $up = $conn->prepare("
            UPDATE registrations
            SET allotted_staff_id = NULL,
                appointment_date = NULL,
                appointment_time = NULL,
                appointment_status = 'Cancelled'
            WHERE id = ?
        ");
        if ($up) {
            $up->bind_param("i", $reg_id);
            $up->execute();
            $up->close();
        }
    }
}

/**
 * Synchronize cancellation originating from session_allocations, appointment_requests, or scheduler.
 * Uniformly marks the matching appointment, request, session, and registration as cancelled across all modules.
 */
function appointment_cancellation_sync_from_session_allocation(
    mysqli $conn,
    int $reg_id,
    int $staff_id,
    string $slot_date,
    string $slot_time,
    int $request_id = 0,
    int $appointment_id = 0,
    string $cancel_reason = ''
): bool {
    if ($reg_id <= 0) return false;

    if (strlen($slot_time) === 5) {
        $slot_time .= ':00';
    }

    // 1. appointments table: find and cancel matching appointment row
    $apt_tbl = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($apt_tbl && $apt_tbl->num_rows > 0) {
        if ($appointment_id > 0) {
            $up_apt = $conn->prepare("UPDATE appointments SET status = 'Cancelled', updated_at = NOW() WHERE id = ?");
            if ($up_apt) {
                $up_apt->bind_param("i", $appointment_id);
                $up_apt->execute();
                $up_apt->close();
            }
        } elseif ($slot_date !== '' && $slot_time !== '') {
            if ($staff_id > 0) {
                $up_apt = $conn->prepare("
                    UPDATE appointments
                    SET status = 'Cancelled', updated_at = NOW()
                    WHERE registration_id = ?
                      AND (staff_id = ? OR staff_id IS NULL OR staff_id = 0)
                      AND DATE(start_time) = ?
                      AND TIME(start_time) = TIME(?)
                      AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelled'
                ");
                if ($up_apt) {
                    $up_apt->bind_param("iiss", $reg_id, $staff_id, $slot_date, $slot_time);
                    $up_apt->execute();
                    $up_apt->close();
                }
            } else {
                $up_apt = $conn->prepare("
                    UPDATE appointments
                    SET status = 'Cancelled', updated_at = NOW()
                    WHERE registration_id = ?
                      AND DATE(start_time) = ?
                      AND TIME(start_time) = TIME(?)
                      AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelled'
                ");
                if ($up_apt) {
                    $up_apt->bind_param("iss", $reg_id, $slot_date, $slot_time);
                    $up_apt->execute();
                    $up_apt->close();
                }
            }
        }
    }

    // 2. appointment_requests table: cancel matching request
    $ar_tbl = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($ar_tbl && $ar_tbl->num_rows > 0) {
        if ($request_id > 0) {
            $up_ar = $conn->prepare("UPDATE appointment_requests SET status = 'cancelled' WHERE id = ?");
            if ($up_ar) {
                $up_ar->bind_param("i", $request_id);
                $up_ar->execute();
                $up_ar->close();
            }
        } elseif ($slot_date !== '' && $slot_time !== '') {
            if ($staff_id > 0) {
                $up_ar = $conn->prepare("
                    UPDATE appointment_requests
                    SET status = 'cancelled'
                    WHERE registration_id = ?
                      AND assigned_staff_id = ?
                      AND requested_date = ?
                      AND TIME(slot_start_time) = TIME(?)
                      AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'rejected')
                ");
                if ($up_ar) {
                    $up_ar->bind_param("iiss", $reg_id, $staff_id, $slot_date, $slot_time);
                    $up_ar->execute();
                    $up_ar->close();
                }
            } else {
                $up_ar = $conn->prepare("
                    UPDATE appointment_requests
                    SET status = 'cancelled'
                    WHERE registration_id = ?
                      AND requested_date = ?
                      AND TIME(slot_start_time) = TIME(?)
                      AND LOWER(TRIM(COALESCE(status, ''))) NOT IN ('cancelled', 'rejected')
                ");
                if ($up_ar) {
                    $up_ar->bind_param("iss", $reg_id, $slot_date, $slot_time);
                    $up_ar->execute();
                    $up_ar->close();
                }
            }
        }
    }

    // 3. session_allocations table: cancel matching session
    $sa_tbl = $conn->query("SHOW TABLES LIKE 'session_allocations'");
    if ($sa_tbl && $sa_tbl->num_rows > 0) {
        $has_updated = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'updated_at'")->num_rows > 0;
        $has_reason = $conn->query("SHOW COLUMNS FROM session_allocations LIKE 'cancellation_reason'")->num_rows > 0;

        $reason_sql = $has_reason ? ", cancellation_reason = ?" : "";
        $updated_sql = $has_updated ? ", updated_at = NOW()" : "";

        if ($staff_id > 0 && $slot_date !== '' && $slot_time !== '') {
            $sql = "UPDATE session_allocations SET status = 'cancelled' {$reason_sql} {$updated_sql} WHERE registration_id = ? AND staff_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = TIME(?) AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelled'";
            $up_sa = $conn->prepare($sql);
            if ($up_sa) {
                if ($has_reason) {
                    $up_sa->bind_param("siiss", $cancel_reason, $reg_id, $staff_id, $slot_date, $slot_time);
                } else {
                    $up_sa->bind_param("iiss", $reg_id, $staff_id, $slot_date, $slot_time);
                }
                $up_sa->execute();
                $up_sa->close();
            }
        } elseif ($staff_id > 0) {
            $sql = "UPDATE session_allocations SET status = 'cancelled' {$reason_sql} {$updated_sql} WHERE registration_id = ? AND staff_id = ? AND session_type = 'regular' AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelled'";
            $up_sa = $conn->prepare($sql);
            if ($up_sa) {
                if ($has_reason) {
                    $up_sa->bind_param("sii", $cancel_reason, $reg_id, $staff_id);
                } else {
                    $up_sa->bind_param("ii", $reg_id, $staff_id);
                }
                $up_sa->execute();
                $up_sa->close();
            }
        } elseif ($slot_date !== '' && $slot_time !== '') {
            $sql = "UPDATE session_allocations SET status = 'cancelled' {$reason_sql} {$updated_sql} WHERE registration_id = ? AND scheduled_date = ? AND TIME(scheduled_time) = TIME(?) AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelled'";
            $up_sa = $conn->prepare($sql);
            if ($up_sa) {
                if ($has_reason) {
                    $up_sa->bind_param("siss", $cancel_reason, $reg_id, $slot_date, $slot_time);
                } else {
                    $up_sa->bind_param("iss", $reg_id, $slot_date, $slot_time);
                }
                $up_sa->execute();
                $up_sa->close();
            }
        }
    }

    // 4. registrations table: re-align allotment pointer
    appointment_cancellation_realign_registration_allotment($conn, $reg_id, $staff_id, $slot_date, $slot_time);

    // 5. DYES Session Counter
    require_once __DIR__ . '/../billing_calculator.php';
    try {
        if (detect_billing_category($conn, $reg_id) === 'DYES') {
            ensure_billing_schema($conn);
            $current_dyes_count = get_dyes_session_count($conn);
            if ($current_dyes_count > 0) {
                set_dyes_session_count($conn, $current_dyes_count - 1);
            }
        }
    } catch (Throwable $e) {}

    // 6. Refund patient_packages credit
    $tbl_pp = $conn->query("SHOW TABLES LIKE 'patient_packages'");
    if ($tbl_pp && $tbl_pp->num_rows > 0 && $staff_id > 0) {
        $st_dept = $conn->prepare('SELECT department FROM staff WHERE staff_id = ? LIMIT 1');
        if ($st_dept) {
            $st_dept->bind_param('i', $staff_id);
            $st_dept->execute();
            $sd_res = $st_dept->get_result()->fetch_assoc();
            $st_dept->close();
            if ($sd_res) {
                $cType = appointment_cancellation_credit_type_from_department((string)($sd_res['department'] ?? ''));
                if ($cType !== null) {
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
            }
        }
    }

    return true;
}
