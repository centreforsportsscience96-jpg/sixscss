<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

// First time today: redirect to My Attendance; after they visit that page they can access the full dashboard
$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header("Location: intern_attendance.php");
    exit;
}

$reg_id = (int) ($_SESSION['registration_id'] ?? 0);
$registration = null;

if ($reg_id) {
    $servername = "localhost";
    $username = "ilitmysport_admin";
    $password = "CSSsixs@123";
    $dbname = "ilitmysport_sportdb";

    $conn = new mysqli($servername, $username, $password, $dbname);
    if (!$conn->connect_error) {
        $cr_idcard = $conn->query("SHOW COLUMNS FROM registrations LIKE 'id_card_path'");
        if ($cr_idcard && $cr_idcard->num_rows === 0) {
            $conn->query("ALTER TABLE registrations ADD COLUMN id_card_path VARCHAR(500) NULL DEFAULT NULL");
        }
        $stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
        if ($stmt) {
            $stmt->bind_param("i", $reg_id);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res) {
                    $registration = $res->fetch_assoc();
                }
            }
            $stmt->close();
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Intern Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">
    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 bg-yellow-600/20 border border-yellow-500/50 text-yellow-400 rounded-lg font-medium transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="intern_rules.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📜 Rules &amp; Regulations</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Internship Program</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-4 flex justify-between items-center">
            <div class="flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <span class="font-bold">Centre for Sports Science</span>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-4xl">
        <div class="flex items-center gap-3 mb-6">
            <div class="w-12 h-12 rounded-full bg-yellow-500/20 flex items-center justify-center text-yellow-400 text-2xl">🎓</div>
            <div>
                <h1 class="text-2xl font-bold text-white">Intern Dashboard</h1>
                <p class="text-gray-400 text-sm">Your learning &amp; reports workspace</p>
            </div>
        </div>

        <?php if ($registration):
            $r = $registration;
            $batch_display = (isset($r['batch_number']) && $r['batch_number'] !== null && $r['batch_number'] !== '') ? 'Batch ' . (int)$r['batch_number'] : '—';
        ?>
                <div class="max-w-4xl space-y-6">
                    <?php
                    $reg_date = isset($r['reg_date']) ? $r['reg_date'] : null;
                    $valid_till = $reg_date ? date('M j, Y', strtotime($reg_date . ' +30 days')) : '—';
                    ?>
                    <div id="internProfileCard" class="bg-gray-800 border border-gray-700 rounded-2xl p-6 flex flex-col md:flex-row items-center gap-6">
                        <div class="w-20 h-20 rounded-full bg-yellow-600/20 border-2 border-yellow-500/50 flex items-center justify-center text-2xl font-bold text-yellow-400 overflow-hidden flex-shrink-0 relative">
                            <?php
                            $id_photo = trim($r['photo_path'] ?? '');
                            $id_photo_url = $id_photo ? htmlspecialchars($id_photo, ENT_QUOTES, 'UTF-8') : '';
                            $id_initial = strtoupper(substr($r['full_name'] ?? '?', 0, 1));
                            if ($id_photo_url): ?>
                            <img src="<?php echo $id_photo_url; ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; var f=document.getElementById('internDashPhotoFallback'); if(f) f.style.display='flex';">
                            <span id="internDashPhotoFallback" class="absolute inset-0 rounded-full bg-yellow-600/20 flex items-center justify-center text-2xl font-bold text-yellow-400" style="display:none;"><?php echo $id_initial; ?></span>
                            <?php else: ?>
                            <span><?php echo $id_initial; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <p class="text-white font-bold text-sm uppercase tracking-wide mb-1">CENTRE FOR SPORTS SCIENCE</p>
                            <h2 class="text-xl font-bold text-white"><?php echo htmlspecialchars($r['full_name'] ?? '—'); ?></h2>
                            <p class="text-yellow-400 font-medium mt-1"><?php echo htmlspecialchars($batch_display); ?></p>
                            <p class="text-gray-500 text-sm mt-1"><?php echo htmlspecialchars($r['batch_code'] ?? '—'); ?> · Registered <?php echo $reg_date ? date('M j, Y', strtotime($reg_date)) : '—'; ?></p>
                            <p class="text-gray-400 text-xs mt-1">Valid till <?php echo $valid_till; ?> (30 days from registration)</p>
                            <div id="profileCardButtons" class="flex flex-wrap gap-2 mt-3">
                                <a href="intern_edit_profile.php" class="inline-block px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white text-sm font-medium rounded-lg transition">Edit profile</a>
                                <button type="button" id="downloadProfileCardBtn" class="inline-block px-4 py-2 bg-yellow-600 hover:bg-yellow-500 text-gray-900 text-sm font-medium rounded-lg transition">Download card</button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Personal Details</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Date of Birth</dt><dd class="text-white"><?php echo !empty($r['dob']) ? date('M j, Y', strtotime($r['dob'])) : '&#8212;'; ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Gender</dt><dd class="text-white"><?php echo htmlspecialchars($r['gender'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Phone</dt><dd class="text-white"><?php echo htmlspecialchars($r['phone'] ?? '&#8212;'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Email</dt><dd class="text-white"><?php echo htmlspecialchars($r['email'] ?? '—'); ?></dd></div>
                                <div class="border-b border-gray-700/50 pb-2">
                                    <dt class="text-gray-500 mb-1">Address</dt>
                                    <dd class="text-white"><?php echo nl2br(htmlspecialchars($r['address'] ?? '—')); ?></dd>
                                    <?php if (!empty($r['state']) || !empty($r['postal_code'])): ?>
                                    <dd class="text-gray-400 text-xs mt-1"><?php echo htmlspecialchars(trim(($r['state'] ?? '') . ' ' . ($r['postal_code'] ?? ''))); ?></dd>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($r['aadhaar_number'])): $aad = preg_replace('/\D/', '', $r['aadhaar_number']); ?>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Aadhaar</dt><dd class="text-white">XXXX XXXX <?php echo htmlspecialchars(substr($aad, -4)); ?></dd></div>
                                <?php endif; ?>
                            </dl>
                        </div>

                        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Academic &amp; Internship</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">College</dt><dd class="text-white text-right"><?php echo htmlspecialchars($r['college'] ?? '&#8212;'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Course</dt><dd class="text-white"><?php echo htmlspecialchars($r['course_type'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Degree Year</dt><dd class="text-white"><?php echo htmlspecialchars($r['degree_year'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Batch</dt><dd class="text-yellow-400 font-medium"><?php echo htmlspecialchars($batch_display); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Batch code</dt><dd class="text-white font-mono text-xs"><?php echo htmlspecialchars($r['batch_code'] ?? '&#8212;'); ?></dd></div>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">Mode of Payment</dt><dd class="text-white"><?php echo htmlspecialchars($r['payment_mode'] ?? '—'); ?></dd></div>
                                <?php if (!empty($r['utr_no']) && ($r['payment_mode'] ?? '') === 'Online payment'): ?>
                                <div class="flex justify-between border-b border-gray-700/50 pb-2"><dt class="text-gray-500">UTR No.</dt><dd class="text-white font-mono"><?php echo htmlspecialchars($r['utr_no']); ?></dd></div>
                                <?php endif; ?>
                                <div class="pt-2 border-t border-gray-700">
                                    <dt class="text-gray-500 mb-2">Internship Coordinator</dt>
                                    <dd class="text-white"><?php echo htmlspecialchars($r['coord_name'] ?? '—'); ?></dd>
                                    <?php if (!empty($r['coord_phone']) || !empty($r['coord_email'])): ?>
                                    <dd class="text-gray-400 text-xs mt-1"><?php echo htmlspecialchars($r['coord_phone'] ?? ''); ?> <?php echo !empty($r['coord_phone']) && !empty($r['coord_email']) ? '&middot;' : ''; ?> <?php echo htmlspecialchars($r['coord_email'] ?? ''); ?></dd>
                                    <?php endif; ?>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-gray-700 pb-3 mb-4">Documents</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between items-center"><dt class="text-gray-500">Photo</dt><dd class="text-white flex items-center gap-2"><?php
                            if (!empty($r['photo_path'])) {
                                $id_pv = htmlspecialchars($r['photo_path'], ENT_QUOTES);
                                $id_pv_initial = htmlspecialchars(strtoupper(substr($r['full_name'] ?? '?', 0, 1)));
                                echo "<a href='" . $id_pv . "' target='_blank' class='flex items-center gap-2'><span class='relative w-12 h-12 rounded-full bg-gray-700 border border-gray-600 overflow-hidden flex-shrink-0'><img src='" . $id_pv . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-lg font-bold text-gray-400' style='display:none'>" . $id_pv_initial . "</span></span><span>" . htmlspecialchars(basename($r['photo_path'])) . "</span></a>";
                            } else {
                                echo '—';
                            }
                            ?></dd></div>
                            <?php
                            $id_card_path = trim($r['id_card_path'] ?? '');
                            if (!empty($id_card_path)):
                            ?>
                            <div class="flex justify-between items-center border-t border-gray-700/50 pt-2"><dt class="text-gray-500">ID Card</dt><dd class="text-white flex items-center gap-2">
                                <a href="<?php echo htmlspecialchars($id_card_path); ?>" download class="inline-flex items-center gap-1 px-3 py-1.5 bg-yellow-600/30 hover:bg-yellow-600/50 text-yellow-400 rounded-lg text-sm font-medium transition">Download ID card</a>
                            </dd></div>
                            <?php endif; ?>
                            <div class="flex justify-between border-t border-gray-700/50 pt-2"><dt class="text-gray-500">NOC</dt><dd class="text-white"><?php echo !empty($r['noc_path']) ? basename($r['noc_path']) : (!empty($r['noc_brought']) ? 'Brought along' : '—'); ?></dd></div>
                        </dl>
                        <div class="mt-4 pt-4 border-t border-gray-700">
                            <a href="intern_upload_documents.php" class="inline-flex items-center gap-2 px-4 py-2.5 bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-medium rounded-lg transition text-sm">📄 Upload Documents</a>
                        </div>
                    </div>
                </div>
        <?php else: ?>
        <div class="bg-gray-800 border border-gray-700 rounded-2xl p-8 text-center text-gray-400">
            <p>Your registration details could not be loaded. Please contact the Front Desk.</p>
        </div>
        <?php endif; ?>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var btn = document.getElementById('downloadProfileCardBtn');
    var card = document.getElementById('internProfileCard');
    var buttonsWrap = document.getElementById('profileCardButtons');
    if (btn && card && buttonsWrap) {
        btn.addEventListener('click', function() {
            btn.disabled = true;
            btn.textContent = 'Generating…';
            var origDisplay = buttonsWrap.style.display;
            buttonsWrap.style.display = 'none';
            html2canvas(card, { scale: 2, useCORS: true, logging: false }).then(function(canvas) {
                buttonsWrap.style.display = origDisplay || '';
                var link = document.createElement('a');
                link.download = 'intern-profile-card.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
                btn.disabled = false;
                btn.textContent = 'Download card';
            }).catch(function() {
                buttonsWrap.style.display = origDisplay || '';
                btn.disabled = false;
                btn.textContent = 'Download card';
            });
        });
    }
});
</script>
</body>
</html>
