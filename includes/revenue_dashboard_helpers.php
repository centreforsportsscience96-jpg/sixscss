<?php
declare(strict_types=1);

function revenue_paid_amount_expression(): string
{
    return "CAST(NULLIF(REPLACE(TRIM(COALESCE(amount_paid,'')), ',', ''), '') AS DECIMAL(12,2))";
}

function revenue_gst_amount_expression(): string
{
    return "CAST(COALESCE(gst_amount, 0) AS DECIMAL(12,2))";
}

function revenue_payment_date_expression(mysqli $conn): string
{
    $hasPaymentDate = $conn->query("SHOW COLUMNS FROM registrations LIKE 'payment_date'");
    if ($hasPaymentDate && $hasPaymentDate->num_rows > 0) {
        return "DATE(COALESCE(`payment_date`, reg_date))";
    }

    return "DATE(reg_date)";
}

function revenue_payment_order_expression(mysqli $conn): string
{
    $hasPaymentDate = $conn->query("SHOW COLUMNS FROM registrations LIKE 'payment_date'");
    if ($hasPaymentDate && $hasPaymentDate->num_rows > 0) {
        return "COALESCE(`payment_date`, reg_date)";
    }

    return 'reg_date';
}

function revenue_paid_where_clause(): string
{
    return "TRIM(COALESCE(amount_paid,'')) <> '' AND " . revenue_paid_amount_expression() . " > 0";
}

function revenue_fetch_summary(mysqli $conn, string $startDate, string $endDate): array
{
    $dateExpr = revenue_payment_date_expression($conn);
    $amountExpr = revenue_paid_amount_expression();
    $gstExpr = revenue_gst_amount_expression();
    $paidWhere = revenue_paid_where_clause();
    $useDateFilter = trim($startDate) !== '' && trim($endDate) !== '';

    $sql = "
        SELECT
            COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(category,''))) = 'intern' THEN $amountExpr ELSE 0 END), 0) AS intern_revenue,
            COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete') THEN $amountExpr ELSE 0 END), 0) AS athlete_revenue,
            COALESCE(SUM(CASE WHEN LOWER(TRIM(COALESCE(category,''))) = 'visitor' THEN $amountExpr ELSE 0 END), 0) AS visitor_revenue,
            COALESCE(SUM($amountExpr), 0) AS total_revenue,
            COALESCE(SUM($gstExpr), 0) AS total_gst,
            COUNT(*) AS completed_bills
        FROM registrations
        WHERE $paidWhere
    ";

    if ($useDateFilter) {
        $sql .= " AND $dateExpr BETWEEN ? AND ?";
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [
            'intern_revenue' => 0.0,
            'athlete_revenue' => 0.0,
            'visitor_revenue' => 0.0,
            'total_revenue' => 0.0,
            'total_gst' => 0.0,
            'completed_bills' => 0,
        ];
    }

    if ($useDateFilter) {
        $stmt->bind_param('ss', $startDate, $endDate);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        return [
            'intern_revenue' => 0.0,
            'athlete_revenue' => 0.0,
            'visitor_revenue' => 0.0,
            'total_revenue' => 0.0,
            'total_gst' => 0.0,
            'completed_bills' => 0,
        ];
    }

    $stmt->bind_result(
        $internRevenue,
        $athleteRevenue,
        $visitorRevenue,
        $totalRevenue,
        $totalGst,
        $completedBills
    );
    $hasRow = $stmt->fetch();
    $stmt->close();

    return [
        'intern_revenue' => $hasRow ? (float) $internRevenue : 0.0,
        'athlete_revenue' => $hasRow ? (float) $athleteRevenue : 0.0,
        'visitor_revenue' => $hasRow ? (float) $visitorRevenue : 0.0,
        'total_revenue' => $hasRow ? (float) $totalRevenue : 0.0,
        'total_gst' => $hasRow ? (float) $totalGst : 0.0,
        'completed_bills' => $hasRow ? (int) $completedBills : 0,
    ];
}

function revenue_fetch_completed_bills(mysqli $conn, string $startDate, string $endDate, int $limit = 100): array
{
    $dateExpr = revenue_payment_date_expression($conn);
    $orderExpr = revenue_payment_order_expression($conn);
    $paidWhere = revenue_paid_where_clause();
    $amountExpr = revenue_paid_amount_expression();
    $useDateFilter = trim($startDate) !== '' && trim($endDate) !== '';
    $safeLimit = max(1, min(500, $limit));

    $sql = "
        SELECT
            id,
            COALESCE(full_name, '') AS full_name,
            COALESCE(category, '') AS category,
            COALESCE(amount_paid, '') AS amount_paid,
            COALESCE(payment_mode, '') AS payment_mode,
            COALESCE(gst_amount, 0) AS gst_amount,
            $dateExpr AS transaction_date,
            $amountExpr AS amount_paid_numeric
        FROM registrations
        WHERE $paidWhere
    ";

    if ($useDateFilter) {
        $sql .= " AND $dateExpr BETWEEN ? AND ?";
    }

    $sql .= "
        ORDER BY $orderExpr DESC, id DESC
        LIMIT $safeLimit
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }

    if ($useDateFilter) {
        $stmt->bind_param('ss', $startDate, $endDate);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }

    $stmt->bind_result(
        $id,
        $fullName,
        $category,
        $amountPaidRaw,
        $paymentMode,
        $gstAmount,
        $transactionDate,
        $amountPaidNumeric
    );
    $rows = [];
    while ($stmt->fetch()) {
        $rows[] = [
            'id' => $id,
            'full_name' => $fullName,
            'category' => $category,
            'amount_paid' => $amountPaidRaw,
            'payment_mode' => $paymentMode,
            'gst_amount' => $gstAmount,
            'transaction_date' => $transactionDate,
            'amount_paid_numeric' => $amountPaidNumeric,
        ];
    }
    $stmt->close();

    return $rows;
}
