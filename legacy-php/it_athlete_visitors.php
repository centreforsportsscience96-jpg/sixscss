<?php
ob_start();
require_once __DIR__ . '/includes/session_init.php';

// Prevent SQL warnings from hard-crashing this page; handle query failures gracefully.
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

if (!rbac_session_has_it_console_access()) {
    ob_end_clean();
    header('Location: login.html');
    exit;
}

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    die("Database connection failed.");
}

// Ensure columns exist for athlete/visitor onboarding
try {
    $cr_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'");
    if (!$cr_reg || $cr_reg->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN registration_id INT NULL DEFAULT NULL");
    }
} catch (\Throwable $e) {}
try {
    $col_disp = $conn->query("SHOW COLUMNS FROM users LIKE 'password_display'");
    if (!$col_disp || $col_disp->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN password_display VARCHAR(255) NULL DEFAULT NULL");
    }

    $col_active = $conn->query("SHOW COLUMNS FROM users LIKE 'active'");
    if (!$col_active || $col_active->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1");
    }

    $col_coach_access = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_access_active'");
    if (!$col_coach_access || $col_coach_access->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN coach_access_active TINYINT(1) NOT NULL DEFAULT 0");
    } else {
        $conn->query("ALTER TABLE registrations MODIFY COLUMN coach_access_active TINYINT(1) NOT NULL DEFAULT 0");
    }

    $col_onb = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_onboarded'");
    if (!$col_onb || $col_onb->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN coach_onboarded TINYINT(1) NOT NULL DEFAULT 0");
    }

    // Additional column safety checks (MySQL does not support ADD COLUMN IF NOT EXISTS on all servers)
    $reg_extra_cols = [
        'photo_path' => 'VARCHAR(255) NULL',
        'counselling_notes_summary' => 'TEXT NULL',
        'coach_name' => 'VARCHAR(255) NULL',
        'coach_email' => 'VARCHAR(255) NULL',
        'college' => 'VARCHAR(255) NULL',
        'project_id' => 'INT NULL',
    ];
    foreach ($reg_extra_cols as $colName => $colDef) {
        $esc = $conn->real_escape_string($colName);
        $chk = $conn->query("SHOW COLUMNS FROM registrations LIKE '" . $esc . "'");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query('ALTER TABLE registrations ADD COLUMN `' . str_replace('`', '``', $colName) . '` ' . $colDef);
        }
    }
    $chk_coach_data = $conn->query("SHOW COLUMNS FROM registrations LIKE 'coach_form_data'");
    if (!$chk_coach_data || $chk_coach_data->num_rows === 0) {
        $conn->query("ALTER TABLE registrations ADD COLUMN coach_form_data LONGTEXT NULL");
    }
} catch (\Throwable $e) {}


// Package and Package Assignments
try {
    // Sync schema with master data
    $conn->query("CREATE TABLE IF NOT EXISTS user_packages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        registration_id INT NOT NULL,
        package_id INT NOT NULL,
        total_sessions INT NOT NULL DEFAULT 0,
        completed_sessions INT NOT NULL DEFAULT 0,
        remaining_sessions INT NOT NULL DEFAULT 0,
        assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_reg_id (registration_id),
        INDEX idx_pkg_id (package_id)
    )");

    $chk_ts = $conn->query("SHOW COLUMNS FROM user_packages LIKE 'total_sessions'");
    if (!$chk_ts || $chk_ts->num_rows === 0) {
        $conn->query("ALTER TABLE user_packages ADD COLUMN total_sessions INT NOT NULL DEFAULT 0 AFTER package_id");
    }
    $chk_st = $conn->query("SHOW COLUMNS FROM user_packages LIKE 'staff_id'");
    if (!$chk_st || $chk_st->num_rows === 0) {
        $conn->query("ALTER TABLE user_packages ADD COLUMN staff_id INT NULL DEFAULT NULL AFTER package_id, ADD INDEX idx_up_staff (staff_id)");
    }

    $chk_cust = $conn->query("SELECT id FROM packages WHERE name = 'custom_package' LIMIT 1");
    if ($chk_cust && $chk_cust->num_rows === 0) {
        $conn->query("INSERT INTO packages (name, display_name, price, duration_info, is_active, sort_order) VALUES ('custom_package', 'Customizable Package', 0, 'Custom sessions', 1, 999)");
    }
} catch (\Throwable $e) {
    error_log("DB Migration error: " . $e->getMessage());
}


require_once 'includes/patient_package_helpers.php';

// Fetch packages to generate the dropdown later
$packages = [];
try {
    $pkgRes = $conn->query("SELECT id, name, display_name, price, duration_info FROM packages WHERE is_active = 1 ORDER BY sort_order ASC, display_name ASC");
    if ($pkgRes) {
        while ($p = $pkgRes->fetch_assoc()) {
            $p['total_sessions_calc'] = patient_package_extract_sessions($p['duration_info']);
            $packages[] = $p;
        }
    }
} catch (\Throwable $e) {
    error_log("Package fetch error: " . $e->getMessage());
}

$conn->query("UPDATE registrations SET coach_access_active = 0 WHERE COALESCE(coach_onboarded, 0) = 0 AND TRIM(COALESCE(coach_email, '')) <> '' AND LOWER(TRIM(COALESCE(category, ''))) IN ('athlete', 'special_athlete') AND (project_id IS NULL OR project_id = 0)");
$has_password_display = $col_disp && $col_disp->num_rows > 0;
$has_users_active = $col_active && $col_active->num_rows > 0;
$sel_password = $has_password_display ? ', COALESCE(u_reg.password_display, u_em.password_display) AS password_display' : '';
$sel_user_active = $has_users_active ? ', COALESCE(u_reg.active, u_em.active, 1) AS user_active' : ', 1 AS user_active';
$sel_user_id = ', COALESCE(u_reg.id, u_em.id) AS user_id, COALESCE(u_reg.username, u_em.username) AS auth_username, COALESCE(u_reg.full_name, u_em.full_name) AS auth_full_name';
$join_users_athlete_visitor = "
    LEFT JOIN users u_reg ON u_reg.registration_id = r.id AND u_reg.role IN ('Athlete', 'Visitor')
    LEFT JOIN users u_em ON u_reg.id IS NULL
        AND LOWER(TRIM(u_em.username)) = LOWER(TRIM(r.email))
        AND u_em.role = IF(LOWER(TRIM(COALESCE(r.category, ''))) = 'visitor', 'Visitor', 'Athlete')
";

$onboard_msg = '';
$resend_msg = '';
$deactivate_msg = '';

// Handle deactivate access action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['deactivate']) && isset($_POST['registration_id'])) {
    $rid = (int)$_POST['registration_id'];
    $onboard_type = trim((string)($_POST['onboard_type'] ?? 'identity'));
    if ($rid > 0) {
        if ($onboard_type === 'coach') {
            $coach_email = strtolower(trim((string)($_POST['coach_email'] ?? '')));
            if ($coach_email !== '') {
                $upd = $conn->prepare("UPDATE registrations SET coach_access_active = 0 WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ?");
                if ($upd) {
                    $upd->bind_param("s", $coach_email);
                    $upd->execute();
                    $deactivate_msg = ($upd->affected_rows >= 0) ? 'success' : 'error';
                    $upd->close();
                } else {
                    $deactivate_msg = 'error';
                }
                if ($deactivate_msg === 'success' && $has_users_active) {
                    $u = $conn->prepare("UPDATE users SET active = 0 WHERE LOWER(TRIM(username)) = ? AND role = 'Coach'");
                    if ($u) {
                        $u->bind_param("s", $coach_email);
                        $u->execute();
                        $u->close();
                    }
                }
            } else {
                $deactivate_msg = 'error';
            }
        } else {
            $upd = $conn->prepare("UPDATE users SET active = 0 WHERE registration_id = ? AND role IN ('Athlete', 'Visitor')");
            if ($upd) {
                $upd->bind_param("i", $rid);
                $upd->execute();
                $deactivate_msg = ($upd->affected_rows > 0) ? 'success' : 'error';
                $upd->close();
            } else {
                $deactivate_msg = 'error';
            }
        }
    }
    if ($deactivate_msg === '') $deactivate_msg = 'error';
    ob_end_clean();
    header('Location: it_athlete_visitors.php?deactivate=' . $deactivate_msg);
    exit;
}

