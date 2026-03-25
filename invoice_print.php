<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$invoice_id = trim((string)($_GET['invoice_id'] ?? ''));
if ($invoice_id === '') {
    http_response_code(400);
    echo "Missing invoice_id.";
    exit;
}

$conn = billing_db_connect();
ensure_billing_schema($conn);

$st = $conn->prepare("SELECT i.*, r.full_name, r.category
                      FROM invoices i
                      LEFT JOIN registrations r ON r.id = i.athlete_id
                      WHERE i.invoice_id = ? LIMIT 1");
$st->bind_param("s", $invoice_id);
$st->execute();
$res = $st->get_result();
$inv = $res ? $res->fetch_assoc() : null;
$st->close();

if (!$inv) {
    $conn->close();
    http_response_code(404);
    echo "Invoice not found.";
    exit;
}

$lines = [];
$ls = $conn->prepare("SELECT description, amount FROM invoice_lines WHERE invoice_pk = ? ORDER BY id ASC");
$pk = (int)$inv['id'];
$ls->bind_param("i", $pk);
$ls->execute();
$lr = $ls->get_result();
while ($lr && ($r = $lr->fetch_assoc())) $lines[] = $r;
$ls->close();

function number_to_words_rupees($number) {
    $number = round((float)$number, 2);
    $n = (int)floor($number);
    if ($n === 0) return 'ZERO RUPEES ONLY';
    $ones = ['', 'ONE', 'TWO', 'THREE', 'FOUR', 'FIVE', 'SIX', 'SEVEN', 'EIGHT', 'NINE', 'TEN',
        'ELEVEN', 'TWELVE', 'THIRTEEN', 'FOURTEEN', 'FIFTEEN', 'SIXTEEN', 'SEVENTEEN', 'EIGHTEEN', 'NINETEEN'];
    $tens = ['', '', 'TWENTY', 'THIRTY', 'FORTY', 'FIFTY', 'SIXTY', 'SEVENTY', 'EIGHTY', 'NINETY'];
    $to_words_2 = function($x) use ($ones, $tens) {
        if ($x < 20) return $ones[$x];
        return trim($tens[(int)($x / 10)] . ' ' . $ones[$x % 10]);
    };
    $to_words_3 = function($x) use ($ones, $to_words_2) {
        if ($x < 100) return $to_words_2($x);
        return trim($ones[(int)($x / 100)] . ' HUNDRED ' . (($x % 100) ? $to_words_2($x % 100) : ''));
    };
    $parts = [];
    if ($n >= 100000) {
        $parts[] = $to_words_3((int)($n / 100000)) . ' LAKH';
        $n %= 100000;
    }
    if ($n >= 1000) {
        $parts[] = $to_words_2((int)($n / 1000)) . ' THOUSAND';
        $n %= 1000;
    }
    if ($n > 0) $parts[] = $to_words_3($n);
    return trim(implode(' ', $parts)) . ' RUPEES ONLY';
}

$sum = 0.0;
foreach ($lines as $ln) $sum += (float)($ln['amount'] ?? 0);
if ($sum <= 0) $sum = (float)$inv['total_amount'];
$cgst = round($sum * 0.05, 2);
$sgst = round($sum * 0.05, 2);
$grand = round($sum + $cgst + $sgst, 2);
$date_txt = !empty($inv['created_at']) ? date('Y-m-d', strtotime((string)$inv['created_at'])) : date('Y-m-d');
$mode = 'Auto-Paid';
$notes = (string)($inv['notes'] ?? '');
if (preg_match('/Payment mode:\s*([^\.]+)/i', $notes, $m)) $mode = trim((string)$m[1]);
$ref = $inv['invoice_id'];
if (preg_match('/Ref:\s*([A-Za-z0-9\-\_]+)/i', $notes, $m)) $ref = trim((string)$m[1]);
$display_invoice_no = (string)$inv['invoice_id'];
if (preg_match('/Display Invoice No:\s*([^|]+)/i', $notes, $m)) $display_invoice_no = trim((string)$m[1]);
if (preg_match('/Invoice Date:\s*([^|]+)/i', $notes, $m)) $date_txt = trim((string)$m[1]);
$billed_address = 'Bangalore';
if (preg_match('/Billed Address:\s*([^|]+)/i', $notes, $m)) $billed_address = trim((string)$m[1]);
$custom_desc = '';
if (preg_match('/Description:\s*([^|]+)/i', $notes, $m)) $custom_desc = trim((string)$m[1]);
$custom_qty = 1;
if (preg_match('/Qty:\s*([0-9]+)/i', $notes, $m)) $custom_qty = max(1, (int)$m[1]);
$custom_rate = $sum;
if (preg_match('/Rate:\s*([0-9\.\,]+)/i', $notes, $m)) $custom_rate = (float)str_replace(',', '', (string)$m[1]);
$item_rows = '';
if (!$lines) {
    $amtNum = (float)$inv['total_amount'];
    $amt = number_format($amtNum, 2);
    $desc = $custom_desc !== '' ? $custom_desc : 'Sports science services';
    $qty = $custom_qty > 0 ? $custom_qty : 1;
    $rate = $custom_rate > 0 ? $custom_rate : ($qty > 0 ? ($amtNum / $qty) : $amtNum);
    $item_rows .= '<tr class="text-xs align-top">'
        . '<td class="border-r-only p-2 text-center">1</td>'
        . '<td class="border-r-only p-2"><span class="font-semibold">' . htmlspecialchars($desc) . '</span></td>'
        . '<td class="border-r-only p-2 text-center">9993</td>'
        . '<td class="border-r-only p-2 text-center">' . $qty . '</td>'
        . '<td class="border-r-only p-2 text-right">' . number_format($rate, 2) . '</td>'
        . '<td class="border-r-only p-2 text-center">Session</td>'
        . '<td class="p-2 text-right font-bold">' . $amt . '</td>'
        . '</tr>';
} else {
    $i = 1;
    foreach ($lines as $ln) {
        $amt = number_format((float)$ln['amount'], 2);
        $item_rows .= '<tr class="text-xs align-top">'
            . '<td class="border-r-only p-2 text-center">' . $i++ . '</td>'
            . '<td class="border-r-only p-2"><span class="font-semibold">' . htmlspecialchars((string)$ln['description']) . '</span></td>'
            . '<td class="border-r-only p-2 text-center">9993</td>'
            . '<td class="border-r-only p-2 text-center">1</td>'
            . '<td class="border-r-only p-2 text-right">' . $amt . '</td>'
            . '<td class="border-r-only p-2 text-center">Session</td>'
            . '<td class="p-2 text-right font-bold">' . $amt . '</td>'
            . '</tr>';
    }
}

$template_html = get_active_invoice_template_html($conn);
$conn->close();
if (trim($template_html) === '') {
    $template_html = "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Tax Invoice</title></head><body><h2>Tax Invoice</h2><p>Invoice No: {{INVOICE_NO}}</p><p>Date: {{INVOICE_DATE}}</p><p>Billed to: {{BILLED_NAME}}</p><table border='1' cellpadding='6' cellspacing='0'><tr><th>SI</th><th>Description</th><th>Amount</th></tr>{{ITEM_ROWS}}</table><p>Total: {{GRAND_TOTAL}}</p></body></html>";
}
$rendered = strtr($template_html, [
    '{{INVOICE_NO}}' => htmlspecialchars($display_invoice_no),
    '{{INVOICE_DATE}}' => htmlspecialchars($date_txt),
    '{{PAYMENT_MODE}}' => htmlspecialchars($mode),
    '{{REFERENCE_NO}}' => htmlspecialchars((string)$ref),
    '{{BILLED_NAME}}' => htmlspecialchars((string)$inv['full_name']),
    '{{BILLED_ADDRESS}}' => htmlspecialchars($billed_address),
    '{{ITEM_ROWS}}' => $item_rows,
    '{{SUBTOTAL}}' => number_format($sum, 2),
    '{{CGST}}' => number_format($cgst, 2),
    '{{SGST}}' => number_format($sgst, 2),
    '{{GRAND_TOTAL}}' => number_format($grand, 2),
    '{{AMOUNT_WORDS}}' => number_to_words_rupees($grand),
    '{{TAX_WORDS}}' => number_to_words_rupees($cgst + $sgst),
]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?php echo htmlspecialchars($inv['invoice_id']); ?></title>
</head>
<body>
    <?php echo $rendered; ?>
    <div style="text-align:right;max-width:900px;margin:8px auto;">
        <button onclick="window.print()" style="padding:8px 12px;">Print</button>
    </div>
</body>
</html>

