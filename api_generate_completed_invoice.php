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
    $athlete_id = (int)($_POST['athlete_id'] ?? 0);
    $amount_raw = trim((string)($_POST['amount_paid'] ?? '0'));
    $amount_norm = str_replace([',', ' '], '', $amount_raw);
    $amount = is_numeric($amount_norm) ? (float)$amount_norm : 0.0;
    $payment_mode = trim((string)($_POST['payment_mode'] ?? 'Auto-Paid'));
    $reference = trim((string)($_POST['reference_no'] ?? ''));
    $display_invoice_no = trim((string)($_POST['display_invoice_no'] ?? ''));
    $invoice_date = trim((string)($_POST['invoice_date'] ?? ''));
    $billed_address = trim((string)($_POST['billed_address'] ?? 'Bangalore'));
    $description = trim((string)($_POST['description'] ?? 'Sports science services'));
    $qty = max(1, (int)($_POST['qty'] ?? 1));
    $rate_raw = trim((string)($_POST['rate'] ?? '0'));
    $rate = is_numeric(str_replace([',', ' '], '', $rate_raw)) ? (float)str_replace([',', ' '], '', $rate_raw) : $amount;
    $gst_exempt = !empty($_POST['gst_exempt']) && $_POST['gst_exempt'] !== '0';

    if ($athlete_id <= 0) throw new Exception('Invalid athlete id.');
    if ($amount < 0) throw new Exception('Amount cannot be negative.');

    $conn = billing_db_connect();
    ensure_billing_schema($conn);
    $chk = $conn->prepare("SELECT 1 FROM completed_bill_invoice_status WHERE registration_id = ? AND is_invoice_generated = 1 LIMIT 1");
    if ($chk) {
        $chk->bind_param("i", $athlete_id);
        $chk->execute();
        $cr = $chk->get_result();
        $already = $cr && $cr->num_rows > 0;
        $chk->close();
        if ($already) throw new Exception('Invoice already generated for this completed bill.');
    }
    $conn->begin_transaction();
    $effective_amount = round($qty * $rate, 2);
    if ($effective_amount <= 0) $effective_amount = $amount;
    $tax_info = [
        'gst_exempt' => $gst_exempt,
        'gst_rate' => (float)($_POST['gst_rate'] ?? 18.00),
        'cgst_amount' => (float)($_POST['cgst_amount'] ?? 0.00),
        'sgst_amount' => (float)($_POST['sgst_amount'] ?? 0.00),
    ];
    $inv = create_invoice_for_completed_bill($conn, $athlete_id, $effective_amount, $payment_mode, $reference, $tax_info, $description);
    $notes_bits = [];
    if ($display_invoice_no !== '') $notes_bits[] = 'Display Invoice No: ' . $display_invoice_no;
    if ($invoice_date !== '') $notes_bits[] = 'Invoice Date: ' . $invoice_date;
    if ($billed_address !== '') $notes_bits[] = 'Billed Address: ' . $billed_address;
    if ($description !== '') $notes_bits[] = 'Description: ' . $description;
    $notes_bits[] = 'Qty: ' . $qty;
    $notes_bits[] = 'Rate: ' . number_format($rate, 2, '.', '');
    if ($notes_bits) {
        $n = implode(' | ', $notes_bits);
        $stn = $conn->prepare("UPDATE invoices SET notes = CONCAT(COALESCE(notes,''), ' | ', ?) WHERE invoice_id = ?");
        if ($stn) {
            $stn->bind_param("ss", $n, $inv['invoice_id']);
            $stn->execute();
            $stn->close();
        }
    }
    upsert_completed_invoice_status($conn, $athlete_id, (string)$inv['invoice_id']);
    $conn->commit();
    $conn->close();

    echo json_encode([
        'ok' => true,
        'invoice_id' => (string)$inv['invoice_id'],
        'print_url' => 'invoice_print.php?invoice_id=' . urlencode((string)$inv['invoice_id']),
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        $conn->rollback();
        $conn->close();
    }
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}

