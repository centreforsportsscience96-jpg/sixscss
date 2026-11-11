<?php
declare(strict_types=1);

require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/send_ilitmysport_mail.php';

/**
 * Ensures all database tables and columns for Video Call Appointments exist.
 */
function ensure_video_call_schema(mysqli $conn): void
{
    static $schema_checked = false;
    if ($schema_checked) {
        return;
    }

    // 1. Create specialist_video_call_slots table
    $conn->query("CREATE TABLE IF NOT EXISTS specialist_video_call_slots (
        id INT AUTO_INCREMENT PRIMARY KEY,
        staff_id INT NOT NULL,
        department_id INT NOT NULL,
        slot_date DATE NOT NULL,
        start_time TIME NOT NULL,
        end_time TIME NOT NULL,
        platform VARCHAR(50) NOT NULL DEFAULT 'Google Meet',
        meeting_link VARCHAR(500) NOT NULL,
        is_booked TINYINT(1) NOT NULL DEFAULT 0,
        booked_registration_id INT NULL DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        notes VARCHAR(255) NULL DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_staff_date (staff_id, slot_date),
        INDEX idx_dept_date (department_id, slot_date),
        INDEX idx_booked (is_booked, is_active)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // 2. Add columns to session_allocations
    $sa_cols = [];
    $res = $conn->query("SHOW COLUMNS FROM session_allocations");
    if ($res) {
        while ($col = $res->fetch_assoc()) {
            $sa_cols[] = strtolower((string)$col['Field']);
        }
    }
    if (!in_array('appointment_type', $sa_cols, true)) {
        $conn->query("ALTER TABLE session_allocations ADD COLUMN appointment_type VARCHAR(32) NOT NULL DEFAULT 'regular'");
    }
    if (!in_array('meeting_platform', $sa_cols, true)) {
        $conn->query("ALTER TABLE session_allocations ADD COLUMN meeting_platform VARCHAR(50) NULL DEFAULT NULL");
    }
    if (!in_array('meeting_link', $sa_cols, true)) {
        $conn->query("ALTER TABLE session_allocations ADD COLUMN meeting_link VARCHAR(500) NULL DEFAULT NULL");
    }

    // 3. Add columns to appointments table (if exists)
    $apt_exists = $conn->query("SHOW TABLES LIKE 'appointments'");
    if ($apt_exists && $apt_exists->num_rows > 0) {
        $apt_cols = [];
        $res = $conn->query("SHOW COLUMNS FROM appointments");
        if ($res) {
            while ($col = $res->fetch_assoc()) {
                $apt_cols[] = strtolower((string)$col['Field']);
            }
        }
        if (!in_array('appointment_type', $apt_cols, true)) {
            $conn->query("ALTER TABLE appointments ADD COLUMN appointment_type VARCHAR(32) NOT NULL DEFAULT 'regular'");
        }
        if (!in_array('meeting_platform', $apt_cols, true)) {
            $conn->query("ALTER TABLE appointments ADD COLUMN meeting_platform VARCHAR(50) NULL DEFAULT NULL");
        }
        if (!in_array('meeting_link', $apt_cols, true)) {
            $conn->query("ALTER TABLE appointments ADD COLUMN meeting_link VARCHAR(500) NULL DEFAULT NULL");
        }
    }

    // 4. Add columns to registrations
    $reg_cols = [];
    $res = $conn->query("SHOW COLUMNS FROM registrations");
    if ($res) {
        while ($col = $res->fetch_assoc()) {
            $reg_cols[] = strtolower((string)$col['Field']);
        }
    }
    if (!in_array('appointment_type', $reg_cols, true)) {
        $conn->query("ALTER TABLE registrations ADD COLUMN appointment_type VARCHAR(32) NOT NULL DEFAULT 'regular'");
    }
    if (!in_array('meeting_platform', $reg_cols, true)) {
        $conn->query("ALTER TABLE registrations ADD COLUMN meeting_platform VARCHAR(50) NULL DEFAULT NULL");
    }
    if (!in_array('meeting_link', $reg_cols, true)) {
        $conn->query("ALTER TABLE registrations ADD COLUMN meeting_link VARCHAR(500) NULL DEFAULT NULL");
    }

    $schema_checked = true;
}

/**
 * Generate a unique Google Meet or Zoom meeting link.
 */
function generate_meeting_link(string $platform): string
{
    $platform = strtolower(trim($platform));
    if (strpos($platform, 'zoom') !== false) {
        // Zoom meeting ID format: 10 or 11 digits, plus password
        $meeting_id = mt_rand(100, 999) . mt_rand(100, 999) . mt_rand(1000, 9999);
        $pwd = substr(str_shuffle('abcdefghjkmnpqrstuvwxyz23456789'), 0, 6);
        return "https://zoom.us/j/{$meeting_id}?pwd={$pwd}";
    }
    
    // Default: Google Meet format: abc-defg-hij
    $p1 = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 3);
    $p2 = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 4);
    $p3 = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, 3);
    return "https://meet.google.com/{$p1}-{$p2}-{$p3}";
}

