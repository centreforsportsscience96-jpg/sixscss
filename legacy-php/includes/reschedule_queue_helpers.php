<?php
/**
 * Front desk "Reschedule" queue: specialists flag late/stopped; front desk re-books via Scheduler.
 */

function reschedule_queue_ensure_table(mysqli $conn): void {
    $conn->query("CREATE TABLE IF NOT EXISTS reschedule_queue (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        original_appointment_date DATE NULL,
        original_appointment_time TIME NULL,
        reason VARCHAR(32) NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        flagged_by_staff_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        resolved_at TIMESTAMP NULL,
        KEY idx_reg_status (registration_id, status),
        KEY idx_status (status)
    )");
}

function reschedule_queue_resolve_for_registration(mysqli $conn, int $registration_id): void {
    if ($registration_id <= 0) {
        return;
    }
    reschedule_queue_ensure_table($conn);
    $st = $conn->prepare("UPDATE reschedule_queue SET status = 'resolved', resolved_at = NOW() WHERE registration_id = ? AND status = 'pending'");
    if ($st) {
        $st->bind_param('i', $registration_id);
        $st->execute();
        $st->close();
    }
}
