<?php
// IT Department Management Tab backend logic & helper queries
// This file is included in it_departments_management.php

// We will use the existing $conn from it_departments_management.php.

/**
 * Ensures a `staff` row exists for a user created/promoted here. Booking, appointment,
 * and clinical-report workflows across the app all resolve "specialist" via staff.user_id,
 * not via users.department_id / user_department_mapping alone — without this, a user can
 * appear fully "mapped" in Departments Management while still being unable to be booked,
 * receive appointments, or fill reports anywhere else in the system.
 */
if (!function_exists('it_dept_mgmt_ensure_staff_row')) {
    function it_dept_mgmt_ensure_staff_row(mysqli $conn, int $userId, string $displayName, int $departmentId): void
    {
        if ($userId <= 0) {
            return;
        }
        $chk = $conn->query("SELECT staff_id FROM staff WHERE user_id = " . $userId . " LIMIT 1");
        if ($chk && $chk->num_rows > 0) {
            return; // already linked
        }
        $deptName = '';
        if ($departmentId > 0) {
            $dRes = $conn->query("SELECT name FROM departments WHERE id = " . $departmentId . " LIMIT 1");
            if ($dRes && ($dRow = $dRes->fetch_assoc())) {
                $deptName = (string) $dRow['name'];
            }
        }
        $ins = $conn->prepare("INSERT INTO staff (full_name, role, department, user_id) VALUES (?, 'Specialist', ?, ?)");
        if ($ins) {
            $ins->bind_param("ssi", $displayName, $deptName, $userId);
            $ins->execute();
            $ins->close();
        }
    }
}

$tab_success_msg = '';
$tab_error_msg = '';

// Ensure active column exists in users table
$cr_active = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
if (!$cr_active || $cr_active->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1");
}

// Ensure full_name column exists in users table
$cr_fname = $conn->query("SHOW COLUMNS FROM users LIKE 'full_name'");
if (!$cr_fname || $cr_fname->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL DEFAULT NULL");
}

// Ensure dept_type and is_bookable columns exist on departments table
$cr_dept_type = $conn->query("SHOW COLUMNS FROM departments LIKE 'dept_type'");
if (!$cr_dept_type || $cr_dept_type->num_rows === 0) {
    $conn->query("ALTER TABLE departments ADD COLUMN dept_type VARCHAR(32) NOT NULL DEFAULT 'clinical'");
    $conn->query("UPDATE departments SET dept_type = 'management' WHERE name = 'IT Support' OR LOWER(name) LIKE '%management%' OR LOWER(name) LIKE '%admin%'");
}
$cr_is_bookable = $conn->query("SHOW COLUMNS FROM departments LIKE 'is_bookable'");
if (!$cr_is_bookable || $cr_is_bookable->num_rows === 0) {
    $conn->query("ALTER TABLE departments ADD COLUMN is_bookable TINYINT(1) NOT NULL DEFAULT 1");
    $conn->query("UPDATE departments SET is_bookable = 0 WHERE dept_type = 'management' OR name = 'IT Support' OR LOWER(name) LIKE '%management%' OR LOWER(name) LIKE '%admin%'");
}

// Auto-migrate legacy department assignments to user_department_mapping if missing
$map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
    $conn->query("
        INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod)
        SELECT u.id, u.department_id, 1, u.is_hod
        FROM users u
        LEFT JOIN user_department_mapping udm ON u.id = udm.user_id
        WHERE u.role NOT IN ('Athlete', 'Visitor')
          AND (u.active IS NULL OR u.active = 1)
          AND u.department_id IS NOT NULL AND u.department_id > 0
          AND udm.user_id IS NULL
    ");
}

// Sync is_hod from users to user_department_mapping for primary departments if mismatched
if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
    $conn->query("
        UPDATE user_department_mapping udm
        INNER JOIN users u ON u.id = udm.user_id
        SET udm.is_hod = u.is_hod
        WHERE udm.department_id = u.department_id
          AND udm.is_hod != u.is_hod
    ");
}