/**
 * Resolve the meeting host launch URL for the specialist.
 * For Zoom, converts /j/ (join) to /s/ (start as host).
 * For Google Meet, provides direct room URL for host sign-in.
 */
function video_call_get_host_link(string $meeting_link, string $platform = ''): string
{
    $link = trim($meeting_link);
    if ($link === '') {
        return '';
    }
    $platform = strtolower(trim($platform));
    if (strpos($platform, 'zoom') !== false || strpos($link, 'zoom.us') !== false) {
        if (strpos($link, 'zoom.us/j/') !== false) {
            return str_replace('zoom.us/j/', 'zoom.us/s/', $link);
        }
    }
    return $link;
}

/**
 * Retrieve available (unbooked and active) video call slots for a specialist on a date.
 */
function video_call_get_available_slots(mysqli $conn, int $staff_id, string $slot_date, int $dept_id = 0): array
{
    ensure_video_call_schema($conn);
    $slots = [];

    $sql = "SELECT s.id, s.staff_id, s.department_id, s.slot_date, s.start_time, s.end_time, s.platform, s.meeting_link,
                   COALESCE(d.name, '') AS department_name,
                   COALESCE(st.full_name, 'Specialist') AS specialist_name
            FROM specialist_video_call_slots s
            LEFT JOIN departments d ON d.id = s.department_id
            LEFT JOIN staff st ON st.staff_id = s.staff_id
            WHERE s.staff_id = ?
              AND s.slot_date = ?
              AND s.is_booked = 0
              AND s.is_active = 1";
    if ($dept_id > 0) {
        $sql .= " AND s.department_id = " . (int)$dept_id;
    }
    $sql .= " ORDER BY s.start_time ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('is', $staff_id, $slot_date);
    $stmt->execute();
    $res = $stmt->get_result();

    $now_ts = time();
    $is_today = ($slot_date === date('Y-m-d'));

    while ($row = $res->fetch_assoc()) {
        $start_time = (string)$row['start_time'];
        $end_time = (string)$row['end_time'];
        
        $start_ts = strtotime($slot_date . ' ' . $start_time);
        $end_ts = strtotime($slot_date . ' ' . $end_time);

        // If slot date is today and start time has already passed, skip it
        if ($is_today && $start_ts && $start_ts <= $now_ts) {
            continue;
        }

        $label = date('g:i A', $start_ts) . ' - ' . date('g:i A', $end_ts);

        $slots[] = [
            'id' => (int)$row['id'],
            'staff_id' => (int)$row['staff_id'],
            'department_id' => (int)$row['department_id'],
            'department_name' => $row['department_name'],
            'specialist_name' => $row['specialist_name'],
            'slot_date' => $row['slot_date'],
            'start_time' => $start_time,
            'end_time' => $end_time,
            'formatted_time' => $label,
            'platform' => $row['platform'],
            'meeting_link' => $row['meeting_link'],
        ];
    }
    $stmt->close();

    return $slots;
}

/**
 * Send email to the athlete / user for a booked video call appointment.
 */
