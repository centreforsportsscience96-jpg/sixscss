<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/billing_calculator.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

$athlete_id = (int)($_GET['athlete_id'] ?? 0);
if ($athlete_id <= 0) {
    echo json_encode(['ok' => false, 'message' => 'Invalid athlete id']);
    exit;
}

try {
    $conn = billing_db_connect();
    ensure_billing_schema($conn);
    $ath = fetch_athlete_row($conn, $athlete_id);
    if (!$ath) throw new Exception('Athlete not found');

    $category = detect_billing_category($conn, $athlete_id);
    $dyesCount = get_dyes_session_count($conn);
    $suggestedBaseIds = suggested_base_treatment_ids_from_visit_purpose($conn, $ath['visit_purpose'] ?? '');
    $catSuggestedIds = get_category_suggested_treatment_ids($conn, $category);
    $suggestedBaseIds = array_values(array_unique(array_merge($suggestedBaseIds, $catSuggestedIds)));
    $user_package_id = (int)($_GET['user_package_id'] ?? $_GET['package_id'] ?? 0);
    $packageDetails = get_counselling_selected_package($conn, $athlete_id, $user_package_id);

    $has_col = function($name) use ($conn) {
        $db_res = $conn->query("SELECT DATABASE() AS d");
        $db_row = $db_res ? $db_res->fetch_assoc() : null;
        $db = $conn->real_escape_string((string)($db_row['d'] ?? ''));
        $col = $conn->real_escape_string($name);
        $q = "SELECT 1 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = '" . $db . "'
                AND TABLE_NAME = 'treatment_prices'
                AND COLUMN_NAME = '" . $col . "'
              LIMIT 1";
        $r = $conn->query($q);
        return $r && $r->num_rows > 0;
    };
    $tp_has_full_body_opt = $has_col('has_full_body_option');
    $tp_has_full_body_amt = $has_col('full_body_amount');
    $tp_has_per_region_opt = $has_col('has_per_region_option');
    $tp_has_per_region_amt = $has_col('per_region_amount');

    $treatments = [];
    $r = $conn->query("SELECT
            id,
            treatment_name,
            amount,
            " . ($tp_has_full_body_opt ? "has_full_body_option" : "0 AS has_full_body_option") . ",
            " . ($tp_has_full_body_amt ? "full_body_amount" : "NULL AS full_body_amount") . ",
            " . ($tp_has_per_region_opt ? "has_per_region_option" : "0 AS has_per_region_option") . ",
            " . ($tp_has_per_region_amt ? "per_region_amount" : "NULL AS per_region_amount") . ",
            CASE
                WHEN amount > 0 THEN amount
                WHEN " . ($tp_has_full_body_opt ? "has_full_body_option = 1" : "0 = 1") . " AND " . ($tp_has_full_body_amt ? "COALESCE(full_body_amount, 0) > 0" : "0 = 1") . " THEN full_body_amount
                WHEN " . ($tp_has_per_region_opt ? "has_per_region_option = 1" : "0 = 1") . " AND " . ($tp_has_per_region_amt ? "COALESCE(per_region_amount, 0) > 0" : "0 = 1") . " THEN per_region_amount
                ELSE 0
            END AS effective_amount,
            is_extra_treatment,
            is_active
        FROM treatment_prices
        WHERE (is_active = 1 OR is_extra_treatment = 1)
        ORDER BY is_extra_treatment ASC, treatment_name ASC");
    while ($r && ($row = $r->fetch_assoc())) $treatments[] = $row;

    $categoryMappings = get_all_category_mappings($conn);

    $banks = [];
    $br = $conn->query("SELECT id, bank_name FROM billing_banks WHERE is_active = 1 ORDER BY bank_name ASC");
    while ($br && ($row = $br->fetch_assoc())) $banks[] = $row;

    $conn->close();

    echo json_encode([
        'ok' => true,
        'athlete' => [
            'id' => (int)$ath['id'],
            'full_name' => (string)$ath['full_name'],
            'registration_category' => (string)($ath['category'] ?? ''),
            'billing_category' => $category,
            'visit_purpose' => (string)($ath['visit_purpose'] ?? ''),
        ],
        'dyes_session_count' => $dyesCount,
        'treatments' => $treatments,
        'suggested_base_treatment_ids' => $suggestedBaseIds,
        'package_details' => $packageDetails,
        'category_mappings' => $categoryMappings,
        'banks' => $banks,
    ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) $conn->close();
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}

