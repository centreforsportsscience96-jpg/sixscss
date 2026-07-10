<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';

$role_norm = strtolower(trim(rbac_session_effective_role()));
$allowed = isset($_SESSION['is_logged_in']) && in_array($role_norm, ['it support', 'super admin', 'it'], true);
if (!$allowed) {
    header('Location: login.html');
    exit;
}

$conn = billing_db_connect();
ensure_billing_schema($conn);

// Auto-repair Biomechanics completed appointments dynamically
$bm_tbl = $conn->query("SHOW TABLES LIKE 'biomech_cases'");
if ($bm_tbl && $bm_tbl->num_rows > 0) {
    $biomech_dept_id = 0;
    $dept_res = $conn->query("SELECT id FROM departments WHERE LOWER(name) LIKE '%biomech%' LIMIT 1");
    if ($dept_res && $dept_row = $dept_res->fetch_assoc()) {
        $biomech_dept_id = (int)$dept_row['id'];
    }
    if ($biomech_dept_id > 0) {
        $to_repair = $conn->query("SELECT athlete_id, specialist_id FROM biomech_cases WHERE status = 'Completed'");
        if ($to_repair) {
            while ($rep_row = $to_repair->fetch_assoc()) {
                $ath_id = (int)$rep_row['athlete_id'];
                $spec_id = (int)$rep_row['specialist_id'];
                $appt_check = $conn->query("SELECT id FROM appointments WHERE registration_id = $ath_id AND staff_id = $spec_id AND department_id = $biomech_dept_id AND LOWER(status) != 'completed' ORDER BY id DESC LIMIT 1");
                if ($appt_check && $appt_row = $appt_check->fetch_assoc()) {
                    $appt_id = (int)$appt_row['id'];
                    $conn->query("UPDATE appointments SET status = 'Completed', updated_at = NOW() WHERE id = $appt_id");
                }
            }
        }
    }
}

$view_month = isset($_GET['m']) ? (int)$_GET['m'] : (int)date('m');
$view_year = isset($_GET['y']) ? (int)$_GET['y'] : (int)date('Y');

$has_col = function($name) use ($conn) {
    $db = $conn->real_escape_string($conn->query("SELECT DATABASE() AS d")->fetch_assoc()['d'] ?? '');
    $col = $conn->real_escape_string($name);
    $r = $conn->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = '" . $db . "' AND TABLE_NAME = 'treatment_prices' AND COLUMN_NAME = '" . $col . "' LIMIT 1");
    return $r && $r->num_rows > 0;
};
$tp_has_full_body_opt = $has_col('has_full_body_option');
$tp_has_full_body_amt = $has_col('full_body_amount');
$tp_has_per_region_opt = $has_col('has_per_region_option');
$tp_has_per_region_amt = $has_col('per_region_amount');

function default_invoice_template_config() {
    return [
        'company_name' => 'CENTRE FOR SPORTS SCIENCE',
        'company_subtitle' => 'Sports Business Solutions Pvt. Ltd.',
        'company_address' => "Sri Kanteerava Outdoor Stadium, Bangalore",
        'company_phone' => '+91 97311 28396',
        'company_gstin' => '29AAAAA0000A1Z5',
        'default_city' => 'Bangalore',
        'default_description' => 'Physiotherapy / Strength & Conditioning Sessions',
        'default_hsn' => '9993',
        'default_payment_mode' => 'Online payment',
        'default_cgst_rate' => '9',
        'default_sgst_rate' => '9',
        'bank_accounts' => [
            [
                'holder' => "Six Sports & Business Solutions INC",
                'bank' => "Canara Bank",
                'account_no' => "0284201007444",
                'branch_ifsc' => "CNRB0000444",
            ],
        ],
        'logo_path' => '',
        'bank_details' => "A/c Holder's Name: Six Sports & Business Solutions INC\nBank Name: Canara Bank\nA/c No.: 0284201007444\nBranch & IFS Code: CNRB0000444",
    ];
}

function intern_invoice_template_config() {
    return [
        'company_name' => 'CENTRE FOR SPORTS SCIENCE',
        'company_subtitle' => 'Sports Business Solutions Pvt. Ltd.',
        'company_address' => "Sri Kanteerava Outdoor Stadium, Bangalore",
        'company_phone' => '+91 97311 28396',
        'company_gstin' => '29AAAAA0000A1Z5',
        'default_city' => 'Bangalore',
        'default_description' => 'Internship Program',
        'default_hsn' => '9992',
        'default_payment_mode' => 'Online payment',
        'default_cgst_rate' => '9',
        'default_sgst_rate' => '9',
        'bank_accounts' => [
            [
                'holder' => "Six Sports & Business Solutions INC",
                'bank' => "Canara Bank",
                'account_no' => "0284201007444",
                'branch_ifsc' => "CNRB0000444",
            ],
        ],
        'logo_path' => '',
        'bank_details' => "A/c Holder's Name: Six Sports & Business Solutions INC\nBank Name: Canara Bank\nA/c No.: 0284201007444\nBranch & IFS Code: CNRB0000444",
    ];
}

function invoice_template_config_from_post() {
    $d = default_invoice_template_config();
    $accounts = $d['bank_accounts'];
    $raw_accounts = trim((string)($_POST['cfg_bank_accounts_json'] ?? ''));
    if ($raw_accounts !== '') {
        $dec = json_decode($raw_accounts, true);
        if (is_array($dec)) {
            $tmp = [];
            foreach ($dec as $row) {
                if (!is_array($row)) continue;
                $holder = trim((string)($row['holder'] ?? ''));
                $bank = trim((string)($row['bank'] ?? ''));
                $account_no = trim((string)($row['account_no'] ?? ''));
                $branch_ifsc = trim((string)($row['branch_ifsc'] ?? ''));
                if ($holder === '' && $bank === '' && $account_no === '' && $branch_ifsc === '') continue;
                $tmp[] = [
                    'holder' => $holder,
                    'bank' => $bank,
                    'account_no' => $account_no,
                    'branch_ifsc' => $branch_ifsc,
                ];
            }
            if ($tmp) $accounts = $tmp;
        }
    }
    $bank_lines = [];
    foreach ($accounts as $acc) {
        $bank_lines[] = "A/c Holder's Name: " . (string)($acc['holder'] ?? '');
        $bank_lines[] = "Bank Name: " . (string)($acc['bank'] ?? '');
        $bank_lines[] = "A/c No.: " . (string)($acc['account_no'] ?? '');
        $bank_lines[] = "Branch & IFS Code: " . (string)($acc['branch_ifsc'] ?? '');
        $bank_lines[] = "---";
    }
    if ($bank_lines && end($bank_lines) === '---') array_pop($bank_lines);
    $logo_path = trim((string)($_POST['existing_logo_path'] ?? ''));
    if (isset($_FILES['cfg_company_logo']) && $_FILES['cfg_company_logo']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/logos/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
        $ext = pathinfo($_FILES['cfg_company_logo']['name'], PATHINFO_EXTENSION);
        $new_name = 'logo_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        if (move_uploaded_file($_FILES['cfg_company_logo']['tmp_name'], $upload_dir . $new_name)) {
            $logo_path = 'uploads/logos/' . $new_name;
        }
    }
    return [
        'logo_path' => $logo_path,
        'company_name' => trim((string)($_POST['cfg_company_name'] ?? $d['company_name'])),
        'company_subtitle' => trim((string)($_POST['cfg_company_subtitle'] ?? $d['company_subtitle'])),
        'company_address' => trim((string)($_POST['cfg_company_address'] ?? $d['company_address'])),
        'company_phone' => trim((string)($_POST['cfg_company_phone'] ?? $d['company_phone'])),
        'company_gstin' => trim((string)($_POST['cfg_company_gstin'] ?? $d['company_gstin'])),
        'default_city' => trim((string)($_POST['cfg_default_city'] ?? $d['default_city'])),
        'default_description' => trim((string)($_POST['cfg_default_description'] ?? $d['default_description'])),
        'default_hsn' => trim((string)($_POST['cfg_default_hsn'] ?? $d['default_hsn'])),
        'default_payment_mode' => trim((string)($_POST['cfg_default_payment_mode'] ?? $d['default_payment_mode'])),
        'default_cgst_rate' => trim((string)($_POST['cfg_default_cgst_rate'] ?? $d['default_cgst_rate'])),
        'default_sgst_rate' => trim((string)($_POST['cfg_default_sgst_rate'] ?? $d['default_sgst_rate'])),
        'bank_accounts' => $accounts,
        'bank_details' => $bank_lines ? implode("\n", $bank_lines) : trim((string)($_POST['cfg_bank_details'] ?? $d['bank_details'])),
    ];
}