// Handle Resend welcome email (for already onboarded users)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend']) && isset($_POST['registration_id'])) {
    $rid = (int) $_POST['registration_id'];
    if ($rid > 0) {
        $reg = $conn->prepare("SELECT id, full_name, email, LOWER(TRIM(COALESCE(category,''))) AS cat FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') AND (project_id IS NULL OR project_id = 0)");
        if ($reg) {
            $reg->bind_param("i", $rid);
            $reg->execute();
            $reg->bind_result($reg_id, $reg_full_name, $reg_email, $reg_cat);
            if ($reg->fetch()) {
                $reg->close();
                $email_trim = trim($reg_email ?? '');
                $pwd = 'qwerty123';
                if ($has_password_display) {
                    $user = $conn->prepare("SELECT password_display FROM users WHERE registration_id = ? AND role IN ('Athlete', 'Visitor') LIMIT 1");
                    if ($user) {
                        $user->bind_param("i", $rid);
                        $user->execute();
                        $user->bind_result($pwd_disp);
                        if ($user->fetch() && isset($pwd_disp) && $pwd_disp !== null && $pwd_disp !== '') {
                            $pwd = $pwd_disp;
                        }
                        $user->close();
                    }
                }
                if ($email_trim !== '' && filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
                    if (function_exists('build_athlete_welcome_email_body') && function_exists('send_ilitmysport_mail')) {
                        $welcome_subject = 'Welcome to Sports Science Engine! Your Account is Ready ⚡';
                        $welcome_body = build_athlete_welcome_email_body($reg_full_name, $email_trim, $pwd, 'https://ilitmysport.com/login.html');
                        if (send_ilitmysport_mail($email_trim, $welcome_subject, $welcome_body, 'info')) {
                            $resend_msg = 'success';
                        } else {
                            $resend_msg = 'error';
                        }
                    } else {
                        $resend_msg = 'error';
                    }
                } else {
                    $resend_msg = 'error';
                }
            } else {
                $reg->close();
            }
        }
    }
    if ($resend_msg === '') $resend_msg = 'error';
    ob_end_clean();
    header('Location: it_athlete_visitors.php?resend=' . $resend_msg);
    exit;
}