// ----------------- AUTOMATIC BACKFILL FOR UNMAPPED CLINICAL USERS -----------------
// Check for users with roles Specialist, Department Head, Centre Head who have department_id IS NULL
$unmapped_res = $conn->query("
    SELECT id, username, full_name, role, is_hod 
    FROM users 
    WHERE role IN ('Specialist', 'Department Head', 'Centre Head') 
      AND department_id IS NULL 
      AND (active IS NULL OR active = 1)
");
if ($unmapped_res && $unmapped_res->num_rows > 0) {
    while ($u = $unmapped_res->fetch_assoc()) {
        $uid = (int)$u['id'];
        $ufull = trim($u['full_name'] ?? '');
        $uname = trim($u['username'] ?? '');
        
        $dept_name = '';
        $resolved_role = trim($u['role']);
        
        // 1. Attempt to match via staff table
        $staff_stmt = $conn->prepare("SELECT department, role FROM staff WHERE user_id = ? OR (TRIM(full_name) = ? AND TRIM(full_name) != '') LIMIT 1");
        if ($staff_stmt) {
            $staff_stmt->bind_param("is", $uid, $ufull);
            $staff_stmt->execute();
            $staff_res = $staff_stmt->get_result();
            if ($staff_res && $staff_res->num_rows > 0) {
                $staff_row = $staff_res->fetch_assoc();
                $dept_name = trim($staff_row['department']);
                $resolved_role = trim($staff_row['role']);
            }
            $staff_stmt->close();
        }
        
        // 2. Fall back to joining form submissions if not found in staff
        if ($dept_name === '') {
            $sub = null;
            if ($ufull !== '') {
                $stmt_sub = $conn->prepare("SELECT department, position_job_title FROM joining_form_submissions WHERE TRIM(full_name) = ? ORDER BY id DESC LIMIT 1");
                if ($stmt_sub) {
                    $stmt_sub->bind_param("s", $ufull);
                    $stmt_sub->execute();
                    $res_sub = $stmt_sub->get_result();
                    if ($res_sub && $res_sub->num_rows > 0) {
                        $sub = $res_sub->fetch_assoc();
                    }
                    $stmt_sub->close();
                }
            }
            if (!$sub && $uname !== '') {
                $stmt_sub = $conn->prepare("SELECT department, position_job_title FROM joining_form_submissions WHERE TRIM(email) = ? OR TRIM(full_name) LIKE ? ORDER BY id DESC LIMIT 1");
                if ($stmt_sub) {
                    $like_uname = '%' . $uname . '%';
                    $stmt_sub->bind_param("ss", $uname, $like_uname);
                    $stmt_sub->execute();
                    $res_sub = $stmt_sub->get_result();
                    if ($res_sub && $res_sub->num_rows > 0) {
                        $sub = $res_sub->fetch_assoc();
                    }
                    $stmt_sub->close();
                }
            }
            if ($sub) {
                $dept_name = trim($sub['department'] ?? '');
                $resolved_role = trim($sub['position_job_title'] ?? '');
            }
        }
        
        // 3. Resolve department_id and update mapping tables
        if ($dept_name !== '') {
            $dept_id = null;
            $stmt_d = $conn->prepare("SELECT id FROM departments WHERE LOWER(TRIM(name)) = LOWER(?) LIMIT 1");
            if ($stmt_d) {
                $stmt_d->bind_param("s", $dept_name);
                $stmt_d->execute();
                $res_d = $stmt_d->get_result();
                if ($res_d && $res_d->num_rows > 0) {
                    $dept_id = (int)$res_d->fetch_assoc()['id'];
                }
                $stmt_d->close();
            }
            
            if ($dept_id === null) {
                $norm_name = ucwords(strtolower($dept_name));
                $stmt_d = $conn->prepare("SELECT id FROM departments WHERE name = ? LIMIT 1");
                if ($stmt_d) {
                    $stmt_d->bind_param("s", $norm_name);
                    $stmt_d->execute();
                    $res_d = $stmt_d->get_result();
                    if ($res_d && $res_d->num_rows > 0) {
                        $dept_id = (int)$res_d->fetch_assoc()['id'];
                    }
                    $stmt_d->close();
                }
                
                if ($dept_id === null) {
                    $ins_d = $conn->prepare("INSERT INTO departments (name) VALUES (?)");
                    if ($ins_d) {
                        $ins_d->bind_param("s", $norm_name);
                        if ($ins_d->execute()) {
                            $dept_id = (int)$conn->insert_id;
                        }
                        $ins_d->close();
                    }
                }
            }
            
            if ($dept_id !== null) {
                $is_hod = (int)$u['is_hod'];
                $normalized_role = strtolower($resolved_role);
                if ($u['role'] === 'Department Head' || strpos($normalized_role, 'head') !== false || strpos($normalized_role, 'hod') !== false) {
                    $is_hod = 1;
                }
                
                // Update users table
                $stmt_up = $conn->prepare("UPDATE users SET department_id = ?, is_hod = ? WHERE id = ?");
                if ($stmt_up) {
                    $stmt_up->bind_param("iii", $dept_id, $is_hod, $uid);
                    $stmt_up->execute();
                    $stmt_up->close();
                }
                
                // Update user_department_mapping
                if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                    $stmt_map = $conn->prepare("
                        INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod)
                        VALUES (?, ?, 1, ?)
                        ON DUPLICATE KEY UPDATE is_hod = ?
                    ");
                    if ($stmt_map) {
                        $stmt_map->bind_param("iiii", $uid, $dept_id, $is_hod, $is_hod);
                        $stmt_map->execute();
                        $stmt_map->close();
                    }
                }
            }
        }
    }
}
// ----------------------------------------------------------------------------------

// ----------------- BACKFILL: link already-existing Specialist/HOD accounts to a staff row -----------------
// Accounts created via "Create HOD" / "Add Specialist" before this fix only got a users +
// user_department_mapping row, never a staff row — leaving them visibly "mapped" here while unable
// to be booked, assigned appointments, or fill reports anywhere else (those all key off staff.user_id).
$staff_tbl_check = $conn->query("SHOW TABLES LIKE 'staff'");
if ($staff_tbl_check && $staff_tbl_check->num_rows > 0) {
    $unlinked_res = $conn->query("
        SELECT u.id, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS display_name,
               COALESCE(udm.department_id, u.department_id) AS department_id
        FROM users u
        LEFT JOIN staff s ON s.user_id = u.id
        LEFT JOIN user_department_mapping udm ON udm.user_id = u.id AND udm.is_primary = 1
        WHERE u.role NOT IN ('Athlete', 'Visitor')
          AND (u.active IS NULL OR u.active = 1)
          AND s.staff_id IS NULL
    ");
    if ($unlinked_res && $unlinked_res->num_rows > 0) {
        while ($u = $unlinked_res->fetch_assoc()) {
            it_dept_mgmt_ensure_staff_row($conn, (int)$u['id'], (string)$u['display_name'], (int)($u['department_id'] ?? 0));
        }
    }
}
// ----------------------------------------------------------------------------------

// Handle Create department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_add_department'])) {
    $name = trim($_POST['department_name'] ?? '');
    $dept_type = trim($_POST['dept_type'] ?? 'clinical');
    if (!in_array($dept_type, ['clinical', 'management'], true)) {
        $dept_type = 'clinical';
    }
    $is_bookable = ($dept_type === 'clinical') ? 1 : 0;
    if ($name === '') {
        $tab_error_msg = 'Please enter a department name.';
    } else {
        $stmt = $conn->prepare("INSERT INTO departments (name, dept_type, is_bookable) VALUES (?, ?, ?)");
        $stmt->bind_param("ssi", $name, $dept_type, $is_bookable);
        if ($stmt->execute()) {
            $label = ($dept_type === 'management') ? 'Management (Non-Bookable)' : 'Clinical (Bookable for Appointments)';
            $tab_success_msg = "Department \"$name\" created as $label.";
        } else {
            $tab_error_msg = 'Could not create department. Name may already exist.';
        }
        $stmt->close();
    }
}

