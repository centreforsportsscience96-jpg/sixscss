<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized. Please login again.']);
    exit;
}
$effective = rbac_session_effective_role();
$billing_allowed_roles = ['Admin', 'Frontdesk', 'Super Admin', 'Admin/Frontdesk', 'IT Support'];
if (!in_array($effective, $billing_allowed_roles, true)) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized to perform billing operations.']);
    exit;
}
session_write_close();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid request method.']);
    exit;
}

try {
    $conn = billing_db_connect();
    ensure_billing_schema($conn);

    $name = trim((string)($_POST['name'] ?? ''));
    $purpose = trim((string)($_POST['purpose'] ?? ''));
    $amount_raw = trim((string)($_POST['amount'] ?? '0'));
    $amount_norm = str_replace([',', ' '], '', $amount_raw);
    $amount = is_numeric($amount_norm) ? (float)$amount_norm : 0.0;
    
    $address = trim((string)($_POST['address'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $include_gst = !empty($_POST['include_gst']) && $_POST['include_gst'] !== '0' && $_POST['include_gst'] !== 'false';
    $payment_mode = trim((string)($_POST['payment_mode'] ?? 'Cash'));
    if ($payment_mode === '') {
        $payment_mode = 'Cash';
    }
    $transaction_id = trim((string)($_POST['transaction_id'] ?? ''));

    $payment_date = trim((string)($_POST['payment_date'] ?? ''));
    if ($payment_date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date)) {
        $payment_date = date('Y-m-d');
    }

    if ($name === '') {
        throw new Exception("Name is required.");
    }
    if ($purpose === '') {
        throw new Exception("Purpose is required.");
    }
    if ($amount <= 0) {
        throw new Exception("Amount must be greater than zero.");
    }

    $mode_lower = strtolower($payment_mode);
    $is_electronic = ($mode_lower === 'online' || $mode_lower === 'card' || strpos($mode_lower, 'online') !== false || strpos($mode_lower, 'card') !== false || $mode_lower === 'bank transfer');
    if ($is_electronic && $transaction_id === '') {
        throw new Exception("Transaction ID is required for " . $payment_mode . ".");
    }

    $payment_mode_label = $payment_mode;
    if ($transaction_id !== '') {
        $payment_mode_label = $payment_mode . ' (Txn: ' . $transaction_id . ')';
    }

    // GST calculation: 18% (9% CGST + 9% SGST)
    $gst_rate = $include_gst ? 18.00 : 0.00;
    $cgst_amount = $include_gst ? round(($amount * 9) / 100, 2) : 0.00;
    $sgst_amount = $include_gst ? round(($amount * 9) / 100, 2) : 0.00;
    $total_payable = round($amount + $cgst_amount + $sgst_amount, 2);

    $amount_paid_str = number_format($total_payable, 2, '.', '');
    $gst_paid_str = number_format($cgst_amount + $sgst_amount, 2, '.', '');
    $created_ts = $payment_date . ' ' . date('H:i:s');

    $conn->begin_transaction();

    // Ensure is_direct_bill and utr_no exist on registrations
    $chk_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'is_direct_bill'");
    if (!$chk_col || $chk_col->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN is_direct_bill TINYINT(1) NOT NULL DEFAULT 0");
    }
    $chk_reg_utr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'utr_no'");
    if (!$chk_reg_utr || $chk_reg_utr->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN utr_no VARCHAR(100) NULL DEFAULT NULL");
    }

    // Ensure utr_no exists on payment_history
    $chk_ph_utr = $conn->query("SHOW COLUMNS FROM payment_history LIKE 'utr_no'");
    if (!$chk_ph_utr || $chk_ph_utr->num_rows === 0) {
        $conn->query("ALTER TABLE payment_history ADD COLUMN utr_no VARCHAR(100) NULL DEFAULT NULL");
    }

    // Insert registration record so the entity is tracked in billing and completed bills
    $stReg = $conn->prepare("INSERT INTO registrations 
        (full_name, address, email, category, visit_purpose, billing_description, amount_paid, payment_mode, utr_no, gst_amount, reg_date, billing_category, is_direct_bill) 
        VALUES (?, ?, ?, 'visitor', ?, ?, ?, ?, ?, ?, ?, 'Visitor', 1)");
    if (!$stReg) {
        throw new Exception("Database error preparing registration: " . $conn->error);
    }
    $stReg->bind_param("ssssssssss", $name, $address, $email, $purpose, $purpose, $amount_paid_str, $payment_mode_label, $transaction_id, $gst_paid_str, $payment_date);
    if (!$stReg->execute()) {
        throw new Exception("Database error inserting registration: " . $stReg->error);
    }
    $reg_id = (int)$conn->insert_id;
    $stReg->close();

    if ($reg_id <= 0) {
        throw new Exception("Failed to generate registration record.");
    }

    // Build structured invoice notes
    $notes_parts = [
        'Direct Bill',
        'Payment mode: ' . $payment_mode_label,
        'Billed Name: ' . $name
    ];
    if ($transaction_id !== '') {
        $notes_parts[] = 'Ref: ' . $transaction_id;
    }
    if ($address !== '') {
        $notes_parts[] = 'Billed Address: ' . $address;
    }
    $notes_parts[] = 'Description: ' . $purpose;
    $notes_parts[] = 'Qty: 1';
    $notes_parts[] = 'Rate: ' . number_format($amount, 2, '.', '');
    if ($include_gst) {
        $notes_parts[] = 'GST (18%): ' . number_format($cgst_amount + $sgst_amount, 2, '.', '');
    } else {
        $notes_parts[] = 'GST: Nil / Exempt';
    }
    $notes_str = implode(' | ', $notes_parts);

    // Insert invoice using existing insert_invoice helper
    $inv_payload = [
        'athlete_id' => $reg_id,
        'billed_to' => 'Visitor',
        'total_amount' => $amount, // base taxable amount
        'gst_rate' => $gst_rate,
        'cgst_amount' => $cgst_amount,
        'sgst_amount' => $sgst_amount,
        'installment_plan' => 0,
        'number_of_installments' => 1,
        'status' => 'Generated',
        'notes' => $notes_str,
        'created_at' => $created_ts,
        'lines' => [
            ['description' => $purpose, 'qty' => 1, 'amount' => $amount]
        ]
    ];

    $inv = insert_invoice($conn, $inv_payload);
    $invoice_id = (string)$inv['invoice_id'];

    // Insert into payment_history so it displays in Completed Bills
    $stHist = $conn->prepare("INSERT INTO payment_history 
        (registration_id, amount_paid, payment_mode, description, utr_no, payment_date, invoice_id, is_invoice_generated, is_mail_sent) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0)");
    if (!$stHist) {
        throw new Exception("Database error preparing payment history: " . $conn->error);
    }
    $stHist->bind_param("issssss", $reg_id, $amount_paid_str, $payment_mode_label, $purpose, $transaction_id, $created_ts, $invoice_id);
    if (!$stHist->execute()) {
        throw new Exception("Database error recording payment history: " . $stHist->error);
    }
    $payment_id = (int)$conn->insert_id;
    $stHist->close();

    // Mark invoice status
    upsert_completed_invoice_status($conn, $reg_id, $invoice_id);

    $conn->commit();

    echo json_encode([
        'ok' => true,
        'message' => 'Bill completed and invoice generated successfully.',
        'invoice_id' => $invoice_id,
        'print_url' => 'invoice_print.php?invoice_id=' . urlencode($invoice_id),
        'total_amount' => $total_payable,
        'formatted_total' => '₹' . number_format($total_payable, 2),
        'billed_to' => $name,
        'purpose' => $purpose,
        'payment_mode' => $payment_mode_label,
        'transaction_id' => $transaction_id,
        'registration_id' => $reg_id,
        'payment_id' => $payment_id
    ]);

} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
    }
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}
