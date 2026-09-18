<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/biomech_module.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

// __debug=1 only enables on-page error output for logged-in IT Support / Super Admin — previously this
// query flag alone was enough for ANY visitor (even unauthenticated) to get full exception details.
$debug_mode = ((string)($_GET['__debug'] ?? '') === '1')
    && !empty($_SESSION['is_logged_in'])
    && function_exists('rbac_session_has_it_console_access')
    && rbac_session_has_it_console_access();
// Always capture fatal errors to a log file (many servers hide PHP errors, resulting in opaque HTTP 500).
// If __debug=1 is provided (and the caller is IT Support/Super Admin), also print the fatal details to the browser.
ini_set('log_errors', '1');
error_reporting(E_ALL);
register_shutdown_function(function () use ($debug_mode) {
    $err = error_get_last();
    if (!$err || !in_array((int)$err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $msg = (string)($err['message'] ?? '');
    $file = (string)($err['file'] ?? '');
    $line = (string)($err['line'] ?? '');

    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $logFile = $logDir . '/biomech_testing_fatal.log';
    $stamp = date('Y-m-d H:i:s');
    @error_log("[$stamp] $uri | $msg | $file:$line\n", 3, $logFile);

    if ($debug_mode) {
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "\n[FATAL] " . $msg . "\n";
        echo "[FILE] " . $file . ":" . $line . "\n";
        echo "[LOG] " . $logFile . "\n";
    }
});

set_exception_handler(function (\Throwable $e) use ($debug_mode) {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $logFile = $logDir . '/biomech_testing_fatal.log';
    $stamp = date('Y-m-d H:i:s');
    $trace = $e->getTraceAsString();
    @error_log("[$stamp] EXCEPTION $uri | " . $e->getMessage() . " | " . $e->getFile() . ':' . $e->getLine() . "\n" . $trace . "\n", 3, $logFile);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    if ($debug_mode) {
        echo "[EXCEPTION] " . $e->getMessage() . "\n[FILE] " . $e->getFile() . ':' . $e->getLine() . "\n[LOG] " . $logFile . "\n";
    } else {
        echo "Server error. Open this URL with &__debug=1 for details, or check logs/biomech_testing_fatal.log on the server.\n";
    }
    exit(1);
});

if ($debug_mode) {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
}

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? $_POST['registration_id'] ?? 0);
$appointment_id = (int)($_GET['appointment_id'] ?? $_POST['appointment_id'] ?? 0);
$requested_department_id = (int)($_GET['department_id'] ?? $_POST['department_id'] ?? 0);
$source = trim((string)($_GET['source'] ?? $_POST['source'] ?? 'dashboard'));
if ($registration_id <= 0) {
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
if (!function_exists('biomech_resolve_specialist')) {
    $conn->close();
    http_response_code(500);
    echo $debug_mode
        ? "Biomech module functions are unavailable (biomech_resolve_specialist missing)."
        : "Server module error.";
    exit;
}
if (function_exists('biomech_ensure_tables')) {
    biomech_ensure_tables($conn);
}
if (function_exists('biomech_ensure_runner_assessments_invalidation_columns')) {
    biomech_ensure_runner_assessments_invalidation_columns($conn);
}
if (function_exists('biomech_seed_catalog')) {
    biomech_seed_catalog($conn);
}
if (function_exists('biomech_refresh_followup_flags')) {
    biomech_refresh_followup_flags($conn);
}
dept_session_backfill_existing_departments($conn);

function biomech_prepare_or_fail(mysqli $conn, bool $debug_mode, string $sql): mysqli_stmt
{
    try {
        $stmt = $conn->prepare($sql);
    } catch (\Throwable $e) {
        $message = 'Database prepare failed: ' . $e->getMessage();
        $conn->close();
        http_response_code(500);
        echo $debug_mode ? $message : 'Server database error.';
        exit;
    }
    if (!$stmt) {
        $message = 'Database prepare failed: ' . $conn->error;
        $conn->close();
        http_response_code(500);
        echo $debug_mode ? $message : 'Server database error.';
        exit;
    }
    return $stmt;
}

/**
 * Fetch associative rows without requiring mysqlnd (mysqli_stmt::get_result()).
 * Returns null when no row exists.
 */
function biomech_stmt_fetch_assoc(mysqli_stmt $stmt): ?array
{
    if (method_exists($stmt, 'get_result')) {
        $res = @$stmt->get_result();
        if ($res instanceof mysqli_result) {
            return $res->fetch_assoc() ?: null;
        }
    }

    $meta = $stmt->result_metadata();
    if (!$meta) {
        return null;
    }
    $row = [];
    $bind = [];
    while ($field = $meta->fetch_field()) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }
    $meta->free();
    if (!empty($bind)) {
        @call_user_func_array([$stmt, 'bind_result'], $bind);
    }
    // Ensure results are buffered so fetch works reliably.
    @$stmt->store_result();
    if (!$stmt->fetch()) {
        return null;
    }
    $out = [];
    foreach ($row as $k => $v) {
        $out[$k] = $v;
    }
    return $out;
}

/**
 * Fetch all rows as associative arrays without mysqlnd.
 */
function biomech_stmt_fetch_all(mysqli_stmt $stmt): array
{
    if (method_exists($stmt, 'get_result')) {
        $res = @$stmt->get_result();
        if ($res instanceof mysqli_result) {
            return $res->fetch_all(MYSQLI_ASSOC) ?: [];
        }
    }

    $meta = $stmt->result_metadata();
    if (!$meta) {
        return [];
    }
    $row = [];
    $bind = [];
    while ($field = $meta->fetch_field()) {
        $row[$field->name] = null;
        $bind[] = &$row[$field->name];
    }
    $meta->free();
    if (!empty($bind)) {
        @call_user_func_array([$stmt, 'bind_result'], $bind);
    }
    @$stmt->store_result();
    $rows = [];
    while ($stmt->fetch()) {
        $out = [];
        foreach ($row as $k => $v) {
            $out[$k] = $v;
        }
        $rows[] = $out;
    }
    return $rows;
}

$spec = biomech_resolve_specialist($conn, $user_id);
if (!$spec) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}
$staff_id = (int)$spec['staff_id'];
$spec_name = (string)$spec['full_name'];
$dept = strtolower(trim((string)$spec['dept_name']));
$is_biomech = dept_session_kind_matches_name('biomech', $dept);
foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
    if (dept_session_kind_matches_name('biomech', (string) ($mapped_department['name'] ?? ''))) {
        $is_biomech = true;
        break;
    }
}
if (!$is_biomech) {
    if ($registration_id > 0) {
        foreach (dept_session_get_staff_mapped_departments($conn, $staff_id) as $mapped_department) {
            $mapped_dept_id = (int)($mapped_department['id'] ?? 0);
            $mapped_dept_name = (string)($mapped_department['name'] ?? '');
            if (
                $mapped_dept_id > 0
                && !dept_session_kind_matches_name('biomech', $mapped_dept_name)
                && (
                    dept_session_kind_matches_name('psych', $mapped_dept_name)
                    || dept_session_kind_matches_name('physio', $mapped_dept_name)
                    || dept_session_kind_matches_name('snc', $mapped_dept_name)
                )
            ) {
                $target = dept_session_report_url_for_department($conn, $registration_id, $mapped_dept_name, $appointment_id, $mapped_dept_id, 'dashboard');
                $conn->close();
                header('Location: ' . $target);
                exit;
            }
        }
        if (dept_session_kind_matches_name('psych', $dept)) {
            [$psych_dept_id, $psych_dept_name] = dept_session_department_by_kind($conn, 'psych');
            $target = dept_session_report_url_for_department($conn, $registration_id, $psych_dept_name !== '' ? $psych_dept_name : $dept, $appointment_id, $psych_dept_id, 'dashboard');
            $conn->close();
            header('Location: ' . $target);
            exit;
        }
        if (dept_session_kind_matches_name('physio', $dept)) {
            [$physio_dept_id, $physio_dept_name] = dept_session_department_by_kind($conn, 'physio');
            $target = dept_session_report_url_for_department($conn, $registration_id, $physio_dept_name !== '' ? $physio_dept_name : $dept, $appointment_id, $physio_dept_id, 'dashboard');
            $conn->close();
            header('Location: ' . $target);
            exit;
        }
        if (dept_session_kind_matches_name('snc', $dept)) {
            [$snc_dept_id, $snc_dept_name] = dept_session_department_by_kind($conn, 'snc');
            $target = dept_session_report_url_for_department($conn, $registration_id, $snc_dept_name !== '' ? $snc_dept_name : $dept, $appointment_id, $snc_dept_id, 'dashboard');
            $conn->close();
            header('Location: ' . $target);
            exit;
        }
    }
    $conn->close();
    http_response_code(403);
    echo "Access denied: This module is only for Biomechanics specialists.";
    exit;
}

if ($requested_department_id <= 0) {
    $staff_biomech_dept_id = 0;
    if (function_exists('dept_session_staff_department_by_kind')) {
        [$staff_biomech_dept_id] = dept_session_staff_department_by_kind($conn, $staff_id, 'biomech');
    }
    if ((int)$staff_biomech_dept_id > 0) {
        $requested_department_id = (int)$staff_biomech_dept_id;
    } else {
        [$biomech_dept_id] = dept_session_department_by_kind($conn, 'biomech');
        $requested_department_id = (int)$biomech_dept_id;
    }
}

if ($appointment_id <= 0) {
    $appointment_id = dept_session_find_appointment_id($conn, $registration_id, $staff_id, '', '', $requested_department_id);
}
// Prefer immutable appointment/session records; keep a narrow active-allotment fallback for legacy rows.
$session_department_id = 0;
$session_department_name = '';
$ok_session = false;
if ($appointment_id > 0 && function_exists('dept_session_authorize_appointment_kind')) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_appointment_kind($conn, $appointment_id, $staff_id, 'biomech');
}
if (!$ok_session && function_exists('dept_session_authorize_allocation_history_kind')) {
    [$ok_session, $session_department_id, $session_department_name] = dept_session_authorize_allocation_history_kind($conn, $registration_id, $staff_id, 'biomech', $requested_department_id);
}
if (!$ok_session && function_exists('dept_session_authorize_history_kind')) {
    [$ok_history, $history_dept_id, $history_dept_name] = dept_session_authorize_history_kind($conn, $registration_id, $staff_id, 'biomech', $requested_department_id);
    if ($ok_history) {
        $ok_session = true;
        $session_department_id = (int)$history_dept_id;
        $session_department_name = (string)$history_dept_name;
    }
}
if (!$ok_session && function_exists('dept_session_resolve_department')) {
    [$legacy_dept_id, $legacy_dept_name] = dept_session_resolve_department($conn, $registration_id, $staff_id, $appointment_id, '', $requested_department_id);
    if ((int)$legacy_dept_id > 0 && dept_session_kind_matches_name('biomech', (string)$legacy_dept_name)) {
        $ok_session = true;
        $session_department_id = (int)$legacy_dept_id;
        $session_department_name = (string)$legacy_dept_name;
    }
}
if (!$ok_session) {
    $conn->close();
    http_response_code(403);
    echo "Access denied: this session is not assigned under Biomechanics.";
    exit;
}

$ath = null;
$sa = biomech_prepare_or_fail($conn, $debug_mode, "SELECT * FROM registrations WHERE id = ? LIMIT 1");
$sa->bind_param("i", $registration_id);
$sa->execute();
$ath = biomech_stmt_fetch_assoc($sa) ?: null;
$sa->close();
if (!$ath) {
    $conn->close();
    header("Location: specialist_dashboard.php#specialist");
    exit;
}

$case = null;
$cs = biomech_prepare_or_fail($conn, $debug_mode, "SELECT * FROM biomech_cases WHERE athlete_id = ? AND specialist_id = ? AND status != 'Completed' ORDER BY created_at DESC LIMIT 1");
$cs->bind_param("ii", $registration_id, $staff_id);
$cs->execute();
$case = biomech_stmt_fetch_assoc($cs) ?: null;
$cs->close();
if (!$case) {
    $tracking = 3;
    $ins = biomech_prepare_or_fail($conn, $debug_mode, "INSERT INTO biomech_cases (athlete_id, specialist_id, tracking_interval_months, status) VALUES (?, ?, ?, 'Testing')");
    $ins->bind_param("iii", $registration_id, $staff_id, $tracking);
    $ins->execute();
    $case_id = (int)$conn->insert_id;
    $ins->close();
    $case = ['id' => $case_id, 'status' => 'Testing', 'tracking_interval_months' => $tracking];
}
$case_id = (int)$case['id'];
$msg = '';
$err = '';
$generated_running_assessment_url = '';
$generated_demographic_assessment_url = '';

if (!function_exists('biomech_build_running_assessment_url')) {
    function biomech_build_running_assessment_url(string $token): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $pathPrefix = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php'))), '/.');
        $relativePath = ($pathPrefix !== '' ? $pathPrefix : '') . '/biomech_runner_assessment.php';
        $query = '?token=' . urlencode($token);

        if ($host !== '') {
            return $scheme . '://' . $host . $relativePath . $query;
        }

        return $relativePath . $query;
    }
}

if (!function_exists('biomech_build_demographic_assessment_url')) {
    function biomech_build_demographic_assessment_url(string $token): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $pathPrefix = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php'))), '/.');
        $relativePath = ($pathPrefix !== '' ? $pathPrefix : '') . '/biomech_demographic_form.php';
        $query = '?token=' . urlencode($token);

        if ($host !== '') {
            return $scheme . '://' . $host . $relativePath . $query;
        }

        return $relativePath . $query;
    }
}

if (!function_exists('biomech_user_can_resend_assessment_form')) {
    function biomech_user_can_resend_assessment_form(mysqli $conn, int $user_id): bool
    {
        $effective_role = function_exists('rbac_session_effective_role') ? rbac_session_effective_role() : (string)($_SESSION['role'] ?? '');
        if (function_exists('rbac_user_is_admin_equivalent') && rbac_user_is_admin_equivalent($effective_role)) {
            return true;
        }
        if (in_array($effective_role, ['Super Admin', 'Director'], true)) {
            return true;
        }
        if ($user_id <= 0) {
            return false;
        }

        $perm = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name IN ('internship_coordinator', 'intercoordinator') LIMIT 1");
        return $perm && $perm->num_rows > 0;
    }
}

$can_resend_assessment_form = biomech_user_can_resend_assessment_form($conn, $user_id);

function biomech_external_upload_tests(): array
{
    return [
        'Balance' => [
            'Single Leg Balance Test',
            'Y Balance Test',
            'Star Excursion Balance Test',
        ],
        'Power' => [
            'Countermovement Jump',
            'Squat Jump',
            'Drop Jump',
            'Single Leg Countermovement Jump',
            'Single Leg Squat Jump',
            'Single Leg Drop Jump',
        ],
        'Strength' => [
            'Handheld Dynamometer',
            'Isokinetic Dynamometer',
        ],
        'Movement Analysis' => [
            'Movement Analysis',
        ],
    ];
}

