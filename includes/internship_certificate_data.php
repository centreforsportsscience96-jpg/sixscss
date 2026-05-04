<?php
/**
 * Load / merge internship certificate display data for an intern registration.
 */
function internship_cert_ensure_table(mysqli $conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS internship_certificate_saved (
        registration_id INT NOT NULL PRIMARY KEY,
        full_name VARCHAR(255) NULL,
        date_from VARCHAR(120) NULL,
        date_to VARCHAR(120) NULL,
        issued_on VARCHAR(120) NULL,
        coordinator_name VARCHAR(255) NULL,
        director_name VARCHAR(255) NULL,
        program_title VARCHAR(500) NULL,
        m_pre TINYINT(1) NOT NULL DEFAULT 1,
        m_w1 TINYINT(1) NOT NULL DEFAULT 1,
        m_w2 TINYINT(1) NOT NULL DEFAULT 1,
        m_w3 TINYINT(1) NOT NULL DEFAULT 1,
        m_w4 TINYINT(1) NOT NULL DEFAULT 1,
        m_final TINYINT(1) NOT NULL DEFAULT 1,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");
    $col = $conn->query("SHOW COLUMNS FROM internship_certificate_saved LIKE 'program_title'");
    if (!$col || $col->num_rows === 0) {
        $conn->query("ALTER TABLE internship_certificate_saved ADD COLUMN program_title VARCHAR(500) NULL");
    }
}

function internship_cert_milestones_from_db(mysqli $conn, $reg_id) {
    $m = ['m_pre' => false, 'm_w1' => false, 'm_w2' => false, 'm_w3' => false, 'm_w4' => false, 'm_final' => false];
    $reg_id = (int)$reg_id;
    $pe = $conn->query("SELECT 1 FROM intern_pre_evaluation WHERE registration_id = " . $reg_id . " LIMIT 1");
    if ($pe && $pe->num_rows > 0) $m['m_pre'] = true;

    // Weekly milestones can come from the dedicated weekly eval tables.
    $weekly_tables = [
        'm_w1' => 'specialist_sports_science_weekly_eval',
        'm_w2' => 'specialist_sports_physio_weekly_eval',
        'm_w3' => 'specialist_clinical_physio_weekly_eval',
        'm_w4' => 'specialist_snc_weekly_eval',
    ];
    foreach ($weekly_tables as $key => $tbl_name) {
        $tbl = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tbl_name) . "'");
        if ($tbl && $tbl->num_rows > 0) {
            $st = $conn->prepare("SELECT 1 FROM `" . str_replace('`', '``', $tbl_name) . "` WHERE registration_id = ? LIMIT 1");
            if ($st) {
                $st->bind_param("i", $reg_id);
                $st->execute();
                if ($st->get_result()->num_rows > 0) $m[$key] = true;
                $st->close();
            }
        }
    }

    // Specialist completion markers (legacy/current flow for weekly/final).
    $tbl_assess = $conn->query("SHOW TABLES LIKE 'specialist_intern_assessments'");
    if ($tbl_assess && $tbl_assess->num_rows > 0) {
        $types = ['weekly_1' => 'm_w1', 'weekly_2' => 'm_w2', 'weekly_3' => 'm_w3', 'weekly_4' => 'm_w4', 'final' => 'm_final'];
        foreach ($types as $atype => $key) {
            $st = $conn->prepare("SELECT 1 FROM specialist_intern_assessments WHERE registration_id = ? AND assessment_type = ? AND completed_at IS NOT NULL LIMIT 1");
            if ($st) {
                $st->bind_param("is", $reg_id, $atype);
                $st->execute();
                if ($st->get_result()->num_rows > 0) $m[$key] = true;
                $st->close();
            }
        }
    }

    // Final milestone can also come from intern final assessment submission.
    $tbl_final = $conn->query("SHOW TABLES LIKE 'intern_final_assessment'");
    if ($tbl_final && $tbl_final->num_rows > 0) {
        $stf = $conn->prepare("SELECT 1 FROM intern_final_assessment WHERE registration_id = ? AND submitted_at IS NOT NULL LIMIT 1");
        if ($stf) {
            $stf->bind_param("i", $reg_id);
            $stf->execute();
            if ($stf->get_result()->num_rows > 0) $m['m_final'] = true;
            $stf->close();
        }
    }
    return $m;
}

