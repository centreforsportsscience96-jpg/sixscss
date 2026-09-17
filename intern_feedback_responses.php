<?php

require_once __DIR__ . '/includes/session_init.php';

require_once __DIR__ . '/includes/intern_feedback_db.php';

require_once __DIR__ . '/includes/intern_feedback_access.php';



if (!isset($_SESSION['is_logged_in'])) {

    header('Location: login.html');

    exit;

}



$role = $_SESSION['role'] ?? '';
$effective_role = rbac_session_effective_role();



if ($role === 'Super Admin') {

    $rid = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    $loc = 'super_admin_interns.php?tab=feedback';

    if ($rid > 0) {

        $loc .= '&id=' . $rid;

    }

    header('Location: ' . $loc);

    exit;

}



$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');

if ($conn->connect_error) {

    die('Database connection failed.');

}



intern_feedback_ensure_tables($conn);



if (!intern_feedback_user_can_view_responses($conn)) {

    $conn->close();

    if (rbac_user_is_specialist_equivalent($role)) {

        header('Location: ' . ($role === 'Centre Head' ? 'centre_head_dashboard.php' : 'specialist_dashboard.php'));

    } elseif ($effective_role === 'Admin') {

        header('Location: admin_dashboard.php');

    } elseif ($role === 'Interns') {

        header('Location: intern_dashboard.php');

    } else {

        header('Location: login.html');

    }

    exit;

}



$detail_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$detail = null;



if ($detail_id > 0) {

    $st = $conn->prepare("SELECT s.id, s.form_id, s.registration_id, s.answers_json, s.submitted_at,

        r.full_name, r.email, r.batch_code,

        f.title AS form_title, f.questions_json

        FROM intern_feedback_submissions s

        INNER JOIN registrations r ON r.id = s.registration_id

        INNER JOIN intern_feedback_forms f ON f.id = s.form_id

        WHERE s.id = ? LIMIT 1");

    $st->bind_param('i', $detail_id);

    $st->execute();

    $detail = $st->get_result()->fetch_assoc();

    $st->close();

    if (!$detail) {

        $conn->close();

        header('Location: intern_feedback_responses.php');

        exit;

    }

}



$rows = [];

if ($detail_id <= 0) {

    $list = $conn->query("SELECT s.id, s.form_id, s.registration_id, s.submitted_at, r.full_name, r.email, f.title AS form_title

        FROM intern_feedback_submissions s

        INNER JOIN registrations r ON r.id = s.registration_id

        INNER JOIN intern_feedback_forms f ON f.id = s.form_id

        ORDER BY s.submitted_at DESC");

    if ($list && $list->num_rows > 0) {

        while ($r = $list->fetch_assoc()) {

            $rows[] = $r;

        }

    }

}



$conn->close();



$ifb_rows = $rows;

$ifb_detail = $detail;

$ifb_base_url = 'intern_feedback_responses.php';
$can_mentor = false;
$has_internship_coordinator_permission = false;
if ((rbac_user_is_specialist_equivalent($role) || $effective_role === 'Admin' || $role === 'Super Admin') && isset($_SESSION['user_id'])) {
    $perm_uid = (int)($_SESSION['user_id'] ?? 0);
    if ($perm_uid > 0) {
        $conn_perm = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
        if (!$conn_perm->connect_error) {
            $perm_res = $conn_perm->query("SELECT p.name FROM user_permissions up INNER JOIN permissions p ON p.id = up.permission_id WHERE up.user_id = " . $perm_uid);
            if ($perm_res) {
                while ($perm = $perm_res->fetch_assoc()) {
                    if (($perm['name'] ?? '') === 'mentor') $can_mentor = true;
                    if (($perm['name'] ?? '') === 'internship_coordinator') $has_internship_coordinator_permission = true;
                }
            }
            $conn_perm->close();
        }
    }
}

$use_coordinator_sidebar = $has_internship_coordinator_permission && (in_array($role, ['Specialist'], true) || $effective_role === 'Admin');



?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Intern feedback responses</title>

    <script src="https://cdn.tailwindcss.com"></script>

</head>

<body class="<?php echo (rbac_user_is_specialist_equivalent($role) || $use_coordinator_sidebar) ? 'bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative' : 'bg-slate-50 text-[#0a192f] min-h-screen'; ?>">

    <?php if (rbac_user_is_specialist_equivalent($role) || $use_coordinator_sidebar): ?>
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>
    <?php endif; ?>

    <?php if ($use_coordinator_sidebar): ?>
    <?php
    $coord_nav_active = 'feedback';
    $dashboard_url = ($effective_role === 'Admin') ? 'admin_dashboard.php' : 'specialist_dashboard.php';
    require __DIR__ . '/includes/internship_coordinator_sidebar.php';
    ?>
    <?php elseif (rbac_user_is_specialist_equivalent($role)): ?>
    <?php
    $nav_active = 'intern_feedback';
    require __DIR__ . '/includes/specialist_sidebar.php';
    ?>
    <?php endif; ?>

    <?php if ($use_coordinator_sidebar): ?>
    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-10 relative px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Intern Feedback</h1>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Submissions from the internship program</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="internship_coordinator.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-4 py-2 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2">&#8592; Coordinator</a>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>
        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="max-w-5xl mx-auto">
                <?php include __DIR__ . '/includes/intern_feedback_responses_panel.php'; ?>
            </div>
        </div>
    </main>
    <?php elseif ($role === 'Specialist'): ?>
    <main class="flex-1 flex flex-col overflow-hidden min-w-0 bg-white/40">
        <header class="h-[100px] min-h-[100px] bg-white/90 backdrop-blur-2xl shadow-sm border-b border-white/50 z-10 relative px-6 flex justify-between items-center shrink-0">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden mr-2 text-slate-500 hover:text-blue-600 transition-colors focus:outline-none">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Intern Feedback</h1>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Submissions from the internship program</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="specialist_dashboard.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-4 py-2 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2">&#8592; Workspace</a>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>
        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div class="max-w-5xl mx-auto">
                <?php include __DIR__ . '/includes/intern_feedback_responses_panel.php'; ?>
            </div>
        </div>
    </main>
    <?php else: ?>

    <header class="bg-white border-b border-slate-200 px-6 py-4 flex flex-wrap items-center justify-between gap-3">

        <div>

            <h1 class="text-xl font-black">Intern feedback</h1>

            <p class="text-xs text-slate-500 font-bold uppercase tracking-widest mt-1">Submissions from the internship program</p>

        </div>

        <div class="flex flex-wrap gap-2">

            <?php if ($role === 'IT Support'): ?>

                <a href="it_joining_form.php?tab=feedback" class="px-4 py-2 bg-slate-100 rounded-xl text-xs font-black uppercase tracking-widest">Forms hub</a>

            <?php else: ?>

                <a href="<?php echo rbac_user_is_specialist_equivalent($role) ? ($role === 'Centre Head' ? 'centre_head_dashboard.php' : 'specialist_dashboard.php') : 'internship_coordinator.php'; ?>" class="px-4 py-2 bg-slate-100 rounded-xl text-xs font-black uppercase tracking-widest">Back</a>

            <?php endif; ?>

        </div>

    </header>



    <main class="max-w-5xl mx-auto p-6">

        <?php include __DIR__ . '/includes/intern_feedback_responses_panel.php'; ?>

    </main>
    <?php endif; ?>

</body>

</html>

