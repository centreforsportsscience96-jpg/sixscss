<?php
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

$currentUser = strtolower(trim((string) ($_SESSION['login_username'] ?? '')));
$sessionRole = rbac_session_effective_role();

// Payroll managers: full edit access, no publish gate.
$canEdit = in_array($currentUser, ['bennz@css.com', 'rahul@css.com', 'imaya@css.com', 'chanthani@css.com'], true);
// Admin-dashboard viewers: read-only, only for months IT has published.
$isAdminViewer = rbac_user_is_admin_equivalent($sessionRole) || in_array($sessionRole, ['Super Admin', 'Director'], true);

if (!$canEdit && !$isAdminViewer) {
    header('Location: login.html');
    exit;
}

require_once __DIR__ . '/includes/payroll_calc.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error)
    die("Database connection failed.");
$conn->query("SET time_zone = '+05:30'");

payroll_ensure_tables($conn);

$uid = (int) ($_GET['user_id'] ?? 0);
$month_str = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m');
if ($uid <= 0) {
    die('Invalid staff selected.');
}

if (!$canEdit && !payroll_is_month_published($conn, $month_str)) {
    $conn->close();
    ?>
    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Payslip Not Available</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>

    <body class="bg-slate-100 min-h-screen flex items-center justify-center p-6">
        <div class="max-w-md w-full bg-white rounded-3xl shadow-xl border border-slate-200 p-8 text-center">
            <div class="text-4xl mb-3">🔒</div>
            <h1 class="text-lg font-black text-slate-800 mb-2">Payroll Not Yet Published</h1>
            <p class="text-sm text-slate-500 mb-6">Payslips for this month haven't been published by IT yet. Please check
                back after payroll for this month is finalised.</p>
            <a href="admin_payroll.php"
                class="inline-block px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs">&larr;
                Back to Payroll</a>
        </div>
    </body>

    </html>
    <?php
    exit;
}

$month_start = $month_str . '-01';
$month_end = date('Y-m-t', strtotime($month_start));
$calc_end = min($month_end, date('Y-m-d'));
$month_label = date('F Y', strtotime($month_start));

// Staff identity
$stmt = $conn->prepare("SELECT u.id, COALESCE(up.full_name, u.full_name, u.username) AS name, u.role
    FROM users u LEFT JOIN user_profiles up ON up.user_id = u.id WHERE u.id = ?");
$stmt->bind_param('i', $uid);
$stmt->execute();
$staffRow = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$staffRow) {
    die('Staff member not found.');
}

// Employee master info
$stmt = $conn->prepare("SELECT employee_number, function_dept, designation, location, aadhaar_no, pan_no, tax_regime, date_of_joining, tds_amount FROM staff_employee_info WHERE user_id = ?");
$stmt->bind_param('i', $uid);
$stmt->execute();
$empInfo = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();
$employee_number = $empInfo['employee_number'] ?? '';
$function_dept = $empInfo['function_dept'] ?? '';
$designation = ($empInfo['designation'] ?? '') !== '' ? $empInfo['designation'] : $staffRow['role'];
$location = $empInfo['location'] ?? '';
$tax_regime = $empInfo['tax_regime'] ?? 'Regular Tax Regime';
$tds_amount = (float) ($empInfo['tds_amount'] ?? 0);

// Aadhaar No, PAN No & Date of Joining: sourced from the user's My Profile page.
// Falls back to the IT-entered staff_employee_info value only if the profile hasn't set it.
$stmt = $conn->prepare("SELECT aadhaar_number, pan_number, date_of_joining FROM user_profiles WHERE user_id = ?");
$stmt->bind_param('i', $uid);
$stmt->execute();
$profileInfo = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();
$aadhaar_no = ($profileInfo['aadhaar_number'] ?? '') !== '' ? $profileInfo['aadhaar_number'] : ($empInfo['aadhaar_no'] ?? '');
$pan_no = ($profileInfo['pan_number'] ?? '') !== '' ? $profileInfo['pan_number'] : ($empInfo['pan_no'] ?? '');
$date_of_joining = ($profileInfo['date_of_joining'] ?? '') !== '' ? $profileInfo['date_of_joining'] : ($empInfo['date_of_joining'] ?? '');