// Handle Toggle Department Type (Clinical vs Management)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_toggle_dept_type'])) {
    $dept_id = (int)($_POST['dept_id'] ?? 0);
    $new_type = trim($_POST['new_dept_type'] ?? 'clinical');
    if (!in_array($new_type, ['clinical', 'management'], true)) {
        $new_type = 'clinical';
    }
    $new_is_bookable = ($new_type === 'clinical') ? 1 : 0;
    if ($dept_id > 0) {
        $stmt = $conn->prepare("UPDATE departments SET dept_type = ?, is_bookable = ? WHERE id = ?");
        $stmt->bind_param("sii", $new_type, $new_is_bookable, $dept_id);
        if ($stmt->execute()) {
            $label = ($new_type === 'management') ? 'Management (Non-Bookable)' : 'Clinical (Bookable for Appointments)';
            $tab_success_msg = "Department type updated to $label.";
        } else {
            $tab_error_msg = 'Failed to update department type.';
        }
        $stmt->close();
    }
}

// Handle Assign Existing User to Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_assign_existing_user'])) {
    $dept_id = (int)($_POST['department_id'] ?? 0);
    $target_uid = (int)($_POST['existing_user_id'] ?? 0);
    if ($dept_id <= 0 || $target_uid <= 0) {
        $tab_error_msg = 'Please select a valid user and department.';
    } else {
        $u_stmt = $conn->prepare("SELECT id, username, role, COALESCE(NULLIF(TRIM(full_name),''), username) AS display_name FROM users WHERE id = ? LIMIT 1");
        if ($u_stmt) {
            $u_stmt->bind_param("i", $target_uid);
            $u_stmt->execute();
            $u_row = $u_stmt->get_result()->fetch_assoc();
            $u_stmt->close();
            
            if ($u_row) {
                $target_username = $u_row['username'];
                $target_display = $u_row['display_name'];
                
                $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
                $already_mapped = false;
                if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                    $chk_m = $conn->prepare("SELECT id FROM user_department_mapping WHERE user_id = ? AND department_id = ?");
                    $chk_m->bind_param("ii", $target_uid, $dept_id);
                    $chk_m->execute();
                    if ($chk_m->get_result()->num_rows > 0) {
                        $already_mapped = true;
                    }
                    $chk_m->close();
                }
                
                if ($already_mapped) {
                    $tab_error_msg = "User \"{$target_display}\" ({$target_username}) is already assigned to this department.";
                } else {
                    if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                        $ins_m = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, 0, 0)");
                        $ins_m->bind_param("ii", $target_uid, $dept_id);
                        $ins_m->execute();
                        $ins_m->close();
                    }
                    $conn->query("UPDATE users SET department_id = $dept_id WHERE id = $target_uid AND (department_id IS NULL OR department_id = 0)");
                    it_dept_mgmt_ensure_staff_row($conn, $target_uid, $target_display, $dept_id);
                    $tab_success_msg = "Existing user \"{$target_display}\" ({$target_username}) successfully assigned to this department (no duplicate user created).";
                }
            } else {
                $tab_error_msg = 'Selected user not found.';
            }
        }
    }
}

// Handle Create / Assign HOD (Head of Department)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_add_hod'])) {
    $dept_id = (int)($_POST['department_id'] ?? 0);
    $target_uid = (int)($_POST['existing_user_id'] ?? 0);
    $hod_username = trim($_POST['hod_username'] ?? '');
    $hod_password = $_POST['hod_password'] ?? '';

    if ($dept_id <= 0) {
        $tab_error_msg = 'Invalid department specified.';
    } else {
        $has_hod = false;
        $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
        if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
            $existing = $conn->query("SELECT u.id FROM users u INNER JOIN user_department_mapping udm ON udm.user_id = u.id WHERE udm.department_id = $dept_id AND udm.is_hod = 1 AND (u.active IS NULL OR u.active = 1)");
            if ($existing && $existing->num_rows > 0) {
                $has_hod = true;
            }
        } else {
            $existing = $conn->query("SELECT id FROM users WHERE department_id = $dept_id AND is_hod = 1 AND (active IS NULL OR active = 1)");
            if ($existing && $existing->num_rows > 0) {
                $has_hod = true;
            }
        }

        if ($has_hod) {
            $tab_error_msg = 'This department already has an HOD. Remove the existing HOD first if you want to replace.';
        } else {
            $existing_uid = 0;
            $existing_display = '';
            if ($target_uid > 0) {
                $check_e = $conn->prepare("SELECT id, username, COALESCE(NULLIF(TRIM(full_name),''), username) AS display_name FROM users WHERE id = ? LIMIT 1");
                $check_e->bind_param("i", $target_uid);
                $check_e->execute();
                $r_e = $check_e->get_result()->fetch_assoc();
                $check_e->close();
                if ($r_e) {
                    $existing_uid = (int)$r_e['id'];
                    $hod_username = $r_e['username'];
                    $existing_display = $r_e['display_name'];
                }
            } elseif ($hod_username !== '') {
                $check_u = $conn->prepare("SELECT id, username, COALESCE(NULLIF(TRIM(full_name),''), username) AS display_name FROM users WHERE username = ? OR full_name = ? LIMIT 1");
                $check_u->bind_param("ss", $hod_username, $hod_username);
                $check_u->execute();
                $r_u = $check_u->get_result()->fetch_assoc();
                $check_u->close();
                if ($r_u) {
                    $existing_uid = (int)$r_u['id'];
                    $hod_username = $r_u['username'];
                    $existing_display = $r_u['display_name'];
                }
            }

            if ($existing_uid > 0) {
                if ($hod_password !== '') {
                    $hash = password_hash($hod_password, PASSWORD_DEFAULT);
                    $conn->query("UPDATE users SET password_hash = '" . $conn->real_escape_string($hash) . "', department_id = $dept_id, is_hod = 1 WHERE id = $existing_uid");
                } else {
                    $conn->query("UPDATE users SET department_id = $dept_id, is_hod = 1 WHERE id = $existing_uid");
                }
                
                if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                    $conn->query("UPDATE user_department_mapping SET is_hod = 0 WHERE user_id = $existing_uid");
                    $chk_map = $conn->prepare("SELECT id FROM user_department_mapping WHERE user_id = ? AND department_id = ?");
                    $chk_map->bind_param("ii", $existing_uid, $dept_id);
                    $chk_map->execute();
                    $res_map = $chk_map->get_result();
                    if ($res_map->num_rows > 0) {
                        $upd_map = $conn->prepare("UPDATE user_department_mapping SET is_hod = 1, is_primary = 1 WHERE user_id = ? AND department_id = ?");
                        $upd_map->bind_param("ii", $existing_uid, $dept_id);
                        $upd_map->execute();
                        $upd_map->close();
                    } else {
                        $ins_map = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, 1, 1)");
                        $ins_map->bind_param("ii", $existing_uid, $dept_id);
                        $ins_map->execute();
                        $ins_map->close();
                    }
                    $chk_map->close();
                }
                it_dept_mgmt_ensure_staff_row($conn, $existing_uid, $existing_display !== '' ? $existing_display : $hod_username, $dept_id);
                $tab_success_msg = "Existing user \"$hod_username\" assigned as HOD for this department (no duplicate user created).";
            } else {
                if ($hod_username === '' || $hod_password === '') {
                    $tab_error_msg = 'Please fill Username and Password for new HOD.';
                } else {
                    $hash = password_hash($hod_password, PASSWORD_DEFAULT);
                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, department_id, is_hod) VALUES (?, ?, 'Specialist', ?, 1)");
                    $ins->bind_param("ssi", $hod_username, $hash, $dept_id);
                    if ($ins->execute()) {
                        $new_uid = (int)$conn->insert_id;
                        $tab_success_msg = "New HOD \"$hod_username\" created.";

                        if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                            $ins_map = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, 1, 1)");
                            $ins_map->bind_param("ii", $new_uid, $dept_id);
                            $ins_map->execute();
                            $ins_map->close();
                        }
                        it_dept_mgmt_ensure_staff_row($conn, $new_uid, $hod_username, $dept_id);
                    } else {
                        $tab_error_msg = 'Could not create HOD.';
                    }
                    $ins->close();
                }
            }
        }
    }
}

