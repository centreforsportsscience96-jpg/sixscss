<?php
require_once 'includes/session_init.php';

header('Content-Type: application/json');

// Ensure user has necessary access
if (!isset($_SESSION['is_logged_in']) || (!rbac_session_has_it_console_access() && !rbac_user_is_admin_equivalent())) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Database error.']);
    exit;
}

try {
    $cols_to_add = [
        'custom_package_name' => "ALTER TABLE user_packages ADD COLUMN custom_package_name VARCHAR(255) NULL AFTER total_sessions",
        'custom_total_months' => "ALTER TABLE user_packages ADD COLUMN custom_total_months INT NOT NULL DEFAULT 1 AFTER custom_package_name",
        'package_start_date' => "ALTER TABLE user_packages ADD COLUMN package_start_date DATE NULL AFTER custom_total_months",
        'package_end_date' => "ALTER TABLE user_packages ADD COLUMN package_end_date DATE NULL AFTER package_start_date",
        'package_amount' => "ALTER TABLE user_packages ADD COLUMN package_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER package_end_date"
    ];
    foreach ($cols_to_add as $col => $sql) {
        $chk = $conn->query("SHOW COLUMNS FROM user_packages LIKE '" . $col . "'");
        if (!$chk || $chk->num_rows === 0) {
            $conn->query($sql);
        }
    }
} catch (Throwable $e) {}

require_once 'includes/patient_package_helpers.php';

$inputData = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? $_POST['action'] ?? ($inputData['action'] ?? '');

