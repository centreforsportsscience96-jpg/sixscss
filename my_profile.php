<?php
require_once __DIR__ . '/includes/session_init.php';

if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$role = $_SESSION['role'] ?? '';
$user_id = (int)($_SESSION['user_id'] ?? 0);
$reg_id = (int)($_SESSION['registration_id'] ?? 0);

if ($role === 'Interns') {
    header('Location: intern_dashboard.php');
    exit;
}
$profile = [];
$dashboard_url = 'login.html';
$display_name = '';
$photo_path = '';
$role_label = $role;
$can_edit = ($user_id > 0 && $role !== 'Coach');
$registration_id_for_view = 0;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";
$conn = new mysqli($servername, $username, $password, $dbname);

$conn->query("CREATE TABLE IF NOT EXISTS user_profiles (
    user_id INT PRIMARY KEY,
    full_name VARCHAR(255) NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(50) NULL,
    dob DATE NULL,
    date_of_joining DATE NULL,
    gender VARCHAR(20) NULL,
    blood_group VARCHAR(10) NULL,
    address TEXT NULL,
    emergency_contact_name VARCHAR(255) NULL,
    emergency_contact_phone VARCHAR(50) NULL,
    qualifications VARCHAR(255) NULL,
    specialization VARCHAR(255) NULL,
    years_experience VARCHAR(100) NULL,
    professional_aim TEXT NULL,
    photo_path VARCHAR(500) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)");

// Check and add aadhaar_number and pan_number columns if they do not exist
if (!$conn->connect_error) {
    $check_aadhaar = $conn->query("SHOW COLUMNS FROM user_profiles LIKE 'aadhaar_number'");
    if ($check_aadhaar && $check_aadhaar->num_rows == 0) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN aadhaar_number VARCHAR(50) NULL");
    }
    $check_pan = $conn->query("SHOW COLUMNS FROM user_profiles LIKE 'pan_number'");
    if ($check_pan && $check_pan->num_rows == 0) {
        $conn->query("ALTER TABLE user_profiles ADD COLUMN pan_number VARCHAR(50) NULL");
    }
}

if (!$conn->connect_error && $user_id > 0) {
    $pr = $conn->prepare("SELECT full_name, email, phone, dob, date_of_joining, gender, blood_group, address, emergency_contact_name, emergency_contact_phone, qualifications, specialization, years_experience, professional_aim, photo_path, aadhaar_number, pan_number FROM user_profiles WHERE user_id = ?");
    if ($pr) {
        $pr->bind_param("i", $user_id);
        $pr->execute();
        $res = $pr->get_result();
        if ($res && $res->num_rows > 0) {
            $profile = array_merge($profile, $res->fetch_assoc());
        }
        $pr->close();
    }
}

