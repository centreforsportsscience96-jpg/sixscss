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

$st = $conn->prepare("SELECT i.*, r.full_name, r.category,
                            COALESCE(r.address, '') AS reg_address, COALESCE(r.city, '') AS reg_city,
                            COALESCE(r.state, '') AS reg_state, COALESCE(r.postal_code, '') AS reg_postal_code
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
$ls = $conn->prepare("SELECT description, qty, amount FROM invoice_lines WHERE invoice_pk = ? ORDER BY id ASC");
$pk = (int)$inv['id'];
$ls->bind_param("i", $pk);
$ls->execute();
$lr = $ls->get_result();
while ($lr && ($r = $lr->fetch_assoc())) $lines[] = $r;
$ls->close();

if ($lines) {
    foreach ($lines as $k => $ln) {
        $cur_d = (string)($ln['description'] ?? '');
        $q = max(1, (int)($ln['qty'] ?? 1));
        $rate = (float)($ln['amount'] ?? 0);
        $real_d = resolve_real_invoice_description($conn, $inv, $cur_d, $rate);
        if ($real_d !== $cur_d) {
            $lines[$k]['description'] = $real_d;
            $st_upd = $conn->prepare("UPDATE invoice_lines SET description = ? WHERE invoice_pk = ? AND description = ?");
            if ($st_upd) {
                $st_upd->bind_param("sis", $real_d, $pk, $cur_d);
                $st_upd->execute();
                $st_upd->close();
            }
        }
    }
}

function number_to_words_rupees(float $number): string {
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
foreach ($lines as $ln) {
    $q = max(1, (int)($ln['qty'] ?? 1));
    $sum += (float)($ln['amount'] ?? 0) * $q;
}
if ($sum <= 0) $sum = (float)$inv['total_amount'];

$is_intern = stripos((string)$inv['category'], 'intern') !== false;

// Fetch template configs from DB
$tpl_cfg = null;
$intern_tpl_cfg_p = null;
$tpl_pq = $conn->query("SELECT template_name, template_config FROM invoice_templates ORDER BY is_active DESC, updated_at DESC, id DESC");
while ($tpl_pq && ($tpl_pr = $tpl_pq->fetch_assoc())) {
    $tn = strtolower(trim($tpl_pr['template_name'] ?? ''));
    $craw = $tpl_pr['template_config'] ?? '';
    $cdec = $craw !== '' ? json_decode($craw, true) : null;
    if (!is_array($cdec)) continue;
    if (stripos($tn, 'intern') !== false) {
        if ($intern_tpl_cfg_p === null) $intern_tpl_cfg_p = $cdec;
    } else {
        if ($tpl_cfg === null) $tpl_cfg = $cdec;
    }
}
// Defaults
if (!$tpl_cfg) $tpl_cfg = ['company_name'=>'CENTRE FOR SPORTS SCIENCE','company_subtitle'=>'Sports Business Solutions Pvt. Ltd.','company_address'=>'Sri Kanteerava Outdoor Stadium, Bangalore','company_phone'=>'+91 97311 28396','company_gstin'=>'29AAAAA0000A1Z5','default_hsn'=>'9993','default_cgst_rate'=>'5','default_sgst_rate'=>'5','bank_accounts'=>[['holder'=>'Six Sports & Business Solutions INC','bank'=>'Canara Bank','account_no'=>'0284201007444','branch_ifsc'=>'CNRB0000444']]];
if (!$intern_tpl_cfg_p) $intern_tpl_cfg_p = ['company_name'=>'CENTRE FOR SPORTS SCIENCE','company_subtitle'=>'Sports Business Solutions Pvt. Ltd.','company_address'=>'Sri Kanteerava Outdoor Stadium, Bangalore','company_phone'=>'+91 97311 28396','company_gstin'=>'29AAAAA0000A1Z5','default_hsn'=>'9992','default_cgst_rate'=>'9','default_sgst_rate'=>'9','bank_accounts'=>[['holder'=>'Six Sports & Business Solutions INC','bank'=>'Canara Bank','account_no'=>'0284201007444','branch_ifsc'=>'CNRB0000444']]];

$use_cfg = $is_intern ? $intern_tpl_cfg_p : $tpl_cfg;

// Use tax rates from invoice if available, else from template config
$stored_cgst = (float)($inv['cgst_amount'] ?? 0);
$stored_sgst = (float)($inv['sgst_amount'] ?? 0);
$stored_gst_rate = isset($inv['gst_rate']) ? (float)$inv['gst_rate'] : null;
// Important: invoices can legitimately have 0 GST. In that case we must NOT
// fall back to template defaults (which would incorrectly add GST on print).
if ($stored_gst_rate !== null && $stored_gst_rate <= 0) {
    $cgst = 0.0;
    $sgst = 0.0;
} elseif ($stored_cgst > 0 || $stored_sgst > 0) {
    $cgst = $stored_cgst;
    $sgst = $stored_sgst;
} elseif ($stored_gst_rate !== null && $stored_gst_rate > 0) {
    $each_rate = ($stored_gst_rate / 2) / 100;
    $cgst = round($sum * $each_rate, 2);
    $sgst = round($sum * $each_rate, 2);
} else {
    $cfg_cgst_rate = (float)($use_cfg['default_cgst_rate'] ?? ($is_intern ? 9 : 5)) / 100;
    $cfg_sgst_rate = (float)($use_cfg['default_sgst_rate'] ?? ($is_intern ? 9 : 5)) / 100;
    $cgst = round($sum * $cfg_cgst_rate, 2);
    $sgst = round($sum * $cfg_sgst_rate, 2);
}
$grand = round($sum + $cgst + $sgst, 2);

// Build bank details HTML from config
$bank_html = '';
if (!empty($use_cfg['bank_accounts']) && is_array($use_cfg['bank_accounts'])) {
    foreach ($use_cfg['bank_accounts'] as $bacc) {
        $bank_html .= '<p>A/c Holder: <b>' . htmlspecialchars($bacc['holder'] ?? '') . '</b></p>';
        $bank_html .= '<p>Bank: <b>' . htmlspecialchars($bacc['bank'] ?? '') . '</b></p>';
        $bank_html .= '<p>A/c No.: <b>' . htmlspecialchars($bacc['account_no'] ?? '') . '</b></p>';
        $bank_html .= '<p>IFS Code: <b>' . htmlspecialchars($bacc['branch_ifsc'] ?? '') . '</b></p>';
    }
} else {
    $bank_html = '<p>A/c Holder: <b>Six Sports &amp; Business Solutions INC</b></p><p>Bank: <b>Canara Bank</b></p><p>A/c No.: <b>0284201007444</b></p><p>IFS Code: <b>CNRB0000444</b></p>';
}
$date_txt = !empty($inv['created_at']) ? date('M j, Y', strtotime((string)$inv['created_at'])) : date('M j, Y');
$mode = 'Auto-Paid';
$notes = (string)($inv['notes'] ?? '');
if (preg_match('/Payment mode:\s*([^|]+)/i', $notes, $m)) $mode = trim((string)$m[1]);
$ref = $inv['invoice_id'];
if (preg_match('/Ref:\s*([^|]+)/i', $notes, $m)) $ref = trim((string)$m[1]);
$display_invoice_no = (string)$inv['invoice_id'];
if (preg_match('/Display Invoice No:\s*([^|]+)/i', $notes, $m)) $display_invoice_no = trim((string)$m[1]);
if (preg_match('/Invoice Date:\s*([^|]+)/i', $notes, $m)) $date_txt = trim((string)$m[1]);
// Build billed name and address
$billed_name = !empty($inv['full_name']) ? (string)$inv['full_name'] : '';
if (preg_match('/Billed Name:\s*([^|]+)/i', $notes, $m) && trim($m[1]) !== '') {
    $billed_name = trim($m[1]);
}
if ($billed_name === '') $billed_name = 'Customer';

$reg_addr = trim((string)($inv['reg_address'] ?? ''));
$reg_city = trim((string)($inv['reg_city'] ?? ''));
$reg_state = trim((string)($inv['reg_state'] ?? ''));
$reg_postal = trim((string)($inv['reg_postal_code'] ?? ''));
$addr_parts = array_filter([$reg_addr, $reg_city, $reg_state], function($p) { return $p !== ''; });
$billed_address = implode(', ', $addr_parts);
if ($reg_postal !== '') $billed_address .= ($billed_address !== '' ? ' - ' : '') . $reg_postal;
if (preg_match('/Billed Address:\s*([^|]+)/i', $notes, $m)) {
    $ba = trim((string)$m[1]);
    if ($ba !== '') $billed_address = $ba;
}
if ($billed_address === '') $billed_address = 'Bangalore';
$custom_desc = '';
if (preg_match('/Description:\s*([^|]+)/i', $notes, $m)) $custom_desc = trim((string)$m[1]);
if ($custom_desc === '' || $custom_desc === 'Physiotherapy / Strength & Conditioning Sessions' || $custom_desc === 'Sports science services') {
    $custom_desc = resolve_real_invoice_description($conn, $inv, $custom_desc, (float)($inv['total_amount'] ?? 0));
}
$custom_qty = 1;
if (preg_match('/Qty:\s*([0-9]+)/i', $notes, $m)) $custom_qty = max(1, (int)$m[1]);
$custom_rate = $sum;
if (preg_match('/Rate:\s*([0-9\.\,]+)/i', $notes, $m)) $custom_rate = (float)str_replace(',', '', (string)$m[1]);
$item_rows = '';

if ($is_intern) {
    $desc = $custom_desc !== '' ? $custom_desc : 'Internship Program';
    $qty = $custom_qty > 0 ? $custom_qty : 1;
    $rate = $custom_rate > 0 ? $custom_rate : ($qty > 0 ? ($sum / $qty) : $sum);

    $hsn = '9992';
    $template_html = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Invoice - Intern Program - CSS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; color: #000; }
        .invoice-box { border: 1px solid #000; }
        .border-all { border: 1px solid #000; }
        .border-b-only { border-bottom: 1px solid #000; }
        .border-r-only { border-right: 1px solid #000; }
        @media print {
            body { background-color: white; padding: 0; }
            .invoice-container { box-shadow: none; margin: 0; width: 100%; max-width: 100%; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body class="p-4 md:p-8">
    <div class="max-w-4xl mx-auto bg-white shadow-2xl invoice-container invoice-box text-[10px] relative">
        <div class="text-center font-bold border-b-only py-1 uppercase tracking-widest text-base bg-slate-50">
            Tax Invoice (Internship Program)
        </div>
        <div class="grid grid-cols-2 border-b-only">
            <div class="p-4 border-r-only flex gap-4">
                {{COMPANY_LOGO}}
                <div class="flex-1">
                    <div class="font-bold text-base">{{COMPANY_NAME}}</div>
                    <div class="block">{{COMPANY_SUBTITLE}}</div>
                    <div class="text-[10px] leading-tight mb-1">{{COMPANY_ADDRESS}}<br>Phone: {{COMPANY_PHONE}}</div>
                    <div class="flex items-center text-[10px] font-bold border-t border-gray-200 mt-2 pt-1">
                        <span class="mr-1">GSTIN:</span><span class="uppercase">{{COMPANY_GSTIN}}</span>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-2">
                <div class="p-2 border-r-only border-b-only"><span class="block text-[10px] font-bold">Invoice No.</span><div class="font-bold">{{INVOICE_NO}}</div></div>
                <div class="p-2 border-b-only"><span class="block text-[10px] font-bold">Dated</span><div class="font-bold">{{INVOICE_DATE}}</div></div>
                <div class="p-2 border-r-only"><span class="block text-[10px] font-bold">Mode</span><div>{{PAYMENT_MODE}}</div></div>
                <div class="p-2"><span class="block text-[10px] font-bold">Reference No.</span><div>{{REFERENCE_NO}}</div></div>
            </div>
        </div>
        <div class="p-2 border-b-only">
            <span class="block text-[10px] font-bold text-slate-500">Intern Details</span>
            <div class="font-bold text-base">{{BILLED_NAME}}</div>
            <div class="text-xs">{{BILLED_ADDRESS}}</div>
        </div>
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b-only text-[11px] font-bold">
                    <th class="border-r-only p-2 w-12 text-center bg-slate-50">SI No.</th>
                    <th class="border-r-only p-2 bg-slate-50">Description of Services</th>
                    <th class="border-r-only p-2 w-20 text-center bg-slate-50">HSN/SAC</th>
                    <th class="border-r-only p-2 w-16 text-center bg-slate-50">Qty</th>
                    <th class="border-r-only p-2 w-24 text-right bg-slate-50">Rate</th>
                    <th class="border-r-only p-2 w-16 text-center bg-slate-50">per</th>
                    <th class="p-2 w-28 text-right bg-slate-50">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr class="text-xs align-top">
                    <td class="border-r-only p-2 text-center">1</td>
                    <td class="border-r-only p-2"><div class="font-semibold">{{DESC}}</div></td>
                    <td class="border-r-only p-2 text-center">{{HSN}}</td>
                    <td class="border-r-only p-2 text-center">1</td>
                    <td class="border-r-only p-2 text-right">{{RATE}}</td>
                    <td class="border-r-only p-2 text-center">Nos</td>
                    <td class="p-2 text-right font-bold"><span>{{SUBTOTAL}}</span></td>
                </tr>
                <tr style="height: 120px;">
                    <td class="border-r-only"></td><td class="border-r-only"></td><td class="border-r-only"></td><td class="border-r-only"></td><td class="border-r-only"></td><td class="border-r-only"></td><td></td>
                </tr>
                <tr class="text-xs border-t border-dotted">
                    <td class="border-r-only"></td>
                    <td class="border-r-only p-2 text-right pr-4" colspan="4">IGST @ 18%</td>
                    <td class="border-r-only p-2 text-center">18%</td>
                    <td class="p-2 text-right font-semibold"><span>{{TOTAL_TAX}}</span></td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="border-all font-bold">
                    <td colspan="6" class="text-right p-2 border-r-only">Total</td>
                    <td class="p-2 text-right text-base"><span>{{GRAND_TOTAL}}</span></td>
                </tr>
            </tfoot>
        </table>
        <div class="p-2 border-b-only">
            <span class="block text-[10px] font-bold">Amount Chargeable (in words):</span>
            <span class="font-bold uppercase">{{AMOUNT_WORDS}}</span>
        </div>
        <div class="p-2">
            <table class="w-full text-[10px] border-all text-center">
                <thead class="bg-gray-50 border-b-only font-bold">
                    <tr>
                        <th class="border-r-only p-2">HSN/SAC</th>
                        <th class="border-r-only p-2">Taxable Value</th>
                        <th class="border-r-only p-2">GST Rate</th>
                        <th class="border-r-only p-2">GST Amount</th>
                        <th class="p-1">Total Tax Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="border-b">
                        <td class="border-r-only p-2">{{HSN}}</td>
                        <td class="border-r-only p-2">{{SUBTOTAL}}</td>
                        <td class="border-r-only p-2">18%</td>
                        <td class="border-r-only p-2">{{TOTAL_TAX}}</td>
                        <td class="p-1 font-bold p-2">{{TOTAL_TAX}}</td>
                    </tr>
                </tbody>
                <tfoot class="font-bold bg-slate-50">
                    <tr>
                        <td class="border-r-only p-2 text-right">Total</td>
                        <td class="border-r-only p-2">{{SUBTOTAL}}</td>
                        <td class="border-r-only p-2"></td>
                        <td class="border-r-only p-2">{{TOTAL_TAX}}</td>
                        <td class="p-1">{{TOTAL_TAX}}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <div class="p-2 border-b-only">
            <span class="block text-[10px] font-bold">Tax Amount (in words):</span>
            <span class="font-bold uppercase">{{TAX_WORDS}}</span>
        </div>
        <div class="grid grid-cols-2">
            <div class="p-2 border-r-only border-b-only">
                <span class="block text-[10px] font-bold underline mb-1">Declaration</span>
                <p class="text-[10px] leading-tight text-gray-700">We declare that this invoice shows the actual price of the internship program described and that all particulars are true and correct.</p>
            </div>
            <div class="p-2 border-b-only">
                <span class="block text-[10px] font-bold underline mb-1">Company's Bank Details</span>
                <div class="text-[10px]">{{BANK_DETAILS}}</div>
            </div>
        </div>
        <div class="grid grid-cols-2 h-24">
            <div class="border-r-only"></div>
            <div class="p-2 flex flex-col justify-between items-end">
                <p class="text-[10px] font-bold uppercase">for {{COMPANY_NAME}}</p>
                <div class="text-center">
                    <div class="w-32 border-b border-gray-400 mb-1 mt-8"></div>
                    <p class="text-[10px] font-bold">Authorised Signatory</p>
                </div>
            </div>
        </div>
    </div>
    <div class="no-print" style="text-align:right;max-width:900px;margin:16px auto;">
        <button onclick="window.print()" class="px-4 py-2 bg-blue-600 text-white rounded shadow text-sm font-semibold hover:bg-blue-700">Print Invoice</button>
    </div>
</body>
</html>
HTML;
    $rendered = strtr($template_html, [
        '{{INVOICE_NO}}' => htmlspecialchars($display_invoice_no),
        '{{INVOICE_DATE}}' => htmlspecialchars($date_txt),
        '{{PAYMENT_MODE}}' => htmlspecialchars($mode),
        '{{REFERENCE_NO}}' => htmlspecialchars((string)$ref),
        '{{BILLED_NAME}}' => htmlspecialchars($billed_name),
        '{{BILLED_ADDRESS}}' => htmlspecialchars($billed_address),
        '{{DESC}}' => htmlspecialchars($desc),
        '{{HSN}}' => htmlspecialchars($hsn),
        '{{RATE}}' => number_format($rate, 2),
        '{{SUBTOTAL}}' => number_format($sum, 2),
        '{{TOTAL_TAX}}' => number_format($cgst + $sgst, 2),
        '{{GRAND_TOTAL}}' => number_format($grand, 2),
        '{{AMOUNT_WORDS}}' => number_to_words_rupees($grand),
        '{{TAX_WORDS}}' => number_to_words_rupees($cgst + $sgst),
        '{{COMPANY_NAME}}' => htmlspecialchars($intern_tpl_cfg_p['company_name'] ?? 'CENTRE FOR SPORTS SCIENCE'),
        '{{COMPANY_SUBTITLE}}' => htmlspecialchars($intern_tpl_cfg_p['company_subtitle'] ?? 'Sports Business Solutions Pvt. Ltd.'),
        '{{COMPANY_ADDRESS}}' => htmlspecialchars($intern_tpl_cfg_p['company_address'] ?? 'Sri Kanteerava Outdoor Stadium, Bangalore'),
        '{{COMPANY_PHONE}}' => htmlspecialchars($intern_tpl_cfg_p['company_phone'] ?? '+91 97311 28396'),
        '{{COMPANY_GSTIN}}' => htmlspecialchars($intern_tpl_cfg_p['company_gstin'] ?? '29AAAAA0000A1Z5'),
        '{{BANK_DETAILS}}' => $bank_html,
        '{{COMPANY_LOGO}}' => !empty($intern_tpl_cfg_p['logo_path']) ? '<div class="w-20 h-20 -ml-1 -mt-1 flex items-center justify-center bg-white p-1 mb-2 border border-slate-100 rounded self-start flex-shrink-0"><img src="'.htmlspecialchars($intern_tpl_cfg_p['logo_path']).'" alt="Logo" class="max-w-full max-h-full object-contain"></div>' : '',
    ]);
    echo $rendered;
    exit;
} else {
    if (!$lines) {
        $amtNum = (float)$inv['total_amount'];
        $amt = number_format($amtNum, 2);
        $desc = $custom_desc !== '' ? $custom_desc : resolve_real_invoice_description($conn, $inv, '', $amtNum);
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
            $q = max(1, (int)($ln['qty'] ?? 1));
            $rate = (float)$ln['amount'];
            $line_total = $rate * $q;
            
            $item_rows .= '<tr class="text-xs align-top">'
                . '<td class="border-r-only p-2 text-center">' . $i++ . '</td>'
                . '<td class="border-r-only p-2"><span class="font-semibold">' . htmlspecialchars((string)$ln['description']) . '</span></td>'
                . '<td class="border-r-only p-2 text-center">9993</td>'
                . '<td class="border-r-only p-2 text-center">' . $q . '</td>'
                . '<td class="border-r-only p-2 text-right">' . number_format($rate, 2) . '</td>'
                . '<td class="border-r-only p-2 text-center">Unit</td>'
                . '<td class="p-2 text-right font-bold">' . number_format($line_total, 2) . '</td>'
                . '</tr>';
        }
    }

    $template_html = get_active_invoice_template_html($conn);
    $conn->close();
    if (trim($template_html) === '') {
        $template_html = "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Tax Invoice</title></head><body><h2>Tax Invoice</h2><p>Invoice No: {{INVOICE_NO}}</p><p>Date: {{INVOICE_DATE}}</p><p>Billed to: {{BILLED_NAME}}</p><table border='1' cellpadding='6' cellspacing='0'><tr><th>SI</th><th>Description</th><th>Amount</th></tr>{{ITEM_ROWS}}</table><p>Total: {{GRAND_TOTAL}}</p></body></html>";
    } else {
        $cgst_rate_label = $stored_gst_rate !== null ? ($stored_gst_rate / 2) : 9;
        $sgst_rate_label = $stored_gst_rate !== null ? ($stored_gst_rate / 2) : 9;
        if ($stored_gst_rate !== null && $stored_gst_rate <= 0) {
            $template_html = str_replace(
                ['CGST @ 5%', 'SGST @ 5%', '>5%<'],
                ['CGST (Nil / Exempt)', 'SGST (Nil / Exempt)', '>0%<'],
                $template_html
            );
        } elseif ($stored_gst_rate !== null && $stored_gst_rate > 0) {
            $template_html = str_replace(
                ['CGST @ 5%', 'SGST @ 5%', '>5%<'],
                ['CGST @ ' . $cgst_rate_label . '%', 'SGST @ ' . $sgst_rate_label . '%', '>' . $cgst_rate_label . '%<'],
                $template_html
            );
        }
    }
    $rendered = strtr($template_html, [
        '{{INVOICE_NO}}' => htmlspecialchars($display_invoice_no),
        '{{INVOICE_DATE}}' => htmlspecialchars($date_txt),
        '{{PAYMENT_MODE}}' => htmlspecialchars($mode),
        '{{REFERENCE_NO}}' => htmlspecialchars((string)$ref),
        '{{BILLED_NAME}}' => htmlspecialchars($billed_name),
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
    <?php
}

