<?php
declare(strict_types=1);

require_once __DIR__ . '/dashboard_notification_ack.php';

/**
 * Loads pending session extension rows (same filters as athlete_dashboard appointments block).
 *
 * @return array<int, array<string, mixed>>
 */
function athlete_notification_load_extension_prompts(mysqli $conn, int $reg_id): array
{
    $out = [];
    if ($reg_id <= 0) {
        return $out;
    }
    $ext_tbl = $conn->query("SHOW TABLES LIKE 'session_extensions'");
    if (!$ext_tbl || $ext_tbl->num_rows === 0) {
        return $out;
    }
    $ext_cols = $conn->query("SHOW COLUMNS FROM session_extensions LIKE 'extension_status'");
    if (!$ext_cols || $ext_cols->num_rows === 0) {
        return $out;
    }
    $ext_sql = $conn->prepare(
        'SELECT se.id, se.original_start, se.original_end, se.extended_start, se.extended_end,
                se.department_name, st.full_name AS specialist_name
         FROM session_extensions se
         LEFT JOIN staff st ON st.staff_id = se.staff_id
         WHERE se.registration_id = ?
           AND COALESCE(se.extension_status,\'pending\') = \'pending\'
           AND (se.athlete_responded_at IS NULL OR se.athlete_responded_at = \'0000-00-00 00:00:00\')
           AND NOW() >= se.original_end
         ORDER BY se.created_at ASC'
    );
    if (!$ext_sql) {
        return $out;
    }
    $ext_sql->bind_param('i', $reg_id);
    $ext_sql->execute();
    $ext_res = $ext_sql->get_result();
    while ($ext_res && ($er = $ext_res->fetch_assoc())) {
        $out[] = $er;
    }
    $ext_sql->close();

    return $out;
}

/**
 * Snapshot values stored when the athlete acknowledges the notification panel (clears badge until counts/ids increase).
 *
 * @return array{u7:int,c2:int,pmax:int,snc_max:int,psych_max:int,exmax:int,rep_total:int,wn_max:int}
 */
function athlete_notification_ack_snapshot(mysqli $conn, int $reg_id, array $pending_extension_prompts, int $user_id = 0): array
{
    $u7 = 0;
    $pmax = 0;
    $c2 = 0;
    $rep_total = 0;
    $snc_max = 0;
    $psych_max = 0;
    $exmax = 0;
    $wn_max = 0;

    $nq1 = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($nq1 && $nq1->num_rows > 0) {
        $nq1s = $conn->prepare("SELECT COUNT(*) AS c FROM appointments
            WHERE registration_id = ? AND status NOT IN ('Cancelled','Completed')
            AND start_time >= NOW() AND start_time <= DATE_ADD(NOW(), INTERVAL 7 DAY)");
        if ($nq1s) {
            $nq1s->bind_param('i', $reg_id);
            $nq1s->execute();
            $nq1r = $nq1s->get_result()->fetch_assoc();
            $nq1s->close();
            $u7 = (int) ($nq1r['c'] ?? 0);
        }
    }

    $nq2 = $conn->query("SHOW TABLES LIKE 'appointment_requests'");
    if ($nq2 && $nq2->num_rows > 0) {
        $nq2s = $conn->prepare("SELECT COUNT(*) AS c FROM appointment_requests
            WHERE registration_id = ? AND LOWER(TRIM(status)) = 'pending'");
        if ($nq2s) {
            $nq2s->bind_param('i', $reg_id);
            $nq2s->execute();
            $nq2r = $nq2s->get_result()->fetch_assoc();
            $nq2s->close();
            $c2 = (int) ($nq2r['c'] ?? 0);
        }
        if ($c2 > 0) {
            $pm = $conn->prepare("SELECT COALESCE(MAX(id), 0) AS m FROM appointment_requests
                WHERE registration_id = ? AND LOWER(TRIM(status)) = 'pending'");
            if ($pm) {
                $pm->bind_param('i', $reg_id);
                $pm->execute();
                $pmr = $pm->get_result()->fetch_assoc();
                $pm->close();
                $pmax = (int) ($pmr['m'] ?? 0);
            }
        }
    }

    $report_tables = [
        ['snc_session_reports', 'athlete_id'],
        ['psychology_session_reports', 'athlete_id'],
    ];
    foreach ($report_tables as [$rtbl, $rcol]) {
        $rchk = $conn->query("SHOW TABLES LIKE '$rtbl'");
        if (!$rchk || $rchk->num_rows === 0) {
            continue;
        }
        $colchk = $conn->query("SHOW COLUMNS FROM `$rtbl` LIKE 'created_at'");
        if (!$colchk || $colchk->num_rows === 0) {
            continue;
        }
        $mx = $conn->prepare("SELECT COALESCE(MAX(id), 0) AS m FROM `$rtbl` WHERE `$rcol` = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        if ($mx) {
            $mx->bind_param('i', $reg_id);
            $mx->execute();
            $mr = $mx->get_result()->fetch_assoc();
            $mx->close();
            $mid = (int) ($mr['m'] ?? 0);
            if ($rtbl === 'snc_session_reports') {
                $snc_max = $mid;
            } else {
                $psych_max = $mid;
            }
        }
        $cnt = $conn->prepare("SELECT COUNT(*) AS c FROM `$rtbl` WHERE `$rcol` = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        if ($cnt) {
            $cnt->bind_param('i', $reg_id);
            $cnt->execute();
            $cr = $cnt->get_result()->fetch_assoc();
            $cnt->close();
            $rep_total += (int) ($cr['c'] ?? 0);
        }
    }

    if (!empty($pending_extension_prompts)) {
        foreach ($pending_extension_prompts as $er) {
            $eid = (int) ($er['id'] ?? 0);
            if ($eid > $exmax) {
                $exmax = $eid;
            }
        }
    }

    if ($user_id > 0) {
        $nq5 = $conn->query("SHOW TABLES LIKE 'workspace_notifications'");
        if ($nq5 && $nq5->num_rows > 0) {
            $nq5s = $conn->prepare("SELECT COALESCE(MAX(id), 0) AS m FROM workspace_notifications WHERE recipient_user_id = ?");
            if ($nq5s) {
                $nq5s->bind_param('i', $user_id);
                $nq5s->execute();
                $nq5r = $nq5s->get_result()->fetch_assoc();
                $nq5s->close();
                $wn_max = (int) ($nq5r['m'] ?? 0);
            }
        }
    }

    return [
        'u7' => $u7,
        'c2' => $c2,
        'pmax' => $pmax,
        'snc_max' => $snc_max,
        'psych_max' => $psych_max,
        'exmax' => $exmax,
        'rep_total' => $rep_total,
        'wn_max' => $wn_max,
    ];
}

/**
 * @param array{u7:int,c2:int,pmax:int,snc_max:int,psych_max:int,exmax:int,rep_total:int,wn_max:int} $snap
 */
function athlete_notification_unread_badge_count(?array $ack, array $snap, int $ec): int
{
    $n = 0;
    $c1 = $snap['u7'];
    $c2 = $snap['c2'];
    $_new_reports = $snap['rep_total'];
    if ($c1 > 0 && ($ack === null || $c1 > (int) ($ack['u7'] ?? 0))) {
        $n++;
    }
    if ($c2 > 0 && ($ack === null || $snap['pmax'] > (int) ($ack['pmax'] ?? 0))) {
        $n++;
    }
    if ($_new_reports > 0 && ($ack === null
        || $snap['snc_max'] > (int) ($ack['snc_max'] ?? 0)
        || $snap['psych_max'] > (int) ($ack['psych_max'] ?? 0))) {
        $n++;
    }
    if ($ec > 0 && ($ack === null || $snap['exmax'] > (int) ($ack['exmax'] ?? 0))) {
        $n++;
    }
    if ($snap['wn_max'] > 0 && ($ack === null || $snap['wn_max'] > (int) ($ack['wn_max'] ?? 0))) {
        $n++;
    }

    return $n;
}
