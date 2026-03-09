<?php
session_start();

// 1. SECURITY KICK-OUT: If they aren't logged in, send them to login.html
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Admin';

// 2. DATABASE CONNECTION (Update these if needed)
$servername = "localhost";
$username = "ilitmysport_admin"; 
$password = "CSSsixs@123";        
$dbname = "ilitmysport_sportdb";    

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Database Connection Failed."); }

// Ensure counselling_status column exists for Front Desk flow
$cr_cs = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_status'");
if (!$cr_cs || $cr_cs->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_status VARCHAR(32) NULL DEFAULT NULL");
}

// 3. FETCH QUICK STATS
// UPDATED: Now counts BOTH 'athlete' and 'special_athlete'
$athlete_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category IN ('athlete', 'special_athlete')")->fetch_row()[0] ?? 0;
$intern_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category='intern'")->fetch_row()[0] ?? 0;
$visitor_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category='visitor'")->fetch_row()[0] ?? 0;

$batch_counts = [];
$batch_res = $conn->query("SELECT batch_number, COUNT(*) AS c FROM registrations WHERE category = 'intern' AND batch_number IS NOT NULL GROUP BY batch_number ORDER BY batch_number");
if ($batch_res) while ($r = $batch_res->fetch_assoc()) $batch_counts[(int)$r['batch_number']] = (int)$r['c'];
$current_batch = $batch_counts ? max(array_keys($batch_counts)) : 0;
$cap_per_batch = 50;

// Ensure counselling_completed exists (athletes show again here after specialist marks counselling complete)
$cc = $conn->query("SHOW COLUMNS FROM registrations LIKE 'counselling_completed'");
if (!$cc || $cc->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN counselling_completed TINYINT(1) NOT NULL DEFAULT 0");
}

// Ensure referred_to_department (counsellor referral - display for Frontdesk) and referred_to_department_id exist
$cr_ref = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department'");
if (!$cr_ref || $cr_ref->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department VARCHAR(100) NULL DEFAULT NULL");
}
$cr_ref2 = $conn->query("SHOW COLUMNS FROM registrations LIKE 'referred_to_department_id'");
if (!$cr_ref2 || $cr_ref2->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN referred_to_department_id INT NULL DEFAULT NULL");
}
// 4. FETCH RECENT REGISTRATIONS — exclude interns; counselling-complete show with Proceed to pay; front desk sends to dept after payment
$recent_regs = $conn->query("SELECT * FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) != 'intern' ORDER BY COALESCE(counselling_completed, 0) DESC, reg_date DESC LIMIT 20");

// Departments for "Send to Department" (front desk sends athlete to HOD after payment)
$dept_list = $conn->query("SELECT id, name FROM departments ORDER BY name");
$dept_options = [];
if ($dept_list && $dept_list->num_rows > 0) {
    while ($d = $dept_list->fetch_assoc()) $dept_options[] = $d;
}

// Staff list for "Assign for counselling" dropdown: only specialists who are in office today (all specialists are counsellors)
$counsellor_staff_list = $conn->query("
    SELECT s.staff_id, s.full_name, s.department
    FROM staff s
    INNER JOIN specialist_attendance a ON a.user_id = s.user_id
    WHERE s.role IN ('Specialist', 'Department Head')
      AND s.user_id IS NOT NULL
      AND a.attendance_date = CURDATE()
      AND a.start_type = 'in_office'
      AND a.end_ts IS NULL
    ORDER BY s.department, s.full_name
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Front Desk Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        /* Custom scrollbar for the table */
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports Science
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo $active_role; ?></span></p>
        </div>
        
        <nav class="p-4 space-y-2 flex-1">
            <a href="admin_dashboard.php" class="block px-4 py-3 bg-blue-600/20 border border-blue-500/50 text-blue-400 rounded-lg font-medium transition">🏠 Dashboard Hub</a>
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="scheduler.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">💰 Billing</a>
        </nav>

        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">Front Desk </h1>
            </div>
            <a href="register.html" target="_blank" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg font-bold shadow-lg transition flex items-center gap-2">
                <span>+ New Registration</span>
            </a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Athletes</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $athlete_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-blue-500/20 flex items-center justify-center text-blue-400 text-2xl">🏃</div>
                </div>
                
                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Interns</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $intern_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
                </div>

                <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg flex items-center justify-between">
                    <div>
                        <p class="text-gray-400 text-sm font-medium uppercase tracking-wider">Total Visitors</p>
                        <p class="text-3xl font-bold text-white mt-1"><?php echo $visitor_count; ?></p>
                    </div>
                    <div class="w-12 h-12 rounded-full bg-green-500/20 flex items-center justify-center text-green-400 text-2xl">👁️</div>
                </div>
            </div>

            <?php if ($intern_count > 0): ?>
            <div class="bg-gray-800 border border-gray-700 p-6 rounded-2xl shadow-lg mb-8">
                <h2 class="text-lg font-bold border-b border-gray-700 pb-2 mb-3">🎓 Intern Batches (cap <?php echo $cap_per_batch; ?> per batch)</h2>
                <p class="text-gray-400 text-sm mb-3">Current batch: <span class="font-bold text-yellow-400"><?php echo $current_batch ? 'Batch ' . $current_batch : '—'; ?></span></p>
                <div class="flex flex-wrap gap-3">
                    <?php foreach ($batch_counts as $bn => $cnt): ?>
                        <span class="px-4 py-2 bg-gray-700 rounded-lg text-sm">Batch <?php echo (int)$bn; ?>: <strong><?php echo (int)$cnt; ?></strong>/<?php echo $cap_per_batch; ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl shadow-lg overflow-hidden">
                <div class="p-6 border-b border-gray-700 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-bold">Recent Walk-ins & Registrations</h2>
                    <p class="text-xs text-gray-500">1) Use <strong class="text-indigo-400">Assign for counselling</strong> first — athlete will show in specialist's Counsellor tab. 2) After the specialist clicks <strong class="text-amber-400">Mark counselling complete</strong>, use <strong class="text-green-400">Proceed to pay</strong>. 3) After payment, use <strong class="text-amber-400">Send to Department</strong> to send the athlete to the department HOD (they will appear in that HOD's &quot;Allocated to the Department&quot;). Interns in <a href="interns.php" class="text-yellow-400 hover:underline font-medium">🎓 Interns</a> tab.</p>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-900/50 text-gray-400 text-xs uppercase tracking-wider">
                                <th class="p-4 font-medium">Name</th>
                                <th class="p-4 font-medium">Category</th>
                                <th class="p-4 font-medium">Purpose/Sport</th>
                                <th class="p-4 font-medium">Contact</th>
                                <th class="p-4 font-medium">Date Registered</th>
