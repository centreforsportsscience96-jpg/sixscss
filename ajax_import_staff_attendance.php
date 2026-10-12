<?php
ob_start();
require_once __DIR__ . '/includes/session_init.php';
date_default_timezone_set('Asia/Kolkata');

function sendJson(array $data) {
    ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

if (!rbac_session_has_it_console_access()) {
    sendJson(['ok' => false, 'message' => 'Unauthorized']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson(['ok' => false, 'message' => 'Invalid method']);
}

$body = file_get_contents('php://input');
$payload = json_decode($body, true);
if (!is_array($payload) || !isset($payload['rows'])) {
    sendJson(['ok' => false, 'message' => 'Invalid payload']);
}

set_time_limit(600);
ini_set('memory_limit', '512M');

try {
    $rows = $payload['rows'];
    $conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if ($conn->connect_error) {
        sendJson(['ok' => false, 'message' => 'Database error: ' . $conn->connect_error]);
    }
    $conn->query("SET time_zone = '+05:30'");

    /** @var array<int, array<string, array<string, string|null>>> $registry */
    $registry = [];
    $dateColumnMap = [];
    $idCol = -1;
    $typeCol = -1;

    foreach ($rows as $row) {
        if (!is_array($row) || empty($row)) continue;

        // Check if this row is a header row (contains 'ID' and 'In & Out Time')
        $isHeader = false;
        $tempIdCol = -1;
        $tempTypeCol = -1;
        foreach ($row as $idx => $val) {
            $valClean = strtolower(trim((string)$val));
            if ($valClean === 'id') {
                $isHeader = true;
                $tempIdCol = $idx;
            }
            if ($valClean === 'in & out time') {
                $tempTypeCol = $idx;
            }
        }

        if ($isHeader) {
            $idCol = $tempIdCol;
            $typeCol = $tempTypeCol;
            $dateColumnMap = [];
            foreach ($row as $idx => $val) {
                $val = trim((string)$val);
                // Match DD-MM-YYYY, DD/MM/YYYY, DD-MM-YY, DD/MM/YY
                if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{2,4})$/', $val, $m)) {
                    $day = $m[1]; $month = $m[2]; $year = $m[3];
                    if (strlen($year) === 2) $year = '20' . $year;
                    $dateColumnMap[$idx] = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-" . str_pad($day, 2, '0', STR_PAD_LEFT);
                }
            }
            continue;
        }

        // Skip if we haven't found a header yet or if ID is missing in this row
        if ($idCol === -1 || !isset($row[$idCol])) continue;

        $userIdRaw = $row[$idCol];
        if (empty($userIdRaw) && $userIdRaw !== 0 && $userIdRaw !== '0') continue;
        
        if (is_string($userIdRaw)) {
            $userIdRaw = preg_replace('/[^0-9.]/', '', $userIdRaw);
        }
        $userId = (int)round((float)$userIdRaw);
        if ($userId <= 0) continue;

        $typeRaw = strtolower(trim((string)($row[$typeCol] ?? '')));
        $type = 'in';
        if (strpos($typeRaw, 'out') !== false) {
            $type = 'out';
        } elseif (strpos($typeRaw, 'in') !== false) {
            $type = 'in';
        } else {
            continue;
        }

        foreach ($dateColumnMap as $idx => $formattedDate) {
            $value = isset($row[$idx]) ? trim((string)$row[$idx]) : '';
            if ($value === '' || $value === '0:00' || $value === '--:--' || $value === '0') continue;

            if (!isset($registry[$userId])) $registry[$userId] = [];
            if (!isset($registry[$userId][$formattedDate])) $registry[$userId][$formattedDate] = ['in' => null, 'out' => null];
            
            $registry[$userId][$formattedDate][$type] = $value;
        }
    }

    $inserted = 0;
    $updated = 0;
    $errors = 0;

    $stmtUser = $conn->prepare("SELECT id, username, role, registration_id FROM users WHERE id = ?");
    $stmtStaff = $conn->prepare("INSERT INTO staff_attendance (user_id, role, attendance_date, start_ts, end_ts, status) 
                                VALUES (?, ?, ?, ?, ?, ?) 
                                ON DUPLICATE KEY UPDATE 
                                start_ts = VALUES(start_ts), 
                                end_ts = VALUES(end_ts), 
                                status = VALUES(status), 
                                updated_at = NOW()");
    $stmtSpec = $conn->prepare("INSERT INTO specialist_attendance (user_id, attendance_date, start_type, start_ts, end_ts) 
                                VALUES (?, ?, ?, ?, ?) 
                                ON DUPLICATE KEY UPDATE 
                                start_type = VALUES(start_type), 
                                start_ts = VALUES(start_ts), 
                                end_ts = VALUES(end_ts), 
                                updated_at = NOW()");

    if (!$stmtUser || !$stmtStaff || !$stmtSpec) {
        throw new Exception("SQL Preparation failed: " . $conn->error);
    }

    foreach ($registry as $userId => $dates) {
        $stmtUser->bind_param("i", $userId);
        $stmtUser->execute();
        $userRow = $stmtUser->get_result()->fetch_assoc();
        if (!$userRow) {
            $errors += count($dates);
            continue;
        }

        $uname = strtoupper(trim((string)($userRow['username'] ?? '')));
        $userRole = (string)($userRow['role'] ?? '');
        if (strpos($uname, 'INT') === 0 || in_array(strtolower($userRole), ['intern', 'interns'], true)) {
            // Interns have their own attendance system - do not import into staff attendance tables
            continue;
        }
        
        // Same fix as save_it_staff_attendance.php: don't collapse Frontdesk/IT Support/Super Admin
        // into 'Admin' — store the real role so role-filtered queries elsewhere (EL accrual, daily
        // attendance checks) can actually find these rows.
        $staff_attendance_role = in_array($userRole, ['Specialist', 'Department Head'], true) ? 'Specialist' : $userRole;

        foreach ($dates as $formattedDate => $times) {
            $inTime = $times['in'];
            $outTime = $times['out'];
            
            $status = 'Absent';
            $startTs = null;
            $endTs = null;
            $isLeave = false;

            $checkArr = [strtolower((string)$inTime), strtolower((string)$outTime)];
            foreach ($checkArr as $v) {
                if (strpos($v, 'leave') !== false) {
                    $isLeave = true;
                    break;
                }
            }

            if ($isLeave) {
                $status = 'On Leave';
            } else {
                if ($inTime && !in_array(strtolower($inTime), ['sunday', 'holiday'])) {
                    $ts = strtotime($inTime);
                    if (!$ts) $ts = strtotime($formattedDate . ' ' . $inTime);
                    if ($ts) {
                        $startTs = date('Y-m-d H:i:s', $ts);
                        $status = 'Present';
                    }
                }
                if ($outTime && !in_array(strtolower($outTime), ['sunday', 'holiday'])) {
                    $ts = strtotime($outTime);
                    if (!$ts) $ts = strtotime($formattedDate . ' ' . $outTime);
                    if ($ts) {
                        $endTs = date('Y-m-d H:i:s', $ts);
                    }
                }
            }

            $stmtStaff->bind_param("isssss", $userId, $staff_attendance_role, $formattedDate, $startTs, $endTs, $status);
            if ($stmtStaff->execute()) {
                if ($stmtStaff->affected_rows == 1) $inserted++;
                else $updated++;
            } else {
                $errors++;
            }
            
            if (in_array($userRole, ['Specialist', 'Department Head'], true)) {
                $startType = ($status === 'On Leave') ? 'leave' : (($status === 'Present') ? 'in_office' : 'out_of_office');
                if ($status !== 'Absent') {
                    $specStartTs = $startTs;
                    if ($status === 'On Leave' && !$specStartTs) {
                        $specStartTs = $formattedDate . ' 00:00:00';
                    }
                    if ($specStartTs) {
                        $stmtSpec->bind_param("issss", $userId, $formattedDate, $startType, $specStartTs, $endTs);
                        $stmtSpec->execute();
                    }
                }
            }
        }
    }

    $stmtUser->close();
    $stmtStaff->close();
    $stmtSpec->close();
    $conn->close();

    sendJson([
        'ok' => true,
        'message' => "Import completed successfully.", 
        'inserted' => $inserted, 
        'updated' => $updated, 
        'errors' => $errors
    ]);

} catch (Exception $e) {
    sendJson(['ok' => false, 'message' => 'Critical error: ' . $e->getMessage()]);
} catch (Error $e) {
    sendJson(['ok' => false, 'message' => 'Fatal error: ' . $e->getMessage()]);
}