// Handle Add / Assign Specialist under department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_add_specialist'])) {
    $dept_id = (int)($_POST['department_id'] ?? 0);
    $spec_username = trim($_POST['specialist_username'] ?? '');
    $spec_password = $_POST['specialist_password'] ?? '';
    if ($dept_id <= 0 || $spec_username === '') {
        $tab_error_msg = 'Please specify a department and username.';
    } else {
        $check = $conn->prepare("SELECT id, username, COALESCE(NULLIF(TRIM(full_name),''), username) AS display_name FROM users WHERE username = ? OR full_name = ? LIMIT 1");
        $check->bind_param("ss", $spec_username, $spec_username);
        $check->execute();
        $res = $check->get_result();
        if ($res && $res->num_rows > 0) {
            $existing_u = $res->fetch_assoc();
            $existing_uid = (int)$existing_u['id'];
            $existing_uname = $existing_u['username'];
            $existing_disp = $existing_u['display_name'];
            $check->close();

            $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
            $already_mapped = false;
            if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                $chk_m = $conn->prepare("SELECT id FROM user_department_mapping WHERE user_id = ? AND department_id = ?");
                $chk_m->bind_param("ii", $existing_uid, $dept_id);
                $chk_m->execute();
                if ($chk_m->get_result()->num_rows > 0) {
                    $already_mapped = true;
                }
                $chk_m->close();
            }

            if ($already_mapped) {
                $tab_error_msg = "User \"{$existing_disp}\" ({$existing_uname}) is already assigned to this department.";
            } else {
                if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                    $ins_m = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, 0, 0)");
                    $ins_m->bind_param("ii", $existing_uid, $dept_id);
                    $ins_m->execute();
                    $ins_m->close();
                }
                $conn->query("UPDATE users SET department_id = $dept_id WHERE id = $existing_uid AND (department_id IS NULL OR department_id = 0)");
                if ($spec_password !== '') {
                    $hash = password_hash($spec_password, PASSWORD_DEFAULT);
                    $conn->query("UPDATE users SET password_hash = '" . $conn->real_escape_string($hash) . "' WHERE id = $existing_uid");
                }
                it_dept_mgmt_ensure_staff_row($conn, $existing_uid, $existing_disp, $dept_id);
                $tab_success_msg = "Existing user \"{$existing_disp}\" ({$existing_uname}) assigned to this department (no duplicate user created).";
            }
        } else {
            $check->close();
            if ($spec_password === '') {
                $tab_error_msg = 'Password is required for a new user account.';
            } else {
                $hash = password_hash($spec_password, PASSWORD_DEFAULT);
                $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, department_id, is_hod) VALUES (?, ?, 'Specialist', ?, 0)");
                $ins->bind_param("ssi", $spec_username, $hash, $dept_id);
                if ($ins->execute()) {
                    $new_uid = (int)$conn->insert_id;
                    $tab_success_msg = "New Specialist \"$spec_username\" created and assigned.";
                    
                    $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
                    if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                        $ins_map = $conn->prepare("INSERT INTO user_department_mapping (user_id, department_id, is_primary, is_hod) VALUES (?, ?, 1, 0)");
                        $ins_map->bind_param("ii", $new_uid, $dept_id);
                        $ins_map->execute();
                        $ins_map->close();
                    }
                    it_dept_mgmt_ensure_staff_row($conn, $new_uid, $spec_username, $dept_id);
                } else {
                    $tab_error_msg = 'Could not create Specialist.';
                }
                $ins->close();
            }
        }
    }
}

// Handle Delete Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_delete_department'])) {
    $dept_id = (int)($_POST['tab_delete_department'] ?? 0);
    if ($dept_id > 0) {
        $chk = $conn->query("SELECT name FROM departments WHERE id = $dept_id LIMIT 1");
        if ($chk && $chk->num_rows > 0) {
            $dname = $chk->fetch_assoc()['name'];
            if (in_array($dname, ['IT Support', 'Counselling'])) {
                $tab_error_msg = "The '{$dname}' department cannot be removed.";
            } else {
                $conn->query("UPDATE users SET department_id = NULL, is_hod = 0 WHERE department_id = $dept_id");
                $conn->query("DELETE FROM departments WHERE id = $dept_id");
                
                // Clean up user_department_mapping
                $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
                if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                    $conn->query("DELETE FROM user_department_mapping WHERE department_id = $dept_id");
                }
                
                $tab_success_msg = 'Department removed.';
            }
        }
    }
}

