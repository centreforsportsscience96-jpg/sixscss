<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}
$effective = rbac_session_effective_role();
// Match front-desk access: billing.php is reachable for Admin/Frontdesk tile users (session role may be Admin, Frontdesk, or Admin/Frontdesk).
$billing_allowed_roles = ['Admin', 'Frontdesk', 'Super Admin', 'Admin/Frontdesk', 'IT Support'];
if (!in_array($effective, $billing_allowed_roles, true)) {
    header("Location: login.html");
    exit;
}
session_write_close();

$conn = billing_db_connect();
ensure_billing_schema($conn);

$athletes = [];
$q = $conn->query("SELECT id, full_name, category, reg_date FROM registrations ORDER BY reg_date DESC LIMIT 1000");
while ($q && ($r = $q->fetch_assoc())) $athletes[] = $r;

$recent = [];
$rq = $conn->query("SELECT i.invoice_id, i.billed_to, i.total_amount, i.status, i.created_at, r.full_name
                    FROM invoices i
                    LEFT JOIN registrations r ON r.id = i.athlete_id
                    ORDER BY i.created_at DESC LIMIT 20");
while ($rq && ($r = $rq->fetch_assoc())) $recent[] = $r;

$pending_unbilled_sessions = [];
$has_patient_packages = false;
$pp_tbl = $conn->query("SHOW TABLES LIKE 'patient_packages'");
if ($pp_tbl && $pp_tbl->num_rows > 0) {
    $has_patient_packages = true;
}
$pending_unbilled_sql = $has_patient_packages ? "
    SELECT
        a.id AS appointment_id,
        a.registration_id,
        COALESCE(r.full_name, CONCAT('Registration #', a.registration_id)) AS athlete_name,
        COALESCE(NULLIF(TRIM(d.name), ''), NULLIF(TRIM(a.service_type), ''), 'General') AS department_name,
        COALESCE(NULLIF(TRIM(s.full_name), ''), 'Specialist') AS specialist_name,
        COALESCE(NULLIF(TRIM(a.service_type), ''), 'Session') AS session_type,
        DATE(a.start_time) AS session_date,
        TIME(a.start_time) AS session_time,
        CASE
            WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%physio%' THEN 'physio'
            WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%strength%' OR LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%conditioning%' OR LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) = 's and c' THEN 'snc'
            WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%psych%' THEN 'psych'
            ELSE ''
        END AS dept_credit_type,
        CASE
            WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%physio%' THEN GREATEST(COALESCE(pp.physio_total, 0) - COALESCE(pp.physio_used, 0), 0)
            WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%strength%' OR LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%conditioning%' OR LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) = 's and c' THEN GREATEST(COALESCE(pp.snc_total, 0) - COALESCE(pp.snc_used, 0), 0)
            WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%psych%' THEN GREATEST(COALESCE(pp.psych_total, 0) - COALESCE(pp.psych_used, 0), 0)
            ELSE 0
        END AS package_remaining_for_dept,
        COALESCE(tp.amount, tp.full_body_amount, tp.per_region_amount, 500.00) AS treatment_cost
    FROM appointments a
    INNER JOIN registrations r ON r.id = a.registration_id
    LEFT JOIN departments d ON d.id = a.department_id
    LEFT JOIN staff s ON s.staff_id = a.staff_id
    LEFT JOIN patient_packages pp
        ON pp.id = (
            SELECT p2.id
            FROM patient_packages p2
            WHERE p2.registration_id = a.registration_id
              AND LOWER(TRIM(COALESCE(p2.status, ''))) = 'active'
              AND p2.validity_end_date >= DATE(a.start_time)
            ORDER BY p2.id DESC
            LIMIT 1
        )
    LEFT JOIN treatment_prices tp
        ON (
            LOWER(TRIM(tp.treatment_name)) = LOWER(TRIM(COALESCE(a.service_type, '')))
            OR LOWER(TRIM(tp.treatment_code)) = LOWER(REPLACE(TRIM(COALESCE(a.service_type, '')), ' ', '_'))
        )
    WHERE LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'
      AND LOWER(TRIM(COALESCE(a.billing_status, 'unbilled'))) = 'unbilled'
      AND (
            pp.id IS NULL
            OR (
                CASE
                    WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%physio%' THEN GREATEST(COALESCE(pp.physio_total, 0) - COALESCE(pp.physio_used, 0), 0)
                    WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%strength%' OR LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%conditioning%' OR LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) = 's and c' THEN GREATEST(COALESCE(pp.snc_total, 0) - COALESCE(pp.snc_used, 0), 0)
                    WHEN LOWER(TRIM(COALESCE(d.name, a.service_type, ''))) LIKE '%psych%' THEN GREATEST(COALESCE(pp.psych_total, 0) - COALESCE(pp.psych_used, 0), 0)
                    ELSE 0
                END
            ) <= 0
      )
    ORDER BY a.start_time DESC, a.id DESC
