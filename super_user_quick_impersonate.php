<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header('Location: login.html');
    exit;
}
if (trim((string)($_SESSION['role'] ?? '')) !== 'Super User') {
    header('Location: login.html');
    exit;
}

$target = strtolower(trim((string)($_GET['target'] ?? '')));
$roleMap = [
    'athlete' => 'Athlete',
    'visitor' => 'Visitor',
    'intern' => 'Interns',
    'interns' => 'Interns',
];
$role = $roleMap[$target] ?? '';
if ($role === '') {
    header('Location: super_user_dashboard.php');
    exit;
}

$superUserId = (int)($_SESSION['user_id'] ?? 0);
$superUserName = trim((string)($_SESSION['login_username'] ?? 'super.user'));
$slugBase = preg_replace('/[^a-z0-9]+/i', '.', strtolower($superUserName));
$slugBase = trim((string)$slugBase, '.');
if ($slugBase === '') {
    $slugBase = 'super.user';
}
$roleSlug = strtolower($role === 'Interns' ? 'intern' : $role);
$shadowUsername = 'su.' . $superUserId . '.' . $slugBase . '.' . $roleSlug . '@superuser.local';
$shadowFullName = 'Super User (' . $role . ')';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    header('Location: super_user_dashboard.php');
    exit;
}
$conn->set_charset('utf8mb4');

$hasUsersRegId = ($conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'")->num_rows ?? 0) > 0;
$hasUsersFullName = ($conn->query("SHOW COLUMNS FROM users LIKE 'full_name'")->num_rows ?? 0) > 0;
$hasUsersActive = ($conn->query("SHOW COLUMNS FROM users LIKE 'active'")->num_rows ?? 0) > 0;
$hasUsersPassDisplay = ($conn->query("SHOW COLUMNS FROM users LIKE 'password_display'")->num_rows ?? 0) > 0;
$hasUsersInternPassDisplay = ($conn->query("SHOW COLUMNS FROM users LIKE 'intern_password_display'")->num_rows ?? 0) > 0;

$userId = 0;
$registrationId = 0;

// Reuse existing shadow account when present.
$userSql = "SELECT id" . ($hasUsersRegId ? ", registration_id" : "") . " FROM users WHERE username = ? AND role = ? LIMIT 1";
$stUser = $conn->prepare($userSql);
if ($stUser) {
    $stUser->bind_param('ss', $shadowUsername, $role);
    $stUser->execute();
    $rowUser = $stUser->get_result()->fetch_assoc();
    if ($rowUser) {
        $userId = (int)($rowUser['id'] ?? 0);
        if ($hasUsersRegId) {
            $registrationId = (int)($rowUser['registration_id'] ?? 0);
        }
    }
    $stUser->close();
}

// Ensure registration row for athlete/visitor/intern contexts.
if ($role === 'Athlete' || $role === 'Visitor' || $role === 'Interns') {
    if ($registrationId <= 0) {
        $cat = strtolower($role === 'Interns' ? 'intern' : $role);
        $stRegFind = $conn->prepare("SELECT id FROM registrations WHERE email = ? AND LOWER(TRIM(COALESCE(category,''))) = ? ORDER BY id DESC LIMIT 1");
        if ($stRegFind) {
            $stRegFind->bind_param('ss', $shadowUsername, $cat);
            $stRegFind->execute();
            $rowReg = $stRegFind->get_result()->fetch_assoc();
            if ($rowReg) {
                $registrationId = (int)($rowReg['id'] ?? 0);
            }
            $stRegFind->close();
        }
        if ($registrationId <= 0) {
            $nowDate = date('Y-m-d');
            $batchCode = 'SU-' . str_pad((string)$superUserId, 4, '0', STR_PAD_LEFT);
            $batchNumber = max(1, $superUserId);
            if ($cat === 'intern') {
                $stRegIns = $conn->prepare("INSERT INTO registrations (full_name, email, phone, category, reg_date, batch_code, batch_number, college) VALUES (?, ?, '', 'intern', ?, ?, ?, 'Super User')");
                if ($stRegIns) {
                    $stRegIns->bind_param('ssssi', $shadowFullName, $shadowUsername, $nowDate, $batchCode, $batchNumber);
                    $stRegIns->execute();
                    $registrationId = (int)$conn->insert_id;
                    $stRegIns->close();
                }
            } else {
                $stRegIns = $conn->prepare("INSERT INTO registrations (full_name, email, phone, category, reg_date) VALUES (?, ?, '', ?, ?)");
                if ($stRegIns) {
                    $stRegIns->bind_param('ssss', $shadowFullName, $shadowUsername, $cat, $nowDate);
                    $stRegIns->execute();
                    $registrationId = (int)$conn->insert_id;
                    $stRegIns->close();
                }
            }
        }
    }
}

// Create shadow user when missing.
if ($userId <= 0) {
    $hash = password_hash('super-user-shadow-account', PASSWORD_DEFAULT);
    $cols = ['username', 'password_hash', 'role'];
    $vals = ['?', '?', '?'];
    $types = 'sss';
    $args = [$shadowUsername, $hash, $role];

    if ($hasUsersRegId) {
        $cols[] = 'registration_id';
        $vals[] = '?';
        $types .= 'i';
        $args[] = $registrationId > 0 ? $registrationId : null;
    }
    if ($hasUsersFullName) {
        $cols[] = 'full_name';
        $vals[] = '?';
        $types .= 's';
        $args[] = $shadowFullName;
    }
    if ($hasUsersActive) {
        $cols[] = 'active';
        $vals[] = '?';
        $types .= 'i';
        $args[] = 1;
    }
    if ($hasUsersPassDisplay) {
        $cols[] = 'password_display';
        $vals[] = '?';
        $types .= 's';
        $args[] = 'super-user-shadow-account';
    }
    if ($hasUsersInternPassDisplay && $role === 'Interns') {
        $cols[] = 'intern_password_display';
        $vals[] = '?';
        $types .= 's';
        $args[] = 'super-user-shadow-account';
    }

    $sqlIns = "INSERT INTO users (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ")";
    $stIns = $conn->prepare($sqlIns);
    if ($stIns) {
        $bind = [$types];
        foreach ($args as $k => $v) {
            $bind[] = &$args[$k];
        }
        call_user_func_array([$stIns, 'bind_param'], $bind);
        $stIns->execute();
        $userId = (int)$conn->insert_id;
        $stIns->close();
    }
}

