<?php
require_once __DIR__ . '/includes/session_init.php';

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// SECURITY KICK-OUT
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

// DATABASE CONNECTION
$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

// GET THE PROFILE ID FROM THE URL
$profile_id = $_GET['id'] ?? 0;
$show_counselling_notes = isset($_GET['show_counselling_notes']) && $_GET['show_counselling_notes'] === '1';
$profile_data = null;
$access_denied = false;

if ($profile_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM registrations WHERE id = ?");
    $stmt->bind_param("i", $profile_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $profile_data = $result->fetch_assoc();
        $role = rbac_session_effective_role();
        
        if ($role === 'Coach') {
            $coach_email = $_SESSION['coach_email'] ?? '';
            $pe = strtolower(trim($profile_data['coord_email'] ?? ''));
            $ce = strtolower(trim($profile_data['coach_email'] ?? ''));
            if ($coach_email === '' || ($pe !== $coach_email && $ce !== $coach_email)) {
                $profile_data = null;
                $access_denied = true;
            } elseif (($_SESSION['coach_login_type'] ?? 'coach') === 'coordinator') {
                $sess_col = trim((string)($_SESSION['coordinator_college'] ?? ''));
                if ($sess_col !== '') {
                    $pc = trim((string)($profile_data['college'] ?? ''));
                    if (strcasecmp($pc, $sess_col) !== 0) {
                        $profile_data = null;
                        $access_denied = true;
                    }
                }
            }
        } else {
            // Administrative/Specialist check
            $is_admin = rbac_user_is_admin_equivalent($role);
            $is_specialist = rbac_user_is_specialist_equivalent($role);
            $is_super_admin = in_array($role, ['Super Admin', 'Director', 'IT Support'], true);
            $is_counsellor = ($role === 'Counsellor');
            $is_registrant = isset($_SESSION['registration_id']) && (int) $_SESSION['registration_id'] === (int) $profile_id;

            if (!$is_admin && !$is_specialist && !$is_super_admin && !$is_counsellor && !$is_registrant) {
                $profile_data = null;
                $access_denied = true;
            }
        }
    }
    $stmt->close();
}