<<<<<<< Updated upstream
<<<<<<< Updated upstream
                                <th class="p-4 font-medium">Referred to</th>
                                <th class="p-4 font-medium">Notes</th>
=======
                                <th class="p-4 font-medium">Counselling Status</th>
>>>>>>> Stashed changes
=======
                                <th class="p-4 font-medium">Counselling Status</th>
>>>>>>> Stashed changes
                                <th class="p-4 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-700 text-sm">
                            <?php
                            if ($recent_regs && $recent_regs->num_rows > 0) {
                                while($row = $recent_regs->fetch_assoc()) {
                                    
                                    // Set badge colors based on category
                                    $badge = "bg-gray-500/20 text-gray-300 border-gray-500/50";
                                    if ($row['category'] == 'athlete') $badge = "bg-blue-500/20 text-blue-400 border-blue-500/50";
                                    if ($row['category'] == 'special_athlete') $badge = "bg-purple-500/20 text-purple-400 border-purple-500/50"; // Purple badge for Special Athletes
                                    if ($row['category'] == 'intern') $badge = "bg-yellow-500/20 text-yellow-400 border-yellow-500/50";
                                    if ($row['category'] == 'visitor') $badge = "bg-green-500/20 text-green-400 border-green-500/50";

                                    // Determine what to show in the "Purpose" column
                                    $purpose = $row['visit_purpose'];
                                    if (($row['category'] == 'athlete' || $row['category'] == 'special_athlete') && !empty($row['sport_type'])) {
                                        $purpose = $row['sport_type'] . " - " . $row['visit_purpose'];
                                    }

                                    // Format Category text to look nice (e.g. "Special_athlete" -> "Special Athlete")
                                    $display_category = ucwords(str_replace('_', ' ', $row['category']));

                                    $counselling_status = $row['counselling_status'] ?? '';
                                    $has_counsellor = !empty($row['counsellor_staff_id']);
                                    $is_completed = ($counselling_status === 'completed');

                                    echo "<tr class='hover:bg-gray-700/50 transition' id='row-" . (int)$row['id'] . "'>";
                                    echo "<td class='p-4 font-bold text-white'>" . htmlspecialchars($row['full_name']) . "</td>";
                                    echo "<td class='p-4'><span class='px-3 py-1 rounded-full text-xs font-medium border " . $badge . "'>" . $display_category . "</span></td>";
                                    echo "<td class='p-4 text-gray-300'>" . htmlspecialchars($purpose) . "</td>";
                                    echo "<td class='p-4 text-gray-400'>" . htmlspecialchars($row['phone']) . "</td>";
                                    echo "<td class='p-4 text-gray-400'>" . date('M j, Y g:i A', strtotime($row['reg_date'])) . "</td>";
<<<<<<< Updated upstream
<<<<<<< Updated upstream
                                    $referred_to = $row['referred_to_department'] ?? '';
                                    echo "<td class='p-4'><span class='text-cyan-300 font-medium'>" . htmlspecialchars($referred_to ?: '—') . "</span></td>";
                                    echo "<td class='p-4'><button type='button' onclick='openNotesModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-cyan-600 hover:bg-cyan-500 text-white px-3 py-2 rounded border border-cyan-600 text-xs transition'>Notes</button></td>";
                                    echo "<td class='p-4 text-right'>";
                                    if (!empty($row['counselling_completed'])) {
                                        $has_payment = isset($row['amount_paid']) && trim((string)($row['amount_paid'] ?? '')) !== '';
                                        if (!$has_payment) {
                                            echo "<button type='button' onclick='openPaymentModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-green-600 hover:bg-green-500 text-white px-3 py-2 rounded border border-green-600 text-xs transition shadow font-medium mr-2'>Proceed to pay</button>";
                                        } else {
                                            echo "<span class='inline-block bg-gray-600 text-gray-300 px-3 py-2 rounded border border-gray-500 text-xs font-medium mr-2'>Payment completed</span>";
                                        }
                                        $allotted_dept = (int)($row['allotted_department_id'] ?? 0);
                                        if ($allotted_dept === 0) {
                                            echo "<button type='button' onclick='openSendToDeptModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-amber-600 hover:bg-amber-500 text-white px-3 py-2 rounded border border-amber-600 text-xs transition shadow'>Send to Department</button>";
                                        }
                                    } else {
                                        echo "<button type='button' onclick='openCounsellorModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-indigo-600 hover:bg-indigo-500 text-white px-3 py-2 rounded border border-indigo-600 text-xs transition shadow mr-2'>Assign for counselling</button>";
                                        echo "<button type='button' onclick='openScheduleModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-gray-600 hover:bg-gray-500 text-white px-3 py-2 rounded border border-gray-600 text-xs transition shadow' title='Use after counselling is complete'>Scheduler</button>";
                                    }
=======
                                    echo "<td class='p-4'>";
                                    if ($is_completed) {
                                        echo "<span class='text-green-400 font-medium'>Completed</span>";
                                    } elseif ($has_counsellor) {
                                        echo "<span class='text-indigo-400 font-medium'>Assigned to Counsellor</span>";
                                    } else {
                                        echo "<span class='text-gray-500'>—</span>";
                                    }
                                    echo "</td>";
                                    echo "<td class='p-4 text-right'>";
=======
                                    echo "<td class='p-4'>";
                                    if ($is_completed) {
                                        echo "<span class='text-green-400 font-medium'>Completed</span>";
                                    } elseif ($has_counsellor) {
                                        echo "<span class='text-indigo-400 font-medium'>Assigned to Counsellor</span>";
                                    } else {
                                        echo "<span class='text-gray-500'>—</span>";
                                    }
                                    echo "</td>";
                                    echo "<td class='p-4 text-right'>";
>>>>>>> Stashed changes
                                    if ($has_counsellor) {
                                        echo "<button type='button' onclick='openViewNotesModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-amber-600 hover:bg-amber-500 text-white px-3 py-2 rounded border border-amber-600 text-xs transition shadow mr-1'>View notes</button> ";
                                    }
                                    if ($is_completed) {
                                        echo "<button type='button' onclick='openPayModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-green-600 hover:bg-green-500 text-white px-3 py-2 rounded border border-green-600 text-xs transition shadow'>Pay</button> ";
                                    }
                                    if (!$has_counsellor) {
                                        echo "<button type='button' onclick='openAssignCounsellorModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-indigo-600 hover:bg-indigo-500 text-white px-3 py-2 rounded border border-indigo-600 text-xs transition shadow'>Assign to Counsellor</button> ";
                                    }
                                    echo "<button type='button' onclick='openScheduleModal(" . (int)$row['id'] . ", " . json_encode(htmlspecialchars($row['full_name'])) . ")' class='inline-block bg-blue-600 hover:bg-blue-500 text-white px-3 py-2 rounded border border-blue-600 text-xs transition shadow'>Scheduler</button>";
>>>>>>> Stashed changes
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } else {
<<<<<<< Updated upstream
<<<<<<< Updated upstream
                                echo "<tr><td colspan='8' class='p-8 text-center text-gray-500'>No walk-ins or registrations (excluding interns). View <a href='interns.php' class='text-yellow-400 hover:underline'>Interns</a> for intern listings.</td></tr>";
=======
                                echo "<tr><td colspan='7' class='p-8 text-center text-gray-500'>No walk-ins or registrations (excluding interns). View <a href='interns.php' class='text-yellow-400 hover:underline'>Interns</a> for intern listings.</td></tr>";
>>>>>>> Stashed changes
=======
                                echo "<tr><td colspan='7' class='p-8 text-center text-gray-500'>No walk-ins or registrations (excluding interns). View <a href='interns.php' class='text-yellow-400 hover:underline'>Interns</a> for intern listings.</td></tr>";
>>>>>>> Stashed changes
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Schedule appointment modal -->
        <div id="scheduleModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closeScheduleModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                    <div class="p-6 border-b border-gray-700">
                        <h3 class="text-xl font-bold">Schedule appointment</h3>
                        <p id="scheduleRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-400 mb-2">Select Department</label>
                            <select id="scheduleDepartment" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white focus:border-blue-500 outline-none">
                                <option value="">— Choose department —</option>
                                <option value="Specialists">Specialists</option>
                                <option value="Physiotherapy">Physiotherapy</option>
                                <option value="Biomechanics">Biomechanics</option>
                                <option value="S and C">S and C</option>
                                <option value="Physiology">Physiology</option>
                                <option value="Psychology">Psychology</option>
                                <option value="Nutrition">Nutrition</option>
                            </select>
                        </div>
                        <div id="allocateToDeptSection" class="hidden border-t border-gray-700 pt-4 mt-4">
                            <p class="text-gray-400 text-sm mb-2">Or send to department queue for HOD to assign to a specialist:</p>
                            <button type="button" id="allocateToDeptBtn" class="px-4 py-2 rounded-lg bg-amber-600 hover:bg-amber-500 text-white transition">Allocate to department only</button>
                        </div>
                        <div id="inOfficeSection" class="hidden">
                            <label class="block text-sm font-medium text-gray-400 mb-2">Specialists / Counsellors in office today (click to select)</label>
                            <div id="inOfficeList" class="space-y-2 max-h-40 overflow-y-auto rounded-lg border border-gray-600 p-2 bg-gray-900/50"></div>
                            <p id="inOfficeNone" class="text-gray-500 text-sm mt-2 hidden">No one in office in this department today. In <a href="manage_staff.php" target="_blank" class="text-blue-400 hover:underline">Manage Staff</a>, link each specialist to their login account (Link to login), then have them mark &quot;In Office&quot; in My Attendance.</p>
                        </div>
                        <div id="dateTimeSection" class="hidden">
                            <label class="block text-sm font-medium text-gray-400 mb-2">Date</label>
                            <input type="date" id="scheduleDate" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white focus:border-blue-500 outline-none mb-3" />
                            <label class="block text-sm font-medium text-gray-400 mb-2">Time slot</label>
                            <div id="scheduleSlots" class="flex flex-wrap gap-2"></div>
                            <p id="slotsNone" class="text-gray-500 text-sm hidden">No slots available. Pick another date.</p>
                        </div>
                    </div>
                    <div class="p-6 border-t border-gray-700 flex justify-end gap-2">
                        <button type="button" onclick="closeScheduleModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" id="bookBtn" onclick="bookAppointment()" disabled class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">Book</button>
                    </div>
                </div>
            </div>
        </div>

<<<<<<< Updated upstream
<<<<<<< Updated upstream
        <!-- Assign for counselling modal -->
        <div id="counsellorModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closeCounsellorModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-md">
                    <div class="p-6 border-b border-gray-700">
                        <h3 class="text-xl font-bold">Assign for counselling</h3>
                        <p id="counsellorRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <div class="p-6">
                        <label class="block text-sm font-medium text-gray-400 mb-2">Select specialist (counsellor)</label>
                        <select id="counsellorStaffId" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white focus:border-indigo-500 outline-none">
                            <option value="">— Choose specialist —</option>
                            <?php
                            if ($counsellor_staff_list && $counsellor_staff_list->num_rows > 0) {
                                while ($s = $counsellor_staff_list->fetch_assoc()) {
                                    echo "<option value=\"" . (int)$s['staff_id'] . "\">" . htmlspecialchars($s['full_name']) . " — " . htmlspecialchars($s['department']) . "</option>";
                                }
                            }
                            ?>
                        </select>
                        <p class="text-gray-500 text-xs mt-2">Only specialists marked <strong>In Office</strong> today are listed. Athlete will appear in that specialist's Counsellor tab. Use Scheduler only after counselling is complete.</p>
                        <?php if (!$counsellor_staff_list || $counsellor_staff_list->num_rows === 0): ?>
                        <p class="text-amber-400/90 text-xs mt-2">No specialists in office today. Specialists must mark &quot;In Office&quot; in <strong>My Attendance</strong> to appear here.</p>
                        <?php endif; ?>
                    </div>
                    <div class="p-6 border-t border-gray-700 flex justify-end gap-2">
                        <button type="button" onclick="closeCounsellorModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" id="assignCounsellorBtn" onclick="assignCounsellor()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-500 transition">Assign</button>
=======
=======
>>>>>>> Stashed changes
        <!-- Assign to Counsellor modal -->
        <div id="assignCounsellorModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closeAssignCounsellorModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto">
                    <div class="p-6 border-b border-gray-700">
                        <h3 class="text-xl font-bold">Assign to Counsellor</h3>
                        <p id="assignCounsellorRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <div class="p-6 space-y-4">
                        <p class="text-gray-400 text-sm">Only <strong class="text-green-400">Specialists and Counsellors</strong> who have marked their attendance as <strong class="text-green-400">In Office</strong> today are shown. The assigned case will appear on the selected person’s dashboard.</p>
                        <label class="block text-sm font-medium text-gray-400 mb-2">Select Specialist / Counsellor (in office today)</label>
                        <select id="assignCounsellorSelect" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2.5 text-white focus:border-indigo-500 outline-none">
                            <option value="">— Select Specialist / Counsellor —</option>
                        </select>
                        <p id="assignCounsellorNone" class="text-gray-500 text-sm mt-2 hidden">No one in office today. Ask Specialists/Counsellors to mark &quot;In Office&quot; in My Attendance.</p>
                    </div>
                    <div class="p-6 border-t border-gray-700 flex justify-end gap-2">
                        <button type="button" onclick="closeAssignCounsellorModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" id="assignCounsellorBtn" onclick="submitAssignCounsellor()" disabled class="px-4 py-2 rounded-lg bg-indigo-600 text-white hover:bg-indigo-500 transition disabled:opacity-50 disabled:cursor-not-allowed">Assign</button>
<<<<<<< Updated upstream
>>>>>>> Stashed changes
=======
>>>>>>> Stashed changes
                    </div>
                </div>
            </div>
        </div>

<<<<<<< Updated upstream
<<<<<<< Updated upstream
        <!-- Complete payment modal (dummy payment for testing) -->
        <div id="paymentModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closePaymentModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-md">
                    <div class="p-6 border-b border-gray-700">
                        <h3 class="text-xl font-bold">Complete payment</h3>
                        <p id="paymentModalRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <div class="p-6">
                        <label class="block text-sm font-medium text-gray-400 mb-2">Amount</label>
                        <input type="text" id="paymentAmount" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:border-green-500 outline-none" placeholder="e.g. 500" inputmode="decimal">
                        <p class="text-gray-500 text-xs mt-2">Dummy payment for testing. Enter amount and click Complete.</p>
                    </div>
                    <div class="p-6 border-t border-gray-700 flex justify-end gap-2">
                        <button type="button" onclick="closePaymentModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" id="completePaymentBtn" onclick="submitPayment()" class="px-4 py-2 rounded-lg bg-green-600 text-white hover:bg-green-500 transition">Complete</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Send to Department modal (front desk: after payment, send athlete to department HOD) -->
        <div id="sendToDeptModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closeSendToDeptModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-md">
                    <div class="p-6 border-b border-gray-700">
                        <h3 class="text-xl font-bold">Send to Department</h3>
                        <p id="sendToDeptRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <div class="p-6">
                        <label class="block text-sm font-medium text-gray-400 mb-2">Select department</label>
                        <select id="sendToDeptDepartment" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white focus:border-amber-500 outline-none">
                            <option value="">— Choose department —</option>
                            <?php foreach ($dept_options as $d): ?>
                            <option value="<?php echo htmlspecialchars($d['name'], ENT_QUOTES); ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="text-gray-500 text-xs mt-2">Athlete will appear in that department's HOD &quot;Allocated to the Department&quot; list. Use after payment is complete.</p>
                    </div>
                    <div class="p-6 border-t border-gray-700 flex justify-end gap-2">
                        <button type="button" onclick="closeSendToDeptModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" id="sendToDeptBtn" onclick="submitSendToDept()" class="px-4 py-2 rounded-lg bg-amber-600 text-white hover:bg-amber-500 transition">Send</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Counselling notes modal (front desk) -->
        <div id="notesModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closeNotesModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
                    <div class="p-6 border-b border-gray-700 flex justify-between items-center">
                        <div>
                            <h3 class="text-xl font-bold">Counselling notes</h3>
                            <p id="notesModalRegName" class="text-gray-400 text-sm mt-1"></p>
                        </div>
                        <button type="button" onclick="closeNotesModal()" class="text-gray-400 hover:text-white p-1 rounded">✕</button>
                    </div>
                    <div id="notesModalContent" class="p-6 overflow-y-auto flex-1">
                        <p class="text-gray-500">Loading…</p>
                    </div>
                    <div class="p-4 border-t border-gray-700">
                        <button type="button" onclick="closeNotesModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Close</button>
=======
=======
>>>>>>> Stashed changes
        <!-- Pay modal (process payment for completed counselling) -->
        <div id="payModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closePayModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-md">
                    <div class="p-6 border-b border-gray-700">
                        <h3 class="text-xl font-bold">Process Payment</h3>
                        <p id="payRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <form id="payForm" class="p-6 space-y-4">
                        <input type="hidden" name="registration_id" id="payRegId" value="">
                        <div>
                            <label class="block text-sm font-medium text-gray-400 mb-1">Amount paid</label>
                            <input type="text" name="amount_paid" id="payAmount" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white" placeholder="e.g. 500" required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-400 mb-1">Payment mode</label>
                            <select name="payment_mode" id="payMode" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white">
                                <option value="Cash">Cash</option>
                                <option value="Online payment">Online payment</option>
                                <option value="Card">Card</option>
                                <option value="UPI">UPI</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div id="payUtrWrap" class="hidden">
                            <label class="block text-sm font-medium text-gray-400 mb-1">UTR / Reference</label>
                            <input type="text" name="utr_no" id="payUtr" class="w-full bg-gray-900 border border-gray-600 rounded-lg px-3 py-2 text-white" placeholder="Optional">
                        </div>
                    </form>
                    <div class="p-6 border-t border-gray-700 flex justify-end gap-2">
                        <button type="button" onclick="closePayModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Cancel</button>
                        <button type="button" onclick="submitPayment()" class="px-4 py-2 rounded-lg bg-green-600 text-white hover:bg-green-500 transition">Save Payment</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Case details & Counsellor notes modal -->
        <div id="viewNotesModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-modal="true">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60" onclick="closeViewNotesModal()"></div>
                <div class="relative bg-gray-800 border border-gray-600 rounded-2xl shadow-xl w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
                    <div class="p-6 border-b border-gray-700 flex-shrink-0">
                        <h3 class="text-xl font-bold">Case details &amp; Counsellor notes</h3>
                        <p id="viewNotesRegName" class="text-gray-400 text-sm mt-1"></p>
                    </div>
                    <div id="viewNotesContent" class="p-6 overflow-y-auto flex-1 min-h-0">
                        <p class="text-gray-500">Loading…</p>
                    </div>
                    <div class="p-6 border-t border-gray-700 flex-shrink-0">
                        <button type="button" onclick="closeViewNotesModal()" class="px-4 py-2 rounded-lg border border-gray-600 text-gray-300 hover:bg-gray-700 transition">Close</button>
<<<<<<< Updated upstream
>>>>>>> Stashed changes
=======
>>>>>>> Stashed changes
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    var scheduleRegId = 0;
    var counsellorRegId = 0;
    var scheduleStaffId = 0;
    var scheduleStaffName = '';
    var scheduleTime = '';
    var assignCounsellorRegId = 0;

    function openAssignCounsellorModal(regId, regName) {
        assignCounsellorRegId = regId;
        document.getElementById('assignCounsellorRegName').textContent = regName || ('Registration #' + regId);
        var sel = document.getElementById('assignCounsellorSelect');
        sel.innerHTML = '<option value="">— Select Specialist / Counsellor —</option>';
        document.getElementById('assignCounsellorNone').classList.add('hidden');
        document.getElementById('assignCounsellorBtn').disabled = true;
        document.getElementById('assignCounsellorModal').classList.remove('hidden');
        fetch('get_in_office_counsellors.php')
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok && data.counsellors && data.counsellors.length > 0) {
                    data.counsellors.forEach(function(c) {
                        var opt = document.createElement('option');
                        opt.value = c.staff_id;
                        opt.textContent = c.full_name + (c.department ? ' (' + c.department + ')' : '');
                        sel.appendChild(opt);
                    });
                } else {
                    document.getElementById('assignCounsellorNone').classList.remove('hidden');
                }
            })
            .catch(function() { document.getElementById('assignCounsellorNone').classList.remove('hidden'); });
    }
    function closeAssignCounsellorModal() {
        document.getElementById('assignCounsellorModal').classList.add('hidden');
    }
    document.getElementById('assignCounsellorSelect').addEventListener('change', function() {
        document.getElementById('assignCounsellorBtn').disabled = !this.value;
    });
    function submitAssignCounsellor() {
        var staffId = document.getElementById('assignCounsellorSelect').value;
        if (assignCounsellorRegId <= 0 || !staffId) return;
        var fd = new FormData();
        fd.append('registration_id', assignCounsellorRegId);
        fd.append('counsellor_staff_id', staffId);
        fetch('assign_counsellor.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    closeAssignCounsellorModal();
                    alert('Assigned. The case will now appear on the selected Specialist/Counsellor\'s dashboard for them to review and proceed with the session.');
                    window.location.reload();
                } else {
                    alert(data.message || 'Could not assign.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    function openPayModal(regId, regName) {
        document.getElementById('payRegId').value = regId;
        document.getElementById('payRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('payAmount').value = '';
        document.getElementById('payMode').value = 'Cash';
        document.getElementById('payUtr').value = '';
        document.getElementById('payUtrWrap').classList.add('hidden');
        document.getElementById('payModal').classList.remove('hidden');
    }
    function closePayModal() {
        document.getElementById('payModal').classList.add('hidden');
    }
    var payModeEl = document.getElementById('payMode');
    if (payModeEl) payModeEl.addEventListener('change', function() {
        document.getElementById('payUtrWrap').classList.toggle('hidden', this.value !== 'Online payment');
    });
    function submitPayment() {
        var regId = document.getElementById('payRegId').value;
        var amount = document.getElementById('payAmount').value.trim();
        if (!regId || !amount) { alert('Please enter amount.'); return; }
        var fd = new FormData(document.getElementById('payForm'));
        fetch('process_payment.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    closePayModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Could not save payment.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    function openViewNotesModal(regId, regName) {
        document.getElementById('viewNotesRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('viewNotesContent').innerHTML = '<p class="text-gray-500">Loading…</p>';
        document.getElementById('viewNotesModal').classList.remove('hidden');
        fetch('get_counselling_notes.php?registration_id=' + encodeURIComponent(regId))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var el = document.getElementById('viewNotesContent');
                if (!data.ok) {
                    el.innerHTML = '<p class="text-red-400">' + (data.message || 'Could not load.') + '</p>';
                    return;
                }
                var c = data.case;
                var status = c.counselling_status === 'completed' ? 'Completed' : (c.counselling_status === 'assigned_to_counsellor' ? 'Assigned to Counsellor' : '—');
                var html = '<div class="space-y-6">';
                html += '<div class="bg-gray-900/50 rounded-xl p-4 border border-gray-700"><h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-3">Case details</h4>';
                html += '<div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">';
                html += '<div><span class="text-gray-500">Name</span><br><span class="text-white font-medium">' + escapeHtml(c.full_name || '—') + '</span></div>';
                html += '<div><span class="text-gray-500">Category</span><br><span class="text-white">' + escapeHtml((c.category || '—').replace(/_/g, ' ')) + '</span></div>';
                html += '<div><span class="text-gray-500">Phone</span><br><span class="text-white">' + escapeHtml(c.phone || '—') + '</span></div>';
                html += '<div><span class="text-gray-500">Email</span><br><span class="text-white">' + escapeHtml(c.email || '—') + '</span></div>';
                html += '<div><span class="text-gray-500">Registered</span><br><span class="text-white">' + (c.reg_date ? formatDate(c.reg_date) : '—') + '</span></div>';
                html += '<div><span class="text-gray-500">Counselling status</span><br><span class="' + (status === 'Completed' ? 'text-green-400' : 'text-indigo-400') + ' font-medium">' + status + '</span></div>';
                if (c.counsellor_name) html += '<div><span class="text-gray-500">Counsellor</span><br><span class="text-white">' + escapeHtml(c.counsellor_name) + '</span></div>';
                if (c.visit_purpose || c.sport_type) html += '<div class="md:col-span-2"><span class="text-gray-500">Purpose / Sport</span><br><span class="text-white">' + escapeHtml([c.sport_type, c.visit_purpose].filter(Boolean).join(' – ') || '—') + '</span></div>';
                html += '</div></div>';
                html += '<div class="bg-gray-900/50 rounded-xl p-4 border border-gray-700"><h4 class="text-sm font-bold text-gray-400 uppercase tracking-wider mb-3">Counsellor notes</h4>';
                if (data.notes && data.notes.length > 0) {
                    html += '<div class="space-y-4">';
                    data.notes.forEach(function(n) {
                        html += '<div class="border-l-2 border-amber-500/50 pl-3 py-1">';
                        html += '<p class="text-xs text-gray-500">' + (n.note_date ? formatDate(n.note_date) : '') + (n.created_at ? ' · ' + formatDateTime(n.created_at) : '') + '</p>';
                        html += '<p class="text-gray-300 text-sm mt-1 whitespace-pre-wrap">' + escapeHtml(n.note_text || '—') + '</p>';
                        html += '</div>';
                    });
                    html += '</div>';
                } else {
                    html += '<p class="text-gray-500">No notes saved yet for this case.</p>';
                }
                html += '</div></div>';
                el.innerHTML = html;
            })
            .catch(function() {
                document.getElementById('viewNotesContent').innerHTML = '<p class="text-red-400">Request failed.</p>';
            });
    }
    function closeViewNotesModal() {
        document.getElementById('viewNotesModal').classList.add('hidden');
    }
    function escapeHtml(s) {
        if (s == null) return '';
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }
    function formatDate(str) {
        if (!str) return '—';
        var d = new Date(str);
        return isNaN(d.getTime()) ? str : d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
    }
    function formatDateTime(str) {
        if (!str) return '';
        var d = new Date(str);
        return isNaN(d.getTime()) ? str : d.toLocaleString('en-IN', { dateStyle: 'short', timeStyle: 'short' });
    }

    function openScheduleModal(regId, regName) {
        scheduleRegId = regId;
        scheduleStaffId = 0;
        scheduleStaffName = '';
        scheduleTime = '';
        document.getElementById('scheduleRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('scheduleDepartment').value = '';
        document.getElementById('inOfficeSection').classList.add('hidden');
        document.getElementById('dateTimeSection').classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        var allocateToDeptSection = document.getElementById('allocateToDeptSection');
        if (allocateToDeptSection) allocateToDeptSection.classList.add('hidden');
        document.getElementById('scheduleModal').classList.remove('hidden');
    }

    function closeScheduleModal() {
        document.getElementById('scheduleModal').classList.add('hidden');
    }

    function allocateToDepartmentOnly() {
        var dept = document.getElementById('scheduleDepartment').value;
        if (!dept || dept === 'Specialists') {
            alert('Select a specific department (not Specialists) to allocate to department.');
            return;
        }
        if (scheduleRegId <= 0) return;
        var fd = new FormData();
        fd.append('registration_id', scheduleRegId);
        fd.append('department', dept);
        fetch('allocate_to_department.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert(data.message || 'Allocated to department.');
                    closeScheduleModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }
    var allocateToDeptBtn = document.getElementById('allocateToDeptBtn');
    if (allocateToDeptBtn) allocateToDeptBtn.addEventListener('click', allocateToDepartmentOnly);

    function openCounsellorModal(regId, regName) {
        counsellorRegId = regId;
        document.getElementById('counsellorRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('counsellorStaffId').value = '';
        document.getElementById('counsellorModal').classList.remove('hidden');
    }
    function closeCounsellorModal() {
        document.getElementById('counsellorModal').classList.add('hidden');
    }

    var paymentRegId = 0;
    function openPaymentModal(regId, regName) {
        paymentRegId = regId;
        document.getElementById('paymentModalRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('paymentAmount').value = '';
        document.getElementById('paymentModal').classList.remove('hidden');
    }
    function closePaymentModal() {
        document.getElementById('paymentModal').classList.add('hidden');
    }
    function submitPayment() {
        var amount = (document.getElementById('paymentAmount').value || '').trim();
        if (!amount || paymentRegId <= 0) {
            alert('Please enter amount.');
            return;
        }
        if (!/^\d+(\.\d{1,2})?$/.test(amount)) {
            alert('Enter a valid amount (e.g. 500 or 500.00).');
            return;
        }
        var fd = new FormData();
        fd.append('registration_id', paymentRegId);
        fd.append('amount', amount);
        fetch('complete_payment.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert(data.message || 'Payment completed.');
                    closePaymentModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    var sendToDeptRegId = 0;
    function openSendToDeptModal(regId, regName) {
        sendToDeptRegId = regId;
        document.getElementById('sendToDeptRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('sendToDeptDepartment').value = '';
        document.getElementById('sendToDeptModal').classList.remove('hidden');
    }
    function closeSendToDeptModal() {
        document.getElementById('sendToDeptModal').classList.add('hidden');
    }
    function submitSendToDept() {
        var dept = document.getElementById('sendToDeptDepartment').value;
        if (!dept || sendToDeptRegId <= 0) {
            alert('Please select a department.');
            return;
        }
        var fd = new FormData();
        fd.append('registration_id', sendToDeptRegId);
        fd.append('department', dept);
        fetch('allocate_to_department.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert(data.message || 'Sent to department. HOD can now assign to a specialist.');
                    closeSendToDeptModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    function openNotesModal(regId, regName) {
        document.getElementById('notesModalRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('notesModalContent').innerHTML = '<p class="text-gray-500">Loading…</p>';
        document.getElementById('notesModal').classList.remove('hidden');
        fetch('get_registration_notes.php?registration_id=' + encodeURIComponent(regId))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var el = document.getElementById('notesModalContent');
                if (!data.ok) {
                    el.innerHTML = '<p class="text-red-400">' + (data.message || 'Could not load notes.') + '</p>';
                    return;
                }
                var notes = data.notes || [];
                if (notes.length === 0) {
                    el.innerHTML = '<p class="text-gray-500">No counselling notes yet for this registration.</p>';
                    return;
                }
                var html = '<div class="space-y-4">';
                notes.forEach(function(n) {
                    var dateStr = n.note_date ? new Date(n.note_date).toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' }) : '—';
                    var specialist = (n.specialist_name || '—').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    var referDept = (n.refer_to_department || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    var text = (n.note_text || '').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>');
                    var referLine = referDept ? '<div class="text-cyan-400 text-sm mb-2 font-medium">Referred to: ' + referDept + '</div>' : '';
                    var formBlock = '';
                    if (n.form_data && typeof n.form_data === 'object') {
                        var fd = n.form_data;
                        formBlock = '<div class="mt-3 pt-3 border-t border-gray-600 text-sm space-y-1">';
                        if (fd.occupation) formBlock += '<div><span class="text-gray-500">Occupation:</span> ' + (fd.occupation + (fd.other_occupation ? ' (' + fd.other_occupation + ')' : '')).replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
                        if (fd.department) formBlock += '<div><span class="text-gray-500">Target department:</span> ' + String(fd.department).replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
                        if (fd.selected_package) formBlock += '<div><span class="text-gray-500">Package:</span> ' + String(fd.selected_package).replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
                        if (fd.referred_to) formBlock += '<div><span class="text-cyan-400 font-medium">Referred to:</span> ' + String(fd.referred_to).replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</div>';
                        if (fd.counsellor_remarks) formBlock += '<div class="text-gray-300 mt-1">' + String(fd.counsellor_remarks).replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>') + '</div>';
                        formBlock += '</div>';
                    }
                    html += '<div class="border border-gray-600 rounded-lg p-4 bg-gray-900/50"><div class="flex justify-between text-sm text-gray-400 mb-2"><span>' + dateStr + '</span><span>' + specialist + '</span></div>' + referLine + '<div class="text-gray-300 text-sm">' + (text || '—') + '</div>' + formBlock + '</div>';
                });
                html += '</div>';
                el.innerHTML = html;
            })
            .catch(function() {
                document.getElementById('notesModalContent').innerHTML = '<p class="text-red-400">Request failed.</p>';
            });
    }
    function closeNotesModal() {
        document.getElementById('notesModal').classList.add('hidden');
    }

    function assignCounsellor() {
        var staffId = document.getElementById('counsellorStaffId').value;
        if (!staffId || counsellorRegId <= 0) {
            alert('Please select a specialist.');
            return;
        }
        var fd = new FormData();
        fd.append('registration_id', counsellorRegId);
        fd.append('staff_id', staffId);
        fetch('assign_counsellor.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert(data.message || 'Assigned.');
                    closeCounsellorModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    document.getElementById('scheduleDepartment').addEventListener('change', function() {
        var dept = this.value;
        document.getElementById('inOfficeList').innerHTML = '';
        document.getElementById('inOfficeNone').classList.add('hidden');
        document.getElementById('dateTimeSection').classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        scheduleStaffId = 0;
        scheduleStaffName = '';
        scheduleTime = '';
        var allocateToDeptSection = document.getElementById('allocateToDeptSection');
        if (allocateToDeptSection) {
            if (dept && dept !== 'Specialists') {
                allocateToDeptSection.classList.remove('hidden');
            } else {
                allocateToDeptSection.classList.add('hidden');
            }
        }
        if (!dept) {
            document.getElementById('inOfficeSection').classList.add('hidden');
            return;
        }
        document.getElementById('inOfficeSection').classList.remove('hidden');
        fetch('get_in_office_specialists.php?department=' + encodeURIComponent(dept))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var list = document.getElementById('inOfficeList');
                list.innerHTML = '';
                if (data.ok && data.specialists && data.specialists.length > 0) {
                    data.specialists.forEach(function(s) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'block w-full text-left px-3 py-2 rounded-lg border border-gray-600 hover:border-green-500 hover:bg-green-900/20 text-gray-300 hover:text-green-300 transition';
                        btn.textContent = s.full_name;
                        btn.dataset.staffId = s.staff_id;
                        btn.dataset.fullName = s.full_name;
                        btn.onclick = function() {
                            document.querySelectorAll('#inOfficeList button').forEach(function(b) { b.classList.remove('border-green-500', 'bg-green-900/20', 'text-green-300'); b.classList.add('border-gray-600', 'text-gray-300'); });
                            this.classList.remove('border-gray-600', 'text-gray-300'); this.classList.add('border-green-500', 'bg-green-900/20', 'text-green-300');
                            scheduleStaffId = parseInt(this.dataset.staffId, 10);
                            scheduleStaffName = this.dataset.fullName;
                            showDateTimeSection();
                        };
                        list.appendChild(btn);
                    });
                } else {
                    document.getElementById('inOfficeNone').classList.remove('hidden');
                }
            })
            .catch(function() { document.getElementById('inOfficeNone').classList.remove('hidden'); });
    });

    function showDateTimeSection() {
        var today = new Date().toISOString().slice(0, 10);
        document.getElementById('scheduleDate').value = today;
        document.getElementById('scheduleDate').min = today;
        document.getElementById('dateTimeSection').classList.remove('hidden');
        loadSlots();
    }

    document.getElementById('scheduleDate').addEventListener('change', loadSlots);

    function loadSlots() {
        var date = document.getElementById('scheduleDate').value;
        document.getElementById('scheduleSlots').innerHTML = '';
        document.getElementById('slotsNone').classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        scheduleTime = '';
        if (!date || scheduleStaffId <= 0) return;
        fetch('get_available_slots.php?staff_id=' + scheduleStaffId + '&date=' + encodeURIComponent(date))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var container = document.getElementById('scheduleSlots');
                if (data.ok && data.slots && data.slots.length > 0) {
                    data.slots.forEach(function(slot) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'px-3 py-2 rounded-lg border border-gray-600 hover:border-blue-500 hover:bg-blue-900/20 text-gray-300 hover:text-blue-300 transition';
                        btn.textContent = slot.label;
                        btn.dataset.time = slot.time;
                        btn.onclick = function() {
                            document.querySelectorAll('#scheduleSlots button').forEach(function(b) { b.classList.remove('border-blue-500', 'bg-blue-900/20', 'text-blue-300'); b.classList.add('border-gray-600', 'text-gray-300'); });
                            this.classList.remove('border-gray-600', 'text-gray-300'); this.classList.add('border-blue-500', 'bg-blue-900/20', 'text-blue-300');
                            scheduleTime = this.dataset.time;
                            document.getElementById('bookBtn').disabled = false;
                        };
                        container.appendChild(btn);
                    });
                } else {
                    document.getElementById('slotsNone').classList.remove('hidden');
                }
            });
    }

    function bookAppointment() {
        if (scheduleRegId <= 0 || scheduleStaffId <= 0 || !scheduleTime) return;
        var date = document.getElementById('scheduleDate').value;
        var fd = new FormData();
        fd.append('registration_id', scheduleRegId);
        fd.append('staff_id', scheduleStaffId);
        fd.append('appointment_date', date);
        fd.append('appointment_time', scheduleTime);
        fetch('book_appointment.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert('Appointment booked successfully.');
                    closeScheduleModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Booking failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }
    </script>
</body>
</html>
<?php 
if (isset($conn)) $conn->close(); 
?>