if ($conn->connect_error) {
    $conn = null;
} else {
    if (in_array($role, ['Super Admin', 'Director'], true)) {
        $dashboard_url = 'super_admin_dashboard.php';
        $display_name = $role === 'Director' ? 'Director' : 'Super Admin';
        if ($user_id > 0) {
            $stmt = $conn->prepare("SELECT id, username, role, created_at FROM users WHERE id = ? AND role = ?");
            if ($stmt) {
                $stmt->bind_param("is", $user_id, $role);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $profile = array_merge($profile, $res->fetch_assoc());
                    $display_name = !empty($profile['full_name']) ? $profile['full_name'] : ($profile['username'] ?: $display_name);
                }
                $stmt->close();
            }
        }
        if ($role === 'Director') {
            $profile['email'] = 'antonychacko@css.com';
        }
    } elseif ($role === 'Admin') {
        $dashboard_url = 'admin_dashboard.php';
        $display_name = 'Admin';
        if ($user_id > 0) {
            $stmt = $conn->prepare("SELECT id, username, role, created_at FROM users WHERE id = ? AND role = ?");
            if ($stmt) {
                $stmt->bind_param("is", $user_id, $role);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $profile = array_merge($profile, $res->fetch_assoc());
                    $display_name = !empty($profile['full_name']) ? $profile['full_name'] : ($profile['username'] ?: $display_name);
                }
                $stmt->close();
            }
        }
    } elseif ($role === 'IT Support') {
        $dashboard_url = 'it_main_dashboard.php';
        $display_name = 'IT Support';
        if ($user_id > 0) {
            $stmt = $conn->prepare("SELECT id, username, role, created_at FROM users WHERE id = ? AND role = ?");
            if ($stmt) {
                $stmt->bind_param("is", $user_id, $role);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $profile = array_merge($profile, $res->fetch_assoc());
                    $display_name = !empty($profile['full_name']) ? $profile['full_name'] : ($profile['username'] ?: $display_name);
                }
                $stmt->close();
            }
        }

    } elseif (rbac_user_is_specialist_equivalent($role)) {
        $dashboard_url = $role === 'Centre Head' ? 'centre_head_dashboard.php' : 'specialist_dashboard.php';
        $display_name = '';
        $profile['is_hod'] = false;
        if ($user_id > 0) {
            $has_dept = $conn->query("SHOW COLUMNS FROM users LIKE 'department_id'")->num_rows > 0;
            $has_hod = $conn->query("SHOW COLUMNS FROM users LIKE 'is_hod'")->num_rows > 0;
            $cols = "id, username, full_name, role, created_at";
            if ($has_dept) $cols .= ", department_id";
            if ($has_hod) $cols .= ", is_hod";
            $stmt = $conn->prepare("SELECT $cols FROM users WHERE id = ? AND role = ?");
            if ($stmt) {
                $stmt->bind_param("is", $user_id, $role);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $profile = array_merge($profile, $res->fetch_assoc());
                    $display_name = !empty($profile['full_name']) ? $profile['full_name'] : ($profile['username'] ?: '');
                    if (!empty($profile['department_id'])) {
                        $d = $conn->query("SELECT name FROM departments WHERE id = " . (int)$profile['department_id'] . " LIMIT 1");
                        if ($d && $d->num_rows > 0) {
                            $profile['department_name'] = $d->fetch_assoc()['name'];
                        }
                    }
                    if (!empty($profile['is_hod'])) $profile['is_hod'] = true;
                }
                $stmt->close();
            }
        }
        if (empty($display_name) || strtolower($display_name) === 'specialist' || strpos($display_name, '@') !== false) {
            $stf_res = $conn->query("SELECT full_name FROM staff WHERE user_id = " . (int)$user_id . " LIMIT 1");
            if ($stf_res && ($stf_row = $stf_res->fetch_assoc())) {
                $sfn = trim((string)($stf_row['full_name'] ?? ''));
                if ($sfn !== '' && strpos($sfn, '@') === false) {
                    $display_name = $sfn;
                    $profile['full_name'] = $sfn;
                }
            }
        }
        if (empty($display_name) || strtolower($display_name) === 'specialist') {
            if (!empty($_SESSION['full_name'])) {
                $display_name = $_SESSION['full_name'];
            } elseif (!empty($profile['username'])) {
                $parts = explode('@', $profile['username']);
                $display_name = ucwords(str_replace(['.', '_', '-'], ' ', $parts[0]));
            } else {
                $display_name = 'Specialist';
            }
        }
    } elseif ($role === 'Interns') {
        $dashboard_url = 'intern_dashboard.php';
        $role_label = 'Intern';
        if ($user_id > 0) {
            $has_reg = $conn->query("SHOW COLUMNS FROM users LIKE 'registration_id'")->num_rows > 0;
            $stmt = $conn->prepare("SELECT id, username, role, created_at" . ($has_reg ? ", registration_id" : "") . " FROM users WHERE id = ? AND role = ?");
            if ($stmt) {
                $stmt->bind_param("is", $user_id, $role);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && $res->num_rows > 0) {
                    $u = $res->fetch_assoc();
                    $profile = array_merge($profile, $u);
                    $rid = $has_reg && !empty($u['registration_id']) ? (int)$u['registration_id'] : $reg_id;
                    if ($rid > 0) {
                        $registration_id_for_view = $rid;
                        $r = $conn->prepare("SELECT full_name, email, phone, dob, gender, address, college, batch_code, batch_number, photo_path FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern'");
                        if ($r) {
                            $r->bind_param("i", $rid);
                            $r->execute();
                            $rres = $r->get_result();
                            if ($rres && $rres->num_rows > 0) {
                                $reg = $rres->fetch_assoc();
                                if (empty($profile['full_name'])) $profile['full_name'] = $reg['full_name'] ?? '';
                                if (empty($profile['email'])) $profile['email'] = $reg['email'] ?? '';
                                if (empty($profile['phone'])) $profile['phone'] = $reg['phone'] ?? '';
                                if (empty($profile['dob'])) $profile['dob'] = $reg['dob'] ?? '';
                                if (empty($profile['gender'])) $profile['gender'] = $reg['gender'] ?? '';
                                if (empty($profile['address'])) $profile['address'] = $reg['address'] ?? '';
                                if (empty($profile['photo_path'])) $photo_path = trim($reg['photo_path'] ?? '');
                                $profile['college'] = $reg['college'] ?? '';
                                $profile['batch_code'] = $reg['batch_code'] ?? '';
                                $profile['batch_number'] = $reg['batch_number'] ?? '';
                                $display_name = $profile['full_name'] ?: $profile['username'] ?: 'Intern';
                            }
                            $r->close();
                        }
                    }
                    if ($display_name === '' || $display_name === 'Intern') $display_name = $profile['username'] ?: 'Intern';
                    if (!empty($profile['photo_path'])) $photo_path = $profile['photo_path'];
                }
                $stmt->close();
            }
        }
    } elseif ($role === 'Coach') {
        $dashboard_url = 'coach_dashboard.php';
        $role_label = 'Coach / College / Company';
        $profile['email'] = $_SESSION['coach_email'] ?? '';
        $profile['login_type'] = $_SESSION['coach_login_type'] ?? 'coach';
        $display_name = $profile['email'] ?: 'Coach';
    }

    if ($registration_id_for_view <= 0 && isset($_SESSION['registration_id']) && (int)$_SESSION['registration_id'] > 0) {
        $registration_id_for_view = (int)$_SESSION['registration_id'];
    }
    if (!empty($profile['photo_path'])) $photo_path = $profile['photo_path'];

    // Internship coordinator check for Admin sidebar
    $admin_has_internship_coordinator = false;
    if (rbac_user_is_admin_equivalent($role) && $user_id > 0) {
        $ap = $conn->query("SELECT 1 FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $user_id . " AND p.name = 'internship_coordinator' LIMIT 1");
        if ($ap && $ap->num_rows > 0) $admin_has_internship_coordinator = true;
    }


}

