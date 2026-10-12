<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';
require_once __DIR__ . '/includes/registration_post_payment_department_allocation.php';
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

try {
    $conn = billing_db_connect();
    ensure_billing_schema($conn);
    $conn->begin_transaction();

    $athlete_id = (int)($_POST['athlete_id'] ?? 0);
    if ($athlete_id <= 0) throw new Exception("Invalid athlete ID.");

    $payment_date = trim((string)($_POST['payment_date'] ?? ''));

    $ath = fetch_athlete_row($conn, $athlete_id);
    if (!$ath) throw new Exception("Athlete not found.");

    // Parse Line Items
    $packages_desc = $_POST['package_desc'] ?? [];
    $packages_qty = $_POST['package_qty'] ?? [];
    $packages_amount = $_POST['package_amount'] ?? [];
    $products_desc = $_POST['product_desc'] ?? [];
    $products_qty = $_POST['product_qty'] ?? [];
    $products_amount = $_POST['product_amount'] ?? [];

    $lines = [];
    $subtotal = 0.0;

    foreach ($packages_desc as $idx => $desc) {
        $desc = trim((string)$desc);
        $qty = max(1, (int)($packages_qty[$idx] ?? 1));
        $amt = (float)($packages_amount[$idx] ?? 0);
        if ($desc !== '' || $amt > 0) {
            $lines[] = ['description' => $desc ?: 'Custom Package', 'qty' => $qty, 'amount' => $amt];
            $subtotal += ($amt * $qty);
        }
    }

    foreach ($products_desc as $idx => $desc) {
        $desc = trim((string)$desc);
        $qty = max(1, (int)($products_qty[$idx] ?? 1));
        $amt = (float)($products_amount[$idx] ?? 0);
        if ($desc !== '' || $amt > 0) {
            $lines[] = ['description' => $desc ?: 'Product Item', 'qty' => $qty, 'amount' => $amt];
            $subtotal += ($amt * $qty);
        }
    }

    if (empty($lines)) {
        throw new Exception("Please add at least one package or product.");
    }

    $discount = (float)($_POST['discount_amount'] ?? 0);
    $apply_gst = !empty($_POST['apply_gst']);
    
    $taxable = max(0, $subtotal - $discount);
    $gst_rate = $apply_gst ? 18.00 : 0.00;
    $cgst = round(($taxable * ($gst_rate / 2)) / 100, 2);
    $sgst = round(($taxable * ($gst_rate / 2)) / 100, 2);
    $total_payable = $taxable + $cgst + $sgst;

    if (!empty($_POST['round_off'])) {
        $total_payable = round($total_payable);
    }

    // Payment Info
    $payment_mode = trim((string)($_POST['payment_mode'] ?? 'Cash'));
    $bank_name = trim((string)($_POST['bank'] ?? ''));
    $utr_last4 = trim((string)($_POST['utr_last4'] ?? ''));
    $remarks = trim((string)($_POST['remarks'] ?? ''));

    $payment_mode_label = $payment_mode;
    if (strtolower($payment_mode) === 'online' && $utr_last4 !== '') {
        $payment_mode_label = 'Online (UTR ' . $utr_last4 . ')';
    }

    // Update Registration
    $amount_paid_str = number_format($total_payable, 2, '.', '');
    $gst_paid_str = number_format($cgst + $sgst, 2, '.', '');
    $custom_desc_text = implode(' / ', array_map(function($l) { return $l['description']; }, $lines));

    $chkPh = $conn->query("SHOW COLUMNS FROM payment_history LIKE 'description'");
    if (!$chkPh || $chkPh->num_rows === 0) {
        $conn->query("ALTER TABLE payment_history ADD COLUMN description VARCHAR(255) NULL DEFAULT NULL AFTER payment_mode");
    }
    $chkRg = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_description'");
    if (!$chkRg || $chkRg->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN billing_description VARCHAR(255) NULL DEFAULT NULL AFTER billing_category");
    }

    $stUp = $conn->prepare("UPDATE registrations SET amount_paid = ?, payment_mode = ?, billing_category = 'Regular', gst_amount = ?, bank = ?, remarks = ?, billing_description = ? WHERE id = ?");
    $stUp->bind_param("ssssssi", $amount_paid_str, $payment_mode_label, $gst_paid_str, $bank_name, $remarks, $custom_desc_text, $athlete_id);
    $stUp->execute();
    $stUp->close();

    // Auto-allocate departments if needed
    registration_auto_allocate_to_referred_department_after_payment($conn, $athlete_id);

    // Create Invoice
    $invoice_payload = [
        'athlete_id' => $athlete_id,
        'billed_to' => 'Athlete',
        'total_amount' => $taxable,
        'gst_rate' => $gst_rate,
        'cgst_amount' => $cgst,
        'sgst_amount' => $sgst,
        'status' => 'Generated',
        'notes' => 'Customisable Bill. Discount: ' . $discount . '. Payment: ' . $payment_mode_label,
        'lines' => $lines
    ];

    if ($discount > 0) {
        $invoice_payload['lines'][] = ['description' => 'Discount Applied', 'amount' => -$discount];
    }

    $payment_date_db = null;
    if ($payment_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date)) {
        $payment_date_db = $payment_date . ' ' . date('H:i:s');
        $invoice_payload['created_at'] = $payment_date_db;
    }

    $inv = insert_invoice($conn, $invoice_payload);
    upsert_completed_invoice_status($conn, $athlete_id, (string)$inv['invoice_id']);

    $payment_id = 0;
    if ($payment_date_db !== null) {
        $stHist = $conn->prepare("INSERT INTO payment_history (registration_id, amount_paid, payment_mode, description, utr_no, payment_date, invoice_id, is_invoice_generated) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
        if ($stHist) {
            $stHist->bind_param("issssss", $athlete_id, $amount_paid_str, $payment_mode_label, $custom_desc_text, $utr_last4, $payment_date_db, $inv['invoice_id']);
            $stHist->execute();
            $payment_id = (int)$conn->insert_id;
            $stHist->close();
        }
    } else {
        $stHist = $conn->prepare("INSERT INTO payment_history (registration_id, amount_paid, payment_mode, description, utr_no, payment_date, invoice_id, is_invoice_generated) VALUES (?, ?, ?, ?, ?, NOW(), ?, 1)");
        if ($stHist) {
            $stHist->bind_param("isssss", $athlete_id, $amount_paid_str, $payment_mode_label, $custom_desc_text, $utr_last4, $inv['invoice_id']);
            $stHist->execute();
            $payment_id = (int)$conn->insert_id;
            $stHist->close();
        }
    }

    // Prepare response for tax modal
    $invoice_for_tax_modal = [
        'registration_id' => $athlete_id,
        'payment_id' => $payment_id,
        'full_name' => '',
        'category' => '',
        'address' => '',
        'city' => '',
        'state' => '',
        'postal_code' => '',
        'amount_paid' => $amount_paid_str,
        'payment_mode' => $payment_mode_label,
        'gst_exempt' => !$apply_gst,
        'remarks' => $remarks,
        'payment_date' => $payment_date_db ?: date('Y-m-d H:i:s'),
        'description' => implode(' / ', array_map(function($l) { return $l['description']; }, $lines)),
    ];

    $stMeta = $conn->prepare("SELECT full_name, category, COALESCE(address,'') AS address, COALESCE(city,'') AS city, COALESCE(state,'') AS state, COALESCE(postal_code,'') AS postal_code FROM registrations WHERE id = ? LIMIT 1");
    $stMeta->bind_param("i", $athlete_id);
    $stMeta->execute();
    $rm = $stMeta->get_result();
    if ($rm && ($row = $rm->fetch_assoc())) {
        $invoice_for_tax_modal['full_name'] = $row['full_name'];
        $invoice_for_tax_modal['category'] = $row['category'];
        $invoice_for_tax_modal['address'] = $row['address'];
        $invoice_for_tax_modal['city'] = $row['city'];
        $invoice_for_tax_modal['state'] = $row['state'];
        $invoice_for_tax_modal['postal_code'] = $row['postal_code'];
    }
    $stMeta->close();

    $conn->commit();
    echo json_encode([
        'ok' => true,
        'message' => 'Custom payment completed.',
        'invoice_for_tax_modal' => $invoice_for_tax_modal
    ]);

} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) $conn->rollback();
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
