<?php
/**
 * Mail templates CRUD. List, get one, create, update.
 * Restricted to IT Support and Super Admin.
 */
require_once __DIR__ . '/includes/session_init.php';
header('Content-Type: application/json; charset=utf-8');

$role = $_SESSION['role'] ?? '';
if (!isset($_SESSION['is_logged_in']) || !$_SESSION['is_logged_in']) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}
if ($role !== 'IT Support' && $role !== 'Super Admin' && $role !== 'Director') {
    echo json_encode(['ok' => false, 'error' => 'Access denied.']);
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    echo json_encode(['ok' => false, 'error' => 'Database error']);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS mail_templates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(255) NULL DEFAULT NULL,
    subject VARCHAR(255) NOT NULL DEFAULT '',
    body_html LONGTEXT NOT NULL,
    trigger_event VARCHAR(80) NOT NULL DEFAULT 'manual',
    trigger_config VARCHAR(500) NULL DEFAULT NULL,
    from_type VARCHAR(40) NOT NULL DEFAULT 'info',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_trigger (trigger_event),
    KEY idx_active (is_active)
)");

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id > 0) {
        $stmt = $conn->prepare("SELECT id, name, description, subject, body_html, trigger_event, trigger_config, from_type, is_active, created_at, updated_at FROM mail_templates WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows === 0) {
            echo json_encode(['ok' => false, 'error' => 'Template not found']);
            $stmt->close();
            $conn->close();
            exit;
        }
        $row = $res->fetch_assoc();
        $stmt->close();
        if ($row['trigger_config']) {
            $row['trigger_config'] = json_decode($row['trigger_config'], true) ?: [];
        }
        else {
            $row['trigger_config'] = [];
        }
        echo json_encode(['ok' => true, 'template' => $row]);
        $conn->close();
        exit;
    }
    $list = [];
    $res = $conn->query("SELECT id, name, description, subject, trigger_event, trigger_config, from_type, is_active, created_at, updated_at FROM mail_templates ORDER BY name");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['trigger_config'] = $row['trigger_config'] ? (json_decode($row['trigger_config'], true) ?: []) : [];
            $list[] = $row;
        }
    }
    if (count($list) === 0) {
        $ins = $conn->prepare("INSERT INTO mail_templates (name, description, subject, body_html, trigger_event, from_type, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
        $defaults = [
            ['Registration success', 'Sent when a new registration is submitted', 'Registration Successful – Sports Science Engine', '<p>Dear {{full_name}},</p><p>Your registration has been received. We will be in touch.</p>', 'registration_success', 'registrations'],
            ['Athlete/Visitor welcome', 'Sent when IT onboard an athlete or visitor (with login credentials)', 'Welcome – Your account is ready', '<p>Dear {{full_name}},</p><p>Your account is ready. Username: {{username}}, Password: {{password}}. Login at {{login_url}}</p>', 'athlete_onboard_welcome', 'info'],
            ['Intern pre-evaluation reminder', 'Sent to all registered interns (e.g. from IT Dashboard)', 'Pre-Evaluation Reminder – Sports Science Engine', '<p>Dear intern,</p><p>Please complete your pre-evaluation. Log in to your dashboard to proceed.</p>', 'intern_pre_eval_reminder', 'info'],
        ];
        foreach ($defaults as $d) {
            $ins->bind_param("ssssss", $d[0], $d[1], $d[2], $d[3], $d[4], $d[5]);
            $ins->execute();
        }
        $ins->close();
        $res = $conn->query("SELECT id, name, description, subject, trigger_event, trigger_config, from_type, is_active, created_at, updated_at FROM mail_templates ORDER BY name");
        while ($res && $row = $res->fetch_assoc()) {
            $row['trigger_config'] = $row['trigger_config'] ? (json_decode($row['trigger_config'], true) ?: []) : [];
            $list[] = $row;
        }
    }
    echo json_encode(['ok' => true, 'templates' => $list]);
    $conn->close();
    exit;
}

if ($method === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $body_html = $_POST['body_html'] ?? '';
    $trigger_event = trim($_POST['trigger_event'] ?? 'manual');
    $from_type = trim($_POST['from_type'] ?? 'info');
    $is_active = isset($_POST['is_active']) ? (int)(bool)$_POST['is_active'] : 1;
    $trigger_config = [];
    if (!empty($_POST['trigger_config'])) {
        if (is_string($_POST['trigger_config'])) {
            $trigger_config = json_decode($_POST['trigger_config'], true) ?: [];
        }
        else {
            $trigger_config = is_array($_POST['trigger_config']) ? $_POST['trigger_config'] : [];
        }
    }
    if (isset($_POST['scheduled_time']) && trim($_POST['scheduled_time']) !== '') {
        $trigger_config['scheduled_time'] = trim($_POST['scheduled_time']);
    }
    $trigger_config_json = json_encode($trigger_config);

    $allowed_events = ['manual', 'registration_success', 'athlete_onboard_welcome', 'intern_pre_eval_reminder', 'scheduled'];
    if (!in_array($trigger_event, $allowed_events, true)) {
        $trigger_event = 'manual';
    }
    $allowed_from = ['registrations', 'info', 'reports'];
    if (!in_array($from_type, $allowed_from, true)) {
        $from_type = 'info';
    }
    if ($name === '') {
        echo json_encode(['ok' => false, 'error' => 'Template name is required.']);
        $conn->close();
        exit;
    }

    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE mail_templates SET name = ?, description = ?, subject = ?, body_html = ?, trigger_event = ?, trigger_config = ?, from_type = ?, is_active = ? WHERE id = ?");
        $stmt->bind_param("sssssssii", $name, $description, $subject, $body_html, $trigger_event, $trigger_config_json, $from_type, $is_active, $id);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Template updated.', 'id' => $id]);
        }
        else {
            echo json_encode(['ok' => false, 'error' => 'Update failed.']);
        }
        $stmt->close();
    }
    else {
        $stmt = $conn->prepare("INSERT INTO mail_templates (name, description, subject, body_html, trigger_event, trigger_config, from_type, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssssi", $name, $description, $subject, $body_html, $trigger_event, $trigger_config_json, $from_type, $is_active);
        if ($stmt->execute()) {
            echo json_encode(['ok' => true, 'message' => 'Template created.', 'id' => (int)$conn->insert_id]);
        }
        else {
            echo json_encode(['ok' => false, 'error' => 'Create failed.']);
        }
        $stmt->close();
    }
    $conn->close();
    exit;
}

echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
$conn->close();
