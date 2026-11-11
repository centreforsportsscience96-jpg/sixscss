<?php
require_once __DIR__ . '/config/db.php';
/**
 * Billing & Invoice core module.
 * Shared by Front Desk (admin_billing.php) and IT control (it_billing.php).
 */

function billing_db_connect()
{
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($conn->connect_error) {
        throw new Exception("Database connection failed.");
    }
    return $conn;
}

function default_invoice_template_html()
{
    return <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tax Invoice - Centre for Sports Science</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f3f4f6; color: #000; }
        .invoice-box { border: 1px solid #000; }
        .border-all { border: 1px solid #000; }
        .border-b-only { border-bottom: 1px solid #000; }
        .border-r-only { border-right: 1px solid #000; }
        @media print { body { background-color: white; padding: 0; } .invoice-container { box-shadow: none; margin: 0; width: 100%; max-width: 100%; } }
    </style>
</head>
<body class="p-4 md:p-8">
    <div class="max-w-4xl mx-auto bg-white shadow-2xl invoice-container invoice-box text-sm">
        <div class="text-center font-bold border-b-only py-1 uppercase tracking-widest text-base">Tax Invoice</div>
        <div class="grid grid-cols-2 border-b-only">
            <div class="p-4 border-r-only">
                <div class="font-bold text-base">CENTRE FOR SPORTS SCIENCE</div>
                <div>Sports Business Solutions Pvt. Ltd.</div>
                <div class="text-xs leading-tight mb-1">Sri Kanteerava Outdoor Stadium, Bangalore<br>Phone: +91 97311 28396</div>
                <div class="text-[10px] font-bold border-t border-gray-200 pt-1">GSTIN: 29AAAAA0000A1Z5</div>
            </div>
            <div class="grid grid-cols-2">
                <div class="p-2 border-r-only border-b-only"><span class="block text-[10px] font-bold">Invoice No.</span><div class="font-bold">{{INVOICE_NO}}</div></div>
                <div class="p-2 border-b-only"><span class="block text-[10px] font-bold">Dated</span><div class="font-bold">{{INVOICE_DATE}}</div></div>
                <div class="p-2 border-r-only"><span class="block text-[10px] font-bold">Mode/Terms of Payment</span><div>{{PAYMENT_MODE}}</div></div>
                <div class="p-2"><span class="block text-[10px] font-bold">Reference No.</span><div>{{REFERENCE_NO}}</div></div>
            </div>
        </div>
        <div class="p-2 border-b-only">
            <span class="block text-[10px] font-bold">Billed to</span>
            <div class="font-bold">{{BILLED_NAME}}</div>
            <div class="text-xs">{{BILLED_ADDRESS}}</div>
        </div>
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b-only text-[11px] font-bold">
                    <th class="border-r-only p-2 w-12 text-center">SI No.</th>
                    <th class="border-r-only p-2">Description of Services</th>
                    <th class="border-r-only p-2 w-20 text-center">HSN/SAC</th>
                    <th class="border-r-only p-2 w-16 text-center">Quantity</th>
                    <th class="border-r-only p-2 w-24 text-right">Rate</th>
                    <th class="border-r-only p-2 w-16 text-center">per</th>
                    <th class="p-2 w-28 text-right">Amount</th>
                </tr>
            </thead>
            <tbody id="invoice-items">
                {{ITEM_ROWS}}
                <tr class="text-xs border-t border-dotted">
                    <td class="border-r-only"></td>
                    <td class="border-r-only p-2 text-right pr-4" colspan="4">CGST @ 5%</td>
                    <td class="border-r-only p-2 text-center">5%</td>
                    <td class="p-2 text-right font-semibold">{{CGST}}</td>
                </tr>
                <tr class="text-xs">
                    <td class="border-r-only"></td>
                    <td class="border-r-only p-2 text-right pr-4" colspan="4">SGST @ 5%</td>
                    <td class="border-r-only p-2 text-center">5%</td>
                    <td class="p-2 text-right font-semibold">{{SGST}}</td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="border-all font-bold">
                    <td colspan="6" class="text-right p-2 border-r-only">Total</td>
                    <td class="p-2 text-right text-base">{{GRAND_TOTAL}}</td>
                </tr>
            </tfoot>
        </table>
        <div class="p-2 border-b-only"><span class="block text-[10px] font-bold">Amount Chargeable (in words):</span><span class="font-bold uppercase">{{AMOUNT_WORDS}}</span></div>
        <div class="p-2 border-b-only"><span class="block text-[10px] font-bold">Tax Amount (in words):</span><span class="font-bold uppercase">{{TAX_WORDS}}</span></div>
        <div class="grid grid-cols-2">
            <div class="p-2 border-r-only border-b-only"><span class="block text-[10px] font-bold underline mb-1">Declaration</span><p class="text-[10px] leading-tight text-gray-700">We declare that this invoice shows the actual price of the services described and that all particulars are true and correct.</p></div>
            <div class="p-2 border-b-only"><span class="block text-[10px] font-bold underline mb-1">Company's Bank Details</span><div class="text-[10px]"><p>A/c Holder's Name: <span class="font-semibold">Six Sports & Business Solutions INC</span></p><p>Bank Name: <span class="font-semibold">Canara Bank</span></p><p>A/c No.: <span class="font-semibold">0284201007444</span></p><p>Branch & IFS Code: <span class="font-semibold">CNRB0000444</span></p></div></div>
        </div>
        <div class="grid grid-cols-2 h-24">
            <div class="border-r-only"></div>
            <div class="p-2 flex flex-col justify-between items-end"><p class="text-[10px] font-bold uppercase">for CENTRE FOR SPORTS AND SCIENCE</p><div class="text-center"><div class="w-32 border-b border-gray-400 mb-1"></div><p class="text-[10px] font-bold">Authorised Signatory</p></div></div>
        </div>
    </div>
</body>
</html>
HTML;
}

function ensure_billing_schema(mysqli $conn)
{
    $col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_category'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN billing_category ENUM('DYES','GETHNA','VIP','Regular','Athlete','Visitor','Special Athlete') NULL DEFAULT NULL");
    } else {
        $conn->query("ALTER TABLE registrations MODIFY COLUMN billing_category ENUM('DYES','GETHNA','VIP','Regular','Athlete','Visitor','Special Athlete') NULL DEFAULT NULL");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS billing_controls (
        control_key VARCHAR(64) PRIMARY KEY,
        control_value VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $conn->query("INSERT INTO billing_controls (control_key, control_value) VALUES ('dyes_session_count', '0')
                  ON DUPLICATE KEY UPDATE control_key = control_key");

    $conn->query("CREATE TABLE IF NOT EXISTS billing_banks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        bank_name VARCHAR(100) NOT NULL UNIQUE,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $bcol = $conn->query("SHOW COLUMNS FROM registrations LIKE 'bank'");
    if (!$bcol || $bcol->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN bank VARCHAR(100) NULL DEFAULT NULL AFTER payment_mode");
    }

    $rcol = $conn->query("SHOW COLUMNS FROM registrations LIKE 'remarks'");
    if (!$rcol || $rcol->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN remarks TEXT NULL");
    }

    $idb_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'is_direct_bill'");
    if (!$idb_col || $idb_col->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN is_direct_bill TINYINT(1) NOT NULL DEFAULT 0");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS billing_category_mappings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        billing_category VARCHAR(32) NOT NULL,
        treatment_id INT NOT NULL,
        override_amount DECIMAL(10,2) NULL DEFAULT NULL,
        is_suggested TINYINT(1) NOT NULL DEFAULT 1,
        UNIQUE KEY idx_cat_treatment (billing_category, treatment_id)
    )");

    // Ensure override_amount exists if table was created before
    $res = $conn->query("SHOW COLUMNS FROM billing_category_mappings LIKE 'override_amount'");
    if ($res && $res->num_rows === 0) {
        $conn->query("ALTER TABLE billing_category_mappings ADD COLUMN override_amount DECIMAL(10,2) NULL DEFAULT NULL AFTER treatment_id");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS treatment_prices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        treatment_code VARCHAR(64) NOT NULL UNIQUE,
        treatment_name VARCHAR(150) NOT NULL,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        has_full_body_option TINYINT(1) NOT NULL DEFAULT 0,
        full_body_amount DECIMAL(10,2) NULL DEFAULT NULL,
        has_per_region_option TINYINT(1) NOT NULL DEFAULT 0,
        per_region_amount DECIMAL(10,2) NULL DEFAULT NULL,
        is_extra_treatment TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    // Backward-compatible schema upgrades for existing installations.
    $tcol = $conn->query("SHOW COLUMNS FROM treatment_prices LIKE 'has_full_body_option'");
    if (!$tcol || $tcol->num_rows === 0) {
        $conn->query("ALTER TABLE treatment_prices ADD COLUMN has_full_body_option TINYINT(1) NOT NULL DEFAULT 0 AFTER amount");
    }
    $tcol = $conn->query("SHOW COLUMNS FROM treatment_prices LIKE 'full_body_amount'");
    if (!$tcol || $tcol->num_rows === 0) {
        $conn->query("ALTER TABLE treatment_prices ADD COLUMN full_body_amount DECIMAL(10,2) NULL DEFAULT NULL AFTER has_full_body_option");
    }
    $tcol = $conn->query("SHOW COLUMNS FROM treatment_prices LIKE 'has_per_region_option'");
    if (!$tcol || $tcol->num_rows === 0) {
        $conn->query("ALTER TABLE treatment_prices ADD COLUMN has_per_region_option TINYINT(1) NOT NULL DEFAULT 0 AFTER full_body_amount");
    }
    $tcol = $conn->query("SHOW COLUMNS FROM treatment_prices LIKE 'per_region_amount'");
    if (!$tcol || $tcol->num_rows === 0) {
        $conn->query("ALTER TABLE treatment_prices ADD COLUMN per_region_amount DECIMAL(10,2) NULL DEFAULT NULL AFTER has_per_region_option");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS invoices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_id VARCHAR(40) NOT NULL UNIQUE,
        athlete_id INT NOT NULL,
        billed_to VARCHAR(50) NOT NULL,
        total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        gst_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00,
        cgst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        sgst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        installment_plan TINYINT(1) NOT NULL DEFAULT 0,
        number_of_installments INT NOT NULL DEFAULT 1,
        status VARCHAR(32) NOT NULL DEFAULT 'Generated',
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_athlete_id (athlete_id),
        INDEX idx_created_at (created_at)
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS invoice_lines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        invoice_pk INT NOT NULL,
        description VARCHAR(255) NOT NULL,
        qty INT NOT NULL DEFAULT 1,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_invoice_pk (invoice_pk),
        CONSTRAINT fk_invoice_lines_invoice FOREIGN KEY (invoice_pk) REFERENCES invoices(id) ON DELETE CASCADE
    )");

    // Migration for existing table
    $qcol = $conn->query("SHOW COLUMNS FROM invoice_lines LIKE 'qty'");
    if (!$qcol || $qcol->num_rows === 0) {
        $conn->query("ALTER TABLE invoice_lines ADD COLUMN qty INT NOT NULL DEFAULT 1 AFTER description");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS invoice_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        template_name VARCHAR(120) NOT NULL,
        template_html MEDIUMTEXT NOT NULL,
        template_config MEDIUMTEXT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $tpl_cfg_col = $conn->query("SHOW COLUMNS FROM invoice_templates LIKE 'template_config'");
    if (!$tpl_cfg_col || $tpl_cfg_col->num_rows === 0) {
        $conn->query("ALTER TABLE invoice_templates ADD COLUMN template_config MEDIUMTEXT NULL AFTER template_html");
    }
    $gst_col = $conn->query("SHOW COLUMNS FROM registrations LIKE 'gst_amount'");
    if (!$gst_col || $gst_col->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN gst_amount DECIMAL(10,2) DEFAULT 0.00");
    }
    $inv_gst_col = $conn->query("SHOW COLUMNS FROM invoices LIKE 'gst_rate'");
    if (!$inv_gst_col || $inv_gst_col->num_rows === 0) {
        $conn->query("ALTER TABLE invoices ADD COLUMN gst_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00 AFTER total_amount");
        $conn->query("ALTER TABLE invoices ADD COLUMN cgst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER gst_rate");
        $conn->query("ALTER TABLE invoices ADD COLUMN sgst_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER cgst_amount");
    }
    $conn->query("CREATE TABLE IF NOT EXISTS completed_bill_invoice_status (
        registration_id INT PRIMARY KEY,
        invoice_id VARCHAR(40) NOT NULL,
        is_invoice_generated TINYINT(1) NOT NULL DEFAULT 1,
        is_mail_sent TINYINT(1) NOT NULL DEFAULT 0,
        mailed_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_invoice_id (invoice_id)
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS payment_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        amount_paid DECIMAL(10,2) NOT NULL,
        payment_mode VARCHAR(50) NOT NULL,
        description VARCHAR(255) NULL DEFAULT NULL,
        utr_no VARCHAR(100) NULL,
        payment_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        invoice_id VARCHAR(40) NULL,
        is_invoice_generated TINYINT(1) NOT NULL DEFAULT 0,
        is_mail_sent TINYINT(1) NOT NULL DEFAULT 0,
        mailed_at DATETIME NULL,
        INDEX idx_registration (registration_id),
        INDEX idx_invoice_id (invoice_id)
    )");

    $ph_col = $conn->query("SHOW COLUMNS FROM payment_history LIKE 'description'");
    if (!$ph_col || $ph_col->num_rows === 0) {
        $conn->query("ALTER TABLE payment_history ADD COLUMN description VARCHAR(255) NULL DEFAULT NULL AFTER payment_mode");
    }

    $rg_bdesc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'billing_description'");
    if (!$rg_bdesc || $rg_bdesc->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN billing_description VARCHAR(255) NULL DEFAULT NULL AFTER billing_category");
    }

    // Run migration if any legacy registrations with amount_paid exist and are not in payment_history
    $migration_q = "
        INSERT INTO payment_history (registration_id, amount_paid, payment_mode, utr_no, payment_date, invoice_id, is_invoice_generated, is_mail_sent, mailed_at)
        SELECT r.id, COALESCE(CAST(NULLIF(NULLIF(TRIM(COALESCE(r.amount_paid,'')),''),'N/A') AS DECIMAL(10,2)), 0.00), COALESCE(r.payment_mode, 'Cash'), COALESCE(r.utr_no, ''), r.reg_date,
               c.invoice_id, COALESCE(c.is_invoice_generated, 0), COALESCE(c.is_mail_sent, 0), c.mailed_at
        FROM registrations r
        LEFT JOIN completed_bill_invoice_status c ON c.registration_id = r.id
        LEFT JOIN payment_history p ON p.registration_id = r.id
        WHERE TRIM(COALESCE(r.amount_paid,'')) != '' AND TRIM(COALESCE(r.amount_paid,'')) != 'N/A' AND p.id IS NULL
    ";
    $conn->query($migration_q);
    $tpl_count = $conn->query("SELECT COUNT(*) AS c FROM invoice_templates");
    $tpl_needs_seed = true;
    if ($tpl_count && ($tpl_row = $tpl_count->fetch_assoc())) {
        $tpl_needs_seed = ((int) ($tpl_row['c'] ?? 0) === 0);
    }
    $default_html = default_invoice_template_html();
    if ($tpl_needs_seed) {
        $st_tpl = $conn->prepare("INSERT INTO invoice_templates (template_name, template_html, is_active) VALUES ('Default Tax Invoice', ?, 1)");
        if ($st_tpl) {
            $st_tpl->bind_param("s", $default_html);
            $st_tpl->execute();
            $st_tpl->close();
        }
    } else {
        // Migrate older basic default template to the requested rich layout.
        $legacy = $conn->query("SELECT id, template_html FROM invoice_templates WHERE template_name='Default Tax Invoice' ORDER BY id DESC LIMIT 1");
        if ($legacy && ($legacy_row = $legacy->fetch_assoc())) {
            $legacy_html = (string) ($legacy_row['template_html'] ?? '');
            $looks_legacy = (strpos($legacy_html, "class='box'") !== false) || (strpos($legacy_html, 'Sports science services') !== false && strpos($legacy_html, '{{CGST}}') === false);
            if ($looks_legacy) {
                $tid = (int) $legacy_row['id'];
                $up = $conn->prepare("UPDATE invoice_templates SET template_html = ? WHERE id = ?");
                if ($up) {
                    $up->bind_param("si", $default_html, $tid);
                    $up->execute();
                    $up->close();
                }
            }
        }
    }

    // Seed defaults only once (when table is empty).
    // If we seed on every request, deleted treatments will reappear.
    $needs_seed = true;
    $cnt = $conn->query("SELECT COUNT(*) AS c FROM treatment_prices");
    if ($cnt && ($row = $cnt->fetch_assoc())) {
        $needs_seed = ((int) ($row['c'] ?? 0) === 0);
    }
    if ($needs_seed) {
        $seed = [
            ['PHYSIO_CONSULT', 'Physiotharapy Treatment', 500.00, 0],
            ['SNC_SESSION', 'S&C Session', 500.00, 0],
            ['PSYCH_SESSION', 'Psychology Session', 500.00, 0],
            ['BIO_ASSESS', 'Biomechanics Assessment', 750.00, 1],
            ['RECOVERY_ADDON', 'Recovery Add-on', 300.00, 1],
        ];
        $ins = $conn->prepare("INSERT INTO treatment_prices (treatment_code, treatment_name, amount, is_extra_treatment) VALUES (?, ?, ?, ?)");
        if ($ins) {
            foreach ($seed as $row) {
                $ins->bind_param("ssdi", $row[0], $row[1], $row[2], $row[3]);
                $ins->execute();
            }
            $ins->close();
        }
    }

    // Keep the physiotherapy label consistent even if the table was seeded earlier.
    $conn->query("UPDATE treatment_prices SET treatment_name = 'Physiotharapy Treatment' WHERE treatment_code = 'PHYSIO_CONSULT'");

    // Per-session billing tracking on appointments for pay-as-you-go queue.
    $conn->query("CREATE TABLE IF NOT EXISTS appointments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        staff_id INT NOT NULL,
        department_id INT NOT NULL,
        service_type VARCHAR(100) NULL,
        resource_id INT NULL,
        start_time DATETIME NOT NULL,
        end_time DATETIME NOT NULL,
        status ENUM('Scheduled', 'Completed', 'Cancelled', 'No-Show') NOT NULL DEFAULT 'Scheduled',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_staff (staff_id),
        KEY idx_department (department_id),
        KEY idx_resource (resource_id),
        KEY idx_start (start_time)
    )");
    $acol = $conn->query("SHOW COLUMNS FROM appointments LIKE 'billing_status'");
    if (!$acol || $acol->num_rows === 0) {
        $conn->query("ALTER TABLE appointments ADD COLUMN billing_status ENUM('Unbilled','Invoiced','Paid') NOT NULL DEFAULT 'Unbilled' AFTER status");
    }
    $acol = $conn->query("SHOW COLUMNS FROM appointments LIKE 'invoice_id'");
    if (!$acol || $acol->num_rows === 0) {
        $conn->query("ALTER TABLE appointments ADD COLUMN invoice_id INT NULL DEFAULT NULL AFTER billing_status");
    }
    $idx = $conn->query("SHOW INDEX FROM appointments WHERE Key_name = 'idx_billing_queue'");
    if (!$idx || $idx->num_rows === 0) {
        $conn->query("CREATE INDEX idx_billing_queue ON appointments (status, billing_status, registration_id, department_id, start_time)");
    }

    ensure_user_packages_installment_columns($conn);
}

function ensure_user_packages_installment_columns(mysqli $conn): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $conn->query("CREATE TABLE IF NOT EXISTS user_packages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            registration_id INT NOT NULL,
            package_id INT NOT NULL,
            total_sessions INT NOT NULL DEFAULT 0,
            completed_sessions INT NOT NULL DEFAULT 0,
            remaining_sessions INT NOT NULL DEFAULT 0,
            custom_package_name VARCHAR(150) NULL DEFAULT NULL,
            custom_total_months INT NOT NULL DEFAULT 1,
            package_start_date DATE NULL DEFAULT NULL,
            package_end_date DATE NULL DEFAULT NULL,
            package_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            is_installment TINYINT(1) NOT NULL DEFAULT 0,
            total_installments INT NOT NULL DEFAULT 1,
            completed_installments INT NOT NULL DEFAULT 0,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_reg_id (registration_id),
            INDEX idx_pkg_id (package_id)
        )");

        $up_inst = $conn->query("SHOW COLUMNS FROM user_packages LIKE 'is_installment'");
        if (!$up_inst || $up_inst->num_rows === 0) {
            $conn->query("ALTER TABLE user_packages ADD COLUMN is_installment TINYINT(1) NOT NULL DEFAULT 0");
            $conn->query("ALTER TABLE user_packages ADD COLUMN total_installments INT NOT NULL DEFAULT 1");
            $conn->query("ALTER TABLE user_packages ADD COLUMN completed_installments INT NOT NULL DEFAULT 0");
        }
        $up_staff = $conn->query("SHOW COLUMNS FROM user_packages LIKE 'staff_id'");
        if (!$up_staff || $up_staff->num_rows === 0) {
            $conn->query("ALTER TABLE user_packages ADD COLUMN staff_id INT NULL DEFAULT NULL AFTER package_id, ADD INDEX idx_up_staff (staff_id)");
        }
        $ph_up = $conn->query("SHOW COLUMNS FROM payment_history LIKE 'user_package_id'");
        if (!$ph_up || $ph_up->num_rows === 0) {
            $conn->query("ALTER TABLE payment_history ADD COLUMN user_package_id INT NULL DEFAULT NULL AFTER registration_id");
            $conn->query("ALTER TABLE payment_history ADD COLUMN installment_number INT NULL DEFAULT NULL AFTER user_package_id");
        }
        $inv_up = $conn->query("SHOW COLUMNS FROM invoices LIKE 'user_package_id'");
        if (!$inv_up || $inv_up->num_rows === 0) {
            $conn->query("ALTER TABLE invoices ADD COLUMN user_package_id INT NULL DEFAULT NULL AFTER athlete_id");
            $conn->query("ALTER TABLE invoices ADD COLUMN installment_number INT NULL DEFAULT NULL AFTER number_of_installments");
        }
    } catch (Throwable $e) {}
}

function fetch_athlete_row(mysqli $conn, int $athlete_id)
{
    $st = $conn->prepare("SELECT id, full_name, category, COALESCE(billing_category, '') AS billing_category, COALESCE(referred_by, '') AS referred_by, COALESCE(visit_purpose, '') AS visit_purpose
                          FROM registrations WHERE id = ? LIMIT 1");
    $st->bind_param("i", $athlete_id);
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $st->close();
    return $row;
}

function is_vip_from_counselling(mysqli $conn, int $athlete_id)
{
    $st = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, id DESC LIMIT 1");
    if (!$st)
        return false;
    $st->bind_param("i", $athlete_id);
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $st->close();
    if (!$row || empty($row['form_data']))
        return false;
    $decoded = json_decode((string) $row['form_data'], true);
    if (!is_array($decoded))
        return false;
    $vip_raw = $decoded['vip'] ?? '';
    if (is_bool($vip_raw))
        return $vip_raw;
    $vip_norm = strtolower(trim((string) $vip_raw));
    return in_array($vip_norm, ['1', 'true', 'yes', 'y', 'on'], true);
}

/**
 * Fetch latest package selection from counselling notes and resolve amount/label.
 * @return array{selected_package:string,label:string,amount:float}|null
 */
function get_counselling_selected_package(mysqli $conn, int $athlete_id, int $user_package_id = 0)
{
    ensure_user_packages_installment_columns($conn);
    $where_pkg = ($user_package_id > 0) ? " AND up.id = " . (int)$user_package_id : "";
    // Priority 1: Check user_packages (IT-assigned or synced packages)
    $stPkg = $conn->prepare("SELECT up.id AS user_package_id, up.package_id, p.name, p.display_name, p.price, up.total_sessions, up.custom_package_name, up.package_amount, up.is_installment, up.total_installments, up.completed_installments 
                             FROM user_packages up 
                             INNER JOIN packages p ON p.id = up.package_id 
                             WHERE up.registration_id = ?" . $where_pkg . " 
                             ORDER BY up.id DESC LIMIT 1");
    if ($stPkg) {
        $stPkg->bind_param("i", $athlete_id);
        $stPkg->execute();
        $resPkg = $stPkg->get_result();
        if ($resPkg && ($rowPkg = $resPkg->fetch_assoc())) {
            $pkg_slug = $rowPkg['name'];
            $label = trim((string)$rowPkg['display_name']) ?: str_replace('_', ' ', $pkg_slug);
            $amount = (float)$rowPkg['price'];
            
            // If it's a custom package, the name is 'custom_package'
            if ($pkg_slug === 'custom_package') {
                $label = !empty($rowPkg['custom_package_name']) ? trim($rowPkg['custom_package_name']) : 'Custom Package';
                if (isset($rowPkg['package_amount'])) {
                    $amount = (float)$rowPkg['package_amount'];
                }
            }
            
            $stPkg->close();
            return [
                'user_package_id' => (int)($rowPkg['user_package_id'] ?? 0),
                'selected_package' => $pkg_slug,
                'label' => $label,
                'amount' => max(0.0, $amount),
                'is_installment' => (int)($rowPkg['is_installment'] ?? 0),
                'total_installments' => max(1, (int)($rowPkg['total_installments'] ?? 1)),
                'completed_installments' => max(0, (int)($rowPkg['completed_installments'] ?? 0)),
            ];
        }
        $stPkg->close();
    }

    // Priority 2: Fallback to counselling notes
    $st = $conn->prepare("SELECT form_data FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, id DESC LIMIT 1");
    if (!$st)
        return null;
    $st->bind_param("i", $athlete_id);
    $st->execute();
    $r = $st->get_result();
    $row = $r ? $r->fetch_assoc() : null;
    $st->close();
    if (!$row || empty($row['form_data']))
        return null;
    $data = json_decode((string) $row['form_data'], true);
    if (!is_array($data) || empty($data['selected_package']))
        return null;
    $pkg_slug = trim((string) $data['selected_package']);
    if ($pkg_slug === '')
        return null;
    $price = get_package_price_by_slug($conn, $pkg_slug);
    $label = str_replace('_', ' ', $pkg_slug);
    $st2 = $conn->prepare("SELECT display_name, price FROM packages WHERE name = ? LIMIT 1");
    if ($st2) {
        $st2->bind_param("s", $pkg_slug);
        $st2->execute();
        $r2 = $st2->get_result();
        if ($r2 && ($prow = $r2->fetch_assoc())) {
            if (!empty($prow['display_name']))
                $label = trim((string) $prow['display_name']);
            if (isset($prow['price']))
                $price = (float) $prow['price'];
        }
        $st2->close();
    }
    return [
        'user_package_id' => 0,
        'selected_package' => $pkg_slug,
        'label' => $label,
        'amount' => max(0.0, $price),
        'is_installment' => 0,
        'total_installments' => 1,
        'completed_installments' => 0,
    ];
}

function detect_billing_category(mysqli $conn, int $athlete_id)
{
    $row = fetch_athlete_row($conn, $athlete_id);
    if (!$row)
        throw new Exception("Athlete not found.");

    // Priority 1: explicit override from IT control or VIP status from counselling
    $explicit = strtoupper(trim((string) ($row['billing_category'] ?? '')));
    if ($explicit === 'VIP' || is_vip_from_counselling($conn, $athlete_id)) {
        return 'VIP';
    }
    if (in_array($explicit, ['DYES', 'GETHNA'], true)) {
        return $explicit;
    }
    if ($explicit === 'REGULAR')
        return 'Regular';

    // Priority 2: registration source from registrations.referred_by (as requested).
    $referred = strtoupper(trim((string) ($row['referred_by'] ?? '')));
    if ($referred === 'DYES')
        return 'DYES';
    if ($referred === 'GETHNA')
        return 'GETHNA';
    if ($referred === 'VIP')
        return 'VIP';

    // Handle common noisy values like "DYES Program", "From Gethna", etc.
    if ($referred !== '') {
        if (strpos($referred, 'DYES') !== false)
            return 'DYES';
        if (strpos($referred, 'GETHNA') !== false)
            return 'GETHNA';
        if (strpos($referred, 'VIP') !== false)
            return 'VIP';
    }

    // Default: Return the registration category if it's one of our core types, 
    // otherwise fallback to 'Regular'.
    $reg_cat = trim((string) ($row['category'] ?? ''));
    $reg_cat_upper = strtoupper($reg_cat);

    if ($reg_cat_upper === 'ATHLETE')
        return 'Athlete';
    if ($reg_cat_upper === 'VISITOR')
        return 'Visitor';
    if ($reg_cat_upper === 'SPECIAL_ATHLETE')
        return 'Special Athlete';

    return 'Regular';
}

function get_dyes_session_count(mysqli $conn)
{
    $r = $conn->query("SELECT control_value FROM billing_controls WHERE control_key = 'dyes_session_count' LIMIT 1");
    if ($r && $r->num_rows > 0) {
        $v = $r->fetch_assoc()['control_value'] ?? '0';
        return max(0, (int) $v);
    }
    return 0;
}

function get_category_suggested_treatment_ids(mysqli $conn, string $category)
{
    $cat = strtoupper(trim($category));
    // Normalize to what's stored in mapping table
    if ($cat === 'REGULAR')
        $cat = 'Regular';
    elseif ($cat === 'VIP')
        $cat = 'VIP';
    elseif ($cat === 'DYES')
        $cat = 'DYES';
    elseif ($cat === 'GETHNA')
        $cat = 'GETHNA';

    $st = $conn->prepare("SELECT treatment_id FROM billing_category_mappings WHERE billing_category = ?");
    if (!$st)
        return [];
    $st->bind_param("s", $cat);
    $st->execute();
    $r = $st->get_result();
    $ids = [];
    while ($r && ($row = $r->fetch_assoc()))
        $ids[] = (int) $row['treatment_id'];
    $st->close();
    return $ids;
}

function set_dyes_session_count(mysqli $conn, int $count)
{
    $v = max(0, $count);
    $st = $conn->prepare("INSERT INTO billing_controls (control_key, control_value) VALUES ('dyes_session_count', ?)
                          ON DUPLICATE KEY UPDATE control_value = VALUES(control_value)");
    $s = (string) $v;
    $st->bind_param("s", $s);
    $st->execute();
    $st->close();
}

/**
 * Generic session counter functions for any referral source.
 * Uses billing_controls table with key format: session_count_{SOURCE}
 */
function get_all_category_mappings(mysqli $conn)
{
    $r = $conn->query("SELECT billing_category, treatment_id, override_amount FROM billing_category_mappings");
    $out = [];
    while ($r && ($row = $r->fetch_assoc())) {
        $out[$row['billing_category']][$row['treatment_id']] = $row['override_amount'] !== null ? (float) $row['override_amount'] : null;
    }
    return $out;
}


function fetch_treatments_by_ids(mysqli $conn, array $ids, string $category = 'Regular')
{
    $ids = array_values(array_filter(array_map('intval', $ids), function ($x) {
        return $x > 0;
    }));
    if (!$ids)
        return [];

    // Normalize category for mapping table
    $cat = strtoupper(trim($category));
    if ($cat === 'REGULAR')
        $cat = 'Regular';
    elseif ($cat === 'VIP')
        $cat = 'VIP';
    elseif ($cat === 'DYES')
        $cat = 'DYES';
    elseif ($cat === 'GETHNA')
        $cat = 'GETHNA';

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = "s" . str_repeat('i', count($ids));

    $sql = "SELECT
                tp.id,
                tp.treatment_code,
                tp.treatment_name,
                tp.amount,
                tp.has_full_body_option,
                tp.full_body_amount,
                tp.has_per_region_option,
                tp.per_region_amount,
                COALESCE(bcm.override_amount, 
                    CASE
                        WHEN tp.amount > 0 THEN tp.amount
                        WHEN tp.has_full_body_option = 1 AND COALESCE(tp.full_body_amount, 0) > 0 THEN tp.full_body_amount
                        WHEN tp.has_per_region_option = 1 AND COALESCE(tp.per_region_amount, 0) > 0 THEN tp.per_region_amount
                        ELSE 0
                    END
                ) AS effective_amount,
                tp.is_extra_treatment
            FROM treatment_prices tp
            LEFT JOIN billing_category_mappings bcm ON tp.id = bcm.treatment_id AND bcm.billing_category = ?
            WHERE (tp.is_active = 1 OR tp.is_extra_treatment = 1) AND tp.id IN ($ph)";

    $st = $conn->prepare($sql);
    $st->bind_param($types, $cat, ...$ids);
    $st->execute();
    $r = $st->get_result();
    $out = [];
    while ($r && ($row = $r->fetch_assoc()))
        $out[] = $row;
    $st->close();
    return $out;
}

function fetch_extra_treatments_by_selection(mysqli $conn, array $selections)
{
    $tokens = array_values(array_filter(array_map(function ($v) {
        return trim((string) $v);
    }, $selections), function ($s) {
        return $s !== '';
    }));
    if (!$tokens)
        return [];

    $parsed = [];
    $ids = [];
    foreach ($tokens as $token) {
        if (!preg_match('/^(\d+)\|(base|full_body|per_region)$/', $token, $m)) {
            continue;
        }
        $id = (int) $m[1];
        if ($id <= 0)
            continue;
        $mode = (string) $m[2];
        $parsed[] = ['id' => $id, 'mode' => $mode];
        $ids[] = $id;
    }
    if (!$parsed)
        return [];

    $ids = array_values(array_unique($ids));
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));
    $sql = "SELECT
                id,
                treatment_code,
                treatment_name,
                amount,
                has_full_body_option,
                full_body_amount,
                has_per_region_option,
                per_region_amount,
                is_extra_treatment
            FROM treatment_prices
            WHERE (is_active = 1 OR is_extra_treatment = 1) AND id IN ($ph)";
    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$ids);
    $st->execute();
    $r = $st->get_result();
    $by_id = [];
    while ($r && ($row = $r->fetch_assoc())) {
        $by_id[(int) $row['id']] = $row;
    }
    $st->close();

    $out = [];
    foreach ($parsed as $p) {
        $id = (int) $p['id'];
        $mode = (string) $p['mode'];
        if (!isset($by_id[$id]))
            continue;
        $row = $by_id[$id];
        if ((int) ($row['is_extra_treatment'] ?? 0) !== 1)
            continue;

        $amount = (float) ($row['amount'] ?? 0);
        $label = (string) ($row['treatment_name'] ?? 'Extra Treatment');
        if ($mode === 'full_body' && (int) ($row['has_full_body_option'] ?? 0) === 1 && (float) ($row['full_body_amount'] ?? 0) > 0) {
            $amount = (float) $row['full_body_amount'];
            $label .= ' (Full Body)';
        } elseif ($mode === 'per_region' && (int) ($row['has_per_region_option'] ?? 0) === 1 && (float) ($row['per_region_amount'] ?? 0) > 0) {
            $amount = (float) $row['per_region_amount'];
            $label .= ' (Per Region)';
        } elseif ($amount <= 0 && (int) ($row['has_full_body_option'] ?? 0) === 1 && (float) ($row['full_body_amount'] ?? 0) > 0) {
            $amount = (float) $row['full_body_amount'];
        } elseif ($amount <= 0 && (int) ($row['has_per_region_option'] ?? 0) === 1 && (float) ($row['per_region_amount'] ?? 0) > 0) {
            $amount = (float) $row['per_region_amount'];
        }

        $row['effective_amount'] = $amount;
        $row['treatment_name'] = $label;
        $out[] = $row;
    }
    return $out;
}

function suggested_base_treatment_ids_from_visit_purpose(mysqli $conn, $visit_purpose_raw)
{
    $visit = strtoupper(trim((string) $visit_purpose_raw));
    if ($visit === '')
        return [];

    $ids = [];
    // Broad matching for Injury/Physio
    if (stripos($visit, 'INJURY') !== false || stripos($visit, 'Physio') !== false) {
        $r = $conn->query("SELECT id FROM treatment_prices WHERE (treatment_name LIKE '%Physiotherapy%' OR treatment_code = 'PHYSIO_CONSULT') AND is_extra_treatment=0 LIMIT 1");
        if ($r && $row = $r->fetch_assoc())
            $ids[] = (int) $row['id'];
    }

    // Broad matching for Performance/S&C/Psych
    if (stripos($visit, 'PERFORMANCE') !== false || stripos($visit, 'S&C') !== false || stripos($visit, 'Psychology') !== false || stripos($visit, 'S&C') !== false) {
        $r = $conn->query("SELECT id FROM treatment_prices WHERE (treatment_name LIKE '%S&C%' OR treatment_name LIKE '%Psychology%' OR treatment_code IN ('SNC_SESSION', 'PSYCH_SESSION')) AND is_extra_treatment=0");
        while ($r && $row = $r->fetch_assoc()) {
            $val = (int) $row['id'];
            if (!in_array($val, $ids))
                $ids[] = $val;
        }
    }
    return $ids;
}

function next_invoice_number()
{
    return 'INV-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 8));
}


function get_active_invoice_template_html(mysqli $conn)
{
    $r = $conn->query("SELECT template_html FROM invoice_templates WHERE is_active = 1 ORDER BY id DESC LIMIT 1");
    if ($r && ($row = $r->fetch_assoc())) {
        return (string) ($row['template_html'] ?? '');
    }
    return '';
}

function insert_invoice(mysqli $conn, array $payload)
{
    $invoice_id = next_invoice_number();
    $athlete_id = (int) $payload['athlete_id'];
    $billed_to = (string) $payload['billed_to'];
    $total_amount = (float) $payload['total_amount'];
    $gst_rate = (float) ($payload['gst_rate'] ?? 18.00);
    $cgst_amount = (float) ($payload['cgst_amount'] ?? 0.00);
    $sgst_amount = (float) ($payload['sgst_amount'] ?? 0.00);
    $installment_plan = !empty($payload['installment_plan']) ? 1 : 0;
    $number_of_installments = max(1, (int) ($payload['number_of_installments'] ?? 1));
    $status = (string) ($payload['status'] ?? 'Generated');
    $notes = (string) ($payload['notes'] ?? '');

    if (!empty($payload['created_at'])) {
        $st = $conn->prepare("INSERT INTO invoices (invoice_id, athlete_id, billed_to, total_amount, gst_rate, cgst_amount, sgst_amount, installment_plan, number_of_installments, status, notes, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $st->bind_param("sisddddiisss", $invoice_id, $athlete_id, $billed_to, $total_amount, $gst_rate, $cgst_amount, $sgst_amount, $installment_plan, $number_of_installments, $status, $notes, $payload['created_at']);
    } else {
        $st = $conn->prepare("INSERT INTO invoices (invoice_id, athlete_id, billed_to, total_amount, gst_rate, cgst_amount, sgst_amount, installment_plan, number_of_installments, status, notes)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $st->bind_param("sisddddiiss", $invoice_id, $athlete_id, $billed_to, $total_amount, $gst_rate, $cgst_amount, $sgst_amount, $installment_plan, $number_of_installments, $status, $notes);
    }
    $ok = $st->execute();
    $pk = $ok ? (int) $conn->insert_id : 0;
    $st->close();
    if (!$ok || $pk <= 0)
        throw new Exception("Failed to insert invoice.");

    $lines = isset($payload['lines']) && is_array($payload['lines']) ? $payload['lines'] : [];
    if ($lines) {
        $li = $conn->prepare("INSERT INTO invoice_lines (invoice_pk, description, qty, amount) VALUES (?, ?, ?, ?)");
        foreach ($lines as $ln) {
            $desc = (string) ($ln['description'] ?? 'Charge');
            $qty = (int) ($ln['qty'] ?? 1);
            $amt = (float) ($ln['amount'] ?? 0);
            $li->bind_param("isid", $pk, $desc, $qty, $amt);
            $li->execute();
        }
        $li->close();
    }
    return [
        'id' => $pk,
        'invoice_id' => $invoice_id,
        'billed_to' => $billed_to,
        'total_amount' => $total_amount,
    ];
}

/**
 * Shared billing math + side effects (e.g. DYES session counter). Does not insert invoices.
 * @return array{preview: array, invoice_payloads: array<int, array>}
 */
function billing_compute_payment(mysqli $conn, array $input)
{
    ensure_billing_schema($conn);
    $athlete_id = (int) ($input['athlete_id'] ?? 0);
    if ($athlete_id <= 0)
        throw new Exception("Invalid athlete.");

    $ath = fetch_athlete_row($conn, $athlete_id);
    if (!$ath)
        throw new Exception("Athlete not found.");

    $category = (string) ($input['billing_category'] ?? detect_billing_category($conn, $athlete_id));
    $categoryNorm = strtoupper(trim($category));
    if ($categoryNorm === 'REGULAR')
        $category = 'Regular';
    elseif (in_array($categoryNorm, ['DYES', 'GETHNA', 'VIP', 'ATHLETE', 'VISITOR', 'SPECIAL ATHLETE'], true)) {
        // Map normalized uppercase back to pretty case for the switch
        if ($categoryNorm === 'ATHLETE')
            $category = 'Athlete';
        elseif ($categoryNorm === 'VISITOR')
            $category = 'Visitor';
        elseif ($categoryNorm === 'SPECIAL ATHLETE')
            $category = 'Special Athlete';
        else
            $category = $categoryNorm;
    } else
        $category = 'Regular';

    $extra_treatment = !empty($input['extra_treatment']);
    $vip_billing_mode = trim((string) ($input['vip_billing_mode'] ?? 'regular'));
    $vip_custom_amount = (float) ($input['vip_custom_amount'] ?? 0);
    $dyes_billing_mode = trim((string) ($input['dyes_billing_mode'] ?? 'dyes_pays'));

    $enter_amount_manually = !empty($input['enter_amount_manually']);
    $manual_amount = (float) ($input['manual_amount'] ?? 0);

    $discount = max(0.0, (float) ($input['discount_amount'] ?? 0.0));
    $round_off = !empty($input['round_off']);

    // Payment applicability is derived from VIP billing mode if present.
    if ($vip_billing_mode === 'vip_not_pays') {
        $payment_applicable = false;
    } elseif ($vip_billing_mode === 'vip_pays') {
        $payment_applicable = true;
    } else {
        $payment_applicable = !empty($input['payment_applicable']);
    }

    $opted_for_installment = !empty($input['opted_for_installment']);
    $number_of_installments = max(1, (int) ($input['number_of_installments'] ?? 1));
    $treatment_ids = is_array($input['treatment_ids'] ?? null) ? $input['treatment_ids'] : [];
    $extra_treatment_ids = is_array($input['extra_treatment_ids'] ?? null) ? $input['extra_treatment_ids'] : [];

    $package_details = isset($input['package_details']) && is_array($input['package_details']) ? $input['package_details'] : null;
    $package_amount = 0.0;
    $package_label = '';
    if ($package_details) {
        $package_amount = (float) ($package_details['amount'] ?? 0);
        $package_label = trim((string) ($package_details['label'] ?? ''));
    }

    $treatments = fetch_treatments_by_ids($conn, $treatment_ids, $category);
    $extras = fetch_extra_treatments_by_selection($conn, $extra_treatment_ids);

    // GST inclusion is now controlled by the user via the checkbox.
    $include_gst = !empty($input['include_gst']);

    $regular_total = 0.0;
    foreach ($treatments as $t)
        $regular_total += (float) ($t['effective_amount'] ?? $t['amount'] ?? 0);
    $extra_total = 0.0;
    foreach ($extras as $t)
        $extra_total += (float) ($t['effective_amount'] ?? $t['amount'] ?? 0);

    $invoice_payloads = [];
    $preview = [
        'athlete_id' => $athlete_id,
        'athlete_name' => (string) $ath['full_name'],
        'billing_category' => $category,
        'dyes_session_count_before' => null,
        'dyes_session_count_after' => null,
        'include_gst' => $include_gst,
    ];

    // When DYES + "Athlete Pays" is selected, this session is billed exactly like a normal Athlete
    // charge (real treatment amount, not Rs. 0 / Rs. 500) and bypasses the DYES quota entirely — it
    // falls through to the same default billing path as a Regular/Athlete transaction. $category
    // itself is left untouched so $preview['billing_category'] still correctly records 'DYES'.
    $switch_category = ($category === 'DYES' && $dyes_billing_mode === 'athlete_pays') ? 'Athlete' : $category;

    switch ($switch_category) {
        case 'DYES':
            // The counter itself is owned by booking (book_appointment.php increments it when a
            // DYES session is actually booked; cancel_appointment.php decrements it on cancellation).
            // Billing only reads the current count to decide whether this session falls within the
            // free 500-session quota — it no longer increments it, to avoid double-counting against
            // "sessions booked" when one DYES package bill can cover many sessions.
            $next = get_dyes_session_count($conn);
            $preview['dyes_session_count_after'] = $next;

            if ($next <= 500) {
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'DYES',
                    'total_amount' => 0,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'DYES free quota session (' . $next . '/500).',
                    'lines' => [['description' => 'Base Session (Free Quota)', 'amount' => 0]],
                ];
            } else {
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'DYES',
                    'total_amount' => 500,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'DYES quota exceeded (session #' . $next . '). Base billed to DYES.',
                    'lines' => [['description' => 'Base Session Charge', 'amount' => 500]],
                ];
            }

            if ($extra_treatment && $extra_total > 0) {
                $extra_amount = $extra_total;
                $extra_lines = array_map(function ($e) {
                    return ['description' => $e['treatment_name'], 'amount' => (float) ($e['effective_amount'] ?? $e['amount'] ?? 0)];
                }, $extras);
                if ($discount > 0.0) {
                    $extra_amount = max(0.0, $extra_amount - $discount);
                    $extra_lines[] = ['description' => 'Discount Applied', 'amount' => -$discount];
                }

                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'Athlete',
                    'total_amount' => $extra_amount,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'Extra treatment for DYES case; billed to athlete.',
                    'lines' => $extra_lines,
                ];
            }
            break;

        case 'GETHNA':
            $invoice_payloads[] = [
                'athlete_id' => $athlete_id,
                'billed_to' => 'GETHNA',
                'total_amount' => 500,
                'installment_plan' => 0,
                'number_of_installments' => 1,
                'status' => 'Generated',
                'notes' => 'Base session billed to GETHNA.',
                'lines' => [['description' => 'Base Session Charge', 'amount' => 500]],
            ];

            if ($extra_treatment && $extra_total > 0) {
                $extra_amount = $extra_total;
                $extra_lines = array_map(function ($e) {
                    return ['description' => $e['treatment_name'], 'amount' => (float) ($e['effective_amount'] ?? $e['amount'] ?? 0)];
                }, $extras);
                if ($discount > 0.0) {
                    $extra_amount = max(0.0, $extra_amount - $discount);
                    $extra_lines[] = ['description' => 'Discount Applied', 'amount' => -$discount];
                }

                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'Athlete',
                    'total_amount' => $extra_amount,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'Extra treatment for GETHNA case; billed to athlete.',
                    'lines' => $extra_lines,
                ];
            }
            break;

        case 'VIP':
            if ($vip_billing_mode === 'vip_pays') {
                $vip_desc = 'VIP Custom Charge';
                if (!empty($treatments)) {
                    $t_names = array_map(function($t) { return $t['treatment_name']; }, $treatments);
                    $vip_desc = implode(' / ', $t_names);
                } elseif (!empty($input['selected_treatment_names'])) {
                    $vip_desc = trim((string)$input['selected_treatment_names']);
                } elseif ($package_details) {
                    $vip_desc = $package_label !== '' ? $package_label : 'Selected Package';
                }
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'Athlete',
                    'total_amount' => $vip_custom_amount,
                    'installment_plan' => $opted_for_installment ? 1 : 0,
                    'number_of_installments' => $opted_for_installment ? $number_of_installments : 1,
                    'status' => 'Generated',
                    'notes' => 'VIP Override - payment applicable.',
                    'lines' => [['description' => $vip_desc, 'amount' => $vip_custom_amount]],
                ];
            } elseif (!$payment_applicable || $vip_billing_mode === 'vip_not_pays') {
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'Athlete',
                    'total_amount' => 0,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'VIP - payment not applicable.',
                    'lines' => [['description' => 'VIP Session (No charge)', 'amount' => 0]],
                ];
            } else {
                $amount = 0.0;
                $lines = [];
                if ($package_details) {
                    $amount = $package_amount;
                    $lines[] = ['description' => ($package_label !== '' ? $package_label : 'Selected Package'), 'amount' => $amount];
                } else {
                    $amount = $regular_total + (($extra_treatment && $extra_total > 0) ? $extra_total : 0);
                    foreach ($treatments as $t)
                        $lines[] = ['description' => $t['treatment_name'], 'amount' => (float) ($t['effective_amount'] ?? $t['amount'] ?? 0)];
                    if ($extra_treatment) {
                        foreach ($extras as $e)
                            $lines[] = ['description' => 'Extra: ' . $e['treatment_name'], 'amount' => (float) ($e['effective_amount'] ?? $e['amount'] ?? 0)];
                    }
                }
                if (!$lines)
                    $lines[] = ['description' => 'VIP Standard Session', 'amount' => $amount];
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => 'Athlete',
                    'total_amount' => $amount,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'VIP - payment applicable.',
                    'lines' => $lines,
                ];
            }
            break;

        case 'Athlete':
        case 'Visitor':
        case 'Special Athlete':
        case 'Regular':
        default:
            $billed_to_label = in_array($category, ['Athlete', 'Visitor', 'Special Athlete'], true) ? $category : 'Athlete';

            if ($vip_billing_mode === 'vip_pays') {
                $vip_desc = 'VIP Custom Charge';
                if (!empty($treatments)) {
                    $t_names = array_map(function($t) { return $t['treatment_name']; }, $treatments);
                    $vip_desc = implode(' / ', $t_names);
                } elseif (!empty($input['selected_treatment_names'])) {
                    $vip_desc = trim((string)$input['selected_treatment_names']);
                } elseif ($package_details) {
                    $vip_desc = $package_label !== '' ? $package_label : 'Selected Package';
                }
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => $billed_to_label,
                    'total_amount' => $vip_custom_amount,
                    'installment_plan' => $opted_for_installment ? 1 : 0,
                    'number_of_installments' => $opted_for_installment ? $number_of_installments : 1,
                    'status' => 'Generated',
                    'notes' => 'VIP Override - payment applicable.',
                    'lines' => [['description' => $vip_desc, 'amount' => $vip_custom_amount]],
                ];
                break;
            } elseif ($vip_billing_mode === 'vip_not_pays') {
                $invoice_payloads[] = [
                    'athlete_id' => $athlete_id,
                    'billed_to' => $billed_to_label,
                    'total_amount' => 0,
                    'installment_plan' => 0,
                    'number_of_installments' => 1,
                    'status' => 'Generated',
                    'notes' => 'VIP Override - payment not applicable.',
                    'lines' => [['description' => 'VIP Override (No charge)', 'amount' => 0]],
                ];
                break;
            }

            $amount = 0.0;
            $lines = [];
            if ($package_details) {
                $amount = $enter_amount_manually ? $manual_amount : $package_amount;
                $lines[] = ['description' => ($package_label !== '' ? $package_label : 'Selected Package'), 'amount' => $amount];
            } else {
                $amount = $enter_amount_manually ? $manual_amount : ($regular_total + (($extra_treatment && $extra_total > 0) ? $extra_total : 0));
                if (!empty($treatments) || ($extra_treatment && !empty($extras))) {
                    foreach ($treatments as $t) {
                        $lines[] = [
                            'description' => $t['treatment_name'],
                            'amount' => (float) ($t['effective_amount'] ?? $t['amount'] ?? 0),
                        ];
                    }
                    if ($extra_treatment) {
                        foreach ($extras as $e) {
                            $lines[] = [
                                'description' => 'Extra: ' . $e['treatment_name'],
                                'amount' => (float) ($e['effective_amount'] ?? $e['amount'] ?? 0),
                            ];
                        }
                    }
                    if ($enter_amount_manually && count($lines) === 1) {
                        $lines[0]['amount'] = $manual_amount;
                    }
                } elseif (!empty($input['selected_treatment_names'])) {
                    $lines[] = ['description' => trim((string)$input['selected_treatment_names']), 'amount' => $amount];
                } else {
                    $lines[] = ['description' => $category . ' Session', 'amount' => $amount];
                }
            }

            if ($discount > 0.0) {
                $amount = max(0.0, $amount - $discount);
                $lines[] = ['description' => 'Discount Applied', 'amount' => -$discount];
            }

            $default_notes = $opted_for_installment ? ('Installment plan: ' . $number_of_installments . ' parts') : 'Standard invoice';
            if ($category === 'DYES' && $dyes_billing_mode === 'athlete_pays') {
                $default_notes = 'DYES client — "Athlete Pays" selected, billed at normal rate instead of the DYES quota.';
            }
            $invoice_payloads[] = [
                'athlete_id' => $athlete_id,
                'billed_to' => $billed_to_label,
                'total_amount' => $amount,
                'installment_plan' => $opted_for_installment ? 1 : 0,
                'number_of_installments' => $opted_for_installment ? $number_of_installments : 1,
                'status' => 'Generated',
                'notes' => $default_notes,
                'lines' => $lines,
            ];
            break;
    }

    // New: Inject GST calculation into all 'Athlete' billed payloads
    foreach ($invoice_payloads as &$p) {
        $bt = $p['billed_to'] ?? '';
        if (strcasecmp($bt, 'Athlete') === 0 || strcasecmp($bt, 'Visitor') === 0 || strcasecmp($bt, 'Special Athlete') === 0) {
            $gst_rate = $include_gst ? 18.00 : 0.00;
            $p['gst_rate'] = $gst_rate;
            $p['cgst_amount'] = $gst_rate > 0 ? round(($p['total_amount'] * ($gst_rate / 2)) / 100, 2) : 0;
            $p['sgst_amount'] = $gst_rate > 0 ? round(($p['total_amount'] * ($gst_rate / 2)) / 100, 2) : 0;
            $p['total_amount_inclusive'] = $p['total_amount'] + $p['cgst_amount'] + $p['sgst_amount'];
            if ($round_off) {
                $p['total_amount_inclusive'] = round($p['total_amount_inclusive']);
            }
        } else {
            $p['gst_rate'] = 0;
            $p['cgst_amount'] = 0;
            $p['sgst_amount'] = 0;
            $p['total_amount_inclusive'] = $p['total_amount'];
        }
    }
    unset($p);

    return ['preview' => $preview, 'invoice_payloads' => $invoice_payloads];
}

/** 
 * Sum of amounts billed to the athlete/visitor (for registrations.amount_paid).
 * @param array $invoice_payloads
 * @return float
 */
function billing_athlete_total_from_payloads(array $invoice_payloads): float
{
    $athlete_total = 0.0;
    foreach ($invoice_payloads as $p) {
        $bt = trim((string) ($p['billed_to'] ?? ''));
        // Include any category that is billed to the individual (not DYES/GETHNA/etc)
        if (in_array(strtolower($bt), ['athlete', 'visitor', 'special athlete'], true)) {
            $athlete_total += (float) ($p['total_amount_inclusive'] ?? $p['total_amount'] ?? 0);
        }
    }
    return (float) $athlete_total;
}

function calculate_and_create_invoices(mysqli $conn, array $input)
{
    $computed = billing_compute_payment($conn, $input);
    $created = [];
    foreach ($computed['invoice_payloads'] as $payload) {
        $created[] = insert_invoice($conn, $payload);
    }
    return ['ok' => true, 'preview' => $computed['preview'], 'invoices' => $created];
}

function create_invoice_for_completed_bill(
    mysqli $conn,
    int $athlete_id,
    float $amount,
    string $payment_mode = 'Auto-Paid',
    string $reference = '',
    array $tax_info = [],
    string $description = ''
)
{
    if ($athlete_id <= 0)
        throw new Exception("Invalid athlete id.");
    if ($amount < 0)
        throw new Exception("Invalid invoice amount.");
    $ath = fetch_athlete_row($conn, $athlete_id);
    if (!$ath)
        throw new Exception("Athlete not found.");
    $ref = trim($reference);
    if ($ref === '')
        $ref = 'BILL-' . strtoupper(substr(md5(uniqid('', true)), 0, 10));

    $final_desc = trim($description);
    if ($final_desc === '' || $final_desc === 'Physiotherapy / Strength & Conditioning Sessions' || $final_desc === 'Sports science services') {
        if (!empty($ath['billing_description'])) {
            $final_desc = trim((string)$ath['billing_description']);
        } elseif (!empty($ath['package_selected'])) {
            $final_desc = trim((string)$ath['package_selected']);
        } elseif (!empty($ath['visit_purpose'])) {
            $final_desc = trim((string)$ath['visit_purpose']);
        } elseif (strtolower($ath['category'] ?? '') === 'intern') {
            $final_desc = 'Internship Program';
        } else {
            $final_desc = 'Sports Science Session';
        }
    }

    $payload = [
        'athlete_id' => $athlete_id,
        'billed_to' => 'Athlete',
        'total_amount' => $amount,
        'gst_rate' => !empty($tax_info['gst_exempt']) ? 0.00 : (float) ($tax_info['gst_rate'] ?? 18.00),
        'cgst_amount' => !empty($tax_info['gst_exempt']) ? 0.00 : (float) ($tax_info['cgst_amount'] ?? 0.00),
        'sgst_amount' => !empty($tax_info['gst_exempt']) ? 0.00 : (float) ($tax_info['sgst_amount'] ?? 0.00),
        'installment_plan' => 0,
        'number_of_installments' => 1,
        'status' => 'Generated',
        'notes' => 'Generated from Completed Bills. Payment mode: ' . $payment_mode . '. Ref: ' . $ref,
        'lines' => [
            ['description' => $final_desc, 'amount' => $amount],
        ],
    ];

    if (!empty($tax_info['created_at'])) {
        $payload['created_at'] = $tax_info['created_at'];
    }

    $inv = insert_invoice($conn, $payload);
    return $inv;
}

function upsert_completed_invoice_status(mysqli $conn, int $registration_id, string $invoice_id)
{
    $gen = 1;
    $mail = 0;
    $st = $conn->prepare("INSERT INTO completed_bill_invoice_status (registration_id, invoice_id, is_invoice_generated, is_mail_sent)
                          VALUES (?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE invoice_id = VALUES(invoice_id), is_invoice_generated = 1, updated_at = CURRENT_TIMESTAMP");
    if (!$st)
        throw new Exception("Could not update invoice status.");
    $st->bind_param("isii", $registration_id, $invoice_id, $gen, $mail);
    $st->execute();
    $st->close();
}

function resolve_real_invoice_description(mysqli $conn, array $inv, string $current_desc, float $rate = 0.0): string
{
    $trimmed = trim($current_desc);
    if ($trimmed !== '' && $trimmed !== 'Physiotherapy / Strength & Conditioning Sessions' && $trimmed !== 'Sports science services') {
        return $trimmed;
    }
    $inv_id = trim((string)($inv['invoice_id'] ?? ''));
    $ath_id = (int)($inv['athlete_id'] ?? 0);

    // 1. Check payment_history by invoice_id
    if ($inv_id !== '') {
        $st = $conn->prepare("SELECT description FROM payment_history WHERE invoice_id = ? AND description IS NOT NULL AND TRIM(description) != '' LIMIT 1");
        if ($st) {
            $st->bind_param("s", $inv_id);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $d = trim((string)($row['description'] ?? ''));
            if ($d !== '' && $d !== 'Physiotherapy / Strength & Conditioning Sessions' && $d !== 'Sports science services') {
                return $d;
            }
        }
    }

    // 2. Check payment_history by registration_id
    if ($ath_id > 0) {
        $st = $conn->prepare("SELECT description FROM payment_history WHERE registration_id = ? AND description IS NOT NULL AND TRIM(description) != '' ORDER BY id DESC LIMIT 1");
        if ($st) {
            $st->bind_param("i", $ath_id);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $d = trim((string)($row['description'] ?? ''));
            if ($d !== '' && $d !== 'Physiotherapy / Strength & Conditioning Sessions' && $d !== 'Sports science services') {
                return $d;
            }
        }
    }

    // 3. Check registrations table
    if ($ath_id > 0) {
        $st = $conn->prepare("SELECT billing_description, package_selected, visit_purpose FROM registrations WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $ath_id);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row) {
                foreach (['billing_description', 'package_selected', 'visit_purpose'] as $f) {
                    $d = trim((string)($row[$f] ?? ''));
                    if ($d !== '' && $d !== 'Physiotherapy / Strength & Conditioning Sessions' && $d !== 'Sports science services') {
                        return $d;
                    }
                }
            }
        }
    }

    // 4. Check appointments service_type
    if ($ath_id > 0) {
        $st = $conn->prepare("SELECT service_type FROM appointments WHERE registration_id = ? AND service_type IS NOT NULL AND TRIM(service_type) != '' ORDER BY id DESC LIMIT 1");
        if ($st) {
            $st->bind_param("i", $ath_id);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $d = trim((string)($row['service_type'] ?? ''));
            if ($d !== '' && $d !== 'Physiotherapy / Strength & Conditioning Sessions' && $d !== 'Sports science services') {
                return $d;
            }
        }
    }

    // 5. Check treatment_prices by matching rate
    if ($rate > 0) {
        $st = $conn->prepare("SELECT treatment_name FROM treatment_prices WHERE ABS(final_price - ?) < 0.01 OR ABS(price - ?) < 0.01 ORDER BY id DESC LIMIT 1");
        if ($st) {
            $st->bind_param("dd", $rate, $rate);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            $d = trim((string)($row['treatment_name'] ?? ''));
            if ($d !== '') {
                return $d;
            }
        }
    }

    $is_intern = stripos((string)($inv['category'] ?? ''), 'intern') !== false;
    return $is_intern ? 'Internship Program' : 'Sports Science Session';
}