$dob_display = '';
if (!empty($profile['dob'])) {
    $t = strtotime($profile['dob']);
    $dob_display = $t ? date('d-m-Y', $t) : $profile['dob'];
}
$doj_display = '';
if (!empty($profile['date_of_joining'])) {
    $t = strtotime($profile['date_of_joining']);
    $doj_display = $t ? date('d-m-Y', $t) : $profile['date_of_joining'];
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
    <title>My Profile - Sports Science Engine</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased <?php echo (rbac_user_is_admin_equivalent($role) || $role === 'IT Support' || rbac_user_is_specialist_equivalent($role) || in_array($role, ['Super Admin', 'Director'], true)) ? 'flex h-screen overflow-hidden' : 'min-h-screen flex flex-col'; ?> relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php if (rbac_user_is_admin_equivalent($role)): ?>
    <?php $nav_active = 'profile'; include __DIR__ . '/includes/admin_sidebar.php'; ?>
    <?php else: ?>
    <!-- Super Admin Sidebar -->
    <?php if ($role === 'Director'): ?>
    <?php
    $nav_active = 'profile';
    require __DIR__ . '/includes/director_sidebar.php';
    ?>
    <?php elseif ($role === 'Super Admin'): ?>
    <?php
    $nav_active = 'profile';
    require __DIR__ . '/includes/super_admin_sidebar.php';
    ?>
    <?php elseif ($role === 'IT Support'): ?>
    <?php
    $nav_active = 'profile';
    $it_nav_active = '';
    $it_on_dashboard = false;
    require __DIR__ . '/includes/it_sidebar.php';
    ?>
    <!-- Specialist Sidebar -->
    <?php elseif ($role === 'Centre Head'): ?>
    <?php
    $nav_active = 'profile';
    require __DIR__ . '/includes/centre_head_context_sidebar.php';
    ?>
    <!-- Specialist Sidebar -->
    <?php elseif (rbac_user_is_specialist_equivalent($role)): ?>
    <?php
    $can_mentor = false;
    $has_internship_coordinator_permission = false;
    if ($user_id > 0) {
        $conn_perm = new mysqli($servername, $username, $password, $dbname);
        if (!$conn_perm->connect_error) {
            $perm_res = $conn_perm->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = $user_id");
            if ($perm_res) {
                while ($row_p = $perm_res->fetch_assoc()) {
                    if ($row_p['name'] === 'mentor') $can_mentor = true;
                    if ($row_p['name'] === 'internship_coordinator') $has_internship_coordinator_permission = true;
                }
            }
            $conn_perm->close();
        }
    }
    ?>
    <!-- Specialist Sidebar Include -->
    <?php
    $nav_active = 'profile';
    require __DIR__ . '/includes/specialist_sidebar.php';
    ?>
    <?php else: ?>
    <header class="bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 shrink-0">
        <div class="max-w-5xl mx-auto px-4 py-3 flex items-center justify-between">
            <div class="flex items-center gap-4">
                <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="text-slate-500 hover:text-[#005af5] text-sm font-medium flex items-center gap-1 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    Back to Dashboard
                </a>
                <span class="text-gray-400">|</span>
                <span class="text-blue-500 font-bold text-lg">&#9889; CSS</span>
            </div>
            <span class="text-xs text-slate-500 uppercase tracking-wider font-semibold">Profile</span>
        </div>
    </header>
    <?php endif; ?>
    <?php endif; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <!-- Header -->
        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-10 relative px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">My Profile</h1>
                        <?php if (!empty($specialist_display_dept_name)): ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100">
                                🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Manage your account &amp; personal information</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="<?php echo htmlspecialchars($dashboard_url); ?>" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-4 py-2 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2">&#8592; Workspace</a>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto py-8 px-4 md:p-8 custom-scrollbar">
            <div class="max-w-3xl mx-auto">

            <?php if ($role === 'Coach'): ?>
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl border border-white/50 p-6 mb-6">
                    <p class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($display_name); ?></p>
                    <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($role_label); ?> — <?php echo $profile['login_type'] === 'coordinator' ? 'Internship Coordinator' : 'Coach / Trainer'; ?></p>
                    <p class="text-slate-500 text-sm mt-2">Email: <?php echo htmlspecialchars($profile['email'] ?? ''); ?></p>
                    <p class="text-slate-500 text-xs mt-4">Profile editing is not available for this account type.</p>
                </div>
            <?php else: ?>

            <form id="profileForm" action="save_my_profile.php" method="POST" enctype="multipart/form-data" class="space-y-6">
                <div id="formMessage" class="hidden p-4 rounded-xl text-sm"></div>

                <!-- Profile Image -->
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl border border-white/50 p-6">
                    <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-3 mb-4">Profile Image</h2>
                    <div class="flex flex-col sm:flex-row gap-6 items-start">
                        <div class="shrink-0">
                            <?php
                            $img_src = '';
                            if ($photo_path) {
                                if (file_exists($photo_path)) $img_src = $photo_path;
                                elseif (file_exists(__DIR__ . '/' . $photo_path)) $img_src = $photo_path;
                                else $img_src = $photo_path;
                            }
                            ?>
                            <?php if ($img_src): ?>
                                <img id="profileImgPreview" src="<?php echo htmlspecialchars($img_src); ?>" alt="Profile" class="w-28 h-28 rounded-full object-cover border-2 border-slate-200">
                            <?php else: ?>
                                <div id="profileImgPreview" class="w-28 h-28 rounded-full bg-slate-100 flex items-center justify-center border-2 border-slate-200">
                                    <svg class="w-14 h-14 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1">
                            <p class="text-[#0a192f] font-medium mb-2">Upload Profile Image</p>
                            <input type="file" name="profile_photo" id="profile_photo" accept="image/jpeg,image/png,image/gif" class="block text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-blue-600 file:text-white file:font-medium file:cursor-pointer hover:file:bg-blue-500">
                            <p class="text-slate-500 text-xs mt-2">Recommended: Square image, max 2MB. JPG, PNG, or GIF format.</p>
                        </div>
                    </div>
                </div>

                <!-- Personal Information -->
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl border border-white/50 p-6">
                    <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-3 mb-4">Personal Information</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="full_name" class="block text-sm font-medium text-slate-500 mb-1">Full Name <span class="text-red-400">*</span></label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($profile['full_name'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="Full name" required>
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium text-slate-500 mb-1">Email</label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($profile['email'] ?? $profile['username'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-100 border border-slate-200 rounded-lg text-slate-500" placeholder="Email" readonly>
                            <p class="text-slate-500 text-xs mt-1">Email cannot be changed</p>
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-slate-500 mb-1">Phone Number</label>
                            <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="+91 1234567890">
                        </div>
                        <div>
                            <label for="dob" class="block text-sm font-medium text-slate-500 mb-1">Date of Birth</label>
                            <input type="text" id="dob" name="dob" value="<?php echo htmlspecialchars($dob_display); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="dd-mm-yyyy">
                        </div>
                        <div>
                            <label for="date_of_joining" class="block text-sm font-medium text-slate-500 mb-1">Date of Joining</label>
                            <input type="text" id="date_of_joining" name="date_of_joining" value="<?php echo htmlspecialchars($doj_display); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="dd-mm-yyyy">
                        </div>
                        <div>
                            <label for="gender" class="block text-sm font-medium text-slate-500 mb-1">Gender</label>
                            <select id="gender" name="gender" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]">
                                <option value="">Select Gender</option>
                                <option value="Male" <?php echo (isset($profile['gender']) && $profile['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                                <option value="Female" <?php echo (isset($profile['gender']) && $profile['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                                <option value="Other" <?php echo (isset($profile['gender']) && $profile['gender'] === 'Other') ? 'selected' : ''; ?>>Other</option>
                            </select>
                        </div>
                        <?php if (in_array($role, ['Super Admin', 'IT Support', 'Admin'], true) || rbac_user_is_specialist_equivalent($role)): ?>
                        <div>
                            <label for="aadhaar_number" class="block text-sm font-medium text-slate-500 mb-1">Aadhaar Number</label>
                            <input type="text" id="aadhaar_number" name="aadhaar_number" value="<?php echo htmlspecialchars($profile['aadhaar_number'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="XXXX XXXX XXXX" maxlength="14">
                        </div>
                        <div>
                            <label for="pan_number" class="block text-sm font-medium text-slate-500 mb-1">PAN Number</label>
                            <input type="text" id="pan_number" name="pan_number" value="<?php echo htmlspecialchars($profile['pan_number'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="ABCDE1234F" maxlength="10">
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="mt-4">
                        <label for="blood_group" class="block text-sm font-medium text-slate-500 mb-2">Blood Group</label>
                        <div class="flex flex-wrap gap-2">
                            <?php $bgs = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']; foreach ($bgs as $bg): ?>
                                <button type="button" class="blood-btn px-4 py-2 border rounded-lg text-sm font-medium transition <?php echo (isset($profile['blood_group']) && $profile['blood_group'] === $bg) ? 'bg-blue-600 text-white border-blue-500' : 'border-slate-200 text-slate-500 hover:bg-slate-50'; ?>" data-value="<?php echo htmlspecialchars($bg); ?>"><?php echo $bg; ?></button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="blood_group" id="blood_group" value="<?php echo htmlspecialchars($profile['blood_group'] ?? ''); ?>">
                    </div>
                    <div class="mt-4">
                        <label for="address" class="block text-sm font-medium text-slate-500 mb-1">Address</label>
                        <textarea id="address" name="address" rows="3" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] resize-y" placeholder="Enter your full address"><?php echo htmlspecialchars($profile['address'] ?? ''); ?></textarea>
                    </div>
                </div>

                <!-- Emergency Contact -->
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl border border-white/50 p-6">
                    <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-3 mb-4">Emergency Contact</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="emergency_contact_name" class="block text-sm font-medium text-slate-500 mb-1">Emergency Contact Name</label>
                            <input type="text" id="emergency_contact_name" name="emergency_contact_name" value="<?php echo htmlspecialchars($profile['emergency_contact_name'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="Full name">
                        </div>
                        <div>
                            <label for="emergency_contact_phone" class="block text-sm font-medium text-slate-500 mb-1">Emergency Contact Phone</label>
                            <input type="text" id="emergency_contact_phone" name="emergency_contact_phone" value="<?php echo htmlspecialchars($profile['emergency_contact_phone'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="+91 1234567890">
                        </div>
                    </div>
                </div>

                <!-- Professional Information -->
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl border border-white/50 p-6">
                    <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-3 mb-4">Professional Information</h2>
                    <div class="space-y-4">
                        <?php if (rbac_user_is_specialist_equivalent($role)): ?>
                        <div class="flex flex-wrap items-center gap-2 pb-3 border-b border-white/50">
                            <span class="text-sm font-medium text-slate-500">Role:</span>
                            <span class="text-[#0a192f] font-medium"><?php echo $role === 'Centre Head' ? 'Centre Head' : 'Specialist'; ?></span>
                            <?php if (!empty($profile['is_hod'])): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-black uppercase tracking-wider bg-amber-100 text-amber-900 border border-amber-400 shadow-sm">
                                <svg class="w-3.5 h-3.5 text-amber-700 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                Head of Department
                            </span>
                            <?php if (!empty($profile['department_name'])): ?>
                            <span class="text-slate-500 text-sm">— <?php echo htmlspecialchars($profile['department_name']); ?></span>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <div>
                            <label for="qualifications" class="block text-sm font-medium text-slate-500 mb-1">Qualifications</label>
                            <input type="text" id="qualifications" name="qualifications" value="<?php echo htmlspecialchars($profile['qualifications'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="e.g., BPT, MPT, DPT">
                        </div>
                        <div>
                            <label for="specialization" class="block text-sm font-medium text-slate-500 mb-1">Specialization</label>
                            <input type="text" id="specialization" name="specialization" value="<?php echo htmlspecialchars($profile['specialization'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="e.g., Sports Medicine, Orthopedics">
                        </div>
                        <div>
                            <label for="years_experience" class="block text-sm font-medium text-slate-500 mb-1">Years of Experience</label>
                            <input type="text" id="years_experience" name="years_experience" value="<?php echo htmlspecialchars($profile['years_experience'] ?? ''); ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]" placeholder="e.g., 5 years">
                        </div>
                        <div>
                            <label for="professional_aim" class="block text-sm font-medium text-slate-500 mb-1">Professional Aim</label>
                            <textarea id="professional_aim" name="professional_aim" rows="4" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f] placeholder-slate-400 focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5] resize-y" placeholder="Describe your professional goals and aspirations"><?php echo htmlspecialchars($profile['professional_aim'] ?? ''); ?></textarea>
                        </div>
                    </div>
                </div>

                <!-- Change Password -->
                <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl border border-white/50 p-6">
                    <h2 class="text-lg font-bold text-[#0a192f] border-b border-white/50 pb-3 mb-4 flex items-center justify-between">
                        <span>Change Password</span>
                        <a href="change_my_password.php" class="text-sm font-medium text-blue-400 hover:text-blue-300 flex items-center gap-1 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"></path></svg>
                            Change Password
                        </a>
                    </h2>
                    <p class="text-slate-500 text-sm">Use the link above to open the password update page.</p>
                </div>

                <div class="flex justify-end">
                    <button type="submit" id="btnSave" class="w-full sm:w-auto px-8 py-3 bg-blue-600 hover:bg-blue-500 text-[#0a192f] font-bold rounded-xl flex items-center justify-center gap-2 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                        Save Profile
                    </button>
                </div>
            </form>

            <?php endif; ?>
        </div>
    </main>

    <script>
    (function() {
        var form = document.getElementById('profileForm');
        if (!form) return;

        // Aadhaar format handler (12 digits with space after every 4 digits)
        var aadhaarInput = document.getElementById('aadhaar_number');
        if (aadhaarInput) {
            aadhaarInput.addEventListener('input', function(e) {
                var value = e.target.value.replace(/\D/g, '');
                if (value.length > 12) {
                    value = value.substr(0, 12);
                }
                var formatted = '';
                for (var i = 0; i < value.length; i++) {
                    if (i > 0 && i % 4 === 0) {
                        formatted += ' ';
                    }
                    formatted += value[i];
                }
                e.target.value = formatted;
            });
        }

        // PAN format handler (alphanumeric, auto-uppercase, max 10 characters)
        var panInput = document.getElementById('pan_number');
        if (panInput) {
            panInput.addEventListener('input', function(e) {
                var value = e.target.value.replace(/[^a-zA-Z0-9]/g, '').toUpperCase();
                if (value.length > 10) {
                    value = value.substr(0, 10);
                }
                e.target.value = value;
            });
        }

        var bloodBtns = document.querySelectorAll('.blood-btn');
        var bloodInput = document.getElementById('blood_group');
        bloodBtns.forEach(function(btn) {
            btn.addEventListener('click', function() {
                bloodBtns.forEach(function(b) { b.classList.remove('bg-blue-600', 'text-white', 'border-blue-500'); b.classList.add('border-slate-200', 'text-slate-500'); });
                this.classList.add('bg-blue-600', 'text-white', 'border-blue-500');
                this.classList.remove('border-slate-200', 'text-slate-500');
                bloodInput.value = this.getAttribute('data-value');
            });
        });
        var photoInput = document.getElementById('profile_photo');
        if (photoInput) {
            photoInput.addEventListener('change', function() {
                var file = this.files[0];
                if (!file) return;
                var reader = new FileReader();
                reader.onload = function(e) {
                    var preview = document.getElementById('profileImgPreview');
                    if (preview.tagName === 'IMG') preview.src = e.target.result;
                    else { var img = document.createElement('img'); img.id = 'profileImgPreview'; img.className = 'w-28 h-28 rounded-full object-cover border-2 border-slate-200'; img.src = e.target.result; preview.parentNode.replaceChild(img, preview); }
                };
                reader.readAsDataURL(file);
            });
        }
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn = document.getElementById('btnSave');
            var msg = document.getElementById('formMessage');
            msg.classList.add('hidden');
            btn.disabled = true;
            var fd = new FormData(form);
            fetch('save_my_profile.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    msg.classList.remove('hidden');
                    msg.textContent = d.message || (d.ok ? 'Saved.' : 'Failed.');
                    msg.className = 'p-4 rounded-xl text-sm ' + (d.ok ? 'bg-green-900/30 text-green-400 border border-green-500' : 'bg-red-900/30 text-red-400 border border-red-500');
                    if (d.ok) msg.scrollIntoView({ behavior: 'smooth' });
                    btn.disabled = false;
                })
                .catch(function() {
                    msg.classList.remove('hidden');
                    msg.textContent = 'Request failed.';
                    msg.className = 'p-4 rounded-xl text-sm bg-red-900/30 text-red-400 border border-red-500';
                    btn.disabled = false;
                });
        });
    })();
    </script>

    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
</html>
<?php if (isset($conn)) $conn->close(); ?>

