<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: manage_staff.php');
    exit;
}

$staff_id = (int) ($_POST['staff_id'] ?? 0);
$user_id = isset($_POST['user_id']) ? (trim($_POST['user_id']) === '' ? null : (int) $_POST['user_id']) : null;
if ($staff_id <= 0) {
    header('Location: manage_staff.php?err=invalid');
    exit;
}

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    header('Location: manage_staff.php?err=db');
    exit;
}

$col = $conn->query("SHOW COLUMNS FROM staff LIKE 'user_id'");
if (!$col || $col->num_rows === 0) {
    $conn->query("ALTER TABLE staff ADD COLUMN user_id INT NULL DEFAULT NULL");
}

$old_user_id = null;
$old_res = $conn->query("SELECT user_id FROM staff WHERE staff_id = $staff_id LIMIT 1");
if ($old_res && $old_res->num_rows > 0) {
    $old_user_id = $old_res->fetch_assoc()['user_id'];
    if ($old_user_id !== null) {
        $old_user_id = (int)$old_user_id;
    }
}

if ($user_id !== null) {
    $r = $conn->query("SELECT id FROM users WHERE id = $user_id AND role IN ('Specialist', 'Department Head')");
    if (!$r || $r->num_rows === 0) {
        $conn->close();
        header('Location: manage_staff.php?err=user');
        exit;
    }
}

$stmt = $conn->prepare("UPDATE staff SET user_id = ? WHERE staff_id = ?");
if ($stmt) {
    $stmt->bind_param("ii", $user_id, $staff_id);
    $stmt->execute();
    $stmt->close();
}

// 1. Handle Unlinking / Updating Old User Department Mappings
if ($old_user_id !== null && $old_user_id !== $user_id) {
    $staff_dept_res = $conn->query("SELECT department FROM staff WHERE staff_id = $staff_id LIMIT 1");
    if ($staff_dept_res && $staff_dept_res->num_rows > 0) {
        $old_dept_name = trim($staff_dept_res->fetch_assoc()['department']);
        $old_dept_id = null;
        $old_dept_stmt = $conn->prepare("SELECT id FROM departments WHERE LOWER(TRIM(name)) = LOWER(?) LIMIT 1");
        if ($old_dept_stmt) {
            $old_dept_stmt->bind_param("s", $old_dept_name);
            $old_dept_stmt->execute();
            $old_dept_res = $old_dept_stmt->get_result();
            if ($old_dept_res && $old_dept_res->num_rows > 0) {
                $old_dept_id = (int)$old_dept_res->fetch_assoc()['id'];
            }
            $old_dept_stmt->close();
        }
        if ($old_dept_id !== null) {
            $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
            if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                $conn->query("DELETE FROM user_department_mapping WHERE user_id = $old_user_id AND department_id = $old_dept_id");
            }
        }
    }
    $conn->query("UPDATE users SET department_id = NULL, is_hod = 0 WHERE id = $old_user_id");
}

// 2. Handle Linking New User to Department
if ($user_id !== null) {
    $staff_res = $conn->query("SELECT department, role FROM staff WHERE staff_id = $staff_id LIMIT 1");
    if ($staff_res && $staff_res->num_rows > 0) {
        $staff_row = $staff_res->fetch_assoc();
        $dept_name = trim($staff_row['department']);
        $staff_role = trim($staff_row['role']);
        
        $dept_id = null;
        if ($dept_name !== '') {
            $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE LOWER(TRIM(name)) = LOWER(?) LIMIT 1");
            if ($dept_stmt) {
                $dept_stmt->bind_param("s", $dept_name);
                $dept_stmt->execute();
                $dept_res = $dept_stmt->get_result();
                if ($dept_res && $dept_res->num_rows > 0) {
                    $dept_id = (int)$dept_res->fetch_assoc()['id'];
                }
                $dept_stmt->close();
            }
            if ($dept_id === null) {
                $normalized_dept_name = ucwords(strtolower($dept_name));
                $dept_stmt = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
                if ($dept_stmt) {
                    $dept_stmt->bind_param("s", $normalized_dept_name);
                    $dept_stmt->execute();
                    $dept_res = $dept_stmt->get_result();
                    if ($dept_res && $dept_res->num_rows > 0) {
                        $dept_id = (int)$dept_res->fetch_assoc()['id'];
                    }
                    $dept_stmt->close();
                }
                if ($dept_id === null) {
                    $ins_dept = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
                    if ($ins_dept) {
                        $ins_dept->bind_param("s", $normalized_dept_name);
                        $ins_dept->execute();
                        $dept_id = (int)$conn->insert_id;
                        $ins_dept->close();
                    }
                }
            }
        }
        
        if ($dept_id !== null) {
            $is_hod = ($staff_role === 'Department Head') ? 1 : 0;
            
            // Add users table column checks just in case
            $hd = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'");
            if (!$hd || $hd->num_rows === 0) {
                $conn->query("ALTER TABLE users ADD COLUMN is_hod INT NOT NULL DEFAULT 0");
            }
            $dp = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'");
            if (!$dp || $dp->num_rows === 0) {
                $conn->query("ALTER TABLE users ADD COLUMN department_id INT NULL DEFAULT NULL");
            }
            
            $conn->query("UPDATE users SET department_id = $dept_id, is_hod = $is_hod WHERE id = $user_id");
            
            $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
            if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                $chk_map = $conn->prepare("SELECT id FROM user_department_mapping WHERE user_id = ? AND department_id = ?");
                if ($chk_map) {
                    $chk_map->bind_param("ii", $user_id, $dept_id);
                    $chk_map->execute();
                    $res_map = $chk_map->get_result();
                    if ($res_map && $res_map->num_rows > 0) {
                        $conn->query("UPDATE user_department_mapping SET is_hod = $is_hod, is_primary = 1 WHERE user_id = $user_id AND department_id = $dept_id");
                    } else {
                        $conn->query("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES ($user_id, $dept_id, 1, $is_hod)");
                    }
                    $chk_map->close();
                }
            }
        }
    }
}

$conn->close();

header('Location: manage_staff.php?linked=1');
exit;
