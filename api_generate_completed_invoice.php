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

    $payment_id = (int)($_POST['payment_id'] ?? 0);

    $conn = billing_db_connect();
    ensure_billing_schema($conn);

    if ($payment_id > 0) {
        $chk = $conn->prepare("SELECT is_invoice_generated, registration_id, invoice_id FROM payment_history WHERE id = ? LIMIT 1");
        if ($chk) {
            $chk->bind_param("i", $payment_id);
            $chk->execute();
            $cr = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($cr) {
                if ((int)$cr['is_invoice_generated'] === 1) {
                    // Already generated for this exact payment (e.g. a prior "Generate" click did
                    // succeed but the confirmation popup was blocked, leaving the page state stale).
                    // Hand back the existing invoice instead of a dead-end error — the "Generate
                    // Invoice" button's success handler treats this identically to a fresh generation.
                    $existing_invoice_id = trim((string)($cr['invoice_id'] ?? ''));
                    if ($existing_invoice_id !== '') {
                        echo json_encode([
                            'ok' => true,
                            'already_generated' => true,
                            'invoice_id' => $existing_invoice_id,
                            'print_url' => 'invoice_print.php?invoice_id=' . urlencode($existing_invoice_id),
                        ]);
                        $conn->close();
                        exit;
                    }
                    throw new Exception('Invoice already generated for this payment.');
                }
                $athlete_id = (int)$cr['registration_id'];
            }
        }
    } else {
        // Fallback: search for the latest payment for this athlete that doesn't have an invoice generated
        $chk = $conn->prepare("SELECT id FROM payment_history WHERE registration_id = ? AND is_invoice_generated = 0 ORDER BY payment_date DESC, id DESC LIMIT 1");
        if ($chk) {
            $chk->bind_param("i", $athlete_id);
            $chk->execute();
            $res = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($res) {
                $payment_id = (int)$res['id'];
            }
        }
    }

    // Secondary fallback for legacy compatibility
    if ($payment_id <= 0 && $athlete_id > 0) {
        $chk = $conn->prepare("SELECT 1 FROM payment_history WHERE registration_id = ? AND is_invoice_generated = 1 LIMIT 1");
        if ($chk) {
            $chk->bind_param("i", $athlete_id);
            $chk->execute();
            $already = $chk->get_result()->num_rows > 0;
            $chk->close();
            if ($already) {
                throw new Exception('Invoice already generated for this completed bill.');
            }
        }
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
    if ($invoice_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoice_date)) {
        $tax_info['created_at'] = $invoice_date . ' ' . date('H:i:s');
    }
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
    if ($payment_id > 0) {
        $upd = $conn->prepare("UPDATE payment_history SET invoice_id = ?, is_invoice_generated = 1 WHERE id = ?");
        if ($upd) {
            $upd->bind_param("si", $inv['invoice_id'], $payment_id);
            $upd->execute();
            $upd->close();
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

