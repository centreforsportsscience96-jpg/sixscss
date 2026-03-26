<?php

require_once __DIR__ . '/includes/session_init.php';

require_once __DIR__ . '/includes/intern_feedback_db.php';

require_once __DIR__ . '/includes/intern_feedback_access.php';



if (!isset($_SESSION['is_logged_in'])) {

    header('Location: login.html');

    exit;

}



$role = $_SESSION['role'] ?? '';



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

    if ($role === 'Specialist') {

        header('Location: specialist_dashboard.php');

    } elseif ($role === 'Admin') {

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



?>

<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Intern feedback responses</title>

    <script src="https://cdn.tailwindcss.com"></script>

</head>

<body class="bg-slate-50 text-[#0a192f] min-h-screen">

    <header class="bg-white border-b border-slate-200 px-6 py-4 flex flex-wrap items-center justify-between gap-3">

        <div>

            <h1 class="text-xl font-black">Intern feedback</h1>

            <p class="text-xs text-slate-500 font-bold uppercase tracking-widest mt-1">Submissions from the internship program</p>

        </div>

        <div class="flex flex-wrap gap-2">

            <?php if ($role === 'IT Support'): ?>

                <a href="it_joining_form.php?tab=feedback" class="px-4 py-2 bg-slate-100 rounded-xl text-xs font-black uppercase tracking-widest">Forms hub</a>

            <?php else: ?>

                <a href="<?php echo $role === 'Specialist' ? 'specialist_dashboard.php' : 'internship_coordinator.php'; ?>" class="px-4 py-2 bg-slate-100 rounded-xl text-xs font-black uppercase tracking-widest">Back</a>

            <?php endif; ?>

        </div>

    </header>



    <main class="max-w-5xl mx-auto p-6">

        <?php include __DIR__ . '/includes/intern_feedback_responses_panel.php'; ?>

    </main>

</body>

</html>