if ($action === 'get') {
    $registration_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
    if (!$registration_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
        exit;
    }

    // Synchronize package session counts with current booked appointments
    patient_package_sync_user_package($conn, $registration_id);

    $stmt = $conn->prepare("SELECT package_id, completed_sessions, remaining_sessions FROM user_packages WHERE registration_id = ?");
    if($stmt) {
        $stmt->bind_param("i", $registration_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            echo json_encode([
                'success' => true,
                'package_id' => $row['package_id'],
                'completed_sessions' => $row['completed_sessions'],
                'remaining_sessions' => $row['remaining_sessions']
            ]);
        } else {
            echo json_encode(['success' => true, 'package_id' => null, 'completed_sessions' => 0]);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }
} elseif ($action === 'assign') {
    $data = $inputData;
    
    $registration_id = isset($data['registration_id']) ? (int)$data['registration_id'] : 0;
    $package_id = isset($data['package_id']) ? (int)$data['package_id'] : 0;
    $total_sessions = isset($data['total_sessions']) ? (int)$data['total_sessions'] : 0;
    $completed_sessions = isset($data['completed_sessions']) ? (int)$data['completed_sessions'] : 0;
    $remaining_sessions = isset($data['remaining_sessions']) ? (int)$data['remaining_sessions'] : 0;

    if (!$registration_id || !$package_id) {
        echo json_encode(['success' => false, 'message' => 'Missing required data.']);
        exit;
    }

    // Verify package exists and get total sessions
    $stmt = $conn->prepare("SELECT name, duration_info, price FROM packages WHERE id = ?");
    $stmt->bind_param("i", $package_id);
    $stmt->execute();
    $pkg_res = $stmt->get_result();
    
    if($pkg_res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Selected package does not exist.']);
        exit;
    }
    
    $pkg_data = $pkg_res->fetch_assoc();
    $is_custom = ($pkg_data['name'] ?? '') === 'custom_package';
    
    $package_start_date = null;
    $package_end_date = null;
    $custom_package_name = null;
    $custom_total_months = 1;
    $package_amount = 0.00;

    if ($is_custom) {
        $total_packages_sessions = $total_sessions;
        $custom_package_name = isset($data['custom_package_name']) ? trim($data['custom_package_name']) : '';
        $custom_total_months = isset($data['custom_total_months']) ? (int)$data['custom_total_months'] : 1;
        $package_start_date = isset($data['package_start_date']) ? trim($data['package_start_date']) : date('Y-m-d');
        $package_amount = isset($data['package_amount']) ? (float)$data['package_amount'] : 0.00;
        
        $dateObj = new DateTime($package_start_date);
        $dateObj->modify("+" . $custom_total_months . " month");
        $package_end_date = $dateObj->format('Y-m-d');
    } else {
        $total_packages_sessions = patient_package_extract_sessions($pkg_data['duration_info'] ?? '');
        $package_start_date = date('Y-m-d');
        $package_amount = (float)($pkg_data['price'] ?? 0.00);
        
        // Accept frontend overrides for non-custom packages (from package config fields)
        if (isset($data['package_start_date']) && trim($data['package_start_date']) !== '') {
            $package_start_date = trim($data['package_start_date']);
        }
        if (isset($data['total_sessions']) && (int)$data['total_sessions'] > 0) {
            $total_packages_sessions = (int)$data['total_sessions'];
        }
        if (isset($data['package_amount']) && is_numeric($data['package_amount'])) {
            $package_amount = (float)$data['package_amount'];
        }
        if (isset($data['custom_total_months']) && (int)$data['custom_total_months'] > 0) {
            $custom_total_months = (int)$data['custom_total_months'];
        }
        
        $pkg_name_lower = strtolower($pkg_data['name'] ?? '');
        $dur_info_lower = strtolower($pkg_data['duration_info'] ?? '');
        
        $months = $custom_total_months;
        $weeks = 0;
        $days = 0;
        
        // Only auto-detect duration if not explicitly set by frontend
        if (!isset($data['custom_total_months']) || (int)$data['custom_total_months'] <= 0) {
            $months = 1;
            if (preg_match('/(\d+)\s*month/', $pkg_name_lower, $m) || preg_match('/(\d+)\s*month/', $dur_info_lower, $m)) {
                $months = (int)$m[1];
            } elseif (preg_match('/(\d+)\s*week/', $pkg_name_lower, $m) || preg_match('/(\d+)\s*week/', $dur_info_lower, $m)) {
                $weeks = (int)$m[1];
                $months = 0;
            } elseif (preg_match('/(\d+)\s*day/', $pkg_name_lower, $m) || preg_match('/(\d+)\s*day/', $dur_info_lower, $m)) {
                $days = (int)$m[1];
                $months = 0;
            } else {
                if (strpos($pkg_name_lower, '1week') !== false) { $weeks = 1; $months = 0; }
                elseif (strpos($pkg_name_lower, '15day') !== false) { $days = 15; $months = 0; }
                elseif (strpos($pkg_name_lower, '3month') !== false) { $months = 3; }
                elseif (strpos($pkg_name_lower, '6month') !== false) { $months = 6; }
                elseif (strpos($pkg_name_lower, '1month') !== false) { $months = 1; }
            }
        }
        
        $dateObj = new DateTime($package_start_date);
        if ($months > 0) {
            $dateObj->modify("+" . $months . " month");
        } elseif ($weeks > 0) {
            $dateObj->modify("+" . $weeks . " week");
        } elseif ($days > 0) {
            $dateObj->modify("+" . $days . " day");
        } else {
            $dateObj->modify("+1 month");
        }
        $package_end_date = $dateObj->format('Y-m-d');
        $custom_package_name = null;
    }
    $stmt->close();

    // Subtract booked (non-cancelled) appointments since package start date
    $completed_sessions = patient_package_count_booked_appointments($conn, $registration_id, $package_start_date . ' 00:00:00');

    if ($completed_sessions > $total_packages_sessions && $total_packages_sessions > 0) {
        $completed_sessions = $total_packages_sessions;
    }
    $remaining_sessions = max(0, $total_packages_sessions - $completed_sessions);

    // Save or update the package mapping
    $user_package_id = isset($data['user_package_id']) ? (int)$data['user_package_id'] : 0;
    
    if ($user_package_id > 0) {
        $stmt = $conn->prepare("UPDATE user_packages SET package_id = ?, total_sessions = ?, completed_sessions = ?, remaining_sessions = ?, custom_package_name = ?, custom_total_months = ?, package_start_date = ?, package_end_date = ?, package_amount = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        if($stmt) {
            $stmt->bind_param("iiiisissdi", $package_id, $total_packages_sessions, $completed_sessions, $remaining_sessions, $custom_package_name, $custom_total_months, $package_start_date, $package_end_date, $package_amount, $user_package_id);
            if($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Package updated successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save package details.']);
            }
            $stmt->close();
        } else {
            echo json_encode(['success' => false, 'message' => 'Database exception.']);
        }
    } else {
        $stmt = $conn->prepare("INSERT INTO user_packages (registration_id, package_id, total_sessions, completed_sessions, remaining_sessions, custom_package_name, custom_total_months, package_start_date, package_end_date, package_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if($stmt) {
            $stmt->bind_param("iiiiisissd", $registration_id, $package_id, $total_packages_sessions, $completed_sessions, $remaining_sessions, $custom_package_name, $custom_total_months, $package_start_date, $package_end_date, $package_amount);
            if($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Package mapped successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save package mapping.']);
            }
            $stmt->close();
        } else {
            echo json_encode(['success' => false, 'message' => 'Database exception.']);
        }
    }

} elseif ($action === 'delete') {
    $user_package_id = isset($inputData['user_package_id']) ? (int)$inputData['user_package_id'] : (isset($_GET['user_package_id']) ? (int)$_GET['user_package_id'] : 0);
    if (!$user_package_id) {
        echo json_encode(['success' => false, 'message' => 'Missing package mapping ID.']);
        exit;
    }
    $stmt = $conn->prepare("DELETE FROM user_packages WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $user_package_id);
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'Package removed successfully.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to remove package.']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }

} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action.']);
}

$conn->close();
