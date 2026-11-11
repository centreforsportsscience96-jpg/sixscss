<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

try {
    $raw_ids = $_POST['appointment_ids'] ?? [];
    if (!is_array($raw_ids)) {
        $raw_ids = [$raw_ids];
    }
    $appointment_ids = [];
    foreach ($raw_ids as $id) {
        $n = (int)$id;
        if ($n > 0) $appointment_ids[$n] = true;
    }
    $appointment_ids = array_keys($appointment_ids);
    if (empty($appointment_ids)) {
        throw new Exception('No appointments selected.');
    }

    $conn = billing_db_connect();
    ensure_billing_schema($conn);
    $conn->begin_transaction();

    $ph = implode(',', array_fill(0, count($appointment_ids), '?'));
    $types = str_repeat('i', count($appointment_ids));
    $sql = "
        SELECT
            a.id,
            a.registration_id,
            COALESCE(r.full_name, CONCAT('Registration #', a.registration_id)) AS athlete_name,
            COALESCE(NULLIF(TRIM(d.name), ''), NULLIF(TRIM(a.service_type), ''), 'General') AS department_name,
            COALESCE(tp.amount, tp.full_body_amount, tp.per_region_amount, 500.00) AS session_cost
        FROM appointments a
        INNER JOIN registrations r ON r.id = a.registration_id
        LEFT JOIN departments d ON d.id = a.department_id
        LEFT JOIN treatment_prices tp
            ON (
                LOWER(TRIM(tp.treatment_name)) = LOWER(TRIM(COALESCE(a.service_type, '')))
                OR LOWER(TRIM(tp.treatment_code)) = LOWER(REPLACE(TRIM(COALESCE(a.service_type, '')), ' ', '_'))
            )
        WHERE a.id IN ($ph)
          AND LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'
          AND LOWER(TRIM(COALESCE(a.billing_status, 'unbilled'))) = 'unbilled'
        FOR UPDATE
    ";
    $st = $conn->prepare($sql);
    if (!$st) {
        throw new Exception('Failed to prepare appointment query.');
    }
    $st->bind_param($types, ...$appointment_ids);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $rows[] = $row;
    }
    $st->close();

    if (empty($rows)) {
        throw new Exception('No eligible unbilled completed sessions found for selected rows.');
    }

    $first_reg = (int)($rows[0]['registration_id'] ?? 0);
    foreach ($rows as $r) {
        if ((int)($r['registration_id'] ?? 0) !== $first_reg) {
            throw new Exception('Please select sessions for the same athlete when grouping.');
        }
    }

    $total = 0.0;
    $lines = [];
    $appointment_pk_ids = [];
    $athlete_name = trim((string)($rows[0]['athlete_name'] ?? 'Athlete'));
    foreach ($rows as $r) {
        $appointment_pk_ids[] = (int)$r['id'];
        $cost = (float)($r['session_cost'] ?? 0);
        $total += $cost;
        $dept = trim((string)($r['department_name'] ?? 'Session'));
        $lines[] = [
            'description' => $dept . ' session (Appointment #' . (int)$r['id'] . ')',
            'amount' => $cost,
        ];
    }

    $inv = insert_invoice($conn, [
        'athlete_id' => $first_reg,
        'billed_to' => 'Athlete',
        'total_amount' => $total,
        'installment_plan' => 0,
        'number_of_installments' => 1,
        'status' => 'Generated',
        'notes' => 'Generated from pay-as-you-go unbilled completed sessions.',
        'lines' => $lines,
    ]);
    $invoice_pk = (int)($inv['id'] ?? 0);
    if ($invoice_pk <= 0) {
        throw new Exception('Invoice generation failed.');
    }

    $uph = implode(',', array_fill(0, count($appointment_pk_ids), '?'));
    $utypes = 'i' . str_repeat('i', count($appointment_pk_ids));
    $update_sql = "UPDATE appointments SET billing_status = 'Invoiced', invoice_id = ? WHERE id IN ($uph)";
    $up = $conn->prepare($update_sql);
    if (!$up) {
        throw new Exception('Failed to update billing status.');
    }
    $bind_values = array_merge([$invoice_pk], $appointment_pk_ids);
    $up->bind_param($utypes, ...$bind_values);
    $up->execute();
    $up->close();

    $conn->commit();
    $conn->close();

    echo json_encode([
        'ok' => true,
        'invoice_id' => (string)($inv['invoice_id'] ?? ''),
        'invoice_pk' => $invoice_pk,
        'athlete_name' => $athlete_name,
        'session_count' => count($appointment_pk_ids),
        'total_amount' => round($total, 2),
        'print_url' => 'invoice_print.php?invoice_id=' . urlencode((string)($inv['invoice_id'] ?? '')),
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
        $conn->close();
    }
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}