function build_invoice_template_html_from_config(array $cfg) {
    $bank = '';
    if (!empty($cfg['bank_accounts']) && is_array($cfg['bank_accounts'])) {
        foreach ($cfg['bank_accounts'] as $acc) {
            $bank .= "<div style='margin-bottom:6px'>"
                . "<p>A/c Holder's Name: <span class='font-semibold'>" . htmlspecialchars((string)($acc['holder'] ?? ''), ENT_QUOTES, 'UTF-8') . "</span></p>"
                . "<p>Bank Name: <span class='font-semibold'>" . htmlspecialchars((string)($acc['bank'] ?? ''), ENT_QUOTES, 'UTF-8') . "</span></p>"
                . "<p>A/c No.: <span class='font-semibold'>" . htmlspecialchars((string)($acc['account_no'] ?? ''), ENT_QUOTES, 'UTF-8') . "</span></p>"
                . "<p>Branch & IFS Code: <span class='font-semibold'>" . htmlspecialchars((string)($acc['branch_ifsc'] ?? ''), ENT_QUOTES, 'UTF-8') . "</span></p>"
                . "</div>";
        }
    } else {
        $bank = nl2br(htmlspecialchars((string)($cfg['bank_details'] ?? ''), ENT_QUOTES, 'UTF-8'));
    }
    return "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width, initial-scale=1.0'>"
        . "<script src='https://cdn.tailwindcss.com'></script><style>body{font-family:Inter,sans-serif;background:#f3f4f6;color:#000}.invoice-box{border:1px solid #000}.border-b-only{border-bottom:1px solid #000}.border-r-only{border-right:1px solid #000}</style></head><body class='p-4 md:p-8'>"
        . "<div class='max-w-4xl mx-auto bg-white shadow-2xl invoice-container invoice-box text-sm'>"
        . "<div class='text-center font-bold border-b-only py-1 uppercase tracking-widest text-base bg-slate-50'>Tax Invoice</div>"
        . "<div class='grid grid-cols-2 border-b-only'><div class='p-4 border-r-only flex gap-4 items-start'>"
        . ( !empty($cfg['logo_path']) ? "<div class='w-20 h-20 -ml-1 -mt-1 flex items-center justify-center bg-white p-1 mb-2 border border-slate-100 rounded self-start flex-shrink-0'><img src='".htmlspecialchars($cfg['logo_path'], ENT_QUOTES, 'UTF-8')."' alt='Logo' class='max-w-full max-h-full object-contain'></div>" : "" )
        . "<div class='flex-1'>"
        . "<div class='font-bold text-base'>" . htmlspecialchars((string)$cfg['company_name'], ENT_QUOTES, 'UTF-8') . "</div>"
        . "<div>" . htmlspecialchars((string)$cfg['company_subtitle'], ENT_QUOTES, 'UTF-8') . "</div>"
        . "<div class='text-xs'>" . nl2br(htmlspecialchars((string)$cfg['company_address'], ENT_QUOTES, 'UTF-8')) . "</div>"
        . "<div class='text-xs'>Phone: " . htmlspecialchars((string)$cfg['company_phone'], ENT_QUOTES, 'UTF-8') . "</div>"
        . "<div class='text-xs font-bold mt-1'>GSTIN: " . htmlspecialchars((string)$cfg['company_gstin'], ENT_QUOTES, 'UTF-8') . "</div>"
        . "</div>"
        . "</div><div class='grid grid-cols-2'><div class='p-2 border-r-only border-b-only'><div class='text-[10px] font-bold'>Invoice No.</div>{{INVOICE_NO}}</div>"
        . "<div class='p-2 border-b-only'><div class='text-[10px] font-bold'>Dated</div>{{INVOICE_DATE}}</div>"
        . "<div class='p-2 border-r-only'><div class='text-[10px] font-bold'>Mode/Terms of Payment</div>{{PAYMENT_MODE}}</div>"
        . "<div class='p-2'><div class='text-[10px] font-bold'>Reference No.</div>{{REFERENCE_NO}}</div></div></div>"
        . "<div class='p-2 border-b-only'><div class='text-[10px] font-bold'>Billed to</div><div class='font-bold'>{{BILLED_NAME}}</div><div>{{BILLED_ADDRESS}}</div><div>" . htmlspecialchars((string)$cfg['default_city'], ENT_QUOTES, 'UTF-8') . "</div></div>"
        . "<table class='w-full text-left border-collapse'><thead><tr class='border-b-only text-[11px] font-bold'>"
        . "<th class='border-r-only p-2 w-12 text-center'>SI No.</th><th class='border-r-only p-2'>Description of Services</th><th class='border-r-only p-2 w-20 text-center'>HSN/SAC</th><th class='border-r-only p-2 w-16 text-center'>Quantity</th><th class='border-r-only p-2 w-24 text-right'>Rate</th><th class='border-r-only p-2 w-16 text-center'>per</th><th class='p-2 w-28 text-right'>Amount</th></tr></thead><tbody>{{ITEM_ROWS}}"
        . "<tr class='text-xs'><td class='border-r-only'></td><td class='border-r-only p-2 text-right' colspan='4'>CGST @ " . htmlspecialchars((string)$cfg['default_cgst_rate'], ENT_QUOTES, 'UTF-8') . "%</td><td class='border-r-only p-2 text-center'>" . htmlspecialchars((string)$cfg['default_cgst_rate'], ENT_QUOTES, 'UTF-8') . "%</td><td class='p-2 text-right'>{{CGST}}</td></tr>"
        . "<tr class='text-xs'><td class='border-r-only'></td><td class='border-r-only p-2 text-right' colspan='4'>SGST @ " . htmlspecialchars((string)$cfg['default_sgst_rate'], ENT_QUOTES, 'UTF-8') . "%</td><td class='border-r-only p-2 text-center'>" . htmlspecialchars((string)$cfg['default_sgst_rate'], ENT_QUOTES, 'UTF-8') . "%</td><td class='p-2 text-right'>{{SGST}}</td></tr>"
        . "</tbody><tfoot><tr class='font-bold'><td colspan='6' class='text-right p-2 border-r-only'>Total</td><td class='p-2 text-right'>{{GRAND_TOTAL}}</td></tr></tfoot></table>"
        . "<div class='p-2 border-b-only'><div class='text-[10px] font-bold'>Amount Chargeable (in words):</div><div class='font-bold uppercase'>{{AMOUNT_WORDS}}</div></div>"
        . "<div class='p-2 border-b-only'><div class='text-[10px] font-bold'>Tax Amount (in words):</div><div class='font-bold uppercase'>{{TAX_WORDS}}</div></div>"
        . "<div class='grid grid-cols-2'><div class='p-2 border-r-only border-b-only'><div class='text-[10px] font-bold underline'>Declaration</div><p class='text-[10px]'>We declare that this invoice shows the actual price of the services described and all particulars are true and correct.</p></div>"
        . "<div class='p-2 border-b-only'><div class='text-[10px] font-bold underline'>Company`s Bank Details</div><div class='text-[10px]'>" . $bank . "</div></div></div>"
        . "<div class='grid grid-cols-2 h-24'><div class='border-r-only'></div><div class='p-2 text-right'><div class='text-[10px] font-bold uppercase'>for " . htmlspecialchars((string)$cfg['company_name'], ENT_QUOTES, 'UTF-8') . "</div><div class='mt-10 text-[10px] font-bold'>Authorised Signatory</div></div></div>"
        . "</div></body></html>";
}

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['set_dyes_counter'])) {
        $v = max(0, (int)($_POST['dyes_session_count'] ?? 0));
        set_dyes_session_count($conn, $v);
        $msg = 'DYES counter updated.';
    } elseif (isset($_POST['reset_dyes_counter'])) {
        set_dyes_session_count($conn, 0);
        $msg = 'DYES counter reset (delete action).';
    } elseif (isset($_POST['create_treatment'])) {
        $code = trim((string)($_POST['treatment_code'] ?? ''));
        $name = trim((string)($_POST['treatment_name'] ?? ''));
        $amount = (float)($_POST['amount'] ?? 0);
        $has_full_body = !empty($_POST['has_full_body_option']) ? 1 : 0;
        $full_body_amount = (isset($_POST['full_body_amount']) && trim((string)$_POST['full_body_amount']) !== '') ? (float)$_POST['full_body_amount'] : null;
        $has_per_region = !empty($_POST['has_per_region_option']) ? 1 : 0;
        $per_region_amount = (isset($_POST['per_region_amount']) && trim((string)$_POST['per_region_amount']) !== '') ? (float)$_POST['per_region_amount'] : null;
        if ($has_full_body === 0) $full_body_amount = null;
        if ($has_per_region === 0) $per_region_amount = null;
        if ($has_full_body === 1 && $full_body_amount === null) $full_body_amount = $amount;
        if ($has_per_region === 1 && $per_region_amount === null) $per_region_amount = $amount;
        $is_extra = !empty($_POST['is_extra_treatment']) ? 1 : 0;
        if ($code === '' || $name === '') {
            $err = 'Treatment code and name are required.';
        } else {
            if ($tp_has_full_body_opt && $tp_has_full_body_amt && $tp_has_per_region_opt && $tp_has_per_region_amt) {
                $st = $conn->prepare("INSERT INTO treatment_prices
                    (treatment_code, treatment_name, amount, has_full_body_option, full_body_amount, has_per_region_option, per_region_amount, is_extra_treatment, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
                if ($st) $st->bind_param("ssdididi", $code, $name, $amount, $has_full_body, $full_body_amount, $has_per_region, $per_region_amount, $is_extra);
            } else {
                $st = $conn->prepare("INSERT INTO treatment_prices (treatment_code, treatment_name, amount, is_extra_treatment, is_active) VALUES (?, ?, ?, ?, 1)");
                if ($st) $st->bind_param("ssdi", $code, $name, $amount, $is_extra);
            }
            if (!$st) {
                $err = 'Could not create treatment (prepare failed: ' . $conn->error . ').';
            } else {
            if ($st->execute()) $msg = 'Treatment created.';
            else $err = 'Could not create treatment (' . $st->error . ').';
            $st->close();
            }
        }
    } elseif (isset($_POST['update_treatment'])) {
        $id = (int)($_POST['treatment_id'] ?? 0);
        $name = trim((string)($_POST['treatment_name'] ?? ''));
        $amount = (float)($_POST['amount'] ?? 0);
        $has_full_body = !empty($_POST['has_full_body_option']) ? 1 : 0;
        $full_body_amount = (isset($_POST['full_body_amount']) && trim((string)$_POST['full_body_amount']) !== '') ? (float)$_POST['full_body_amount'] : null;
        $has_per_region = !empty($_POST['has_per_region_option']) ? 1 : 0;
        $per_region_amount = (isset($_POST['per_region_amount']) && trim((string)$_POST['per_region_amount']) !== '') ? (float)$_POST['per_region_amount'] : null;
        if ($has_full_body === 0) $full_body_amount = null;
        if ($has_per_region === 0) $per_region_amount = null;
        if ($has_full_body === 1 && $full_body_amount === null) $full_body_amount = $amount;
        if ($has_per_region === 1 && $per_region_amount === null) $per_region_amount = $amount;
        $is_extra = !empty($_POST['is_extra_treatment']) ? 1 : 0;
        $is_active = !empty($_POST['is_active']) ? 1 : 0;
        if ($tp_has_full_body_opt && $tp_has_full_body_amt && $tp_has_per_region_opt && $tp_has_per_region_amt) {
            $st = $conn->prepare("UPDATE treatment_prices
                SET treatment_name = ?, amount = ?, has_full_body_option = ?, full_body_amount = ?, has_per_region_option = ?, per_region_amount = ?, is_extra_treatment = ?, is_active = ?
                WHERE id = ?");
            if ($st) $st->bind_param("sdididiii", $name, $amount, $has_full_body, $full_body_amount, $has_per_region, $per_region_amount, $is_extra, $is_active, $id);
        } else {
            $st = $conn->prepare("UPDATE treatment_prices SET treatment_name = ?, amount = ?, is_extra_treatment = ?, is_active = ? WHERE id = ?");
            if ($st) $st->bind_param("sdiii", $name, $amount, $is_extra, $is_active, $id);
        }
        if ($st) {
            $st->execute();
            $st->close();
            $msg = 'Treatment updated.';
        } else {
            $err = 'Could not update treatment (prepare failed: ' . $conn->error . ').';
        }
    } elseif (isset($_POST['delete_treatment'])) {
        $id = (int)($_POST['treatment_id'] ?? 0);
        $st = $conn->prepare("DELETE FROM treatment_prices WHERE id = ?");
        $st->bind_param("i", $id);
        $st->execute();
        $st->close();
        $msg = 'Treatment deleted.';
    } elseif (isset($_POST['update_registration_category'])) {
        $rid = (int)($_POST['registration_id'] ?? 0);
        $cat = trim((string)($_POST['billing_category'] ?? ''));
        $allowedCats = ['DYES', 'GETHNA', 'VIP', 'Regular', ''];
        if (!in_array($cat, $allowedCats, true)) {
            $err = 'Invalid billing category.';
        } else {
            $val = $cat === '' ? null : $cat;
            $st = $conn->prepare("UPDATE registrations SET billing_category = ? WHERE id = ?");
            $st->bind_param("si", $val, $rid);
            $st->execute();
            $st->close();
            $msg = 'Registration billing category updated.';
        }
    } elseif (isset($_POST['create_invoice_template'])) {
        $name = trim((string)($_POST['template_name'] ?? ''));
        $cfg = invoice_template_config_from_post();
        $html = build_invoice_template_html_from_config($cfg);
        $cfg_json = json_encode($cfg);
        if ($name === '' || $html === '') {
            $err = 'Template name and fields are required.';
        } else {
            $st = $conn->prepare("INSERT INTO invoice_templates (template_name, template_html, template_config, is_active) VALUES (?, ?, ?, 0)");
            if ($st) {
                $st->bind_param("sss", $name, $html, $cfg_json);
                if ($st->execute()) $msg = 'Invoice template created.';
                else $err = 'Could not create invoice template (' . $st->error . ').';
                $st->close();
            } else {
                $err = 'Could not create invoice template (prepare failed: ' . $conn->error . ').';
            }
        }
    } elseif (isset($_POST['update_invoice_template'])) {
        $tid = (int)($_POST['template_id'] ?? 0);
        $name = trim((string)($_POST['template_name'] ?? ''));
        $cfg = invoice_template_config_from_post();
        $html = build_invoice_template_html_from_config($cfg);
        $cfg_json = json_encode($cfg);
        if ($tid <= 0 || $name === '' || $html === '') {
            $err = 'Invalid template update payload.';
        } else {
            $st = $conn->prepare("UPDATE invoice_templates SET template_name = ?, template_html = ?, template_config = ? WHERE id = ?");
            if ($st) {
                $st->bind_param("sssi", $name, $html, $cfg_json, $tid);
                $st->execute();
                $st->close();
                $msg = 'Invoice template updated.';
            } else {
                $err = 'Could not update invoice template (prepare failed: ' . $conn->error . ').';
            }
        }
    } elseif (isset($_POST['delete_invoice_template'])) {
        $tid = (int)($_POST['template_id'] ?? 0);
        $st = $conn->prepare("DELETE FROM invoice_templates WHERE id = ?");
        if ($st) {
            $st->bind_param("i", $tid);
            $st->execute();
            $st->close();
            $msg = 'Invoice template deleted.';
        } else {
            $err = 'Could not delete invoice template (prepare failed: ' . $conn->error . ').';
        }
    } elseif (isset($_POST['activate_invoice_template'])) {
        $tid = (int)($_POST['template_id'] ?? 0);
        if ($tid > 0) {
            $conn->query("UPDATE invoice_templates SET is_active = 0");
            $st = $conn->prepare("UPDATE invoice_templates SET is_active = 1 WHERE id = ?");
            if ($st) {
                $st->bind_param("i", $tid);
                $st->execute();
                $st->close();
                $msg = 'Invoice template activated.';
            } else {
                $err = 'Could not activate template (prepare failed: ' . $conn->error . ').';
            }
        }
    } elseif (isset($_POST['set_referral_counter'])) {
        $source = trim((string)($_POST['referral_source'] ?? ''));
        $count = max(0, (int)($_POST['referral_count'] ?? 0));
        if ($source === '') {
            $err = 'Referral source name is required.';
        } else {
            set_referral_session_count($conn, $source, $count);
            $msg = 'Session counter for "' . htmlspecialchars($source) . '" updated to ' . $count . '.';
        }
    } elseif (isset($_POST['create_referral_counter'])) {
        $source = trim((string)($_POST['new_referral_source'] ?? ''));
        $limit = max(0, (int)($_POST['new_referral_limit'] ?? 500));
        if ($source === '') {
            $err = 'Referral source name is required.';
        } else {
            set_referral_session_count($conn, $source, 0);
            // Store the limit as a separate key
            $limit_key = 'session_limit_' . strtolower(trim($source));
            $limit_val = (string)$limit;
            $st = $conn->prepare("INSERT INTO billing_controls (control_key, control_value) VALUES (?, ?)
                                  ON DUPLICATE KEY UPDATE control_value = VALUES(control_value)");
            if ($st) {
                $st->bind_param("ss", $limit_key, $limit_val);
                $st->execute();
                $st->close();
            }
            $msg = 'Session counter for "' . htmlspecialchars($source) . '" created with limit ' . $limit . '.';
        }
    } elseif (isset($_POST['delete_referral_counter'])) {
        $source = trim((string)($_POST['referral_source'] ?? ''));
        if ($source !== '') {
            delete_referral_session_counter($conn, $source);
            // Also delete the limit
            $limit_key = 'session_limit_' . strtolower(trim($source));
            $st = $conn->prepare("DELETE FROM billing_controls WHERE control_key = ?");
            if ($st) {
                $st->bind_param("s", $limit_key);
                $st->execute();
                $st->close();
            }
            $msg = 'Session counter for "' . htmlspecialchars($source) . '" deleted.';
        }
    } elseif (isset($_POST['reset_referral_counter'])) {
        $source = trim((string)($_POST['referral_source'] ?? ''));
        if ($source !== '') {
            set_referral_session_count($conn, $source, 0);
            $msg = 'Session counter for "' . htmlspecialchars($source) . '" reset to 0.';
        }
    } elseif (isset($_POST['update_category_mapping'])) {
        $cat = trim((string)($_POST['billing_category'] ?? ''));
        $selected_ids = is_array($_POST['treatment_ids'] ?? null) ? $_POST['treatment_ids'] : [];
        $amounts = is_array($_POST['override_amounts'] ?? null) ? $_POST['override_amounts'] : [];
        
        if ($cat !== '') {
            $conn->query("DELETE FROM billing_category_mappings WHERE billing_category = '" . $conn->real_escape_string($cat) . "'");
            if ($selected_ids) {
                $st = $conn->prepare("INSERT INTO billing_category_mappings (billing_category, treatment_id, override_amount, is_suggested) VALUES (?, ?, ?, 1)");
                foreach ($selected_ids as $tid) {
                    $tid_int = (int)$tid;
                    $ovr = (isset($amounts[$tid]) && trim((string)$amounts[$tid]) !== '') ? (float)$amounts[$tid] : null;
                    $st->bind_param("sid", $cat, $tid_int, $ovr);
                    $st->execute();
                }
                $st->close();
            }
            $msg = 'Suggested treatments for ' . $cat . ' updated.';
        }
    } elseif (isset($_POST['delete_category_box'])) {
        $cat = trim((string)($_POST['billing_category'] ?? ''));
        if ($cat !== '') {
            $conn->query("DELETE FROM billing_category_mappings WHERE billing_category = '" . $conn->real_escape_string($cat) . "'");
            $msg = 'Category "' . $cat . '" and its mappings deleted.';
        }
    } elseif (isset($_POST['delete_completed_record'])) {
        $rid = (int)($_POST['registration_id'] ?? 0);
        if ($rid > 0) {
            $conn->query("UPDATE registrations SET amount_paid = NULL, payment_mode = NULL, utr_no = NULL WHERE id = $rid");
            $conn->query("DELETE FROM completed_bill_invoice_status WHERE registration_id = $rid");
            $conn->query("DELETE FROM payment_history WHERE registration_id = $rid");
            $msg = "Record #$rid has been moved back to Pending Bills.";
        }
    } elseif (isset($_POST['add_and_map_treatment'])) {
        $cat = trim((string)($_POST['billing_category'] ?? ''));
        $name = trim((string)($_POST['treatment_name'] ?? ''));
        $amount = (float)($_POST['amount'] ?? 0);
        $code = trim((string)($_POST['treatment_code'] ?? ''));

        if ($cat === '' || $name === '') {
            $err = 'Category and treatment name are required.';
        } else {
            if ($code === '') {
                $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '_', $name)) . '_' . rand(100, 999);
            }
            // 1. Create treatment
            $st = $conn->prepare("INSERT INTO treatment_prices (treatment_code, treatment_name, amount, is_active) VALUES (?, ?, ?, 1)");
            if ($st) {
                $st->bind_param("ssd", $code, $name, $amount);
                if ($st->execute()) {
                    $new_tid = $conn->insert_id;
                    $st->close();
                    // 2. Map to category
                    $st2 = $conn->prepare("INSERT INTO billing_category_mappings (billing_category, treatment_id, override_amount, is_suggested) VALUES (?, ?, ?, 1)");
                    if ($st2) {
                        $st2->bind_param("sid", $cat, $new_tid, $amount);
                        $st2->execute();
                        $st2->close();
                    }
                    $msg = 'New treatment "' . htmlspecialchars($name) . '" created and mapped to ' . $cat . '.';
                } else {
                    $err = 'Could not create treatment (Duplicate code or DB error: ' . $conn->error . ').';
                }
            } else {
                $err = 'Prepare failed: ' . $conn->error;
            }
        }
    } elseif (isset($_POST['create_bank'])) {
        $name = trim((string)($_POST['bank_name'] ?? ''));
        if ($name === '') {
            $err = 'Bank name is required.';
        } else {
            $st = $conn->prepare("INSERT INTO billing_banks (bank_name, is_active) VALUES (?, 1)");
            if ($st) {
                $st->bind_param("s", $name);
                if ($st->execute()) $msg = 'Bank "' . htmlspecialchars($name) . '" created.';
                else $err = 'Could not create bank (Duplicate name or DB error).';
                $st->close();
            }
        }
    } elseif (isset($_POST['update_bank'])) {
        $id = (int)($_POST['bank_id'] ?? 0);
        $name = trim((string)($_POST['bank_name'] ?? ''));
        $is_active = !empty($_POST['is_active']) ? 1 : 0;
        if ($id > 0 && $name !== '') {
            $st = $conn->prepare("UPDATE billing_banks SET bank_name = ?, is_active = ? WHERE id = ?");
            if ($st) {
                $st->bind_param("sii", $name, $is_active, $id);
                $st->execute();
                $st->close();
                $msg = 'Bank updated.';
            }
        }
    } elseif (isset($_POST['delete_bank'])) {
        $id = (int)($_POST['bank_id'] ?? 0);
        if ($id > 0) {
            $st = $conn->prepare("DELETE FROM billing_banks WHERE id = ?");
            if ($st) {
                $st->bind_param("i", $id);
                $st->execute();
                $st->close();
                $msg = 'Bank deleted.';
            }
        }
    }
}

$current_tab = $_GET['tab'] ?? 'control';

// Data fetching for both tabs
$dyesCount = get_dyes_session_count($conn);
$referral_counters = get_all_referral_session_counters($conn);
$referral_limits = [];
$rl_q = $conn->query("SELECT control_key, control_value FROM billing_controls WHERE control_key LIKE 'session_limit_%'");
while ($rl_q && ($rl_row = $rl_q->fetch_assoc())) {
    $src = substr($rl_row['control_key'], strlen('session_limit_'));
    $referral_limits[$src] = max(0, (int)($rl_row['control_value'] ?? 500));
}

// Data fetching for Management Tab
$intern_revenue = 0; $athlete_revenue = 0; $visitor_revenue = 0;
$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category = 'intern' AND MONTH(reg_date) = $view_month AND YEAR(reg_date) = $view_year");
if ($r && $row = $r->fetch_assoc()) $intern_revenue = (float)$row['total'];
$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category IN ('athlete', 'special_athlete') AND MONTH(reg_date) = $view_month AND YEAR(reg_date) = $view_year");
if ($r && $row = $r->fetch_assoc()) $athlete_revenue = (float)$row['total'];
$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(NULLIF(TRIM(COALESCE(amount_paid,'')),''),'N/A') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE category = 'visitor' AND MONTH(reg_date) = $view_month AND YEAR(reg_date) = $view_year");
if ($r && $row = $r->fetch_assoc()) $visitor_revenue = (float)$row['total'];

$completed_bills = [];
$q_completed = $conn->query("SELECT r.id, r.full_name, r.category, p.amount_paid, p.payment_mode, r.bank, p.payment_date AS reg_date,
                                    COALESCE(r.address, '') AS address, COALESCE(r.city, '') AS city, COALESCE(r.state, '') AS state, COALESCE(r.postal_code, '') AS postal_code,
                                    COALESCE(p.invoice_id, '') AS generated_invoice_id,
                                    COALESCE(p.is_invoice_generated, 0) AS is_invoice_generated,
                                    COALESCE(p.is_mail_sent, 0) AS is_mail_sent,
                                    p.id AS payment_id
                             FROM payment_history p
                             INNER JOIN registrations r ON r.id = p.registration_id
                             ORDER BY p.payment_date DESC, p.id DESC");
if ($q_completed) while ($row = $q_completed->fetch_assoc()) $completed_bills[] = $row;

$pending_bills = [];
$has_session_allocations_it = false;
$has_billing_category_col_it = false;

$sa_tbl_it = $conn->query("SHOW TABLES LIKE 'session_allocations'");
if ($sa_tbl_it && $sa_tbl_it->num_rows > 0) $has_session_allocations_it = true;

$bc_col_it = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_category'");
if ($bc_col_it && $bc_col_it->num_rows > 0) $has_billing_category_col_it = true;

$pending_unbilled_reg_ids_it = [];
$has_patient_packages_it = $conn->query("SHOW TABLES LIKE 'patient_packages'")->num_rows > 0;

$pending_unbilled_check_sql_it = "
    SELECT DISTINCT a.registration_id
    FROM appointments a
    INNER JOIN registrations r ON r.id = a.registration_id
    WHERE LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'
      AND LOWER(TRIM(COALESCE(a.billing_status, 'unbilled'))) = 'unbilled'
      AND LOWER(TRIM(COALESCE(r.category, ''))) != 'coach'
";
$pq_check_it = $conn->query($pending_unbilled_check_sql_it);
if ($pq_check_it) {
    while ($row = $pq_check_it->fetch_assoc()) $pending_unbilled_reg_ids_it[] = (int)$row['registration_id'];
}
$in_list_it = !empty($pending_unbilled_reg_ids_it) ? implode(',', $pending_unbilled_reg_ids_it) : '0';

$comp_pending_sql_it = "
    SELECT
        r.id,
        r.full_name,
        r.category,
        " . ($has_billing_category_col_it ? "COALESCE(r.billing_category, '') AS billing_category," : "'' AS billing_category,") . "
        r.phone,
        r.reg_date,
        GREATEST(
            r.reg_date,
            COALESCE((SELECT MAX(TIMESTAMP(sa.scheduled_date, COALESCE(sa.scheduled_time, '00:00:00'))) FROM session_allocations sa WHERE sa.registration_id = r.id AND LOWER(TRIM(COALESCE(sa.status, ''))) IN ('completed', 'complete', 'done')), '0000-00-00 00:00:00'),
            COALESCE((SELECT MAX(start_time) FROM appointments a WHERE a.registration_id = r.id AND LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'), '0000-00-00 00:00:00')
        ) AS latest_activity_ts
    FROM registrations r
    WHERE (r.project_id IS NULL OR r.project_id = 0)
      AND LOWER(TRIM(COALESCE(r.category, ''))) != 'coach'
      AND NOT (LOWER(TRIM(COALESCE(r.category, ''))) = 'intern' AND UPPER(TRIM(COALESCE(r.amount_paid, ''))) = 'N/A')
      AND (
            (
                r.amount_paid IS NULL
                OR TRIM(COALESCE(r.amount_paid, '')) = ''
                OR TRIM(COALESCE(r.amount_paid, '')) = '0'
                OR TRIM(COALESCE(r.amount_paid, '')) = '0.00'
                OR UPPER(TRIM(COALESCE(r.amount_paid, ''))) = 'N/A'
            )
            OR r.id IN ($in_list_it)
            " . ($has_session_allocations_it ? "OR r.id IN (SELECT registration_id FROM session_allocations WHERE LOWER(TRIM(COALESCE(status, ''))) IN ('completed', 'complete', 'done'))" : "") . "
          )
    ORDER BY latest_activity_ts DESC, r.reg_date DESC
";

$q_pending_it = $conn->query($comp_pending_sql_it);
$pending_bills_raw_it = [];
if ($q_pending_it) {
    while ($row = $q_pending_it->fetch_assoc()) {
        $pending_bills_raw_it[] = $row;
    }
}

$departments_map_it = [];
$dept_res_it = $conn->query("SELECT id, name FROM departments");
if ($dept_res_it) {
    while ($dept_row = $dept_res_it->fetch_assoc()) {
        $departments_map_it[(int)$dept_row['id']] = $dept_row['name'];
    }
}

$unbilled_appointments_it = [];
$app_res_it = $conn->query("
    SELECT a.id, a.registration_id, a.start_time, a.service_type, a.department_id
    FROM appointments a
    INNER JOIN registrations r ON r.id = a.registration_id
    WHERE LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'
      AND LOWER(TRIM(COALESCE(a.billing_status, 'unbilled'))) = 'unbilled'
      AND LOWER(TRIM(COALESCE(r.category, ''))) != 'coach'
    ORDER BY a.start_time DESC
");
if ($app_res_it) {
    while ($app_row = $app_res_it->fetch_assoc()) {
        $unbilled_appointments_it[(int)$app_row['registration_id']][] = $app_row;
    }
}

$unbilled_allocations_it = [];
if ($has_session_allocations_it) {
    $sa_res_it = $conn->query("
        SELECT sa.id, sa.registration_id, sa.scheduled_date, sa.scheduled_time, sa.session_type, sa.department_id
        FROM session_allocations sa
        INNER JOIN registrations r ON r.id = sa.registration_id
        WHERE LOWER(TRIM(COALESCE(sa.status, ''))) IN ('completed', 'complete', 'done')
          AND LOWER(TRIM(COALESCE(r.category, ''))) != 'coach'
        ORDER BY sa.scheduled_date DESC
    ");
    if ($sa_res_it) {
        while ($sa_row = $sa_res_it->fetch_assoc()) {
            $unbilled_allocations_it[(int)$sa_row['registration_id']][] = $sa_row;
        }
    }
}

// Merge and deduplicate sessions by date and department_id per registration
$merged_sessions_it = [];
foreach ($unbilled_appointments_it as $rid => $appts) {
    foreach ($appts as $appt) {
        $date = date('Y-m-d', strtotime($appt['start_time']));
        $dept_id = (int)$appt['department_id'];
        $key = $rid . '_' . $date . '_' . $dept_id;
        
        $merged_sessions_it[$rid][$key] = [
            'time' => $appt['start_time'],
            'display_type' => $appt['service_type'],
            'department_id' => $dept_id,
            'source' => 'appointment',
            'id' => $appt['id']
        ];
    }
}

foreach ($unbilled_allocations_it as $rid => $allocs) {
    foreach ($allocs as $sa) {
        $date = $sa['scheduled_date'];
        $dept_id = (int)$sa['department_id'];
        $key = $rid . '_' . $date . '_' . $dept_id;
        
        if (!isset($merged_sessions_it[$rid][$key])) {
            $s_time = $sa['scheduled_time'] ?: '00:00:00';
            $sa_ts = $sa['scheduled_date'] . ' ' . $s_time;
            
            $merged_sessions_it[$rid][$key] = [
                'time' => $sa_ts,
                'display_type' => $sa['session_type'],
                'department_id' => $dept_id,
                'source' => 'allocation',
                'id' => $sa['id']
            ];
        }
    }
}

foreach ($pending_bills_raw_it as $r) {
    $rid = (int)$r['id'];
    
    $is_registration_fee_unpaid = (
        $r['amount_paid'] === null
        || trim((string)$r['amount_paid']) === ''
        || trim((string)$r['amount_paid']) === '0'
        || trim((string)$r['amount_paid']) === '0.00'
        || strtoupper(trim((string)$r['amount_paid'])) === 'N/A'
    );
    
    if ($is_registration_fee_unpaid) {
        $pending_bills[] = $r;
    }
    
    if (isset($merged_sessions_it[$rid])) {
        foreach ($merged_sessions_it[$rid] as $session) {
            $session_row = $r;
            $session_row['reg_date'] = $session['time'];
            $session_row['latest_activity_ts'] = $session['time'];
            
            $dept_name = $departments_map_it[(int)$session['department_id']] ?? '';
            $display_type = $session['display_type'] ?: $dept_name ?: 'Session';
            $session_row['full_name'] = $r['full_name'] . " (" . $display_type . ")";
            
            $pending_bills[] = $session_row;
        }
    }
}

usort($pending_bills, function($a, $b) {
    $ta = $a['latest_activity_ts'] ?? '0000-00-00 00:00:00';
    $tb = $b['latest_activity_ts'] ?? '0000-00-00 00:00:00';
    if ($ta === $tb) {
        $da = $a['reg_date'] ?? '0000-00-00 00:00:00';
        $db = $b['reg_date'] ?? '0000-00-00 00:00:00';
        return strcmp($db, $da);
    }
    return strcmp($tb, $ta);
});

// Fetch distinct referred_by values from registrations for suggestions
$referred_by_values = [];
$rb_q = $conn->query("SELECT DISTINCT TRIM(referred_by) AS rb FROM registrations WHERE referred_by IS NOT NULL AND TRIM(referred_by) != '' ORDER BY rb ASC");
while ($rb_q && ($rb_row = $rb_q->fetch_assoc())) {
    $referred_by_values[] = $rb_row['rb'];
}

$treatments = [];
$tr = $conn->query("SELECT
    id, treatment_code, treatment_name, amount,
    " . ($tp_has_full_body_opt ? "has_full_body_option" : "0 AS has_full_body_option") . ",
    " . ($tp_has_full_body_amt ? "full_body_amount" : "NULL AS full_body_amount") . ",
    " . ($tp_has_per_region_opt ? "has_per_region_option" : "0 AS has_per_region_option") . ",
    " . ($tp_has_per_region_amt ? "per_region_amount" : "NULL AS per_region_amount") . ", is_extra_treatment, is_active
    FROM treatment_prices ORDER BY treatment_name ASC");
while ($tr && ($row = $tr->fetch_assoc())) $treatments[] = $row;

$regs = [];
$rr = $conn->query("SELECT id, full_name, category, COALESCE(billing_category,'') AS billing_category FROM registrations
                    WHERE (project_id IS NULL OR project_id = 0) AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete','special_athlete','visitor')
                    ORDER BY reg_date DESC LIMIT 300");
while ($rr && ($row = $rr->fetch_assoc())) $regs[] = $row;

$invoice_templates = [];
$tp = $conn->query("SELECT id, template_name, template_html, template_config, is_active FROM invoice_templates ORDER BY is_active DESC, updated_at DESC, id DESC");
while ($tp && ($row = $tp->fetch_assoc())) $invoice_templates[] = $row;

$category_mappings = [];
$cm = $conn->query("SELECT billing_category, treatment_id, override_amount FROM billing_category_mappings");
while ($cm && ($row = $cm->fetch_assoc())) {
    $category_mappings[$row['billing_category']][$row['treatment_id']] = $row['override_amount'] !== null ? (float)$row['override_amount'] : null;
}

$banks = [];
$br = $conn->query("SELECT id, bank_name, is_active FROM billing_banks ORDER BY bank_name ASC");
while ($br && ($row = $br->fetch_assoc())) $banks[] = $row;

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT Billing Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'it_billing'; include __DIR__ . '/includes/it_sidebar.php'; ?>
    <main class="flex-1 overflow-y-auto p-6 md:p-10">
        <div class="max-w-7xl mx-auto">
        <?php
        $it_header_title = 'IT Billing & Management';
        $it_header_subtitle = 'Control billing configurations, invoices, and payment tracking.';
        $it_header_extra = '<div class="flex bg-white/50 backdrop-blur rounded-xl p-1 w-fit border border-slate-200">
            <a href="?tab=control" class="px-4 py-1.5 rounded-lg text-xs font-bold transition ' . ($current_tab === 'control' ? 'bg-[#005af5] text-white shadow-md' : 'text-slate-500 hover:text-[#005af5]') . '">Control</a>
            <a href="?tab=management" class="px-4 py-1.5 rounded-lg text-xs font-bold transition ' . ($current_tab === 'management' ? 'bg-[#005af5] text-white shadow-md' : 'text-slate-500 hover:text-[#005af5]') . '">Management</a>
        </div>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <?php if ($msg): ?><div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700"><?php echo htmlspecialchars($msg); ?></div><?php endif; ?>
        <?php if ($err): ?><div class="mb-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>

        <?php if ($current_tab === 'control'): ?>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
            <div class="lg:col-span-4 space-y-6">
                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-1 flex items-center gap-2"><span class="text-blue-500">🔢</span> DYES Session Counter</h2>
                    <p class="text-sm text-slate-500 mb-4">Current: <span class="font-bold text-[#0a192f]"><?php echo (int)$dyesCount; ?></span> / 500</p>
                    <form method="post" action="it_billing.php" class="space-y-3">
                        <input type="hidden" name="set_dyes_counter" value="1">
                        <input type="number" min="0" name="dyes_session_count" value="<?php echo (int)$dyesCount; ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 focus:ring-1 focus:ring-blue-400 outline-none transition">
                        <button class="w-full px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-medium transition">Save Counter</button>
                    </form>
                    <form method="post" action="it_billing.php" class="mt-3">
                        <input type="hidden" name="reset_dyes_counter" value="1">
                        <button class="w-full px-3 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-lg font-medium transition" onclick="return confirm('Reset counter to 0?')">Reset / Delete Counter</button>
                    </form>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-orange-500">📊</span> Referral Session Counters</h2>
                    <p class="text-xs text-slate-500 mb-4">Track session counts for each referral source (from the "Referred By" field in registrations). Similar to DYES but for any source.</p>

                    <?php if (empty($referral_counters)): ?>
                        <p class="text-sm text-slate-400 italic mb-4">No referral counters created yet.</p>
                    <?php else: ?>
                        <div class="space-y-3 mb-5">
                            <?php foreach ($referral_counters as $src => $cnt):
                                $limit = $referral_limits[$src] ?? 500;
                                $pct = $limit > 0 ? min(100, round(($cnt / $limit) * 100)) : 0;
                                $bar_color = $pct >= 100 ? 'bg-rose-500' : ($pct >= 75 ? 'bg-amber-500' : 'bg-blue-500');
                            ?>
                                <div class="border border-slate-100 rounded-xl p-4 bg-slate-50/50">
                                    <div class="flex items-center justify-between mb-2">
                                        <div>
                                            <span class="font-semibold text-sm capitalize"><?php echo htmlspecialchars($src); ?></span>
                                            <span class="text-xs text-slate-500 ml-2"><?php echo $cnt; ?> / <?php echo $limit; ?></span>
                                        </div>
                                        <span class="text-xs font-medium px-2 py-0.5 rounded-full <?php echo $pct >= 100 ? 'bg-rose-100 text-rose-700' : 'bg-blue-50 text-blue-700'; ?>"><?php echo $pct; ?>%</span>
                                    </div>
                                    <div class="w-full bg-slate-200 rounded-full h-1.5 mb-3">
                                        <div class="<?php echo $bar_color; ?> h-1.5 rounded-full transition-all" style="width:<?php echo $pct; ?>%"></div>
                                    </div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <form method="post" action="it_billing.php" class="flex items-center gap-2">
                                            <input type="hidden" name="set_referral_counter" value="1">
                                            <input type="hidden" name="referral_source" value="<?php echo htmlspecialchars($src); ?>">
                                            <input type="number" min="0" name="referral_count" value="<?php echo $cnt; ?>" class="w-20 px-2 py-1 border border-slate-200 rounded-lg text-sm focus:border-blue-400 outline-none">
                                            <button class="px-2 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-medium transition">Save</button>
                                        </form>
                                        <form method="post" action="it_billing.php">
                                            <input type="hidden" name="reset_referral_counter" value="1">
                                            <input type="hidden" name="referral_source" value="<?php echo htmlspecialchars($src); ?>">
                                            <button class="px-2 py-1 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-medium transition" onclick="return confirm('Reset counter for <?php echo htmlspecialchars($src); ?> to 0?')">Reset</button>
                                        </form>
                                        <form method="post" action="it_billing.php">
                                            <input type="hidden" name="delete_referral_counter" value="1">
                                            <input type="hidden" name="referral_source" value="<?php echo htmlspecialchars($src); ?>">
                                            <button class="px-2 py-1 bg-rose-100 hover:bg-rose-200 text-rose-700 rounded-lg text-xs font-medium transition" onclick="return confirm('Delete counter for <?php echo htmlspecialchars($src); ?>? This cannot be undone.')">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <details class="border border-slate-200 rounded-xl">
                        <summary class="cursor-pointer px-4 py-3 bg-slate-50 rounded-xl font-medium text-sm hover:bg-slate-100 transition">+ Create New Session Counter</summary>
                        <div class="p-4">
                            <form method="post" action="it_billing.php" class="space-y-3">
                                <input type="hidden" name="create_referral_counter" value="1">
                                <div>
                                    <label class="block text-xs text-slate-600 font-medium mb-1">Referral Source Name</label>
                                    <input name="new_referral_source" list="referred_by_suggestions" placeholder="e.g. DYES, GETHNA, VIP..." required class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition text-sm">
                                    <datalist id="referred_by_suggestions">
                                        <?php foreach ($referred_by_values as $rbv): ?>
                                            <option value="<?php echo htmlspecialchars($rbv); ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                    <p class="text-[10px] text-slate-400 mt-1">Select from existing "Referred By" values or type a new one.</p>
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-600 font-medium mb-1">Session Limit (Free Quota)</label>
                                    <input type="number" min="1" name="new_referral_limit" value="500" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition text-sm">
                                </div>
                                <button class="w-full px-3 py-2 bg-orange-600 hover:bg-orange-700 text-white rounded-lg font-medium transition text-sm">Create Counter</button>
                            </form>
                        </div>
                    </details>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-indigo-500">🏷️</span> Category-Specific Base Treatments</h2>
                    <p class="text-xs text-slate-500 mb-4">Define which treatments appear/suggest by default when a specific billing category (like DYES or GETHNA) is detected.</p>
                    
                    <div class="space-y-4">
                        <?php 
                        $default_cats = ['DYES', 'GETHNA', 'VIP', 'Regular', 'Athlete', 'Visitor', 'Special Athlete'];
                        $mapped_cats = array_keys($category_mappings);
                        $all_cats = array_unique(array_merge($default_cats, $mapped_cats));
                        
                        foreach ($all_cats as $cat): 
                            $is_removable = !in_array($cat, $default_cats, true);
                        ?>
                            <details class="border border-slate-100 rounded-xl bg-slate-50/30 overflow-hidden">
                                <summary class="cursor-pointer px-4 py-3 font-semibold text-sm hover:bg-slate-100 transition flex items-center justify-between">
                                    <span><?php echo htmlspecialchars($cat); ?> Treatments</span>
                                    <div class="flex items-center gap-2">
                                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-200 text-slate-600"><?php echo count($category_mappings[$cat] ?? []); ?> mapped</span>
                                        <?php if ($is_removable): ?>
                                            <form method="post" action="it_billing.php" onsubmit="return confirm('Delete this company box and all its mappings?')" class="inline">
                                                <input type="hidden" name="delete_category_box" value="1">
                                                <input type="hidden" name="billing_category" value="<?php echo htmlspecialchars($cat); ?>">
                                                <button class="text-rose-500 hover:text-rose-700 p-1">🗑️</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </summary>
                                <div class="p-4 bg-white">
                                    <form method="post" action="it_billing.php" class="space-y-3">
                                        <input type="hidden" name="update_category_mapping" value="1">
                                        <input type="hidden" name="billing_category" value="<?php echo htmlspecialchars($cat); ?>">
                                        
                                        <div class="space-y-2 max-h-[200px] overflow-y-auto border border-slate-100 rounded-lg p-2">
                                            <div class="text-[10px] font-bold text-slate-400 uppercase flex justify-between px-2 mb-1">
                                                <span>Treatment</span>
                                                <span>Custom Amount (Optional)</span>
                                            </div>
                                            <?php foreach ($treatments as $t): if (!empty($t['is_extra_treatment'])) continue; 
                                                $is_mapped = isset($category_mappings[$cat][$t['id']]);
                                                $ovr_amt = $is_mapped ? $category_mappings[$cat][$t['id']] : null;
                                            ?>
                                                <div class="flex items-center justify-between gap-4 py-1 px-2 hover:bg-slate-50 rounded transition">
                                                    <label class="flex items-center gap-2 text-xs cursor-pointer flex-1">
                                                        <input type="checkbox" name="treatment_ids[]" value="<?php echo $t['id']; ?>" <?php echo $is_mapped ? 'checked' : ''; ?> class="rounded text-indigo-600">
                                                        <span><?php echo htmlspecialchars($t['treatment_name']); ?></span>
                                                    </label>
                                                    <div class="flex items-center gap-1">
                                                        <span class="text-[10px] text-slate-400">₹</span>
                                                        <input type="number" step="0.01" min="0" name="override_amounts[<?php echo $t['id']; ?>]" value="<?php echo $ovr_amt !== null ? $ovr_amt : ''; ?>" placeholder="<?php echo number_format($t['amount'], 2); ?>" class="w-20 px-1 py-0.5 border border-slate-200 rounded text-right text-xs focus:border-indigo-400 outline-none">
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <button class="w-full px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-medium transition">Update <?php echo htmlspecialchars($cat); ?> List & Amounts</button>
                                    </form>

                                    <!-- Quick Add & Map New Treatment -->
                                    <div class="mt-4 pt-4 border-t border-slate-100">
                                        <h4 class="text-[10px] font-bold text-slate-400 uppercase mb-2">Add & Map New Treatment to <?php echo htmlspecialchars($cat); ?></h4>
                                        <form method="post" action="it_billing.php" class="flex flex-wrap gap-2">
                                            <input type="hidden" name="add_and_map_treatment" value="1">
                                            <input type="hidden" name="billing_category" value="<?php echo htmlspecialchars($cat); ?>">
                                            <input type="text" name="treatment_name" placeholder="Treatment Name (e.g. Special Physio)" required class="flex-1 min-w-[140px] px-3 py-1.5 border border-slate-200 rounded-lg text-xs focus:border-indigo-400 outline-none">
                                            <input type="number" step="0.01" min="0" name="amount" placeholder="Amount (₹)" required class="w-24 px-3 py-1.5 border border-slate-200 rounded-lg text-xs focus:border-indigo-400 outline-none">
                                            <button class="px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white rounded-lg text-xs font-medium transition shadow-sm">+ Add & Map</button>
                                        </form>
                                        <p class="text-[9px] text-slate-400 mt-1">This will create a new system-wide treatment and immediately assign it to the <?php echo htmlspecialchars($cat); ?> category list.</p>
                                    </div>
                                </div>
                            </details>
                        <?php endforeach; ?>
                    </div>

                    <div class="mt-4 pt-4 border-t border-slate-100">
                        <details class="text-xs">
                            <summary class="cursor-pointer text-indigo-600 hover:text-indigo-800 font-medium">+ Add New Company / Category Mapping</summary>
                            <div class="mt-3 p-3 bg-slate-50 rounded-xl border border-slate-200">
                                <form method="post" action="it_billing.php" class="space-y-2">
                                    <input type="hidden" name="update_category_mapping" value="1">
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase">Company Name</label>
                                    <input name="billing_category" list="referred_by_suggestions" placeholder="e.g. SAI, JSW, etc." required class="w-full px-3 py-1.5 border border-slate-200 rounded-lg focus:border-indigo-400 outline-none transition">
                                    <p class="text-[10px] text-slate-400">After creating, you can expand its box above to select treatments and set amounts.</p>
                                    <button class="w-full px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white rounded-lg font-medium transition">Create Box</button>
                                </form>
                            </div>
                        </details>
                    </div>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-emerald-500">💊</span> Create Treatment</h2>
                    <form method="post" action="it_billing.php" class="space-y-3">
                        <input type="hidden" name="create_treatment" value="1">
                        <input name="treatment_code" placeholder="Code (e.g. PHYSIO_1)" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition">
                        <input name="treatment_name" placeholder="Treatment name" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition">
                        <input type="number" step="0.01" min="0" name="amount" placeholder="Amount (₹)" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition">
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="has_full_body_option" value="1" class="rounded"> Full Body option</label>
                        <input type="number" step="0.01" min="0" name="full_body_amount" placeholder="Full Body amount" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition">
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="has_per_region_option" value="1" class="rounded"> Per Region option</label>
                        <input type="number" step="0.01" min="0" name="per_region_amount" placeholder="Per Region amount" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition">
                        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="is_extra_treatment" value="1" class="rounded"> Extra treatment</label>
                        <button class="w-full px-3 py-2 bg-[#0a192f] hover:bg-[#112240] text-white rounded-lg font-medium transition">+ Add Treatment</button>
                    </form>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-blue-500">🏦</span> Manage Banks</h2>
                    <p class="text-xs text-slate-500 mb-4">Add or manage bank options for the billing module dropdown.</p>
                    
                    <div class="space-y-4 mb-6">
                        <?php if (empty($banks)): ?>
                            <p class="text-sm text-slate-400 italic">No banks added yet.</p>
                        <?php else: ?>
                            <div class="space-y-2 max-h-[200px] overflow-y-auto border border-slate-100 rounded-lg p-2">
                                <?php foreach ($banks as $bank): ?>
                                    <div class="flex items-center justify-between gap-2 py-2 px-2 hover:bg-slate-50 rounded border-b border-slate-50 last:border-0 transition">
                                        <form method="post" action="it_billing.php" class="flex items-center gap-2 flex-1">
                                            <input type="hidden" name="bank_id" value="<?php echo $bank['id']; ?>">
                                            <input type="text" name="bank_name" value="<?php echo htmlspecialchars($bank['bank_name']); ?>" required class="flex-1 px-2 py-1 border border-slate-200 rounded text-xs focus:border-blue-400 outline-none">
                                            <label class="flex items-center gap-1 text-[10px] text-slate-500">
                                                <input type="checkbox" name="is_active" value="1" <?php echo $bank['is_active'] ? 'checked' : ''; ?> class="rounded"> Active
                                            </label>
                                            <button name="update_bank" value="1" class="px-2 py-1 bg-blue-600 text-white rounded text-[10px] font-medium">Save</button>
                                        </form>
                                        <form method="post" action="it_billing.php" onsubmit="return confirm('Delete this bank option?')">
                                            <input type="hidden" name="bank_id" value="<?php echo $bank['id']; ?>">
                                            <button name="delete_bank" value="1" class="text-rose-500 hover:text-rose-700 text-xs">🗑️</button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="pt-4 border-t border-slate-100">
                        <h4 class="text-xs font-bold text-slate-600 mb-2">Add New Bank</h4>
                        <form method="post" action="it_billing.php" class="flex gap-2">
                            <input type="hidden" name="create_bank" value="1">
                            <input type="text" name="bank_name" placeholder="Bank Name (e.g. ICICI Bank)" required class="flex-1 px-3 py-2 border border-slate-200 rounded-lg text-sm focus:border-blue-400 outline-none">
                            <button class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-lg text-sm font-medium transition shadow-sm">Add</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-8 space-y-8">
                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-amber-500">💰</span> Treatment Price Master</h2>
                    <div class="overflow-auto max-h-[340px] border border-slate-100 rounded-lg">
                        <table class="w-full text-sm">
                            <thead class="sticky top-0 bg-white">
                                <tr class="border-b text-slate-500">
                                    <th class="py-2 text-left">Code</th>
                                    <th class="py-2 text-left">Name</th>
                                    <th class="py-2 text-right">Amount</th>
                                    <th class="py-2 text-left">Full Body</th>
                                    <th class="py-2 text-left">Per Region</th>
                                    <th class="py-2 text-left">Flags</th>
                                    <th class="py-2 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($treatments as $t): ?>
                                <tr class="border-b border-slate-100">
                                    <form method="post" action="it_billing.php">
                                        <input type="hidden" name="treatment_id" value="<?php echo (int)$t['id']; ?>">
                                        <td class="py-2"><?php echo htmlspecialchars($t['treatment_code']); ?></td>
                                        <td class="py-2"><input name="treatment_name" value="<?php echo htmlspecialchars($t['treatment_name']); ?>" class="w-full px-2 py-1 border border-slate-300 rounded"></td>
                                        <td class="py-2 text-right"><input type="number" step="0.01" min="0" name="amount" value="<?php echo htmlspecialchars($t['amount']); ?>" class="w-28 px-2 py-1 border border-slate-300 rounded text-right"></td>
                                        <td class="py-2">
                                            <label class="text-xs mr-1"><input type="checkbox" name="has_full_body_option" value="1" <?php echo !empty($t['has_full_body_option']) ? 'checked' : ''; ?>> Enabled</label>
                                            <input type="number" step="0.01" min="0" name="full_body_amount" value="<?php echo htmlspecialchars((string)($t['full_body_amount'] ?? '')); ?>" class="w-24 px-2 py-1 border border-slate-300 rounded text-right text-xs" placeholder="Amount">
                                        </td>
                                        <td class="py-2">
                                            <label class="text-xs mr-1"><input type="checkbox" name="has_per_region_option" value="1" <?php echo !empty($t['has_per_region_option']) ? 'checked' : ''; ?>> Enabled</label>
                                            <input type="number" step="0.01" min="0" name="per_region_amount" value="<?php echo htmlspecialchars((string)($t['per_region_amount'] ?? '')); ?>" class="w-24 px-2 py-1 border border-slate-300 rounded text-right text-xs" placeholder="Amount">
                                        </td>
                                        <td class="py-2">
                                            <label class="text-xs mr-2"><input type="checkbox" name="is_extra_treatment" value="1" <?php echo !empty($t['is_extra_treatment']) ? 'checked' : ''; ?>> Extra</label>
                                            <label class="text-xs"><input type="checkbox" name="is_active" value="1" <?php echo !empty($t['is_active']) ? 'checked' : ''; ?>> Active</label>
                                        </td>
                                        <td class="py-2 text-right whitespace-nowrap">
                                            <button name="update_treatment" value="1" class="px-2 py-1 bg-blue-600 text-white rounded text-xs">Save</button>
                                            <button name="delete_treatment" value="1" class="px-2 py-1 bg-rose-600 text-white rounded text-xs" onclick="return confirm('Delete this treatment?')">Delete</button>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-purple-500">🏷️</span> Registration Billing Category Control</h2>
                    <div class="overflow-auto max-h-[300px]">
                        <table class="w-full text-sm">
                            <thead class="sticky top-0 bg-white">
                                <tr class="border-b text-slate-500">
                                    <th class="py-2 text-left">Name</th>
                                    <th class="py-2 text-left">Reg Category</th>
                                    <th class="py-2 text-left">Billing Category</th>
                                    <th class="py-2 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($regs as $r): ?>
                                <tr class="border-b border-slate-100">
                                    <form method="post" action="it_billing.php">
                                        <input type="hidden" name="registration_id" value="<?php echo (int)$r['id']; ?>">
                                        <td class="py-2"><?php echo htmlspecialchars($r['full_name']); ?></td>
                                        <td class="py-2"><?php echo htmlspecialchars($r['category']); ?></td>
                                        <td class="py-2">
                                            <select name="billing_category" class="px-2 py-1 border border-slate-300 rounded">
                                                <?php $cur = (string)$r['billing_category']; ?>
                                                <option value="" <?php echo $cur === '' ? 'selected' : ''; ?>>Auto-detect</option>
                                                <option value="DYES" <?php echo $cur === 'DYES' ? 'selected' : ''; ?>>DYES</option>
                                                <option value="GETHNA" <?php echo $cur === 'GETHNA' ? 'selected' : ''; ?>>GETHNA</option>
                                                <option value="VIP" <?php echo $cur === 'VIP' ? 'selected' : ''; ?>>VIP</option>
                                                <option value="Athlete" <?php echo $cur === 'Athlete' ? 'selected' : ''; ?>>Athlete</option>
                                                <option value="Visitor" <?php echo $cur === 'Visitor' ? 'selected' : ''; ?>>Visitor</option>
                                                <option value="Special Athlete" <?php echo $cur === 'Special Athlete' ? 'selected' : ''; ?>>Special Athlete</option>
                                                <option value="Regular" <?php echo $cur === 'Regular' ? 'selected' : ''; ?>>Regular</option>
                                            </select>
                                        </td>
                                        <td class="py-2 text-right">
                                            <button name="update_registration_category" value="1" class="px-2 py-1 bg-blue-600 text-white rounded text-xs">Save</button>
                                        </td>
                                    </form>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6">
                    <h2 class="font-bold text-base mb-4 flex items-center gap-2"><span class="text-blue-500">📄</span> Invoice Templates</h2>

                    <!-- Quick-create Intern Template -->
                    <?php
                    $intern_cfg = intern_invoice_template_config();
                    $intern_tpl_exists = false;
                    foreach ($invoice_templates as $tpl_check) {
                        if (stripos($tpl_check['template_name'] ?? '', 'intern') !== false) {
                            $intern_tpl_exists = true;
                            break;
                        }
                    }
                    // The following PHP block was likely intended to be inserted here,
                    // but was malformed in the instruction.
                    // It seems to be part of a larger logic to determine active/intern templates.
                    // Since the original document did not contain this logic, and the instruction
                    // provided a syntax error, I will assume the user intended to fix the syntax
                    // of the existing intern_tpl_exists check and not introduce new logic here.
                    // If the user intended to add the `if ($intern_tpl_cfg === null)` logic,
                    // they would need to provide the full context for `$tname`, `$cfg_dec`,
                    // `$intern_tpl_cfg`, and `$active_tpl_cfg`.
                    // For now, I'm only fixing the syntax error in the existing line.
                    // The instruction's snippet `if (stripos($tpl_check['template_name']        if (stripos($tname, 'intern') !== false) {`
                    // was a syntax error. The original code was `if (stripos($tpl_check['template_name'] ?? '', 'intern') !== false) {`.
                    // I am restoring the correct syntax for the existing `intern_tpl_exists` check.
                    // The lines `if ($intern_tpl_cfg === null) $intern_tpl_cfg = $cfg_dec;` etc.
                    // are not present in the original document and seem to be part of a different
                    // PHP block that was accidentally included in the instruction's diff.
                    // I will not add them as they would introduce undeclared variables and
                    // break the existing code.
                    if (!$intern_tpl_exists): ?>
                    <div class="mb-6 p-4 bg-amber-50 border border-amber-200 rounded-xl">
                        <p class="text-sm text-amber-800 font-medium mb-2">⚠️ No Intern invoice template found. Create one with the correct defaults (HSN 9992, CGST 9%, SGST 9%).</p>
                        <form method="post" action="it_billing.php">
                            <input type="hidden" name="create_invoice_template" value="1">
                            <input type="hidden" name="template_name" value="Intern Tax Invoice">
                            <input type="hidden" name="cfg_company_name" value="<?php echo htmlspecialchars($intern_cfg['company_name']); ?>">
                            <input type="hidden" name="cfg_company_subtitle" value="<?php echo htmlspecialchars($intern_cfg['company_subtitle']); ?>">
                            <input type="hidden" name="cfg_company_phone" value="<?php echo htmlspecialchars($intern_cfg['company_phone']); ?>">
                            <input type="hidden" name="cfg_company_gstin" value="<?php echo htmlspecialchars($intern_cfg['company_gstin']); ?>">
                            <input type="hidden" name="cfg_default_city" value="<?php echo htmlspecialchars($intern_cfg['default_city']); ?>">
                            <input type="hidden" name="cfg_default_hsn" value="<?php echo htmlspecialchars($intern_cfg['default_hsn']); ?>">
                            <input type="hidden" name="cfg_default_description" value="<?php echo htmlspecialchars($intern_cfg['default_description']); ?>">
                            <input type="hidden" name="cfg_default_payment_mode" value="<?php echo htmlspecialchars($intern_cfg['default_payment_mode']); ?>">
                            <input type="hidden" name="cfg_default_cgst_rate" value="<?php echo htmlspecialchars($intern_cfg['default_cgst_rate']); ?>">
                            <input type="hidden" name="cfg_default_sgst_rate" value="<?php echo htmlspecialchars($intern_cfg['default_sgst_rate']); ?>">
                            <input type="hidden" name="cfg_company_address" value="<?php echo htmlspecialchars($intern_cfg['company_address']); ?>">
                            <input type="hidden" name="cfg_bank_accounts_json" value='<?php echo htmlspecialchars(json_encode($intern_cfg['bank_accounts']), ENT_QUOTES, "UTF-8"); ?>'>
                            <button class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-sm font-medium transition">🎓 Create Intern Tax Invoice Template</button>
                        </form>
                    </div>
                    <?php endif; ?>

                    <?php $new_cfg = default_invoice_template_config(); ?>
                    <details class="mb-6 border border-slate-200 rounded-xl">
                        <summary class="cursor-pointer px-4 py-3 bg-slate-50 rounded-xl font-medium text-sm hover:bg-slate-100 transition">+ Create New Custom Template</summary>
                        <div class="p-4">
                    <form method="post" action="it_billing.php" enctype="multipart/form-data" class="space-y-3">
                        <input type="hidden" name="create_invoice_template" value="1">
                        <input type="hidden" name="cfg_bank_accounts_json" class="bank-accounts-json" value="">
                        <input name="template_name" placeholder="Template name" class="w-full px-3 py-2 border border-slate-200 rounded-lg focus:border-blue-400 outline-none transition">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-slate-700">
                            <label class="block md:col-span-2">Company Logo (Optional)<input type="file" name="cfg_company_logo" accept="image/*" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Company Name<input name="cfg_company_name" value="<?php echo htmlspecialchars($new_cfg['company_name']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Company Subtitle<input name="cfg_company_subtitle" value="<?php echo htmlspecialchars($new_cfg['company_subtitle']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Company Phone<input name="cfg_company_phone" value="<?php echo htmlspecialchars($new_cfg['company_phone']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Company GSTIN<input name="cfg_company_gstin" value="<?php echo htmlspecialchars($new_cfg['company_gstin']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Default City<input name="cfg_default_city" value="<?php echo htmlspecialchars($new_cfg['default_city']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Default HSN/SAC<input name="cfg_default_hsn" value="<?php echo htmlspecialchars($new_cfg['default_hsn']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block md:col-span-2">Default Description<input name="cfg_default_description" value="<?php echo htmlspecialchars($new_cfg['default_description']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">Default Payment Mode<input name="cfg_default_payment_mode" value="<?php echo htmlspecialchars($new_cfg['default_payment_mode']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">CGST Rate (%)<input name="cfg_default_cgst_rate" value="<?php echo htmlspecialchars($new_cfg['default_cgst_rate']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block">SGST Rate (%)<input name="cfg_default_sgst_rate" value="<?php echo htmlspecialchars($new_cfg['default_sgst_rate']); ?>" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"></label>
                            <label class="block md:col-span-2">Company Address<textarea name="cfg_company_address" rows="2" class="mt-1 w-full px-3 py-2 border border-slate-200 rounded-lg text-sm"><?php echo htmlspecialchars($new_cfg['company_address']); ?></textarea></label>
                            <div class="md:col-span-2">
                                <div class="text-xs text-slate-700 mb-1 font-medium">Company Bank Details (Multiple Accounts)</div>
                                <div class="bank-accounts-editor space-y-2" data-existing='<?php echo htmlspecialchars(json_encode($new_cfg['bank_accounts'] ?? []), ENT_QUOTES, "UTF-8"); ?>'></div>
                                <button type="button" class="add-bank-account-btn mt-2 px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg hover:bg-slate-100 transition">+ Add Bank Account</button>
                            </div>
                        </div>
                        <button class="px-4 py-2 bg-[#0a192f] hover:bg-[#112240] text-white rounded-lg text-sm font-medium transition">Create Template</button>
                    </form>
                        </div>
                    </details>
                    <div class="space-y-4 max-h-[500px] overflow-auto">
                        <?php foreach ($invoice_templates as $tpl): ?>
                            <?php
                                $cfg = default_invoice_template_config();
                                $raw_cfg = (string)($tpl['template_config'] ?? '');
                                $decoded_cfg = $raw_cfg !== '' ? json_decode($raw_cfg, true) : null;
                                if (is_array($decoded_cfg)) {
                                    foreach ($decoded_cfg as $k => $v) {
                                        if (!array_key_exists($k, $cfg)) continue;
                                        if ($k === 'bank_accounts') continue;
                                        $cfg[$k] = is_scalar($v) ? (string)$v : $cfg[$k];
                                    }
                                    if (isset($decoded_cfg['bank_accounts']) && is_array($decoded_cfg['bank_accounts'])) {
                                        $cfg['bank_accounts'] = $decoded_cfg['bank_accounts'];
                                    }
                                }
                            ?>
                            <form method="post" action="it_billing.php" enctype="multipart/form-data" class="border border-slate-200 rounded-xl p-4 space-y-3 bg-slate-50/50 hover:bg-white transition">
                                <input type="hidden" name="template_id" value="<?php echo (int)$tpl['id']; ?>">
                                <input type="hidden" name="existing_logo_path" value="<?php echo htmlspecialchars($cfg['logo_path'] ?? ''); ?>">
                                <input type="hidden" name="cfg_bank_accounts_json" class="bank-accounts-json" value="">
                                <div class="flex items-center justify-between gap-2">
                                    <input name="template_name" value="<?php echo htmlspecialchars((string)$tpl['template_name']); ?>" class="flex-1 px-2 py-1 border border-slate-300 rounded">
                                    <?php if (!empty($tpl['is_active'])): ?>
                                        <span class="text-xs px-2 py-1 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">Active</span>
                                    <?php else: ?>
                                        <button name="activate_invoice_template" value="1" class="text-xs px-2 py-1 rounded bg-blue-600 text-white">Set Active</button>
                                    <?php endif; ?>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs text-slate-700">
                                    <div class="md:col-span-2">
                                        <label class="block">Company Logo (Optional)</label>
                                        <?php if (!empty($cfg['logo_path'])): ?>
                                            <div class="mt-1 mb-2 flex items-center gap-3 p-2 bg-white border border-slate-200 rounded-lg w-fit">
                                                <img src="<?php echo htmlspecialchars($cfg['logo_path']); ?>" class="h-12 w-auto object-contain">
                                                <span class="text-[10px] text-slate-400">Current Logo</span>
                                            </div>
                                        <?php endif; ?>
                                        <input type="file" name="cfg_company_logo" accept="image/*" class="w-full px-2 py-1 border border-slate-300 rounded text-xs bg-white">
                                    </div>
                                    <label>Company Name<input name="cfg_company_name" value="<?php echo htmlspecialchars($cfg['company_name']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>Company Subtitle<input name="cfg_company_subtitle" value="<?php echo htmlspecialchars($cfg['company_subtitle']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>Company Phone<input name="cfg_company_phone" value="<?php echo htmlspecialchars($cfg['company_phone']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>Company GSTIN<input name="cfg_company_gstin" value="<?php echo htmlspecialchars($cfg['company_gstin']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>Default City<input name="cfg_default_city" value="<?php echo htmlspecialchars($cfg['default_city']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>Default HSN/SAC<input name="cfg_default_hsn" value="<?php echo htmlspecialchars($cfg['default_hsn']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label class="md:col-span-2">Default Description<input name="cfg_default_description" value="<?php echo htmlspecialchars($cfg['default_description']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>Default Payment Mode<input name="cfg_default_payment_mode" value="<?php echo htmlspecialchars($cfg['default_payment_mode']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>CGST Rate (%)<input name="cfg_default_cgst_rate" value="<?php echo htmlspecialchars($cfg['default_cgst_rate']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label>SGST Rate (%)<input name="cfg_default_sgst_rate" value="<?php echo htmlspecialchars($cfg['default_sgst_rate']); ?>" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"></label>
                                    <label class="md:col-span-2">Company Address<textarea name="cfg_company_address" rows="2" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs"><?php echo htmlspecialchars($cfg['company_address']); ?></textarea></label>
                                    <div class="md:col-span-2">
                                        <div class="text-xs text-slate-700 mb-1">Company Bank Details (Multiple Accounts)</div>
                                        <div class="bank-accounts-editor space-y-2" data-existing='<?php echo htmlspecialchars(json_encode($cfg['bank_accounts'] ?? []), ENT_QUOTES, "UTF-8"); ?>'></div>
                                        <button type="button" class="add-bank-account-btn mt-1 px-2 py-1 text-xs bg-slate-100 border border-slate-300 rounded">+ Add Bank Account</button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button name="update_invoice_template" value="1" class="px-2 py-1 bg-blue-600 text-white rounded text-xs">Save</button>
                                    <button name="delete_invoice_template" value="1" class="px-2 py-1 bg-rose-600 text-white rounded text-xs" onclick="return confirm('Delete this template?')">Delete</button>
                                </div>
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php else: ?>
        <!-- Billing Management Tab Content -->
        <?php
        function fmtMoney($v) { return '₹' . number_format((float)$v, 2); }
        ?>
        <div class="space-y-8">
            <div class="flex flex-wrap items-center justify-between gap-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 flex-1">
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                        <p class="text-slate-500 text-xs font-bold uppercase tracking-wider mb-2">Intern Revenue</p>
                        <p class="text-3xl font-black text-[#0a192f]"><?php echo fmtMoney($intern_revenue); ?></p>
                    </div>
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                        <p class="text-slate-500 text-xs font-bold uppercase tracking-wider mb-2">Athlete Revenue</p>
                        <p class="text-3xl font-black text-[#0a192f]"><?php echo fmtMoney($athlete_revenue); ?></p>
                    </div>
                    <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                        <p class="text-slate-500 text-xs font-bold uppercase tracking-wider mb-2">Visitor Revenue</p>
                        <p class="text-3xl font-black text-[#0a192f]"><?php echo fmtMoney($visitor_revenue); ?></p>
                    </div>
                </div>

                <!-- Month Navigator -->
                <div class="flex items-center gap-4 bg-white border border-slate-200 rounded-2xl px-5 py-3 shadow-sm h-fit">
                    <button onclick="changeRevenueMonth(-1)" class="p-1.5 hover:bg-slate-100 rounded-xl transition text-slate-600 hover:text-blue-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>
                    </button>
                    <div class="text-center min-w-[140px]">
                        <span class="block text-[10px] text-slate-400 uppercase font-bold tracking-widest mb-0.5">Revenue Month</span>
                        <span class="text-base font-bold text-[#0a192f]"><?php echo date('F Y', mktime(0, 0, 0, $view_month, 1, $view_year)); ?></span>
                    </div>
                    <button onclick="changeRevenueMonth(1)" class="p-1.5 hover:bg-slate-100 rounded-xl transition text-slate-600 hover:text-blue-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                    </button>
                </div>
            </div>

            <!-- Management Completed Bills Section -->
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-lg font-bold">Manage Completed Bills</h2>
                    <div class="flex gap-4">
                        <input type="text" id="mgtSearchCompleted" placeholder="Search bills..." class="px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm outline-none focus:ring-2 focus:ring-blue-400">
                        <select id="mgtFilterCompleted" class="px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm">
                            <option value="">All Categories</option>
                            <option value="intern">Interns</option>
                            <option value="athlete">Athletes</option>
                            <option value="visitor">Visitors</option>
                            <option value="special_athlete">Special Athletes</option>
                        </select>
                    </div>
                </div>
                <div class="overflow-x-auto overflow-y-auto max-h-[450px] border border-slate-100 rounded-lg custom-scrollbar">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 text-slate-500 font-bold">
                                <th class="py-3 px-4">Person</th>
                                <th class="py-3 px-4">Category</th>
                                <th class="py-3 px-4">Amount</th>
                                <th class="py-3 px-4">Mode</th>
                                <th class="py-3 px-4">Bank</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-right">IT Overrides</th>
                            </tr>
                        </thead>
                        <tbody id="mgtCompletedBody">
                            <?php foreach ($completed_bills as $b):
                                $cat = strtolower(trim($b['category'] ?? ''));
                                $fcat = ($cat === 'special_athlete') ? 'athlete' : $cat;
                                $amt = (float)str_replace(',', '', $b['amount_paid'] ?? '0');
                                $is_mail_sent = (int)($b['is_mail_sent'] ?? 0) === 1;
                                $is_generated = (int)($b['is_invoice_generated'] ?? 0) === 1;
                                $invoice_id = (string)($b['generated_invoice_id'] ?? '');
                            ?>
                            <tr class="mgt-bill-row border-b border-slate-50 hover:bg-slate-50 transition" data-category="<?php echo htmlspecialchars($fcat); ?>">
                                <td class="py-4 px-4 font-bold text-[#0a192f]"><?php echo htmlspecialchars($b['full_name']); ?></td>
                                <td class="py-4 px-4 capitalize"><?php echo htmlspecialchars($cat); ?></td>
                                <td class="py-4 px-4 font-bold text-blue-600"><?php echo fmtMoney($amt); ?></td>
                                <td class="py-4 px-4 text-slate-500"><?php echo htmlspecialchars($b['payment_mode'] ?: '—'); ?></td>
                                <td class="py-4 px-4 text-slate-500"><?php echo htmlspecialchars($b['bank'] ?? '—'); ?></td>
                                <td class="py-4 px-4">
                                    <?php if ($is_mail_sent): ?>
                                        <span class="px-2 py-1 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-bold">MAIL SENT</span>
                                    <?php elseif ($is_generated): ?>
                                        <span class="px-2 py-1 rounded-full bg-blue-100 text-blue-700 text-[10px] font-bold">GENERATED</span>
                                    <?php else: ?>
                                        <span class="px-2 py-1 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold">PENDING INVOICE</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 px-4 text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <?php if ($is_generated): ?>
                                            <a href="invoice_print.php?invoice_id=<?php echo urlencode($invoice_id); ?>" target="_blank" class="px-3 py-1.5 bg-slate-50 text-slate-700 border border-slate-200 rounded-lg text-xs font-bold hover:bg-slate-100 transition">View Invoice</a>
                                            <button type="button" class="it-resend-mail-btn px-3 py-1.5 bg-sky-50 text-sky-700 border border-sky-200 rounded-lg text-xs font-bold hover:bg-sky-100 transition" data-rid="<?php echo $b['id']; ?>" data-invoice-id="<?php echo htmlspecialchars($invoice_id, ENT_QUOTES); ?>">Resend Mail</button>
                                        <?php else: ?>
                                            <a href="billing.php" class="px-3 py-1.5 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg text-xs font-bold hover:bg-amber-100 transition">Create Invoice →</a>
                                        <?php endif; ?>
                                        <form method="post" action="it_billing.php?tab=management" class="inline" onsubmit="return confirm('WARNING: This will clear the payment status and move the record back to Pending. Continue?')">
                                            <input type="hidden" name="delete_completed_record" value="1">
                                            <input type="hidden" name="registration_id" value="<?php echo $b['id']; ?>">
                                            <button type="submit" class="px-3 py-1.5 bg-rose-50 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold hover:bg-rose-100 transition">Rollback</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Management Pending Bills Section -->
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                <h2 class="text-lg font-bold mb-4">Pending Bills Tracker</h2>
                <div class="overflow-x-auto overflow-y-auto max-h-[400px] border border-slate-100 rounded-lg custom-scrollbar">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-100 text-slate-500 font-bold">
                                <th class="py-3 px-4">Person</th>
                                <th class="py-3 px-4">Category</th>
                                <th class="py-3 px-4">Registered Date</th>
                                <th class="py-3 px-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_bills as $pb): ?>
                            <tr class="border-b border-slate-50">
                                <td class="py-3 px-4 font-medium"><?php echo htmlspecialchars($pb['full_name']); ?></td>
                                <td class="py-3 px-4 capitalize"><?php echo htmlspecialchars($pb['category']); ?></td>
                                <td class="py-3 px-4 text-slate-500"><?php echo date('M j, Y', strtotime($pb['reg_date'])); ?></td>
                                <td class="py-3 px-4 text-right">
                                    <a href="billing.php?pay=<?php echo $pb['id']; ?>" class="text-blue-600 hover:underline font-medium">Go to Pay Page →</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
        </div><!-- end max-w-7xl -->
    </main>
    <script>
    (function(){
        function makeRow(acc) {
            var wrap = document.createElement('div');
            wrap.className = 'grid grid-cols-1 md:grid-cols-4 gap-2 items-end';
            wrap.innerHTML =
                '<label class="text-xs text-slate-700">A/c Holder Name<input type="text" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs bank-holder"></label>' +
                '<label class="text-xs text-slate-700">Bank Name<input type="text" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs bank-name"></label>' +
                '<label class="text-xs text-slate-700">A/c No.<input type="text" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs bank-account-no"></label>' +
                '<div><label class="text-xs text-slate-700">Branch & IFSC<input type="text" class="mt-1 w-full px-2 py-1 border border-slate-300 rounded text-xs bank-branch-ifsc"></label><button type="button" class="remove-bank-account-btn mt-1 px-2 py-1 text-xs bg-rose-50 border border-rose-200 text-rose-700 rounded">Remove</button></div>';
            wrap.querySelector('.bank-holder').value = (acc && acc.holder) ? acc.holder : '';
            wrap.querySelector('.bank-name').value = (acc && acc.bank) ? acc.bank : '';
            wrap.querySelector('.bank-account-no').value = (acc && acc.account_no) ? acc.account_no : '';
            wrap.querySelector('.bank-branch-ifsc').value = (acc && acc.branch_ifsc) ? acc.branch_ifsc : '';
            wrap.querySelector('.remove-bank-account-btn').addEventListener('click', function(){
                wrap.remove();
            });
            return wrap;
        }

        document.querySelectorAll('form').forEach(function(form){
            var editor = form.querySelector('.bank-accounts-editor');
            var addBtn = form.querySelector('.add-bank-account-btn');
            var hidden = form.querySelector('.bank-accounts-json');
            if (!editor || !addBtn || !hidden) return;

            var existingRaw = editor.getAttribute('data-existing') || '[]';
            var existing = [];
            try { existing = JSON.parse(existingRaw); } catch (e) { existing = []; }
            if (!Array.isArray(existing) || existing.length === 0) {
                existing = [{holder:'', bank:'', account_no:'', branch_ifsc:''}];
            }
            existing.forEach(function(acc){ editor.appendChild(makeRow(acc)); });

            addBtn.addEventListener('click', function(){
                editor.appendChild(makeRow({holder:'', bank:'', account_no:'', branch_ifsc:''}));
            });

            form.addEventListener('submit', function(){
                var rows = [];
                editor.querySelectorAll(':scope > div').forEach(function(row){
                    var holder = (row.querySelector('.bank-holder') || {}).value || '';
                    var bank = (row.querySelector('.bank-name') || {}).value || '';
                    var account_no = (row.querySelector('.bank-account-no') || {}).value || '';
                    var branch_ifsc = (row.querySelector('.bank-branch-ifsc') || {}).value || '';
                    if (holder.trim() || bank.trim() || account_no.trim() || branch_ifsc.trim()) {
                        rows.push({ holder: holder.trim(), bank: bank.trim(), account_no: account_no.trim(), branch_ifsc: branch_ifsc.trim() });
                    }
                });
                hidden.value = JSON.stringify(rows);
            });
        });

        // Search and Filter for IT Management Tab
        var qCompleted = document.getElementById('mgtSearchCompleted');
        var fCompleted = document.getElementById('mgtFilterCompleted');
        var rowCompleted = document.querySelectorAll('.mgt-bill-row');

        function updateMgtView() {
            var q = (qCompleted ? qCompleted.value : '').toLowerCase().trim();
            var f = (fCompleted ? fCompleted.value : '').toLowerCase().trim();
            rowCompleted.forEach(function(row){
                var tx = row.textContent.toLowerCase();
                var rc = (row.getAttribute('data-category') || '').toLowerCase();
                var matchesQ = (q === '' || tx.indexOf(q) !== -1);
                var matchesF = (f === '' || rc === f);
                row.style.display = (matchesQ && matchesF) ? '' : 'none';
            });
        }

        if (qCompleted) qCompleted.addEventListener('input', updateMgtView);
        if (fCompleted) fCompleted.addEventListener('change', updateMgtView);

        // IT Resend Mail Action
        document.querySelectorAll('.it-resend-mail-btn').forEach(function(btn){
            btn.addEventListener('click', function(){
                var rid = this.getAttribute('data-rid');
                var invId = this.getAttribute('data-invoice-id') || '';
                if (!rid && !invId) return;
                var b = this;
                b.disabled = true;
                b.textContent = 'Resending...';
                var fd = new FormData();
                if (rid) fd.set('registration_id', rid);
                if (invId) fd.set('invoice_id', invId);
                fd.set('force', '1');
                fetch('api_send_invoice_mail.php', { method:'POST', credentials:'same-origin', body: fd })
                    .then(function(r){ return r.json(); })
                    .then(function(data){
                        if (!data.ok) throw new Error(data.message || 'Error');
                        alert('Invoice resent successfully!');
                        window.location.reload();
                    })
                    .catch(function(e){
                        alert('Failed: ' + e.message);
                        b.disabled = false;
                        b.textContent = 'Resend Invoice';
                    });
            });
        });

        window.changeRevenueMonth = function(offset) {
            var m = <?php echo $view_month; ?>;
            var y = <?php echo $view_year; ?>;
            var date = new Date(y, m - 1 + offset, 1);
            var url = new URL(window.location.href);
            url.searchParams.set('m', date.getMonth() + 1);
            url.searchParams.set('y', date.getFullYear());
            window.location.href = url.toString();
        };
    })();
    </script>
</body>
</html>

