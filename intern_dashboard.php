<?php
require_once __DIR__ . '/includes/session_init.php';

if (!rbac_session_is_intern()) {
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
        $cr_cert = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
        if ($cr_cert && $cr_cert->num_rows === 0) {
            $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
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
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap');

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

        /* Off-screen host; card node is moved into preview modal when opened */
        #internIdCardCaptureHost {
            position: fixed;
            left: -10000px;
            top: 0;
            width: 650px;
            z-index: -1;
            pointer-events: none;
        }
        /* Centre for Sports Science ID card — matches design; used for preview + html2canvas */
        #internIdCardCapture {
            box-sizing: border-box;
            width: 650px;
            max-width: 100%;
            font-family: 'Inter', sans-serif;
            background: #f3f4f6;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 0;
            margin: 0;
        }
        #internIdCardCapture .id-card {
            width: 650px;
            max-width: 100%;
            background: white;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.15);
            position: relative;
        }
        #internIdCardCapture .card-header {
            background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
            height: 110px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: white;
            padding: 1rem;
        }
        #internIdCardCapture .profile-pic-container {
            width: 150px;
            height: 150px;
            margin-top: -65px;
            border: 6px solid white;
            border-radius: 50%;
            background: #e5e7eb;
            overflow: hidden;
            display: flex;
            justify-content: center;
            align-items: center;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
            position: relative;
            z-index: 10;
        }
        #internIdCardCapture .intern-id-badge {
            background-color: #2563eb;
            color: white;
            padding: 0.4rem 1.8rem;
            border-radius: 9999px;
            font-size: 0.95rem;
            font-weight: 700;
            margin-top: 0.75rem;
            display: inline-block;
        }
        #internIdCardCapture .validity-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 1rem;
            border-radius: 16px;
            margin-top: 1.5rem;
        }
        #internIdCardCapture .validity-box.validity-box-expired {
            background-color: #fef2f2;
            border-color: #fecaca;
        }
        #internIdCardCapture .id-card-invalid-badge {
            position: absolute;
            top: 14px;
            right: 14px;
            z-index: 25;
            background: linear-gradient(135deg, #991b1b 0%, #dc2626 100%);
            color: #fff;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.12em;
            padding: 7px 14px;
            border-radius: 10px;
            box-shadow: 0 4px 14px rgba(220, 38, 38, 0.45);
            text-transform: uppercase;
        }
        #internIdCardCapture .card-footer {
            border-top: 1px solid #f1f5f9;
            padding: 1.25rem;
            text-align: center;
            background-color: #fafbfc;
        }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative font-sans">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>

    <?php 
    $intern_nav_active = 'dashboard';
    require_once __DIR__ . '/includes/intern_header.php'; 
    ?>

        <div class="max-w-5xl mx-auto space-y-8">
            <div class="flex items-center gap-4 mb-6">
                <div class="w-14 h-14 rounded-2xl bg-white/80 shadow-sm border border-white/50 flex items-center justify-center text-[#005af5] text-3xl transform -rotate-3">🎓</div>
                <div>
                    <h1 class="text-2xl md:text-3xl font-black text-[#0a192f] tracking-tight">Intern Dashboard</h1>
                    <p class="text-slate-500 text-sm font-medium">Your personal learning & workspace</p>
                </div>
            </div>

            <?php if ($registration):
                $r = $registration;
                $batch_display = (isset($r['batch_number']) && $r['batch_number'] !== null && $r['batch_number'] !== '') ? 'Batch ' . (int)$r['batch_number'] : '—';
            ?>
                <div class="space-y-6">
                    <?php
                    $reg_date = isset($r['reg_date']) ? $r['reg_date'] : null;
                    $valid_till = $reg_date ? date('M j, Y', strtotime($reg_date . ' +30 days')) : '—';
                    $valid_until_ymd = $reg_date ? date('Y-m-d', strtotime($reg_date . ' +30 days')) : null;
                    $today_ymd = date('Y-m-d');
                    $id_card_expired = $valid_until_ymd !== null && ($today_ymd > $valid_until_ymd);
                    $id_photo = trim($r['photo_path'] ?? '');
                    $id_photo_url = $id_photo ? htmlspecialchars($id_photo, ENT_QUOTES, 'UTF-8') : '';
                    $id_initial = strtoupper(substr($r['full_name'] ?? '?', 0, 1));
                    ?>
                    <div id="internProfileCard" class="intern-profile-card-capture bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-6 flex flex-col md:flex-row items-center gap-6">
                        <div class="w-20 h-20 rounded-full bg-[#005af5]/20 border-2 border-[#005af5]/50 flex items-center justify-center text-2xl font-bold text-[#005af5] overflow-hidden flex-shrink-0 relative">
                            <?php
                            if ($id_photo_url): ?>
                            <img src="<?php echo $id_photo_url; ?>" alt="" class="w-full h-full object-cover intern-card-photo" onerror="this.style.display='none'; var f=document.getElementById('internDashPhotoFallback'); if(f) f.style.display='flex';">
                            <span id="internDashPhotoFallback" class="absolute inset-0 rounded-full bg-[#005af5]/20 flex items-center justify-center text-2xl font-bold text-[#005af5]" style="display:none;"><?php echo $id_initial; ?></span>
                            <?php else: ?>
                            <span><?php echo $id_initial; ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-1 text-center md:text-left">
                            <p class="text-slate-500 font-bold text-sm uppercase tracking-wide mb-1">Sports Science Engine</p>
                            <h2 class="text-xl font-bold text-[#0a192f]"><?php echo htmlspecialchars($r['full_name'] ?? '—'); ?></h2>
                            <p class="text-[#005af5] font-medium mt-1"><?php echo htmlspecialchars($batch_display); ?></p>
                            <p class="text-slate-500 text-sm mt-1"><?php echo htmlspecialchars($r['batch_code'] ?? '—'); ?> · Registered <?php echo $reg_date ? date('M j, Y', strtotime($reg_date)) : '—'; ?></p>
                            <p class="text-slate-500 text-xs mt-1"><?php echo $id_card_expired ? '<span class="text-rose-600 font-semibold">ID card expired</span> — was valid until ' . htmlspecialchars($valid_till) : 'Valid till ' . htmlspecialchars($valid_till) . ' (30 days from registration)'; ?></p>
                            <div id="profileCardButtons" class="flex flex-wrap gap-2 mt-3">
                                <a href="intern_edit_profile.php" class="inline-block px-4 py-2 bg-gray-600 hover:bg-gray-500 text-white text-sm font-medium rounded-lg transition">Edit profile</a>
                                <button type="button" id="downloadProfileCardBtn" class="inline-block px-4 py-2 bg-[#005af5] hover:bg-blue-700 text-white text-sm font-medium rounded-lg transition">Download card</button>
                            </div>
                        </div>
                    </div>

                    <!-- ID card (Centre for Sports Science): off-screen host; node moves into preview modal -->
                    <div id="internIdCardCaptureHost" aria-hidden="true">
                    <div id="internIdCardCapture" aria-hidden="true">
                        <div class="id-card">
                            <?php if ($id_card_expired): ?>
                            <div class="id-card-invalid-badge" aria-hidden="true">Invalid</div>
                            <?php endif; ?>
                            <div class="card-header">
                                <h1 style="font-size: 1rem; font-weight: 700; letter-spacing: 0.3em; text-transform: uppercase; margin: -2rem 0 0 0;">Centre for Sports Science</h1>
                            </div>
                            <div style="display: flex; flex-direction: column; align-items: center; padding: 0.5rem 5rem 1.5rem;">
                                <div class="profile-pic-container">
                                    <?php if ($id_photo_url): ?>
                                    <img src="<?php echo $id_photo_url; ?>" alt="" class="intern-id-card-photo" style="width:100%;height:100%;object-fit:cover;" crossorigin="anonymous" />
                                    <?php else: ?>
                                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="width:6rem;height:6rem;color:#9ca3af;">
                                        <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20.2C9.33 20.2 6.91 18.83 5.46 16.74C5.5 14.59 9.8 13.4 12 13.4C14.19 13.4 18.49 14.59 18.54 16.74C17.09 18.83 14.67 20.2 12 20.2Z" fill="currentColor"/>
                                    </svg>
                                    <?php endif; ?>
                                </div>
                                <div style="text-align: center; margin-top: 1rem;">
                                    <h2 style="font-size: 2.25rem; line-height: 2.5rem; font-weight: 900; color: #111827; letter-spacing: -0.025em; text-transform: uppercase; margin: 0;"><?php echo htmlspecialchars($r['full_name'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></h2>
                                    <div class="intern-id-badge"><?php echo htmlspecialchars($batch_display, ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                                <div style="width: 100%; margin-top: 1.5rem;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 1.125rem; line-height: 1.75rem;">
                                        <span style="color: #6b7280; font-weight: 500;">ID Number</span>
                                        <span style="color: #111827; font-weight: 700; font-family: ui-monospace, monospace; letter-spacing: -0.025em;"><?php echo htmlspecialchars($r['batch_code'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; align-items: center; font-size: 1.125rem; line-height: 1.75rem; margin-top: 0.75rem;">
                                        <span style="color: #6b7280; font-weight: 500;">Registration Date</span>
                                        <span style="color: #111827; font-weight: 600;"><?php echo $reg_date ? htmlspecialchars(date('M j, Y', strtotime($reg_date)), ENT_QUOTES, 'UTF-8') : '—'; ?></span>
                                    </div>
                                    <div class="validity-box<?php echo $id_card_expired ? ' validity-box-expired' : ''; ?>">
                                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.5rem;">
                                            <span style="font-size: 12px; font-weight: 700; color: #1d4ed8; text-transform: uppercase; letter-spacing: 0.1em;">Status</span>
                                            <?php if ($id_card_expired): ?>
                                            <span style="display: flex; align-items: center; font-size: 11px; font-weight: 700; color: #b91c1c; text-transform: uppercase;">
                                                <span style="width: 8px; height: 8px; background: #dc2626; border-radius: 9999px; margin-right: 8px;"></span>
                                                Invalid
                                            </span>
                                            <?php else: ?>
                                            <span style="display: flex; align-items: center; font-size: 11px; font-weight: 700; color: #16a34a; text-transform: uppercase;">
                                                <span style="width: 8px; height: 8px; background: #22c55e; border-radius: 9999px; margin-right: 8px;"></span>
                                                Active
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                        <p style="font-size: 1rem; color: #374151; margin: 0;">Valid until <span style="color: #111827; font-weight: 800; text-decoration: underline; text-decoration-color: <?php echo $id_card_expired ? '#fecaca' : '#bfdbfe'; ?>; text-decoration-thickness: 2px; text-underline-offset: 4px;"><?php echo htmlspecialchars($valid_till, ENT_QUOTES, 'UTF-8'); ?></span></p>
                                        <p style="font-size: 0.875rem; color: #9ca3af; margin: 0.25rem 0 0; font-style: italic; font-weight: 500;"><?php echo $id_card_expired ? 'This access expired 30 days after registration.' : 'This access expires 30 days after registration.'; ?></p>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer">
                                <p style="font-size: 11px; color: #9ca3af; text-transform: uppercase; letter-spacing: 0.4em; font-weight: 700; margin: 0;">Authorized Personnel Only</p>
                            </div>
                        </div>
                    </div>
                    </div>

                    <!-- Preview modal: Download card opens this; confirm downloads PNG -->
                    <div id="internIdCardModal" class="fixed inset-0 z-[200] hidden flex items-center justify-center p-4 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="internIdCardModalTitle">
                        <div id="internIdCardModalBackdrop" class="absolute inset-0 bg-slate-900/55 backdrop-blur-[2px]"></div>
                        <div class="relative z-10 flex w-full max-w-[min(680px,calc(100vw-1rem))] flex-col rounded-2xl bg-white shadow-2xl border border-slate-200/80 max-h-[min(95vh,calc(100dvh-2rem))] overflow-hidden">
                            <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100 bg-slate-50/80 shrink-0">
                                <h2 id="internIdCardModalTitle" class="text-base sm:text-lg font-bold text-[#0a192f]">ID card preview</h2>
                                <button type="button" id="internIdCardModalClose" class="shrink-0 rounded-full p-2 text-slate-500 hover:bg-white hover:text-slate-800 transition" aria-label="Close">&times;</button>
                            </div>
                            <div id="internIdCardPreviewSlot" class="flex justify-center overflow-y-auto overflow-x-auto bg-[#eef2f6] p-4 sm:p-6 max-h-[min(70vh,calc(100dvh-220px))]"></div>
                            <div class="flex flex-wrap items-center justify-center gap-3 px-5 py-4 border-t border-slate-100 bg-white shrink-0">
                                <button type="button" id="internIdCardModalCloseBtn" class="px-5 py-2.5 rounded-xl border border-slate-200 text-slate-700 font-medium text-sm hover:bg-slate-50 transition">Cancel</button>
                                <button type="button" id="internIdCardConfirmDownloadBtn" class="px-5 py-2.5 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white font-semibold text-sm shadow-sm transition">Download image</button>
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
                        <?php if (!empty($r['certificate_issued'])): ?>
                        <div class="mt-4 pt-4 border-t border-white/50">
                            <p class="text-slate-500 text-sm font-medium mb-2">Internship certificate</p>
                            <a href="intern_my_certificate.php" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600/20 hover:bg-emerald-600/35 text-emerald-800 rounded-lg text-sm font-semibold transition border border-emerald-500/30">View certificate</a>
                            <p class="text-slate-500 text-xs mt-2 max-w-xl">On that page, use <strong class="text-slate-600">Download PDF</strong> to save your certificate, or <strong class="text-slate-600">Print</strong> → Save as PDF.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
        <?php else: ?>
        <div class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl p-8 text-center text-slate-500">
            <p>Your registration details could not be loaded. Please contact the Front Desk.</p>
        </div>
        <?php endif; ?>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
<?php include __DIR__ . '/includes/intern_rules_modal.php'; ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var btn = document.getElementById('downloadProfileCardBtn');
    var idCard = document.getElementById('internIdCardCapture');
    var host = document.getElementById('internIdCardCaptureHost');
    var modal = document.getElementById('internIdCardModal');
    var previewSlot = document.getElementById('internIdCardPreviewSlot');
    var backdrop = document.getElementById('internIdCardModalBackdrop');
    var closeBtn = document.getElementById('internIdCardModalClose');
    var cancelBtn = document.getElementById('internIdCardModalCloseBtn');
    var confirmDownloadBtn = document.getElementById('internIdCardConfirmDownloadBtn');
    if (!btn || !idCard || !host || !modal || !previewSlot || !confirmDownloadBtn) return;

    function stripEffectsOnClone(doc, hidePhotos) {
        var root = doc.getElementById('internIdCardCapture');
        if (!root) return;
        if (hidePhotos) {
            root.querySelectorAll('img').forEach(function (img) {
                img.style.display = 'none';
                img.removeAttribute('src');
            });
        }
    }

    function captureCard(hidePhotos) {
        return window.html2canvas(idCard, {
            scale: 2,
            useCORS: !hidePhotos,
            allowTaint: hidePhotos,
            logging: false,
            backgroundColor: '#f3f4f6',
            scrollX: 0,
            scrollY: 0,
            onclone: function (doc) {
                stripEffectsOnClone(doc, hidePhotos);
            }
        });
    }

    function triggerDownload(canvas) {
        return new Promise(function (resolve, reject) {
            function saveBlob(blob) {
                var url = URL.createObjectURL(blob);
                var link = document.createElement('a');
                link.download = 'CSS-Intern-ID-Card.png';
                link.href = url;
                link.style.display = 'none';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                setTimeout(function () {
                    URL.revokeObjectURL(url);
                    resolve();
                }, 400);
            }
            function tryShareThenBlob(blob) {
                try {
                    if (navigator.share && typeof File !== 'undefined' && navigator.canShare) {
                        var file = new File([blob], 'CSS-Intern-ID-Card.png', { type: 'image/png' });
                        if (navigator.canShare({ files: [file] })) {
                            navigator.share({
                                files: [file],
                                title: 'Centre for Sports Science — ID card',
                                text: 'Your Centre for Sports Science intern ID card'
                            }).then(function () {
                                resolve();
                            }).catch(function () {
                                saveBlob(blob);
                            });
                            return;
                        }
                    }
                } catch (e) {
                    console.warn('Share API unavailable:', e);
                }
                saveBlob(blob);
            }
            try {
                var dataUrl = canvas.toDataURL('image/png');
                var a = document.createElement('a');
                a.download = 'CSS-Intern-ID-Card.png';
                a.href = dataUrl;
                a.style.display = 'none';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                resolve();
                return;
            } catch (e) {
                console.warn('toDataURL failed (often tainted canvas):', e);
            }
            if (!canvas.toBlob) {
                reject(new Error('Canvas cannot be exported'));
                return;
            }
            canvas.toBlob(function (blob) {
                if (!blob) {
                    reject(new Error('Empty image blob'));
                    return;
                }
                tryShareThenBlob(blob);
            }, 'image/png', 1);
        });
    }

    function mountCardInHost() {
        if (idCard.parentNode !== host) {
            host.appendChild(idCard);
        }
    }

    function openModal() {
        previewSlot.appendChild(idCard);
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
        idCard.setAttribute('aria-hidden', 'false');
        document.body.dataset.internIdCardModalOpen = '1';
    }

    function closeModal() {
        if (confirmDownloadBtn.disabled) return;
        mountCardInHost();
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
        idCard.setAttribute('aria-hidden', 'true');
        delete document.body.dataset.internIdCardModalOpen;
    }

    btn.addEventListener('click', function () {
        openModal();
    });

    if (backdrop) backdrop.addEventListener('click', closeModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && document.body.dataset.internIdCardModalOpen) {
            closeModal();
        }
    });

    confirmDownloadBtn.addEventListener('click', function () {
        if (typeof window.html2canvas !== 'function') {
            alert('Card download needs the image library. Check your connection, disable ad-blockers for this site, then refresh.');
            return;
        }
        btn.disabled = true;
        confirmDownloadBtn.disabled = true;
        var prevLabel = confirmDownloadBtn.textContent;
        confirmDownloadBtn.textContent = 'Generating…';

        function finishRestore() {
            btn.disabled = false;
            confirmDownloadBtn.disabled = false;
            confirmDownloadBtn.textContent = prevLabel;
        }

        function runCapture(hidePhotos) {
            return captureCard(hidePhotos).then(function (canvas) {
                if (!canvas || canvas.width < 2) {
                    throw new Error('Empty canvas');
                }
                return triggerDownload(canvas);
            }).then(function () {
                finishRestore();
                closeModal();
            });
        }

        runCapture(false)
            .catch(function (err1) {
                console.warn('html2canvas or export with photo failed, retrying without image:', err1);
                return runCapture(true);
            })
            .catch(function (err2) {
                console.error(err2);
                finishRestore();
                alert('Could not generate the card image. If this keeps happening, try another browser or contact support.');
            });
    });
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
</script>
    <?php include __DIR__ . '/includes/floating_faq_roles.php'; ?>
</body>
</html>




