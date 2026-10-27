<?php
require_once __DIR__ . '/config/db.php';
/**
 * Public API: returns list of colleges and coordinator details for the registration form.
 * No auth required so register.html can load the dropdown and auto-fill coordinator.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($conn->connect_error) {
    echo json_encode(['colleges' => []]);
    exit;
}

$conn->query("CREATE TABLE IF NOT EXISTS internship_colleges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    college_name VARCHAR(255) NOT NULL,
    coordinator_name VARCHAR(255) DEFAULT '',
    coordinator_phone VARCHAR(20) DEFAULT '',
    coordinator_email VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_college_name (college_name)
)");
$count = $conn->query("SELECT COUNT(*) AS n FROM internship_colleges")->fetch_assoc()['n'];
if ($count == 0) {
    $seed = [
        ['Hosmat College of Physiotherapy', 'Annie', '8660781904', 'hhei.bng@gmail.com'],
        ['Sanjay Gandhi Institute', '', '', ''],
        ['R V College of Physiotherapy', '', '', ''],
        ['Hillside College of Physiotherapy', '', '', ''],
        ['Alvas College of Physiotherapy', '', '', ''],
        ['Krupanidha College of Physiotherapy', '', '', ''],
        ['Manjunatha College of Physiotherapy', '', '', ''],
        ['The Oxford College of Physiotherapy', 'Janani Radhakrishnan', '8825934550', 'jananiradhakrishnan11@gmail.com'],
        ['Tripura Institute of Paramedical science', '', '', ''],
        ['Acharya Institute', 'Dr. Meghana (PT)', '8617449290', ''],
        ['Columbia College', '', '', ''],
    ];
    $ins = $conn->prepare("INSERT INTO internship_colleges (college_name, coordinator_name, coordinator_phone, coordinator_email) VALUES (?, ?, ?, ?)");
    foreach ($seed as $row) {
        $ins->bind_param("ssss", $row[0], $row[1], $row[2], $row[3]);
        $ins->execute();
    }
    $ins->close();
}

$colleges = [];
$res = $conn->query("SELECT college_name, coordinator_name, coordinator_phone, coordinator_email FROM internship_colleges ORDER BY college_name");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $colleges[] = [
            'name' => $row['college_name'],
            'coordinator_name' => $row['coordinator_name'] ?? '',
            'coordinator_phone' => $row['coordinator_phone'] ?? '',
            'coordinator_email' => $row['coordinator_email'] ?? '',
        ];
    }
}
$conn->close();

echo json_encode(['colleges' => $colleges]);
