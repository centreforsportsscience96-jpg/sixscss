<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
$effective = rbac_session_effective_role();
$billing_allowed_roles = ['Admin', 'Frontdesk', 'Super Admin', 'Admin/Frontdesk', 'IT Support'];
if (!in_array($effective, $billing_allowed_roles, true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}
session_write_close();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

function parse_ids($val)
{
    if (is_array($val))
        return array_map('intval', $val);
    $s = trim((string)$val);
    if ($s === '')
        return [];
    $arr = explode(',', $s);
    return array_values(array_filter(array_map('intval', $arr), function ($x) {
        return $x > 0;
    }));
}
function parse_extra_selections($val)
{
    $raw = [];
    if (is_array($val)) {
        $raw = array_map('strval', $val);
    }
    else {
        $s = trim((string)$val);
        if ($s === '')
            return [];
        $raw = explode(',', $s);
    }
    $out = [];
    foreach ($raw as $token) {
        $token = trim((string)$token);
        if ($token === '')
            continue;
        if (preg_match('/^(\d+)$/', $token, $m)) {
            $out[] = $m[1] . '|base';
            continue;
        }
        if (preg_match('/^(\d+)\|(base|full_body|per_region)$/', $token, $m)) {
            $out[] = $m[1] . '|' . $m[2];
        }
    }
    return $out;
}

function auto_allocate_paid_registration_to_referred_department(mysqli $conn, int $registration_id): void
{
    if ($registration_id <= 0) return;

    $has_allotted_dept = $conn->query("SHOW COLUMNS FROM registrations LIKE 'allotted_department_id'");
    if (!$has_allotted_dept || $has_allotted_dept->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN allotted_department_id INT NULL DEFAULT NULL");
    }
    $has_referred_dept_id = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'");
    if (!$has_referred_dept_id || $has_referred_dept_id->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department_id INT NULL DEFAULT NULL");
    }

    $department_name = '';
    $department_id = 0;

    $st = $conn->prepare("SELECT refer_to_department, form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, id DESC LIMIT 1");
    if ($st) {
        $st->bind_param("i", $registration_id);
        $st->execute();
        $rs = $st->get_result();
        $row = $rs ? $rs->fetch_assoc() : null;
        $st->close();
        if ($row) {
            $department_name = trim((string)($row['refer_to_department'] ?? ''));
            $fd = json_decode((string)($row['form_data'] ?? ''), true);
            if ($department_name === '' && is_array($fd)) {
                $department_name = trim((string)($fd['refer_to_department'] ?? $fd['referred_to_department'] ?? $fd['department_referred'] ?? ''));
            }
        }
    }
    if ($department_name === '') return;

    $dept_map = ['S and C' => 'Strength & Conditioning'];
    $department_name = $dept_map[$department_name] ?? $department_name;

    $ds = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
    if ($ds) {
        $ds->bind_param("s", $department_name);
        $ds->execute();
        $dr = $ds->get_result();
        if ($dr && ($drow = $dr->fetch_assoc())) {
            $department_id = (int)($drow['id'] ?? 0);
        }
        $ds->close();
    }
    if ($department_id <= 0) return;

    $up = $conn->prepare("UPDATE registrations
        SET allotted_department_id = ?,
            allotted_staff_id = NULL,
            appointment_status = 'Allocated to Dept',
            appointment_date = NULL,
            appointment_time = NULL,
            referred_to_department_id = ?,
            referred_to_department = ?
        WHERE id = ?");
    if ($up) {
        $up->bind_param("iisi", $department_id, $department_id, $department_name, $registration_id);
        $up->execute();
        $up->close();
    }
    require_once __DIR__ . '/includes/workspace_notifications.php';
    workspace_notify_dept_allocation($conn, $registration_id, $department_id);
}

try {
    $athlete_id = (int)($_POST['athlete_id'] ?? 0);
    $billing_category = trim((string)($_POST['billing_category'] ?? ''));
    $extra_treatment = !empty($_POST['extra_treatment']) && $_POST['extra_treatment'] !== '0';
    
    // New VIP override fields
    $vip_billing_mode = trim((string)($_POST['vip_billing_mode'] ?? 'regular'));
    $vip_custom_amount = (float)($_POST['vip_custom_amount'] ?? 0);
    
    $payment_applicable = !isset($_POST['payment_applicable']) || $_POST['payment_applicable'] !== '0';
    if ($vip_billing_mode === 'vip_not_pays') $payment_applicable = false;

    $module_payment_mode = trim((string)($_POST['payment_mode'] ?? ''));
    $utr_last4 = trim((string)($_POST['utr_last4'] ?? ''));
    $opted_for_installment = !empty($_POST['opted_for_installment']) && $_POST['opted_for_installment'] !== '0';
    $number_of_installments = (int)($_POST['number_of_installments'] ?? 1);
    if ($number_of_installments <= 0) $number_of_installments = 1;

    $treatment_ids = parse_ids($_POST['treatment_ids'] ?? []);
    $extra_treatment_ids = parse_extra_selections($_POST['extra_treatment_ids'] ?? []);

    $conn = billing_db_connect();
    $conn->begin_transaction();
    $detected_category = detect_billing_category($conn, $athlete_id);
    $posted_category_upper = strtoupper($billing_category);
    if (in_array($detected_category, ['VIP', 'DYES', 'GETHNA'], true)) {
        // Always honor runtime detection for special categories, especially VIP.
        $billing_category = $detected_category;
    } elseif ($posted_category_upper === 'REGULAR' || $billing_category === 'Regular') {
        $billing_category = 'Regular';
    } elseif (in_array($posted_category_upper, ['VIP', 'DYES', 'GETHNA'], true)) {
        $billing_category = $posted_category_upper;
    } else {
        $billing_category = $detected_category;
    }
    $package_details = get_counselling_selected_package($conn, $athlete_id);
    $computed = billing_compute_payment($conn, [
        'athlete_id' => $athlete_id,
        'billing_category' => $billing_category,
        'vip_billing_mode' => $vip_billing_mode,
        'vip_custom_amount' => $vip_custom_amount,
        'extra_treatment' => $extra_treatment,
        'payment_applicable' => $payment_applicable,
        'opted_for_installment' => $opted_for_installment,
        'number_of_installments' => $number_of_installments,
        'treatment_ids' => $treatment_ids,
        'extra_treatment_ids' => $extra_treatment_ids,
        'package_details' => $package_details,
    ]);

    $athlete_total = billing_athlete_total_from_payloads($computed['invoice_payloads']);
    $resolved_category = strtoupper(trim((string)($computed['preview']['billing_category'] ?? $billing_category)));
    $amount_paid_str = number_format($athlete_total, 2, '.', '');
    if ($resolved_category === 'VIP' && !$payment_applicable) {
        $payment_mode_label = 'VIP - Payment Not Applicable';
    } elseif ($opted_for_installment) {
        $payment_mode_label = 'Installment plan';
    } else {
        $mode_norm = strtolower($module_payment_mode);
        if ($mode_norm === 'online' && preg_match('/^\d{4}$/', $utr_last4)) {
            $payment_mode_label = 'Online (UTR ' . $utr_last4 . ')';
        } elseif ($module_payment_mode !== '') {
            $payment_mode_label = $module_payment_mode;
        } else {
            $payment_mode_label = 'Paid';
        }
    }

    foreach (['amount_paid', 'payment_mode', 'billing_category'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE '" . $conn->real_escape_string($col) . "'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'amount_paid') {
                $conn->query("ALTER TABLE registrations ADD COLUMN amount_paid VARCHAR(50) NULL DEFAULT NULL");
            }
            if ($col === 'payment_mode') {
                $conn->query("ALTER TABLE registrations ADD COLUMN payment_mode VARCHAR(50) NULL DEFAULT NULL");
            }
            if ($col === 'billing_category') {
                $conn->query("ALTER TABLE registrations ADD COLUMN billing_category ENUM('DYES','GETHNA','VIP','Regular') NULL DEFAULT NULL");
            }
        }
    }

    $billing_category_save = in_array($resolved_category, ['DYES', 'GETHNA', 'VIP', 'Regular'], true) ? $resolved_category : 'Regular';
    $stUp = $conn->prepare("UPDATE registrations SET amount_paid = ?, payment_mode = ?, billing_category = ? WHERE id = ?");
    if (!$stUp) {
        throw new Exception('Could not update payment status.');
    }
    $stUp->bind_param("sssi", $amount_paid_str, $payment_mode_label, $billing_category_save, $athlete_id);
    if (!$stUp->execute()) {
        $stUp->close();
        throw new Exception('Failed to mark payment complete.');
    }
    $stUp->close();
    auto_allocate_paid_registration_to_referred_department($conn, $athlete_id);

    $invoice_for_tax_modal = [
        'registration_id' => $athlete_id,
        'full_name' => '',
        'category' => '',
        'address' => '',
        'city' => '',
        'state' => '',
        'postal_code' => '',
        'amount_paid' => $amount_paid_str,
        'payment_mode' => $payment_mode_label,
    ];
    $stMeta = $conn->prepare("SELECT full_name, category, COALESCE(address,'') AS address, COALESCE(city,'') AS city, COALESCE(state,'') AS state, COALESCE(postal_code,'') AS postal_code FROM registrations WHERE id = ? LIMIT 1");
    if ($stMeta) {
        $stMeta->bind_param("i", $athlete_id);
        $stMeta->execute();
        $rm = $stMeta->get_result();
        if ($rm && ($row = $rm->fetch_assoc())) {
            $invoice_for_tax_modal['full_name'] = (string)($row['full_name'] ?? '');
            $invoice_for_tax_modal['category'] = (string)($row['category'] ?? '');
            $invoice_for_tax_modal['address'] = (string)($row['address'] ?? '');
            $invoice_for_tax_modal['city'] = (string)($row['city'] ?? '');
            $invoice_for_tax_modal['state'] = (string)($row['state'] ?? '');
            $invoice_for_tax_modal['postal_code'] = (string)($row['postal_code'] ?? '');
        }
        $stMeta->close();
    }

    $conn->commit();
    $conn->close();

    echo json_encode([
        'ok' => true,
        'message' => 'Payment completed.',
        'preview' => $computed['preview'],
        'amount_paid_recorded' => $amount_paid_str,
        'invoice_for_tax_modal' => $invoice_for_tax_modal,
    ]);
}
catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
        $conn->close();
    }
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
