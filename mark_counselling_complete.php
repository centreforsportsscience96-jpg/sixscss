<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

function sendJson($data) {
    echo json_encode($data);
    exit;
}

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$registration_id = (int)($_POST['registration_id'] ?? 0);
if ($registration_id <= 0) {
    sendJson(['ok' => false, 'message' => 'Invalid registration']);
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    sendJson(['ok' => false, 'message' => 'Database error']);
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$staff_id = null;
if ($user_id > 0) {
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role = 'Specialist'");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $r = $stmt->get_result();
        $row = $r ? $r->fetch_assoc() : null;
        if ($row !== null && isset($row['staff_id']) && $row['staff_id'] !== null) {
            $staff_id = (int)$row['staff_id'];
        }
        $stmt->close();
    }
    if ($staff_id === null) {
        $col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
        if ($col && $col->num_rows > 0) {
            $r2 = $conn->query("SELECT staff_id FROM staff WHERE user_id = " . $user_id . " LIMIT 1");
            if ($r2 && $r2->num_rows > 0) {
                $staff_id = (int)$r2->fetch_row()[0];
            }
        }
    }
}
if ($staff_id === null) {
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Staff not linked']);
}

$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
if (!$cc || $cc->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_completed TINYINT(1) NOT NULL DEFAULT 0");
}
$cr_ref = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'");
if (!$cr_ref || $cr_ref->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department_id INT NULL DEFAULT NULL");
}

$chk = $conn->prepare("SELECT id FROM registrations WHERE id = ? AND counsellor_staff_id = ?");
$chk->bind_param("ii", $registration_id, $staff_id);
$chk->execute();
if ($chk->get_result()->num_rows === 0) {
    $chk->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Not assigned to you for counselling']);
}
$chk->close();

// Resolve referred department from latest counselling note (refer_to_department text -> departments.id)
$referred_dept_id = null;
$tbl_cn = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
if ($tbl_cn && $tbl_cn->num_rows > 0) {
    $col_ref = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
    if ($col_ref && $col_ref->num_rows > 0) {
        $stmt_cn = $conn->prepare("SELECT refer_to_department FROM counselling_notes WHERE registration_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
        $stmt_cn->bind_param("i", $registration_id);
        $stmt_cn->execute();
        $res_cn = $stmt_cn->get_result();
        if ($res_cn && $res_cn->num_rows > 0) {
            $row_cn = $res_cn->fetch_assoc();
            $ref_dept_name = trim($row_cn['refer_to_department'] ?? '');
            $stmt_cn->close();
            if ($ref_dept_name !== '' && strtolower($ref_dept_name) !== 'none') {
                // Map form value to department (exact name or common variant)
                $name_map = [
                    'Strength and conditioning' => ['Strength and conditioning', 'Strength & Conditioning', 'S and C'],
                    'Physiotherapy' => ['Physiotherapy'],
                    'Biomechanics' => ['Biomechanics'],
                    'Nutrition' => ['Nutrition'],
                ];
                $names_to_try = [$ref_dept_name];
                foreach ($name_map as $form_val => $variants) {
                    if (stripos($ref_dept_name, $form_val) !== false || stripos($form_val, $ref_dept_name) !== false) {
                        $names_to_try = array_merge($names_to_try, $variants);
                        break;
                    }
                }
                foreach (array_unique($names_to_try) as $dname) {
                    $esc = $conn->real_escape_string($dname);
                    $dr = $conn->query("SELECT id FROM departments WHERE TRIM(name) = '" . $esc . "' LIMIT 1");
                    if ($dr && $dr->num_rows > 0) {
                        $referred_dept_id = (int)$dr->fetch_row()[0];
                        break;
                    }
                }
                if ($referred_dept_id === null) {
                    $dr2 = $conn->query("SELECT id FROM departments WHERE TRIM(name) LIKE '%" . $conn->real_escape_string($ref_dept_name) . "%' LIMIT 1");
                    if ($dr2 && $dr2->num_rows > 0) $referred_dept_id = (int)$dr2->fetch_row()[0];
                }
            }
        } else {
            $stmt_cn->close();
        }
    }
}

if ($referred_dept_id !== null) {
    $upd = $conn->prepare("UPDATE registrations SET counselling_completed = 1, referred_to_department_id = ? WHERE id = ? AND counsellor_staff_id = ?");
    $upd->bind_param("iii", $referred_dept_id, $registration_id, $staff_id);
} else {
    $upd = $conn->prepare("UPDATE registrations SET counselling_completed = 1, referred_to_department_id = NULL WHERE id = ? AND counsellor_staff_id = ?");
    $upd->bind_param("ii", $registration_id, $staff_id);
}
if (!$upd->execute() || $conn->affected_rows === 0) {
    $upd->close();
    $conn->close();
    sendJson(['ok' => false, 'message' => 'Update failed']);
}
$upd->close();
$conn->close();
if ($referred_dept_id !== null) {
    sendJson(['ok' => true, 'message' => 'Counselling marked complete. Athlete has been sent to the department HOD dashboard only.']);
} else {
    sendJson(['ok' => true, 'message' => 'Counselling marked complete. Athlete will appear on the department HOD dashboard if a department was set in the counselling note.']);
}
