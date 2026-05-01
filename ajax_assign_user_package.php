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
require_once 'includes/patient_package_helpers.php';

$inputData = json_decode(file_get_contents('php://input'), true);
$action = $_GET['action'] ?? $_POST['action'] ?? ($inputData['action'] ?? '');

if ($action === 'get') {
    $registration_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
    if (!$registration_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid user ID.']);
        exit;
    }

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
    $stmt = $conn->prepare("SELECT name, duration_info FROM packages WHERE id = ?");
    $stmt->bind_param("i", $package_id);
    $stmt->execute();
    $pkg_res = $stmt->get_result();
    
    if($pkg_res->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Selected package does not exist.']);
        exit;
    }
    
    $pkg_data = $pkg_res->fetch_assoc();
    $is_custom = ($pkg_data['name'] ?? '') === 'custom_package';
    
    if (!$is_custom) {
        $total_packages_sessions = patient_package_extract_sessions($pkg_data['duration_info'] ?? '');
    } else {
        $total_packages_sessions = $total_sessions;
    }
    $stmt->close();

    // Verify logic
    if ($completed_sessions > $total_packages_sessions && $total_packages_sessions > 0) {
        $completed_sessions = $total_packages_sessions;
    }
    $calculated_remaining = max(0, $total_packages_sessions - $completed_sessions);

    if ($remaining_sessions !== $calculated_remaining) {
        $remaining_sessions = $calculated_remaining;
    }

    // Upsert the user package mapping
    $check_stmt = $conn->prepare("SELECT id FROM user_packages WHERE registration_id = ? LIMIT 1");
    $check_stmt->bind_param("i", $registration_id);
    $check_stmt->execute();
    $check_res = $check_stmt->get_result();
    
    if($check_res->num_rows > 0) {
        $row = $check_res->fetch_assoc();
        $upkg_id = $row['id'];
        $check_stmt->close();
        
        $stmt = $conn->prepare("UPDATE user_packages SET package_id = ?, total_sessions = ?, completed_sessions = ?, remaining_sessions = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
        if($stmt) {
            $stmt->bind_param("iiiii", $package_id, $total_packages_sessions, $completed_sessions, $remaining_sessions, $upkg_id);
            if($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Package mapped successfully.']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to save package mapping.']);
            }
            $stmt->close();
        } else {
            echo json_encode(['success' => false, 'message' => 'Database exception.']);
        }
    } else {
        $check_stmt->close();
        
        $stmt = $conn->prepare("INSERT INTO user_packages (registration_id, package_id, total_sessions, completed_sessions, remaining_sessions) VALUES (?, ?, ?, ?, ?)");
        if($stmt) {
            $stmt->bind_param("iiiii", $registration_id, $package_id, $total_packages_sessions, $completed_sessions, $remaining_sessions);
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

} else {
    echo json_encode(['success' => false, 'message' => 'Invalid action.']);
}

$conn->close();