// Handle Remove User/HOD/Specialist from Department
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tab_delete_dept_user_id'])) {
    $uid = (int)$_POST['tab_delete_dept_user_id'];
    $dept_id_to_remove = (int)($_POST['tab_delete_dept_id'] ?? 0);
    if ($uid > 0) {
        // Query user's role to determine action
        $role_res = $conn->query("SELECT role FROM users WHERE id = $uid LIMIT 1");
        if ($role_res && $role_res->num_rows > 0) {
            $user_role = $role_res->fetch_assoc()['role'];
            if ($user_role === 'IT Support') {
                // Delete IT Support user
                $conn->query("DELETE FROM users WHERE id = $uid AND role = 'IT Support'");
                $tab_success_msg = 'IT Support user deleted.';
            } else {
                // For specialists, delete mapping
                $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
                if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                    $conn->query("DELETE FROM user_department_mapping WHERE user_id = $uid AND department_id = $dept_id_to_remove");
                }

                // If this department is their primary department_id in users, re-assign primary to next department or NULL
                $get_dept = $conn->prepare("SELECT department_id FROM users WHERE id = ?");
                $get_dept->bind_param("i", $uid);
                $get_dept->execute();
                $res_dept = $get_dept->get_result()->fetch_assoc();
                $curr_dept_id = $res_dept ? (int)$res_dept['department_id'] : 0;
                $get_dept->close();

                if ($curr_dept_id === $dept_id_to_remove) {
                    $next_primary = null;
                    if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
                        $next_res = $conn->query("SELECT department_id, is_hod FROM user_department_mapping WHERE user_id = $uid ORDER BY is_primary DESC, department_id ASC LIMIT 1");
                        if ($next_res && $next_res->num_rows > 0) {
                            $next_primary = $next_res->fetch_assoc();
                        }
                    }

                    if ($next_primary) {
                        $new_dept = (int)$next_primary['department_id'];
                        $new_hod = (int)$next_primary['is_hod'];
                        $upd_stmt = $conn->prepare("UPDATE users SET department_id = ?, is_hod = ? WHERE id = ?");
                        $upd_stmt->bind_param("iii", $new_dept, $new_hod, $uid);
                        $upd_stmt->execute();
                        $upd_stmt->close();
                    } else {
                        $upd_stmt = $conn->prepare("UPDATE users SET department_id = NULL, is_hod = 0 WHERE id = ?");
                        $upd_stmt->bind_param("i", $uid);
                        $upd_stmt->execute();
                        $upd_stmt->close();
                    }
                }
                $tab_success_msg = 'User removed from department.';
            }
        }
    }
}

// Fetch departments for rendering
// Fetch departments for rendering
$tab_departments = $conn->query("SELECT id, name, session_duration, break_duration, COALESCE(dept_type, 'clinical') AS dept_type, COALESCE(is_bookable, 1) AS is_bookable, created_at FROM departments ORDER BY name");
$tab_dept_list = [];
if ($tab_departments && $tab_departments->num_rows > 0) {
    while ($row = $tab_departments->fetch_assoc()) {
        $tab_dept_list[] = $row;
    }
}

