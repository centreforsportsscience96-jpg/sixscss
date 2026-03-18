<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Interns') {
    header("Location: login.html");
    exit;
}

$today = date('Y-m-d');
if (($_SESSION['intern_attendance_visited_date'] ?? '') !== $today) {
    header("Location: intern_attendance.php");
    exit;
}

$reg_id = (int)($_SESSION['registration_id'] ?? 0);
$user_id = (int)($_SESSION['user_id'] ?? 0);
if ($reg_id <= 0 || $user_id <= 0) {
    header("Location: intern_dashboard.php");
    exit;
}

$profile = [];
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);
if (!$conn->connect_error) {
    $stmt = $conn->prepare("SELECT full_name, email, phone, dob, gender, address, college, course_type, degree_year, state, postal_code FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
    if ($stmt) {
        $stmt->bind_param("i", $reg_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $row = $res->fetch_assoc()) $profile = $row;
        $stmt->close();
    }
    $pr = $conn->prepare("SELECT blood_group FROM user_profiles WHERE user_id = ?");
    if ($pr) {
        $pr->bind_param("i", $user_id);
        $pr->execute();
        $pres = $pr->get_result();
        if ($pres && ($prow = $pres->fetch_assoc()) && !empty($prow['blood_group'])) $profile['blood_group'] = $prow['blood_group'];
        $pr->close();
    }
    $conn->close();
}

$dob_display = '';
if (!empty($profile['dob'])) {
    $t = strtotime($profile['dob']);
    $dob_display = $t ? date('d-m-Y', $t) : $profile['dob'];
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
    <title>Edit Profile | Intern</title>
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
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📋 My Attendance</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">📅 Internship Program</a>
        </nav>
        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
<header class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 border-b border-white/50 p-4 flex justify-between items-center">
            <button id="mobile-menu-btn" class="md:hidden mr-4 text-slate-500 hover:text-[#005af5] focus:outline-none">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
            <div class="flex items-center justify-between flex-1">
            <div class="flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <span class="font-bold">Edit Profile</span>
            </div>
            <a href="intern_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-2xl">
            <h1 class="text-2xl font-bold text-[#0a192f] mb-6">Edit Profile</h1>
            <div id="formMessage" class="hidden mb-4 p-4 rounded-xl text-sm"></div>

            <form id="editForm" class="space-y-6">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6">
                    <h2 class="text-lg font-bold border-b border-white/50 pb-3 mb-4">Personal Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="full_name" class="block text-sm font-medium text-slate-500 mb-1">Full Name <span class="text-red-400">*</span></label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($profile['full_name'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="Full name" required>
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium text-slate-500 mb-1">Email</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($profile['email'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-slate-500" placeholder="Email" readonly>
                            <p class="text-slate-500 text-xs mt-1">Email cannot be changed</p>
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-slate-500 mb-1">Phone Number</label>
                            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="Phone">
                        </div>
                        <div>
                            <label for="dob" class="block text-sm font-medium text-slate-500 mb-1">Date of Birth</label>
                            <input type="text" id="dob" name="dob" value="<?php echo htmlspecialchars($dob_display); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="dd-mm-yyyy">
                        </div>
                        <div>
                            <label for="gender" class="block text-sm font-medium text-slate-500 mb-1">Gender</label>
                            <select id="gender" name="gender" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500">
                                <option value="">Select Gender</option>
                                <option value="Male" <?php echo (isset($profile['gender']) && $profile['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo (isset($profile['gender']) && $profile['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                                <option value="Other" <?php echo (isset($profile['gender']) && $profile['gender'] === 'Other') ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                        <div>
                            <label for="blood_group" class="block text-sm font-medium text-slate-500 mb-1">Blood Group</label>
                            <select id="blood_group" name="blood_group" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500">
                                <option value="">Select Blood Group</option>
                                <?php $bgs = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']; foreach ($bgs as $bg): ?>
                                <option value="<?php echo htmlspecialchars($bg); ?>" <?php echo (isset($profile['blood_group']) && $profile['blood_group'] === $bg) ? 'selected' : ''; ?>><?php echo $bg; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="address" class="block text-sm font-medium text-slate-500 mb-1">Address</label>
                        <textarea id="address" name="address" rows="3" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500 resize-y" placeholder="Enter your full address"><?php echo htmlspecialchars($profile['address'] ?? ''); ?></textarea>
                    </div>
                    <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="state" class="block text-sm font-medium text-slate-500 mb-1">State</label>
                            <input type="text" id="state" name="state" value="<?php echo htmlspecialchars($profile['state'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="State">
                        </div>
                        <div>
                            <label for="postal_code" class="block text-sm font-medium text-slate-500 mb-1">Postal Code</label>
                            <input type="text" id="postal_code" name="postal_code" value="<?php echo htmlspecialchars($profile['postal_code'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="Postal code">
                        </div>
                    </div>
                    <div class="mt-4 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div class="md:col-span-2">
                            <label for="college" class="block text-sm font-medium text-slate-500 mb-1">College</label>
                            <input type="text" id="college" name="college" value="<?php echo htmlspecialchars($profile['college'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="College name">
                        </div>
                        <div>
                            <label for="course_type" class="block text-sm font-medium text-slate-500 mb-1">Course / Course Type</label>
                            <input type="text" id="course_type" name="course_type" value="<?php echo htmlspecialchars($profile['course_type'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="e.g. BPT, MPT">
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="degree_year" class="block text-sm font-medium text-slate-500 mb-1">Degree Year</label>
                        <input type="text" id="degree_year" name="degree_year" value="<?php echo htmlspecialchars($profile['degree_year'] ?? ''); ?>" class="w-full max-w-xs px-4 py-2.5 bg-gray-700 border border-slate-200 rounded-lg text-white placeholder-slate-400 focus:ring-2 focus:ring-yellow-500 focus:border-yellow-500" placeholder="e.g. 2nd year">
                    </div>
                </div>

                <button type="submit" id="btnSave" class="w-full sm:w-auto px-8 py-3 bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-bold rounded-xl transition">
                    Save changes
                </button>
            </form>
        </div>
    </main>

    <script>
    (function() {
        var form = document.getElementById('editForm');
        if (!form) return;
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = document.getElementById('btnSave');
            var msg = document.getElementById('formMessage');
            msg.classList.add('hidden');
            if (btn) { btn.disabled = true; btn.textContent = 'Saving…'; }

            var fd = new FormData();
            fd.append('full_name', document.getElementById('full_name').value.trim());
            fd.append('email', document.getElementById('email').value.trim());
            fd.append('phone', document.getElementById('phone').value.trim());
            fd.append('dob', document.getElementById('dob').value.trim());
            fd.append('gender', document.getElementById('gender').value);
            fd.append('blood_group', document.getElementById('blood_group').value);
            fd.append('address', document.getElementById('address').value.trim());
            fd.append('state', document.getElementById('state').value.trim());
            fd.append('postal_code', document.getElementById('postal_code').value.trim());
            fd.append('college', document.getElementById('college').value.trim());
            fd.append('course_type', document.getElementById('course_type').value.trim());
            fd.append('degree_year', document.getElementById('degree_year').value.trim());
            fd.append('date_of_joining', '');
            fd.append('emergency_contact_name', '');
            fd.append('emergency_contact_phone', '');
            fd.append('qualifications', '');
            fd.append('specialization', '');
            fd.append('years_experience', '');
            fd.append('professional_aim', '');

            fetch('save_my_profile.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    if (d.ok) {
                        msg.className = 'mb-4 p-4 rounded-xl text-sm bg-green-900/30 border border-green-600/50 text-green-300';
                        msg.textContent = d.message || 'Profile saved successfully.';
                        msg.classList.remove('hidden');
                        setTimeout(function() { window.location.href = 'intern_dashboard.php'; }, 1500);
                    } else {
                        msg.className = 'mb-4 p-4 rounded-xl text-sm bg-red-900/30 border border-red-600/50 text-red-300';
                        msg.textContent = d.message || 'Failed to save.';
                        msg.classList.remove('hidden');
                        if (btn) { btn.disabled = false; btn.textContent = 'Save changes'; }
                    }
                })
                .catch(function() {
                    msg.className = 'mb-4 p-4 rounded-xl text-sm bg-red-900/30 border border-red-600/50 text-red-300';
                    msg.textContent = 'Network error. Please try again.';
                    msg.classList.remove('hidden');
                    if (btn) { btn.disabled = false; btn.textContent = 'Save changes'; }
                });
        });
    })();
    </script>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>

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

