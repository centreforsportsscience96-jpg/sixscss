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

try {
    $athlete_id = (int)($_POST['athlete_id'] ?? 0);
    $billing_category = trim((string)($_POST['billing_category'] ?? ''));
    $extra_treatment = !empty($_POST['extra_treatment']) && $_POST['extra_treatment'] !== '0';
    
    // New VIP override fields
    $vip_billing_mode = trim((string)($_POST['vip_billing_mode'] ?? 'regular'));
    $vip_custom_amount = (float)($_POST['vip_custom_amount'] ?? 0);

    // DYES override: 'dyes_pays' (default — free/quota logic billed to DYES) or 'athlete_pays'
    // (base session billed directly to the athlete at the normal treatment price instead).
    $dyes_billing_mode = trim((string)($_POST['dyes_billing_mode'] ?? 'dyes_pays'));
    if (!in_array($dyes_billing_mode, ['dyes_pays', 'athlete_pays'], true)) {
        $dyes_billing_mode = 'dyes_pays';
    }
    
    // New Manual Amount fields
    $enter_amount_manually = !empty($_POST['enter_amount_manually']) && $_POST['enter_amount_manually'] !== '0';
    $manual_amount = (float)($_POST['manual_amount'] ?? 0);
    
    // New Discount and Round Off fields
    $discount_amount = (float)($_POST['discount_amount'] ?? 0);
    $round_off = !empty($_POST['round_off']);
    
    $payment_applicable = !isset($_POST['payment_applicable']) || $_POST['payment_applicable'] !== '0';
    if ($vip_billing_mode === 'vip_not_pays') $payment_applicable = false;

    $payment_date = trim((string)($_POST['payment_date'] ?? ''));
    $module_payment_mode = trim((string)($_POST['payment_mode'] ?? ''));
    $utr_last4 = trim((string)($_POST['utr_last4'] ?? ''));
    $opted_for_installment = !empty($_POST['opted_for_installment']) && $_POST['opted_for_installment'] !== '0';
    $number_of_installments = (int)($_POST['number_of_installments'] ?? 1);
    if ($number_of_installments <= 0) $number_of_installments = 1;

    // GST inclusion is now controlled by an explicit checkbox
    $include_gst = !empty($_POST['include_gst']) && $_POST['include_gst'] !== '0';

    $treatment_ids = parse_ids($_POST['treatment_ids'] ?? []);
    $extra_treatment_ids = parse_extra_selections($_POST['extra_treatment_ids'] ?? []);

    $conn = billing_db_connect();
    ensure_user_packages_installment_columns($conn);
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
    $user_package_id = (int)($_POST['user_package_id'] ?? 0);
    $package_details = get_counselling_selected_package($conn, $athlete_id, $user_package_id);
    if ($user_package_id <= 0 && !empty($package_details['user_package_id'])) {
        $user_package_id = (int)$package_details['user_package_id'];
    }
    if ($user_package_id <= 0) {
        $stFindUp = $conn->prepare("SELECT id FROM user_packages WHERE registration_id = ? ORDER BY id DESC LIMIT 1");
        if ($stFindUp) {
            $stFindUp->bind_param("i", $athlete_id);
            $stFindUp->execute();
            $resFindUp = $stFindUp->get_result();
            if ($resFindUp && ($rUp = $resFindUp->fetch_assoc())) {
                $user_package_id = (int)$rUp['id'];
            }
            $stFindUp->close();
        }
    }
    $computed = billing_compute_payment($conn, [
        'athlete_id' => $athlete_id,
        'billing_category' => $billing_category,
        'vip_billing_mode' => $vip_billing_mode,
        'vip_custom_amount' => $vip_custom_amount,
        'dyes_billing_mode' => $dyes_billing_mode,
        'enter_amount_manually' => $enter_amount_manually,
        'manual_amount' => $manual_amount,
        'extra_treatment' => $extra_treatment,
        'payment_applicable' => $payment_applicable,
        'opted_for_installment' => $opted_for_installment,
        'number_of_installments' => $number_of_installments,
        'treatment_ids' => $treatment_ids,
        'extra_treatment_ids' => $extra_treatment_ids,
        'package_details' => $package_details,
        'selected_treatment_names' => trim((string)($_POST['selected_treatment_names'] ?? '')),
        'include_gst' => $include_gst,
        'discount_amount' => $discount_amount,
        'round_off' => $round_off,
    ]);

    $athlete_total = (float)billing_athlete_total_from_payloads($computed['invoice_payloads']);
    $athlete_gst = 0.0;
    foreach ($computed['invoice_payloads'] as $p) {
        $bt = $p['billed_to'] ?? '';
        if (strcasecmp($bt, 'Athlete') === 0 || strcasecmp($bt, 'Visitor') === 0 || strcasecmp($bt, 'Special Athlete') === 0) {
            $athlete_gst += (float)($p['cgst_amount'] ?? 0) + (float)($p['sgst_amount'] ?? 0);
        }
    }

    // Resolve what was actually selected in the Billing Module
    $service_descriptions = [];
    $athlete_lines = [];
    foreach ($computed['invoice_payloads'] as $p) {
        $bt = trim((string)($p['billed_to'] ?? ''));
        if (in_array(strtolower($bt), ['athlete', 'visitor', 'special athlete'], true)) {
            foreach ($p['lines'] ?? [] as $ln) {
                $desc = trim((string)($ln['description'] ?? ''));
                if ($desc !== '' && $desc !== 'Discount Applied' && stripos($desc, 'Manual Adjustment') === false) {
                    $service_descriptions[] = $desc;
                    $athlete_lines[] = $ln;
                }
            }
        }
    }
    $selected_services_text = implode(' / ', array_unique($service_descriptions));
    if ($selected_services_text === '' && !empty($_POST['selected_treatment_names'])) {
        $selected_services_text = trim((string)$_POST['selected_treatment_names']);
    }
    if ($selected_services_text === '' && !empty($package_details['label'])) {
        $selected_services_text = trim((string)$package_details['label']);
    }
    if ($selected_services_text === '') {
        $stAth = $conn->prepare("SELECT visit_purpose, package_selected, category FROM registrations WHERE id = ? LIMIT 1");
        if ($stAth) {
            $stAth->bind_param("i", $athlete_id);
            $stAth->execute();
            $arow = $stAth->get_result()->fetch_assoc();
            $stAth->close();
            if (!empty($arow['package_selected'])) {
                $selected_services_text = ucwords(str_replace('_', ' ', $arow['package_selected']));
            } elseif (!empty($arow['visit_purpose'])) {
                $selected_services_text = $arow['visit_purpose'];
            } elseif (strtolower($arow['category'] ?? '') === 'intern') {
                $selected_services_text = 'Internship Program';
            }
        }
    }
    if ($selected_services_text === '') {
        $selected_services_text = 'Sports Science Session';
    }

    $resolved_category = strtoupper(trim((string)($computed['preview']['billing_category'] ?? $billing_category)));
    $amount_paid_str = number_format($athlete_total, 2, '.', '');
    $gst_paid_str = number_format($athlete_gst, 2, '.', '');

    $bank_name = trim((string)($_POST['bank'] ?? ''));

    $installment_num = null;
    $target_total_inst = max(1, $number_of_installments);
    if ($opted_for_installment) {
        $curr_comp_inst = 0;
        if ($user_package_id > 0) {
            $stCur = $conn->prepare("SELECT completed_installments FROM user_packages WHERE id = ? LIMIT 1");
            if ($stCur) {
                $stCur->bind_param("i", $user_package_id);
                $stCur->execute();
                $rCur = $stCur->get_result()->fetch_assoc();
                if ($rCur) {
                    $curr_comp_inst = (int)($rCur['completed_installments'] ?? 0);
                }
                $stCur->close();
            }
        }
        $installment_num = min($target_total_inst, $curr_comp_inst + 1);

        if ($user_package_id > 0) {
            $stUpPkg = $conn->prepare("UPDATE user_packages SET is_installment = 1, total_installments = ?, completed_installments = ? WHERE id = ?");
            if ($stUpPkg) {
                $stUpPkg->bind_param("iii", $target_total_inst, $installment_num, $user_package_id);
                $stUpPkg->execute();
                $stUpPkg->close();
            }
        }

        $payment_mode_label = 'Installment (' . $installment_num . '/' . $target_total_inst . ')';
        $mode_norm = strtolower($module_payment_mode);
        if ($mode_norm === 'online' && preg_match('/^\d{4}$/', $utr_last4)) {
            $payment_mode_label .= ' - Online (UTR ' . $utr_last4 . ')';
        } elseif ($module_payment_mode !== '' && $mode_norm !== 'paid') {
            $payment_mode_label .= ' - ' . $module_payment_mode;
        }
        if (strpos($selected_services_text, 'Installment') === false) {
            $selected_services_text .= ' (Installment ' . $installment_num . '/' . $target_total_inst . ')';
        }
    } elseif ($resolved_category === 'VIP' && !$payment_applicable) {
        $payment_mode_label = 'VIP - Payment Not Applicable';
    } else {
        $mode_norm = strtolower($module_payment_mode);
        if ($mode_norm === 'online' && preg_match('/^\d{4}$/', $utr_last4)) {
            $payment_mode_label = 'Online (UTR ' . $utr_last4 . ')';
        } elseif ($module_payment_mode !== '') {
            $payment_mode_label = $module_payment_mode;
        } else {
            $payment_mode_label = 'Paid';
        }
        // If package was paid in full without installments
        if ($user_package_id > 0 && !empty($package_details['amount'])) {
            $conn->query("UPDATE user_packages SET completed_installments = total_installments WHERE id = " . (int)$user_package_id);
        }
    }

    $remarks = trim((string)($_POST['remarks'] ?? ''));

    foreach (['amount_paid', 'payment_mode', 'billing_category', 'gst_amount', 'bank', 'remarks', 'billing_description'] as $col) {
        $cr = $conn->query("SHOW COLUMNS FROM registrations LIKE '" . $conn->real_escape_string($col) . "'");
        if (!$cr || $cr->num_rows === 0) {
            if ($col === 'amount_paid') {
                $conn->query("ALTER TABLE registrations ADD COLUMN amount_paid VARCHAR(50) NULL DEFAULT NULL");
            }
            if ($col === 'payment_mode') {
                $conn->query("ALTER TABLE registrations ADD COLUMN payment_mode VARCHAR(50) NULL DEFAULT NULL");
            }
            if ($col === 'billing_category') {
                $conn->query("ALTER TABLE registrations ADD COLUMN billing_category ENUM('DYES','GETHNA','VIP','Regular','Athlete','Visitor','Special Athlete') NULL DEFAULT NULL");
            }
            if ($col === 'gst_amount') {
                $conn->query("ALTER TABLE registrations ADD COLUMN gst_amount DECIMAL(10,2) DEFAULT 0.00");
            }
            if ($col === 'bank') {
                $conn->query("ALTER TABLE registrations ADD COLUMN bank VARCHAR(100) NULL DEFAULT NULL AFTER payment_mode");
            }
            if ($col === 'remarks') {
                $conn->query("ALTER TABLE registrations ADD COLUMN remarks TEXT NULL DEFAULT NULL");
            }
            if ($col === 'billing_description') {
                $conn->query("ALTER TABLE registrations ADD COLUMN billing_description VARCHAR(255) NULL DEFAULT NULL AFTER billing_category");
            }
        }
    }

    $chkPh = $conn->query("SHOW COLUMNS FROM payment_history LIKE 'description'");
    if (!$chkPh || $chkPh->num_rows === 0) {
        $conn->query("ALTER TABLE payment_history ADD COLUMN description VARCHAR(255) NULL DEFAULT NULL AFTER payment_mode");
    }

    $billing_category_save = in_array($resolved_category, ['DYES', 'GETHNA', 'VIP', 'Regular', 'Athlete', 'Visitor', 'Special Athlete'], true) ? $resolved_category : 'Regular';
    $stUp = $conn->prepare("UPDATE registrations SET amount_paid = ?, payment_mode = ?, billing_category = ?, gst_amount = ?, bank = ?, remarks = ?, billing_description = ? WHERE id = ?");
    if (!$stUp) {
        throw new Exception('Could not update payment status.');
    }
    $stUp->bind_param("sssdsssi", $amount_paid_str, $payment_mode_label, $billing_category_save, $gst_paid_str, $bank_name, $remarks, $selected_services_text, $athlete_id);
    if (!$stUp->execute()) {
        $stUp->close();
        throw new Exception('Failed to mark payment complete.');
    }
    $stUp->close();

    $payment_id = 0;
    $payment_date_db = null;
    if ($payment_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date)) {
        $payment_date_db = $payment_date . ' ' . date('H:i:s');
    }

    $up_id_param = ($user_package_id > 0) ? $user_package_id : null;
    $inst_num_param = $installment_num;

    if ($payment_date_db !== null) {
        $stHist = $conn->prepare("INSERT INTO payment_history (registration_id, user_package_id, installment_number, amount_paid, payment_mode, description, utr_no, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if ($stHist) {
            $stHist->bind_param("iiisssss", $athlete_id, $up_id_param, $inst_num_param, $amount_paid_str, $payment_mode_label, $selected_services_text, $utr_last4, $payment_date_db);
            $stHist->execute();
            $payment_id = (int)$conn->insert_id;
            $stHist->close();
        }
    } else {
        $stHist = $conn->prepare("INSERT INTO payment_history (registration_id, user_package_id, installment_number, amount_paid, payment_mode, description, utr_no, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
        if ($stHist) {
            $stHist->bind_param("iiissss", $athlete_id, $up_id_param, $inst_num_param, $amount_paid_str, $payment_mode_label, $selected_services_text, $utr_last4);
            $stHist->execute();
            $payment_id = (int)$conn->insert_id;
            $stHist->close();
        }
    }

    registration_auto_allocate_to_referred_department_after_payment($conn, $athlete_id);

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
        'description' => $selected_services_text,
        'lines' => $athlete_lines,
        'gst_exempt' => empty($computed['preview']['include_gst']),
        'remarks' => $remarks,
        'payment_date' => $payment_date_db ?: date('Y-m-d H:i:s'),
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
