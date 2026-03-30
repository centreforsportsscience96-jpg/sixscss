<?php
$files = [
    'it_requests.php',
    'it_my_attendance.php',
    'it_staff_attendance.php',
    'it_interns_attendance.php',
    'it_joining_form.php',
    'it_interns.php',
    'it_attendance.php',
    'it_athlete_visitors.php',
    'it_billing.php',
    'it_athlete_upload_report.php' // maybe?
];

$titles = [
    'it_requests.php' => ['IT Requests', 'Manage system access and data requests.'],
    'it_my_attendance.php' => ['My Attendance', 'Personal attendance records.'],
    'it_staff_attendance.php' => ['Staff Attendance', 'Monitor active roster presence.'],
    'it_interns_attendance.php' => ['Intern Attendance', 'Monitor intern presence.'],
    'it_joining_form.php' => ['Joining Forms', 'Review and process forms.'],
    'it_interns.php' => ['Interns', 'Internship registry and data.'],
    'it_attendance.php' => ['Attendance Hub', 'Staff and Intern attendance.'],
    'it_athlete_visitors.php' => ['Onboard', 'Athletes and Visitors.'],
    'it_billing.php' => ['Billing', 'Financial registry.'],
];

foreach ($files as $f) {
    if (!file_exists($f)) continue;
    $content = file_get_contents($f);
    
    // Find the header block
    if (preg_match('/<header[^>]*>.*?<\/header>/is', $content, $matches)) {
        $old_header = $matches[0];
        $title = $titles[$f][0] ?? 'IT Support';
        $subtitle = $titles[$f][1] ?? 'Unified System Console';
        
        $new_header = '<?php
        $it_header_title = \'' . addslashes($title) . '\';
        $it_header_subtitle = \'' . addslashes($subtitle) . '\';
        require __DIR__ . \'/includes/it_header.php\';
        ?>';
        
        $content = str_replace($old_header, $new_header, $content);
        file_put_contents($f, $content);
        echo "Updated $f\n";
    }
}
echo "Done.";