function biomech_external_upload_flat_tests(): array
{
    $out = [];
    foreach (biomech_external_upload_tests() as $tests) {
        foreach ($tests as $test) {
            $out[] = $test;
        }
    }
    return $out;
}

function biomech_external_upload_public_href(string $path): string
{
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    $path = ltrim($path, '/');
    $dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php');
    $dir = rtrim(str_replace('\\', '/', (string)$dir), '/');
    return ($dir === '' || $dir === '.') ? '/' . $path : $dir . '/' . $path;
}

function biomech_external_upload_delete_file(string $relative_path): void
{
    $relative_path = ltrim(str_replace('\\', '/', trim($relative_path)), '/');
    if ($relative_path === '' || strpos($relative_path, 'uploads/biomech_external/') !== 0) {
        return;
    }
    $base = realpath(__DIR__ . '/uploads/biomech_external');
    $target = realpath(__DIR__ . '/' . $relative_path);
    if ($base && $target && strpos($target, $base) === 0 && is_file($target)) {
        @unlink($target);
    }
}

function biomech_demographic_fields(): array
{
    return [
        'Demographics' => [
            ['name', 'Name', 'text'],
            ['age', 'Age', 'number'],
            ['dob', 'Date of Birth (DOB)', 'date'],
            ['gender', 'Gender', 'select', ['Male', 'Female', 'Other', 'Prefer not to say']],
            ['sport', 'Sport', 'text'],
            ['event', 'Event', 'text'],
            ['dominant_hand', 'Dominant Hand', 'select', ['Right', 'Left', 'Ambidextrous']],
            ['dominant_leg', 'Dominant Leg', 'select', ['Right', 'Left', 'Both']],
            ['date_of_assessment', 'Date of Assessment', 'date'],
        ],
        'Sport History' => [
            ['events', 'Events', 'text'],
            ['duration_playing_sport_years', 'Duration of Playing Sport (in years)', 'number'],
            ['personal_best_time', 'Personal Best Time (mm:ss format)', 'text'],
            ['weight_at_personal_best', 'Weight at Personal Best', 'number'],
            ['personal_goals', 'Personal Goals', 'textarea'],
        ],
        'Training History' => [
            ['training_season', 'Training Season', 'select', ['Off-season', 'Pre-season', 'In-season']],
            ['training_frequency_days_per_week', 'Training Frequency (Number of days per week)', 'number'],
            ['training_volume_hours_per_day', 'Training Volume (Hours per day)', 'number'],
            ['training_intensity_rpe', 'Training Intensity (RPE scale)', 'number'],
            ['training_type', 'Training Type', 'text'],
        ],
        'Injury History' => [
            ['injury_details', 'Injury Details', 'textarea'],
            ['injury_type', 'Injury Type', 'text'],
            ['affected_area', 'Affected Area', 'text'],
            ['date_of_injury', 'Date of Injury', 'date'],
            ['recovery_status', 'Recovery Status', 'select', ['Recovered', 'In rehabilitation', 'Ongoing', 'Recurring']],
            ['rehabilitation_details', 'Rehabilitation Details', 'textarea'],
        ],
    ];
}

function biomech_age_from_dob(string $dob): string
{
    if ($dob === '') {
        return '';
    }
    try {
        $birth = new DateTime($dob);
        return (string)$birth->diff(new DateTime('today'))->y;
    } catch (\Throwable $e) {
        return '';
    }
}

function biomech_testing_normalize_name(string $name): string
{
    $name = strtolower(trim($name));
    $name = preg_replace('/\([^)]*\)/', '', $name);
    $name = preg_replace('/[^a-z0-9]+/', ' ', (string)$name);
    return trim((string)$name);
}

function biomech_testing_normalize_unit(string $unit): string
{
    $unit = strtolower(trim($unit));
    $unit = str_replace([' ', '²'], ['', '2'], $unit);
    $map = [
        's' => 'sec',
        'secs' => 'sec',
        'second' => 'sec',
        'seconds' => 'sec',
        'mtr' => 'm',
        'meter' => 'm',
        'meters' => 'm',
        'metre' => 'm',
        'metres' => 'm',
        'kg/m^2' => 'kg/m2',
        'kg/m²' => 'kg/m2',
        'percent' => '%',
        'percentage' => '%',
        'degree' => 'deg',
        'degrees' => 'deg',
        'counts' => 'count',
        'reps' => 'count',
        'rep' => 'count',
        'mins' => 'min',
        'minute' => 'min',
        'minutes' => 'min',
    ];
    return $map[$unit] ?? $unit;
}

function biomech_testing_unit_conversion_factor(string $from_unit, string $to_unit): ?float
{
    $from = biomech_testing_normalize_unit($from_unit);
    $to = biomech_testing_normalize_unit($to_unit);
    if ($from === '' || $to === '' || $from === $to) {
        return 1.0;
    }
    $key = $from . '>' . $to;
    $factors = [
        'cm>m' => 0.01,
        'm>cm' => 100.0,
        'sec>min' => 1 / 60,
        'min>sec' => 60.0,
    ];
    return $factors[$key] ?? null;
}

function biomech_testing_strict_number(string $value): ?float
{
    $value = trim(str_replace(',', '', $value));
    if ($value === '' || !preg_match('/^-?(?:\d+|\d*\.\d+)$/', $value)) {
        return null;
    }
    return (float)$value;
}

function biomech_testing_benchmark_aliases(string $test_name): array
{
    $key = biomech_testing_normalize_name($test_name);
    $aliases = [
        'broad jump' => ['broad jump'],
        'med ball throw' => ['med ball throw', 'seated med ball throw'],
        'seated med ball throw' => ['med ball throw', 'seated med ball throw'],
        '30m sprint' => ['30m sprint'],
        't test' => ['t test', 't test agility'],
        't test agility' => ['t test', 't test agility'],
        'pushups' => ['pushups', 'push ups'],
        'push ups' => ['pushups', 'push ups'],
        'grip strength' => ['grip strength', 'hand grip'],
        'hand grip' => ['grip strength', 'hand grip'],
    ];
    return $aliases[$key] ?? [$key];
}

function biomech_testing_load_benchmarks(mysqli $conn): array
{
    $rows = [];
    $br = $conn->query("SELECT category, test_name, min_age, max_age, gender, direction, excellent_min, excellent_max, excellent_label, good_min, good_max, good_label, average_min, average_max, average_label, poor_label, interpretation_excellent, interpretation_good, interpretation_average, interpretation_poor, unit, reference_source FROM biomech_benchmarks WHERE is_active = 1 ORDER BY category, test_name, COALESCE(min_age, 0)");
    while ($br && ($r = $br->fetch_assoc())) {
        $rows[] = $r;
    }
    return $rows;
}

function biomech_testing_find_benchmark_rows(array $benchmark_rows, array $meta): array
{
    $catalog_category = strtolower(trim((string)($meta['category'] ?? '')));
    $catalog_unit = (string)($meta['unit'] ?? '');
    $aliases = biomech_testing_benchmark_aliases((string)($meta['test_name'] ?? ''));
    $matches = [];
    foreach ($benchmark_rows as $row) {
        $benchmark_name = biomech_testing_normalize_name((string)($row['test_name'] ?? ''));
        if (!in_array($benchmark_name, $aliases, true)) {
            continue;
        }
        $benchmark_category = strtolower(trim((string)($row['category'] ?? '')));
        if ($catalog_category !== '' && $benchmark_category !== '' && $catalog_category !== $benchmark_category) {
            continue;
        }
        $factor = biomech_testing_unit_conversion_factor($catalog_unit, (string)($row['unit'] ?? ''));
        if ($factor === null) {
            continue;
        }
        $row['_unit_factor'] = $factor;
        $matches[] = $row;
    }
    return $matches;
}

function biomech_testing_has_incompatible_benchmark_unit(array $benchmark_rows, array $meta): bool
{
    $catalog_category = strtolower(trim((string)($meta['category'] ?? '')));
    $catalog_unit = (string)($meta['unit'] ?? '');
    $aliases = biomech_testing_benchmark_aliases((string)($meta['test_name'] ?? ''));
    foreach ($benchmark_rows as $row) {
        $benchmark_name = biomech_testing_normalize_name((string)($row['test_name'] ?? ''));
        if (!in_array($benchmark_name, $aliases, true)) {
            continue;
        }
        $benchmark_category = strtolower(trim((string)($row['category'] ?? '')));
        if ($catalog_category !== '' && $benchmark_category !== '' && $catalog_category !== $benchmark_category) {
            continue;
        }
        if (biomech_testing_unit_conversion_factor($catalog_unit, (string)($row['unit'] ?? '')) === null) {
            return true;
        }
    }
    return false;
}

function biomech_testing_pick_benchmark_row(array $benchmark_rows, array $meta, ?string $gender = null, ?int $age = null): ?array
{
    if (empty($benchmark_rows)) {
        return null;
    }

    $gender = strtolower(trim((string)$gender));
    $eligible_rows = [];
    foreach ($benchmark_rows as $row) {
        $row_gender = strtolower(trim((string)($row['gender'] ?? 'All')));
        if ($gender !== '') {
            if ($row_gender === 'all' || $row_gender === $gender) {
                $eligible_rows[] = $row;
            }
        } elseif ($row_gender === 'all') {
            $eligible_rows[] = $row;
        }
    }
    if (empty($eligible_rows)) {
        $eligible_rows = $benchmark_rows;
    }

    if ($age !== null) {
        foreach ($eligible_rows as $row) {
            $min_age = ($row['min_age'] !== null && $row['min_age'] !== '') ? (int)$row['min_age'] : null;
            $max_age = ($row['max_age'] !== null && $row['max_age'] !== '') ? (int)$row['max_age'] : null;
            if ($min_age === null && $max_age === null) {
                continue;
            }
            if ($min_age !== null && $age < $min_age) {
                continue;
            }
            if ($max_age !== null && $age > $max_age) {
                continue;
            }
            return $row;
        }
    }

    foreach ($eligible_rows as $row) {
        if (($row['min_age'] === null || $row['min_age'] === '') && ($row['max_age'] === null || $row['max_age'] === '')) {
            return $row;
        }
    }

    return $age === null ? null : $eligible_rows[0];
}