// Handle Onboard action (create user + send Welcome email from info@)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['onboard']) && isset($_POST['registration_id'])) {
    $rid = (int) $_POST['registration_id'];
    $onboard_type = trim((string)($_POST['onboard_type'] ?? 'identity'));
    if ($rid > 0) {
        if ($onboard_type === 'coach') {
            $reg = $conn->prepare("SELECT id, COALESCE(coach_name,''), COALESCE(coach_email,''), COALESCE(college,''), COALESCE(category,'') AS category FROM registrations WHERE id = ? AND (project_id IS NULL OR project_id = 0) LIMIT 1");
            if ($reg) {
                $reg->bind_param("i", $rid);
                $reg->execute();
                $reg->bind_result($reg_id, $coach_name, $coach_email, $college, $category);
                if ($reg->fetch()) {
                    $reg->close();
                    $coach_email = trim((string)$coach_email);
                    $email_norm = strtolower($coach_email);
                    if ($coach_email !== '' && filter_var($coach_email, FILTER_VALIDATE_EMAIL)) {
                        $portal_pwd = bin2hex(random_bytes(6));
                        $pwd_hash = password_hash($portal_pwd, PASSWORD_DEFAULT);
                        require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
                        $role_label = 'Coach / College / Company';
                        $display_name = trim((string)($coach_name ?? '')) !== '' ? (string)$coach_name : ($college ?: 'Coach');
                        $subject = '🔐 Your Coach Portal Credentials - Sports Science Engine';
                        $body = build_portal_credentials_body($display_name, $role_label, 'https://ilitmysport.com/login.html', 'Your coach/college dashboard gives you access to athlete onboarding and communications.', $portal_pwd);
                        $user_ok = false;
                        $existing = $conn->prepare("SELECT id FROM users WHERE LOWER(TRIM(username)) = ? AND role = 'Coach' LIMIT 1");
                        if ($existing) {
                            $existing->bind_param("s", $email_norm);
                            $existing->execute();
                            $ex_res = $existing->get_result();
                            $ex_row = $ex_res ? $ex_res->fetch_assoc() : null;
                            $existing->close();
                            $uid_existing = $ex_row ? (int) $ex_row['id'] : 0;
                            if ($uid_existing > 0) {
                                if ($has_password_display && $has_users_active) {
                                    $upu = $conn->prepare("UPDATE users SET password_hash = ?, password_display = ?, active = 1 WHERE id = ?");
                                    if ($upu) {
                                        $upu->bind_param("ssi", $pwd_hash, $portal_pwd, $uid_existing);
                                        $user_ok = $upu->execute();
                                        $upu->close();
                                    }
                                } elseif ($has_password_display) {
                                    $upu = $conn->prepare("UPDATE users SET password_hash = ?, password_display = ? WHERE id = ?");
                                    if ($upu) {
                                        $upu->bind_param("ssi", $pwd_hash, $portal_pwd, $uid_existing);
                                        $user_ok = $upu->execute();
                                        $upu->close();
                                    }
                                } elseif ($has_users_active) {
                                    $upu = $conn->prepare("UPDATE users SET password_hash = ?, active = 1 WHERE id = ?");
                                    if ($upu) {
                                        $upu->bind_param("si", $pwd_hash, $uid_existing);
                                        $user_ok = $upu->execute();
                                        $upu->close();
                                    }
                                } else {
                                    $upu = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                                    if ($upu) {
                                        $upu->bind_param("si", $pwd_hash, $uid_existing);
                                        $user_ok = $upu->execute();
                                        $upu->close();
                                    }
                                }
                            } else {
                                if ($has_password_display && $has_users_active) {
                                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, password_display, active) VALUES (?, ?, 'Coach', ?, 1)");
                                    if ($ins) {
                                        $ins->bind_param("sss", $email_norm, $pwd_hash, $portal_pwd);
                                        $user_ok = $ins->execute();
                                        $ins->close();
                                    }
                                } elseif ($has_password_display) {
                                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, password_display) VALUES (?, ?, 'Coach', ?)");
                                    if ($ins) {
                                        $ins->bind_param("sss", $email_norm, $pwd_hash, $portal_pwd);
                                        $user_ok = $ins->execute();
                                        $ins->close();
                                    }
                                } elseif ($has_users_active) {
                                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, active) VALUES (?, ?, 'Coach', 1)");
                                    if ($ins) {
                                        $ins->bind_param("ss", $email_norm, $pwd_hash);
                                        $user_ok = $ins->execute();
                                        $ins->close();
                                    }
                                } else {
                                    $ins = $conn->prepare("INSERT INTO users (username, password_hash, role) VALUES (?, ?, 'Coach')");
                                    if ($ins) {
                                        $ins->bind_param("ss", $email_norm, $pwd_hash);
                                        $user_ok = $ins->execute();
                                        $ins->close();
                                    }
                                }
                                if (!$user_ok && $conn->errno === 1062) {
                                    $retry = $conn->prepare("SELECT id FROM users WHERE LOWER(TRIM(username)) = ? AND role = 'Coach' LIMIT 1");
                                    if ($retry) {
                                        $retry->bind_param("s", $email_norm);
                                        $retry->execute();
                                        $rr = $retry->get_result();
                                        $rw = $rr ? $rr->fetch_assoc() : null;
                                        $retry->close();
                                        $uid_existing = $rw ? (int) $rw['id'] : 0;
                                        if ($uid_existing > 0) {
                                            $user_ok = false;
                                            if ($has_password_display && $has_users_active) {
                                                $upu = $conn->prepare("UPDATE users SET password_hash = ?, password_display = ?, active = 1 WHERE id = ?");
                                                if ($upu) {
                                                    $upu->bind_param("ssi", $pwd_hash, $portal_pwd, $uid_existing);
                                                    $user_ok = $upu->execute();
                                                    $upu->close();
                                                }
                                            } elseif ($has_password_display) {
                                                $upu = $conn->prepare("UPDATE users SET password_hash = ?, password_display = ? WHERE id = ?");
                                                if ($upu) {
                                                    $upu->bind_param("ssi", $pwd_hash, $portal_pwd, $uid_existing);
                                                    $user_ok = $upu->execute();
                                                    $upu->close();
                                                }
                                            } elseif ($has_users_active) {
                                                $upu = $conn->prepare("UPDATE users SET password_hash = ?, active = 1 WHERE id = ?");
                                                if ($upu) {
                                                    $upu->bind_param("si", $pwd_hash, $uid_existing);
                                                    $user_ok = $upu->execute();
                                                    $upu->close();
                                                }
                                            } else {
                                                $upu = $conn->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                                                if ($upu) {
                                                    $upu->bind_param("si", $pwd_hash, $uid_existing);
                                                    $user_ok = $upu->execute();
                                                    $upu->close();
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                        if ($user_ok && function_exists('send_portal_credentials_mail')) {
                            $ok = send_portal_credentials_mail($coach_email, $subject, $body, $coach_email);
                            if ($ok) {
                                $upd = $conn->prepare("UPDATE registrations SET coach_access_active = 1, coach_onboarded = 1 WHERE LOWER(TRIM(COALESCE(coach_email,''))) = ? AND (project_id IS NULL OR project_id = 0)");
                                if ($upd) {
                                    $upd->bind_param("s", $email_norm);
                                    $upd->execute();
                                    $upd->close();
                                }
                                $onboard_msg = 'coach_success';
                            } else {
                                $onboard_msg = 'coach_error';
                            }
                        } else {
                            $onboard_msg = 'coach_error';
                        }
                    } else {
                        $onboard_msg = 'coach_error';
                    }
                }
            }
        } else {
            $reg = $conn->prepare("SELECT id, full_name, email, LOWER(TRIM(COALESCE(category,''))) AS cat FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) IN ('athlete', 'special_athlete', 'visitor') AND (project_id IS NULL OR project_id = 0)");
            if ($reg) {
                $reg->bind_param("i", $rid);
                $reg->execute();
                $reg->bind_result($reg_id, $reg_full_name, $reg_email, $reg_cat);
                if ($reg->fetch()) {
                    $reg->close();
                    $email_trim = trim($reg_email ?? '');
                    $user_role = ($reg_cat ?? '') === 'visitor' ? 'Visitor' : 'Athlete';
                    $already = false;

                    // Check if a user already exists for this email+role; if so, link registration_id instead of inserting duplicate
                    if ($email_trim !== '' && filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                        $existing = $conn->prepare("SELECT id, registration_id FROM users WHERE LOWER(TRIM(username)) = LOWER(TRIM(?)) AND role = ? LIMIT 1");
                        if ($existing) {
                            $existing->bind_param("ss", $email_trim, $user_role);
                            $existing->execute();
                            $existing->bind_result($uid, $cur_reg);
                            if ($existing->fetch()) {
                                $already = true;
                                $existing->close();
                                // If user exists but lacks registration_id link, update it
                                if ($cur_reg === null || (int) $cur_reg === 0 || (int) $cur_reg !== $rid) {
                                    $up = $conn->prepare("UPDATE users SET registration_id = ? WHERE id = ?");
                                    if ($up) {
                                        $up->bind_param("ii", $rid, $uid);
                                        $up->execute();
                                        $up->close();
                                    }
                                }
                                $onboard_msg = 'already';
                            } else {
                                $existing->close();
                            }
                        }
                    }

                    if (!$already && $email_trim !== '') {
                        $pwd = 'qwerty123';
                        $hash = password_hash($pwd, PASSWORD_DEFAULT);
                        $ins = $conn->prepare("INSERT INTO users (username, password_hash, role, registration_id, password_display) VALUES (?, ?, ?, ?, ?)");
                        if ($ins) {
                            $ins->bind_param("sssis", $email_trim, $hash, $user_role, $rid, $pwd);
                            if ($ins->execute()) {
                                $onboard_msg = 'success';
                                if (filter_var($email_trim, FILTER_VALIDATE_EMAIL)) {
                                    require_once __DIR__ . '/includes/send_ilitmysport_mail.php';
                                    if (function_exists('build_athlete_welcome_email_body') && function_exists('send_ilitmysport_mail')) {
                                        $welcome_subject = 'Welcome to Sports Science Engine! Your Account is Ready ⚡';
                                        $welcome_body = build_athlete_welcome_email_body($reg_full_name, $email_trim, $pwd, 'https://ilitmysport.com/login.html');
                                        send_ilitmysport_mail($email_trim, $welcome_subject, $welcome_body, 'info');
                                    }
                                }
                            } elseif ($conn->errno === 1062) {
                                $dup = $conn->prepare("SELECT id, registration_id FROM users WHERE LOWER(TRIM(username)) = LOWER(TRIM(?)) AND role = ? LIMIT 1");
                                if ($dup) {
                                    $dup->bind_param("ss", $email_trim, $user_role);
                                    $dup->execute();
                                    $dup->bind_result($uid2, $cur2);
                                    if ($dup->fetch()) {
                                        $dup->close();
                                        $up2 = $conn->prepare("UPDATE users SET registration_id = ? WHERE id = ?");
                                        if ($up2) {
                                            $up2->bind_param("ii", $rid, $uid2);
                                            $up2->execute();
                                            $up2->close();
                                        }
                                        $onboard_msg = 'already';
                                    } else {
                                        $dup->close();
                                        $onboard_msg = 'error';
                                    }
                                } else {
                                    $onboard_msg = 'error';
                                }
                            } else {
                                $onboard_msg = 'error';
                            }
                            $ins->close();
                        }
                    }
                }
                // else: no matching registration; ignore
            }
        }
    }
    ob_end_clean();
    header('Location: it_athlete_visitors.php?onboard=' . ($onboard_msg ?: 'error'));
    exit;
}

// Handle Manual Company Addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_manual_company'])) {
    $cname = trim($_POST['company_name'] ?? '');
    $cemail = trim($_POST['company_email'] ?? '');
    if ($cname !== '' && $cemail !== '') {
        $stmt = $conn->prepare("INSERT INTO registrations (full_name, email, category, college, coach_name, coach_email, reg_date) VALUES (?, ?, 'company', ?, ?, ?, NOW())");
        $stmt->bind_param("sssss", $cname, $cemail, $cname, $cname, $cemail);
        if ($stmt->execute()) {
            ob_end_clean();
            header('Location: it_athlete_visitors.php?manual_add=success');
            exit;
        }
    }
}

$get_onboard = $_GET['onboard'] ?? '';
$get_resend = $_GET['resend'] ?? '';
$get_deactivate = $_GET['deactivate'] ?? '';

// Prepare 3 lists for tabs.
// 1) Athletes (athlete + special_athlete)
$query_athlete = "
    SELECT r.id, r.full_name, r.email, r.category, r.reg_date, r.photo_path, r.counselling_notes_summary
           $sel_user_id $sel_password $sel_user_active
    FROM registrations r
    $join_users_athlete_visitor
    WHERE LOWER(TRIM(COALESCE(r.category,''))) IN ('athlete', 'special_athlete')
      AND (r.project_id IS NULL OR r.project_id = 0)
    ORDER BY r.reg_date DESC
";
$list_athlete = $conn->query($query_athlete);

// 2) Visitors
$query_visitor = "
    SELECT r.id, r.full_name, r.email, r.category, r.reg_date, r.photo_path, r.counselling_notes_summary
           $sel_user_id $sel_password $sel_user_active
    FROM registrations r
    $join_users_athlete_visitor
    WHERE LOWER(TRIM(COALESCE(r.category,''))) IN ('visitor')
      AND (r.project_id IS NULL OR r.project_id = 0)
    ORDER BY r.reg_date DESC
";
$list_visitor = $conn->query($query_visitor);

// 3) College and Company identities
$has_internship_colleges_table = false;
$chk_ic = $conn->query("SHOW TABLES LIKE 'internship_colleges'");
if ($chk_ic && $chk_ic->num_rows > 0) {
    $has_internship_colleges_table = true;
}

// College tab: always source from registrations.college values.
$query_college = "
    SELECT
        MAX(r.id) AS id,
        '' AS coach_name,
        MAX(COALESCE(r.coach_email,'')) AS coach_email,
        TRIM(COALESCE(r.college,'')) AS college,
        MIN(COALESCE(r.coach_access_active, 0)) AS coach_access_active,
        MAX(COALESCE(r.coach_onboarded, 0)) AS coach_onboarded,
        MAX(r.reg_date) AS reg_date,
        NULL AS photo_path,
        MAX(u.password_display) AS password_display
    FROM registrations r
    LEFT JOIN users u ON LOWER(TRIM(u.username)) = LOWER(TRIM(r.coach_email)) AND u.role = 'Coach'
    WHERE COALESCE(TRIM(r.college),'') <> ''
      AND (r.project_id IS NULL OR r.project_id = 0)
    GROUP BY LOWER(TRIM(COALESCE(r.college,''))), TRIM(COALESCE(r.college,''))
    ORDER BY reg_date DESC
";

// Company tab remains a separate identity list.
$identity_company_base = "
    SELECT MAX(r.id) AS id,
           MAX(COALESCE(r.coach_name,'')) AS coach_name,
           MAX(COALESCE(r.coach_email,'')) AS coach_email,
           MAX(COALESCE(r.college,'')) AS college,
           MIN(COALESCE(r.coach_access_active, 0)) AS coach_access_active,
           MAX(COALESCE(r.coach_onboarded, 0)) AS coach_onboarded,
           MAX(r.reg_date) AS reg_date,
           NULL AS photo_path,
           MAX(u.password_display) AS password_display
    FROM registrations r
    LEFT JOIN users u ON LOWER(TRIM(u.username)) = LOWER(TRIM(r.coach_email)) AND u.role = 'Coach'
    WHERE COALESCE(TRIM(r.coach_email),'') <> ''
      AND LOWER(TRIM(COALESCE(r.coach_email,''))) LIKE '%@%'
      AND COALESCE(TRIM(r.college),'') <> ''
      AND (r.project_id IS NULL OR r.project_id = 0)
";
if ($has_internship_colleges_table) {
    $query_company = $identity_company_base . "
      AND NOT EXISTS (
          SELECT 1
          FROM internship_colleges ic
          WHERE LOWER(TRIM(COALESCE(ic.college_name,''))) = LOWER(TRIM(COALESCE(r.college,'')))
      )
    GROUP BY r.coach_email, r.college
    ORDER BY reg_date DESC
    ";
} else {
    $query_company = $identity_company_base . "
      AND LOWER(TRIM(COALESCE(r.college,''))) NOT REGEXP '(college|university|institute|school)'
    GROUP BY r.coach_email, r.college
    ORDER BY reg_date DESC
    ";
}

$list_college = $conn->query($query_college);
$list_company = $conn->query($query_company);

// 4) Coach identities (have coach_email but no college value)
$query_coach = "
    SELECT MAX(r.id) AS id,
           MAX(COALESCE(r.coach_name,'')) AS coach_name,
           MAX(COALESCE(r.coach_email,'')) AS coach_email,
           '' AS college,
           MIN(COALESCE(r.coach_access_active, 0)) AS coach_access_active,
           MAX(COALESCE(r.coach_onboarded, 0)) AS coach_onboarded,
           MAX(r.reg_date) AS reg_date,
           NULL AS photo_path,
           MAX(r.coach_form_data) AS coach_form_data,
           MAX(u.password_display) AS password_display
    FROM registrations r
    LEFT JOIN users u ON LOWER(TRIM(u.username)) = LOWER(TRIM(r.coach_email)) AND u.role = 'Coach'
    WHERE COALESCE(TRIM(r.coach_email),'') <> ''
      AND LOWER(TRIM(COALESCE(r.coach_email,''))) LIKE '%@%'
      AND COALESCE(TRIM(r.college),'') = ''
      AND (r.project_id IS NULL OR r.project_id = 0)
    GROUP BY r.coach_email
    ORDER BY reg_date DESC
";
$list_coach = $conn->query($query_coach);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title>Onboard Hub - IT Control | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
        @keyframes slide-up { from { transform: translateY(20px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
        .animate-in { animation: slide-up 0.4s ease-out forwards; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php $it_nav_active = 'athlete_visitors'; include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Onboard Hub';
        $it_header_subtitle = 'Lifecycle distribution, credentials and registry access.';
        $it_header_extra = '<div class="relative"><input type="text" id="saSearch" placeholder="Filter identities..." class="w-full md:w-64 bg-white/80 border border-slate-200 rounded-xl py-2.5 px-5 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm"></div>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <?php if ($get_onboard === 'success'): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 rounded-2xl text-sm font-bold animate-in">Athlete onboarded successfully and credentials dispatched.</div>
            <?php elseif ($get_onboard === 'already'): ?>
                <div class="mb-6 p-4 bg-blue-500/10 border border-blue-500/20 text-blue-600 rounded-2xl text-sm font-bold animate-in">Existing identity linked to registration entry.</div>
            <?php elseif ($get_onboard === 'coach_success'): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 rounded-2xl text-sm font-bold animate-in">Coach/College credentials dispatched successfully.</div>
            <?php elseif ($get_onboard === 'error'): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">Failed to provision system access. Verify email syntax.</div>
            <?php elseif ($get_onboard === 'coach_error'): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">Failed to dispatch Coach/College credentials. Verify email syntax.</div>
            <?php endif; ?>

            <?php if (isset($_GET['manual_add']) && $_GET['manual_add'] === 'success'): ?>
                <div class="mb-6 p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 rounded-2xl text-sm font-bold animate-in">Company added to registry successfully. You can now provision access.</div>
            <?php endif; ?>

            <?php if ($get_resend === 'success'): ?>
                <div class="mb-6 p-4 bg-blue-500/10 border border-blue-500/20 text-blue-600 rounded-2xl text-sm font-bold animate-in">Welcome dispatch triggered successfully.</div>
            <?php elseif ($get_resend === 'error'): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">Failed to dispatch credentials.</div>
            <?php endif; ?>
            <?php if ($get_deactivate === 'success'): ?>
                <div class="mb-6 p-4 bg-amber-500/10 border border-amber-500/20 text-amber-700 rounded-2xl text-sm font-bold animate-in">User access has been deactivated successfully.</div>
            <?php elseif ($get_deactivate === 'error'): ?>
                <div class="mb-6 p-4 bg-red-500/10 border border-red-500/20 text-red-600 rounded-2xl text-sm font-bold animate-in">Failed to deactivate user access.</div>
            <?php endif; ?>

            <div class="mb-6 flex gap-2 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in p-2">
                <button type="button" class="onboard-tab-btn px-4 py-2 rounded-2xl text-xs font-black tracking-widest transition-all bg-blue-600 text-white onboard-tab-active" data-tab="athlete">Athlete</button>
                <button type="button" class="onboard-tab-btn px-4 py-2 rounded-2xl text-xs font-black tracking-widest transition-all bg-white text-slate-600 hover:bg-blue-50 onboard-tab" data-tab="visitor">Visitor</button>
                <button type="button" class="onboard-tab-btn px-4 py-2 rounded-2xl text-xs font-black tracking-widest transition-all bg-white text-slate-600 hover:bg-blue-50 onboard-tab" data-tab="college">College</button>
                <button type="button" class="onboard-tab-btn px-4 py-2 rounded-2xl text-xs font-black tracking-widest transition-all bg-white text-slate-600 hover:bg-blue-50 onboard-tab" data-tab="company">Company</button>
                <button type="button" class="onboard-tab-btn px-4 py-2 rounded-2xl text-xs font-black tracking-widest transition-all bg-white text-slate-600 hover:bg-blue-50 onboard-tab" data-tab="coach">Coach</button>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                <div class="overflow-x-auto">
                    <div id="tab-athlete" class="tab-panel">
                        <div class="p-4 border-b border-slate-100 bg-slate-50/40">
                            <div class="relative max-w-md">
                                <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                                <input type="text" class="tab-search-input w-full bg-white border border-slate-200 rounded-xl py-2.5 pl-9 pr-3 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm" data-tab-search="athlete" placeholder="Search athletes by name or email...">
                            </div>
                        </div>
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Registry Identity</th>
                                    <th class="p-5">Classification</th>
                                    <th class="p-5 text-center">Dispatch Status</th>
                                    <th class="p-5 text-right">Access Control</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($list_athlete && $list_athlete->num_rows > 0): ?>
                                    <?php while ($row = $list_athlete->fetch_assoc()): ?>
                                        <?php
                                            $cat = strtolower(trim($row['category'] ?? ''));
                                            $onflow = (int)($row['user_id'] ?? 0) > 0;
                                            $is_access_active = (int)($row['user_active'] ?? 1) === 1;
                                            // Robust Display Name Fallback
                                            $disp_name = trim((string)($row['full_name'] ?? ''));
                                            if ($disp_name === '' && !empty($row['auth_full_name'])) $disp_name = trim((string)$row['auth_full_name']);
                                            if ($disp_name === '' && !empty($row['auth_username'])) $disp_name = trim((string)$row['auth_username']);
                                            if ($disp_name === '') $disp_name = '[Unnamed Athlete #' . $row['id'] . ']';

                                            // Robust Email Fallback
                                            $disp_email = trim((string)($row['email'] ?? ''));
                                            if ($disp_email === '' && !empty($row['auth_username'])) $disp_email = trim((string)$row['auth_username']);
                                            if ($disp_email === '') $disp_email = '[No Email]';

                                            $searchText = strtolower($disp_name . ' ' . $disp_email);
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors list-row" data-tab="athlete" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                            <td class="p-5">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs font-black shrink-0 overflow-hidden">
                                                        <?php if (!empty($row['photo_path'])): ?>
                                                            <img src="<?php echo htmlspecialchars((string)($row['photo_path'] ?? '')); ?>" alt="" class="w-full h-full object-cover">
                                                        <?php else: ?>
                                                            <?php echo strtoupper(substr($disp_name, 0, 1) ?: 'A'); ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-black text-[#0a192f] line-clamp-1 cursor-pointer hover:text-blue-600 transition-colors name-credential-trigger" 
                                                               data-name="<?php echo htmlspecialchars($disp_name); ?>"
                                                               data-username="<?php echo htmlspecialchars($disp_email); ?>"
                                                               data-password="<?php echo htmlspecialchars((string)($row['password_display'] ?? 'Not Set')); ?>">
                                                             <?php echo htmlspecialchars($disp_name); ?>
                                                         </span>

                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($disp_email); ?></span>
                                                        <?php if (!empty($row['counselling_notes_summary'])): ?>
                                                            <?php $parsed_note = patient_package_parse_summary_note($row['counselling_notes_summary']); ?>
                                                            <div class="mt-2 flex flex-col gap-1.5 max-w-[200px]">
                                                                <?php if (!empty($parsed_note['breakdown'])): ?>
                                                                    <div class="flex flex-wrap gap-1">
                                                                        <?php foreach ($parsed_note['breakdown'] as $b): ?>
                                                                            <?php
                                                                                $b_lower = strtolower($b);
                                                                                $b_color = "bg-slate-50 text-slate-500 border-slate-100";
                                                                                if (stripos($b_lower, 'physio') !== false) $b_color = "bg-blue-50/50 text-blue-600 border-blue-100/50";
                                                                                elseif (stripos($b_lower, 's&c') !== false || stripos($b_lower, 'conditioning') !== false) $b_color = "bg-indigo-50/50 text-indigo-600 border-indigo-100/50";
                                                                                elseif (stripos($b_lower, 'psych') !== false) $b_color = "bg-purple-50/50 text-purple-600 border-purple-100/50";
                                                                            ?>
                                                                            <span class="inline-block px-1.5 py-0.5 rounded text-[8px] font-black uppercase tracking-tight border <?php echo $b_color; ?>"><?php echo htmlspecialchars($b); ?></span>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                                <?php if (!empty($parsed_note['remarks'])): ?>
                                                                    <div class="text-[9px] text-slate-400 leading-tight italic break-words border-l-2 border-slate-100 pl-2">
                                                                        <?php echo htmlspecialchars($parsed_note['remarks']); ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                    <?php echo strtoupper(str_replace('_', ' ', $cat)); ?>
                                                </span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <?php if ($onflow && $is_access_active): ?>
                                                    <div class="flex flex-col items-center">
                                                        <span class="px-3 py-1 bg-emerald-50 text-emerald-600 border border-emerald-100 rounded-lg text-[9px] font-black uppercase tracking-widest">Access Active</span>
                                                        <span class="text-[9px] text-slate-400 font-bold mt-1">Logged: <?php echo date('M j', strtotime((string)($row['reg_date'] ?? 'now'))); ?></span>
                                                    </div>
                                                <?php elseif ($onflow && !$is_access_active): ?>
                                                    <span class="px-3 py-1 bg-red-50 text-red-600 border border-red-100 rounded-lg text-[9px] font-black uppercase tracking-widest">Deactivated</span>
                                                <?php else: ?>
                                                    <span class="px-3 py-1 bg-slate-100 text-slate-400 border border-slate-200 rounded-lg text-[9px] font-black uppercase tracking-widest">Pending Onboard</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-5 text-right">
                                                <?php if (!$onflow): ?>
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button type="button" class="btn-assign-pkg px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all" data-reg-id="<?php echo $row['id']; ?>" data-name="<?php echo htmlspecialchars($disp_name); ?>">Assign Package</button>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="onboard" value="1">
                                                            <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                            <button type="submit" class="px-6 py-2.5 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg shadow-slate-200 active:scale-95">Onboard Access</button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button type="button" class="btn-assign-pkg px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all" data-reg-id="<?php echo $row['id']; ?>" data-name="<?php echo htmlspecialchars($disp_name); ?>">Assign Package</button>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="resend" value="1">
                                                            <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                            <button type="submit" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Onboard Access</button>
                                                        </form>
                                                        <?php if ($is_access_active): ?>
                                                            <form method="POST" class="inline" onsubmit="return confirm('Deactivate this user? They will not be able to login.');">
                                                                <input type="hidden" name="deactivate" value="1">
                                                                <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                                <button type="submit" class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Deactivate</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="p-20 text-center text-slate-400 font-bold text-sm">No athletes found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div id="tab-visitor" class="tab-panel hidden">
                        <div class="p-4 border-b border-slate-100 bg-slate-50/40">
                            <div class="relative max-w-md">
                                <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                                <input type="text" class="tab-search-input w-full bg-white border border-slate-200 rounded-xl py-2.5 pl-9 pr-3 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm" data-tab-search="visitor" placeholder="Search visitors by name or email...">
                            </div>
                        </div>
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Registry Identity</th>
                                    <th class="p-5">Classification</th>
                                    <th class="p-5 text-center">Dispatch Status</th>
                                    <th class="p-5 text-right">Access Control</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($list_visitor && $list_visitor->num_rows > 0): ?>
                                    <?php while ($row = $list_visitor->fetch_assoc()): ?>
                                        <?php
                                            $cat = strtolower(trim($row['category'] ?? ''));
                                            $onflow = (int)($row['user_id'] ?? 0) > 0;
                                            $is_access_active = (int)($row['user_active'] ?? 1) === 1;
                                            // Robust Display Name Fallback
                                            $disp_name = trim((string)($row['full_name'] ?? ''));
                                            if ($disp_name === '' && !empty($row['auth_full_name'])) $disp_name = trim((string)$row['auth_full_name']);
                                            if ($disp_name === '' && !empty($row['auth_username'])) $disp_name = trim((string)$row['auth_username']);
                                            if ($disp_name === '') $disp_name = '[Unnamed Athlete #' . $row['id'] . ']';

                                            // Robust Email Fallback
                                            $disp_email = trim((string)($row['email'] ?? ''));
                                            if ($disp_email === '' && !empty($row['auth_username'])) $disp_email = trim((string)$row['auth_username']);
                                            if ($disp_email === '') $disp_email = '[No Email]';

                                            $searchText = strtolower($disp_name . ' ' . $disp_email);
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors list-row" data-tab="visitor" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                            <td class="p-5">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs font-black shrink-0 overflow-hidden">
                                                        <?php if (!empty($row['photo_path'])): ?>
                                                            <img src="<?php echo htmlspecialchars((string)($row['photo_path'] ?? '')); ?>" alt="" class="w-full h-full object-cover">
                                                        <?php else: ?>
                                                            <?php echo strtoupper(substr($disp_name, 0, 1) ?: 'A'); ?>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-black text-[#0a192f] line-clamp-1 cursor-pointer hover:text-blue-600 transition-colors name-credential-trigger" 
                                                               data-name="<?php echo htmlspecialchars($disp_name); ?>"
                                                               data-username="<?php echo htmlspecialchars($disp_email); ?>"
                                                               data-password="<?php echo htmlspecialchars((string)($row['password_display'] ?? 'Not Set')); ?>">
                                                             <?php echo htmlspecialchars($disp_name); ?>
                                                         </span>

                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($disp_email); ?></span>
                                                        <?php if (!empty($row['counselling_notes_summary'])): ?>
                                                            <div class="mt-2 p-2 bg-slate-50 border border-slate-100 rounded-lg text-[9px] font-bold text-slate-500 leading-tight">
                                                                <?php echo htmlspecialchars((string)($row['counselling_notes_summary'] ?? '')); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                    <?php echo strtoupper(str_replace('_', ' ', $cat)); ?>
                                                </span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <?php if ($onflow && $is_access_active): ?>
                                                    <span class="px-3 py-1 bg-emerald-50 text-emerald-600 border border-emerald-100 rounded-lg text-[9px] font-black uppercase tracking-widest">Access Active</span>
                                                <?php elseif ($onflow && !$is_access_active): ?>
                                                    <span class="px-3 py-1 bg-red-50 text-red-600 border border-red-100 rounded-lg text-[9px] font-black uppercase tracking-widest">Deactivated</span>
                                                <?php else: ?>
                                                    <span class="px-3 py-1 bg-slate-100 text-slate-400 border border-slate-200 rounded-lg text-[9px] font-black uppercase tracking-widest">Pending Onboard</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-5 text-right">
                                                <?php if (!$onflow): ?>
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button type="button" class="btn-assign-pkg px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all" data-reg-id="<?php echo $row['id']; ?>" data-name="<?php echo htmlspecialchars($disp_name); ?>">Assign Package</button>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="onboard" value="1">
                                                            <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                            <button type="submit" class="px-6 py-2.5 bg-[#0a192f] hover:bg-slate-800 text-white rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-lg shadow-slate-200 active:scale-95">Onboard Access</button>
                                                        </form>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button type="button" class="btn-assign-pkg px-4 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all" data-reg-id="<?php echo $row['id']; ?>" data-name="<?php echo htmlspecialchars($disp_name); ?>">Assign Package</button>
                                                        <form method="POST" class="inline">
                                                            <input type="hidden" name="resend" value="1">
                                                            <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                            <button type="submit" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Onboard Access</button>
                                                        </form>
                                                        <?php if ($is_access_active): ?>
                                                            <form method="POST" class="inline" onsubmit="return confirm('Deactivate this user? They will not be able to login.');">
                                                                <input type="hidden" name="deactivate" value="1">
                                                                <input type="hidden" name="registration_id" value="<?php echo $row['id']; ?>">
                                                                <button type="submit" class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Deactivate</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="p-20 text-center text-slate-400 font-bold text-sm">No visitors found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div id="tab-college" class="tab-panel hidden">
                        <div class="p-4 border-b border-slate-100 bg-slate-50/40">
                            <div class="relative max-w-md">
                                <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                                <input type="text" class="tab-search-input w-full bg-white border border-slate-200 rounded-xl py-2.5 pl-9 pr-3 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm" data-tab-search="college" placeholder="Search colleges by name or email...">
                            </div>
                        </div>
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Registry Identity</th>
                                    <th class="p-5">Classification</th>
                                    <th class="p-5 text-center">Dispatch Status</th>
                                    <th class="p-5 text-right">Access Control</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($list_college && $list_college->num_rows > 0): ?>
                                    <?php while ($row = $list_college->fetch_assoc()): ?>
                                        <?php
                                            $coach_email = trim((string)($row['coach_email'] ?? ''));
                                            $coach_name = (string)($row['coach_name'] ?? '');
                                            $is_access_active = (int)($row['coach_access_active'] ?? 0) === 1;
                                            $is_onboarded = (int)($row['coach_onboarded'] ?? 0) === 1;
                                            $college = (string)($row['college'] ?? '');
                                            $disp_org_name = trim((string)($coach_name ?: $college));
                                            if ($disp_org_name === '') $disp_org_name = '[Unnamed Org #' . ($row['id'] ?? '0') . ']';
                                            $disp_org_email = trim($coach_email);
                                            if ($disp_org_email === '') $disp_org_email = '[No Email]';
                                            $searchText = strtolower($disp_org_name . ' ' . $disp_org_email);
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors list-row" data-tab="college" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                            <td class="p-5">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs font-black shrink-0 overflow-hidden">
                                                        <?php
                                                            $first = strtoupper(substr(($coach_name ?: $college), 0, 1));
                                                            echo $first !== '' ? $first : 'C';
                                                        ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-black text-[#0a192f] line-clamp-1 cursor-pointer hover:text-blue-600 transition-colors name-credential-trigger" 
                                                               data-name="<?php echo htmlspecialchars($disp_org_name); ?>"
                                                               data-username="<?php echo htmlspecialchars($disp_org_email); ?>"
                                                               data-password="<?php echo htmlspecialchars((string)($row['password_display'] ?? 'Not Set')); ?>">
                                                             <?php echo htmlspecialchars($disp_org_name); ?>
                                                         </span>

                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($disp_org_email); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                    COLLEGE
                                                </span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <span class="px-3 py-1 <?php echo !$is_onboarded ? 'bg-slate-100 text-slate-400 border-slate-200' : ($is_access_active ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-red-50 text-red-600 border-red-100'); ?> border rounded-lg text-[9px] font-black uppercase tracking-widest"><?php echo !$is_onboarded ? 'Pending Onboard' : ($is_access_active ? 'Access Active' : 'Deactivated'); ?></span>
                                            </td>
                                            <td class="p-5 text-right">
                                                <div class="flex items-center justify-end gap-2">
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="onboard" value="1">
                                                        <input type="hidden" name="onboard_type" value="coach">
                                                        <input type="hidden" name="registration_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                                        <button type="submit" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Onboard Access</button>
                                                    </form>
                                                    <?php if ($is_onboarded && $is_access_active): ?>
                                                        <form method="POST" class="inline" onsubmit="return confirm('Deactivate this user? They will not be able to login.');">
                                                            <input type="hidden" name="deactivate" value="1">
                                                            <input type="hidden" name="onboard_type" value="coach">
                                                            <input type="hidden" name="registration_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                                            <input type="hidden" name="coach_email" value="<?php echo htmlspecialchars($coach_email); ?>">
                                                            <button type="submit" class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Deactivate</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="p-20 text-center text-slate-400 font-bold text-sm">No college identities found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div id="tab-company" class="tab-panel hidden">
                        <div class="p-4 border-b border-slate-100 bg-slate-50/40 flex items-center justify-between gap-4">
                            <div class="relative flex-1 max-w-md">
                                <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                                <input type="text" class="tab-search-input w-full bg-white border border-slate-200 rounded-xl py-2.5 pl-9 pr-3 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm" data-tab-search="company" placeholder="Search companies by name or email...">
                            </div>
                            <button type="button" onclick="openAddCompanyModal()" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-black uppercase tracking-widest transition-all shadow-lg shadow-blue-200 active:scale-95 flex items-center gap-2">
                                <span class="text-base">+</span>
                                <span>Add Company</span>
                            </button>
                        </div>
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Registry Identity</th>
                                    <th class="p-5">Classification</th>
                                    <th class="p-5 text-center">Dispatch Status</th>
                                    <th class="p-5 text-right">Access Control</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($list_company && $list_company->num_rows > 0): ?>
                                    <?php while ($row = $list_company->fetch_assoc()): ?>
                                        <?php
                                            $coach_email = trim((string)($row['coach_email'] ?? ''));
                                            $coach_name = (string)($row['coach_name'] ?? '');
                                            $is_access_active = (int)($row['coach_access_active'] ?? 0) === 1;
                                            $is_onboarded = (int)($row['coach_onboarded'] ?? 0) === 1;
                                            $college = (string)($row['college'] ?? '');
                                            $disp_org_name = trim((string)($coach_name ?: $college));
                                            if ($disp_org_name === '') $disp_org_name = '[Unnamed Org #' . ($row['id'] ?? '0') . ']';
                                            $disp_org_email = trim($coach_email);
                                            if ($disp_org_email === '') $disp_org_email = '[No Email]';
                                            $searchText = strtolower($disp_org_name . ' ' . $disp_org_email);
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors list-row" data-tab="company" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                            <td class="p-5">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs font-black shrink-0 overflow-hidden">
                                                        <?php
                                                            $first = strtoupper(substr(($coach_name ?: $college), 0, 1));
                                                            echo $first !== '' ? $first : 'C';
                                                        ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-black text-[#0a192f] line-clamp-1 cursor-pointer hover:text-blue-600 transition-colors name-credential-trigger" 
                                                               data-name="<?php echo htmlspecialchars(($coach_name ?: $college) ?: 'Company'); ?>"
                                                               data-username="<?php echo htmlspecialchars($coach_email); ?>"
                                                               data-password="<?php echo htmlspecialchars((string)($row['password_display'] ?? 'Not Set')); ?>">
                                                             <?php echo htmlspecialchars(($coach_name ?: $college) ?: 'Company'); ?>
                                                         </span>

                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($coach_email); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">
                                                    COMPANY
                                                </span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <span class="px-3 py-1 <?php echo !$is_onboarded ? 'bg-slate-100 text-slate-400 border-slate-200' : ($is_access_active ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-red-50 text-red-600 border-red-100'); ?> border rounded-lg text-[9px] font-black uppercase tracking-widest"><?php echo !$is_onboarded ? 'Pending Onboard' : ($is_access_active ? 'Access Active' : 'Deactivated'); ?></span>
                                            </td>
                                            <td class="p-5 text-right">
                                                <div class="flex items-center justify-end gap-2">
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="onboard" value="1">
                                                        <input type="hidden" name="onboard_type" value="coach">
                                                        <input type="hidden" name="registration_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                                        <button type="submit" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Onboard Access</button>
                                                    </form>
                                                    <?php if ($is_onboarded && $is_access_active): ?>
                                                        <form method="POST" class="inline" onsubmit="return confirm('Deactivate this user? They will not be able to login.');">
                                                            <input type="hidden" name="deactivate" value="1">
                                                            <input type="hidden" name="onboard_type" value="coach">
                                                            <input type="hidden" name="registration_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                                            <input type="hidden" name="coach_email" value="<?php echo htmlspecialchars($coach_email); ?>">
                                                            <button type="submit" class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Deactivate</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="p-20 text-center text-slate-400 font-bold text-sm">No company identities found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div id="tab-coach" class="tab-panel hidden">
                        <div class="p-4 border-b border-slate-100 bg-slate-50/40">
                            <div class="relative max-w-md">
                                <span class="absolute inset-y-0 left-3 flex items-center text-slate-400">🔍</span>
                                <input type="text" class="tab-search-input w-full bg-white border border-slate-200 rounded-xl py-2.5 pl-9 pr-3 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all shadow-sm" data-tab-search="coach" placeholder="Search coaches by name or email...">
                            </div>
                        </div>
                        <table class="w-full text-left">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Registry Identity</th>
                                    <th class="p-5">Classification</th>
                                    <th class="p-5 text-center">Dispatch Status</th>
                                    <th class="p-5 text-right">Access Control</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if ($list_coach && $list_coach->num_rows > 0): ?>
                                    <?php while ($row = $list_coach->fetch_assoc()): ?>
                                        <?php
                                            $coach_email = trim((string)($row['coach_email'] ?? ''));
                                            $coach_name = (string)($row['coach_name'] ?? '');
                                            $is_access_active = (int)($row['coach_access_active'] ?? 0) === 1;
                                            $is_onboarded = (int)($row['coach_onboarded'] ?? 0) === 1;
                                            $disp_coach_name = trim($coach_name !== '' ? $coach_name : '');
                                            if ($disp_coach_name === '') $disp_coach_name = '[Unnamed Coach #' . ($row['id'] ?? '0') . ']';
                                            $disp_coach_email = trim($coach_email);
                                            if ($disp_coach_email === '') $disp_coach_email = '[No Email]';
                                            $searchText = strtolower($disp_coach_name . ' ' . $disp_coach_email);
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors list-row" data-tab="coach" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                            <td class="p-5">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-xs font-black shrink-0 overflow-hidden">
                                                        <?php
                                                            $first = strtoupper(substr(($coach_name !== '' ? $coach_name : 'Coach'), 0, 1));
                                                            echo $first !== '' ? $first : 'C';
                                                        ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <span class="text-sm font-black text-[#0a192f] line-clamp-1 cursor-pointer hover:text-blue-600 transition-colors name-credential-trigger" 
                                                               data-name="<?php echo htmlspecialchars($disp_coach_name); ?>"
                                                               data-username="<?php echo htmlspecialchars($disp_coach_email); ?>"
                                                               data-password="<?php echo htmlspecialchars((string)($row['password_display'] ?? 'Not Set')); ?>">
                                                             <?php echo htmlspecialchars($disp_coach_name); ?>
                                                         </span>

                                                        <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($disp_coach_email); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5">
                                                <span class="px-3 py-1 bg-white border border-slate-100 rounded-lg text-[9px] font-black uppercase tracking-widest text-slate-500">COACH</span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <span class="px-3 py-1 <?php echo !$is_onboarded ? 'bg-slate-100 text-slate-400 border-slate-200' : ($is_access_active ? 'bg-emerald-50 text-emerald-600 border-emerald-100' : 'bg-red-50 text-red-600 border-red-100'); ?> border rounded-lg text-[9px] font-black uppercase tracking-widest"><?php echo !$is_onboarded ? 'Pending Onboard' : ($is_access_active ? 'Access Active' : 'Deactivated'); ?></span>
                                            </td>
                                            <td class="p-5 text-right">
                                                <div class="flex items-center justify-end gap-2">
                                                    <form method="POST" class="inline">
                                                        <input type="hidden" name="onboard" value="1">
                                                        <input type="hidden" name="onboard_type" value="coach">
                                                        <input type="hidden" name="registration_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                                        <button type="submit" class="px-4 py-2 bg-white hover:bg-blue-50 text-blue-600 border border-slate-200 hover:border-blue-100 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Onboard Access</button>
                                                    </form>
                                                    <?php if ($is_onboarded && $is_access_active): ?>
                                                        <form method="POST" class="inline" onsubmit="return confirm('Deactivate this user? They will not be able to login.');">
                                                            <input type="hidden" name="deactivate" value="1">
                                                            <input type="hidden" name="onboard_type" value="coach">
                                                            <input type="hidden" name="registration_id" value="<?php echo (int)($row['id'] ?? 0); ?>">
                                                            <input type="hidden" name="coach_email" value="<?php echo htmlspecialchars($coach_email); ?>">
                                                            <button type="submit" class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all">Deactivate</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="4" class="p-20 text-center text-slate-400 font-bold text-sm">No coach identities found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Package Assignment Slide-out -->
    <div id="pkg-assignment-overlay" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[100] hidden transition-opacity duration-300 opacity-0"></div>
    <div id="pkg-assignment-panel" class="fixed top-0 right-0 h-full w-full sm:w-[450px] bg-white shadow-2xl z-[101] transform translate-x-full transition-transform duration-300 flex flex-col border-l border-slate-200">
        <div class="p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50">
            <div>
                <h3 class="text-xl font-black text-[#0a192f]">Assign Package</h3>
                <p id="pkg-assign-name" class="text-sm font-semibold text-slate-500 mt-1"></p>
            </div>
            <button type="button" id="pkg-close-btn" class="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600 transition-colors">
                ✕
            </button>
        </div>
        <div class="p-6 flex-1 overflow-y-auto">
            <div id="pkg-alert" class="hidden mb-4 p-4 rounded-xl border text-sm font-bold"></div>
            
            <form id="pkg-assign-form" class="space-y-5">
                <input type="hidden" id="pkg-registration-id">
                
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Package Selection</label>
                    <select id="pkg-select" class="w-full bg-white border border-slate-300 rounded-xl cursor-pointer px-4 py-3 text-sm font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none transition-all">
                        <option value="" data-sessions="0">-- Select a Package --</option>
                        <?php foreach($packages as $pkg): 
                            $pname = !empty($pkg['display_name']) ? $pkg['display_name'] : $pkg['name'];
                            $psessions = (int)($pkg['total_sessions_calc'] ?? 1);
                        ?>
                            <option value="<?php echo $pkg['id']; ?>" data-sessions="<?php echo $psessions; ?>" data-is-custom="<?php echo ($pkg['name'] === 'custom_package' ? '1' : '0'); ?>">
                                <?php echo htmlspecialchars($pname) . ' — ₹' . number_format($pkg['price'], 0) . ' (' . htmlspecialchars($pkg['duration_info']) . ')'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Total Pack<br>Sessions</label>
                        <input type="number" id="pkg-total-sessions" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm font-black text-slate-500 outline-none" readonly value="0">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Completed<br>Sessions</label>
                        <input type="number" id="pkg-completed-sessions" min="0" value="0" class="w-full bg-white border border-slate-300 rounded-xl px-4 py-3 text-sm font-black text-slate-800 transition-all focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Remaining Sessions</label>
                    <input type="number" id="pkg-remaining-sessions" class="w-full bg-blue-50 border border-blue-200 rounded-xl px-4 py-3 text-2xl font-black text-blue-700 text-center outline-none" readonly value="0">
                </div>
            </form>
        </div>
        <div class="p-6 border-t border-slate-100 bg-white">
            <button type="button" id="pkg-apply-btn" class="w-full py-4 bg-[#0a192f] hover:bg-blue-800 text-white rounded-xl text-sm font-black uppercase tracking-widest shadow-lg shadow-blue-900/20 active:scale-[0.98] transition-all">
                Apply &amp; Sync
            </button>
        </div>
    </div>

    <script>
        (function(){
            var activeTab = 'athlete';
            var saSearch = document.getElementById('saSearch');
            var tabSearchInputs = document.querySelectorAll('.tab-search-input');
            var tabSearchState = {};
            tabSearchInputs.forEach(function(input){
                var tabKey = input.getAttribute('data-tab-search') || '';
                if (tabKey !== '') tabSearchState[tabKey] = '';
            });

            function applyPanelVisibility(){
                document.querySelectorAll('.tab-panel').forEach(function(p){
                    var id = p.getAttribute('id') || '';
                    var tab = id.replace('tab-','');
                    p.classList.toggle('hidden', tab !== activeTab);
                });
            }

            function filterRows(){
                var globalQ = saSearch ? saSearch.value.toLowerCase().trim() : '';
                var localQ = (tabSearchState[activeTab] || '').toLowerCase().trim();
                document.querySelectorAll('.list-row').forEach(function(row){
                    var tab = row.getAttribute('data-tab') || '';
                    if (tab !== activeTab) {
                        row.style.display = 'none';
                        return;
                    }
                    var txt = row.getAttribute('data-search') || '';
                    var localOk = (localQ === '' || txt.indexOf(localQ) !== -1);
                    var globalOk = (globalQ === '' || txt.indexOf(globalQ) !== -1);
                    row.style.display = (localOk && globalOk) ? '' : 'none';
                });
            }

            document.querySelectorAll('.onboard-tab-btn').forEach(function(btn){
                btn.addEventListener('click', function(){
                    activeTab = this.getAttribute('data-tab') || 'athlete';
                    document.querySelectorAll('.onboard-tab-btn').forEach(function(b){
                        var isActive = (b === btn);
                        b.classList.toggle('onboard-tab-active', isActive);
                        b.classList.toggle('bg-blue-600', isActive);
                        b.classList.toggle('text-white', isActive);
                        b.classList.toggle('bg-white', !isActive);
                        b.classList.toggle('text-slate-600', !isActive);
                        b.classList.toggle('hover:bg-blue-50', !isActive);
                    });
                    applyPanelVisibility();
                    filterRows();
                });
            });

            if (saSearch) {
                saSearch.addEventListener('input', function(){ filterRows(); });
            }
            tabSearchInputs.forEach(function(input){
                input.addEventListener('input', function(){
                    var tabKey = this.getAttribute('data-tab-search') || '';
                    if (tabKey !== '') tabSearchState[tabKey] = this.value || '';
                    filterRows();
                });
            });

            applyPanelVisibility();
            filterRows();

            // Package Assignment Extension
            const overlay = document.getElementById('pkg-assignment-overlay');
            const panel = document.getElementById('pkg-assignment-panel');
            const regIdInput = document.getElementById('pkg-registration-id');
            const nameEl = document.getElementById('pkg-assign-name');
            const selPkg = document.getElementById('pkg-select');
            const totInp = document.getElementById('pkg-total-sessions');
            const cmpInp = document.getElementById('pkg-completed-sessions');
            const remInp = document.getElementById('pkg-remaining-sessions');
            const alertBox = document.getElementById('pkg-alert');

            function openPanel(btn) {
                const regId = btn.getAttribute('data-reg-id');
                const nameText = btn.getAttribute('data-name');
                regIdInput.value = regId;
                nameEl.textContent = 'For: ' + nameText;
                
                fetch('ajax_assign_user_package.php?action=get&registration_id=' + regId)
                    .then(r => r.json())
                    .then(data => {
                        if(data.success && data.package_id) {
                            selPkg.value = data.package_id;
                            cmpInp.value = data.completed_sessions || 0;
                        } else {
                            selPkg.value = '';
                            cmpInp.value = 0;
                        }
                        selPkg.dispatchEvent(new Event('change'));
                        
                        overlay.classList.remove('hidden');
                        setTimeout(() => {
                            overlay.classList.remove('opacity-0');
                            panel.classList.remove('translate-x-full');
                        }, 50);
                    })
                    .catch(() => {
                        selPkg.value = '';
                        cmpInp.value = 0;
                        selPkg.dispatchEvent(new Event('change'));
                        
                        overlay.classList.remove('hidden');
                        setTimeout(() => {
                            overlay.classList.remove('opacity-0');
                            panel.classList.remove('translate-x-full');
                        }, 50);
                    });
            }

            function closePanel() {
                panel.classList.add('translate-x-full');
                overlay.classList.add('opacity-0');
                setTimeout(() => { overlay.classList.add('hidden'); }, 300);
            }

            document.querySelectorAll('.btn-assign-pkg').forEach(btn => {
                btn.addEventListener('click', () => openPanel(btn));
            });

            document.getElementById('pkg-close-btn').addEventListener('click', closePanel);
            overlay.addEventListener('click', closePanel);

            function computeRemaining() {
                const opt = selPkg.options[selPkg.selectedIndex];
                const isCustom = opt.getAttribute('data-is-custom') === '1';
                
                if (isCustom) {
                    totInp.removeAttribute('readonly');
                    totInp.classList.remove('bg-slate-50', 'text-slate-500');
                    totInp.classList.add('bg-white', 'text-slate-800', 'border-slate-300', 'focus:ring-2', 'focus:ring-blue-500/20', 'focus:border-blue-500');
                } else {
                    totInp.setAttribute('readonly', true);
                    totInp.classList.add('bg-slate-50', 'text-slate-500');
                    totInp.classList.remove('bg-white', 'text-slate-800', 'border-slate-300', 'focus:ring-2', 'focus:ring-blue-500/20', 'focus:border-blue-500');
                    const total = parseInt(opt.getAttribute('data-sessions')) || 0;
                    totInp.value = total;
                }

                const total = parseInt(totInp.value) || 0;
                let completed = parseInt(cmpInp.value) || 0;
                if (completed < 0) completed = 0;
                if (completed > total && total > 0) {
                    completed = total;
                    cmpInp.value = completed;
                }
                remInp.value = Math.max(0, total - completed);
            }

            selPkg.addEventListener('change', computeRemaining);
            cmpInp.addEventListener('input', computeRemaining);
            totInp.addEventListener('input', computeRemaining);

            function showMsg(isError, msg) {
                alertBox.classList.remove('hidden', 'border-red-200', 'bg-red-50', 'text-red-700', 'border-emerald-200', 'bg-emerald-50', 'text-emerald-700');
                if(isError) {
                    alertBox.classList.add('border-red-200', 'bg-red-50', 'text-red-700');
                } else {
                    alertBox.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-700');
                }
                alertBox.textContent = msg;
                setTimeout(() => { alertBox.classList.add('hidden'); }, 4000);
            }

            document.getElementById('pkg-apply-btn').addEventListener('click', function() {
                const pid = parseInt(selPkg.value);
                const rm = parseInt(remInp.value);
                const cmd = parseInt(cmpInp.value);
                if (!pid) { showMsg(true, "Please select a package."); return; }
                
                const btn = this;
                const oldHTML = btn.innerHTML;
                btn.innerHTML = 'Saving...';
                btn.disabled = true;

                const payload = {
                    action: 'assign',
                    registration_id: parseInt(regIdInput.value),
                    package_id: pid,
                    total_sessions: parseInt(totInp.value) || 0,
                    completed_sessions: cmd,
                    remaining_sessions: rm
                };

                fetch('ajax_assign_user_package.php?action=assign', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                })
                .then(r => r.json())
                .then(d => {
                    if(d.success) {
                        showMsg(false, d.message || "Package assigned and synchronized.");
                        setTimeout(() => closePanel(), 1500);
                    } else {
                        showMsg(true, d.message || "Failed to assign package.");
                    }
                })
                .catch(() => showMsg(true, "Network error occurred."))
                .finally(() => {
                    btn.innerHTML = oldHTML;
                    btn.disabled = false;
                });
            });

        })();
    </script>

    <!-- Coach Profile Modal -->
    <div id="coach-profile-modal" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[200] hidden flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl rounded-3xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">
            <div class="p-6 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <div>
                    <h3 class="text-xl font-black text-[#0a192f]">Coach Profile Details</h3>
                    <p id="coach-profile-name" class="text-sm font-semibold text-slate-500 mt-1"></p>
                </div>
                <button type="button" onclick="closeCoachProfile()" class="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600 transition-colors">✕</button>
            </div>
            <div id="coach-profile-content" class="p-8 overflow-y-auto space-y-4"></div>
            <div class="p-6 border-t border-slate-100 flex justify-end">
                <button type="button" onclick="closeCoachProfile()" class="px-6 py-2.5 bg-[#0a192f] text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-slate-200 transition-all active:scale-95">Close Profile</button>
            </div>
        </div>
    </div>

    <script>
        function viewCoachProfile(dataStr, name) {
            try {
                var data = JSON.parse(dataStr);
                var content = document.getElementById('coach-profile-content');
                var nameEl = document.getElementById('coach-profile-name');
                nameEl.textContent = name;
                content.innerHTML = '';
                
                for (var key in data) {
                    var val = data[key];
                    if (Array.isArray(val)) val = val.join(', ');
                    if (val === '1' && (key.toLowerCase().includes('consent') || key.toLowerCase().includes('agree'))) val = 'Yes (Agreed)';

                    var div = document.createElement('div');
                    div.className = 'flex flex-col border-b border-slate-50 pb-3';
                    
                    var label = document.createElement('span');
                    label.className = 'text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1';
                    label.textContent = key.replace(/([A-Z])/g, ' $1').trim();
                    
                    var value = document.createElement('span');
                    value.className = 'text-sm font-bold text-slate-700';
                    value.textContent = val;
                    
                    div.appendChild(label);
                    div.appendChild(value);
                    content.appendChild(div);
                }
                
                document.getElementById('coach-profile-modal').classList.remove('hidden');
            } catch(e) {
                console.error("Failed to parse coach data", e);
            }
        }
        function closeCoachProfile() {
            document.getElementById('coach-profile-modal').classList.add('hidden');
        }

        // Credential Modal Logic
        function showCredentialModal(name, user, pass) {
            document.getElementById('cred-modal-name').textContent = name;
            document.getElementById('cred-modal-user').textContent = user;
            document.getElementById('cred-modal-pass').textContent = pass;
            document.getElementById('credential-modal').classList.remove('hidden');
        }
        function closeCredentialModal() {
            document.getElementById('credential-modal').classList.add('hidden');
        }

        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('name-credential-trigger')) {
                const name = e.target.getAttribute('data-name');
                const user = e.target.getAttribute('data-username');
                const pass = e.target.getAttribute('data-password');
                showCredentialModal(name, user, pass);
            }
        });

        function openAddCompanyModal() {
            document.getElementById('add-company-modal').classList.remove('hidden');
        }
        function closeAddCompanyModal() {
            document.getElementById('add-company-modal').classList.add('hidden');
        }
    </script>
    <!-- Credential Modal -->
    <div id="credential-modal" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[300] hidden flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-sm rounded-3xl shadow-2xl overflow-hidden animate-in">
            <div class="p-6 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <h3 class="text-lg font-black text-[#0a192f]">User Credentials</h3>
                <button type="button" onclick="closeCredentialModal()" class="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600 transition-colors">✕</button>
            </div>
            <div class="p-8 space-y-6">
                <div class="text-center">
                    <p id="cred-modal-name" class="text-sm font-black text-slate-400 uppercase tracking-widest mb-4"></p>
                </div>
                <div class="space-y-4">
                    <div class="bg-slate-50 p-4 rounded-2xl border border-slate-100">
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">Username / Email</p>
                        <p id="cred-modal-user" class="text-sm font-bold text-[#0a192f] break-all"></p>
                    </div>
                    <div class="bg-blue-50 p-4 rounded-2xl border border-blue-100">
                        <p class="text-[10px] font-black text-blue-400 uppercase tracking-widest mb-1">Current Password</p>
                        <p id="cred-modal-pass" class="text-sm font-black text-blue-700"></p>
                    </div>
                </div>
            </div>
            <div class="p-6 border-t border-slate-100 bg-slate-50 flex justify-center">
                <button type="button" onclick="closeCredentialModal()" class="px-8 py-3 bg-[#0a192f] text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-slate-200 transition-all active:scale-95">Done</button>
            </div>
        </div>
    </div>

    <!-- Manual Add Company Modal -->
    <div id="add-company-modal" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[300] hidden flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-md rounded-3xl shadow-2xl overflow-hidden animate-in">
            <div class="p-6 border-b border-slate-100 bg-slate-50 flex items-center justify-between">
                <h3 class="text-lg font-black text-[#0a192f]">Add Manual Company</h3>
                <button type="button" onclick="closeAddCompanyModal()" class="w-8 h-8 flex items-center justify-center rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-600 transition-colors">✕</button>
            </div>
            <form method="POST">
                <input type="hidden" name="add_manual_company" value="1">
                <div class="p-8 space-y-5">
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1 ml-1">Company Name</label>
                        <input required type="text" name="company_name" class="w-full bg-slate-50 border border-slate-100 rounded-2xl p-4 text-sm font-bold text-[#0a192f] placeholder:text-slate-300 focus:border-blue-200 outline-none transition-all" placeholder="e.g. Acme Corporation">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1 ml-1">Company Email</label>
                        <input required type="email" name="company_email" class="w-full bg-slate-50 border border-slate-100 rounded-2xl p-4 text-sm font-bold text-[#0a192f] placeholder:text-slate-300 focus:border-blue-200 outline-none transition-all" placeholder="contact@acme.com">
                    </div>
                    <p class="text-[10px] text-slate-400 font-bold italic leading-relaxed">Identity will be added to the registry. You must still "Onboard Access" to provide portal credentials.</p>
                </div>
                <div class="p-6 border-t border-slate-100 bg-slate-50 flex gap-3">
                    <button type="button" onclick="closeAddCompanyModal()" class="flex-1 px-6 py-4 bg-white border border-slate-200 text-slate-400 rounded-2xl text-[10px] font-black uppercase tracking-widest transition-all">Cancel</button>
                    <button type="submit" class="flex-1 px-6 py-4 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-blue-200 transition-all active:scale-95">Add Company</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
<?php $conn->close(); ?>