// Fetch all active non-client users for "Assign Existing User" dropdown
$all_existing_users = [];
$all_u_res = $conn->query("
    SELECT u.id, u.username, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS display_name, u.role
    FROM users u
    WHERE (u.active IS NULL OR u.active = 1) AND u.role NOT IN ('Athlete', 'Visitor')
    ORDER BY display_name ASC
");
if ($all_u_res && $all_u_res->num_rows > 0) {
    while ($r = $all_u_res->fetch_assoc()) {
        $all_existing_users[] = $r;
    }
}

$user_mapped_ids_by_dept = [];

// Fetch user mappings/departments
$tab_hod_by_dept = [];
$tab_specialists_by_dept = [];
$tab_it_support_dept_id = null;
$tab_it_support_users = [];

foreach ($tab_dept_list as $d) {
    $did = (int)$d['id'];
    $tab_hod_by_dept[$did] = null;
    $tab_specialists_by_dept[$did] = [];
    $user_mapped_ids_by_dept[$did] = [];
    if ($d['name'] === 'IT Support') {
        $tab_it_support_dept_id = $did;
    }
}

// Map specialists and staff users to departments using user_department_mapping or fallback to legacy department_id
if (count($tab_dept_list) > 0) {
    $map_tbl_check = $conn->query("SHOW TABLES LIKE 'user_department_mapping'");
    if ($map_tbl_check && $map_tbl_check->num_rows > 0) {
        $users_q = "
            SELECT u.id, u.username, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS display_name,
                   udm.department_id, udm.is_hod, u.role
            FROM users u
            INNER JOIN user_department_mapping udm ON udm.user_id = u.id
            WHERE (u.active IS NULL OR u.active = 1) AND u.role NOT IN ('Athlete', 'Visitor')
            ORDER BY udm.is_hod DESC, display_name ASC
        ";
        $users_res = $conn->query($users_q);
        if ($users_res && $users_res->num_rows > 0) {
            while ($u = $users_res->fetch_assoc()) {
                $did = (int)$u['department_id'];
                if (array_key_exists($did, $tab_hod_by_dept)) {
                    $user_mapped_ids_by_dept[$did][(int)$u['id']] = true;
                    if (!empty($u['is_hod'])) {
                        $tab_hod_by_dept[$did] = $u;
                    } else {
                        $tab_specialists_by_dept[$did][] = $u;
                    }
                }
            }
        }

        // Fallback for users with legacy department_id set in users table but no user_department_mapping record
        $users_legacy_q = "
            SELECT u.id, u.username, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS display_name,
                   u.department_id, u.is_hod, u.role
            FROM users u
            LEFT JOIN user_department_mapping udm ON udm.user_id = u.id AND udm.department_id = u.department_id
            WHERE udm.id IS NULL
              AND u.department_id IS NOT NULL AND u.department_id > 0
              AND (u.active IS NULL OR u.active = 1) AND u.role NOT IN ('Athlete', 'Visitor')
            ORDER BY u.is_hod DESC, display_name ASC
        ";
        $users_legacy_res = $conn->query($users_legacy_q);
        if ($users_legacy_res && $users_legacy_res->num_rows > 0) {
            while ($u = $users_legacy_res->fetch_assoc()) {
                $did = (int)$u['department_id'];
                if (array_key_exists($did, $tab_hod_by_dept) && !isset($user_mapped_ids_by_dept[$did][(int)$u['id']])) {
                    $user_mapped_ids_by_dept[$did][(int)$u['id']] = true;
                    if (!empty($u['is_hod']) && empty($tab_hod_by_dept[$did])) {
                        $tab_hod_by_dept[$did] = $u;
                    } else {
                        $tab_specialists_by_dept[$did][] = $u;
                    }
                }
            }
        }
    } else {
        $ids = array_map(function ($x) { return $x['id']; }, $tab_dept_list);
        $placeholders = implode(',', array_map('intval', $ids));
        $users = $conn->query("
            SELECT u.id, u.username, COALESCE(NULLIF(TRIM(u.full_name), ''), u.username) AS display_name, u.department_id, u.is_hod, u.role
            FROM users u
            WHERE (u.active IS NULL OR u.active = 1) AND u.role NOT IN ('Athlete', 'Visitor')
              AND u.department_id IN ($placeholders)
            ORDER BY u.is_hod DESC, display_name ASC
        ");
        if ($users && $users->num_rows > 0) {
            while ($u = $users->fetch_assoc()) {
                $did = (int)$u['department_id'];
                $user_mapped_ids_by_dept[$did][(int)$u['id']] = true;
                if (!empty($u['is_hod'])) {
                    $tab_hod_by_dept[$did] = $u;
                } else {
                    $tab_specialists_by_dept[$did][] = $u;
                }
            }
        }
    }
}

// IT Support users (role = IT Support; not Specialists)
if ($tab_it_support_dept_id !== null) {
    $it_res = $conn->query("SELECT id, username, created_at FROM users WHERE role = 'IT Support' AND (department_id = $tab_it_support_dept_id OR department_id IS NULL) ORDER BY username");
    if ($it_res && $it_res->num_rows > 0) {
        while ($row = $it_res->fetch_assoc()) {
            $tab_it_support_users[] = $row;
            $user_mapped_ids_by_dept[$tab_it_support_dept_id][(int)$row['id']] = true;
        }
    }
}

if (!isset($tab_logic_only) || !$tab_logic_only):
?>

<!-- Tab Panel content for Department Management -->
<div id="dept-mgmt-panel" class="animate-in">
    <?php
    // Diagnostics
    $diag_res = $conn->query("SELECT COUNT(*) AS count FROM user_department_mapping");
    $diag_count = $diag_res ? $diag_res->fetch_assoc()['count'] : "failed: " . $conn->error;

    $diag_users = $conn->query("SELECT COUNT(*) AS count FROM users WHERE role NOT IN ('Athlete', 'Visitor') AND (active IS NULL OR active = 1)");
    $diag_users_count = $diag_users ? $diag_users->fetch_assoc()['count'] : "failed: " . $conn->error;

    $diag_join = $conn->query("
        SELECT COUNT(*) AS count
        FROM users u
        INNER JOIN user_department_mapping udm ON udm.user_id = u.id
        WHERE u.role NOT IN ('Athlete', 'Visitor') AND (u.active IS NULL OR u.active = 1)
    ");
    $diag_join_count = $diag_join ? $diag_join->fetch_assoc()['count'] : "failed: " . $conn->error;

    echo "<div class='bg-yellow-50 border border-yellow-200 text-yellow-800 p-4 rounded-2xl mb-6 text-xs font-mono'>";
    echo "DIAGNOSTICS:<br>";
    echo "Mappings Count: $diag_count<br>";
    echo "Active Specialists Count: $diag_users_count<br>";
    echo "Joined Count: $diag_join_count<br>";
    if (isset($users_res) && !$users_res) {
        echo "Query Error: " . $conn->error . "<br>";
    }
    echo "</div>";
    ?>
    <!-- Success/Error Messages for Tab -->
    <?php if ($tab_success_msg): ?>
        <div class="mb-6 p-4 bg-green-50 border border-green-200 text-green-700 rounded-2xl text-sm font-bold flex items-center gap-3 animate-in">
            <span>✅</span> <?php echo $tab_success_msg; ?>
        </div>
    <?php endif; ?>
    <?php if ($tab_error_msg): ?>
        <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 rounded-2xl text-sm font-bold flex items-center gap-3 animate-in">
            <span>⚠️</span> <?php echo $tab_error_msg; ?>
        </div>
    <?php endif; ?>

    <!-- Info Section -->
    <div class="mb-8 p-6 bg-blue-600 rounded-3xl text-white shadow-xl shadow-blue-500/20">
        <div class="flex items-center gap-4">
            <div class="w-12 h-12 bg-white/20 rounded-2xl flex items-center justify-center text-2xl">🏢</div>
            <div>
                <h2 class="text-xl font-black">Department Management</h2>
                <p class="text-blue-100 text-sm font-medium mt-1">
                    Manage clinical departments, assign HOD roles, and manage specialists.
                </p>
            </div>
        </div>
    </div>

    <!-- Create Department Section -->
    <div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-6 mb-8">
        <div class="flex items-center gap-3 mb-2">
            <span class="flex items-center justify-center w-8 h-8 rounded-full bg-blue-600/10 text-blue-600 text-sm font-bold">1</span>
            <h3 class="text-sm font-black text-[#0a192f] uppercase tracking-widest">Create Department</h3>
        </div>
        <p class="text-slate-400 text-[10px] font-bold uppercase tracking-wider mb-6 ml-11">
            Add a new department. Select whether it is Clinical (for appointments) or Management/Admin (non-bookable).
        </p>
        <form method="POST" class="flex flex-wrap items-end gap-4 ml-11">
            <input type="hidden" name="tab_add_department" value="1">
            <div class="flex-1 min-w-[220px]">
                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Department Name</label>
                <input type="text" name="department_name" required maxlength="100" placeholder="e.g. Physiotherapy"
                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-black text-[#0a192f] focus:bg-white focus:border-blue-500 outline-none transition-all">
            </div>
            <div class="w-full sm:w-auto min-w-[220px]">
                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Department Type</label>
                <select name="dept_type" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-black text-[#0a192f] focus:bg-white focus:border-blue-500 outline-none transition-all">
                    <option value="clinical">Clinical (Bookable for Appointments)</option>
                    <option value="management">Management / Admin (Non-Bookable)</option>
                </select>
            </div>
            <button type="submit"
                class="px-6 py-3 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg active:scale-95">
                Create Department
            </button>
        </form>
    </div>

    <!-- List Departments -->
    <?php if (empty($tab_dept_list)): ?>
        <div class="bg-white/80 border border-white/50 rounded-3xl p-10 text-center text-slate-500">
            <p class="text-sm font-bold italic">No departments created yet.</p>
        </div>
    <?php else: ?>
        <div class="space-y-6">
            <?php foreach ($tab_dept_list as $dept):
                $did = (int)$dept['id'];
                $is_it_support_dept = ($dept['name'] === 'IT Support');
                $hod = $tab_hod_by_dept[$did] ?? null;
                $dept_specialists = $tab_specialists_by_dept[$did] ?? [];
                $is_mgmt = ($dept['dept_type'] ?? 'clinical') === 'management' || empty($dept['is_bookable']);
            ?>
                <div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                    <div class="p-6 border-b border-white/50 flex flex-wrap justify-between items-center gap-4 bg-slate-50/30">
                        <div class="flex items-center gap-3">
                            <h4 class="font-black text-[#0a192f] uppercase tracking-wider text-sm">
                                <?php echo htmlspecialchars($dept['name']); ?>
                            </h4>
                            <?php if ($is_mgmt): ?>
                                <span class="px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest bg-purple-100 text-purple-700 border border-purple-200">
                                    Management (Non-Bookable)
                                </span>
                            <?php else: ?>
                                <span class="px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest bg-emerald-100 text-emerald-700 border border-emerald-200">
                                    Clinical (Bookable)
                                </span>
                            <?php endif; ?>

                            <?php if (!$is_it_support_dept): ?>
                                <form method="POST" class="inline ml-1">
                                    <input type="hidden" name="tab_toggle_dept_type" value="1">
                                    <input type="hidden" name="dept_id" value="<?php echo $did; ?>">
                                    <input type="hidden" name="new_dept_type" value="<?php echo $is_mgmt ? 'clinical' : 'management'; ?>">
                                    <button type="submit" class="text-[9px] font-bold text-blue-600 hover:text-blue-800 underline">
                                        Switch to <?php echo $is_mgmt ? 'Clinical (Bookable)' : 'Management (Non-Bookable)'; ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <?php if (!$is_it_support_dept): ?>
                            <form method="POST" class="inline" onsubmit="return confirm('Remove this department? HOD and Specialists mapping will be unlinked.');">
                                <input type="hidden" name="tab_delete_department" value="<?php echo $did; ?>">
                                <button type="submit" class="text-rose-600 hover:text-rose-700 text-[10px] font-black uppercase tracking-widest">
                                    Remove Department
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="text-slate-400 text-[10px] font-black uppercase tracking-widest">System Default</span>
                        <?php endif; ?>
                    </div>

                    <div class="p-6 space-y-6">
                        <?php if ($is_it_support_dept): ?>
                            <div>
                                <h5 class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">IT Support Users</h5>
                                <p class="text-slate-500 text-xs font-medium mb-4">
                                    Users with role <strong>IT Support</strong> appear here. They log in and access the IT Control console.
                                </p>
                                <?php if (empty($tab_it_support_users)): ?>
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200 text-xs text-slate-400 italic">
                                        No IT Support users yet.
                                    </div>
                                <?php else: ?>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left text-xs font-medium">
                                            <tbody class="divide-y divide-slate-100">
                                                <?php foreach ($tab_it_support_users as $u): ?>
                                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                                        <td class="py-3 font-bold text-[#0a192f]"><?php echo htmlspecialchars($u['username']); ?></td>
                                                        <td class="py-3 text-slate-400 text-[10px] uppercase font-bold"><?php echo !empty($u['created_at']) ? date('M j, Y', strtotime($u['created_at'])) : ''; ?></td>
                                                        <td class="py-3 text-right">
                                                            <form method="POST" class="inline" onsubmit="return confirm('Remove this IT Support user?');">
                                                                <input type="hidden" name="tab_delete_dept_user_id" value="<?php echo (int)$u['id']; ?>">
                                                                <input type="hidden" name="tab_delete_dept_id" value="<?php echo $did; ?>">
                                                                <button type="submit" class="text-rose-500 hover:text-rose-600 text-[10px] font-black uppercase tracking-widest">
                                                                    Remove
                                                                </button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <!-- Department Users -->
                            <div>
                                <h5 class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Department Users</h5>
                                <p class="text-slate-500 text-xs font-medium mb-4">
                                    HODs, Consultants, and Specialists assigned to this department appear here.
                                </p>
                                <?php if (!$hod && empty($dept_specialists)): ?>
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200 text-xs text-slate-400 italic mb-6">
                                        No users assigned to this department yet.
                                    </div>
                                <?php else: ?>
                                    <div class="overflow-x-auto mb-6">
                                        <table class="w-full text-left text-xs font-medium">
                                            <tbody class="divide-y divide-slate-100">
                                                <?php if ($hod): ?>
                                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                                        <td class="py-3 font-bold text-emerald-600">
                                                            👑 <?php echo htmlspecialchars($hod['display_name']); ?>
                                                            <?php if ($hod['display_name'] !== $hod['username']): ?>
                                                                <span class="text-xs text-slate-400 font-medium font-sans">(<?php echo htmlspecialchars($hod['username']); ?>)</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="py-3 text-slate-400 text-[10px] uppercase font-bold">HOD / Consultant</td>
                                                        <td class="py-3 text-right">
                                                            <form method="POST" class="inline" onsubmit="return confirm('Remove HOD status from this user for this department?');">
                                                                <input type="hidden" name="tab_delete_dept_user_id" value="<?php echo (int)$hod['id']; ?>">
                                                                <input type="hidden" name="tab_delete_dept_id" value="<?php echo $did; ?>">
                                                                <button type="submit" class="text-rose-500 hover:text-rose-600 text-[10px] font-black uppercase tracking-widest">
                                                                    Remove
                                                                </button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endif; ?>
                                                <?php foreach ($dept_specialists as $s): ?>
                                                    <tr class="hover:bg-slate-50/50 transition-colors">
                                                        <td class="py-3 font-bold text-[#0a192f]">
                                                            👤 <?php echo htmlspecialchars($s['display_name']); ?>
                                                            <?php if ($s['display_name'] !== $s['username']): ?>
                                                                <span class="text-xs text-slate-400 font-medium font-sans">(<?php echo htmlspecialchars($s['username']); ?>)</span>
                                                            <?php endif; ?>
                                                        </td>
                                                         <td class="py-3 text-slate-400 text-[10px] uppercase font-bold"><?php echo htmlspecialchars($s['role'] ?? 'Specialist'); ?></td>
                                                        <td class="py-3 text-right">
                                                            <form method="POST" class="inline" onsubmit="return confirm('Remove this Specialist from <?php echo htmlspecialchars($dept['name']); ?>?');">
                                                                <input type="hidden" name="tab_delete_dept_user_id" value="<?php echo (int)$s['id']; ?>">
                                                                <input type="hidden" name="tab_delete_dept_id" value="<?php echo $did; ?>">
                                                                <button type="submit" class="text-rose-500 hover:text-rose-600 text-[10px] font-black uppercase tracking-widest">
                                                                    Remove
                                                                </button>
                                                            </form>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Management Actions -->
                            <div class="mt-6 border-t border-slate-100 pt-6 space-y-4">
                                <!-- Option A: Assign Existing User (No Duplicate User Created) -->
                                <div class="p-4 bg-slate-50/80 border border-slate-200 rounded-2xl">
                                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Assign Existing User to Department (No Duplicate User Created)</label>
                                    <form method="POST" class="flex flex-wrap items-center gap-3">
                                        <input type="hidden" name="tab_assign_existing_user" value="1">
                                        <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                        <select name="existing_user_id" required class="flex-1 min-w-[240px] bg-white border border-slate-200 rounded-xl px-4 py-2 text-xs font-black text-[#0a192f] focus:border-blue-500 outline-none transition-all">
                                            <option value="">-- Select Existing User to Assign --</option>
                                            <?php foreach ($all_existing_users as $ex_u): 
                                                if (isset($user_mapped_ids_by_dept[$did][$ex_u['id']])) continue;
                                            ?>
                                                <option value="<?php echo (int)$ex_u['id']; ?>">
                                                    <?php echo htmlspecialchars($ex_u['display_name']); ?> (Username: <?php echo htmlspecialchars($ex_u['username']); ?> • Role: <?php echo htmlspecialchars($ex_u['role']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="py-2 px-5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg active:scale-95 transition-all">
                                            Assign Existing User
                                        </button>
                                    </form>
                                </div>

                                <?php if ($hod): ?>
                                    <details class="group border border-slate-200 rounded-2xl overflow-hidden bg-slate-50/50">
                                        <summary class="cursor-pointer list-none flex items-center justify-between p-4 font-black text-[#0a192f] uppercase tracking-widest text-[10px] select-none hover:bg-slate-50 transition-colors">
                                            <span>➕ Create New User Account</span>
                                            <span class="transition-transform group-open:rotate-45 font-bold">＋</span>
                                        </summary>
                                        <div class="p-4 border-t border-slate-200 bg-white">
                                            <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                                <input type="hidden" name="tab_add_specialist" value="1">
                                                <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                                <input type="text" name="specialist_username" required placeholder="Username / Email"
                                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-black text-[#0a192f] focus:bg-white focus:border-blue-500 outline-none transition-all">
                                                <input type="password" name="specialist_password" required placeholder="Password"
                                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-2 text-xs font-black text-[#0a192f] focus:bg-white focus:border-blue-500 outline-none transition-all">
                                                <button type="submit"
                                                    class="w-full py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg active:scale-95 transition-all">
                                                    Create / Assign
                                                </button>
                                            </form>
                                        </div>
                                    </details>
                                <?php else: ?>
                                    <div class="p-5 bg-amber-50 border border-amber-200 rounded-2xl space-y-4">
                                        <p class="text-xs font-bold text-amber-800">This department has no HOD/Consultant assigned. Assign an existing user as HOD or create one below.</p>
                                        
                                        <form method="POST" class="flex flex-wrap items-center gap-3">
                                            <input type="hidden" name="tab_add_hod" value="1">
                                            <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                            <select name="existing_user_id" required class="flex-1 min-w-[240px] bg-white border border-slate-200 rounded-xl px-4 py-2 text-xs font-black text-[#0a192f] focus:border-blue-500 outline-none transition-all">
                                                <option value="">-- Select Existing User as HOD --</option>
                                                <?php foreach ($all_existing_users as $ex_u): ?>
                                                    <option value="<?php echo (int)$ex_u['id']; ?>">
                                                        <?php echo htmlspecialchars($ex_u['display_name']); ?> (<?php echo htmlspecialchars($ex_u['username']); ?> • <?php echo htmlspecialchars($ex_u['role']); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="py-2 px-5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg active:scale-95 transition-all">
                                                Assign Existing User as HOD
                                            </button>
                                        </form>

                                        <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3 border-t border-amber-200/60">
                                            <input type="hidden" name="tab_add_hod" value="1">
                                            <input type="hidden" name="department_id" value="<?php echo $did; ?>">
                                            <input type="text" name="hod_username" placeholder="Username / Email"
                                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2 text-xs font-black text-[#0a192f] focus:border-blue-500 outline-none transition-all">
                                            <input type="password" name="hod_password" placeholder="Password"
                                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2 text-xs font-black text-[#0a192f] focus:border-blue-500 outline-none transition-all">
                                            <button type="submit"
                                                class="w-full py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg active:scale-95 transition-all">
                                                Create HOD Account
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