// PT setting (scoped to this payslip's month)
$stmt = $conn->prepare("SELECT deduct_pt FROM staff_salary_settings WHERE user_id = ? AND salary_month = ?");
$stmt->bind_param('is', $uid, $month_str);
$stmt->execute();
$ptRow = $stmt->get_result()->fetch_assoc();
$stmt->close();
$deductPT = $ptRow ? (int) $ptRow['deduct_pt'] : 0;

// Bank & basic pay for this month (with fallback to latest known record)
$stmt = $conn->prepare("SELECT bank_name, account_number, ifsc_code, monthly_salary FROM staff_bank_details WHERE user_id = ? AND salary_month = ?");
$stmt->bind_param('is', $uid, $month_str);
$stmt->execute();
$bankRow = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$bankRow) {
    $stmt = $conn->prepare("SELECT bank_name, account_number, ifsc_code FROM staff_bank_details WHERE user_id = ? ORDER BY salary_month DESC LIMIT 1");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $bankRow = $stmt->get_result()->fetch_assoc() ?: ['bank_name' => '', 'account_number' => '', 'ifsc_code' => ''];
    $stmt->close();
}
$bank_name = $bankRow['bank_name'] ?? '';
$account_number = $bankRow['account_number'] ?? '';
$ifsc_code = $bankRow['ifsc_code'] ?? '';

$stmt = $conn->prepare("SELECT monthly_salary FROM staff_monthly_salary WHERE user_id = ? AND salary_month = ?");
$stmt->bind_param('is', $uid, $month_str);
$stmt->execute();
$salRow = $stmt->get_result()->fetch_assoc();
$stmt->close();
$monthly_salary = (float) ($salRow['monthly_salary'] ?? 0);

// Attendance calculation (auto), with optional manual override
$holidays = payroll_get_month_holidays($conn, $month_start, $month_end);
$totalWorkingDays = payroll_count_calendar_days($month_start, $calc_end);
$calc = payroll_calc_user($conn, $uid, $month_start, $calc_end, $holidays, $totalWorkingDays, $monthly_salary);

$stmt = $conn->prepare("SELECT present_days, absent_days, paid_leave_days, note FROM staff_attendance_adjustment WHERE user_id = ? AND salary_month = ?");
$stmt->bind_param('is', $uid, $month_str);
$stmt->execute();
$adj = $stmt->get_result()->fetch_assoc();
$stmt->close();

$isAdjusted = false;
if ($adj && ($adj['present_days'] !== null || $adj['absent_days'] !== null)) {
    $isAdjusted = true;
    if ($adj['present_days'] !== null)
        $calc['present_days'] = (float) $adj['present_days'];
    if ($adj['absent_days'] !== null)
        $calc['absent_days'] = (float) $adj['absent_days'];
    if ($adj['paid_leave_days'] !== null)
        $calc['paid_leave_days'] = (float) $adj['paid_leave_days'];
    $calc['deduction_days'] = $calc['absent_days'] + $calc['upl_days'];
    $calc['deduction'] = $calc['daily_rate'] * $calc['deduction_days'];
}

$ptAmount = $deductPT ? 200.00 : 0.00;
$leaveDeduction = $calc['deduction'];
$totalDeductions = $ptAmount + $tds_amount + $leaveDeduction;
$netPay = $monthly_salary > 0 ? ($monthly_salary - $totalDeductions) : -$totalDeductions;
$amountInWords = payroll_number_to_words($netPay);

$conn->close();

