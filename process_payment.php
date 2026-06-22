<?php
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['is_logged_in'])) {
    echo json_encode(['ok' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['ok' => false, 'message' => 'Invalid method']);
    exit;
}

$registration_id = (int) ($_POST['registration_id'] ?? 0);
$amount_paid = trim($_POST['amount_paid'] ?? '');
$payment_mode = trim($_POST['payment_mode'] ?? '');
$utr_no = trim($_POST['utr_no'] ?? '');
$payment_date = trim($_POST['payment_date'] ?? '');

if ($registration_id <= 0 || $amount_paid === '') {
    echo json_encode(['ok' => false, 'message' => 'Missing registration or amount']);
    exit;
}

$amount_norm = str_replace([',', ' '], '', $amount_paid);
if (!is_numeric($amount_norm) || (float) $amount_norm < 0) {
    echo json_encode(['ok' => false, 'message' => 'Enter a valid amount (0 or greater).']);
    exit;
}
$amount_paid = (string) $amount_norm;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'message' => 'Database error']);
    exit;
}

// Ensure columns exist
foreach (['amount_paid', 'payment_mode', 'utr_no'] as $col) {
    $r = $conn->query("SHOW COLUMNS FROM registrations LIKE '$col'");
    if (!$r || $r->num_rows === 0) {
        if ($col === 'amount_paid') $conn->query("ALTER TABLE registrations ADD COLUMN amount_paid VARCHAR(50) NULL DEFAULT NULL");
        if ($col === 'payment_mode') $conn->query("ALTER TABLE registrations ADD COLUMN payment_mode VARCHAR(50) NULL DEFAULT NULL");
        if ($col === 'utr_no') $conn->query("ALTER TABLE registrations ADD COLUMN utr_no VARCHAR(100) NULL DEFAULT NULL");
    }
}
$r = $conn->query("SHOW COLUMNS FROM registrations LIKE 'portal_credentials_sent'");
if (!$r || $r->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN portal_credentials_sent TINYINT(1) NOT NULL DEFAULT 0");
}

$stmt = $conn->prepare("UPDATE registrations SET amount_paid = ?, payment_mode = ?, utr_no = ? WHERE id = ?");
if (!$stmt) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Update failed']);
    exit;
}
$stmt->bind_param("sssi", $amount_paid, $payment_mode, $utr_no, $registration_id);
$done = $stmt->execute() && $stmt->affected_rows >= 0;
$stmt->close();

if ($done) {
    $payment_date_db = null;
    if ($payment_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $payment_date)) {
        $payment_date_db = $payment_date . ' ' . date('H:i:s');
    }

    if ($payment_date_db !== null) {
        $stmt_hist = $conn->prepare("INSERT INTO payment_history (registration_id, amount_paid, payment_mode, utr_no, payment_date) VALUES (?, ?, ?, ?, ?)");
        if ($stmt_hist) {
            $stmt_hist->bind_param("issss", $registration_id, $amount_paid, $payment_mode, $utr_no, $payment_date_db);
            $stmt_hist->execute();
            $stmt_hist->close();
        }
    } else {
        $stmt_hist = $conn->prepare("INSERT INTO payment_history (registration_id, amount_paid, payment_mode, utr_no, payment_date) VALUES (?, ?, ?, ?, NOW())");
        if ($stmt_hist) {
            $stmt_hist->bind_param("isss", $registration_id, $amount_paid, $payment_mode, $utr_no);
            $stmt_hist->execute();
            $stmt_hist->close();
        }
    }
}

if (!$done) {
    $conn->close();
    echo json_encode(['ok' => false, 'message' => 'Registration not found or update failed']);
    exit;
}

require_once __DIR__ . '/includes/registration_post_payment_department_allocation.php';
registration_auto_allocate_to_referred_department_after_payment($conn, $registration_id);

