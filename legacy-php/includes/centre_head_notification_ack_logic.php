<?php
declare(strict_types=1);

require_once __DIR__ . '/dashboard_notification_ack.php';

/**
 * @return array{leave:int,promo:int,meet:int,draft:int}
 */
function centre_head_notification_ack_snapshot(mysqli $conn): array
{
    $c1 = 0;
    $c2 = 0;
    $c3 = 0;
    $c4 = 0;

    $nq1 = $conn->query("SELECT COUNT(*) AS c FROM consultant_leave_applications WHERE LOWER(TRIM(status)) = 'pending'");
    if ($nq1 && ($nrow = $nq1->fetch_assoc())) {
        $c1 = (int) ($nrow['c'] ?? 0);
    }
    $nq2 = $conn->query("SELECT COUNT(*) AS c FROM promotions WHERE LOWER(TRIM(status)) = 'pending management approval'");
    if ($nq2 && ($nrow = $nq2->fetch_assoc())) {
        $c2 = (int) ($nrow['c'] ?? 0);
    }
    $nq3 = $conn->query("SELECT COUNT(*) AS c FROM cross_department_meetings WHERE meeting_at >= NOW() AND meeting_at <= DATE_ADD(NOW(), INTERVAL 7 DAY)");
    if ($nq3 && ($nrow = $nq3->fetch_assoc())) {
        $c3 = (int) ($nrow['c'] ?? 0);
    }
    $nq4 = $conn->query("SELECT COUNT(*) AS c FROM promotions WHERE LOWER(TRIM(status)) = 'draft'");
    if ($nq4 && ($nrow = $nq4->fetch_assoc())) {
        $c4 = (int) ($nrow['c'] ?? 0);
    }

    return [
        'leave' => $c1,
        'promo' => $c2,
        'meet' => $c3,
        'draft' => $c4,
    ];
}

/**
 * @param array{leave:int,promo:int,meet:int,draft:int} $snap
 */
function centre_head_notification_unread_badge_count(?array $ack, array $snap, int $line_leave, int $line_promo, int $line_meet, int $line_draft): int
{
    $n = 0;
    if ($line_leave > 0 && ($ack === null || $snap['leave'] > (int) ($ack['leave'] ?? 0))) {
        $n++;
    }
    if ($line_promo > 0 && ($ack === null || $snap['promo'] > (int) ($ack['promo'] ?? 0))) {
        $n++;
    }
    if ($line_meet > 0 && ($ack === null || $snap['meet'] > (int) ($ack['meet'] ?? 0))) {
        $n++;
    }
    if ($line_draft > 0 && ($ack === null || $snap['draft'] > (int) ($ack['draft'] ?? 0))) {
        $n++;
    }

    return $n;
}
