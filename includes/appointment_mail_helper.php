<?php
declare(strict_types=1);

require_once __DIR__ . '/send_ilitmysport_mail.php';

/**
 * Send athlete email when specialist + slot are confirmed.
 */
function send_appointment_booked_mail(mysqli $conn, int $registration_id, int $staff_id, string $appointment_date, string $appointment_time): bool
{
    if ($registration_id <= 0 || $staff_id <= 0) {
        return false;
    }

    $athlete_name = '';
    $athlete_email = '';
    $reg = $conn->prepare('SELECT full_name, email FROM registrations WHERE id = ? LIMIT 1');
    if ($reg) {
        $reg->bind_param('i', $registration_id);
        if ($reg->execute()) {
            $reg->bind_result($n, $e);
            if ($reg->fetch()) {
                $athlete_name = trim((string) ($n ?? 'Athlete'));
                $athlete_email = trim((string) ($e ?? ''));
            }
        }
        $reg->close();
    }
    if ($athlete_email === '' || !filter_var($athlete_email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $specialist_name = 'Specialist';
    $st = $conn->prepare('SELECT COALESCE(NULLIF(TRIM(full_name), \'\'), \'Specialist\') FROM staff WHERE staff_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $staff_id);
        if ($st->execute()) {
            $st->bind_result($sn);
            if ($st->fetch() && $sn !== null) {
                $specialist_name = trim((string) $sn);
            }
        }
        $st->close();
    }

    $date_fmt = $appointment_date;
    $tsd = strtotime($appointment_date);
    if ($tsd) {
        $date_fmt = date('d M Y', $tsd);
    }
    $time_fmt = $appointment_time;
    $tst = strtotime('2000-01-01 ' . $appointment_time);
    if ($tst) {
        $time_fmt = date('g:i A', $tst);
    }

    $subject = 'Appointment Confirmed with ' . $specialist_name;
    $body = '<div style="font-family:Arial,sans-serif;line-height:1.6;color:#1f2937;">'
        . '<p>Dear ' . htmlspecialchars($athlete_name !== '' ? $athlete_name : 'Athlete', ENT_QUOTES, 'UTF-8') . ',</p>'
        . '<p>Your appointment has been booked successfully.</p>'
        . '<div style="background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;padding:12px 14px;">'
        . '<p style="margin:0 0 6px 0;"><strong>Specialist:</strong> ' . htmlspecialchars($specialist_name, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p style="margin:0 0 6px 0;"><strong>Date:</strong> ' . htmlspecialchars($date_fmt, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p style="margin:0;"><strong>Time:</strong> ' . htmlspecialchars($time_fmt, ENT_QUOTES, 'UTF-8') . '</p>'
        . '</div>'
        . '<p style="margin-top:12px;">Regards,<br>Team ILitMySport</p>'
        . '</div>';

    return send_ilitmysport_mail($athlete_email, $subject, $body, 'info', []);
}