"
: "
    SELECT
        a.id AS appointment_id,
        a.registration_id,
        COALESCE(r.full_name, CONCAT('Registration #', a.registration_id)) AS athlete_name,
        COALESCE(NULLIF(TRIM(d.name), ''), NULLIF(TRIM(a.service_type), ''), 'General') AS department_name,
        COALESCE(NULLIF(TRIM(s.full_name), ''), 'Specialist') AS specialist_name,
        COALESCE(NULLIF(TRIM(a.service_type), ''), 'Session') AS session_type,
        DATE(a.start_time) AS session_date,
        TIME(a.start_time) AS session_time,
        COALESCE(tp.amount, tp.full_body_amount, tp.per_region_amount, 500.00) AS treatment_cost
    FROM appointments a
    INNER JOIN registrations r ON r.id = a.registration_id
    LEFT JOIN departments d ON d.id = a.department_id
    LEFT JOIN staff s ON s.staff_id = a.staff_id
    LEFT JOIN treatment_prices tp
        ON (
            LOWER(TRIM(tp.treatment_name)) = LOWER(TRIM(COALESCE(a.service_type, '')))
            OR LOWER(TRIM(tp.treatment_code)) = LOWER(REPLACE(TRIM(COALESCE(a.service_type, '')), ' ', '_'))
        )
    WHERE LOWER(TRIM(COALESCE(a.status, ''))) = 'completed'
      AND LOWER(TRIM(COALESCE(a.billing_status, 'unbilled'))) = 'unbilled'
    ORDER BY a.start_time DESC, a.id DESC
";
$pq = null;
try {
    $pq = $conn->query($pending_unbilled_sql);
} catch (Throwable $e) {
    $pq = null;
}
while ($pq && ($row = $pq->fetch_assoc())) {
    $pending_unbilled_sessions[] = $row;
}