function pv($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payslip – <?php echo pv($staffRow['name']); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f3f4f6;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .payslip-container {
            max-width: 210mm;
            min-height: 297mm;
            margin: 2rem auto;
            background: white;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }

        @media print {
            @page {
                size: A4 portrait;
                margin: 6mm 10mm;
            }

            html {
                font-size: 10px;
            }

            body {
                background-color: white;
            }

            .payslip-container {
                margin: 0 auto;
                box-shadow: none;
                max-width: 100%;
                height: 135mm;
                min-height: auto;
                padding: 0 !important;
                page-break-inside: avoid;
                overflow: hidden;
            }

            .no-print {
                display: none !important;
            }

            .print-filler-row {
                display: none !important;
            }

            /* Header adjustments */
            .print-header {
                display: flex !important;
                flex-direction: row !important;
                justify-content: space-between !important;
                align-items: center !important;
                padding-bottom: 0.25rem !important;
                margin-bottom: 0.25rem !important;
                border-bottom-width: 1px !important;
            }

            .print-header img {
                height: 2.25rem !important;
            }

            .print-header div.text-right {
                text-align: right !important;
                font-size: 0.75rem !important;
                line-height: 1.1 !important;
            }

            /* Title adjustments */
            .print-title {
                margin-bottom: 0.25rem !important;
                text-align: center !important;
            }

            .print-title h2 {
                font-size: 1.1rem !important;
                letter-spacing: 0.05em !important;
                margin-bottom: 0 !important;
                padding-bottom: 0 !important;
                border-bottom: none !important;
            }

            .print-title p {
                font-size: 0.75rem !important;
                margin-top: 0 !important;
            }

            /* Staff Box adjustments */
            .print-staffbox {
                padding: 0.15rem !important;
                margin-bottom: 0.25rem !important;
                background-color: #f9fafb !important;
                border-radius: 0.25rem !important;
            }

            .print-staffbox h3 {
                font-size: 0.95rem !important;
            }

            /* Grid layout adjustments (2 columns instead of mobile stack) */
            .print-grid {
                display: grid !important;
                grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
                gap: 0.15rem 1.5rem !important;
                margin-bottom: 0.25rem !important;
                font-size: 0.75rem !important;
            }

            .print-grid>div>div {
                display: grid !important;
                grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
                line-height: 1.1 !important;
            }

            .print-grid .col-span-1 {
                grid-column: span 1 / span 1 !important;
            }

            .print-grid .col-span-2 {
                grid-column: span 2 / span 2 !important;
            }

            /* Words adjustments */
            .print-words {
                margin-bottom: 0.25rem !important;
                padding-top: 0.15rem !important;
                padding-bottom: 0.15rem !important;
                font-size: 0.75rem !important;
            }

            /* Salary Box adjustments (side-by-side flexbox) */
            .print-salarybox {
                margin-bottom: 0.25rem !important;
                border-width: 1px !important;
            }

            .print-salarybox>div {
                display: flex !important;
                flex-direction: row !important;
                width: 100% !important;
            }

            .print-salarybox>div>div {
                width: 50% !important;
                display: flex !important;
                flex-direction: column !important;
            }

            .print-salarybox>div>div:first-child {
                border-right: 1px solid #1f2937 !important;
                border-bottom: none !important;
            }

            .print-salarybox>div>div:last-child {
                border-top: none !important;
            }

            .print-salarybox .px-4 {
                padding-left: 0.5rem !important;
                padding-right: 0.5rem !important;
            }

            .print-salarybox .py-2,
            .print-salarybox .py-3 {
                padding-top: 0.25rem !important;
                padding-bottom: 0.25rem !important;
            }

            .print-salarybox .text-sm {
                font-size: 0.75rem !important;
            }

            .print-salarybox .text-base,
            .print-salarybox .text-lg,
            .print-salarybox .text-xl {
                font-size: 0.85rem !important;
            }

            .print-salarybox .py-4 {
                padding-top: 0.3rem !important;
                padding-bottom: 0.3rem !important;
            }

            /* Signature Block adjustments */
            .print-signature-block {
                margin-top: 0.25rem !important;
                padding-top: 0.25rem !important;
                font-size: 0.7rem !important;
            }

            .print-signature-block p {
                margin-top: 0.1rem !important;
                margin-bottom: 0.1rem !important;
            }

            .print-signature-block .text-center {
                width: 14rem !important;
            }

            .print-signature-block .text-center p:first-child {
                margin-bottom: 1.25rem !important;
            }

            .print-signature-block p.mt-8 {
                margin-top: 0.25rem !important;
            }
        }

        .editable-trigger {
            cursor: pointer;
            border-bottom: 1px dashed #93c5fd;
            transition: background-color .15s;
        }

        .editable-trigger:hover {
            background-color: #eff6ff;
        }
    </style>
</head>

<body class="text-gray-800 antialiased">

    <!-- Toolbar -->
    <div class="max-w-[210mm] mx-auto px-4 pt-6 flex items-center justify-between no-print">
        <a href="<?php echo $canEdit ? 'it_payroll.php' : 'admin_payroll.php'; ?>?month=<?php echo pv($month_str); ?>"
            class="text-sm font-bold text-slate-600 hover:text-blue-600 flex items-center gap-1">&larr; Back to
            Payroll</a>
        <div class="flex items-center gap-2">
            <button onclick="window.print()"
                class="bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2 px-4 rounded shadow transition duration-150 ease-in-out flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                    stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                </svg>
                Print Payslip
            </button>
        </div>
    </div>

    <div class="payslip-container p-8 md:p-12 relative bg-white">

        <!-- Header -->
        <header
            class="print-header flex flex-col md:flex-row justify-between items-start border-b-2 border-gray-800 pb-6 mb-6">
            <div class="mb-4 md:mb-0 flex items-center">
                <div class="flex items-center gap-3">
                    <img src="assets/images/sixs_logo.jpeg" alt="SIXS Sports & Business Solutions Inc"
                        class="h-14 w-auto object-contain">
                    <div>
                        <h1 class="font-bold text-lg leading-tight tracking-wide text-gray-900">SIXS SPORTS</h1>
                        <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wider">Business Solutions
                            Inc</p>
                    </div>
                </div>
            </div>
            <div class="text-right text-sm text-gray-600">
                <p class="font-semibold text-gray-800">No. 503, 5th Floor Donata Marvel Apartment</p>
                <p>Gokula Extension, Sundarnagar Mattikere</p>
                <p>Bangalore</p>
                <p class="mt-1"><span class="font-medium text-gray-700">Contact:</span> +91 9731128396 / 9916509206</p>
            </div>
        </header>

        <div class="print-title text-center mb-8">
            <h2
                class="text-2xl font-bold text-gray-900 uppercase tracking-widest border-b border-gray-300 inline-block pb-1">
                Pay Slip</h2>
            <p class="text-gray-600 font-medium mt-2">For the Month of
                <span class="text-gray-900 font-bold"><?php echo pv(strtoupper($month_label)); ?></span>
            </p>
        </div>

        <div class="print-staffbox bg-gray-50 rounded-lg p-4 mb-6 border border-gray-200">
            <h3 class="text-xl font-bold text-gray-800 text-center uppercase tracking-wide">
                <?php echo pv($staffRow['name']); ?>
            </h3>
        </div>

        <!-- Employee Details Grid -->
        <div class="print-grid grid grid-cols-1 md:grid-cols-2 gap-x-8 gap-y-4 text-sm mb-4">
            <div class="space-y-2">
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Employee Number:</span>
                    <span
                        class="text-gray-900 col-span-2 font-medium"><?php echo $employee_number !== '' ? pv($employee_number) : '—'; ?></span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Function:</span>
                    <span
                        class="text-gray-900 col-span-2"><?php echo $function_dept !== '' ? pv(strtoupper($function_dept)) : '—'; ?></span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Designation:</span>
                    <span class="text-gray-900 col-span-2"><?php echo pv(strtoupper($designation)); ?></span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Location:</span>
                    <span
                        class="text-gray-900 col-span-2"><?php echo $location !== '' ? pv(strtoupper($location)) : '—'; ?></span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Bank Details:</span>
                    <span
                        class="text-gray-900 col-span-2 <?php echo $canEdit ? 'editable-trigger js-open-bank' : ''; ?>">
                        <?php echo ($bank_name !== '' || $account_number !== '') ? pv($bank_name . ($account_number ? ' - ' . $account_number : '')) : 'Not set — click to add'; ?>
                    </span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Date of Joining:</span>
                    <span
                        class="text-gray-900 col-span-2"><?php echo $date_of_joining !== '' && $date_of_joining !== null ? pv(date('d-M-Y', strtotime($date_of_joining))) : '—'; ?></span>
                </div>
            </div>

            <div class="space-y-2">
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Tax Regime:</span>
                    <span class="text-gray-900 col-span-2"><?php echo pv($tax_regime); ?></span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">Aadhaar No:</span>
                    <span
                        class="text-gray-900 col-span-2"><?php echo $aadhaar_no !== '' ? pv($aadhaar_no) : '—'; ?></span>
                </div>
                <div class="grid grid-cols-3">
                    <span class="font-semibold text-gray-600 col-span-1">PAN No:</span>
                    <span class="text-gray-900 col-span-2"><?php echo $pan_no !== '' ? pv($pan_no) : '—'; ?></span>
                </div>
                <div class="grid grid-cols-3 mt-4 pt-4 border-t border-gray-200">
                    <span class="font-semibold text-gray-600 col-span-1">Attendance:</span>
                    <span class="text-gray-900 col-span-2 font-medium">
                        Present <?php echo rtrim(rtrim(number_format($calc['present_days'], 2), '0'), '.'); ?> days
                        <?php if ($calc['paid_leave_days'] > 0): ?> · Paid Leave
                            <?php echo rtrim(rtrim(number_format($calc['paid_leave_days'], 2), '0'), '.'); ?>
                            d<?php endif; ?>
                        <?php if ($calc['absent_days'] > 0 || $calc['upl_days'] > 0): ?> · Absent/UPL
                            <?php echo rtrim(rtrim(number_format($calc['deduction_days'], 2), '0'), '.'); ?>
                            d<?php endif; ?>
                        <?php if ($isAdjusted): ?><span
                                class="text-amber-600 text-[10px] font-black uppercase ml-1 no-print">(Manually
                                Adjusted)</span><?php endif; ?>
                    </span>
                </div>
            </div>
        </div>

        <?php if ($canEdit): ?>
            <div class="flex flex-wrap gap-2 mb-6 no-print">
                <button type="button" id="btnEditEmployeeInfo"
                    class="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-lg transition">✎
                    Edit Employee Info</button>
                <button type="button" id="btnOpenBank"
                    class="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-lg transition">✎
                    Bank & Basic Pay</button>
                <button type="button" id="btnEditAttendance"
                    class="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-amber-200 bg-amber-50 text-amber-700 hover:bg-amber-100 rounded-lg transition">✎
                    Adjust Attendance</button>
                <label
                    class="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-red-200 bg-red-50 text-red-700 rounded-lg transition flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" id="ptCheckbox" class="h-3.5 w-3.5" <?php echo $deductPT ? 'checked' : ''; ?>>
                    Deduct PT (₹200)
                </label>
                <div
                    class="px-3 py-1.5 text-[10px] font-black uppercase tracking-widest border border-red-200 bg-red-50 text-red-700 rounded-lg transition flex items-center gap-2">
                    TDS ₹ <input type="number" id="tdsInput" min="0" step="0.01"
                        value="<?php echo pv(number_format($tds_amount, 2, '.', '')); ?>"
                        class="w-20 bg-white border border-red-200 rounded px-1.5 py-0.5 text-red-700 font-bold">
                    <button type="button" id="btnSaveTds" class="underline">Save</button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Salary Details -->
        <div class="print-salarybox border border-gray-800 rounded overflow-hidden mb-6">
            <div class="flex flex-col md:flex-row w-full">
                <!-- Earnings -->
                <div class="w-full md:w-1/2 flex flex-col md:border-r border-gray-800">
                    <div class="bg-gray-100 flex justify-between px-4 py-2 border-b border-gray-800">
                        <span class="font-bold text-gray-800 uppercase text-sm">Earnings</span>
                        <span class="font-bold text-gray-800 uppercase text-sm">Amount (₹)</span>
                    </div>
                    <div class="flex-grow">
                        <div class="flex justify-between px-4 py-3 border-b border-gray-200 text-sm">
                            <span class="text-gray-700">Basic Pay</span>
                            <span
                                class="text-gray-900 font-medium"><?php echo number_format($monthly_salary, 2); ?></span>
                        </div>
                        <div
                            class="print-filler-row flex justify-between px-4 py-3 border-b border-gray-200 text-sm min-h-[45px]">
                            <span></span><span></span>
                        </div>
                        <div
                            class="print-filler-row flex justify-between px-4 py-3 border-b border-gray-200 text-sm min-h-[45px]">
                            <span></span><span></span>
                        </div>
                    </div>
                    <div
                        class="bg-gray-50 flex justify-between px-4 py-3 border-t border-gray-800 font-bold text-gray-900">
                        <span>Total Earnings</span>
                        <span><?php echo number_format($monthly_salary, 2); ?></span>
                    </div>
                </div>

                <!-- Deductions -->
                <div class="w-full md:w-1/2 flex flex-col border-t border-gray-800 md:border-t-0">
                    <div class="bg-gray-100 flex justify-between px-4 py-2 border-b border-gray-800">
                        <span class="font-bold text-gray-800 uppercase text-sm">Deductions</span>
                        <span class="font-bold text-gray-800 uppercase text-sm">Amount (₹)</span>
                    </div>
                    <div class="flex-grow">
                        <div class="flex justify-between px-4 py-3 border-b border-gray-200 text-sm">
                            <span class="text-gray-700">Professional Tax</span>
                            <span class="text-gray-900 font-medium"><?php echo number_format($ptAmount, 2); ?></span>
                        </div>
                        <div class="flex justify-between px-4 py-3 border-b border-gray-200 text-sm">
                            <span class="text-gray-700">TDS</span>
                            <span class="text-gray-900 font-medium"><?php echo number_format($tds_amount, 2); ?></span>
                        </div>
                        <div class="flex justify-between px-4 py-3 border-b border-gray-200 text-sm">
                            <span class="text-gray-700">Leave / Attendance Deduction <span
                                    class="text-[9px] text-slate-400 uppercase font-bold">(auto)</span></span>
                            <span
                                class="text-gray-900 font-medium"><?php echo number_format($leaveDeduction, 2); ?></span>
                        </div>
                    </div>
                    <div
                        class="bg-gray-50 flex justify-between px-4 py-3 border-t border-gray-800 font-bold text-gray-900">
                        <span>Total Deductions</span>
                        <span><?php echo number_format($totalDeductions, 2); ?></span>
                    </div>
                </div>
            </div>

            <div class="bg-blue-50 border-t border-gray-800 flex justify-between items-center px-4 py-4 w-full">
                <span class="font-bold text-gray-800 uppercase text-lg">Net Amount</span>
                <div class="flex items-center">
                    <span class="font-bold text-gray-900 text-xl tracking-tight">₹
                        <?php echo number_format($netPay, 2); ?></span>
                </div>
            </div>
        </div>

        <div class="print-words mb-12 border-l-4 border-blue-600 pl-4 py-1 bg-gray-50">
            <span class="font-semibold text-gray-700 mr-2 text-sm uppercase">Amount (in words):</span>
            <span class="text-gray-900 italic font-medium">INR
                <?php echo pv(ucwords(strtolower($amountInWords))); ?></span>
        </div>

        <div class="print-signature-block flex flex-col items-end mt-16 pt-8 text-sm">
            <div class="text-center w-64">
                <p class="font-bold text-gray-800 mb-12">for SIXS SPORTS AND BUSINESS SOLUTION INC</p>
                <div class="border-t border-gray-400 pt-2 w-full">
                    <p class="text-gray-600 font-medium">Authorised Signatory</p>
                </div>
            </div>
            <p class="text-xs text-gray-400 mt-8 w-full text-center">This is a system generated payslip and does not
                require a physical signature.</p>
        </div>
    </div>

    <?php if ($canEdit): ?>
        <?php include __DIR__ . '/includes/bank_details_modal.php'; ?>

        <!-- Employee Info Modal -->
        <div id="empInfoModal" class="fixed inset-0 z-[100] hidden no-print" aria-modal="true" role="dialog">
            <div class="absolute inset-0 bg-black/60"></div>
            <div class="relative z-10 min-h-full flex items-center justify-center p-4">
                <div class="w-full max-w-lg rounded-3xl border border-white/50 bg-white shadow-2xl overflow-hidden">
                    <div
                        class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-slate-50 to-slate-100/50">
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-800">Edit Employee Info</h3>
                        <button type="button" id="empInfoCloseBtn"
                            class="w-8 h-8 rounded-xl flex items-center justify-center bg-white border border-slate-200 text-slate-400 hover:text-slate-800">&times;</button>
                    </div>
                    <form id="empInfoForm" class="p-6 space-y-4">
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Employee
                                    Number</label>
                                <input type="text" id="fEmployeeNumber"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                            </div>
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Function</label>
                                <input type="text" id="fFunction"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Designation</label>
                                <input type="text" id="fDesignation" placeholder="<?php echo pv($staffRow['role']); ?>"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                            </div>
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Location</label>
                                <input type="text" id="fLocation"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Tax
                                    Regime</label>
                                <select id="fTaxRegime"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                                    <option>Regular Tax Regime</option>
                                    <option>New Tax Regime</option>
                                    <option>Old Tax Regime</option>
                                </select>
                            </div>
                        </div>
                        <p class="text-[10px] text-slate-400 font-semibold leading-relaxed">Aadhaar No, PAN No &amp; Date of
                            Joining are pulled automatically from the staff member's My Profile page and can't be edited
                            here.</p>
                        <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2.5">
                            <button type="button" id="empInfoCancelBtn"
                                class="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-500 rounded-xl font-bold text-xs">Cancel</button>
                            <button type="submit"
                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs">Save</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Attendance Adjustment Modal -->
        <div id="attAdjModal" class="fixed inset-0 z-[100] hidden no-print" aria-modal="true" role="dialog">
            <div class="absolute inset-0 bg-black/60"></div>
            <div class="relative z-10 min-h-full flex items-center justify-center p-4">
                <div class="w-full max-w-md rounded-3xl border border-white/50 bg-white shadow-2xl overflow-hidden">
                    <div
                        class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-slate-50 to-slate-100/50">
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-800">Adjust Attendance</h3>
                        <button type="button" id="attAdjCloseBtn"
                            class="w-8 h-8 rounded-xl flex items-center justify-center bg-white border border-slate-200 text-slate-400 hover:text-slate-800">&times;</button>
                    </div>
                    <form id="attAdjForm" class="p-6 space-y-4">
                        <p class="text-xs text-slate-500 leading-relaxed">Overrides the auto-calculated attendance for
                            <?php echo pv($month_label); ?> only. Leave a field blank to keep it auto-calculated.
                        </p>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Present
                                    Days</label>
                                <input type="number" step="0.5" id="fPresentDays"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                            </div>
                            <div>
                                <label
                                    class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Absent
                                    Days (Deducted)</label>
                                <input type="number" step="0.5" id="fAbsentDays"
                                    class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Paid
                                Leave Days</label>
                            <input type="number" step="0.5" id="fPaidLeaveDays"
                                class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                        </div>
                        <div>
                            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Note
                                (reason for override)</label>
                            <input type="text" id="fAdjNote"
                                class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl">
                        </div>
                        <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-2.5">
                            <button type="button" id="btnClearAdj"
                                class="px-4 py-2 border border-red-200 bg-red-50 hover:bg-red-100 text-red-600 rounded-xl font-bold text-xs">Clear
                                Override</button>
                            <div class="flex gap-2.5">
                                <button type="button" id="attAdjCancelBtn"
                                    class="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-500 rounded-xl font-bold text-xs">Cancel</button>
                                <button type="submit"
                                    class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs">Save</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div id="toast"
            class="fixed bottom-6 right-6 z-50 hidden px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all no-print">
        </div>

        <script>
            var UID = <?php echo (int) $uid; ?>;
            var MONTH = '<?php echo pv($month_str); ?>';
            var UNAME = '<?php echo addslashes($staffRow['name']); ?>';

            function showToast(msg, ok) {
                var t = document.getElementById('toast');
                t.textContent = msg;
                t.className = 'fixed bottom-6 right-6 z-50 px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-xl border transition-all no-print ' +
                    (ok ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-red-50 text-red-700 border-red-200');
                t.classList.remove('hidden');
                setTimeout(function () { t.classList.add('hidden'); }, 2500);
            }
            function reloadSoon() { setTimeout(function () { window.location.reload(); }, 600); }

            // Bank & Basic Pay
            document.getElementById('btnOpenBank').addEventListener('click', function () { openBankDetailsModal(UID, UNAME, MONTH); });
            var bankTrigger = document.querySelector('.js-open-bank');
            if (bankTrigger) bankTrigger.addEventListener('click', function () { openBankDetailsModal(UID, UNAME, MONTH); });

            // PT checkbox
            document.getElementById('ptCheckbox').addEventListener('change', function (e) {
                var fd = new FormData();
                fd.append('action', 'save_pt');
                fd.append('user_id', UID);
                fd.append('deduct_pt', e.target.checked ? 1 : 0);
                fd.append('salary_month', MONTH);
                fetch('ajax_payslip_admin.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d.ok) { showToast('PT setting saved', true); reloadSoon(); }
                    else { e.target.checked = !e.target.checked; showToast('Failed to save', false); }
                });
            });

            // TDS
            document.getElementById('btnSaveTds').addEventListener('click', function () {
                var fd = new FormData();
                fd.append('action', 'save_tds');
                fd.append('user_id', UID);
                fd.append('tds_amount', document.getElementById('tdsInput').value || 0);
                fetch('ajax_payslip_admin.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d.ok) { showToast('TDS saved', true); reloadSoon(); } else { showToast('Failed to save', false); }
                });
            });

            // Employee Info Modal
            var empModal = document.getElementById('empInfoModal');
            function openEmpModal() {
                empModal.classList.remove('hidden');
                fetch('ajax_payslip_admin.php?action=get_employee_info&user_id=' + UID).then(function (r) { return r.json(); }).then(function (d) {
                    if (!d.ok) return;
                    var v = d.data || {};
                    document.getElementById('fEmployeeNumber').value = v.employee_number || '';
                    document.getElementById('fFunction').value = v.function_dept || '';
                    document.getElementById('fDesignation').value = v.designation || '';
                    document.getElementById('fLocation').value = v.location || '';
                    document.getElementById('fTaxRegime').value = v.tax_regime || 'Regular Tax Regime';
                });
            }
            document.getElementById('btnEditEmployeeInfo').addEventListener('click', openEmpModal);
            document.getElementById('empInfoCloseBtn').addEventListener('click', function () { empModal.classList.add('hidden'); });
            document.getElementById('empInfoCancelBtn').addEventListener('click', function () { empModal.classList.add('hidden'); });
            document.getElementById('empInfoForm').addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData();
                fd.append('action', 'save_employee_info');
                fd.append('user_id', UID);
                fd.append('employee_number', document.getElementById('fEmployeeNumber').value.trim());
                fd.append('function_dept', document.getElementById('fFunction').value.trim());
                fd.append('designation', document.getElementById('fDesignation').value.trim());
                fd.append('location', document.getElementById('fLocation').value.trim());
                fd.append('tax_regime', document.getElementById('fTaxRegime').value);
                fetch('ajax_payslip_admin.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d.ok) { showToast('Employee info saved', true); reloadSoon(); } else { showToast('Failed to save', false); }
                });
            });

            // Attendance Adjustment Modal
            var attModal = document.getElementById('attAdjModal');
            function openAttModal() {
                attModal.classList.remove('hidden');
                fetch('ajax_payslip_admin.php?action=get_attendance_adjustment&user_id=' + UID + '&salary_month=' + MONTH).then(function (r) { return r.json(); }).then(function (d) {
                    if (!d.ok) return;
                    var v = d.data || {};
                    document.getElementById('fPresentDays').value = v.present_days !== undefined && v.present_days !== null ? v.present_days : '';
                    document.getElementById('fAbsentDays').value = v.absent_days !== undefined && v.absent_days !== null ? v.absent_days : '';
                    document.getElementById('fPaidLeaveDays').value = v.paid_leave_days !== undefined && v.paid_leave_days !== null ? v.paid_leave_days : '';
                    document.getElementById('fAdjNote').value = v.note || '';
                });
            }
            document.getElementById('btnEditAttendance').addEventListener('click', openAttModal);
            document.getElementById('attAdjCloseBtn').addEventListener('click', function () { attModal.classList.add('hidden'); });
            document.getElementById('attAdjCancelBtn').addEventListener('click', function () { attModal.classList.add('hidden'); });
            document.getElementById('attAdjForm').addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData();
                fd.append('action', 'save_attendance_adjustment');
                fd.append('user_id', UID);
                fd.append('salary_month', MONTH);
                fd.append('present_days', document.getElementById('fPresentDays').value);
                fd.append('absent_days', document.getElementById('fAbsentDays').value);
                fd.append('paid_leave_days', document.getElementById('fPaidLeaveDays').value);
                fd.append('note', document.getElementById('fAdjNote').value.trim());
                fetch('ajax_payslip_admin.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d.ok) { showToast('Attendance override saved', true); reloadSoon(); } else { showToast('Failed to save', false); }
                });
            });
            document.getElementById('btnClearAdj').addEventListener('click', function () {
                var fd = new FormData();
                fd.append('action', 'clear_attendance_adjustment');
                fd.append('user_id', UID);
                fd.append('salary_month', MONTH);
                fetch('ajax_payslip_admin.php', { method: 'POST', body: fd }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d.ok) { showToast('Override cleared', true); reloadSoon(); } else { showToast('Failed to clear', false); }
                });
            });
        </script>
    <?php endif; ?>
</body>

</html>