$active_benchmark_rows = biomech_testing_load_benchmarks($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testing_data'])) {
    $selected = isset($_POST['selected_tests']) && is_array($_POST['selected_tests']) ? array_map('intval', $_POST['selected_tests']) : [];
    $validation_errors = [];
    $catalog_map = [];
    if (!empty($selected)) {
        $ids = implode(',', array_map('intval', $selected));
        $cq = $conn->query("SELECT * FROM biomech_test_catalog WHERE id IN ($ids)");
        while ($cq && ($row = $cq->fetch_assoc())) {
            $catalog_map[(int)$row['id']] = $row;
        }
    }
    foreach ($selected as $tid) {
        if ($tid <= 0) {
            continue;
        }
        $meta = $catalog_map[$tid] ?? null;
        if (!$meta) {
            continue;
        }
        $t1 = trim((string)($_POST['trial_1'][$tid] ?? ''));
        $t2 = trim((string)($_POST['trial_2'][$tid] ?? ''));
        $t3 = trim((string)($_POST['trial_3'][$tid] ?? ''));
        $t4 = trim((string)($_POST['trial_4'][$tid] ?? ''));
        $t5 = trim((string)($_POST['trial_5'][$tid] ?? ''));
        $t6 = trim((string)($_POST['trial_6'][$tid] ?? ''));
        $fp = trim((string)($_POST['file_path'][$tid] ?? ''));
        $nt = trim((string)($_POST['notes'][$tid] ?? ''));
        $unit = (string)($meta['unit'] ?? '');
        $aggregation = (string)($meta['aggregation'] ?? 'NONE');
        $default_aggregation_method = (string)($meta['aggregation_method'] ?? biomech_default_aggregation_method((string)$meta['category'], (string)($meta['parameter_group'] ?? ''), $aggregation));
        $posted_aggregation_method = strtolower(trim((string)($_POST['aggregation_method'][$tid] ?? $default_aggregation_method)));
        $aggregation_method = in_array($posted_aggregation_method, ['mean', 'median', 'max', 'min', 'sum'], true) ? $posted_aggregation_method : $default_aggregation_method;
        $trial_count = (int)($_POST['trial_count'][$tid] ?? ($meta['trial_count'] ?? 3));
        $trial_count = max(1, min(6, $trial_count));
        if ((string)$meta['data_type'] !== 'Multiple Trials') {
            $trial_count = 1;
        }
        if (strcasecmp((string)$meta['test_name'], 'Foot Posture Index (FPI-6)') === 0) {
            $trial_count = 6;
            $aggregation_method = 'sum';
        }
        $source_type = $fp !== '' ? 'external' : (trim((string)($_POST['source_type'][$tid] ?? 'manual')) === 'external' ? 'external' : 'manual');
        $file_reference = trim((string)($_POST['source_file_reference'][$tid] ?? $fp));
        $trials = array_slice([$t1, $t2, $t3, $t4, $t5, $t6], 0, $trial_count);
        $min_value = ($meta['min_value'] !== null && $meta['min_value'] !== '') ? (float)$meta['min_value'] : null;
        $max_value = ($meta['max_value'] !== null && $meta['max_value'] !== '') ? (float)$meta['max_value'] : null;
        $benchmark_matches = biomech_testing_find_benchmark_rows($active_benchmark_rows, $meta);
        if (empty($benchmark_matches) && biomech_testing_has_incompatible_benchmark_unit($active_benchmark_rows, $meta)) {
            $validation_errors[] = (string)$meta['test_name'] . ' has an active benchmark, but its unit is not compatible with the test catalog unit. Fix the benchmark unit before saving this result.';
            continue;
        }
        $requires_numeric = ((string)$meta['data_type'] !== 'File Upload') && ($unit !== '' || $min_value !== null || $max_value !== null || !empty($benchmark_matches));
        if ((int)($meta['required'] ?? 0) === 1 && trim(implode('', $trials)) === '') {
            $validation_errors[] = (string)$meta['test_name'] . ' is required.';
            continue;
        }
        if ($requires_numeric) {
            foreach ($trials as $trial_value) {
                $trial_value = trim((string)$trial_value);
                if ($trial_value === '') {
                    continue;
                }
                $numeric_value = biomech_testing_strict_number($trial_value);
                if ($numeric_value === null) {
                    $validation_errors[] = (string)$meta['test_name'] . ' must be numeric' . ($unit !== '' ? ' (' . $unit . ')' : '') . '.';
                    continue 2;
                }
                if (($min_value !== null && $numeric_value < $min_value) || ($max_value !== null && $numeric_value > $max_value)) {
                    $validation_errors[] = (string)$meta['test_name'] . ' must be between ' . (string)$min_value . ' and ' . (string)$max_value . ($unit !== '' ? ' ' . $unit : '') . '.';
                    continue 2;
                }
            }
        }
        $final_value = biomech_calculate_final_value($trials, $aggregation_method);
        $benchmark_payload = null;
        if (!empty($benchmark_matches)) {
            $reference_age = null;
            $reference_gender = '';
            if (isset($demographic_saved['age']) && $demographic_saved['age'] !== '') {
                $reference_age = (int)$demographic_saved['age'];
            } elseif (isset($demographic_defaults['age']) && $demographic_defaults['age'] !== '') {
                $reference_age = (int)$demographic_defaults['age'];
            }
            if (isset($demographic_saved['gender']) && $demographic_saved['gender'] !== '') {
                $reference_gender = (string)$demographic_saved['gender'];
            } elseif (isset($demographic_defaults['gender']) && $demographic_defaults['gender'] !== '') {
                $reference_gender = (string)$demographic_defaults['gender'];
            }
            $primary_benchmark = biomech_testing_pick_benchmark_row($benchmark_matches, $meta, $reference_gender, $reference_age);
            if ($primary_benchmark !== null) {
                $benchmark_final = biomech_testing_strict_number($final_value);
                $benchmark_payload = [
                    'matched' => true,
                    'test_name' => (string)($primary_benchmark['test_name'] ?? ''),
                    'category' => (string)($primary_benchmark['category'] ?? ''),
                    'catalog_unit' => $unit,
                    'benchmark_unit' => (string)($primary_benchmark['unit'] ?? ''),
                    'unit_factor' => (float)($primary_benchmark['_unit_factor'] ?? 1),
                    'value_for_benchmark' => $benchmark_final === null ? '' : rtrim(rtrim(number_format($benchmark_final * (float)($primary_benchmark['_unit_factor'] ?? 1), 3, '.', ''), '0'), '.'),
                    'reference_source' => (string)($primary_benchmark['reference_source'] ?? ''),
                ];
            }
        }
        $structured_trials = [];
        foreach ($trials as $idx => $trial_value) {
            $structured_trials[] = [
                'trial_number' => ((string)$meta['data_type'] === 'Multiple Trials') ? ($idx + 1) : null,
                'value' => $trial_value,
            ];
        }
        $structured_payload = json_encode([
            'assessment_id' => $case_id,
            'category' => (string)$meta['category'],
            'test_name' => (string)$meta['test_name'],
            'parameter' => (string)$meta['test_name'],
            'unit' => $unit,
            'aggregation_method' => $aggregation_method,
            'trial_count' => $trial_count,
            'final_value' => $final_value,
            'source_type' => $source_type,
            'file_reference' => $file_reference,
            'benchmark' => $benchmark_payload,
            'trials' => $structured_trials,
        ], JSON_UNESCAPED_UNICODE);
        $entry_batch_id = biomech_entry_batch_id();
        biomech_insert_session_data_rows($conn, $case_id, $tid, $meta, $trials, $final_value, $source_type, $file_reference, $nt, $structured_payload, $aggregation_method, $entry_batch_id);
        biomech_replace_assessment_values($conn, $case_id, $meta, $trials, $final_value, $source_type, $file_reference, $aggregation_method);
        biomech_insert_report_value_rows($conn, $case_id, $tid, $meta, $trials, $final_value, $source_type, $file_reference, $nt, $structured_payload, $aggregation_method, $entry_batch_id);
    }
    if (!empty($validation_errors)) {
        $err = implode(' ', array_slice($validation_errors, 0, 5));
        if (count($validation_errors) > 5) {
            $err .= ' More validation issues remain.';
        }
        $msg = 'Valid entries were saved. Please correct the highlighted validation issues.';
    } else {
        $msg = 'Testing data saved.';
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['move_to_analysis'])) {
    $u = biomech_prepare_or_fail($conn, $debug_mode, "UPDATE biomech_cases SET status='Analysis' WHERE id=?");
    $u->bind_param("i", $case_id);
    $u->execute();
    $u->close();
    $conn->close();
    header("Location: biomech_analysis.php?case_id=" . $case_id);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_external_upload'])) {
    $allowed_external_tests = biomech_external_upload_flat_tests();
    $selected_external_tests = isset($_POST['selected_external_tests']) && is_array($_POST['selected_external_tests'])
        ? array_values(array_unique(array_map('trim', array_map('strval', $_POST['selected_external_tests']))))
        : [];

    if (empty($selected_external_tests) && trim((string)($_POST['external_test_name'] ?? '')) !== '') {
        $selected_external_tests = [trim((string)$_POST['external_test_name'])];
    }

    $saved_upload_count = 0;
    $external_errors = [];

    foreach ($selected_external_tests as $external_test_name) {
        if ($external_test_name === '' || !in_array($external_test_name, $allowed_external_tests, true)) {
            $external_errors[] = 'Please select a valid test.';
            continue;
        }

        $upload_file = null;
        if (isset($_FILES['external_upload_files']) && is_array($_FILES['external_upload_files']['name'] ?? null)) {
            $upload_file = [
                'name' => $_FILES['external_upload_files']['name'][$external_test_name] ?? '',
                'type' => $_FILES['external_upload_files']['type'][$external_test_name] ?? '',
                'tmp_name' => $_FILES['external_upload_files']['tmp_name'][$external_test_name] ?? '',
                'error' => $_FILES['external_upload_files']['error'][$external_test_name] ?? UPLOAD_ERR_NO_FILE,
                'size' => $_FILES['external_upload_files']['size'][$external_test_name] ?? 0,
            ];
        } elseif (isset($_FILES['external_upload_file'])) {
            $upload_file = $_FILES['external_upload_file'];
        }

        if (!$upload_file || (int)($upload_file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $external_errors[] = 'Please select a file for ' . $external_test_name . '.';
            continue;
        }
        if ((int)($upload_file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $external_errors[] = 'File upload failed for ' . $external_test_name . '.';
            continue;
        }

        $ext = strtolower(pathinfo((string)$upload_file['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['pdf', 'csv', 'xlsx', 'jpg', 'jpeg', 'png'];
        if (!in_array($ext, $allowed_ext, true)) {
            $external_errors[] = 'Unsupported file format for ' . $external_test_name . '. Upload PDF, CSV, XLSX, JPG, or PNG.';
        } else {
            $dir = __DIR__ . '/uploads/biomech_external/' . date('Y') . '/' . date('m');
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                $external_errors[] = 'Could not create upload directory.';
            } else {
                $safe_name = preg_replace('/[^A-Za-z0-9_.-]/', '_', pathinfo((string)$upload_file['name'], PATHINFO_FILENAME));
                $safe_name = trim((string)$safe_name, '._');
                if ($safe_name === '') {
                    $safe_name = 'external_test_data';
                }
                $file_name = 'assessment_' . $case_id . '_' . substr(sha1($external_test_name . microtime(true)), 0, 10) . '_' . $safe_name . '.' . $ext;
                $target = $dir . '/' . $file_name;
                if (!move_uploaded_file((string)$upload_file['tmp_name'], $target)) {
                    $external_errors[] = 'Could not save uploaded file for ' . $external_test_name . '.';
                } else {
                    $rel = 'uploads/biomech_external/' . date('Y') . '/' . date('m') . '/' . $file_name;
                    $source_type = 'external_upload';
                    $original_name = (string)$upload_file['name'];
                    $up = biomech_prepare_or_fail($conn, $debug_mode, "INSERT INTO biomech_external_uploads (assessment_id, test_name, file_path, file_reference, original_file_name, source_type, uploaded_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $up->bind_param("isssss", $case_id, $external_test_name, $rel, $rel, $original_name, $source_type);
                    if ($up->execute()) {
                        $saved_upload_count++;
                    } else {
                        $external_errors[] = 'Could not save upload record for ' . $external_test_name . '.';
                        biomech_external_upload_delete_file($rel);
                    }
                    $up->close();
                }
            }
        }
    }

    if ($saved_upload_count > 0) {
        $msg = 'File uploaded successfully';
    }
    if (!empty($external_errors)) {
        $err = implode(' ', array_slice($external_errors, 0, 4));
        if (count($external_errors) > 4) {
            $err .= ' More upload issues remain.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_external_upload'])) {
    $upload_id = (int)($_POST['external_upload_id'] ?? 0);
    if ($upload_id > 0) {
        $existing_path = '';
        $sel = biomech_prepare_or_fail($conn, $debug_mode, "SELECT file_path FROM biomech_external_uploads WHERE id = ? AND assessment_id = ? LIMIT 1");
        $sel->bind_param("ii", $upload_id, $case_id);
        $sel->execute();
        $row = biomech_stmt_fetch_assoc($sel) ?: null;
        $existing_path = (string)($row['file_path'] ?? '');
        $sel->close();
        $del = biomech_prepare_or_fail($conn, $debug_mode, "DELETE FROM biomech_external_uploads WHERE id = ? AND assessment_id = ?");
        $del->bind_param("ii", $upload_id, $case_id);
        if ($del->execute()) {
            biomech_external_upload_delete_file($existing_path);
            $msg = 'External upload deleted.';
        } else {
            $err = 'Could not delete upload.';
        }
        $del->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_demographic_form'])) {
    $field_groups = biomech_demographic_fields();
    $posted = isset($_POST['demographic']) && is_array($_POST['demographic']) ? $_POST['demographic'] : [];
    $structured = [];
    $saved_count = 0;
    $entry_batch_id = biomech_entry_batch_id();
    $up = biomech_prepare_or_fail($conn, $debug_mode, "INSERT INTO biomech_demographic_data (case_id, athlete_id, specialist_id, entry_batch_id, subcategory, parameter_key, parameter_name, input_type, value, value_numeric, structured_payload, recorded_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())");
    foreach ($field_groups as $subcategory => $fields) {
        foreach ($fields as $field) {
            [$key, $label, $type] = $field;
            $value = trim((string)($posted[$key] ?? ''));
            $structured[$subcategory][$key] = [
                'parameter' => $label,
                'input_type' => $type,
                'value' => $value,
            ];
            $payload = json_encode([
                'case_id' => $case_id,
                'athlete_id' => $registration_id,
                'specialist_id' => $staff_id,
                'subcategory' => $subcategory,
                'parameter_key' => $key,
                'parameter_name' => $label,
                'input_type' => $type,
                'value' => $value,
            ], JSON_UNESCAPED_UNICODE);
            $value_numeric = biomech_numeric_or_null($value);
            $up->bind_param("iiissssssds", $case_id, $registration_id, $staff_id, $entry_batch_id, $subcategory, $key, $label, $type, $value, $value_numeric, $payload);
            if ($up->execute()) {
                $saved_count++;
            }
        }
    }
    $up->close();
    $msg = 'Demographic form saved with ' . $saved_count . ' parameters.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_running_assessment'])) {
    $requested_form_type = trim((string)($_POST['assessment_form_type'] ?? 'running'));
    $requested_form_type = $requested_form_type === 'demographic' ? 'demographic' : 'running';
    $form_label = $requested_form_type === 'demographic' ? 'Demographic Form' : 'Running Assessment Form';
    $to_email = trim((string)($_POST['running_assessment_email'] ?? ($ath['email'] ?? '')));
    if ($to_email === '' || !filter_var($to_email, FILTER_VALIDATE_EMAIL)) {
      $err = 'Please enter a valid email address to send the selected form.';
    } else {
      $active_existing_form = null;
      $activeCheck = biomech_prepare_or_fail($conn, $debug_mode, "SELECT id, status FROM biomech_runner_assessments WHERE registration_id = ? AND specialist_id = ? AND form_type = ? AND entry_type = 'request' AND parent_request_id IS NULL AND status IN ('Sent', 'Submitted') ORDER BY id DESC LIMIT 1");
      $activeCheck->bind_param('iis', $registration_id, $staff_id, $requested_form_type);
      $activeCheck->execute();
      $active_existing_form = biomech_stmt_fetch_assoc($activeCheck) ?: null;
      $activeCheck->close();
      if ($active_existing_form && !$can_resend_assessment_form) {
        $err = $form_label . ' has already been sent to this client. Use View Response for submitted forms, or ask an admin/coordinator to resend.';
      }
    }

    if ($err === '') {
      if (!empty($active_existing_form) && $can_resend_assessment_form) {
        $invalidate = biomech_prepare_or_fail($conn, $debug_mode, "UPDATE biomech_runner_assessments SET status = 'Invalidated', invalidated_at = NOW(), invalidated_by = ? WHERE registration_id = ? AND specialist_id = ? AND form_type = ? AND entry_type = 'request' AND parent_request_id IS NULL AND status IN ('Sent', 'Submitted')");
        $invalidate->bind_param('iiis', $user_id, $registration_id, $staff_id, $requested_form_type);
        $invalidate->execute();
        $invalidate->close();
      }
      try {
        if (function_exists('random_bytes')) {
            $token = bin2hex(random_bytes(24));
        } else {
            $token = bin2hex(hash('sha256', uniqid((string)$registration_id, true) . microtime(true), true));
        }
      } catch (\Throwable $e) {
        $token = bin2hex(hash('sha256', uniqid((string)$registration_id, true) . microtime(true), true));
      }
      $assessmentUrl = $requested_form_type === 'demographic'
        ? biomech_build_demographic_assessment_url($token)
        : biomech_build_running_assessment_url($token);
      if ($requested_form_type === 'demographic') {
        $generated_demographic_assessment_url = $assessmentUrl;
      } else {
        $generated_running_assessment_url = $assessmentUrl;
      }
      $insReq = biomech_prepare_or_fail($conn, $debug_mode, "INSERT INTO biomech_runner_assessments (entry_type, case_id, registration_id, specialist_id, form_type, recipient_email, token) VALUES ('request', ?, ?, ?, ?, ?, ?)");
      $savedReq = false;
      try {
        $insReq->bind_param('iiisss', $case_id, $registration_id, $staff_id, $requested_form_type, $to_email, $token);
        $savedReq = $insReq->execute();
        if (!$savedReq) {
          $err = 'Database error: ' . $insReq->error;
        }
        $insReq->close();
      } catch (\Throwable $e) {
        $savedReq = false;
        $err = 'System error: ' . $e->getMessage();
      }

      if ($savedReq) {
          $athleteName = (string)($ath['full_name'] ?? 'Athlete');
          $safeName = htmlspecialchars($athleteName, ENT_QUOTES, 'UTF-8');
          $safeSpec = htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8');
          $safeLink = htmlspecialchars($assessmentUrl, ENT_QUOTES, 'UTF-8');
          $subject = $form_label . ' - ILitMySport';
          $body = '<div style="font-family:Segoe UI,Arial,sans-serif;color:#1f2937;line-height:1.5">'
            . '<p>Hello ' . $safeName . ',</p>'
            . '<p>Your biomechanics specialist has requested you to complete your ' . htmlspecialchars(strtolower($form_label), ENT_QUOTES, 'UTF-8') . '.</p>'
            . '<p><a href="' . $safeLink . '" style="display:inline-block;background:#005af5;color:#fff;text-decoration:none;padding:10px 16px;border-radius:8px;font-weight:700">Open ' . htmlspecialchars($form_label, ENT_QUOTES, 'UTF-8') . '</a></p>'
            . '<p>If the button does not work, use this link:<br><a href="' . $safeLink . '">' . $safeLink . '</a></p>'
            . '<p>Specialist: ' . $safeSpec . '</p>'
            . '<p style="font-size:12px;color:#64748b">This is an automated message from ILitMySport.</p>'
            . '</div>';

          $mailSent = false;
          $mailHelperPath = __DIR__ . '/includes/send_ilitmysport_mail.php';
          try {
            if (function_exists('send_ilitmysport_mail')) {
              $mailSent = send_ilitmysport_mail($to_email, $subject, $body, 'reports', []);
            } elseif (is_file($mailHelperPath)) {
              require_once $mailHelperPath;
              if (function_exists('send_ilitmysport_mail')) {
                $mailSent = send_ilitmysport_mail($to_email, $subject, $body, 'reports', []);
              }
            }
          } catch (\Throwable $e) {
            $mailSent = false;
          }

          if ($mailSent) {
            $msg = $form_label . ' link sent to ' . $to_email . '.';
          } else {
            $msg = $form_label . ' link created for ' . $to_email . '.';
            if ($err === '') {
              $err = 'Email could not be confirmed from the app, but the personal form link is ready below and can be opened or copied.';
            }
          }
        } else {
          if ($err === '') {
            $err = 'Could not save running assessment request.';
          }
        }
    }
  }

$catalog = [];
$category_order_sql = "FIELD(category,'History & Demographics','Anthropometry','Posture','Mobility & Flexibility','Balance','Power','Strength','Speed','Agility','Endurance','Movement Analysis')";
$cr = $conn->query("SELECT id, category, test_name, data_type, parameter_group, unit, aggregation, aggregation_method, trial_count, min_value, max_value, required FROM biomech_test_catalog ORDER BY $category_order_sql, parameter_group, test_name");
while ($cr && ($r = $cr->fetch_assoc())) {
    $catalog[] = $r;
}
$saved = [];
$sv = biomech_prepare_or_fail($conn, $debug_mode, "
    SELECT sd.*
    FROM biomech_session_data sd
    INNER JOIN (
        SELECT test_catalog_id, COALESCE(trial_number, 0) AS trial_key, MAX(id) AS max_id
        FROM biomech_session_data
        WHERE case_id = ?
        GROUP BY test_catalog_id, COALESCE(trial_number, 0)
    ) latest ON latest.max_id = sd.id
    WHERE sd.case_id = ?
    ORDER BY sd.test_catalog_id, sd.trial_number
");
$sv->bind_param("ii", $case_id, $case_id);
$sv->execute();
$rows = biomech_stmt_fetch_all($sv);
foreach ($rows as $r) {
    $tid = (int)($r['test_catalog_id'] ?? 0);
    if ($tid <= 0) {
        continue;
    }
    if (!isset($saved[$tid])) {
        $saved[$tid] = $r;
    }
    $trial_number = (int)($r['trial_number'] ?? 0);
    if ($trial_number > 0) {
        $saved[$tid]['trial_' . $trial_number . '_value'] = (string)($r['value'] ?? '');
    }
    if ((string)($r['final_value'] ?? '') !== '') {
        $saved[$tid]['final_value'] = (string)$r['final_value'];
    }
}
$sv->close();

$benchmark_rows = $active_benchmark_rows;

$history_cases = [];
$hq = biomech_prepare_or_fail($conn, $debug_mode,
    "SELECT bc.id, bc.status, bc.created_at, bc.updated_at, "
    . "(SELECT COUNT(*) FROM biomech_reports br WHERE br.case_id = bc.id) AS report_count, "
    . "(SELECT COUNT(*) FROM biomech_demographic_data bdd WHERE bdd.case_id = bc.id) AS demographic_count "
    . "FROM biomech_cases bc WHERE bc.athlete_id = ? AND bc.specialist_id = ? "
    . "ORDER BY bc.created_at DESC LIMIT 50"
);
$hq->bind_param("ii", $registration_id, $staff_id);
$hq->execute();
$rows = biomech_stmt_fetch_all($hq);
foreach ($rows as $row) {
    $history_cases[] = $row;
}
$hq->close();

$latest_running_assessment = null;
$latest_running_assessment_url = '';
$latest_demographic_assessment = null;
$latest_demographic_assessment_url = '';
$latest_running_response = null;
$latest_demographic_response = null;
$sent_form_types = [];
$ra = biomech_prepare_or_fail($conn, $debug_mode, "SELECT id, recipient_email, token, status, sent_at, submitted_at, invalidated_at FROM biomech_runner_assessments WHERE registration_id = ? AND specialist_id = ? AND COALESCE(form_type, 'running') = 'running' AND entry_type = 'request' AND parent_request_id IS NULL AND status IN ('Sent', 'Submitted') ORDER BY id DESC LIMIT 1");
$ra->bind_param('ii', $registration_id, $staff_id);
$ra->execute();
$latest_running_assessment = biomech_stmt_fetch_assoc($ra) ?: null;
$ra->close();
if (!empty($latest_running_assessment['token'])) {
  $latest_running_assessment_url = biomech_build_running_assessment_url((string)$latest_running_assessment['token']);
  $sent_form_types['running'] = true;
}
$da = biomech_prepare_or_fail($conn, $debug_mode, "SELECT id, recipient_email, token, status, sent_at, submitted_at, invalidated_at FROM biomech_runner_assessments WHERE registration_id = ? AND specialist_id = ? AND form_type = 'demographic' AND entry_type = 'request' AND parent_request_id IS NULL AND status IN ('Sent', 'Submitted') ORDER BY id DESC LIMIT 1");
$da->bind_param('ii', $registration_id, $staff_id);
$da->execute();
$latest_demographic_assessment = biomech_stmt_fetch_assoc($da) ?: null;
$da->close();
if (!empty($latest_demographic_assessment['token'])) {
  $latest_demographic_assessment_url = biomech_build_demographic_assessment_url((string)$latest_demographic_assessment['token']);
  $sent_form_types['demographic'] = true;
}
$rr = biomech_prepare_or_fail($conn, $debug_mode, "SELECT id, recipient_email, token, status, sent_at, submitted_at, invalidated_at FROM biomech_runner_assessments WHERE registration_id = ? AND specialist_id = ? AND COALESCE(form_type, 'running') = 'running' AND entry_type = 'request' AND parent_request_id IS NULL AND submitted_at IS NOT NULL AND status IN ('Submitted', 'Invalidated') ORDER BY submitted_at DESC, id DESC LIMIT 1");
$rr->bind_param('ii', $registration_id, $staff_id);
$rr->execute();
$latest_running_response = biomech_stmt_fetch_assoc($rr) ?: null;
$rr->close();
$dr = biomech_prepare_or_fail($conn, $debug_mode, "SELECT id, recipient_email, token, status, sent_at, submitted_at, invalidated_at FROM biomech_runner_assessments WHERE registration_id = ? AND specialist_id = ? AND form_type = 'demographic' AND entry_type = 'request' AND parent_request_id IS NULL AND submitted_at IS NOT NULL AND status IN ('Submitted', 'Invalidated') ORDER BY submitted_at DESC, id DESC LIMIT 1");
$dr->bind_param('ii', $registration_id, $staff_id);
$dr->execute();
$latest_demographic_response = biomech_stmt_fetch_assoc($dr) ?: null;
$dr->close();
$can_send_running_form = $can_resend_assessment_form || empty($sent_form_types['running']);
$can_send_demographic_form = $can_resend_assessment_form || empty($sent_form_types['demographic']);
$has_sendable_assessment_form = $can_send_running_form || $can_send_demographic_form;

$external_upload_tests = biomech_external_upload_tests();
$demographic_fields = biomech_demographic_fields();
$demographic_saved = [];
$dg = biomech_prepare_or_fail($conn, $debug_mode, "
    SELECT d.parameter_key, d.value
    FROM biomech_demographic_data d
    INNER JOIN (
        SELECT parameter_key, MAX(id) AS max_id
        FROM biomech_demographic_data
        WHERE case_id = ? AND athlete_id = ? AND specialist_id = ?
        GROUP BY parameter_key
    ) latest ON latest.max_id = d.id
    ORDER BY d.subcategory, d.parameter_name
");
$dg->bind_param("iii", $case_id, $registration_id, $staff_id);
$dg->execute();
$rows = biomech_stmt_fetch_all($dg);
foreach ($rows as $row) {
    $demographic_saved[(string)($row['parameter_key'] ?? '')] = (string)($row['value'] ?? '');
}
$dg->close();
$demographic_defaults = [
    'name' => (string)($ath['full_name'] ?? ''),
    'dob' => (string)($ath['dob'] ?? ''),
    'age' => biomech_age_from_dob((string)($ath['dob'] ?? '')),
    'gender' => (string)($ath['gender'] ?? ''),
    'sport' => (string)($ath['sport_type'] ?? ''),
    'event' => (string)($ath['event'] ?? ''),
    'dominant_hand' => (string)($ath['dominant_hand'] ?? ''),
    'dominant_leg' => (string)($ath['dominant_leg'] ?? ''),
    'date_of_assessment' => date('Y-m-d'),
];
$external_uploads = [];
$eu = biomech_prepare_or_fail($conn, $debug_mode, "SELECT id, test_name, file_path, file_reference, original_file_name, source_type, uploaded_at FROM biomech_external_uploads WHERE assessment_id = ? ORDER BY uploaded_at DESC, id DESC");
$eu->bind_param("i", $case_id);
$eu->execute();
$rows = biomech_stmt_fetch_all($eu);
foreach ($rows as $row) {
    $external_uploads[] = $row;
}
$eu->close();

$conn->close();

// Root-correct URL for report viewer (avoids ambiguous relative resolution vs uploads)
$biomech_script_dir = dirname($_SERVER['SCRIPT_NAME'] ?? '/biomech_testing.php');
$biomech_script_dir = str_replace('\\', '/', (string)$biomech_script_dir);
$biomech_script_dir = rtrim($biomech_script_dir, '/');
$biomech_view_prefix = ($biomech_script_dir === '' || $biomech_script_dir === '.') ? '' : $biomech_script_dir;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
  <title>Biomechanics Clinical Workspace</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Outfit', sans-serif; }
    .glass-panel {
      background: rgba(255, 255, 255, 0.9);
      backdrop-filter: blur(20px);
      -webkit-backdrop-filter: blur(20px);
      border: 1px solid rgba(255, 255, 255, 0.5);
    }
    .glass-badge {
      background: rgba(255, 255, 255, 0.2);
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255, 255, 255, 0.3);
    }
    ::-webkit-scrollbar { width: 6px; height: 6px; }
    ::-webkit-scrollbar-track { background: #f1f5f9; }
    ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
  </style>
<?php
if ($source === 'scheduler') {
    $back_url = 'specialist_scheduler.php';
} elseif (in_array($source, ['reports', 'specialist_reports', 'report'], true) || strpos($_SERVER['HTTP_REFERER'] ?? '', 'specialist_reports.php') !== false) {
    $back_url = 'specialist_reports.php';
} else {
    $back_url = 'specialist_dashboard.php#specialist';
}
?>
</head>
<body class="bg-gradient-to-br from-slate-50 via-blue-50/30 to-slate-100 text-slate-800 min-h-screen">
<div class="max-w-7xl mx-auto p-4 md:p-8">
  <!-- Header Section -->
  <header class="flex justify-between items-center mb-8">
    <div>
      <h1 class="text-3xl font-black text-[#0a192f] tracking-tight">Biomechanics Workspace</h1>
      <p class="text-slate-500 font-medium mt-1 flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-blue-500 animate-pulse"></span>
        Testing & Data Collection — Session #<?php echo $case_id; ?>
      </p>
    </div>
    <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="flex items-center gap-2 px-5 py-2.5 rounded-2xl bg-white border border-slate-200 shadow-sm hover:shadow-md transition text-slate-600 font-semibold group">
      <span class="group-hover:-translate-x-1 transition-transform">←</span> Back
    </a>
  </header>

  <?php if ($msg !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-emerald-200 rounded-2xl text-emerald-800 flex items-center gap-3 animate-in fade-in slide-in-from-top-4 duration-300">
      <span class="w-8 h-8 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600">✓</span>
      <span class="font-bold"><?php echo htmlspecialchars($msg); ?></span>
    </div>
  <?php endif; ?>

  <?php if ($err !== ''): ?>
    <div class="mb-6 p-4 glass-panel border-rose-200 rounded-2xl text-rose-700 flex items-center gap-3">
      <span class="w-8 h-8 rounded-full bg-rose-100 flex items-center justify-center text-rose-600">!</span>
      <span class="font-bold"><?php echo htmlspecialchars($err); ?></span>
    </div>
  <?php endif; ?>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- Reports History Column -->
    <aside class="lg:col-span-3 space-y-6">
      <section class="glass-panel rounded-2xl flex flex-col h-[75vh]">
        <div class="p-5 border-b border-slate-100">
          <h2 class="font-black text-xl text-[#0a192f]">Case History</h2>
          <p class="text-sm text-slate-500 mt-1">Previous assessments for <?php echo htmlspecialchars($ath['full_name'] ?? 'Athlete'); ?></p>
        </div>
        <div class="p-4 overflow-y-auto flex-1 space-y-4">
          <?php if (empty($history_cases)): ?>
            <div class="p-6 text-center">
              <div class="text-4xl mb-3">📁</div>
              <p class="text-sm text-slate-400">No prior cases found.</p>
            </div>
          <?php else: ?>
            <?php foreach ($history_cases as $hc):
                $hid = (int)$hc['id'];
                $st = (string)$hc['status'];
                $is_current = ($hid === $case_id);
                $rc = (int)($hc['report_count'] ?? 0);
                $dc = (int)($hc['demographic_count'] ?? 0);
                $dt = date('M j, Y', strtotime((string)$hc['created_at']));
                
                $status_color = 'bg-slate-100 text-slate-600';
                if ($st === 'Completed') $status_color = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                elseif ($st === 'Testing') $status_color = 'bg-blue-50 text-blue-700 border-blue-100';
            ?>
              <div class="p-4 rounded-2xl border <?php echo $is_current ? 'border-blue-500 bg-blue-50/30' : 'border-slate-100 bg-white'; ?> transition duration-200">
                <div class="flex items-center justify-between mb-2">
                  <span class="text-[10px] font-black uppercase text-slate-400">#<?php echo $hid; ?></span>
                  <?php if ($is_current): ?>
                    <span class="px-2 py-0.5 rounded-full bg-blue-600 text-[10px] font-bold text-white uppercase tracking-wider">Active</span>
                  <?php else: ?>
                    <span class="px-2 py-0.5 rounded-full <?php echo $status_color; ?> border text-[10px] font-bold uppercase tracking-wider"><?php echo $st; ?></span>
                  <?php endif; ?>
                </div>
                <p class="text-xs font-bold text-[#0a192f] mb-1"><?php echo $dt; ?></p>
                <?php if ($dc > 0): ?>
                  <p class="text-[10px] font-bold text-emerald-700 uppercase tracking-wider"><?php echo $dc; ?> demographic parameters saved</p>
                <?php endif; ?>
                
                <div class="mt-3">
                  <?php if ($st === 'Completed' && $rc > 0):
                      $view_report_href = $biomech_view_prefix . '/biomech_report_view.php?case_id=' . $hid;
                  ?>
                    <a href="<?php echo htmlspecialchars($view_report_href, ENT_QUOTES, 'UTF-8'); ?>" class="w-full inline-block text-center py-2 rounded-xl bg-[#005af5] text-white text-xs font-bold shadow-sm shadow-blue-200 hover:bg-blue-700 transition">View Report</a>
                  <?php elseif ($st === 'Analysis' || $st === 'Interpretation'): ?>
                    <a href="biomech_analysis.php?case_id=<?php echo $hid; ?>" class="w-full inline-block text-center py-2 rounded-xl border border-slate-200 text-slate-600 text-xs font-bold hover:bg-slate-50 transition">Open Analysis</a>
                  <?php elseif ($is_current && $st === 'Testing'): ?>
                    <a href="#testing-data-entry" class="w-full inline-block text-center py-2 rounded-xl border border-blue-200 text-blue-700 text-xs font-bold hover:bg-blue-50 transition">Continue Testing</a>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </aside>

    <!-- Main Content Area -->
    <main class="lg:col-span-9 space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <section class="glass-panel rounded-3xl overflow-hidden md:col-span-2">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-indigo-50/60 to-transparent flex items-center justify-between gap-4">
            <div>
              <h2 class="text-xl font-bold text-[#0a192f]">Assessment Forms</h2>
              <p class="text-sm text-slate-500 mt-1">Send athlete forms or edit case-linked demographic parameters.</p>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-center gap-3">
              <select id="assessmentFormSelect" name="assessment_form_type" form="sendAssessmentForm" class="rounded-2xl border-slate-200 bg-white px-4 py-3 text-sm font-bold focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none" <?php echo $has_sendable_assessment_form ? '' : 'disabled'; ?>>
                <?php if ($can_send_running_form): ?>
                  <option value="running"><?php echo !empty($sent_form_types['running']) ? 'Resend Running Assessment Form' : 'Running Assessment Form'; ?></option>
                <?php endif; ?>
                <?php if ($can_send_demographic_form): ?>
                  <option value="demographic"><?php echo !empty($sent_form_types['demographic']) ? 'Resend Demographic Form' : 'Demographic Form'; ?></option>
                <?php endif; ?>
                <?php if (!$has_sendable_assessment_form): ?>
                  <option value="">All forms already sent</option>
                <?php endif; ?>
              </select>
              <?php if (!empty($latest_running_response)): ?>
                <a href="biomech_runner_assessment.php?request_id=<?php echo (int)$latest_running_response['id']; ?>" data-assessment-view="running" class="px-5 py-2.5 rounded-2xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold shadow-sm">View Response</a>
              <?php endif; ?>
              <?php if (!empty($latest_demographic_response)): ?>
                <a href="biomech_demographic_form.php?request_id=<?php echo (int)$latest_demographic_response['id']; ?>" data-assessment-view="demographic" class="px-5 py-2.5 rounded-2xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold shadow-sm">View Response</a>
              <?php endif; ?>
            </div>
          </div>
          <div id="runningAssessmentPanel" class="p-6 grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
            <form id="sendAssessmentForm" method="post" class="md:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
              <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
              <div class="sm:col-span-2">
                <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Send selected form to athlete email</label>
                <input type="email" name="running_assessment_email" value="<?php echo htmlspecialchars((string)($ath['email'] ?? ($latest_running_assessment['recipient_email'] ?? ($latest_demographic_assessment['recipient_email'] ?? ''))), ENT_QUOTES, 'UTF-8'); ?>" class="w-full rounded-2xl border-slate-200 bg-white px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none" placeholder="athlete@email.com" required>
              </div>
              <button type="submit" name="send_running_assessment" value="1" id="sendAssessmentButton" class="px-5 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white text-sm font-black shadow-sm" <?php echo $has_sendable_assessment_form ? '' : 'disabled'; ?>>Send Running Form</button>
            </form>
            <?php if (!$has_sendable_assessment_form): ?>
              <div class="md:col-span-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs font-bold text-amber-800">
                Both assessment forms have already been sent to this client. Submitted responses remain available through View Response. Only admin/coordinator permission can resend, which invalidates the previous form link.
              </div>
            <?php elseif ($can_resend_assessment_form && (!empty($sent_form_types['running']) || !empty($sent_form_types['demographic']))): ?>
              <div class="md:col-span-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs font-bold text-amber-800">
                Resending a form will invalidate the previous active request for this client before creating a new link.
              </div>
            <?php endif; ?>
            <div data-assessment-status="running" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
              <p class="font-black text-slate-700">Running Form</p>
              <p class="mt-1"><span class="font-bold text-slate-700">Status:</span> <?php echo htmlspecialchars((string)($latest_running_assessment['status'] ?? 'Not sent')); ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Sent:</span> <?php echo !empty($latest_running_assessment['sent_at']) ? htmlspecialchars((string)$latest_running_assessment['sent_at']) : '—'; ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Submitted:</span> <?php echo !empty($latest_running_assessment['submitted_at']) ? htmlspecialchars((string)$latest_running_assessment['submitted_at']) : '—'; ?></p>
            </div>
            <div data-assessment-status="demographic" class="md:col-span-3 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600">
              <p class="font-black text-slate-700">Demographic Form</p>
              <p class="mt-1"><span class="font-bold text-slate-700">Status:</span> <?php echo htmlspecialchars((string)($latest_demographic_assessment['status'] ?? 'Not sent')); ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Sent:</span> <?php echo !empty($latest_demographic_assessment['sent_at']) ? htmlspecialchars((string)$latest_demographic_assessment['sent_at']) : 'â€”'; ?></p>
              <p class="mt-1"><span class="font-bold text-slate-700">Submitted:</span> <?php echo !empty($latest_demographic_assessment['submitted_at']) ? htmlspecialchars((string)$latest_demographic_assessment['submitted_at']) : 'â€”'; ?></p>
            </div>
            <?php if ($latest_running_assessment_url !== ''): ?>
              <div data-assessment-link="running" class="md:col-span-3 rounded-2xl border border-blue-200 bg-blue-50/80 p-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                  <div>
                    <p class="text-sm font-bold text-blue-900">Personal running assessment link</p>
                    <p class="text-xs text-blue-700 mt-1">This link opens the athlete form directly and can be shared if email delivery fails.</p>
                  </div>
                  <div class="flex gap-2">
                    <a href="<?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-black text-center">Open Link</a>
                    <button type="button" class="px-4 py-2 rounded-xl border border-blue-200 bg-white text-blue-700 text-xs font-black" data-copy-running-link="<?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?>">Copy Link</button>
                  </div>
                </div>
                <p class="mt-3 break-all rounded-xl bg-white/80 px-3 py-2 text-[11px] text-slate-700"><?php echo htmlspecialchars($latest_running_assessment_url, ENT_QUOTES, 'UTF-8'); ?></p>
              </div>
            <?php endif; ?>
            <?php if ($latest_demographic_assessment_url !== ''): ?>
              <div data-assessment-link="demographic" class="md:col-span-3 rounded-2xl border border-emerald-200 bg-emerald-50/80 p-4">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                  <div>
                    <p class="text-sm font-bold text-emerald-900">Personal demographic form link</p>
                    <p class="text-xs text-emerald-700 mt-1">This link opens the athlete demographic form directly.</p>
                  </div>
                  <div class="flex gap-2">
                    <a href="<?php echo htmlspecialchars($latest_demographic_assessment_url, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black text-center">Open Link</a>
                    <button type="button" class="px-4 py-2 rounded-xl border border-emerald-200 bg-white text-emerald-700 text-xs font-black" data-copy-running-link="<?php echo htmlspecialchars($latest_demographic_assessment_url, ENT_QUOTES, 'UTF-8'); ?>">Copy Link</button>
                  </div>
                </div>
                <p class="mt-3 break-all rounded-xl bg-white/80 px-3 py-2 text-[11px] text-slate-700"><?php echo htmlspecialchars($latest_demographic_assessment_url, ENT_QUOTES, 'UTF-8'); ?></p>
              </div>
            <?php endif; ?>
          </div>
          <span id="demographic" class="sr-only">Demographic Form</span>
          <div id="demographicFormPanel" class="hidden p-6">
            <form method="post" class="space-y-4">
              <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
              <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <?php foreach ($demographic_fields as $subcategory => $fields): ?>
                  <details class="rounded-2xl border border-slate-100 bg-white overflow-hidden" open>
                    <summary class="cursor-pointer select-none px-5 py-4 bg-slate-50 border-b border-slate-100">
                      <span class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars($subcategory, ENT_QUOTES, 'UTF-8'); ?></span>
                    </summary>
                    <div class="p-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                      <?php foreach ($fields as $field):
                          [$key, $label, $type] = $field;
                          $options = $field[3] ?? [];
                          $value = array_key_exists($key, $demographic_saved) ? $demographic_saved[$key] : (string)($demographic_defaults[$key] ?? '');
                          $common_class = 'w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none';
                          $wrap_class = $type === 'textarea' ? 'sm:col-span-2 space-y-1.5' : 'space-y-1.5';
                      ?>
                        <div class="<?php echo $wrap_class; ?>">
                          <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1"><?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?></label>
                          <?php if ($type === 'select'): ?>
                            <select name="demographic[<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>]" class="<?php echo $common_class; ?>">
                              <option value="">Select</option>
                              <?php foreach ($options as $option): ?>
                                <option value="<?php echo htmlspecialchars((string)$option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ((string)$option === $value) ? 'selected' : ''; ?>><?php echo htmlspecialchars((string)$option, ENT_QUOTES, 'UTF-8'); ?></option>
                              <?php endforeach; ?>
                            </select>
                          <?php elseif ($type === 'textarea'): ?>
                            <textarea name="demographic[<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>]" rows="3" class="<?php echo $common_class; ?> resize-none"><?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?></textarea>
                          <?php else: ?>
                            <input type="<?php echo htmlspecialchars($type, ENT_QUOTES, 'UTF-8'); ?>" name="demographic[<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>]" value="<?php echo htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $key === 'personal_best_time' ? 'placeholder="mm:ss"' : ''; ?> class="<?php echo $common_class; ?>">
                          <?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  </details>
                <?php endforeach; ?>
              </div>
              <div class="flex justify-end pt-2">
                <button type="submit" name="save_demographic_form" value="1" class="px-8 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 text-white text-sm font-black shadow-sm">Save Demographic Form</button>
              </div>
            </form>
          </div>
        </section>

        <!-- Test Selection Panel -->
        <section class="glass-panel rounded-3xl overflow-hidden">
          <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-blue-50/50 to-transparent">
            <h2 class="text-xl font-bold text-[#0a192f] flex items-center gap-2">
              🧪 Test Selector
            </h2>
            <p class="text-sm text-slate-500 mt-1">Choose standardized tests from the catalog</p>
          </div>
          <div class="p-6 space-y-4">
            <div class="relative">
              <select id="categorySelect" class="w-full rounded-2xl border-slate-200 bg-white/50 px-4 py-3 text-sm font-medium focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition outline-none appearance-none">
                <option value="">— Select Category —</option>
              </select>
              <div class="absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none text-slate-400">▼</div>
            </div>
            <div id="testsWrap" class="space-y-2 max-h-[50vh] overflow-y-auto pr-2">
              <div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl">
                <p class="text-sm text-slate-400">Select a category above to load tests</p>
              </div>
            </div>
          </div>
        </section>

        <!-- Data Entry Stats/Quick Info -->
        <section class="glass-panel rounded-3xl p-6 bg-[#005af5] text-white overflow-hidden relative group">
          <div class="relative z-10 h-full flex flex-col justify-between">
            <div>
              <h2 class="text-2xl font-black mb-1">Session Data</h2>
              <p class="text-blue-100 text-sm opacity-80">Capture high-fidelity trial results</p>
            </div>
            <div class="mt-8 flex items-end justify-between">
              <div>
                <p class="text-xs font-bold uppercase tracking-widest text-blue-200 mb-1">Active Trials</p>
                <div class="flex items-baseline gap-2">
                  <span id="activeTestsCounter" class="text-5xl font-black italic">0</span>
                  <span class="text-blue-200 font-medium italic">Tests</span>
                </div>
              </div>
              <div class="w-16 h-16 rounded-full bg-white/20 flex items-center justify-center text-3xl">📊</div>
            </div>
          </div>
          <!-- Decorative element -->
          <div class="absolute -right-10 -bottom-10 w-48 h-48 bg-white/10 rounded-full blur-3xl group-hover:scale-110 transition duration-700"></div>
        </section>
      </div>

      <!-- External Test Upload Panel -->
      <section class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-blue-900/5">
        <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-cyan-50/60 to-transparent">
          <h2 class="text-xl font-bold text-[#0a192f]">Upload External Test Data</h2>
        </div>
        <div class="p-6 space-y-6">
          <form method="post" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
              <div class="lg:col-span-5 space-y-1.5">
                <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-1">Category</label>
                <select id="externalUploadCategory" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none" required>
                  <option value="">Select Category</option>
                  <?php foreach (array_keys($external_upload_tests) as $group_name): ?>
                    <option value="<?php echo htmlspecialchars((string)$group_name, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string)$group_name, ENT_QUOTES, 'UTF-8'); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="lg:col-span-3">
                <label class="inline-flex items-center gap-2 px-4 py-3 rounded-2xl border border-slate-200 bg-white text-sm font-bold text-slate-700 cursor-pointer">
                  <input type="checkbox" id="externalUploadSelectAll" class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500/20" disabled>
                  Select All
                </label>
              </div>
              <div class="lg:col-span-4">
                <button type="submit" name="save_external_upload" value="1" class="w-full px-5 py-3 rounded-2xl bg-[#005af5] hover:bg-blue-700 text-white text-sm font-black shadow-sm">Save Upload</button>
              </div>
            </div>
            <div id="externalUploadTestsWrap" class="space-y-3">
              <div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl">
                <p class="text-sm text-slate-400">Select a category to show tests</p>
              </div>
            </div>
          </form>

          <?php if (!empty($external_uploads)): ?>
            <div class="space-y-3">
              <?php foreach ($external_uploads as $upload):
                  $upload_id = (int)$upload['id'];
                  $file_ref = (string)($upload['file_reference'] ?? $upload['file_path'] ?? '');
                  $file_name = (string)($upload['original_file_name'] ?? basename($file_ref));
                  $file_href = biomech_external_upload_public_href($file_ref);
              ?>
                <div class="rounded-2xl border border-slate-100 bg-white p-4 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
                  <div class="min-w-0">
                    <p class="text-sm font-black text-[#0a192f]"><?php echo htmlspecialchars((string)$upload['test_name'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="text-xs text-slate-500 truncate mt-1"><?php echo htmlspecialchars($file_name, ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="text-[10px] text-slate-400 mt-1">Uploaded: <?php echo htmlspecialchars((string)$upload['uploaded_at'], ENT_QUOTES, 'UTF-8'); ?></p>
                  </div>
                  <div class="flex flex-wrap items-center gap-2">
                    <?php if ($file_href !== ''): ?>
                      <a href="<?php echo htmlspecialchars($file_href, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="px-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-black">Open</a>
                    <?php endif; ?>
                    <form method="post" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                      <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                      <input type="hidden" name="external_test_name" value="<?php echo htmlspecialchars((string)$upload['test_name'], ENT_QUOTES, 'UTF-8'); ?>">
                      <input type="file" name="external_upload_file" class="text-xs max-w-[220px]" accept=".pdf,.csv,.xlsx,.jpg,.jpeg,.png" required>
                      <button type="submit" name="save_external_upload" value="1" class="px-4 py-2 rounded-xl bg-white border border-blue-200 text-blue-700 text-xs font-black">Replace</button>
                    </form>
                    <form method="post" onsubmit="return confirm('Delete this uploaded file?');">
                      <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
                      <input type="hidden" name="external_upload_id" value="<?php echo $upload_id; ?>">
                      <button type="submit" name="delete_external_upload" value="1" class="px-4 py-2 rounded-xl bg-rose-50 border border-rose-100 text-rose-700 text-xs font-black">Delete</button>
                    </form>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <!-- Data Entry Matrix Panel -->
      <section id="testing-data-entry" class="glass-panel rounded-3xl overflow-hidden shadow-lg shadow-blue-900/5">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
          <h2 class="text-xl font-bold text-[#0a192f]">Data Entry Matrix</h2>
          <div class="flex gap-2">
             <span class="px-3 py-1 bg-emerald-50 text-emerald-700 text-[10px] font-bold rounded-full border border-emerald-100">Auto-save Ready</span>
          </div>
        </div>
        <form id="testingForm" method="post" class="p-6">
          <input type="hidden" name="registration_id" value="<?php echo (int)$registration_id; ?>">
          <div id="matrixRows" class="space-y-6">
            <div class="p-12 text-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200">
               <div class="text-5xl mb-4 opacity-30">⚡</div>
               <p class="text-slate-500 font-medium">Select tests from the sidebar to populate the matrix</p>
            </div>
          </div>
          <div class="mt-10 flex flex-wrap gap-4 justify-between items-center pt-8 border-t border-slate-100">
            <a href="biomech_export_raw_data.php?case_id=<?php echo (int)$case_id; ?>" class="flex items-center gap-2 px-6 py-3 rounded-2xl bg-white border border-slate-200 text-slate-700 text-sm font-bold shadow-sm hover:shadow-md transition">
              📥 Export to Excel
            </a>
            <div class="flex gap-4">
              <button type="submit" name="save_testing_data" value="1" class="px-8 py-3 rounded-2xl bg-white border-2 border-blue-600 text-blue-600 text-sm font-black hover:bg-blue-50 transition">
                Save Progress
              </button>
              <button type="submit" name="move_to_analysis" value="1" class="px-8 py-3 rounded-2xl bg-[#005af5] text-white text-sm font-black shadow-lg shadow-blue-500/30 hover:bg-blue-700 transition transform hover:-translate-y-0.5 active:translate-y-0">
                Finish Testing →
              </button>
            </div>
          </div>
        </form>
      </section>
    </main>
  </div>
</div>

<script>
const catalog = <?php echo json_encode($catalog, JSON_UNESCAPED_UNICODE); ?>;
const saved = <?php echo json_encode($saved, JSON_UNESCAPED_UNICODE); ?>;
const BENCHMARK_ROWS = <?php echo json_encode($benchmark_rows, JSON_UNESCAPED_UNICODE); ?>;
const ATHLETE_DOB = <?php echo json_encode((string)($ath['dob'] ?? '')); ?>;
const ATHLETE_AGE = <?php echo json_encode($demographic_defaults['age']); ?>;
const ATHLETE_GENDER = <?php echo json_encode((string)($demographic_saved['gender'] ?? $demographic_defaults['gender'] ?? '')); ?>;
const caseId = <?php echo (int)$case_id; ?>;
const CATEGORY_ORDER = ['History & Demographics','Anthropometry','Posture','Mobility & Flexibility','Balance','Power','Strength','Speed','Agility','Endurance','Movement Analysis'];
const FPI6_TEST_NAME = 'Foot Posture Index (FPI-6)';
const FPI6_CRITERIA = [
  'Talar head palpation',
  'Supra/infra malleolar curvature',
  'Calcaneal frontal plane position',
  'Talonavicular prominence',
  'Medial longitudinal arch congruence',
  'Forefoot abduction/adduction'
];
const externalUploadTests = <?php echo json_encode($external_upload_tests, JSON_UNESCAPED_UNICODE); ?>;
const initialAssessmentForm = <?php echo json_encode((isset($_POST['save_demographic_form']) || (($_POST['assessment_form_type'] ?? '') === 'demographic')) ? 'demographic' : 'running'); ?>;

function escAttr(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
}
function escHtml(v) {
  if (v == null) return '';
  return String(v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

const catSel = document.getElementById('categorySelect');
const testsWrap = document.getElementById('testsWrap');
const matrixRows = document.getElementById('matrixRows');
const activeTestsCounter = document.getElementById('activeTestsCounter');
const assessmentFormSelect = document.getElementById('assessmentFormSelect');
const sendAssessmentButton = document.getElementById('sendAssessmentButton');
const runningAssessmentPanel = document.getElementById('runningAssessmentPanel');
const demographicFormPanel = document.getElementById('demographicFormPanel');

function syncAssessmentFormPanel() {
  const selected = assessmentFormSelect ? assessmentFormSelect.value : 'running';
  if (runningAssessmentPanel) runningAssessmentPanel.classList.remove('hidden');
  if (demographicFormPanel) demographicFormPanel.classList.add('hidden');
  if (sendAssessmentButton) {
    if (!selected) sendAssessmentButton.textContent = 'No Forms Available';
    else {
      const selectedLabel = assessmentFormSelect?.options[assessmentFormSelect.selectedIndex]?.textContent || '';
      const verb = selectedLabel.toLowerCase().includes('resend') ? 'Resend' : 'Send';
      sendAssessmentButton.textContent = selected === 'demographic' ? `${verb} Demographic Form` : `${verb} Running Form`;
    }
  }
  document.querySelectorAll('[data-assessment-status]').forEach(panel => {
    panel.classList.toggle('hidden', Boolean(selected) && panel.getAttribute('data-assessment-status') !== selected);
  });
  document.querySelectorAll('[data-assessment-link]').forEach(panel => {
    panel.classList.toggle('hidden', Boolean(selected) && panel.getAttribute('data-assessment-link') !== selected);
  });
  document.querySelectorAll('[data-assessment-view]').forEach(link => {
    link.classList.remove('hidden');
  });
}
if (assessmentFormSelect) {
  assessmentFormSelect.value = window.location.hash === '#demographic' ? 'demographic' : initialAssessmentForm;
  if (assessmentFormSelect.selectedIndex < 0 && assessmentFormSelect.options.length > 0) {
    assessmentFormSelect.selectedIndex = 0;
  }
  assessmentFormSelect.addEventListener('change', syncAssessmentFormPanel);
  window.addEventListener('hashchange', () => {
    if (window.location.hash === '#demographic') {
      assessmentFormSelect.value = 'demographic';
      if (assessmentFormSelect.selectedIndex < 0 && assessmentFormSelect.options.length > 0) {
        assessmentFormSelect.selectedIndex = 0;
      }
      syncAssessmentFormPanel();
    }
  });
  syncAssessmentFormPanel();
}

const byCat = {};
catalog.filter(t => CATEGORY_ORDER.includes(t.category)).forEach(t=>{ if(!byCat[t.category]) byCat[t.category]=[]; byCat[t.category].push(t); });
CATEGORY_ORDER.forEach(c=>{ if(byCat[c]) { const o=document.createElement('option'); o.value=c; o.textContent=c; catSel.appendChild(o); } });

function cleanNumber(v) {
  const raw = String(v || '').replace(/,/g, '').trim();
  if (!/^-?(?:\d+|\d*\.\d+)$/.test(raw)) return null;
  const n = parseFloat(raw);
  return Number.isFinite(n) ? n : null;
}

function normalizeUnit(unit) {
  const raw = String(unit || '').toLowerCase().trim().replace(/\s+/g, '').replace(/²/g, '2');
  const map = {
    s: 'sec',
    secs: 'sec',
    second: 'sec',
    seconds: 'sec',
    mins: 'min',
    minute: 'min',
    minutes: 'min',
    mtr: 'm',
    meter: 'm',
    meters: 'm',
    metre: 'm',
    metres: 'm',
    'kg/m^2': 'kg/m2',
    'kg/m²': 'kg/m2',
    percent: '%',
    percentage: '%',
    degree: 'deg',
    degrees: 'deg',
    counts: 'count',
    rep: 'count',
    reps: 'count'
  };
  return map[raw] || raw;
}

function unitConversionFactor(fromUnit, toUnit) {
  const from = normalizeUnit(fromUnit);
  const to = normalizeUnit(toUnit);
  if (!from || !to || from === to) return 1;
  const factors = {
    'cm>m': 0.01,
    'm>cm': 100,
    'sec>min': 1 / 60,
    'min>sec': 60
  };
  const factor = factors[`${from}>${to}`];
  return Number.isFinite(factor) ? factor : null;
}

function normalizeBenchmarkName(name) {
  return String(name || '')
    .toLowerCase()
    .replace(/\([^)]*\)/g, '')
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();
}

function benchmarkAliases(testName) {
  const key = normalizeBenchmarkName(testName);
  const aliases = {
    'broad jump': ['broad jump'],
    'med ball throw': ['med ball throw', 'seated med ball throw'],
    'seated med ball throw': ['med ball throw', 'seated med ball throw'],
    '30m sprint': ['30m sprint'],
    't test': ['t test', 't test agility'],
    't test agility': ['t test', 't test agility'],
    'pushups': ['pushups', 'push ups'],
    'push ups': ['pushups', 'push ups'],
    'grip strength': ['grip strength', 'hand grip'],
    'hand grip': ['grip strength', 'hand grip'],
    'reactive strength index': ['reactive strength index', 'rsi'],
    'rsi': ['reactive strength index', 'rsi']
  };
  return aliases[key] || [key];
}

function athleteAgeYears() {
  const direct = parseInt(String(ATHLETE_AGE || '').replace(/[^\d-]/g, ''), 10);
  if (Number.isFinite(direct) && direct > 0) return direct;
  if (!ATHLETE_DOB) return null;
  const dob = new Date(ATHLETE_DOB);
  if (Number.isNaN(dob.getTime())) return null;
  const today = new Date();
  let age = today.getFullYear() - dob.getFullYear();
  const monthDelta = today.getMonth() - dob.getMonth();
  if (monthDelta < 0 || (monthDelta === 0 && today.getDate() < dob.getDate())) age--;
  return age > 0 ? age : null;
}

function athleteGender() {
  const gender = String(ATHLETE_GENDER || '').toLowerCase().trim();
  if (gender.startsWith('m')) return 'male';
  if (gender.startsWith('f')) return 'female';
  return '';
}

const benchmarkIndex = BENCHMARK_ROWS.reduce((acc, row) => {
  const key = normalizeBenchmarkName(row.test_name);
  if (!acc[key]) acc[key] = [];
  acc[key].push(row);
  return acc;
}, {});

function findBenchmarkRows(test) {
  const testName = typeof test === 'string' ? test : (test.test_name || '');
  const testCategory = typeof test === 'string' ? '' : String(test.category || '').toLowerCase().trim();
  const testUnit = typeof test === 'string' ? '' : String(test.unit || '');
  const key = normalizeBenchmarkName(testName);
  const aliases = benchmarkAliases(testName);
  let rows = [];
  for (const alias of aliases) {
    const aliasKey = normalizeBenchmarkName(alias);
    if (benchmarkIndex[aliasKey]) rows = rows.concat(benchmarkIndex[aliasKey]);
  }
  const compactKey = key.replace(/\s+/g, '');
  if (!rows.length) {
    const matchedKey = Object.keys(benchmarkIndex).find(k => {
      const compact = k.replace(/\s+/g, '');
      return compact === compactKey || compact.includes(compactKey) || compactKey.includes(compact);
    });
    if (matchedKey) rows = benchmarkIndex[matchedKey];
  }
  return rows
    .filter(row => {
      const rowCategory = String(row.category || '').toLowerCase().trim();
      if (testCategory && rowCategory && rowCategory !== testCategory) return false;
      return unitConversionFactor(testUnit, row.unit || '') !== null;
    })
    .map(row => ({ ...row, _unitFactor: unitConversionFactor(testUnit, row.unit || '') || 1 }));
}

function pickBenchmarkRow(test) {
  const rows = findBenchmarkRows(test);
  if (!rows.length) return null;
  const gender = athleteGender();
  const genderRows = gender ? rows.filter(row => {
    const rowGender = String(row.gender || 'All').toLowerCase().trim();
    return rowGender === 'all' || rowGender === gender;
  }) : rows.filter(row => String(row.gender || 'All').toLowerCase().trim() === 'all');
  const eligibleRows = genderRows.length ? genderRows : rows;
  const age = athleteAgeYears();
  if (age !== null) {
    const exact = eligibleRows.find(row => {
      const minAge = row.min_age === null || row.min_age === '' ? null : parseInt(row.min_age, 10);
      const maxAge = row.max_age === null || row.max_age === '' ? null : parseInt(row.max_age, 10);
      if (minAge === null && maxAge === null) return false;
      if (minAge !== null && age < minAge) return false;
      if (maxAge !== null && age > maxAge) return false;
      return true;
    });
    if (exact) return exact;
  }
  const allAgesRow = eligibleRows.find(row => (row.min_age === null || row.min_age === '') && (row.max_age === null || row.max_age === ''));
  if (allAgesRow) return allAgesRow;
  return age === null ? null : eligibleRows[0];
}

function parseBenchmarkLabel(label, direction) {
  const raw = String(label || '').trim();
  if (!raw || raw === '-') return null;
  const clean = raw
    .replace(/[\u2013\u2014]/g, '-')
    .replace(/\u2265/g, '>=')
    .replace(/\u2264/g, '<=')
    .replace(/\s+/g, ' ');

  const exactRange = clean.match(/^([+-]?\d+(?:\.\d+)?)\s*-\s*([+-]?\d+(?:\.\d+)?)$/);
  if (exactRange) {
    const a = Number(exactRange[1]);
    const b = Number(exactRange[2]);
    return { type: 'range', min: Math.min(a, b), max: Math.max(a, b), raw };
  }

  const nums = (clean.match(/-?\d+(?:\.\d+)?/g) || []).map(Number);

  if (/\bor\b/i.test(clean) && nums.length >= 2) {
    return { type: 'outside', low: Math.min(nums[0], nums[1]), high: Math.max(nums[0], nums[1]), raw };
  }
  if (/^>=|^>/.test(clean) && nums.length) return { type: 'min', min: nums[0], raw };
  if (/^<=|^</.test(clean) && nums.length) return { type: 'max', max: nums[0], raw };
  if (nums.length >= 2) return { type: 'range', min: Math.min(nums[0], nums[1]), max: Math.max(nums[0], nums[1]), raw };
  if (nums.length === 1) {
    if (direction === 'lower_better') return { type: 'max', max: nums[0], raw };
    if (direction === 'within_range') return { type: 'range', min: nums[0], max: nums[0], raw };
    return { type: 'min', min: nums[0], raw };
  }
  return null;
}
function valueMatchesRule(value, rule) {
  if (!rule) return false;
  if (rule.type === 'min') return value >= rule.min;
  if (rule.type === 'max') return value <= rule.max;
  if (rule.type === 'range') return value >= rule.min && value <= rule.max;
  if (rule.type === 'outside') return value < rule.low || value >= rule.high;
  return false;
}

function benchmarkRuleText(row, gradeKey) {
  const label = row[gradeKey + '_label'];
  if (label) return label;
  const minRaw = row[gradeKey + '_min'];
  const maxRaw = row[gradeKey + '_max'];
  const hasMin = minRaw !== null && minRaw !== '';
  const hasMax = maxRaw !== null && maxRaw !== '';
  const min = hasMin ? Number(minRaw) : null;
  const max = hasMax ? Number(maxRaw) : null;
  if (hasMin && hasMax) return `${min} - ${max}`;
  if (hasMin && row.direction !== 'lower_better') return `>= ${min}`;
  if (hasMax) return `<= ${max}`;
  return '';
}

function gradeValue(test, rawValue) {
  const value = cleanNumber(rawValue);
  if (value === null) return null;
  const row = pickBenchmarkRow(test);
  if (!row) return null;
  const benchmarkValue = value * (row._unitFactor || 1);
  const direction = row.direction || 'higher_better';
  const grades = [
    ['Excellent', benchmarkRuleText(row, 'excellent'), 'excellent', row.interpretation_excellent],
    ['Good', benchmarkRuleText(row, 'good'), 'good', row.interpretation_good],
    ['Average', benchmarkRuleText(row, 'average'), 'average', row.interpretation_average],
    ['Poor', row.poor_label || '', 'poor', row.interpretation_poor]
  ];

  for (const [label, display, key, interpretation] of grades) {
    const rule = parseBenchmarkLabel(display, direction);
    if (valueMatchesRule(benchmarkValue, rule)) {
      return { grade: label, key, benchmark: row, ruleText: display || '', interpretation: interpretation || '' };
    }
  }
  return { grade: 'Poor', key: 'poor', benchmark: row, ruleText: row.poor_label || 'Outside benchmark', interpretation: row.interpretation_poor || '' };
}

function gradeClass(key) {
  if (key === 'excellent') return 'bg-emerald-50 text-emerald-700 border-emerald-200';
  if (key === 'good') return 'bg-blue-50 text-blue-700 border-blue-200';
  if (key === 'average') return 'bg-amber-50 text-amber-700 border-amber-200';
  if (key === 'poor') return 'bg-rose-50 text-rose-700 border-rose-200';
  return 'bg-slate-50 text-slate-400 border-slate-200';
}

function inputGradeClass(key) {
  if (key === 'excellent') return 'bg-emerald-50 border-emerald-300 text-emerald-900';
  if (key === 'good') return 'bg-blue-50 border-blue-300 text-blue-900';
  if (key === 'average') return 'bg-amber-50 border-amber-300 text-amber-900';
  if (key === 'poor') return 'bg-rose-50 border-rose-300 text-rose-900';
  return '';
}

function resetInputGrade(input) {
  input.classList.remove(
    'bg-emerald-50', 'border-emerald-300', 'text-emerald-900',
    'bg-blue-50', 'border-blue-300', 'text-blue-900',
    'bg-amber-50', 'border-amber-300', 'text-amber-900',
    'bg-rose-50', 'border-rose-300', 'text-rose-900'
  );
}

function setBadge(badge, result, emptyText) {
  if (!badge) return;
  badge.className = 'mt-1 inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider ' + (result ? gradeClass(result.key) : 'bg-slate-50 text-slate-400 border-slate-200');
  badge.textContent = result ? `${result.grade}${result.ruleText ? ' / ' + result.ruleText : ''}` : emptyText;
  badge.title = result && result.interpretation ? result.interpretation : '';
  const interpretationEl = document.querySelector(`[data-grade-interpretation-for="${badge.id}"]`);
  if (interpretationEl) {
    interpretationEl.textContent = result && result.interpretation ? result.interpretation : '';
  }
}

function applyBenchmarkGrade(input, test, badgeId) {
  resetInputGrade(input);
  const result = gradeValue(test, input.value);
  if (result) input.classList.add(...inputGradeClass(result.key).split(' '));
  setBadge(document.getElementById(badgeId), result, 'Awaiting grade');
  return result;
}

function calcFinal(values, aggregation) {
  const nums = values.map(cleanNumber).filter(v => v !== null);
  if (!nums.length) return values.find(v => String(v || '').trim() !== '') || '';
  const method = String(aggregation || '').toLowerCase();
  if (method === 'avg' || method === 'mean') return (nums.reduce((a,b)=>a+b,0) / nums.length).toFixed(3).replace(/\.?0+$/, '');
  if (method === 'sum') return nums.reduce((a,b)=>a+b,0).toFixed(3).replace(/\.?0+$/, '');
  if (method === 'median') {
    const sorted = nums.slice().sort((a,b) => a - b);
    const mid = Math.floor(sorted.length / 2);
    return String(sorted.length % 2 ? sorted[mid] : ((sorted[mid - 1] + sorted[mid]) / 2).toFixed(3).replace(/\.?0+$/, ''));
  }
  if (method === 'max') return String(Math.max(...nums));
  if (method === 'min') return String(Math.min(...nums));
  return String(nums[0]);
}

function aggregationLabel(aggregation) {
  const method = String(aggregation || '').toLowerCase();
  if (method === 'avg' || method === 'mean') return 'Mean';
  if (method === 'median') return 'Median';
  if (method === 'max') return 'Max';
  if (method === 'min') return 'Min';
  if (method === 'sum') return 'Sum';
  return 'Single Value';
}

function footTypeMeta(score) {
  const n = cleanNumber(score);
  if (n === null) return { label: '', className: 'hidden' };
  if (n >= 0 && n <= 5) return { label: 'Neutral', className: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
  if (n >= 6 && n <= 9) return { label: 'Slight Pronation', className: 'bg-orange-50 text-orange-700 border-orange-200' };
  if (n >= 10) return { label: 'Increased Pronation', className: 'bg-red-50 text-red-700 border-red-200' };
  if (n <= -1 && n >= -4) return { label: 'Slight Supination', className: 'bg-orange-50 text-orange-700 border-orange-200' };
  if (n <= -5) return { label: 'Increased Supination', className: 'bg-red-50 text-red-700 border-red-200' };
  return { label: '', className: 'hidden' };
}

function buildSelector(cat){
  testsWrap.innerHTML='';
  if(!cat) {
    testsWrap.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl"><p class="text-sm text-slate-400">Select a category above</p></div>';
    return;
  }
  (byCat[cat]||[]).forEach(t=>{
    const id='testchk_'+t.id;
    const isSaved = saved[t.id] ? true : false;
    const d=document.createElement('label');
    d.className='flex items-center gap-3 text-sm bg-white rounded-2xl px-4 py-3 border border-slate-100 cursor-pointer hover:border-blue-300 hover:shadow-sm transition';
    d.innerHTML=`<input type="checkbox" id="${id}" ${isSaved?'checked':''} data-test="${escAttr(JSON.stringify(t))}" class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20 transition"> 
                 <div class="flex-1"><p class="font-bold text-[#0a192f]">${escHtml(t.test_name)}</p><p class="text-[10px] text-slate-400 font-medium uppercase tracking-wider">${escHtml(t.parameter_group || t.data_type)} - ${escHtml(t.data_type)}${t.unit ? ' - ' + escHtml(t.unit) : ''}</p></div>`;
    testsWrap.appendChild(d);
    d.querySelector('input').addEventListener('change', e=>toggleRow(t, e.target.checked));
    if(isSaved) toggleRow(t, true);
  });
}

function rowHtml(t){
  const s = saved[t.id] || {};
  const fp = s.file_path || '';
  const fpLabel = fp.split('/').pop() || 'Click to select file';
  return `<div id="row_${t.id}" class="group rounded-3xl border border-slate-100 bg-white p-6 hover:border-blue-100 hover:shadow-xl hover:shadow-blue-900/5 transition duration-300">
    <input type="hidden" name="selected_tests[]" value="${t.id}">
    <div class="flex items-center justify-between mb-4 pb-4 border-b border-slate-50">
       <div>
         <h3 class="font-black text-lg text-[#0a192f]">${escHtml(t.test_name)}</h3>
         <p class="text-[10px] text-blue-500 font-black uppercase tracking-widest">${escHtml(t.category)}</p>
       </div>
       <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600 group-hover:rotate-12 transition">📐</div>
    </div>
    
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 1</label>
        <input name="trial_1[${t.id}]" value="${escAttr(s.trial_1_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 2</label>
        <input name="trial_2[${t.id}]" value="${escAttr(s.trial_2_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial 3</label>
        <input name="trial_3[${t.id}]" value="${escAttr(s.trial_3_value||'')}" placeholder="0.00" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
    </div>
    
    <div class="mt-6 flex flex-wrap lg:flex-nowrap items-start gap-4">
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Supplementary File</label>
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="hidden" name="file_path[${t.id}]" id="fp_${t.id}" value="${escAttr(fp)}">
          <input type="file" id="file_${t.id}" class="hidden" accept=".pdf,.xls,.xlsx,.png,.jpg,.jpeg,.webp">
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" onclick="document.getElementById('file_${t.id}').click()">Upload Files</button>
          <span id="file_label_${t.id}" class="text-[10px] text-slate-500 truncate px-2">${escHtml(fpLabel)}</span>
        </div>
      </div>
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Clinical Observations</label>
        <textarea name="notes[${t.id}]" rows="1" placeholder="Add specific notes for this test..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.notes||'')}</textarea>
      </div>
    </div>
  </div>`;
}

function rowHtmlDynamic(t){
  const s = saved[t.id] || {};
  const fp = s.file_path || '';
  const fpLabel = fp.split('/').pop() || 'Click to select file';
  const isMulti = t.data_type === 'Multiple Trials';
  const isFileOnly = t.data_type === 'File Upload';
  const isFpi6 = String(t.test_name || '').includes('FPI-6');
  const aggregation = isFpi6 ? 'sum' : (s.aggregation_method || t.aggregation_method || 'mean');
  const unit = t.unit || '';
  const savedTrialCount = parseInt(s.trial_count || t.trial_count || 3, 10);
  const maxTrialCount = isFpi6 ? 6 : 6;
  const trialCount = isMulti ? (isFpi6 ? 6 : Math.max(1, Math.min(maxTrialCount, savedTrialCount || 3))) : 1;
  const savedValues = [s.trial_1_value || '', s.trial_2_value || '', s.trial_3_value || '', s.trial_4_value || '', s.trial_5_value || '', s.trial_6_value || ''];
  const finalValue = s.final_value || calcFinal(savedValues.slice(0, trialCount), aggregation);
  const footType = isFpi6 ? footTypeMeta(finalValue) : null;
  const min = t.min_value !== null && t.min_value !== undefined ? `min="${escAttr(t.min_value)}"` : '';
  const max = t.max_value !== null && t.max_value !== undefined ? `max="${escAttr(t.max_value)}"` : '';
  const numericType = !isFileOnly && (unit || t.min_value !== null || t.max_value !== null || findBenchmarkRows(t).length) ? 'number' : 'text';
  const inputMode = numericType === 'number' ? 'decimal' : 'text';
  const trialInputs = isMulti ? `
    <div class="mb-4 flex flex-wrap items-end gap-3">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Trial Count</label>
        <input type="number" min="${isFpi6 ? '6' : '1'}" max="${maxTrialCount}" name="trial_count[${t.id}]" id="trial_count_${t.id}" value="${trialCount}" data-trial-count="${t.id}" ${isFpi6 ? 'readonly' : ''} class="w-24 rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
      </div>
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Aggregation Method</label>
        <select name="aggregation_method[${t.id}]" id="aggregation_${t.id}" data-aggregation-select="${t.id}" ${isFpi6 ? 'disabled' : ''} class="rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
          ${['mean','median','max','min','sum'].map(method => `<option value="${method}" ${method === aggregation ? 'selected' : ''}>${method}</option>`).join('')}
        </select>
        ${isFpi6 ? `<input type="hidden" name="aggregation_method[${t.id}]" value="sum">` : ''}
      </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-3 xl:grid-cols-6 gap-4">
      ${[1,2,3,4,5,6].map(i => `<div class="space-y-1.5" data-trial-slot="${t.id}" data-trial-index="${i}" ${i > trialCount ? 'style="display:none"' : ''}>
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">${isFpi6 ? escHtml(FPI6_CRITERIA[i - 1]) : 'Trial ' + i}${unit && !isFpi6 ? ' (' + escHtml(unit) + ')' : ''}</label>
        <input type="${numericType}" inputmode="${inputMode}" step="any" ${min} ${max} data-trial-input="${t.id}" data-test-name="${escAttr(t.test_name)}" data-grade-badge-id="grade_${t.id}_${i}" name="trial_${i}[${t.id}]" value="${escAttr(s['trial_' + i + '_value']||'')}" placeholder="${isFpi6 ? '-2 to +2' : '0.00'}" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">
        <span id="grade_${t.id}_${i}" class="mt-1 inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider bg-slate-50 text-slate-400 border-slate-200">Awaiting grade</span>
        <p data-grade-interpretation-for="grade_${t.id}_${i}" class="mt-1 text-[10px] font-semibold text-slate-400 leading-snug"></p>
      </div>`).join('')}
    </div>` : `
    <div class="grid grid-cols-1 gap-4">
      <div class="space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">${isFileOnly ? 'Observation / Summary' : 'Value'}${unit ? ' (' + escHtml(unit) + ')' : ''}</label>
        ${isFileOnly ? `<textarea data-trial-input="${t.id}" data-test-name="${escAttr(t.test_name)}" data-grade-badge-id="grade_${t.id}_1" name="trial_1[${t.id}]" rows="3" placeholder="Add observational input or paste extracted text..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.trial_1_value||'')}</textarea>` : `<input type="${numericType}" inputmode="${inputMode}" step="any" ${min} ${max} data-trial-input="${t.id}" data-test-name="${escAttr(t.test_name)}" data-grade-badge-id="grade_${t.id}_1" name="trial_1[${t.id}]" value="${escAttr(s.trial_1_value||'')}" placeholder="${unit ? 'Enter ' + escAttr(unit) : 'Enter value'}" class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-3 text-sm font-bold focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none">`}
        <span id="grade_${t.id}_1" class="mt-1 inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider bg-slate-50 text-slate-400 border-slate-200">Awaiting grade</span>
        <p data-grade-interpretation-for="grade_${t.id}_1" class="mt-1 text-[10px] font-semibold text-slate-400 leading-snug"></p>
        <input type="hidden" name="trial_count[${t.id}]" value="1">
        <input type="hidden" name="aggregation_method[${t.id}]" value="${escAttr(aggregation)}">
        <input type="hidden" name="trial_2[${t.id}]" value="">
        <input type="hidden" name="trial_3[${t.id}]" value="">
        <input type="hidden" name="trial_4[${t.id}]" value="">
        <input type="hidden" name="trial_5[${t.id}]" value="">
        <input type="hidden" name="trial_6[${t.id}]" value="">
      </div>
    </div>`;
  return `<div id="row_${t.id}" class="group rounded-3xl border border-slate-100 bg-white p-6 hover:border-blue-100 hover:shadow-xl hover:shadow-blue-900/5 transition duration-300">
    <input type="hidden" name="selected_tests[]" value="${t.id}">
    <input type="hidden" name="source_type[${t.id}]" id="source_${t.id}" value="${escAttr(s.source_type || (fp ? 'external' : 'manual'))}">
    <input type="hidden" name="source_file_reference[${t.id}]" id="source_file_${t.id}" value="${escAttr(s.source_file_reference || fp)}">
    <div class="flex items-center justify-between gap-4 mb-4 pb-4 border-b border-slate-50">
       <div>
         <h3 class="font-black text-lg text-[#0a192f]">${escHtml(t.test_name)}</h3>
         <p class="text-[10px] text-blue-500 font-black uppercase tracking-widest">${escHtml(t.category)}${t.parameter_group ? ' / ' + escHtml(t.parameter_group) : ''}</p>
       </div>
       <div class="text-right min-w-[120px]">
         <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">${aggregationLabel(aggregation)}</p>
         <p class="text-lg font-black text-[#0a192f]"><span id="final_${t.id}">${escHtml(finalValue)}</span>${unit ? ' <span class="text-xs text-slate-400">' + escHtml(unit) + '</span>' : ''}</p>
         <span id="grade_final_${t.id}" class="mt-1 inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider bg-slate-50 text-slate-400 border-slate-200">Awaiting grade</span>
         <p data-grade-interpretation-for="grade_final_${t.id}" class="mt-1 text-[10px] font-semibold text-slate-400 leading-snug"></p>
         ${isFpi6 ? `<span id="foot_type_${t.id}" class="mt-1 inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider ${escAttr(footType.className)}">${escHtml(footType.label)}</span>` : ''}
       </div>
    </div>
    ${trialInputs}
    <div class="mt-6 flex flex-wrap lg:flex-nowrap items-start gap-4">
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">External Software File</label>
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="hidden" name="file_path[${t.id}]" id="fp_${t.id}" value="${escAttr(fp)}">
          <input type="file" id="file_${t.id}" class="hidden" accept=".pdf,.xls,.xlsx,.png,.jpg,.jpeg,.webp">
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" onclick="document.getElementById('file_${t.id}').click()">Upload</button>
          <span id="file_label_${t.id}" class="text-[10px] text-slate-500 truncate px-2">${escHtml(fpLabel)}</span>
        </div>
        <p id="extract_status_${t.id}" class="text-[10px] text-slate-400 ml-1">${s.source_type === 'external' ? 'External source linked' : 'Manual entry'}</p>
      </div>
      <div class="w-full lg:w-1/2 space-y-1.5">
        <label class="text-[10px] font-bold text-slate-400 uppercase ml-1">Notes</label>
        <textarea name="notes[${t.id}]" rows="1" placeholder="Add clinical notes..." class="w-full rounded-2xl border-slate-200 bg-slate-50 px-4 py-2.5 text-xs font-medium focus:bg-white focus:ring-4 focus:ring-blue-500/10 transition outline-none resize-none">${escHtml(s.notes||'')}</textarea>
      </div>
    </div>
  </div>`;
}

let activeRowsCount = 0;
function updateCounter(){
    activeTestsCounter.textContent = activeRowsCount;
}

function toggleRow(t, on){ 
    const id='row_'+t.id; 
    const ex=document.getElementById(id); 
    if(on && !ex){ 
        if(activeRowsCount === 0) matrixRows.innerHTML = '';
        matrixRows.insertAdjacentHTML('beforeend', rowHtmlDynamic(t)); 
        bindUpload(t.id);
        bindCalculation(t);
        activeRowsCount++;
    } if(!on && ex){ 
        ex.remove(); 
        activeRowsCount--;
        if(activeRowsCount === 0) {
            matrixRows.innerHTML = '<div class="p-12 text-center bg-slate-50 rounded-3xl border-2 border-dashed border-slate-200"><div class="text-5xl mb-4 opacity-30">⚡</div><p class="text-slate-500 font-medium">Select tests from the sidebar to populate the matrix</p></div>';
        }
    } 
    updateCounter();
}

function bindCalculation(t) {
  const inputs = Array.from(document.querySelectorAll(`[data-trial-input="${t.id}"]`));
  const finalEl = document.getElementById('final_' + t.id);
  const footTypeEl = document.getElementById('foot_type_' + t.id);
  const countInput = document.getElementById('trial_count_' + t.id);
  const aggregationSelect = document.getElementById('aggregation_' + t.id);
  const update = () => {
    if (!finalEl) return;
    const isFpi6 = String(t.test_name || '').includes('FPI-6');
    const trialCount = countInput ? (isFpi6 ? 6 : Math.max(1, Math.min(6, parseInt(countInput.value || '3', 10) || 3))) : inputs.length;
    if (countInput) countInput.value = String(trialCount);
    document.querySelectorAll(`[data-trial-slot="${t.id}"]`).forEach(slot => {
      const idx = parseInt(slot.getAttribute('data-trial-index') || '1', 10);
      slot.style.display = idx <= trialCount ? '' : 'none';
    });
    const method = isFpi6 ? 'sum' : (aggregationSelect ? aggregationSelect.value : (t.aggregation_method || 'mean'));
    const finalValue = calcFinal(inputs.slice(0, trialCount).map(input => input.value), method);
    finalEl.textContent = finalValue;
    inputs.forEach((input, index) => {
      const idx = index + 1;
      if (index < trialCount && String(input.value || '').trim() !== '') {
        applyBenchmarkGrade(input, t, input.getAttribute('data-grade-badge-id') || `grade_${t.id}_${idx}`);
      } else {
        resetInputGrade(input);
        setBadge(document.getElementById(input.getAttribute('data-grade-badge-id') || `grade_${t.id}_${idx}`), null, 'Awaiting grade');
      }
    });
    setBadge(document.getElementById('grade_final_' + t.id), gradeValue(t, finalValue), 'No benchmark');
    if (footTypeEl && String(t.test_name || '').includes('FPI-6')) {
      const meta = footTypeMeta(finalValue);
      footTypeEl.textContent = meta.label;
      footTypeEl.className = `mt-1 inline-flex items-center rounded-full border px-2.5 py-1 text-[10px] font-black uppercase tracking-wider ${meta.className}`;
    }
  };
  inputs.forEach(input => input.addEventListener('input', update));
  if (countInput) countInput.addEventListener('input', update);
  if (aggregationSelect) aggregationSelect.addEventListener('change', update);
  update();
}

function bindUpload(testId){
  const input = document.getElementById('file_'+testId); if(!input) return;
  input.addEventListener('change', ()=>{
    if(!input.files || !input.files[0]) return;
    const btn = input.nextElementSibling;
    const originalText = btn.textContent;
    btn.textContent = 'Uploading...';
    btn.disabled = true;

    const fd = new FormData(); fd.append('case_id', String(caseId)); fd.append('test_catalog_id', String(testId)); fd.append('upload_file', input.files[0]);
    fetch('biomech_upload.php',{method:'POST', body:fd}).then(r=>r.json()).then(d=>{
      btn.textContent = originalText;
      btn.disabled = false;
      if(!d.ok){ alert(d.message||'Upload failed'); return; }
      document.getElementById('fp_'+testId).value = d.file_path || '';
      const source = document.getElementById('source_'+testId);
      const sourceFile = document.getElementById('source_file_'+testId);
      if (source) source.value = 'external';
      if (sourceFile) sourceFile.value = d.file_path || '';
      document.getElementById('file_label_'+testId).textContent = d.file_path.split('/').pop() || 'Uploaded';
      const status = document.getElementById('extract_status_'+testId);
      const extracted = d.extracted_values || {};
      const values = Object.values(extracted).filter(v => String(v || '').trim() !== '');
      const trialInputs = Array.from(document.querySelectorAll(`[data-trial-input="${testId}"]`));
      if (values.length && trialInputs.length) {
        const countInput = document.getElementById('trial_count_' + testId);
        if (countInput) {
          const currentCount = parseInt(countInput.value || '3', 10) || 3;
          countInput.value = String(Math.max(currentCount, Math.min(6, values.length)));
        }
        trialInputs.forEach((el, idx) => {
          if (values[idx] !== undefined) el.value = values[idx];
        });
        trialInputs[0].dispatchEvent(new Event('input'));
        if (status) status.textContent = 'Extracted values auto-filled from upload';
      } else if (status) {
        status.textContent = d.extraction_message || 'File linked; no values detected for auto-fill';
      }
    }).catch(()=>{
        btn.textContent = originalText;
        btn.disabled = false;
        alert('Upload failed');
    });
  }, {once:true});
}

catSel.addEventListener('change', ()=>buildSelector(catSel.value));

const externalUploadCategory = document.getElementById('externalUploadCategory');
const externalUploadTestsWrap = document.getElementById('externalUploadTestsWrap');
const externalUploadSelectAll = document.getElementById('externalUploadSelectAll');

function renderExternalUploadTests(category) {
  if (!externalUploadTestsWrap) return;
  const tests = externalUploadTests[category] || [];
  externalUploadTestsWrap.innerHTML = '';
  if (externalUploadSelectAll) {
    externalUploadSelectAll.checked = false;
    externalUploadSelectAll.disabled = tests.length === 0;
  }
  if (!tests.length) {
    externalUploadTestsWrap.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-100 rounded-3xl"><p class="text-sm text-slate-400">Select a category to show tests</p></div>';
    return;
  }

  tests.forEach((testName, index) => {
    const row = document.createElement('div');
    row.className = 'rounded-2xl border border-slate-100 bg-white p-4 grid grid-cols-1 lg:grid-cols-12 gap-3 items-center';
    row.innerHTML = `
      <label class="lg:col-span-5 flex items-center gap-3 cursor-pointer">
        <input type="checkbox" name="selected_external_tests[]" value="${escAttr(testName)}" data-external-test-checkbox class="w-5 h-5 rounded-lg border-slate-300 text-blue-600 focus:ring-blue-500/20">
        <span class="text-sm font-black text-[#0a192f]">${escHtml(testName)}</span>
      </label>
      <div class="lg:col-span-7">
        <div class="flex items-center gap-2 p-1 bg-slate-50 border border-slate-200 rounded-2xl">
          <input type="file" id="externalUploadFile_${index}" name="external_upload_files[${escAttr(testName)}]" class="hidden" accept=".pdf,.csv,.xlsx,.jpg,.jpeg,.png" data-external-file-input>
          <button type="button" class="whitespace-nowrap px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold shadow-sm hover:shadow-md transition" data-external-file-button>Select File</button>
          <span class="text-xs text-slate-500 truncate px-2" data-external-file-name>No file selected</span>
        </div>
      </div>`;
    const checkbox = row.querySelector('[data-external-test-checkbox]');
    const fileInput = row.querySelector('[data-external-file-input]');
    const fileButton = row.querySelector('[data-external-file-button]');
    const fileName = row.querySelector('[data-external-file-name]');
    fileButton.addEventListener('click', () => {
      checkbox.checked = true;
      fileInput.click();
    });
    fileInput.addEventListener('change', () => {
      if (fileInput.files && fileInput.files[0]) {
        checkbox.checked = true;
        fileName.textContent = fileInput.files[0].name;
      } else {
        fileName.textContent = 'No file selected';
      }
      syncExternalUploadSelectAll();
    });
    checkbox.addEventListener('change', () => {
      if (!checkbox.checked) {
        fileInput.value = '';
        fileName.textContent = 'No file selected';
      }
      syncExternalUploadSelectAll();
    });
    externalUploadTestsWrap.appendChild(row);
  });
}

function syncExternalUploadSelectAll() {
  if (!externalUploadSelectAll || !externalUploadTestsWrap) return;
  const boxes = Array.from(externalUploadTestsWrap.querySelectorAll('[data-external-test-checkbox]'));
  externalUploadSelectAll.checked = boxes.length > 0 && boxes.every(box => box.checked);
}

if (externalUploadCategory && externalUploadTestsWrap) {
  externalUploadCategory.addEventListener('change', () => {
    renderExternalUploadTests(externalUploadCategory.value);
  });
}

if (externalUploadSelectAll && externalUploadTestsWrap) {
  externalUploadSelectAll.addEventListener('change', () => {
    const boxes = Array.from(externalUploadTestsWrap.querySelectorAll('[data-external-test-checkbox]'));
    boxes.forEach(box => {
      box.checked = externalUploadSelectAll.checked;
      if (!box.checked) {
        const row = box.closest('.rounded-2xl');
        const fileInput = row ? row.querySelector('[data-external-file-input]') : null;
        const fileName = row ? row.querySelector('[data-external-file-name]') : null;
        if (fileInput) fileInput.value = '';
        if (fileName) fileName.textContent = 'No file selected';
      }
    });
  });
}

document.querySelectorAll('[data-copy-running-link]').forEach((button) => {
  button.addEventListener('click', async () => {
    const link = button.getAttribute('data-copy-running-link') || '';
    if (!link) return;

    try {
      await navigator.clipboard.writeText(link);
      const originalText = button.textContent;
      button.textContent = 'Copied';
      setTimeout(() => {
        button.textContent = originalText;
      }, 1500);
    } catch (error) {
      window.prompt('Copy this running assessment link:', link);
    }
  });
});
</script>
</body></html>