$preselected_athlete_id = isset($_GET['athlete_id']) ? (int)$_GET['athlete_id'] : 0;
$is_embed = isset($_GET['embed']) && (string)$_GET['embed'] === '1';
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Billing Module</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen">
    <div class="max-w-7xl mx-auto p-6 md:p-8">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
            <div>
                <h1 class="text-2xl font-black">Billing & Invoice Module</h1>
                <p class="text-slate-500 text-sm">Direct payment processing workflow for the selected person.</p>
            </div>
            <?php if (!$is_embed): ?>
                <div class="flex items-center gap-2">
                    <a href="billing.php" class="px-4 py-2 bg-white border border-slate-200 rounded-lg text-sm">Back to Billing List</a>
                </div>
            <?php endif; ?>
        </div>
        <div id="billingModuleCard" class="bg-white/90 border border-white/50 rounded-2xl shadow p-6">
            <h2 class="text-lg font-bold mb-4">Process Bill</h2>

            <form id="billingForm" class="space-y-5">
                <div>
                    <label class="block text-sm font-semibold mb-2">Athlete Name</label>
                    <input type="hidden" id="athlete_id" name="athlete_id" required value="<?php echo (int)$preselected_athlete_id; ?>">
                    <input type="text" id="athlete_name_display" readonly class="w-full bg-slate-100 border border-slate-300 rounded-lg px-3 py-2 text-slate-700" value="<?php echo $preselected_athlete_id > 0 ? ('Registration #' . (int)$preselected_athlete_id) : ''; ?>">
                </div>

                <div id="categoryBadge" class="hidden p-3 rounded-lg border text-sm font-semibold"></div>

                <div id="packagePanel" class="hidden p-4 rounded-xl border border-indigo-200 bg-indigo-50">
                    <p class="font-semibold">Selected Package from Counselling Notes</p>
                    <p class="text-sm text-slate-700 mt-1">
                        <span id="packageNameText" class="font-bold">—</span>
                    </p>
                    <p class="text-sm text-slate-700">
                        Amount payable: <span id="packageAmountText" class="font-bold">Rs. 0.00</span>
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div id="treatmentsWrap">
                        <label class="block text-sm font-semibold mb-2">Base Treatments</label>
                        <div class="flex gap-2">
                            <select id="treatment_picker" class="flex-1 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2"></select>
                            <button type="button" id="add_base_treatment_btn" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg text-sm">Add</button>
                        </div>
                        <div id="selected_base_treatments" class="mt-2 flex flex-wrap gap-2"></div>
                        <p class="text-xs text-slate-500 mt-1">Select from dropdown, click Add, and remove with ×.</p>
                    </div>
                    <div id="extraWrap" class="hidden">
                        <label class="flex items-center gap-2 text-sm font-semibold mb-2">
                            <input type="checkbox" id="extra_treatment" name="extra_treatment" value="1" class="w-4 h-4">
                            Include Extra Treatment?
                        </label>
                        <div id="extraSelectorWrap" class="hidden">
                            <div class="flex gap-2">
                                <select id="extra_treatment_picker" class="flex-1 bg-slate-50 border border-slate-300 rounded-lg px-3 py-2"></select>
                                <button type="button" id="add_extra_treatment_btn" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded-lg text-sm">Add</button>
                            </div>
                            <div id="selected_extra_treatments" class="mt-2 flex flex-wrap gap-2"></div>
                            <p id="extraSelectorHint" class="text-xs text-slate-500 mt-1">Select from dropdown, click Add, and remove with ×.</p>
                        </div>
                    </div>
                </div>

                <div id="dyesPanel" class="hidden p-4 rounded-xl border border-blue-200 bg-blue-50">
                    <p class="font-semibold">DYES Quota Status</p>
                    <p class="text-sm text-slate-600">Current session count: <span id="dyesCount" class="font-bold">0</span> / 500</p>
                    <p class="text-sm mt-1">Base session billed to <span class="font-bold">DYES</span>.</p>
                </div>

                <div id="gethnaPanel" class="hidden p-4 rounded-xl border border-purple-200 bg-purple-50">
                    <p class="font-semibold">GETHNA Mode</p>
                    <p class="text-sm text-slate-600">Base Rs. 500 billed to <span class="font-bold">GETHNA</span>.</p>
                </div>

                <!-- VIP Options (Now available for both VIP and Regular) -->
                <div id="vipDecisionPanel" class="hidden p-4 rounded-xl border border-amber-200 bg-amber-50">
                    <label class="block text-sm font-bold mb-3 text-amber-900 border-b border-amber-200 pb-2">VIP BILLING OPTIONS</label>
                    <div class="flex flex-wrap gap-6">
                        <label class="inline-flex items-center gap-2 cursor-pointer group">
                            <input type="radio" name="vip_billing_mode" value="regular" checked class="w-4 h-4 text-amber-600 focus:ring-amber-500">
                            <span class="text-sm font-semibold group-hover:text-amber-800 transition">Regular Calculation</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer group">
                            <input type="radio" name="vip_billing_mode" value="vip_pays" class="w-4 h-4 text-amber-600 focus:ring-amber-500">
                            <span class="text-sm font-semibold group-hover:text-amber-800 transition">VIP Pays (Enter Amount)</span>
                        </label>
                        <label class="inline-flex items-center gap-2 cursor-pointer group">
                            <input type="radio" name="vip_billing_mode" value="vip_not_pays" class="w-4 h-4 text-amber-600 focus:ring-amber-500">
                            <span class="text-sm font-semibold group-hover:text-amber-800 transition">VIP Not Pays (Rs. 0)</span>
                        </label>
                    </div>
                    <div id="vipCustomAmountWrap" class="hidden mt-4 pt-3 border-t border-amber-200">
                        <label class="block text-xs font-bold uppercase tracking-wider text-amber-700 mb-1">Custom Amount (Rs.)</label>
                        <input type="number" step="0.01" id="vip_custom_amount" name="vip_custom_amount" class="w-full bg-white border border-amber-300 rounded-lg px-3 py-2 text-amber-900 placeholder-amber-400 focus:ring-amber-500 focus:border-amber-500 outline-none transition" placeholder="0.00">
                        <p class="text-[10px] text-amber-600 mt-1 italic">Enter the custom amount to charge for this VIP.</p>
                    </div>
                </div>

                <div id="regularPanel" class="hidden p-4 rounded-xl border border-emerald-200 bg-emerald-50">
                    <label class="inline-flex items-center gap-2 font-semibold">
                        <input type="checkbox" id="opted_for_installment" name="opted_for_installment" value="1">
                        Opt for Installments?
                    </label>
                    <div id="installmentWrap" class="hidden mt-2">
                        <label class="block text-sm mb-1">Select No. of Installments</label>
                        <input type="number" min="2" max="24" value="2" id="number_of_installments" name="number_of_installments" class="w-40 bg-white border border-slate-300 rounded-lg px-3 py-2">
                    </div>
                </div>

                <input type="hidden" id="billing_category" name="billing_category" value="">
                <div id="splitPreview" class="hidden p-4 rounded-xl border border-slate-200 bg-slate-50 text-sm"></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label for="module_payment_mode" class="block text-sm font-semibold mb-2">Mode of payment</label>
                        <select id="module_payment_mode" name="payment_mode" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2">
                            <option value="Cash">Cash</option>
                            <option value="Online">Online</option>
                        </select>
                    </div>
                    <div id="module_utr_wrap" class="hidden">
                        <label for="module_utr_last4" class="block text-sm font-semibold mb-2">Last 4 digits of UTR No.</label>
                        <input type="text" id="module_utr_last4" name="utr_last4" inputmode="numeric" maxlength="4" pattern="[0-9]{4}" placeholder="e.g. 4821" class="w-full bg-slate-50 border border-slate-300 rounded-lg px-3 py-2">
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold">Complete payment</button>
                    <span id="saveMsg" class="text-sm text-slate-500"></span>
                </div>
            </form>
        </div>

        <div class="mt-8 bg-white/90 border border-white/50 rounded-2xl shadow p-6">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-bold">Pending Billing Queue (Pay-As-You-Go)</h2>
                    <p class="text-slate-500 text-sm">One row per completed, unbilled session where no active package credit is available for that department.</p>
                </div>
                <button type="button" id="groupInvoiceBtn" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold disabled:opacity-50" disabled>Group into Single Invoice</button>
            </div>
            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                        <tr>
                            <th class="p-3"><input type="checkbox" id="selectAllPending"></th>
                            <th class="p-3">Date</th>
                            <th class="p-3">Athlete Name</th>
                            <th class="p-3">Department / Specialist</th>
                            <th class="p-3">Session Type</th>
                            <th class="p-3 text-right">Amount Due</th>
                            <th class="p-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pending_unbilled_sessions)): ?>
                            <tr>
                                <td colspan="7" class="p-6 text-center text-slate-500">No unbilled completed sessions in pay-as-you-go queue.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($pending_unbilled_sessions as $row): ?>
                                <?php
                                    $appt_id = (int)($row['appointment_id'] ?? 0);
                                    $athlete_id = (int)($row['registration_id'] ?? 0);
                                    $session_date = trim((string)($row['session_date'] ?? ''));
                                    $session_time = trim((string)($row['session_time'] ?? ''));
                                    $date_label = $session_date !== '' ? date('M j, Y', strtotime($session_date)) : '—';
                                    $time_label = $session_time !== '' ? date('g:i A', strtotime('2000-01-01 ' . $session_time)) : '';
                                    $amount = (float)($row['treatment_cost'] ?? 0);
                                ?>
                                <tr class="border-b border-slate-100 hover:bg-slate-50 pending-session-row">
                                    <td class="p-3">
                                        <input type="checkbox" class="pending-session-checkbox" value="<?php echo $appt_id; ?>" data-athlete-id="<?php echo $athlete_id; ?>">
                                    </td>
                                    <td class="p-3 text-slate-600"><?php echo htmlspecialchars($date_label . ($time_label !== '' ? ' · ' . $time_label : '')); ?></td>
                                    <td class="p-3 font-semibold text-[#0a192f]"><?php echo htmlspecialchars((string)($row['athlete_name'] ?? '')); ?></td>
                                    <td class="p-3 text-slate-600"><?php echo htmlspecialchars((string)($row['department_name'] ?? '')); ?> / <?php echo htmlspecialchars((string)($row['specialist_name'] ?? 'Specialist')); ?></td>
                                    <td class="p-3 text-slate-600"><?php echo htmlspecialchars((string)($row['session_type'] ?? 'Session')); ?></td>
                                    <td class="p-3 text-right font-semibold text-[#0a192f]">Rs. <?php echo number_format($amount, 2); ?></td>
                                    <td class="p-3 text-right">
                                        <button type="button" class="single-invoice-btn px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded text-xs font-semibold" data-appointment-id="<?php echo $appt_id; ?>">Generate Invoice</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