// --- Send portal credentials (login id = email, password = qwerty123) from info@ — once per person ---
$reg_row = null;
$sel = $conn->prepare("SELECT email, full_name, category, coach_email, coord_email, COALESCE(portal_credentials_sent, 0) AS portal_credentials_sent FROM registrations WHERE id = ?");
if ($sel) {
    $sel->bind_param("i", $registration_id);
    $sel->execute();
    $res = $sel->get_result();
    if ($res && $res->num_rows > 0) {
        $reg_row = $res->fetch_assoc();
    }
    $sel->close();
}

if ($reg_row && (int)($reg_row['portal_credentials_sent'] ?? 0) === 0) {
    $reg_email = trim($reg_row['email'] ?? '');
    $full_name = trim($reg_row['full_name'] ?? '');
    $category = strtolower(trim($reg_row['category'] ?? ''));
    $coach_email = trim($reg_row['coach_email'] ?? '');
    $coord_email = trim($reg_row['coord_email'] ?? '');

    if ($reg_email !== '' && filter_var($reg_email, FILTER_VALIDATE_EMAIL)) {
        require_once __DIR__ . '/includes/send_ilitmysport_mail.php';

        $role_label = 'Athlete';
        $subject_suffix = 'Athlete';
        $portal_role = 'Athlete';
        if ($category === 'intern') {
            $role_label = 'Intern';
            $subject_suffix = 'Intern';
            $portal_role = 'Interns';
        } elseif ($category === 'visitor') {
            $role_label = 'Visitor';
            $subject_suffix = 'Visitor';
            $portal_role = 'Visitor';
        } elseif ($category === 'special_athlete') {
            $role_label = 'Athlete';
            $subject_suffix = 'Athlete';
            $portal_role = 'Athlete';
        }

        $subject = "🔐 Your {$subject_suffix} Portal Credentials - Sports Science Engine";
        $body = build_portal_credentials_body($full_name, $role_label);

        send_portal_credentials_mail($reg_email, $subject, $body, $reg_email);

        $coordinator_email = null;
        if (in_array($category, ['athlete', 'special_athlete'], true) && $coach_email !== '' && filter_var($coach_email, FILTER_VALIDATE_EMAIL)) {
            $coordinator_email = $coach_email;
        } elseif ($category === 'intern' && $coord_email !== '' && filter_var($coord_email, FILTER_VALIDATE_EMAIL)) {
            $coordinator_email = $coord_email;
        }
        if ($coordinator_email !== null) {
            send_portal_credentials_mail($coordinator_email, $subject, $body, $reg_email);
        }

        // Ensure the person can log in with email + qwerty123 and reach their dashboard
        $login_username = strtolower(trim($reg_email));
        $pw_hash = password_hash('qwerty123', PASSWORD_DEFAULT);
        if ($portal_role === 'Interns') {
            $has_reg_col = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
            $has_reg_col = $has_reg_col && $has_reg_col->num_rows > 0;
            if ($has_reg_col) {
                $upd = $conn->prepare("UPDATE users SET username = ?, password_hash = ? WHERE role = 'Interns' AND registration_id = ?");
                if ($upd) {
                    $upd->bind_param("ssi", $login_username, $pw_hash, $registration_id);
                    $upd->execute();
                    if ($upd->affected_rows === 0) {
                        $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, registration_id) VALUES (?, ?, 'Interns', ?)");
                        if ($ins) {
                            $ins->bind_param("ssi", $login_username, $pw_hash, $registration_id);
                            $ins->execute();
                            $ins->close();
                        }
                    }
                    $upd->close();
                }
            } else {
                $ins = $conn->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'Interns')");
                if ($ins) {
                    $ins->bind_param("ss", $login_username, $pw_hash);
                    $ins->execute();
                    $ins->close();
                }
            }
        } else {
            $ins = $conn->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)");
            if ($ins) {
                $ins->bind_param("sss", $login_username, $pw_hash, $portal_role);
                $ins->execute();
                $ins->close();
            }
        }

        $conn->query("UPDATE registrations SET portal_credentials_sent = 1 WHERE id = " . (int)$registration_id);
    }
}

$conn->close();
echo json_encode(['ok' => true, 'message' => 'Payment recorded successfully.']);
