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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Intern Dashboard - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    
    @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <!-- Mobile Sidebar Backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-[#005af5] text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-[#005af5] font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 bg-blue-100 text-[#005af5] font-semibold rounded-lg font-medium transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white rounded-lg transition">📋 My Attendance</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white rounded-lg transition">📅 Internship Program</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-transparent z-10 relative p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div class="flex items-center gap-2">
                <span class="text-[#005af5] text-2xl">⚡</span>
                <span class="font-bold">Centre for Sports Science</span>
            </div>
            <div class="relative">
                <button type="button" id="notificationBell" class="p-2 rounded-lg text-slate-500 hover:text-[#005af5] hover:bg-white transition relative" aria-label="Notifications">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    <span id="notificationBadge" class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 flex items-center justify-center text-[10px] font-bold text-white bg-red-500 rounded-full hidden">0</span>
                </button>
                <div id="notificationPanel" class="hidden absolute right-0 top-full mt-2 w-[360px] max-h-[420px] bg-white/80 backdrop-blur-2xl border border-white rounded-xl shadow-xl z-50 flex flex-col overflow-hidden">
                    <div class="p-3 border-b border-white/50 flex justify-between items-center">
                        <span class="font-semibold text-[#0a192f]">Notifications</span>
                        <button type="button" id="notificationPanelClose" class="p-1 text-slate-500 hover:text-white">✕</button>
                    </div>
                    <div id="notificationList" class="flex-1 overflow-y-auto p-2 space-y-2 min-h-[120px]">
                        <p id="notificationLoading" class="text-slate-500 text-sm py-4 text-center">Loading…</p>
                        <p id="notificationEmpty" class="text-slate-500 text-sm py-4 text-center hidden">No notifications</p>
                    </div>
                </div>
            </div>
        </div>
</header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-4xl">
        <div class="flex items-center gap-3 mb-6">
            <div class="w-12 h-12 rounded-full bg-[#005af5]/10 flex items-center justify-center text-[#005af5] text-2xl">🎓</div>
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Intern Dashboard</h1>
                <p class="text-slate-500 text-sm">Your learning &amp; reports workspace</p>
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
                    <div id="internProfileCard" class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6 flex flex-col md:flex-row items-center gap-6">
                        <div class="w-20 h-20 rounded-full bg-[#005af5]/20 border-2 border-[#005af5]/50 flex items-center justify-center text-2xl font-bold text-[#005af5] overflow-hidden flex-shrink-0 relative">
                            <?php
                            $id_photo = trim($r['photo_path'] ?? '');
                            $id_photo_url = $id_photo ? htmlspecialchars($id_photo, ENT_QUOTES, 'UTF-8') : '';
                            $id_initial = strtoupper(substr($r['full_name'] ?? '?', 0, 1));
                            if ($id_photo_url): ?>
                            <img src="<?php echo $id_photo_url; ?>" alt="" class="w-full h-full object-cover" onerror="this.style.display='none'; var f=document.getElementById('internDashPhotoFallback'); if(f) f.style.display='flex';">
                            <span id="internDashPhotoFallback" class="absolute inset-0 rounded-full bg-[#005af5]/20 flex items-center justify-center text-2xl font-bold text-[#005af5]" style="display:none;"><?php echo $id_initial; ?></span>
                            <?php else: ?>
                            <span><?php echo $id_initial; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <p class="text-slate-500 font-bold text-sm uppercase tracking-wide mb-1">CENTRE FOR SPORTS SCIENCE</p>
                            <h2 class="text-xl font-bold text-[#0a192f]"><?php echo htmlspecialchars($r['full_name'] ?? '—'); ?></h2>
                            <p class="text-[#005af5] font-medium mt-1"><?php echo htmlspecialchars($batch_display); ?></p>
                            <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($r['batch_code'] ?? '—'); ?> · Registered <?php echo $reg_date ? date('M j, Y', strtotime($reg_date)) : '—'; ?></p>
                            <p class="text-slate-500 text-xs mt-1">Valid till <?php echo $valid_till; ?> (30 days from registration)</p>
                            <div id="profileCardButtons" class="flex flex-wrap gap-2 mt-3">
                                <a href="intern_edit_profile.php" class="inline-block px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white text-sm font-medium rounded-lg transition">Edit profile</a>
                                <button type="button" id="downloadProfileCardBtn" class="inline-block px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-gray-900 text-sm font-medium rounded-lg transition">Download card</button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Personal Details</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Date of Birth</dt><dd class="text-[#0a192f]"><?php echo !empty($r['dob']) ? date('M j, Y', strtotime($r['dob'])) : '&#8212;'; ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Gender</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['gender'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Phone</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['phone'] ?? '&#8212;'); ?></dd></div>
                                <div id="personalDetailsMore" class="hidden space-y-3">
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Email</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['email'] ?? '—'); ?></dd></div>
                                    <div class="border-b border-white/50 pb-2">
                                        <dt class="text-slate-500 mb-1">Address</dt>
                                        <dd class="text-[#0a192f]"><?php echo nl2br(htmlspecialchars($r['address'] ?? '—')); ?></dd>
                                        <?php if (!empty($r['state']) || !empty($r['postal_code'])): ?>
                                        <dd class="text-slate-500 text-xs mt-1"><?php echo htmlspecialchars(trim(($r['state'] ?? '') . ' ' . ($r['postal_code'] ?? ''))); ?></dd>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($r['aadhaar_number'])): $aad = preg_replace('/\D/', '', $r['aadhaar_number']); ?>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Aadhaar</dt><dd class="text-[#0a192f]">XXXX XXXX <?php echo htmlspecialchars(substr($aad, -4)); ?></dd></div>
                                    <?php endif; ?>
                                </div>
                            </dl>
                            <button type="button" id="personalDetailsToggle" class="mt-2 text-[#005af5] hover:text-yellow-300 text-sm font-medium transition">Show more</button>
                        </div>

                        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                            <h3 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Academic &amp; Internship</h3>
                            <dl class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">College</dt><dd class="text-[#0a192f] text-right"><?php echo htmlspecialchars($r['college'] ?? '&#8212;'); ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Course</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['course_type'] ?? '—'); ?></dd></div>
                                <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Degree Year</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['degree_year'] ?? '—'); ?></dd></div>
                                <div id="academicDetailsMore" class="hidden space-y-3">
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Batch</dt><dd class="text-[#005af5] font-medium"><?php echo htmlspecialchars($batch_display); ?></dd></div>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Batch code</dt><dd class="text-[#0a192f] font-mono text-xs"><?php echo htmlspecialchars($r['batch_code'] ?? '&#8212;'); ?></dd></div>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">Mode of Payment</dt><dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['payment_mode'] ?? '—'); ?></dd></div>
                                    <?php if (!empty($r['utr_no']) && ($r['payment_mode'] ?? '') === 'Online payment'): ?>
                                    <div class="flex justify-between border-b border-white/50 pb-2"><dt class="text-slate-500">UTR No.</dt><dd class="text-[#0a192f] font-mono"><?php echo htmlspecialchars($r['utr_no']); ?></dd></div>
                                    <?php endif; ?>
                                    <div class="pt-2 border-t border-white/50">
                                        <dt class="text-slate-500 mb-2">Internship Coordinator</dt>
                                        <dd class="text-[#0a192f]"><?php echo htmlspecialchars($r['coord_name'] ?? '—'); ?></dd>
                                        <?php if (!empty($r['coord_phone']) || !empty($r['coord_email'])): ?>
                                        <dd class="text-slate-500 text-xs mt-1"><?php echo htmlspecialchars($r['coord_phone'] ?? ''); ?> <?php echo !empty($r['coord_phone']) && !empty($r['coord_email']) ? '&middot;' : ''; ?> <?php echo htmlspecialchars($r['coord_email'] ?? ''); ?></dd>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </dl>
                            <button type="button" id="academicDetailsToggle" class="mt-2 text-[#005af5] hover:text-yellow-300 text-sm font-medium transition">Show more</button>
                        </div>
                    </div>

                    <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6">
                        <h3 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Documents</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between items-center"><dt class="text-slate-500">Photo</dt><dd class="text-[#0a192f] flex items-center gap-2"><?php
                            if (!empty($r['photo_path'])) {
                                $id_pv = htmlspecialchars($r['photo_path'], ENT_QUOTES);
                                $id_pv_initial = htmlspecialchars(strtoupper(substr($r['full_name'] ?? '?', 0, 1)));
                                echo "<a href='" . $id_pv . "' target='_blank' class='flex items-center gap-2'><span class='relative w-12 h-12 rounded-full bg-slate-50 border border-slate-300 overflow-hidden flex-shrink-0'><img src='" . $id_pv . "' alt='' class='w-full h-full object-cover' onerror=\"this.style.display='none'; var s=this.nextElementSibling; if(s) s.style.display='flex';\" /><span class='absolute inset-0 rounded-full bg-slate-50 flex items-center justify-center text-lg font-bold text-slate-500' style='display:none'>" . $id_pv_initial . "</span></span><span>" . htmlspecialchars(basename($r['photo_path'])) . "</span></a>";
                            } else {
                                echo '—';
                            }
                            ?></dd></div>
                            <?php
                            $id_card_path = trim($r['id_card_path'] ?? '');
                            if (!empty($id_card_path)):
                            ?>
                            <div class="flex justify-between items-center border-t border-white/50 pt-2"><dt class="text-slate-500">ID Card</dt><dd class="text-[#0a192f] flex items-center gap-2">
                                <a href="<?php echo htmlspecialchars($id_card_path); ?>" download class="inline-flex items-center gap-1 px-3 py-1.5 bg-[#005af5]/30 hover:bg-[#005af5]/50 text-[#005af5] rounded-lg text-sm font-medium transition">Download ID card</a>
                            </dd></div>
                            <?php endif; ?>
                            <div class="flex justify-between border-t border-white/50 pt-2"><dt class="text-slate-500">NOC</dt><dd class="text-[#0a192f]"><?php echo !empty($r['noc_path']) ? basename($r['noc_path']) : (!empty($r['noc_brought']) ? 'Brought along' : '—'); ?></dd></div>
                        </dl>
                        <div class="mt-4 pt-4 border-t border-white/50">
                            <a href="intern_upload_documents.php" class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#005af5] hover:bg-blue-700 text-gray-900 font-medium rounded-lg transition text-sm">📄 Upload Documents</a>
                        </div>
                    </div>
                </div>
        <?php else: ?>
        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8 text-center text-slate-500">
            <p>Your registration details could not be loaded. Please contact the Front Desk.</p>
        </div>
        <?php endif; ?>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>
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

// Show more / Show less for Personal Details and Academic & Internship
(function() {
    var personalMore = document.getElementById('personalDetailsMore');
    var personalBtn = document.getElementById('personalDetailsToggle');
    var academicMore = document.getElementById('academicDetailsMore');
    var academicBtn = document.getElementById('academicDetailsToggle');
    if (personalMore && personalBtn) {
        personalBtn.addEventListener('click', function() {
            var isHidden = personalMore.classList.contains('hidden');
            personalMore.classList.toggle('hidden', !isHidden);
            personalBtn.textContent = isHidden ? 'Show less' : 'Show more';
        });
    }
    if (academicMore && academicBtn) {
        academicBtn.addEventListener('click', function() {
            var isHidden = academicMore.classList.contains('hidden');
            academicMore.classList.toggle('hidden', !isHidden);
            academicBtn.textContent = isHidden ? 'Show less' : 'Show more';
        });
    }
})();

// Notifications: poll every 30s, show badge, panel with list, mark read on click
(function() {
    var bell = document.getElementById('notificationBell');
    var badge = document.getElementById('notificationBadge');
    var panel = document.getElementById('notificationPanel');
    var listEl = document.getElementById('notificationList');
    var loadingEl = document.getElementById('notificationLoading');
    var emptyEl = document.getElementById('notificationEmpty');
    var closeBtn = document.getElementById('notificationPanelClose');
    if (!bell || !badge || !panel || !listEl) return;

    var cachedMessages = [];
    function fetchNotifications() {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', 'api_get_notifications.php');
        xhr.onload = function() {
            if (xhr.status !== 200) return;
            try {
                var data = JSON.parse(xhr.responseText);
                if (!data.ok) return;
                cachedMessages = data.messages || [];
                var unread = data.unread_count || 0;
                if (unread > 0) {
                    badge.textContent = unread > 99 ? '99+' : unread;
                    badge.classList.remove('hidden');
                    badge.classList.add('animate-pulse');
                } else {
                    badge.classList.add('hidden');
                    badge.classList.remove('animate-pulse');
                }
                renderList();
            } catch (e) {}
        };
        xhr.send();
    }
    function renderList() {
        loadingEl.classList.add('hidden');
        if (cachedMessages.length === 0) {
            emptyEl.classList.remove('hidden');
            listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
            return;
        }
        emptyEl.classList.add('hidden');
        var existing = listEl.querySelectorAll('.notif-item');
        existing.forEach(function(n) { n.remove(); });
        cachedMessages.forEach(function(msg) {
            var isUnread = !msg.read_at;
            var div = document.createElement('div');
            div.className = 'notif-item p-3 rounded-lg border ' + (isUnread ? 'bg-blue-100 border-blue-500/40' : 'bg-white/80 border-slate-300');
            div.setAttribute('data-id', msg.id);
            var bodyShort = (msg.body || '').replace(/</g, '&lt;').substring(0, 120) + (msg.body && msg.body.length > 120 ? '…' : '');
            var bodyFull = (msg.body || '').replace(/</g, '&lt;').replace(/\n/g, '<br>');
            div.innerHTML = '<p class="font-medium text-[#0a192f] text-sm">' + (msg.subject || 'No subject').replace(/</g, '&lt;') + '</p>' +
                '<p class="notif-body-short text-slate-500 text-xs mt-1">' + bodyShort + '</p>' +
                '<p class="notif-body-full text-slate-500 text-xs mt-1 hidden whitespace-pre-wrap">' + bodyFull + '</p>' +
                '<p class="text-slate-500 text-xs mt-1">' + (msg.sender_name || '').replace(/</g, '&lt;') + ' · ' + (msg.created_at || '').replace(/</g, '&lt;') + '</p>';
            div.style.cursor = 'pointer';
            div.addEventListener('click', function() {
                markRead(msg.id);
                div.classList.remove('bg-blue-100', 'border-blue-500/40');
                div.classList.add('bg-white/80', 'border-slate-300');
                var shortP = div.querySelector('.notif-body-short');
                var fullP = div.querySelector('.notif-body-full');
                if (shortP && fullP) { shortP.classList.add('hidden'); fullP.classList.remove('hidden'); }
                msg.read_at = new Date().toISOString().slice(0, 19).replace('T', ' ');
                var b = document.getElementById('notificationBadge');
                var c = parseInt(b.textContent, 10) || 0;
                if (c > 1) b.textContent = c - 1; else { b.classList.add('hidden'); b.classList.remove('animate-pulse'); }
            });
            listEl.appendChild(div);
        });
    }
    function markRead(messageId) {
        var form = new FormData();
        form.append('message_id', messageId);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'api_mark_message_read.php');
        xhr.send(form);
    }
    bell.addEventListener('click', function(e) {
        e.stopPropagation();
        loadingEl.classList.remove('hidden');
        emptyEl.classList.add('hidden');
        listEl.querySelectorAll('.notif-item').forEach(function(n) { n.remove(); });
        fetchNotifications();
        panel.classList.toggle('hidden');
    });
    closeBtn.addEventListener('click', function() { panel.classList.add('hidden'); });
    document.addEventListener('click', function(e) {
        if (panel && !panel.classList.contains('hidden') && !panel.contains(e.target) && !bell.contains(e.target)) panel.classList.add('hidden');
    });
    setInterval(fetchNotifications, 30000);
    fetchNotifications();
})();
</script>

    <!-- Mobile Sidebar Toggle Script -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var mobileMenuBtn = document.getElementById('mobile-menu-btn');
            var mobileSidebar = document.getElementById('mobile-sidebar');
            var sidebarBackdrop = document.getElementById('sidebar-backdrop');
            
            if (mobileMenuBtn && mobileSidebar && sidebarBackdrop && !mobileMenuBtn.hasAttribute('data-sidebar-bound')) {
                mobileMenuBtn.setAttribute('data-sidebar-bound', 'true');
                function toggleSidebar() {
                    var isClosed = mobileSidebar.classList.contains('-translate-x-full');
                    if (isClosed) {
                        mobileSidebar.classList.remove('-translate-x-full');
                        sidebarBackdrop.classList.remove('hidden');
                    } else {
                        mobileSidebar.classList.add('-translate-x-full');
                        sidebarBackdrop.classList.add('hidden');
                    }
                }
                
                mobileMenuBtn.addEventListener('click', toggleSidebar);
                sidebarBackdrop.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>




