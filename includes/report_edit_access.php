<?php
/**
 * Report edit access requests (IT approval workflow) — used by all Specialist report types.
 * context_type + context_id identify the report (e.g. biomech_case + case id).
 */

declare(strict_types=1);

function report_edit_ensure_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS report_edit_access_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requester_user_id INT NOT NULL,
        context_type VARCHAR(64) NOT NULL,
        context_id INT NOT NULL,
        subject VARCHAR(255) NOT NULL,
        description TEXT NOT NULL,
        status ENUM('pending','approved','declined') NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        resolved_at DATETIME NULL DEFAULT NULL,
        resolved_by_user_id INT NULL DEFAULT NULL,
        KEY idx_requester (requester_user_id),
        KEY idx_context (context_type, context_id),
        KEY idx_status (status),
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS report_edit_grants (
        id INT AUTO_INCREMENT PRIMARY KEY,
        request_id INT NOT NULL,
        specialist_user_id INT NOT NULL,
        context_type VARCHAR(64) NOT NULL,
        context_id INT NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_grant_lookup (specialist_user_id, context_type, context_id, active),
        KEY idx_request (request_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** One self-service edit per row for the owning specialist; further edits need IT grant. */
function report_edit_ensure_specialist_free_edit_column(mysqli $conn, string $table): void
{
    $tableEsc = $conn->real_escape_string($table);
    $check = $conn->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE 'specialist_free_edit_used'");
    if (!$check || $check->num_rows === 0) {
        $conn->query(
            "ALTER TABLE `{$tableEsc}` ADD COLUMN specialist_free_edit_used TINYINT(1) NOT NULL DEFAULT 0"
        );
    }
}

/** Backwards-compatible alias used by physio_report_view.php / save_physio_report_edit.php */
function report_edit_physio_ensure_specialist_free_edit_column(mysqli $conn): void
{
    report_edit_ensure_specialist_free_edit_column($conn, 'physio_session_reports');
}

function report_edit_notify_user(mysqli $conn, int $recipient_user_id, string $subject, string $body, int $sender_user_id): bool
{
    $conn->query("CREATE TABLE IF NOT EXISTS system_messages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_user_id INT NOT NULL,
        recipient_type ENUM('all', 'role', 'department', 'user') NOT NULL,
        recipient_id VARCHAR(80) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        body TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_recipient (recipient_type, recipient_id),
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $st = $conn->prepare("INSERT INTO system_messages (sender_user_id, recipient_type, recipient_id, subject, body, created_at) VALUES (?, 'user', ?, ?, ?, NOW())");
    if (!$st) {
        return false;
    }
    $rid = (string)$recipient_user_id;
    $st->bind_param("isss", $sender_user_id, $rid, $subject, $body);
    $ok = $st->execute();
    $st->close();
    return $ok;
}

function report_edit_count_pending_it(mysqli $conn): int
{
    report_edit_ensure_tables($conn);
    $r = $conn->query("SELECT COUNT(*) AS c FROM report_edit_access_requests WHERE status = 'pending'");
    if ($r && ($row = $r->fetch_assoc())) {
        return (int)($row['c'] ?? 0);
    }
    return 0;
}

function report_edit_has_pending_request(mysqli $conn, int $requester_user_id, string $context_type, int $context_id): bool
{
    report_edit_ensure_tables($conn);
    $st = $conn->prepare("SELECT id FROM report_edit_access_requests WHERE requester_user_id = ? AND context_type = ? AND context_id = ? AND status = 'pending' LIMIT 1");
    $st->bind_param("isi", $requester_user_id, $context_type, $context_id);
    $st->execute();
    $res_obj = $st->get_result();
    $res = $res_obj ? $res_obj->fetch_assoc() : null;
    $st->close();
    return $res !== null;
}

function report_edit_has_active_grant(mysqli $conn, int $specialist_user_id, string $context_type, int $context_id): bool
{
    report_edit_ensure_tables($conn);
    $st = $conn->prepare("SELECT id FROM report_edit_grants WHERE specialist_user_id = ? AND context_type = ? AND context_id = ? AND active = 1 LIMIT 1");
    $st->bind_param("isi", $specialist_user_id, $context_type, $context_id);
    $st->execute();
    $res_obj = $st->get_result();
    $res = $res_obj ? $res_obj->fetch_assoc() : null;
    $st->close();
    return $res !== null;
}

function report_edit_consume_grant(mysqli $conn, int $specialist_user_id, string $context_type, int $context_id): void
{
    $st = $conn->prepare("UPDATE report_edit_grants SET active = 0 WHERE specialist_user_id = ? AND context_type = ? AND context_id = ? AND active = 1");
    $st->bind_param("isi", $specialist_user_id, $context_type, $context_id);
    $st->execute();
    $st->close();
}

function report_edit_create_request(mysqli $conn, int $requester_user_id, string $context_type, int $context_id, string $subject, string $description): array
{
    report_edit_ensure_tables($conn);
    if (report_edit_has_pending_request($conn, $requester_user_id, $context_type, $context_id)) {
        return ['ok' => false, 'message' => 'You already have a pending request for this report.'];
    }
    if (report_edit_has_active_grant($conn, $requester_user_id, $context_type, $context_id)) {
        return ['ok' => false, 'message' => 'You already have edit access for this report.'];
    }
    $st = $conn->prepare("INSERT INTO report_edit_access_requests (requester_user_id, context_type, context_id, subject, description, status) VALUES (?, ?, ?, ?, ?, 'pending')");
    $st->bind_param("isiss", $requester_user_id, $context_type, $context_id, $subject, $description);
    if (!$st->execute()) {
        $st->close();
        return ['ok' => false, 'message' => 'Could not submit request.'];
    }
    $st->close();
    return ['ok' => true, 'id' => (int)$conn->insert_id];
}

function report_edit_resolve(mysqli $conn, int $request_id, bool $approve, int $it_user_id): array
{
    report_edit_ensure_tables($conn);
    $st = $conn->prepare("SELECT * FROM report_edit_access_requests WHERE id = ? AND status = 'pending' LIMIT 1");
    $st->bind_param("i", $request_id);
    $st->execute();
    $req = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$req) {
        return ['ok' => false, 'message' => 'Request not found or already resolved.'];
    }
    $req_uid = (int)$req['requester_user_id'];
    $ctx_type = (string)$req['context_type'];
    $ctx_id = (int)$req['context_id'];

    if ($approve) {
        $up = $conn->prepare("UPDATE report_edit_access_requests SET status = 'approved', resolved_at = NOW(), resolved_by_user_id = ? WHERE id = ?");
        $up->bind_param("ii", $it_user_id, $request_id);
        $up->execute();
        $up->close();

        $gz = $conn->prepare("UPDATE report_edit_grants SET active = 0 WHERE specialist_user_id = ? AND context_type = ? AND context_id = ?");
        $gz->bind_param("isi", $req_uid, $ctx_type, $ctx_id);
        $gz->execute();
        $gz->close();

        $ins = $conn->prepare("INSERT INTO report_edit_grants (request_id, specialist_user_id, context_type, context_id, active) VALUES (?, ?, ?, ?, 1)");
        $ins->bind_param("iisi", $request_id, $req_uid, $ctx_type, $ctx_id);
        $ins->execute();
        $ins->close();

        report_edit_notify_user(
            $conn,
            $req_uid,
            'Report edit access approved',
            'Your request for providing access to edit the report was approved. Open the report from your workflow, make changes, and save. After saving, the report returns to view-only.',
            $it_user_id
        );
        return ['ok' => true];
    }

    $up = $conn->prepare("UPDATE report_edit_access_requests SET status = 'declined', resolved_at = NOW(), resolved_by_user_id = ? WHERE id = ?");
    $up->bind_param("ii", $it_user_id, $request_id);
    $up->execute();
    $up->close();

    report_edit_notify_user(
        $conn,
        $req_uid,
        'Report edit access declined',
        'Your request to provide access to edit the report was declined. If you still need changes, contact IT or submit a new request with more detail.',
        $it_user_id
    );
    return ['ok' => true];
}

function report_edit_context_label(string $context_type, int $context_id): string
{
    if ($context_type === 'biomech_case') {
        return 'Biomechanics report — Case #' . $context_id;
    }
    if ($context_type === 'physio_session_report') {
        return 'Physiotherapy report — Report #' . $context_id;
    }
    if ($context_type === 'psychology_report') {
        return 'Psychology report — Report #' . $context_id;
    }
    if ($context_type === 'snc_session_report') {
        return 'Strength & Conditioning report — Report #' . $context_id;
    }
    if ($context_type === 'nutrition_report') {
        return 'Nutrition report — Report #' . $context_id;
    }
    return $context_type . ' #' . $context_id;
}