if ($userId > 0 && $hasUsersRegId && $registrationId > 0) {
    $stUpdReg = $conn->prepare("UPDATE users SET registration_id = ? WHERE id = ?");
    if ($stUpdReg) {
        $stUpdReg->bind_param('ii', $registrationId, $userId);
        $stUpdReg->execute();
        $stUpdReg->close();
    }
}

$conn->close();

if ($userId <= 0) {
    header('Location: super_user_dashboard.php');
    exit;
}

if (empty($_SESSION['super_user_impersonation_active'])) {
    $_SESSION['super_user_original_user_id'] = (int)($_SESSION['user_id'] ?? 0);
    $_SESSION['super_user_original_login_username'] = (string)($_SESSION['login_username'] ?? '');
    $_SESSION['super_user_original_registration_id'] = (int)($_SESSION['registration_id'] ?? 0);
}
$_SESSION['super_user_impersonation_active'] = 1;
$_SESSION['super_user_impersonated_user_id'] = $userId;
$_SESSION['super_user_view_as'] = $role;
$_SESSION['user_id'] = $userId;
$_SESSION['login_username'] = $shadowUsername;
if ($registrationId > 0) {
    $_SESSION['registration_id'] = $registrationId;
} else {
    unset($_SESSION['registration_id']);
}

if ($role === 'Interns') {
    header('Location: intern_attendance.php');
    exit;
}
header('Location: athlete_dashboard.php');
exit;
