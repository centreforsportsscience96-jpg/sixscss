<?php
/**
 * Mentor Auto-Allocation Engine
 * 
 * Provides round-robin rotation for automatic mentor assignment based on registration order.
 * Maintains rotation state globally across all interns and cohorts.
 */

/**
 * Initialize the mentor rotation system.
 * Creates necessary database tables if they don't exist.
 * 
 * @param mysqli $conn Database connection
 * @return bool True if initialization successful
 */
function mentor_rotation_init(mysqli $conn): bool
{
    try {
        // Create app_config table if not exists
        $result = $conn->query("
            CREATE TABLE IF NOT EXISTS app_config (
                config_key VARCHAR(100) NOT NULL PRIMARY KEY,
                config_value LONGTEXT NOT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                description VARCHAR(255) NULL,
                INDEX idx_key (config_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        
        if (!$result) {
            return false;
        }
        
        // Create mentor rotation log table for audit trail
        $result = $conn->query("
            CREATE TABLE IF NOT EXISTS mentor_rotation_log (
                id INT AUTO_INCREMENT PRIMARY KEY,
                registration_id INT NOT NULL,
                assigned_mentor_id INT NOT NULL,
                batch_month VARCHAR(7) NOT NULL,
                pointer_position INT NOT NULL,
                active_mentor_count INT NOT NULL,
                timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_registration (registration_id),
                KEY idx_mentor (assigned_mentor_id),
                KEY idx_batch (batch_month),
                KEY idx_timestamp (timestamp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        
        if (!$result) {
            return false;
        }
        
        // Create intern_mentor_assignments table if not exists
        $conn->query("
            CREATE TABLE IF NOT EXISTS intern_mentor_assignments (
                registration_id INT PRIMARY KEY,
                week_1_mentor_id INT NULL,
                week_2_mentor_id INT NULL,
                week_3_mentor_id INT NULL,
                week_4_mentor_id INT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        
        // Initialize rotation pointer if not exists
        $check = $conn->query("SELECT 1 FROM app_config WHERE config_key = 'mentor_rotation_pointer'");
        if ($check && $check->num_rows === 0) {
            $conn->query("INSERT INTO app_config (config_key, config_value, description) VALUES ('mentor_rotation_pointer', '0', 'Current mentor ID for round-robin rotation')");
        }
        
        // Initialize department list if not exists
        $check = $conn->query("SELECT 1 FROM app_config WHERE config_key = 'mentor_rotation_departments'");
        if ($check && $check->num_rows === 0) {
            $departments_json = json_encode(['Physiotherapy', 'Strength & Conditioning'], JSON_UNESCAPED_UNICODE);
            $conn->query("INSERT INTO app_config (config_key, config_value, description) VALUES ('mentor_rotation_departments', '" . $conn->real_escape_string($departments_json) . "', 'Departments included in mentor rotation')");
        }
        
        return true;
    } catch (\Throwable $t) {
        error_log("mentor_rotation_init failed: " . $t->getMessage());
        return false;
    }
}

/**
 * Get all active mentors from specified departments.
 * Filters by role='Specialist', active mentor permission, and department membership.
 * 
 * @param mysqli $conn Database connection
 * @param array $department_names Array of department names to include
 * @return array Array of active mentors: [mentor_id => ['id' => int, 'name' => string, 'department' => string], ...]
 */
function get_active_mentors_by_departments(mysqli $conn, array $department_names): array
{
    if (empty($department_names)) {
        return [];
    }
    
    $mentors = [];
    
    // Escape department names for SQL
    $dept_placeholders = implode(',', array_fill(0, count($department_names), '?'));
    $dept_types = str_repeat('s', count($department_names));
    
    // Query: Get specialists with mentor permission from specified departments
    $query = "
        SELECT DISTINCT
            u.id,
            u.full_name as name,
            COALESCE(d.name, 'Unknown') as department_name,
            u.active,
            u.status
        FROM users u
        INNER JOIN user_permissions up ON up.user_id = u.id
        INNER JOIN permissions p ON p.id = up.permission_id AND p.name = 'mentor'
        LEFT JOIN departments d ON d.id = u.department_id
        LEFT JOIN user_department_mapping udm ON udm.user_id = u.id
        LEFT JOIN departments d2 ON d2.id = udm.department_id
        WHERE u.role = 'Specialist'
        AND (
            d.name IN ($dept_placeholders)
            OR d2.name IN ($dept_placeholders)
        )
        AND (u.active IS NULL OR u.active = 1)
        AND (u.status IS NULL OR u.status != 'inactive')
        ORDER BY u.id ASC
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return [];
    }
    
    // Bind department names twice (for both department_id and mapping)
    $all_depts = array_merge($department_names, $department_names);
    $stmt->bind_param($dept_types . $dept_types, ...$all_depts);
    
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }
    
    $result = $stmt->get_result();
    $seen_ids = [];
    
    while ($row = $result->fetch_assoc()) {
        $mentor_id = (int)$row['id'];
        
        // Avoid duplicates (in case user appears in both department_id and mapping)
        if (isset($seen_ids[$mentor_id])) {
            continue;
        }
        $seen_ids[$mentor_id] = true;
        
        $mentors[$mentor_id] = [
            'id' => $mentor_id,
            'name' => (string)$row['name'],
            'department' => (string)$row['department_name'],
        ];
    }
    
    $stmt->close();
    
    return $mentors;
}

/**
 * Get the next mentor in the round-robin rotation.
 * Atomically updates the rotation pointer in the database.
 * 
 * @param mysqli $conn Database connection
 * @param array $active_mentors Array of active mentors [id => info, ...]
 * @return int|null The ID of the next mentor, or null if no mentors available
 */
function get_next_mentor_in_rotation(mysqli $conn, array $active_mentors): ?int
{
    if (empty($active_mentors)) {
        return null;
    }
    
    // Start transaction for atomicity
    if (!$conn->begin_transaction()) {
        return null;
    }
    
    // Lock and get current pointer
    $result = $conn->query("
        SELECT config_value FROM app_config 
        WHERE config_key = 'mentor_rotation_pointer'
        FOR UPDATE
    ");
    
    if (!$result || $result->num_rows === 0) {
        $conn->rollback();
        return null;
    }
    
    $current_row = $result->fetch_assoc();
    $current_mentor_id = (int)$current_row['config_value'];
    
    $mentor_ids = array_keys($active_mentors);
    
    // Find current position in active mentors list
    $current_index = array_search($current_mentor_id, $mentor_ids, true);
    
    // If current pointer is invalid or not in active list, start from beginning
    if ($current_index === false) {
        $next_index = 0;
    } else {
        // Move to next position
        $next_index = ($current_index + 1) % count($mentor_ids);
    }
    
    $next_mentor_id = $mentor_ids[$next_index];
    
    // Update pointer atomically
    $update_result = $conn->query("
        UPDATE app_config 
        SET config_value = " . (int)$next_mentor_id . " 
        WHERE config_key = 'mentor_rotation_pointer'
    ");
    
    if (!$update_result) {
        $conn->rollback();
        return null;
    }
    
    if (!$conn->commit()) {
        return null;
    }
    
    return $next_mentor_id;
}

/**
 * Get current rotation state (for monitoring/debugging).
 * 
 * @param mysqli $conn Database connection
 * @param array $active_mentors Array of active mentors
 * @return array ['current_pointer' => int, 'current_mentor_id' => int, 'current_mentor_name' => string, 'total_active' => int]
 */
function get_rotation_state(mysqli $conn, array $active_mentors): array
{
    $result = $conn->query("SELECT config_value FROM app_config WHERE config_key = 'mentor_rotation_pointer'");
    $state = ['current_pointer' => 0, 'current_mentor_id' => 0, 'current_mentor_name' => 'N/A', 'total_active' => count($active_mentors)];
    
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $current_mentor_id = (int)$row['config_value'];
        $state['current_mentor_id'] = $current_mentor_id;
        
        if (isset($active_mentors[$current_mentor_id])) {
            $state['current_mentor_name'] = $active_mentors[$current_mentor_id]['name'];
        }
        
        $mentor_ids = array_keys($active_mentors);
        $state['current_pointer'] = array_search($current_mentor_id, $mentor_ids, true) !== false ? array_search($current_mentor_id, $mentor_ids, true) : 0;
    }
    
    return $state;
}

/**
 * Rebuild rotation state to handle mentor status changes.
 * Checks if current pointer is still valid, adjusts if necessary.
 * 
 * @param mysqli $conn Database connection
 * @param array $active_mentors Array of current active mentors
 * @return array ['success' => bool, 'actions' => array, 'message' => string]
 */
function rebuild_mentor_rotation_state(mysqli $conn, array $active_mentors): array
{
    $actions = [];
    
    if (empty($active_mentors)) {
        return ['success' => false, 'actions' => ['error' => 'No active mentors found'], 'message' => 'Cannot rebuild: no active mentors'];
    }
    
    $result = $conn->query("SELECT config_value FROM app_config WHERE config_key = 'mentor_rotation_pointer'");
    if (!$result || $result->num_rows === 0) {
        return ['success' => false, 'actions' => ['error' => 'Config not initialized'], 'message' => 'Rotation config not found'];
    }
    
    $row = $result->fetch_assoc();
    $current_pointer = (int)$row['config_value'];
    $mentor_ids = array_keys($active_mentors);
    
    // Check if current pointer is in active list
    if (!in_array($current_pointer, $mentor_ids, true)) {
        $actions[] = 'Pointer mentor (ID: ' . $current_pointer . ') is no longer active. Moving to first active mentor.';
        $new_pointer = $mentor_ids[0];
        $conn->query("UPDATE app_config SET config_value = " . (int)$new_pointer . " WHERE config_key = 'mentor_rotation_pointer'");
    } else {
        $actions[] = 'Pointer mentor is still active. No adjustment needed.';
    }
    
    $actions[] = 'Active mentor count: ' . count($active_mentors);
    
    return [
        'success' => true,
        'actions' => $actions,
        'message' => 'Rotation state rebuilt successfully',
    ];
}

/**
 * Auto-allocate a mentor to a newly registered intern.
 * Assigns the same mentor to all 4 weeks.
 * 
 * @param mysqli $conn Database connection
 * @param int $registration_id The registration ID of the new intern
 * @param string $batch_month The batch month (YYYY-MM format)
 * @param array $active_mentors Optional pre-fetched active mentors (fetched if not provided)
 * @return array ['success' => bool, 'assigned_mentor_id' => ?int, 'mentor_name' => ?string, 'message' => string]
 */
function auto_allocate_mentor_for_intern(mysqli $conn, int $registration_id, string $batch_month, array $active_mentors = []): array
{
    try {
        if ($registration_id <= 0) {
            return ['success' => false, 'assigned_mentor_id' => null, 'mentor_name' => null, 'message' => 'Invalid registration ID'];
        }
        
        // Fetch active mentors if not provided
        if (empty($active_mentors)) {
            $departments = ['Physiotherapy', 'Strength & Conditioning'];
            $active_mentors = get_active_mentors_by_departments($conn, $departments);
        }
        
        if (empty($active_mentors)) {
            return ['success' => false, 'assigned_mentor_id' => null, 'mentor_name' => null, 'message' => 'No active Physio/S&C mentors found for auto-allocation'];
        }
        
        // Check if mentor assignments already exist
        $check = $conn->query("SELECT registration_id FROM intern_mentor_assignments WHERE registration_id = " . (int)$registration_id);
        if ($check && $check->num_rows > 0) {
            return ['success' => false, 'assigned_mentor_id' => null, 'mentor_name' => null, 'message' => 'Mentor assignments already exist for this intern'];
        }
        
        // Get next mentor in rotation
        $mentor_id = get_next_mentor_in_rotation($conn, $active_mentors);
        if (!$mentor_id) {
            return ['success' => false, 'assigned_mentor_id' => null, 'mentor_name' => null, 'message' => 'Failed to get next mentor in rotation'];
        }
        
        $mentor_name = $active_mentors[$mentor_id]['name'] ?? 'Unknown';
        
        // Create mentor assignments
        $stmt = $conn->prepare("
            INSERT INTO intern_mentor_assignments 
            (registration_id, week_1_mentor_id, week_2_mentor_id, week_3_mentor_id, week_4_mentor_id, updated_at)
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
            week_1_mentor_id = VALUES(week_1_mentor_id),
            week_2_mentor_id = VALUES(week_2_mentor_id),
            week_3_mentor_id = VALUES(week_3_mentor_id),
            week_4_mentor_id = VALUES(week_4_mentor_id),
            updated_at = NOW()
        ");
        
        if (!$stmt) {
            return ['success' => false, 'assigned_mentor_id' => null, 'mentor_name' => null, 'message' => 'Database error: could not prepare statement'];
        }
        
        $stmt->bind_param('iiiii', $registration_id, $mentor_id, $mentor_id, $mentor_id, $mentor_id);
        
        if (!$stmt->execute()) {
            $stmt->close();
            return ['success' => false, 'assigned_mentor_id' => null, 'mentor_name' => null, 'message' => 'Database error: could not execute assignment'];
        }
        
        $stmt->close();
        
        // Log the allocation
        $log_stmt = $conn->prepare("
            INSERT INTO mentor_rotation_log
            (registration_id, assigned_mentor_id, batch_month, pointer_position, active_mentor_count)
            VALUES (?, ?, ?, ?, ?)
        ");
        
        if ($log_stmt) {
            $mentor_ids = array_keys($active_mentors);
            $pointer_position = array_search($mentor_id, $mentor_ids, true);
            if ($pointer_position === false) {
                $pointer_position = 0;
            }
            
            $active_count = count($active_mentors);
            $log_stmt->bind_param('iisii', $registration_id, $mentor_id, $batch_month, $pointer_position, $active_count);
            $log_stmt->execute();
            $log_stmt->close();
        }
        
        return [
            'success' => true,
            'assigned_mentor_id' => $mentor_id,
            'mentor_name' => $mentor_name,
            'message' => 'Mentor auto-allocated successfully',
        ];
    } catch (\Throwable $t) {
        error_log("auto_allocate_mentor_for_intern failed: " . $t->getMessage());
        return [
            'success' => false,
            'assigned_mentor_id' => null,
            'mentor_name' => null,
            'message' => 'Auto-allocation error: ' . $t->getMessage()
        ];
    }
}

/**
 * Get recent allocation history for monitoring.
 * 
 * @param mysqli $conn Database connection
 * @param int $limit Number of recent allocations to fetch
 * @return array Array of allocation records
 */
function get_mentor_allocation_history(mysqli $conn, int $limit = 20): array
{
    $history = [];
    $limit = max(1, min($limit, 100));
    
    $query = "
        SELECT 
            mrl.id,
            mrl.registration_id,
            mrl.assigned_mentor_id,
            u.full_name as mentor_name,
            r.full_name as intern_name,
            mrl.batch_month,
            mrl.pointer_position,
            mrl.active_mentor_count,
            mrl.timestamp
        FROM mentor_rotation_log mrl
        LEFT JOIN users u ON u.id = mrl.assigned_mentor_id
        LEFT JOIN registrations r ON r.id = mrl.registration_id
        ORDER BY mrl.timestamp DESC
        LIMIT ?
    ";
    
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        return [];
    }
    
    $stmt->bind_param('i', $limit);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }
    
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $history[] = $row;
    }
    
    $stmt->close();
    
    return $history;
}

/**
 * Manually set the rotation pointer (admin function).
 * 
 * @param mysqli $conn Database connection
 * @param int $mentor_id The mentor ID to set as current pointer
 * @return bool True if successful
 */
function set_rotation_pointer_manual(mysqli $conn, int $mentor_id): bool
{
    $result = $conn->query("
        UPDATE app_config 
        SET config_value = " . (int)$mentor_id . "
        WHERE config_key = 'mentor_rotation_pointer'
    ");
    
    return ($result) ? true : false;
}

/**
 * Get mentor rotation status summary for dashboard.
 * 
 * @param mysqli $conn Database connection
 * @return array Status summary
 */
function get_mentor_rotation_status(mysqli $conn): array
{
    $departments = ['Physiotherapy', 'Strength & Conditioning'];
    $active_mentors = get_active_mentors_by_departments($conn, $departments);
    $state = get_rotation_state($conn, $active_mentors);
    $history = get_mentor_allocation_history($conn, 10);
    
    return [
        'active_mentors' => $active_mentors,
        'state' => $state,
        'recent_allocations' => $history,
        'total_allocations' => count($history),
    ];
}