function send_video_call_appointment_booked_mail(
    mysqli $conn,
    int $registration_id,
    int $staff_id,
    string $appointment_date,
    string $appointment_time,
    string $platform,
    string $meeting_link
): bool {
    if ($registration_id <= 0 || $staff_id <= 0) {
        return false;
    }

    $athlete_name = 'Athlete';
    $athlete_email = '';
    $reg = $conn->prepare('SELECT full_name, email FROM registrations WHERE id = ? LIMIT 1');
    if ($reg) {
        $reg->bind_param('i', $registration_id);
        if ($reg->execute()) {
            $reg->bind_result($n, $e);
            if ($reg->fetch()) {
                $athlete_name = trim((string)($n ?? 'Athlete'));
                $athlete_email = trim((string)($e ?? ''));
            }
        }
        $reg->close();
    }

    if ($athlete_email === '' || !filter_var($athlete_email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $specialist_name = 'Specialist';
    $specialist_dept = '';
    $st = $conn->prepare('SELECT COALESCE(NULLIF(TRIM(s.full_name), \'\'), \'Specialist\'), COALESCE(d.name, \'\') 
                          FROM staff s 
                          LEFT JOIN users u ON u.id = s.user_id 
                          LEFT JOIN departments d ON d.id = u.department_id 
                          WHERE s.staff_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $staff_id);
        if ($st->execute()) {
            $st->bind_result($sn, $sd);
            if ($st->fetch() && $sn !== null) {
                $specialist_name = trim((string)$sn);
                $specialist_dept = trim((string)$sd);
            }
        }
        $st->close();
    }

    $date_fmt = $appointment_date;
    $tsd = strtotime($appointment_date);
    if ($tsd) {
        $date_fmt = date('l, d M Y', $tsd);
    }
    $time_fmt = $appointment_time;
    $tst = strtotime('2000-01-01 ' . $appointment_time);
    if ($tst) {
        $time_fmt = date('g:i A', $tst);
    }

    $platform_label = $platform !== '' ? $platform : 'Google Meet';
    $subject = '📹 Confirmed Video Call Appointment with ' . $specialist_name;

    $platform_color = (strpos(strtolower($platform_label), 'zoom') !== false) ? '#2D8CFF' : '#00796B';
    $button_color = (strpos(strtolower($platform_label), 'zoom') !== false) ? '#2D8CFF' : '#005af5';

    $body = '
    <div style="font-family: \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
        <div style="background: linear-gradient(135deg, #0a192f 0%, #1e3a8a 100%); padding: 24px 28px; color: #ffffff;">
            <p style="margin: 0; font-size: 11px; text-transform: uppercase; letter-spacing: 2px; color: #93c5fd; font-weight: 700;">Sports Science Engine</p>
            <h1 style="margin: 6px 0 0 0; font-size: 22px; font-weight: 800; color: #ffffff;">Video Call Appointment Confirmed</h1>
        </div>
        <div style="padding: 28px;">
            <p style="font-size: 15px; color: #334155; margin-top: 0;">Dear <strong>' . htmlspecialchars($athlete_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
            <p style="font-size: 14px; color: #475569; line-height: 1.6;">
                Your <strong>Video Call Appointment</strong> has been confirmed. Below are the details and your meeting link to connect with your specialist.
            </p>
            
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 18px 20px; margin: 20px 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 14px; color: #1e293b;">
                    <tr>
                        <td style="padding: 6px 0; color: #64748b; width: 35%;">Host & Specialist:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($specialist_name, ENT_QUOTES, 'UTF-8') . ($specialist_dept ? ' (' . htmlspecialchars($specialist_dept, ENT_QUOTES, 'UTF-8') . ')' : '') . ' <span style="display:inline-block; margin-left:6px; font-size:11px; color:#1e40af; background:#dbeafe; padding:2px 8px; border-radius:9999px; font-weight:bold;">👑 Meeting Host</span></td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Date:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($date_fmt, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Time:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($time_fmt, ENT_QUOTES, 'UTF-8') . ' (IST)</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Platform:</td>
                        <td style="padding: 6px 0; font-weight: 700; color: ' . $platform_color . ';">' . htmlspecialchars($platform_label, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                </table>
            </div>

            <div style="text-align: center; margin: 30px 0;">
                <a href="' . htmlspecialchars($meeting_link, ENT_QUOTES, 'UTF-8') . '" target="_blank" style="display: inline-block; background-color: ' . $button_color . '; color: #ffffff; text-decoration: none; padding: 14px 32px; font-size: 15px; font-weight: 700; border-radius: 8px; box-shadow: 0 4px 10px rgba(0, 90, 245, 0.3);">
                    📹 Join Video Call Now
                </a>
                <p style="font-size: 12px; color: #64748b; margin-top: 10px; word-break: break-all;">
                    Or copy this link in your browser: <br>
                    <a href="' . htmlspecialchars($meeting_link, ENT_QUOTES, 'UTF-8') . '" style="color: #005af5;">' . htmlspecialchars($meeting_link, ENT_QUOTES, 'UTF-8') . '</a>
                </p>
            </div>

            <div style="background: #fffbeb; border-left: 4px solid #f59e0b; padding: 12px 16px; border-radius: 4px; margin-top: 24px;">
                <p style="margin: 0; font-size: 12px; color: #92400e; line-height: 1.6;">
                    💡 <strong>Tips for your consultation:</strong><br>
                    • Your specialist, <strong>' . htmlspecialchars($specialist_name, ENT_QUOTES, 'UTF-8') . '</strong>, is the <strong>Host</strong> of this meeting and will start the session and admit you from the waiting room.<br>
                    • Please click the button above 2-3 minutes before the scheduled time.<br>
                    • Ensure your camera, microphone, and internet connection are working properly.
                </p>
            </div>

            <p style="font-size: 13px; color: #64748b; margin-top: 28px; border-top: 1px solid #f1f5f9; padding-top: 16px;">
                Regards,<br>
                <strong>Sports Science Team</strong><br>
                ILitMySport
            </p>
        </div>
    </div>';

    return send_ilitmysport_mail($athlete_email, $subject, $body, 'info', []);
}

/**
 * Send specialist confirmation email stating they are the Host of the video appointment.
 */
function send_video_call_specialist_host_mail(mysqli $conn, int $registration_id, int $staff_id, string $appointment_date, string $appointment_time, string $platform, string $meeting_link): bool
{
    if ($registration_id <= 0 || $staff_id <= 0) {
        return false;
    }

    $specialist_name = 'Specialist';
    $specialist_email = '';
    $st = $conn->prepare('SELECT COALESCE(NULLIF(TRIM(s.full_name), \'\'), \'Specialist\'), 
                                 COALESCE(NULLIF(TRIM(u.username), \'\'), \'\'),
                                 COALESCE(d.name, \'\') 
                          FROM staff s 
                          INNER JOIN users u ON u.id = s.user_id 
                          LEFT JOIN departments d ON d.id = u.department_id 
                          WHERE s.staff_id = ? LIMIT 1');
    if ($st) {
        $st->bind_param('i', $staff_id);
        if ($st->execute()) {
            $st->bind_result($sn, $se, $sd);
            if ($st->fetch()) {
                $specialist_name = trim((string)$sn);
                $specialist_email = trim((string)$se);
            }
        }
        $st->close();
    }

    if ($specialist_email === '' || !filter_var($specialist_email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $athlete_name = 'Athlete';
    $athlete_phone = '';
    $reg = $conn->prepare('SELECT full_name, phone FROM registrations WHERE id = ? LIMIT 1');
    if ($reg) {
        $reg->bind_param('i', $registration_id);
        if ($reg->execute()) {
            $reg->bind_result($n, $p);
            if ($reg->fetch()) {
                $athlete_name = trim((string)($n ?? 'Athlete'));
                $athlete_phone = trim((string)($p ?? ''));
            }
        }
        $reg->close();
    }

    $date_fmt = $appointment_date;
    $tsd = strtotime($appointment_date);
    if ($tsd) $date_fmt = date('l, d M Y', $tsd);
    $time_fmt = $appointment_time;
    $tst = strtotime('2000-01-01 ' . $appointment_time);
    if ($tst) $time_fmt = date('g:i A', $tst);

    $host_link = video_call_get_host_link($meeting_link, $platform);
    $platform_label = $platform !== '' ? $platform : 'Google Meet';
    $subject = '👑 You are the Host: Video Call Appointment with ' . $athlete_name . ' on ' . $date_fmt;
    $button_color = (strpos(strtolower($platform_label), 'zoom') !== false) ? '#2D8CFF' : '#005af5';

    $body = '
    <div style="font-family: \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05);">
        <div style="background: linear-gradient(135deg, #1e3a8a 0%, #312e81 100%); padding: 24px 28px; color: #ffffff;">
            <p style="margin: 0; font-size: 11px; text-transform: uppercase; letter-spacing: 2px; color: #93c5fd; font-weight: 700;">Sports Science Engine — Specialist Portal</p>
            <h1 style="margin: 6px 0 0 0; font-size: 22px; font-weight: 800; color: #ffffff;">👑 You are Meeting Host</h1>
        </div>
        <div style="padding: 28px;">
            <p style="font-size: 15px; color: #334155; margin-top: 0;">Dear <strong>' . htmlspecialchars($specialist_name, ENT_QUOTES, 'UTF-8') . '</strong>,</p>
            <p style="font-size: 14px; color: #475569; line-height: 1.6;">
                A <strong>Video Call Appointment</strong> has been confirmed with you as the designated <strong>Meeting Host</strong>. Below are your session details and host link.
            </p>
            
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 18px 20px; margin: 20px 0;">
                <table style="width: 100%; border-collapse: collapse; font-size: 14px; color: #1e293b;">
                    <tr>
                        <td style="padding: 6px 0; color: #64748b; width: 35%;">Athlete / Patient:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($athlete_name, ENT_QUOTES, 'UTF-8') . ($athlete_phone ? ' (' . htmlspecialchars($athlete_phone, ENT_QUOTES, 'UTF-8') . ')' : '') . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Your Role:</td>
                        <td style="padding: 6px 0; font-weight: 700; color: #1e40af;">👑 Meeting Host (Admit Athlete)</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Date:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($date_fmt, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Time:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($time_fmt, ENT_QUOTES, 'UTF-8') . ' (IST)</td>
                    </tr>
                    <tr>
                        <td style="padding: 6px 0; color: #64748b;">Platform:</td>
                        <td style="padding: 6px 0; font-weight: 700;">' . htmlspecialchars($platform_label, ENT_QUOTES, 'UTF-8') . '</td>
                    </tr>
                </table>
            </div>

            <div style="text-align: center; margin: 30px 0;">
                <a href="' . htmlspecialchars($host_link, ENT_QUOTES, 'UTF-8') . '" target="_blank" style="display: inline-block; background-color: ' . $button_color . '; color: #ffffff; text-decoration: none; padding: 14px 32px; font-size: 15px; font-weight: 700; border-radius: 8px; box-shadow: 0 4px 10px rgba(0, 90, 245, 0.3);">
                    👑 Start Meeting as Host
                </a>
                <p style="font-size: 12px; color: #64748b; margin-top: 10px; word-break: break-all;">
                    Host Link: <br>
                    <a href="' . htmlspecialchars($host_link, ENT_QUOTES, 'UTF-8') . '" style="color: #005af5;">' . htmlspecialchars($host_link, ENT_QUOTES, 'UTF-8') . '</a>
                </p>
            </div>

            <div style="background: #eff6ff; border-left: 4px solid #3b82f6; padding: 12px 16px; border-radius: 4px; margin-top: 24px;">
                <p style="margin: 0; font-size: 12px; color: #1e40af; line-height: 1.5;">
                    💡 <strong>Host Instructions:</strong><br>
                    • As the Host, please start the session 2-3 minutes early.<br>
                    • Admit the athlete when they enter the waiting room.<br>
                    • You can also start the meeting directly from your Specialist Dashboard.
                </p>
            </div>

            <p style="font-size: 13px; color: #64748b; margin-top: 28px; border-top: 1px solid #f1f5f9; padding-top: 16px;">
                Regards,<br>
                <strong>Sports Science Team</strong><br>
                ILitMySport
            </p>
        </div>
    </div>';

    return send_ilitmysport_mail($specialist_email, $subject, $body, 'info', []);
}
