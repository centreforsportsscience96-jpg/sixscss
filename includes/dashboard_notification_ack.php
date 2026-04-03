<?php
declare(strict_types=1);

/**
 * Persists "last seen" snapshot for dashboard-derived notification bells (athlete, centre head, etc.).
 */
function dashboard_notification_ack_ensure_table(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS dashboard_notification_ack (
        user_id INT NOT NULL,
        context VARCHAR(64) NOT NULL,
        state_json TEXT NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, context)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** @return array<string, mixed>|null */
function dashboard_notification_ack_get(mysqli $conn, int $user_id, string $context): ?array
{
    if ($user_id <= 0 || $context === '') {
        return null;
    }
    dashboard_notification_ack_ensure_table($conn);
    $st = $conn->prepare('SELECT state_json FROM dashboard_notification_ack WHERE user_id = ? AND context = ? LIMIT 1');
    if (!$st) {
        return null;
    }
    $st->bind_param('is', $user_id, $context);
    $st->execute();
    $st->bind_result($js);
    $out = null;
    if ($st->fetch() && $js !== null && $js !== '') {
        $dec = json_decode((string) $js, true);
        $out = is_array($dec) ? $dec : null;
    }
    $st->close();

    return $out;
}

/** @param array<string, mixed> $state */
function dashboard_notification_ack_save(mysqli $conn, int $user_id, string $context, array $state): void
{
    if ($user_id <= 0 || $context === '') {
        return;
    }
    dashboard_notification_ack_ensure_table($conn);
    $json = json_encode($state);
    if ($json === false) {
        return;
    }
    $st = $conn->prepare('INSERT INTO dashboard_notification_ack (user_id, context, state_json) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE state_json = VALUES(state_json), updated_at = CURRENT_TIMESTAMP');
    if ($st) {
        $st->bind_param('iss', $user_id, $context, $json);
        $st->execute();
        $st->close();
    }
}