function internship_cert_defaults(mysqli $conn, array $intern) {
    require_once __DIR__ . '/internship_holidays_helper.php';
    require_once __DIR__ . '/internship_certificate_settings.php';
    $cert_start = get_intern_certificate_period_start_date($intern['reg_date'] ?? date('Y-m-d'));
    $prog = get_intern_progress_excluding_sundays_only($cert_start);
    $from_ts = strtotime($cert_start);
    $to_ts = strtotime($prog['period_end']);
    $date_from = $from_ts ? date('F j, Y', $from_ts) : '';
    $date_to = $to_ts ? date('jS \o\f F, Y', $to_ts) : '';
    $issued = date('F j, Y');
    $milestones = internship_cert_milestones_from_db($conn, (int)$intern['id']);
    $gen = internship_cert_get_general_defaults($conn);
    $opts = internship_cert_get_program_options($conn);
    $program_default = $opts[0] ?? 'Internship Program';
    return [
        'full_name' => trim($intern['full_name'] ?? ''),
        'date_from' => $date_from,
        'date_to' => $date_to,
        'issued_on' => $issued,
        'coordinator_name' => $gen['coordinator_name'],
        'director_name' => $gen['director_name'],
        'director_signature' => $gen['director_signature'] ?? '',
        'program_title' => $program_default,
        'm_pre' => $milestones['m_pre'],
        'm_w1' => $milestones['m_w1'],
        'm_w2' => $milestones['m_w2'],
        'm_w3' => $milestones['m_w3'],
        'm_w4' => $milestones['m_w4'],
        'm_final' => $milestones['m_final'],
    ];
}

function internship_cert_load_saved(mysqli $conn, $reg_id) {
    internship_cert_ensure_table($conn);
    $reg_id = (int)$reg_id;
    $r = $conn->query("SELECT * FROM internship_certificate_saved WHERE registration_id = " . $reg_id . " LIMIT 1");
    if ($r && $row = $r->fetch_assoc()) {
        return [
            'full_name' => $row['full_name'] ?? '',
            'date_from' => $row['date_from'] ?? '',
            'date_to' => $row['date_to'] ?? '',
            'issued_on' => $row['issued_on'] ?? '',
            'coordinator_name' => $row['coordinator_name'] ?? '',
            'director_name' => $row['director_name'] ?? '',
            'program_title' => $row['program_title'] ?? '',
            'm_pre' => (int)($row['m_pre'] ?? 0) === 1,
            'm_w1' => (int)($row['m_w1'] ?? 0) === 1,
            'm_w2' => (int)($row['m_w2'] ?? 0) === 1,
            'm_w3' => (int)($row['m_w3'] ?? 0) === 1,
            'm_w4' => (int)($row['m_w4'] ?? 0) === 1,
            'm_final' => (int)($row['m_final'] ?? 0) === 1,
        ];
    }
    return null;
}

function internship_cert_merge(array $defaults, ?array $saved) {
    if (!$saved) return $defaults;
    foreach (['full_name', 'date_from', 'date_to', 'issued_on', 'coordinator_name', 'director_name', 'program_title'] as $k) {
        if (isset($saved[$k]) && $saved[$k] !== '') $defaults[$k] = $saved[$k];
    }
    foreach (['m_pre', 'm_w1', 'm_w2', 'm_w3', 'm_w4', 'm_final'] as $k) {
        // Keep manual checks, but never regress completed milestones from live DB state.
        $defaults[$k] = !empty($saved[$k]) || !empty($defaults[$k]);
    }
    return $defaults;
}

/**
 * Persist certificate row (coordinator save or snapshot at email send) for intern portal / preview.
 *
 * @param array $d Keys: full_name, date_from, date_to, issued_on, coordinator_name, director_name, program_title, m_pre..m_final (bool)
 */
function internship_cert_upsert_saved(mysqli $conn, int $reg_id, array $d): bool
{
    internship_cert_ensure_table($conn);
    $full_name = trim((string)($d['full_name'] ?? ''));
    $date_from = trim((string)($d['date_from'] ?? ''));
    $date_to = trim((string)($d['date_to'] ?? ''));
    $issued_on = trim((string)($d['issued_on'] ?? ''));
    $coordinator_name = trim((string)($d['coordinator_name'] ?? ''));
    $director_name = trim((string)($d['director_name'] ?? ''));
    $program_title = trim((string)($d['program_title'] ?? ''));
    $m_pre = !empty($d['m_pre']) ? 1 : 0;
    $m_w1 = !empty($d['m_w1']) ? 1 : 0;
    $m_w2 = !empty($d['m_w2']) ? 1 : 0;
    $m_w3 = !empty($d['m_w3']) ? 1 : 0;
    $m_w4 = !empty($d['m_w4']) ? 1 : 0;
    $m_final = !empty($d['m_final']) ? 1 : 0;

    $stmt = $conn->prepare('INSERT INTO internship_certificate_saved (registration_id, full_name, date_from, date_to, issued_on, coordinator_name, director_name, program_title, m_pre, m_w1, m_w2, m_w3, m_w4, m_final) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE full_name=VALUES(full_name), date_from=VALUES(date_from), date_to=VALUES(date_to), issued_on=VALUES(issued_on), coordinator_name=VALUES(coordinator_name), director_name=VALUES(director_name), program_title=VALUES(program_title), m_pre=VALUES(m_pre), m_w1=VALUES(m_w1), m_w2=VALUES(m_w2), m_w3=VALUES(m_w3), m_w4=VALUES(m_w4), m_final=VALUES(m_final)');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isssssssiiiiii', $reg_id, $full_name, $date_from, $date_to, $issued_on, $coordinator_name, $director_name, $program_title, $m_pre, $m_w1, $m_w2, $m_w3, $m_w4, $m_final);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