// Counselling notes history (Super Admin always, or when specifically requested)
$is_super_admin = isset($_SESSION['role']) && in_array($_SESSION['role'], ['Super Admin', 'Director'], true);
$counselling_notes_list = [];
if (($is_super_admin || $show_counselling_notes) && $profile_id > 0) {
    $cn_check = $conn->query("SHOW TABLES LIKE 'counselling_notes'");
    if ($cn_check && $cn_check->num_rows > 0) {
        $col_ref = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'refer_to_department'");
        if (!$col_ref || $col_ref->num_rows === 0) {
            $conn->query("ALTER TABLE counselling_notes ADD COLUMN refer_to_department VARCHAR(100) NULL AFTER note_text");
        }
        $has_form_data_col = $conn->query("SHOW COLUMNS FROM counselling_notes LIKE 'form_data'");
        $has_form_data = $has_form_data_col && $has_form_data_col->num_rows > 0;
        $select_cols = "id, registration_id, staff_id, note_date, note_text, refer_to_department, created_at";
        if ($has_form_data) {
            $select_cols .= ", form_data";
        }
        $stmt_cn = $conn->prepare("SELECT $select_cols FROM counselling_notes WHERE registration_id = ? ORDER BY note_date DESC, created_at DESC");
        $stmt_cn->bind_param("i", $profile_id);
        $stmt_cn->execute();
        $res_cn = $stmt_cn->get_result();
        while ($row = $res_cn->fetch_assoc()) {
            if ($has_form_data && !empty($row['form_data']) && is_string($row['form_data'])) {
                $decoded = json_decode($row['form_data'], true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $row['form_data'] = $decoded;
                }
            }
            $counselling_notes_list[] = $row;
        }
        $stmt_cn->close();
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
    <title>View Profile - I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: sans-serif;
        }

        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex flex-col h-screen overflow-hidden relative">
    <header
        class="bg-white/90 backdrop-blur-2xl shadow-sm border border-slate-200 border-b border-slate-200 p-4 flex items-center justify-between shadow-md z-10">
        <div class="flex items-center gap-4">
            <button onclick="history.back()"
                class="bg-slate-50 hover:bg-gray-600 text-[#0a192f] hover:text-white px-4 py-2 rounded-lg text-sm font-medium transition flex items-center gap-2 border border-slate-200">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                </svg>
                Back to Dashboard
            </button>
            <div class="text-lg font-bold tracking-wider flex items-center gap-2 border-l border-slate-200 pl-4 ml-2">
                <span class="text-blue-500">⚡</span> Digital Record
            </div>
        </div>
        <div class="text-xs text-slate-500">
            Record ID: #<?php echo str_pad($profile_id, 5, '0', STR_PAD_LEFT); ?>
        </div>
    </header>

    <main class="flex-1 overflow-y-auto p-6 md:p-10">
        <div class="max-w-5xl mx-auto">

            <?php if ($profile_data): ?>

                <?php
                // Set up badge colors and formatting based on category
                $cat = $profile_data['category'];
                $badge_class = "bg-gray-500/20 text-slate-500 border-gray-500/50";
                if ($cat == 'athlete')
                    $badge_class = "bg-blue-500/20 text-blue-400 border-blue-500/50";
                if ($cat == 'special_athlete')
                    $badge_class = "bg-purple-500/20 text-purple-400 border-purple-500/50";
                if ($cat == 'intern')
                    $badge_class = "bg-yellow-500/20 text-yellow-400 border-yellow-500/50";
                if ($cat == 'visitor')
                    $badge_class = "bg-green-500/20 text-green-400 border-green-500/50";

                $display_category = ucwords(str_replace('_', ' ', $cat));
                ?>

                <div
                    class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-xl p-8 mb-8 flex flex-col md:flex-row items-center gap-8 relative overflow-hidden">
                    <div
                        class="absolute top-0 right-0 w-64 h-64 bg-blue-600 rounded-full blur-[100px] opacity-10 pointer-events-none">
                    </div>

                    <div class="w-32 h-32 rounded-full bg-gray-700 border-4 border-slate-200 flex items-center justify-center text-5xl text-slate-500 shadow-inner overflow-hidden flex-shrink-0 relative"
                        id="profilePhotoWrap">
                        <?php
                        $photo_path = trim($profile_data['photo_path'] ?? '');
                        $photo_url = $photo_path ? htmlspecialchars($photo_path, ENT_QUOTES, 'UTF-8') : '';
                        $initial = strtoupper(substr($profile_data['full_name'], 0, 1));
                        if ($photo_url): ?>
                            <img src="<?php echo $photo_url; ?>"
                                alt="<?php echo htmlspecialchars($profile_data['full_name']); ?> profile"
                                class="w-full h-full object-cover" id="profilePhotoImg"
                                onerror="this.style.display='none'; var f=document.getElementById('profilePhotoFallback'); if(f) f.style.display='flex';">
                            <span id="profilePhotoFallback"
                                class="absolute inset-0 rounded-full bg-gray-700 flex items-center justify-center text-5xl text-slate-500"
                                style="display:none;"><?php echo $initial; ?></span>
                        <?php else: ?>
                            <span><?php echo $initial; ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="flex-1 text-center md:text-left">
                        <div class="flex flex-col md:flex-row md:items-center gap-3 mb-2">
                            <h1 class="text-4xl font-extrabold text-[#0a192f]">
                                <?php echo htmlspecialchars($profile_data['full_name']); ?>
                            </h1>
                            <span
                                class="inline-block px-3 py-1 rounded-full text-xs font-bold border uppercase tracking-wider <?php echo $badge_class; ?>">
                                <?php echo $display_category; ?>
                            </span>
                        </div>
                        <p class="text-slate-500 flex items-center justify-center md:justify-start gap-4">
                            <span>📱 <?php echo htmlspecialchars($profile_data['phone']); ?></span>
                            <span>✉️ <?php echo htmlspecialchars($profile_data['email']); ?></span>
                        </p>
                    </div>

                    <div class="text-center md:text-right">
                        <p class="text-xs text-slate-500 uppercase tracking-wider mb-1">Registered On</p>
                        <p
                            class="text-sm font-medium text-white bg-gray-900 px-4 py-2 rounded-lg border border-slate-200">
                            <?php echo date('M j, Y - g:i A', strtotime($profile_data['reg_date'])); ?>
                        </p>
                    </div>
                </div>
                <?php if (isset($_GET['saved']) && $_GET['saved'] == '1'): ?>
                    <div class="mb-6 p-4 bg-green-900/30 border border-green-500/50 rounded-xl text-green-300 text-sm">
                        Assessment and package saved. Counselling marked as completed. Frontdesk can see the Referred to
                        department and notes.</div>
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">

                    <div class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6">
                        <h2 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4 flex items-center gap-2">
                            <span class="text-blue-400">👤</span> Personal Details
                        </h2>
                        <div class="space-y-4">
                            <div class="flex justify-between border-b border-slate-200 pb-2">
                                <span class="text-slate-500 text-sm">Date of Birth</span>
                                <span
                                    class="text-[#0a192f] font-medium"><?php echo date('F j, Y', strtotime($profile_data['dob'])); ?></span>
                            </div>
                            <div class="flex justify-between border-b border-slate-200 pb-2">
                                <span class="text-slate-500 text-sm">Gender</span>
                                <span
                                    class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['gender']); ?></span>
                            </div>
                            <div class="flex flex-col border-b border-slate-200 pb-2">
                                <span class="text-slate-500 text-sm mb-1">Residential Address</span>
                                <span
                                    class="text-[#0a192f] font-medium"><?php echo nl2br(htmlspecialchars($profile_data['address'])); ?></span>
                                <span
                                    class="text-[#0a192f] text-sm mt-1"><?php echo htmlspecialchars($profile_data['state']); ?>,
                                    <?php echo htmlspecialchars($profile_data['postal_code']); ?>
                                    <?php if (!empty($profile_data['city'])): ?>,
                                        <?php echo htmlspecialchars($profile_data['city']); ?>     <?php endif; ?></span>
                            </div>
                            <?php if (!empty($profile_data['city'])): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2">
                                    <span class="text-slate-500 text-sm">City</span>
                                    <span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['city']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6">
                        <h2 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4 flex items-center gap-2">
                            <span class="text-blue-400">🎯</span> Visit Information
                        </h2>

                        <div class="space-y-4">
                            <?php if ($cat == 'athlete' || $cat == 'special_athlete'): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2">
                                    <span class="text-slate-500 text-sm">Primary Purpose</span>
                                    <span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['visit_purpose'] ?? '—'); ?></span>
                                </div>
                                <?php if (!empty($profile_data['sport_type'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Sport</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['sport_type']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['current_role'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Current Role / Position</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['current_role']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($profile_data['dominant_side']) && $profile_data['dominant_side'] !== ''): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Dominant Side</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['dominant_side']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['level'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Level</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['level']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['referred_by'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Referred by</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['referred_by']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['coach_name']) || !empty($profile_data['coach_email'])): ?>
                                    <div class="mt-3 pt-3 border-t border-slate-200">
                                        <p class="text-xs text-slate-500 uppercase tracking-wider mb-1">Coach / Trainer</p>
                                        <?php if (!empty($profile_data['coach_name'])): ?>
                                            <p class="text-sm text-[#0a192f]">
                                                <?php echo htmlspecialchars($profile_data['coach_name']); ?>
                                            </p><?php endif; ?>
                                        <?php if (!empty($profile_data['coach_phone'])): ?>
                                            <p class="text-sm text-[#0a192f]">📱
                                                <?php echo htmlspecialchars($profile_data['coach_phone']); ?>
                                            </p><?php endif; ?>
                                        <?php if (!empty($profile_data['coach_email'])): ?>
                                            <p class="text-sm text-[#0a192f]">✉️
                                                <?php echo htmlspecialchars($profile_data['coach_email']); ?>
                                            </p><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['strong_area_1']) || !empty($profile_data['strong_area_2']) || !empty($profile_data['strong_area_3'])): ?>
                                    <div class="mt-3 pt-3 border-t border-slate-200">
                                        <p class="text-xs text-slate-500 uppercase tracking-wider mb-1">Strong areas</p>
                                        <p class="text-sm text-[#0a192f]">1.
                                            <?php echo htmlspecialchars($profile_data['strong_area_1'] ?? '—'); ?>
                                        </p>
                                        <p class="text-sm text-[#0a192f]">2.
                                            <?php echo htmlspecialchars($profile_data['strong_area_2'] ?? '—'); ?>
                                        </p>
                                        <p class="text-sm text-[#0a192f]">3.
                                            <?php echo htmlspecialchars($profile_data['strong_area_3'] ?? '—'); ?>
                                        </p>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['how_know_css'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2 mt-2">
                                        <span class="text-slate-500 text-sm">How did you come to know about CSS?</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['how_know_css']); ?></span>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($cat == 'intern'): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2">
                                    <span class="text-slate-500 text-sm">University/College</span>
                                    <span
                                        class="text-[#0a192f] font-medium text-right"><?php echo htmlspecialchars($profile_data['college'] ?? '—'); ?></span>
                                </div>
                                <div class="flex justify-between border-b border-slate-200 pb-2">
                                    <span class="text-slate-500 text-sm">Course</span>
                                    <span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['course_type'] ?? '—'); ?>
                                        (<?php echo htmlspecialchars($profile_data['degree_year'] ?? '—'); ?>)</span>
                                </div>
                                <?php if (!empty($profile_data['batch_code']) || isset($profile_data['batch_number'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Batch</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['batch_code'] ?? '—'); ?><?php if (isset($profile_data['batch_number']) && $profile_data['batch_number'] !== '' && $profile_data['batch_number'] !== null): ?>
                                                (Batch <?php echo (int) $profile_data['batch_number']; ?>)<?php endif; ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['reason_for_internship'])): ?>
                                    <div class="flex flex-col border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm mb-1">Reason for joining internship</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo nl2br(htmlspecialchars($profile_data['reason_for_internship'])); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['aadhaar_number'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Aadhaar</span>
                                        <span class="text-[#0a192f] font-mono">XXXX XXXX
                                            <?php echo htmlspecialchars(substr($profile_data['aadhaar_number'], -4)); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['payment_mode'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">Payment mode</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['payment_mode']); ?></span>
                                    </div>
                                    <?php if (!empty($profile_data['utr_no'])): ?>
                                        <div class="flex justify-between border-b border-slate-200 pb-2">
                                            <span class="text-slate-500 text-sm">UTR No.</span>
                                            <span
                                                class="text-[#0a192f] font-mono"><?php echo htmlspecialchars($profile_data['utr_no']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <div class="mt-4 bg-white/10 p-4 rounded-lg border border-slate-200">
                                    <p class="text-xs text-slate-500 uppercase tracking-wider mb-2">Coordinator Contact</p>
                                    <p class="text-sm text-[#0a192f]">👤
                                        <?php echo htmlspecialchars($profile_data['coord_name'] ?? '—'); ?>
                                    </p>
                                    <p class="text-sm text-[#0a192f]">📱
                                        <?php echo htmlspecialchars($profile_data['coord_phone'] ?? '—'); ?>
                                    </p>
                                    <p class="text-sm text-[#0a192f]">✉️
                                        <?php echo htmlspecialchars($profile_data['coord_email'] ?? '—'); ?>
                                    </p>
                                </div>
                            <?php endif; ?>

                            <?php if ($cat == 'visitor'): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2">
                                    <span class="text-slate-500 text-sm">Purpose of Visit</span>
                                    <span
                                        class="text-[#0a192f] font-medium text-right"><?php echo htmlspecialchars($profile_data['visit_purpose'] ?? '—'); ?></span>
                                </div>
                                <?php if (!empty($profile_data['how_know_css'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2">
                                        <span class="text-slate-500 text-sm">How did you come to know about CSS?</span>
                                        <span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['how_know_css']); ?></span>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (!empty($profile_data['payment_mode'])): ?>
                    <div class="mt-6 bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6">
                        <h2 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4 flex items-center gap-2">
                            <span class="text-blue-400">💳</span> Payment (Registration)
                        </h2>
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Payment
                                    mode</span><span
                                    class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['payment_mode']); ?></span>
                            </div>
                            <?php if (!empty($profile_data['utr_no'])): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">UTR
                                        number</span><span
                                        class="text-[#0a192f] font-mono"><?php echo htmlspecialchars($profile_data['utr_no']); ?></span>
                                </div><?php endif; ?>
                            <?php if (isset($profile_data['amount_paid']) && $profile_data['amount_paid'] !== '' && $profile_data['amount_paid'] !== null): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">Amount
                                        paid</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['amount_paid']); ?></span>
                                </div><?php endif; ?>
                            <?php if (!empty($profile_data['payment_bank'])): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Bank</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['payment_bank']); ?></span>
                                </div><?php endif; ?>
                            <?php if (!empty($profile_data['pre_paid'])): ?>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Pre-paid</span><span class="text-[#0a192f] font-medium">Yes</span></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!$show_counselling_notes && ($cat == 'athlete' || $cat == 'special_athlete' || $cat == 'visitor') && isset($_SESSION['role']) && rbac_user_is_specialist_equivalent($_SESSION['role'])): ?>
                    <?php
                    $counselling_reg_id = $profile_id;
                    $counselling_mark_complete = true;
                    $counselling_submit_label = 'Save Assessment and Mark counselling as completed';
                    include __DIR__ . '/counselling_form_embed.inc.php';
                    ?>
                <?php endif; ?>

                <?php if ($show_counselling_notes): ?>
                    <div class="mt-8 bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6 overflow-hidden">
                        <h2 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4 flex items-center gap-2">
                            <span class="text-emerald-400">🗒️</span> Counselling Notes
                        </h2>
                        <?php if (!empty($counselling_notes_list)): ?>
                            <div class="space-y-4">
                                <?php foreach ($counselling_notes_list as $cn): ?>
                                    <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/60">
                                        <div class="flex justify-between items-center text-xs text-slate-500 mb-2">
                                            <span><?php echo !empty($cn['note_date']) ? date('M j, Y', strtotime($cn['note_date'])) : '—'; ?></span>
                                            <span><?php echo htmlspecialchars($cn['created_at'] ?? ''); ?></span>
                                        </div>
                                        <?php if (!empty($cn['refer_to_department'])): ?>
                                            <p class="text-cyan-600 text-sm font-semibold mb-2">Referred to: <?php echo htmlspecialchars($cn['refer_to_department']); ?></p>
                                        <?php endif; ?>
                                        <p class="text-slate-700 text-sm whitespace-pre-wrap"><?php echo htmlspecialchars($cn['note_text'] ?? '—'); ?></p>
                                        <?php
                                            $fd = $cn['form_data'] ?? null;
                                            if (is_string($fd)) {
                                                $tmp = json_decode($fd, true);
                                                if (json_last_error() === JSON_ERROR_NONE && is_array($tmp)) {
                                                    $fd = $tmp;
                                                }
                                            }
                                        ?>
                                        <?php if (is_array($fd)): ?>
                                            <div class="mt-3 pt-3 border-t border-slate-200 space-y-2 text-sm">
                                                <?php
                                                    $pkg = trim((string)($fd['selected_package'] ?? ''));
                                                    if ($pkg !== '') {
                                                        if ($pkg === 'Custom_Package') {
                                                            $pkg_display = trim((string)($fd['custom_package_name'] ?? ''));
                                                            if ($pkg_display === '') {
                                                                $pkg_display = 'Custom package';
                                                            }
                                                            $line2 = 'Physio ' . (int)($fd['custom_physio_total'] ?? 0) . ' · S&C ' . (int)($fd['custom_snc_total'] ?? 0) . ' · Psych ' . (int)($fd['custom_psych_total'] ?? 0) . ' · ' . max(1, (int)($fd['custom_package_validity_days'] ?? 30)) . ' days validity';
                                                            echo '<div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-amber-800 font-semibold">Recommended package: ' . htmlspecialchars($pkg_display) . '<span class="block text-sm font-normal text-amber-900/90 mt-1">' . htmlspecialchars($line2) . '</span></div>';
                                                        } else {
                                                            $pkg_display = str_replace('_', ' ', $pkg);
                                                            echo '<div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-amber-800 font-semibold">Recommended package: ' . htmlspecialchars($pkg_display) . '</div>';
                                                        }
                                                    }
                                                    $labels = [
                                                        'occupation' => 'Occupation',
                                                        'other_occupation' => 'Other occupation',
                                                        'department' => 'Target department',
                                                        'physio_complaint' => 'Chief complaint',
                                                        'problem_type' => 'Type of problem',
                                                        'pain_area' => 'Pain area',
                                                        'medical_history' => 'Medical history',
                                                        'bio_assessment_category' => 'Biomechanics category',
                                                        'snc_category' => 'S&C category',
                                                        'snc_goals' => 'S&C goals',
                                                        'integrated_goals' => 'Integrated goals',
                                                        'referred_to' => 'Referred to department',
                                                        'counsellor_remarks' => 'Counsellor remarks',
                                                        'vip_referred_by' => 'VIP referred by'
                                                    ];
                                                    foreach ($labels as $k => $label) {
                                                        if (!array_key_exists($k, $fd)) {
                                                            continue;
                                                        }
                                                        $v = $fd[$k];
                                                        if (is_array($v)) {
                                                            $v = implode(', ', $v);
                                                        }
                                                        $v = trim((string)$v);
                                                        if ($v === '' || $v === '0') {
                                                            continue;
                                                        }
                                                        echo '<p><span class="text-slate-500">' . htmlspecialchars($label) . ':</span> <span class="text-slate-700 whitespace-pre-wrap">' . nl2br(htmlspecialchars($v)) . '</span></p>';
                                                    }
                                                    if (!empty($fd['bio_tests']) && is_array($fd['bio_tests'])) {
                                                        echo '<p><span class="text-slate-500">Bio tests:</span> <span class="text-slate-700">' . htmlspecialchars(implode(', ', $fd['bio_tests'])) . '</span></p>';
                                                    }
                                                    if (!empty($fd['psych_params']) && is_array($fd['psych_params'])) {
                                                        echo '<p><span class="text-slate-500">Psychology params:</span> <span class="text-slate-700">' . htmlspecialchars(implode(', ', $fd['psych_params'])) . '</span></p>';
                                                    }
                                                    if (!empty($fd['financial_consent']) && (string)$fd['financial_consent'] === '1') {
                                                        echo '<p><span class="text-slate-500">Financial consent:</span> <span class="text-green-700 font-medium">Completed</span></p>';
                                                    }
                                                    if (!empty($fd['vip']) && (string)$fd['vip'] === '1') {
                                                        echo '<p><span class="text-slate-500">VIP:</span> <span class="text-amber-700 font-medium">Yes</span></p>';
                                                    }
                                                ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="text-slate-500 text-sm">No counselling notes recorded yet for this person.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($is_super_admin): ?>
                    <div class="mt-8 space-y-6">
                        <h2 class="text-xl font-bold border-b border-slate-200 pb-2 flex items-center gap-2">
                            <span class="text-purple-400">🔐</span> Super Admin — Consolidated View
                        </h2>

                        <div class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6">
                            <h3 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4">Day-0 Registration Details</h3>
                            <p class="text-slate-500 text-sm mb-2">Original registration at first sign-up.</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Name</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['full_name']); ?></span>
                                </div>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Registration date</span><span
                                        class="text-[#0a192f] font-medium"><?php echo date('M j, Y g:i A', strtotime($profile_data['reg_date'])); ?></span>
                                </div>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Category</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $profile_data['category'] ?? ''))); ?></span>
                                </div>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Phone</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['phone'] ?? '—'); ?></span>
                                </div>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Email</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['email'] ?? '—'); ?></span>
                                </div>
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">DOB</span><span
                                        class="text-[#0a192f] font-medium"><?php echo !empty($profile_data['dob']) ? date('F j, Y', strtotime($profile_data['dob'])) : '—'; ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6">
                            <h3 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4">Payment Details</h3>
                            <div class="space-y-3 text-sm">
                                <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                        class="text-slate-500">Payment mode</span><span
                                        class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['payment_mode'] ?? '—'); ?></span>
                                </div>
                                <?php if (!empty($profile_data['utr_no'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2"><span class="text-slate-500">UTR
                                            number</span><span
                                            class="text-[#0a192f] font-mono"><?php echo htmlspecialchars($profile_data['utr_no']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (isset($profile_data['amount_paid']) && $profile_data['amount_paid'] !== '' && $profile_data['amount_paid'] !== null): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                            class="text-slate-500">Amount paid</span><span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['amount_paid']); ?></span>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($profile_data['payment_bank'])): ?>
                                    <div class="flex justify-between border-b border-slate-200 pb-2"><span
                                            class="text-slate-500">Bank</span><span
                                            class="text-[#0a192f] font-medium"><?php echo htmlspecialchars($profile_data['payment_bank']); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div
                            class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6 overflow-hidden">
                            <h3 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4">Counselling Form — History</h3>
                            <p class="text-slate-500 text-sm mb-4">All records saved from the Counselling Form for this athlete.
                            </p>
                            <?php if (!empty($counselling_notes_list)): ?>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left border-collapse text-sm">
                                        <thead>
                                            <tr class="bg-gray-900/50 text-slate-500 uppercase tracking-wider text-xs">
                                                <th class="p-3 font-medium">Date of session</th>
                                                <th class="p-3 font-medium">Refer to department</th>
                                                <th class="p-3 font-medium">Notes</th>
                                                <th class="p-3 font-medium">Recorded at</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-white/50">
                                            <?php foreach ($counselling_notes_list as $cn): ?>
                                                <tr class="hover:bg-gray-700/50 hover:text-white group">
                                                    <td class="p-3 text-[#0a192f] font-medium group-hover:text-white">
                                                        <?php echo date('M j, Y', strtotime($cn['note_date'])); ?>
                                                    </td>
                                                    <td class="p-3 text-cyan-400">
                                                        <?php echo htmlspecialchars($cn['refer_to_department'] ?? '—'); ?>
                                                    </td>
                                                    <td class="p-3 text-[#0a192f] group-hover:text-white">
                                                        <?php echo nl2br(htmlspecialchars($cn['note_text'] ?? '—')); ?>
                                                    </td>
                                                    <td class="p-3 text-slate-500">
                                                        <?php echo date('M j, Y g:i A', strtotime($cn['created_at'])); ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-slate-500">No counselling notes recorded yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($cat == 'intern'): ?>
                    <div class="bg-white/90 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-lg p-6 mt-8">
                        <h2 class="text-lg font-bold border-b border-slate-200 pb-3 mb-4 flex items-center gap-2">
                            <span class="text-yellow-400">📋</span> Frontdesk verification
                        </h2>
                        <form id="internVerifyForm" class="space-y-4">
                            <input type="hidden" name="id" value="<?php echo (int) $profile_id; ?>">
                            <div class="flex flex-wrap items-center gap-6">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="photo_verified" value="1" <?php echo !empty($profile_data['photo_verified']) ? 'checked' : ''; ?>
                                        class="w-4 h-4 rounded border-gray-500 bg-gray-700 text-yellow-500 focus:ring-yellow-500">
                                    <span class="text-[#0a192f]">Photo verified</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="noc_verified" value="1" <?php echo !empty($profile_data['noc_verified']) ? 'checked' : ''; ?>
                                        class="w-4 h-4 rounded border-gray-500 bg-gray-700 text-yellow-500 focus:ring-yellow-500">
                                    <span class="text-[#0a192f]">NOC received</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="pre_paid" value="1" <?php echo !empty($profile_data['pre_paid']) ? 'checked' : ''; ?>
                                        class="w-4 h-4 rounded border-gray-100 bg-gray-700 text-yellow-500 focus:ring-yellow-500">
                                    <span class="text-[#0a192f]">Pre-paid</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <label for="amount_paid_type" class="text-slate-500 text-sm whitespace-nowrap">Amount paid by Intern</label>
                                    <select id="amount_paid_type" class="px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white">
                                        <option value="amount" <?php echo (isset($profile_data['amount_paid']) && $profile_data['amount_paid'] === 'N/A') ? '' : 'selected'; ?>>Enter Amount</option>
                                        <option value="N/A" <?php echo (isset($profile_data['amount_paid']) && $profile_data['amount_paid'] === 'N/A') ? 'selected' : ''; ?>>N/A</option>
                                    </select>
                                    <input type="text" name="amount_paid" id="amount_paid"
                                        value="<?php echo htmlspecialchars($profile_data['amount_paid'] ?? ''); ?>"
                                        placeholder="e.g. 500"
                                        class="px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white w-32 <?php echo (isset($profile_data['amount_paid']) && $profile_data['amount_paid'] === 'N/A') ? 'hidden' : ''; ?>">
                                </div>
                                <div class="flex items-center gap-2">
                                    <label for="payment_bank" class="text-slate-500 text-sm whitespace-nowrap">Bank</label>
                                    <select name="payment_bank" id="payment_bank"
                                        class="px-3 py-2 bg-gray-700 border border-slate-200 rounded-lg text-white">
                                        <option value="">Select bank</option>
                                        <option value="Canara Bank" <?php echo (isset($profile_data['payment_bank']) && $profile_data['payment_bank'] === 'Canara Bank') ? 'selected' : ''; ?>>Canara Bank
                                        </option>
                                        <option value="Bank of Baroda" <?php echo (isset($profile_data['payment_bank']) && $profile_data['payment_bank'] === 'Bank of Baroda') ? 'selected' : ''; ?>>Bank of
                                            Baroda</option>
                                    </select>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button type="submit"
                                        class="px-4 py-2 bg-yellow-600 hover:bg-yellow-500 text-gray-900 font-medium rounded-lg transition">Save</button>
                                    <span id="internVerifySuccess" class="text-sm text-green-400 hidden">Saved
                                        successfully</span>
                                </div>
                            </div>
                            <p id="internVerifyMsg" class="text-sm hidden"></p>
                        </form>
                    </div>
                    <script>
                        document.getElementById('amount_paid_type').addEventListener('change', function() {
                            var input = document.getElementById('amount_paid');
                            if (this.value === 'N/A') {
                                input.classList.add('hidden');
                                input.value = '';
                            } else {
                                input.classList.remove('hidden');
                            }
                        });

                        document.getElementById('internVerifyForm').addEventListener('submit', function (e) {
                            e.preventDefault();
                            var form = this;
                            var msg = document.getElementById('internVerifyMsg');
                            var successEl = document.getElementById('internVerifySuccess');
                            var fd = new FormData(form);
                            if (document.getElementById('amount_paid_type').value === 'N/A') {
                                fd.set('amount_paid', 'N/A');
                            }
                            fd.set('photo_verified', form.querySelector('[name="photo_verified"]').checked ? '1' : '0');
                            fd.set('noc_verified', form.querySelector('[name="noc_verified"]').checked ? '1' : '0');
                            fd.set('pre_paid', form.querySelector('[name="pre_paid"]').checked ? '1' : '0');
                            if (successEl) successEl.classList.add('hidden');
                            msg.classList.add('hidden');
                            fetch('update_intern_record.php', { method: 'POST', body: fd })
                                .then(function (r) { return r.json(); })
                                .then(function (d) {
                                    if (d.ok) {
                                        if (successEl) { successEl.classList.remove('hidden'); }
                                        window.location.href = 'interns.php';
                                        return;
                                    } else {
                                        msg.classList.remove('hidden');
                                        msg.className = 'text-sm text-red-400';
                                        msg.textContent = d.message || 'Failed.';
                                    }
                                })
                                .catch(function () {
                                    msg.classList.remove('hidden');
                                    msg.className = 'text-sm text-red-400';
                                    msg.textContent = 'Request failed.';
                                });
                        });
                    </script>
                <?php endif; ?>

            <?php else: ?>
                <div
                    class="bg-white/90 backdrop-blur-2xl shadow-sm border border-red-500/50 rounded-2xl p-10 text-center shadow-xl">
                    <div
                        class="w-20 h-20 bg-red-500/20 text-red-500 rounded-full flex items-center justify-center mx-auto mb-4 text-4xl">
                        !</div>
                    <?php if ($access_denied): ?>
                        <h2 class="text-2xl font-bold text-[#0a192f] mb-2">Access Denied</h2>
                        <p class="text-slate-500">You do not have permission to view this profile.</p>
                    <?php else: ?>
                        <h2 class="text-2xl font-bold text-[#0a192f] mb-2">Record Not Found</h2>
                        <p class="text-slate-500">The requested profile ID does not exist in the database.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        </div>
    </main>
    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>

</html>
<?php
if (isset($conn))
    $conn->close();
?>