<script>
(function () {
    var billingModuleCard = document.getElementById('billingModuleCard');
    var athleteSel = document.getElementById('athlete_id');
    var athleteNameDisplay = document.getElementById('athlete_name_display');
    var categoryBadge = document.getElementById('categoryBadge');
    var treatmentPicker = document.getElementById('treatment_picker');
    var addBaseTreatmentBtn = document.getElementById('add_base_treatment_btn');
    var selectedBaseWrap = document.getElementById('selected_base_treatments');
    var extraPicker = document.getElementById('extra_treatment_picker');
    var addExtraTreatmentBtn = document.getElementById('add_extra_treatment_btn');
    var selectedExtraWrap = document.getElementById('selected_extra_treatments');
    var extraSelectorWrap = document.getElementById('extraSelectorWrap');
    var extraSelectorHint = document.getElementById('extraSelectorHint');
    var extraWrap = document.getElementById('extraWrap');
    var treatmentsWrap = document.getElementById('treatmentsWrap');
    var packagePanel = document.getElementById('packagePanel');
    var packageNameText = document.getElementById('packageNameText');
    var packageAmountText = document.getElementById('packageAmountText');
    var extraCheck = document.getElementById('extra_treatment');
    var splitPreview = document.getElementById('splitPreview');
    var saveMsg = document.getElementById('saveMsg');
    var modulePaymentMode = document.getElementById('module_payment_mode');
    var moduleUtrWrap = document.getElementById('module_utr_wrap');
    var moduleUtrLast4 = document.getElementById('module_utr_last4');
    var dyesPanel = document.getElementById('dyesPanel');
    var gethnaPanel = document.getElementById('gethnaPanel');
    var vipPanel = document.getElementById('vipPanel');
    var vipDecisionPanel = document.getElementById('vipDecisionPanel');
    var vipCustomAmountWrap = document.getElementById('vipCustomAmountWrap');
    var vipCustomAmount = document.getElementById('vip_custom_amount');
    var regularPanel = document.getElementById('regularPanel');
    var installmentWrap = document.getElementById('installmentWrap');
    var installmentCheck = document.getElementById('opted_for_installment');
    var billingCategoryHidden = document.getElementById('billing_category');

    var currentCategory = '';
    var currentTreatments = [];
    var autoFillRequested = false;
    var preselectedAthleteId = <?php echo (int)$preselected_athlete_id; ?>;
    var billingEmbedMode = <?php echo $is_embed ? 'true' : 'false'; ?>;
    var currentSuggestedBaseIds = [];
    var selectedBaseIds = [];
    var selectedExtraTokens = [];
    var currentPackageDetails = null;

    function money(v) { return 'Rs. ' + (Number(v || 0).toFixed(2)); }
    function selectedValues(selectEl) {
        return Array.from(selectEl.selectedOptions || []).map(function (o) { return parseInt(o.value, 10); }).filter(Boolean);
    }
    function byIds(ids) {
        var set = {};
        ids.forEach(function (i) { set[i] = true; });
        return currentTreatments.filter(function (t) { return !!set[parseInt(t.id, 10)]; });
    }
    function sum(items) {
        return items.reduce(function (acc, item) {
            var eff = Number(item.effective_amount || 0);
            var base = Number(item.amount || 0);
            return acc + (eff > 0 ? eff : base);
        }, 0);
    }
    function displayAmount(item) {
        var eff = Number(item.effective_amount || 0);
        var base = Number(item.amount || 0);
        return eff > 0 ? eff : base;
    }
    function getTreatmentById(id) {
        var iid = parseInt(id, 10);
        for (var i = 0; i < currentTreatments.length; i++) {
            if (parseInt(currentTreatments[i].id, 10) === iid) return currentTreatments[i];
        }
        return null;
    }
    function amountByMode(t, mode) {
        if (!t) return 0;
        if (mode === 'full_body' && String(t.has_full_body_option) === '1' && Number(t.full_body_amount || 0) > 0) {
            return Number(t.full_body_amount || 0);
        }
        if (mode === 'per_region' && String(t.has_per_region_option) === '1' && Number(t.per_region_amount || 0) > 0) {
            return Number(t.per_region_amount || 0);
        }
        return Number(displayAmount(t));
    }
    function extraItemsFromSelections(tokens) {
        var out = [];
        tokens.forEach(function (token) {
            var parts = String(token || '').split('|');
            var id = parseInt(parts[0] || '0', 10);
            var mode = String(parts[1] || 'base');
            var t = getTreatmentById(id);
            if (!t) return;
            var label = t.treatment_name;
            if (mode === 'full_body') label += ' (Full Body)';
            else if (mode === 'per_region') label += ' (Per Region)';
            out.push({
                treatment_name: label,
                amount: amountByMode(t, mode),
                effective_amount: amountByMode(t, mode)
            });
        });
        return out;
    }

    function renderPanels(cat, dyesCount) {
        dyesPanel.classList.toggle('hidden', cat !== 'DYES');
        gethnaPanel.classList.toggle('hidden', cat !== 'GETHNA');

        // Show VIP options for both VIP category and Regular category (as requested).
        vipDecisionPanel.classList.toggle('hidden', cat !== 'VIP' && cat !== 'Regular');
        
        regularPanel.classList.toggle('hidden', cat !== 'Regular');
        extraWrap.classList.toggle('hidden', !(cat === 'DYES' || cat === 'GETHNA'));
        if (cat !== 'DYES' && cat !== 'GETHNA') {
            extraCheck.checked = false;
            selectedExtraTokens = [];
            renderSelectedExtraTreatments();
        }
        if (cat === 'DYES') document.getElementById('dyesCount').textContent = String(dyesCount || 0);
        
        categoryBadge.classList.remove('hidden');
        categoryBadge.className = 'p-3 rounded-lg border text-sm font-semibold border-blue-200 bg-blue-50';
        categoryBadge.textContent = 'Detected Billing Category: ' + cat;
        
        syncExtraSelectorVisibility();
        syncVipCustomAmountWrap();
    }

    function syncVipCustomAmountWrap() {
        var mode = (document.querySelector('input[name="vip_billing_mode"]:checked') || {}).value;
        vipCustomAmountWrap.classList.toggle('hidden', mode !== 'vip_pays');
        if (mode === 'vip_pays' && vipCustomAmount && vipCustomAmount.value === '') {
            // Pre-fill with current regular total if empty.
            var baseItems = byIds(selectedBaseIds);
            var extraItems = extraItemsFromSelections(selectedExtraTokens);
            var pkgAmt = currentPackageDetails ? Number(currentPackageDetails.amount || 0) : 0;
            var currentTotal = pkgAmt > 0 ? pkgAmt : (sum(baseItems) + (extraCheck.checked ? sum(extraItems) : 0));
            document.getElementById('vip_custom_amount').value = currentTotal.toFixed(2);
        }
    }

    function syncExtraSelectorVisibility() {
        if (!extraSelectorWrap) return;
        var canUseExtra = !extraWrap.classList.contains('hidden');
        var checked = !!extraCheck.checked;
        var hasOptions = (extraPicker.options || []).length > 0;
        var show = canUseExtra && checked;
        extraSelectorWrap.classList.toggle('hidden', !show);
        if (show && !hasOptions) {
            extraSelectorHint.textContent = 'No extra treatments configured in IT Billing.';
        } else if (show) {
            extraSelectorHint.textContent = 'Select from dropdown, click Add, and remove with ×.';
        }
        extraPicker.disabled = !show || !hasOptions;
    }

    function renderSelectedBaseTreatments() {
        selectedBaseWrap.innerHTML = '';
        if (!selectedBaseIds.length) {
            var empty = document.createElement('span');
            empty.className = 'text-xs text-slate-400';
            empty.textContent = 'No base treatment selected';
            selectedBaseWrap.appendChild(empty);
            return;
        }
        selectedBaseIds.forEach(function (id) {
            var t = getTreatmentById(id);
            if (!t) return;
            var chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-blue-50 border border-blue-200 text-xs text-blue-700';
            var txt = document.createElement('span');
            txt.textContent = t.treatment_name + ' (Rs. ' + Number(displayAmount(t)).toFixed(2) + ')';
            var rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'font-bold text-blue-700 hover:text-blue-900';
            rm.textContent = '×';
            rm.addEventListener('click', function () {
                selectedBaseIds = selectedBaseIds.filter(function (x) { return parseInt(x, 10) !== parseInt(id, 10); });
                renderSelectedBaseTreatments();
                renderSplitPreview();
            });
            chip.appendChild(txt);
            chip.appendChild(rm);
            selectedBaseWrap.appendChild(chip);
        });
    }
    function renderSelectedExtraTreatments() {
        selectedExtraWrap.innerHTML = '';
        if (!selectedExtraTokens.length) {
            var empty = document.createElement('span');
            empty.className = 'text-xs text-slate-400';
            empty.textContent = 'No extra treatment selected';
            selectedExtraWrap.appendChild(empty);
            return;
        }
        var items = extraItemsFromSelections(selectedExtraTokens);
        items.forEach(function (item, idx) {
            var chip = document.createElement('span');
            chip.className = 'inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-purple-50 border border-purple-200 text-xs text-purple-700';
            var txt = document.createElement('span');
            txt.textContent = item.treatment_name + ' (Rs. ' + Number(item.amount || 0).toFixed(2) + ')';
            var rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'font-bold text-purple-700 hover:text-purple-900';
            rm.textContent = '×';
            rm.addEventListener('click', function () {
                selectedExtraTokens.splice(idx, 1);
                renderSelectedExtraTreatments();
                renderSplitPreview();
            });
            chip.appendChild(txt);
            chip.appendChild(rm);
            selectedExtraWrap.appendChild(chip);
        });
    }

    function refillTreatments() {
        treatmentPicker.innerHTML = '';
        extraPicker.innerHTML = '';
        function addExtraOption(value, label) {
            var opt = document.createElement('option');
            opt.value = value;
            opt.textContent = label;
            extraPicker.appendChild(opt);
        }
        currentTreatments.forEach(function (t) {
            var isExtra = String(t.is_extra_treatment) === '1';
            if (isExtra) {
                var hasAnyMode = false;
                if (String(t.has_full_body_option) === '1' && Number(t.full_body_amount || 0) > 0) {
                    addExtraOption(
                        String(t.id) + '|full_body',
                        t.treatment_name + ' - Full Body (Rs. ' + Number(t.full_body_amount).toFixed(2) + ')'
                    );
                    hasAnyMode = true;
                }
                if (String(t.has_per_region_option) === '1' && Number(t.per_region_amount || 0) > 0) {
                    addExtraOption(
                        String(t.id) + '|per_region',
                        t.treatment_name + ' - Per Region (Rs. ' + Number(t.per_region_amount).toFixed(2) + ')'
                    );
                    hasAnyMode = true;
                }
                if (!hasAnyMode) {
                    addExtraOption(
                        String(t.id) + '|base',
                        t.treatment_name + ' (Rs. ' + Number(displayAmount(t)).toFixed(2) + ')'
                    );
                }
            } else {
                var opt = document.createElement('option');
                opt.value = t.id;
                opt.textContent = t.treatment_name + ' (Rs. ' + Number(displayAmount(t)).toFixed(2) + ')';
                treatmentPicker.appendChild(opt);
            }
        });
        // Drop stale selected ids after list reload.
        selectedBaseIds = selectedBaseIds.filter(function (id) { return !!getTreatmentById(id); });
        var validTokens = {};
        Array.from(extraPicker.options || []).forEach(function (o) { validTokens[String(o.value)] = true; });
        selectedExtraTokens = selectedExtraTokens.filter(function (t) { return !!validTokens[String(t)]; });
        renderSelectedBaseTreatments();
        renderSelectedExtraTreatments();
        syncExtraSelectorVisibility();
    }

    function clearSelection(selectEl) {
        Array.from(selectEl.options || []).forEach(function (opt) { opt.selected = false; });
    }
    function applySuggestedBaseTreatments() {
        selectedBaseIds = [];
        if (!currentSuggestedBaseIds || currentSuggestedBaseIds.length === 0) {
            renderSelectedBaseTreatments();
            return;
        }
        currentSuggestedBaseIds.forEach(function (id) {
            var t = getTreatmentById(id);
            if (t) selectedBaseIds.push(parseInt(id, 10));
        });
        renderSelectedBaseTreatments();
    }

    function autoFillDefaultsForQuickPay() {
        selectedBaseIds = [];
        renderSelectedBaseTreatments();
        selectedExtraTokens = [];
        renderSelectedExtraTreatments();
        extraCheck.checked = false;
        installmentCheck.checked = false;
        installmentWrap.classList.add('hidden');
        document.getElementById('number_of_installments').value = '2';
        var vipYes = document.querySelector('input[name="payment_applicable"][value="1"]');
        if (vipYes) vipYes.checked = true;

        // Auto-fill base treatment from visit_purpose mapping.
        applySuggestedBaseTreatments();
        syncExtraSelectorVisibility();
    }

    function applyPackageModeIfAny() {
        var hasPkg = !!(currentPackageDetails && Number(currentPackageDetails.amount || 0) > 0);
        packagePanel.classList.toggle('hidden', !hasPkg);
        treatmentsWrap.classList.toggle('hidden', hasPkg);
        if (hasPkg) {
            packageNameText.textContent = String(currentPackageDetails.label || currentPackageDetails.selected_package || 'Selected Package');
            packageAmountText.textContent = 'Rs. ' + Number(currentPackageDetails.amount || 0).toFixed(2);
            // Package billing uses fixed amount; keep treatment selections empty.
            selectedBaseIds = [];
            selectedExtraTokens = [];
            renderSelectedBaseTreatments();
            renderSelectedExtraTreatments();
            extraCheck.checked = false;
            syncExtraSelectorVisibility();
            // Package payment should always flow through Regular panel with installments option.
            currentCategory = 'Regular';
            billingCategoryHidden.value = 'Regular';
            renderPanels('Regular', 0);
        }
    }

    function renderSplitPreview() {
        if (!currentCategory) {
            splitPreview.classList.add('hidden');
            return;
        }
        var hasPkg = !!(currentPackageDetails && Number(currentPackageDetails.amount || 0) > 0);
        if (hasPkg) {
            var pAmt = Number(currentPackageDetails.amount || 0);
            var installmentsPkg = installmentCheck && installmentCheck.checked ? Math.max(1, parseInt(document.getElementById('number_of_installments').value || '1', 10)) : 1;
            var pkgHtml = '<b>Package:</b> ' + String(currentPackageDetails.label || currentPackageDetails.selected_package || 'Selected Package')
                + ' | <b>Athlete pays:</b> ' + money(pAmt);
            if (installmentsPkg > 1) pkgHtml += ' | <b>Per installment:</b> ' + money(pAmt / installmentsPkg) + ' (' + installmentsPkg + ' parts)';
            splitPreview.classList.remove('hidden');
            splitPreview.innerHTML = pkgHtml;
            return;
        }
        var baseItems = byIds(selectedBaseIds);
        var extraItems = extraItemsFromSelections(selectedExtraTokens);
        var base = sum(baseItems);
        var extra = extraCheck.checked ? sum(extraItems) : 0;
        var html = '';
        if (currentCategory === 'VIP' || currentCategory === 'Regular') {
            var mode = (document.querySelector('input[name="vip_billing_mode"]:checked') || {}).value || 'regular';
            if (mode === 'vip_not_pays') {
                splitPreview.classList.remove('hidden');
                splitPreview.innerHTML = '<b>VIP Status:</b> Payment Not Applicable | <b>Amount to charge:</b> Rs. 0.00';
                return;
            } else if (mode === 'vip_pays') {
                var custom = parseFloat(document.getElementById('vip_custom_amount').value || '0');
                splitPreview.classList.remove('hidden');
                splitPreview.innerHTML = '<b>VIP Status:</b> Payment Applicable | <b>Chargeable Amount:</b> ' + money(custom);
                return;
            }
        }
        
        if (currentCategory === 'DYES') {
            var installments = installmentCheck && installmentCheck.checked ? Math.max(1, parseInt(document.getElementById('number_of_installments').value || '1', 10)) : 1;
            var total = base + extra;
            html = '<b>Athlete pays:</b> ' + money(total);
            if (installments > 1) html += ' | <b>Per installment:</b> ' + money(total / installments) + ' (' + installments + ' parts)';
        }
        splitPreview.classList.remove('hidden');
        splitPreview.innerHTML = html;
    }

    function openBillingForAthlete(athleteId) {
        autoFillRequested = true;
        athleteSel.value = String(athleteId);
        athleteSel.dispatchEvent(new Event('change'));
        billingModuleCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    athleteSel.addEventListener('change', function () {
        var id = parseInt(athleteSel.value || '0', 10);
        if (!id) return;
        saveMsg.textContent = 'Loading category...';
        fetch('api_billing_context.php?athlete_id=' + encodeURIComponent(String(id)), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) throw new Error(data.message || 'Failed to load context');
                currentCategory = data.athlete.billing_category;
                if (athleteNameDisplay) {
                    var nm = String((data.athlete && data.athlete.full_name) || '').trim();
                    var cat = String((data.athlete && data.athlete.registration_category) || '').trim();
                    athleteNameDisplay.value = nm ? (cat ? (nm + ' (' + cat + ')') : nm) : '';
                }
                billingCategoryHidden.value = currentCategory;
                currentTreatments = data.treatments || [];
                currentSuggestedBaseIds = data.suggested_base_treatment_ids || [];
                currentPackageDetails = data.package_details || null;
                refillTreatments();
                if (autoFillRequested) {
                    autoFillDefaultsForQuickPay();
                    autoFillRequested = false;
                } else {
                    // Also auto-apply mapping when user manually changes the selected person.
                    applySuggestedBaseTreatments();
                }
                renderPanels(currentCategory, data.dyes_session_count || 0);
                applyPackageModeIfAny();
                renderSplitPreview();
                saveMsg.textContent = '';
            })
            .catch(function (e) {
                saveMsg.textContent = e.message || 'Could not load context.';
            });
    });

    if (extraCheck) extraCheck.addEventListener('change', function () {
        if (!extraCheck.checked) {
            selectedExtraTokens = [];
            renderSelectedExtraTreatments();
        }
        syncExtraSelectorVisibility();
        renderSplitPreview();
    });
    if (addBaseTreatmentBtn) {
        addBaseTreatmentBtn.addEventListener('click', function () {
            var id = parseInt((treatmentPicker && treatmentPicker.value) || '0', 10);
            if (!id) return;
            var exists = selectedBaseIds.some(function (x) { return parseInt(x, 10) === id; });
            if (!exists) selectedBaseIds.push(id);
            renderSelectedBaseTreatments();
            renderSplitPreview();
        });
    }
    if (addExtraTreatmentBtn) {
        addExtraTreatmentBtn.addEventListener('click', function () {
            var token = String((extraPicker && extraPicker.value) || '').trim();
            if (!token) return;
            var exists = selectedExtraTokens.some(function (x) { return String(x) === token; });
            if (!exists) selectedExtraTokens.push(token);
            renderSelectedExtraTreatments();
            renderSplitPreview();
        });
    }
    document.querySelectorAll('input[name="vip_billing_mode"]').forEach(function (el) { 
        el.addEventListener('change', function() {
            syncVipCustomAmountWrap();
            renderSplitPreview();
        }); 
    });
    document.getElementById('vip_custom_amount').addEventListener('input', renderSplitPreview);
    if (installmentCheck) {
        installmentCheck.addEventListener('change', function () {
            installmentWrap.classList.toggle('hidden', !installmentCheck.checked);
            renderSplitPreview();
        });
    }
    function syncModulePaymentMode() {
        if (!modulePaymentMode || !moduleUtrWrap || !moduleUtrLast4) return;
        var isOnline = String(modulePaymentMode.value || '').toLowerCase() === 'online';
        moduleUtrWrap.classList.toggle('hidden', !isOnline);
        moduleUtrLast4.required = isOnline;
        if (!isOnline) moduleUtrLast4.value = '';
    }
    if (modulePaymentMode) {
        modulePaymentMode.addEventListener('change', syncModulePaymentMode);
        syncModulePaymentMode();
    }
    document.getElementById('number_of_installments').addEventListener('input', renderSplitPreview);

    document.getElementById('billingForm').addEventListener('submit', function (e) {
        e.preventDefault();
        saveMsg.textContent = 'Completing payment...';
        if (modulePaymentMode && moduleUtrLast4 && String(modulePaymentMode.value || '').toLowerCase() === 'online') {
            var v = String(moduleUtrLast4.value || '').trim();
            if (!/^\d{4}$/.test(v)) {
                saveMsg.textContent = '';
                alert('For Online payment, please enter exactly the last 4 digits of UTR No.');
                moduleUtrLast4.focus();
                return;
            }
        }
        var fd = new FormData(e.target);
        var ids = selectedBaseIds.slice();
        var extraIds = selectedExtraTokens.slice();
        fd.set('treatment_ids', ids.join(','));
        fd.set('extra_treatment_ids', extraIds.join(','));
        if (!extraCheck.checked) fd.set('extra_treatment', '0');

        fetch('api_billing_process.php', { method: 'POST', credentials: 'same-origin', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.ok) throw new Error(data.message || 'Failed.');
                saveMsg.textContent = 'Payment completed.';
                if (billingEmbedMode) {
                    try {
                        if (window.parent && window.parent !== window) {
                            window.parent.postMessage({
                                type: 'billing_payment_completed',
                                invoice_for_tax_modal: data.invoice_for_tax_modal || null
                            }, '*');
                        }
                    } catch (e) {}
                }
            })
            .catch(function (e2) {
                saveMsg.textContent = e2.message || 'Failed to complete payment.';
            });
    });

    if (preselectedAthleteId > 0) {
        openBillingForAthlete(preselectedAthleteId);
    }

    function postGenerateInvoice(appointmentIds) {
        var fd = new FormData();
        appointmentIds.forEach(function(id) {
            fd.append('appointment_ids[]', String(id));
        });
        return fetch('ajax_generate_invoice.php', {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
        }).then(function(r) { return r.json(); });
    }

    var pendingChecks = Array.prototype.slice.call(document.querySelectorAll('.pending-session-checkbox'));
    var groupBtn = document.getElementById('groupInvoiceBtn');
    var selectAllPending = document.getElementById('selectAllPending');

    function refreshGroupButtonState() {
        if (!groupBtn) return;
        var selected = pendingChecks.filter(function(c) { return c.checked; });
        groupBtn.disabled = selected.length === 0;
    }

    pendingChecks.forEach(function(chk) {
        chk.addEventListener('change', refreshGroupButtonState);
    });
    if (selectAllPending) {
        selectAllPending.addEventListener('change', function() {
            pendingChecks.forEach(function(chk) { chk.checked = !!selectAllPending.checked; });
            refreshGroupButtonState();
        });
    }
    if (groupBtn) {
        groupBtn.addEventListener('click', function() {
            var ids = pendingChecks.filter(function(c) { return c.checked; }).map(function(c) { return c.value; });
            if (!ids.length) return;
            if (!confirm('Generate one invoice for ' + ids.length + ' selected session(s)?')) return;
            groupBtn.disabled = true;
            postGenerateInvoice(ids)
                .then(function(data) {
                    if (data && data.ok) {
                        alert('Invoice generated: ' + (data.invoice_id || '—'));
                        window.location.reload();
                    } else {
                        alert((data && data.message) ? data.message : 'Failed to generate invoice.');
                        groupBtn.disabled = false;
                    }
                })
                .catch(function() {
                    alert('Request failed.');
                    groupBtn.disabled = false;
                });
        });
    }

    Array.prototype.slice.call(document.querySelectorAll('.single-invoice-btn')).forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = btn.getAttribute('data-appointment-id') || '';
            if (!id) return;
            btn.disabled = true;
            postGenerateInvoice([id])
                .then(function(data) {
                    if (data && data.ok) {
                        alert('Invoice generated: ' + (data.invoice_id || '—'));
                        window.location.reload();
                    } else {
                        alert((data && data.message) ? data.message : 'Failed to generate invoice.');
                        btn.disabled = false;
                    }
                })
                .catch(function() {
                    alert('Request failed.');
                    btn.disabled = false;
                });
        });
    });
})();
</script>
</body>
</html>

