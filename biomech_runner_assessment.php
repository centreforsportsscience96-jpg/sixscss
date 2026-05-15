<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';
require_once __DIR__ . '/includes/biomech_module.php';

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');
biomech_ensure_tables($conn);

$is_logged_in_specialist = isset($_SESSION['is_logged_in']) && rbac_user_is_specialist_equivalent();
$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0);
$request_id = (int)($_GET['request_id'] ?? $_POST['request_id'] ?? 0);
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));

$mode = 'invalid';
$readonly = false;
$notice = '';
$error = '';
$request_row = null;
$ath = null;
$submitted_payload = [];

if ($token !== '') {
    $rq = $conn->prepare("SELECT brar.*, r.full_name, r.email FROM biomech_runner_assessments brar INNER JOIN registrations r ON r.id = brar.registration_id WHERE brar.token = ? AND COALESCE(brar.form_type, 'running') = 'running' AND brar.status <> 'Invalidated' LIMIT 1");
    if ($rq) {
        $rq->bind_param('s', $token);
        $rq->execute();
        $request_row = $rq->get_result()->fetch_assoc() ?: null;
        $rq->close();
    }
    if ($request_row) {
        $mode = 'public';
        $registration_id = (int)($request_row['registration_id'] ?? 0);
        $ath = [
            'id' => (int)($request_row['registration_id'] ?? 0),
            'full_name' => (string)($request_row['full_name'] ?? ''),
            'email' => (string)($request_row['email'] ?? ''),
        ];
        if ((string)($request_row['status'] ?? '') === 'Submitted') {
            $readonly = true;
            $notice = 'Your running assessment form has already been submitted.';
        }
    }
}

if ($mode === 'invalid' && $request_id > 0 && $is_logged_in_specialist) {
    $spec = biomech_resolve_specialist($conn, $user_id);
    if ($spec) {
        $staff_id = (int)($spec['staff_id'] ?? 0);
        $rq = $conn->prepare("SELECT brar.*, r.full_name, r.email FROM biomech_runner_assessments brar INNER JOIN registrations r ON r.id = brar.registration_id WHERE brar.id = ? AND brar.specialist_id = ? AND COALESCE(brar.form_type, 'running') = 'running' LIMIT 1");
        if ($rq) {
            $rq->bind_param('ii', $request_id, $staff_id);
            $rq->execute();
            $request_row = $rq->get_result()->fetch_assoc() ?: null;
            $rq->close();
        }
        if ($request_row) {
            $mode = 'specialist_view';
            $readonly = true;
            $registration_id = (int)($request_row['registration_id'] ?? 0);
            $ath = [
                'id' => (int)($request_row['registration_id'] ?? 0),
                'full_name' => (string)($request_row['full_name'] ?? ''),
                'email' => (string)($request_row['email'] ?? ''),
            ];
        }
    }
}

if (!function_exists('biomech_runner_flatten_payload_rows')) {
    function biomech_runner_flatten_payload_rows($value, array &$out, string $prefix = ''): void
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $next = $prefix === '' ? (string)$k : ($prefix . ' > ' . $k);
                biomech_runner_flatten_payload_rows($v, $out, $next);
            }
            return;
        }
        $out[$prefix] = is_scalar($value) ? (string)$value : '';
    }
}

if (!function_exists('biomech_runner_store_response_rows')) {
    function biomech_runner_store_response_rows(mysqli $conn, array $request_row, array $payload, string $token): void
    {
        $flat = [];
        biomech_runner_flatten_payload_rows($payload, $flat);
        $parent_id = (int)($request_row['id'] ?? 0);
        if ($parent_id <= 0 || empty($flat)) {
            return;
        }
        $case_id = (int)($request_row['case_id'] ?? 0);
        $registration_id = (int)($request_row['registration_id'] ?? 0);
        $specialist_id = (int)($request_row['specialist_id'] ?? 0);
        $recipient_email = (string)($request_row['recipient_email'] ?? ($request_row['email'] ?? ''));
        $form_type = 'running';
        $entry_type = 'response_value';
        $status = 'Submitted';
        $ins = $conn->prepare("INSERT INTO biomech_runner_assessments (parent_request_id, entry_type, case_id, registration_id, specialist_id, form_type, recipient_email, token, status, question_key, question_label, answer_value, answer_numeric, submitted_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())");
        if (!$ins) {
            return;
        }
        $i = 0;
        foreach ($flat as $key => $answer) {
            $i++;
            $child_token = substr($token, 0, 50) . ':v' . str_pad((string)$i, 4, '0', STR_PAD_LEFT);
            $answer_numeric = biomech_numeric_or_null((string)$answer);
            $ins->bind_param('isiiisssssssd', $parent_id, $entry_type, $case_id, $registration_id, $specialist_id, $form_type, $recipient_email, $child_token, $status, $key, $key, $answer, $answer_numeric);
            $ins->execute();
        }
        $ins->close();
    }
}

if ($mode === 'public' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_running_assessment']) && !$readonly) {
    $payload_json = (string)($_POST['assessment_payload'] ?? '');
    $decoded = json_decode($payload_json, true);
    if (!is_array($decoded) || empty($decoded)) {
        $error = 'Please fill the form before submitting.';
    } else {
        $save = $conn->prepare("UPDATE biomech_runner_assessments SET form_payload = NULL, status = 'Submitted', submitted_at = NOW() WHERE id = ? AND token = ? AND status = 'Sent' LIMIT 1");
        if ($save) {
            $rid = (int)($request_row['id'] ?? 0);
            $save->bind_param('is', $rid, $token);
            $ok = $save->execute();
            $saved_rows = $save->affected_rows;
            $save->close();
            if ($ok && $saved_rows > 0) {
                $notice = 'Thank you. Your running assessment form has been submitted successfully.';
                $readonly = true;
                $request_row['status'] = 'Submitted';
                $request_row['form_payload'] = null;
                biomech_runner_store_response_rows($conn, $request_row, $decoded, $token);
            } else {
                $error = 'This form link is no longer active. Please use the latest link shared by your biomechanics specialist.';
            }
        } else {
            $error = 'Could not prepare form submission.';
        }
    }
}

if ($ath === null && $registration_id > 0) {
    $st = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
    $st->bind_param("i", $registration_id);
    $st->execute();
    $ath = $st->get_result()->fetch_assoc();
    $st->close();
}

if ($mode === 'invalid' && $is_logged_in_specialist && $registration_id > 0) {
    $mode = 'specialist_draft';
    $readonly = true;
    $notice = 'Open this page through the View Form button in Biomechanics after athlete submission.';
}

if (!empty($request_row['form_payload']) && is_string($request_row['form_payload'])) {
    $tmp_payload = json_decode((string)$request_row['form_payload'], true);
    if (is_array($tmp_payload)) {
        $submitted_payload = $tmp_payload;
    }
}
if (empty($submitted_payload) && !empty($request_row['id'])) {
    $flat_payload = [];
    $vr = $conn->prepare("SELECT question_key, answer_value FROM biomech_runner_assessments WHERE parent_request_id = ? AND entry_type = 'response_value' ORDER BY id");
    if ($vr) {
        $parent_id = (int)$request_row['id'];
        $vr->bind_param('i', $parent_id);
        $vr->execute();
        $rs = $vr->get_result();
        while ($rs && ($row = $rs->fetch_assoc())) {
            $flat_payload[(string)$row['question_key']] = (string)($row['answer_value'] ?? '');
        }
        $vr->close();
    }
    $submitted_payload = $flat_payload;
}

if ($mode === 'invalid') {
    $conn->close();
    http_response_code(403);
    echo 'Access denied.';
    exit;
}

$injuries = [
    ['Low back pain', 'Lumbar strain/Sprain'],
    ['ITB syndrome', 'Compartment syndrome'],
    ['Knee pain (runner\'s knee)', 'Shin splints'],
    ['Ankle pain', 'Achilles tendonitis'],
    ['Foot pain', 'Plantar fasciitis']
];

if (!function_exists('flatten_running_assessment_payload')) {
    /**
     * @param mixed $value
     * @param array<string, string> $out
     */
    function flatten_running_assessment_payload($value, array &$out, string $prefix = ''): void
    {
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $next = $prefix === '' ? (string)$k : ($prefix . ' > ' . $k);
                flatten_running_assessment_payload($v, $out, $next);
            }
            return;
        }
        $out[$prefix] = is_scalar($value) ? (string)$value : '';
    }
}

$flattened_payload = [];
if (!empty($submitted_payload)) {
    flatten_running_assessment_payload($submitted_payload, $flattened_payload);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Runner Assessment | Premium Edition</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Outfit', sans-serif; background-color: #f0f2f5; }
        
        .glass-card {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.4);
            box-shadow: 0 10px 40px -10px rgba(0, 0, 0, 0.05);
        }

        .input-elegant {
            width: 100%;
            background: #ffffff;
            border: 1px solid #e1e5eb;
            border-radius: 14px;
            padding: 0.85rem 1.25rem;
            font-size: 0.9rem;
            font-weight: 500;
            color: #1e293b;
            box-shadow: inset 0 2px 4px 0 rgba(0, 0, 0, 0.02);
            transition: all 0.3s ease;
        }

        .input-elegant:focus {
            border-color: #6366f1;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.08);
            outline: none;
        }

        .check-box-wrapper {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem;
            border-radius: 1rem;
            border: 1px solid;
            transition: all 0.2s ease;
            cursor: pointer;
            border-color: #f1f5f9;
            background: #f8fafc;
        }

        .check-box-wrapper:hover {
            background: #eef2ff;
            border-color: #c7d2fe;
        }

        .check-box-wrapper.active {
            background: #4f46e5;
            border-color: #4f46e5;
            color: #ffffff;
            box-shadow: 0 10px 20px -8px rgba(165, 180, 252, 0.9);
        }

        .custom-check {
            width: 1.25rem;
            height: 1.25rem;
            border-radius: 0.375rem;
            border: 2px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s ease;
            background: white;
        }

        input:checked + .custom-check {
            border-color: #ffffff;
            background: #ffffff;
            color: #4f46e5;
        }

        .section-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            background: #f1f5f9;
            font-size: 10px;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.09em;
            color: #64748b;
            margin-bottom: 1.5rem;
        }

        .shimmer-btn {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, #4f46e5, #6366f1);
        }

        .shimmer-btn::after {
            content: '';
            position: absolute;
            top: -50%; width: 20%; height: 200%;
            background: rgba(255,255,255,0.2);
            transform: rotate(30deg);
            left: -30%;
            transition: left 0.5s;
        }

        .shimmer-btn:hover::after {
            left: 120%;
        }

        @media print {
            .no-print { display: none !important; }
            body { background: white; }
            .glass-card { box-shadow: none; border: 1px solid #eee; }
        }
    </style>
</head>
<body class="antialiased">

    <!-- Top Glow Header -->
    <div class="fixed top-0 left-0 w-full h-1 bg-gradient-to-r from-indigo-500 via-blue-500 to-indigo-500 z-[100]"></div>

    <div class="min-h-screen py-10 px-4 md:px-6 lg:px-8">
        
        <div class="max-w-5xl mx-auto space-y-8">
            
            <!-- Floating Navigation -->
            <nav class="flex justify-between items-center no-print px-4 mb-4">
                <a href="<?php echo ($mode === 'specialist_view' || $mode === 'specialist_draft') ? 'biomech_testing.php?registration_id=' . (int)$registration_id : '#'; ?>" class="flex items-center gap-2 text-slate-500 hover:text-indigo-600 font-bold transition-colors text-sm">
                    <i class="fas fa-arrow-left"></i>
                    <span><?php echo ($mode === 'specialist_view' || $mode === 'specialist_draft') ? 'Back to Biomechanics' : 'Running Assessment'; ?></span>
                </a>
                <div class="flex items-center gap-6">
                    <span class="flex items-center gap-2 text-xs font-black text-slate-400 uppercase tracking-widest">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span> SYSTEM ACTIVE
                    </span>
                    <button type="button" onclick="window.print()" class="text-slate-400 hover:text-indigo-600 transition-colors">
                        <i class="fas fa-print"></i>
                    </button>
                </div>
            </nav>

            <?php if ($notice !== ''): ?>
                <div class="px-5 py-3 rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-800 text-sm font-semibold"><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="px-5 py-3 rounded-2xl border border-rose-200 bg-rose-50 text-rose-700 text-sm font-semibold"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <!-- Main Form Card -->
            <div class="glass-card rounded-[3.5rem] p-1 shadow-2xl shadow-indigo-100/50">
                <div class="bg-white rounded-[3.4rem] p-8 md:p-14 md:pb-20">
                    
                    <!-- Header Section -->
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center border-b border-slate-50 pb-12 mb-12 gap-10">
                        <div class="space-y-6 max-w-xl">
                            <div class="flex items-center gap-4">
                                <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-indigo-600 to-blue-600 flex items-center justify-center text-white shadow-2xl shadow-indigo-200">
                                    <i class="fas fa-person-running text-2xl"></i>
                                </div>
                                <div>
                                    <h1 class="text-3xl font-black text-[#0a192f] tracking-tighter sm:text-4xl">Runner Assessment <span class="text-indigo-600 font-medium">Form</span></h1>
                                    <p class="text-sm text-slate-400 font-bold uppercase tracking-widest mt-1">Biomechanical Analysis Module | Unit GaitON</p>
                                </div>
                            </div>
                            
                            <div class="flex flex-wrap gap-3">
                                <span class="px-4 py-2 rounded-2xl bg-indigo-50 border border-indigo-100 text-indigo-700 text-[10px] font-black uppercase tracking-widest flex items-center gap-2">
                                    <i class="fas fa-calendar-alt"></i> <?php echo date('D, M j, Y'); ?>
                                </span>
                                <span class="px-4 py-2 rounded-2xl bg-slate-50 border border-slate-100 text-slate-500 text-[10px] font-black uppercase tracking-widest flex items-center gap-2">
                                    <i class="fas fa-fingerprint"></i> ID: #<?php echo str_pad($registration_id, 5, '0', STR_PAD_LEFT); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Athlete Profile Bubble -->
                        <div class="w-full md:w-auto p-4 bg-slate-50/50 rounded-3xl border border-slate-100 flex items-center gap-4 group cursor-default transition-all hover:bg-white hover:shadow-xl hover:shadow-slate-200">
                            <div class="w-14 h-14 rounded-2xl bg-white border border-slate-200 p-1">
                                <div class="w-full h-full rounded-xl bg-slate-100 flex items-center justify-center text-xl font-black text-slate-400 overflow-hidden">
                                    <?php echo strtoupper(substr($ath['full_name'] ?? 'A', 0, 1)); ?>
                                </div>
                            </div>
                            <div class="pr-6">
                                <p class="text-xs font-black text-slate-400 uppercase tracking-widest leading-none mb-1">Testing For</p>
                                <h3 class="text-sm font-black text-[#0a192f] line-clamp-1"><?php echo htmlspecialchars($ath['full_name'] ?? 'Guest Record'); ?></h3>
                                <p class="text-[10px] text-indigo-500 font-bold mt-0.5"><?php echo htmlspecialchars($ath['email'] ?? 'Individual Registration'); ?></p>
                            </div>
                        </div>
                    </div>

                    <?php if (!$readonly): ?>
                    <form id="runningAssessmentForm" class="space-y-16" method="POST">
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="request_id" value="<?php echo (int)$request_id; ?>">
                        <input type="hidden" name="submit_running_assessment" value="1">
                        <input type="hidden" id="assessmentPayload" name="assessment_payload" value="">
                        
                        <!-- 1. Physical Context -->
                        <section>
                            <span class="section-badge"><i class="fas fa-dna"></i> 01. Physical Metrics</span>
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-8">
                                <div class="space-y-2">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Age / Sex</label>
                                    <input type="text" class="input-elegant" placeholder="30 / M" value="<?php echo htmlspecialchars($ath['age'] ?? ''); ?> / <?php echo htmlspecialchars($ath['gender'] ?? ''); ?>">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Current Weight (kg)</label>
                                    <input type="text" name="weight" class="input-elegant" placeholder="00.0">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Current Height (cm)</label>
                                    <input type="text" name="height" class="input-elegant" placeholder="000">
                                </div>
                                <div class="space-y-2 opacity-60">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">System BMI</label>
                                    <input type="text" readonly class="input-elegant bg-slate-50 cursor-not-allowed" placeholder="AUTO CALC">
                                </div>
                            </div>
                        </section>

                        <!-- 2. Clinical History -->
                        <section>
                            <span class="section-badge"><i class="fas fa-clipboard-pulse"></i> 02. Clinical Context</span>
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-10">
                                <div class="md:col-span-8">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-3 block">Primary Complaint & Chief Concerns</label>
                                    <textarea name="primary_complaint" rows="4" class="input-elegant" placeholder="Detailed description of symptoms, performance decline, or specific pain points..."></textarea>
                                </div>
                                <div class="md:col-span-4 space-y-6">
                                    <div class="bg-indigo-50/50 p-6 rounded-3xl border border-indigo-100 flex flex-col justify-between h-full">
                                        <div class="space-y-6">
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-black text-slate-600 uppercase">Running Pain?</span>
                                                <div class="flex gap-2">
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_run" value="Yes" class="hidden"> YES</label>
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_run" value="No" class="hidden"> NO</label>
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-black text-slate-600 uppercase">Progression?</span>
                                                <div class="flex gap-2">
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_prog" value="ASC" class="hidden"> ASC</label>
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_prog" value="DESC" class="hidden"> DESC</label>
                                                </div>
                                            </div>
                                        </div>
                                        <p class="text-[9px] font-bold text-slate-400 mt-6 leading-tight italic">Select 'ASC' if pain increases with exertion, 'DESC' if it alleviates during activity.</p>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- 3. Alleviating Factors -->
                        <section class="bg-indigo-600 rounded-[2.5rem] p-10 text-white shadow-2xl shadow-indigo-200">
                            <h2 class="text-xs font-black uppercase tracking-widest opacity-60 mb-8"><i class="fas fa-hand-holding-medical"></i> Mitigation Factors</h2>
                            <div class="grid grid-cols-2 md:grid-cols-5 gap-6">
                                <?php foreach (['STRETCHING', 'STRENGTH', 'RECOVERY', 'NUTRITION'] as $f): ?>
                                <label class="group flex flex-col items-center gap-4 cursor-pointer">
                                    <div class="w-14 h-14 rounded-2xl bg-white/10 flex items-center justify-center transition-all group-hover:bg-white/20 group-has-[:checked]:bg-white group-has-[:checked]:text-indigo-600">
                                        <i class="fas fa-check scale-50 opacity-0 group-has-[:checked]:scale-100 group-has-[:checked]:opacity-100 transition-all"></i>
                                        <input type="checkbox" name="mitigation_factors[]" value="<?php echo $f; ?>" class="hidden peer">
                                    </div>
                                    <span class="text-[10px] font-black uppercase tracking-widest text-white/80 group-hover:text-white transition-colors"><?php echo $f; ?></span>
                                </label>
                            <?php endforeach; ?>
                            </div>
                            <div class="mt-10 border-t border-white/20 pt-8">
                                <label class="text-[10px] font-black uppercase tracking-widest text-white/50 mb-3 block">Secondary Mitigation Strategies</label>
                                <input type="text" name="secondary_mitigation" class="w-full bg-white/10 border-none rounded-2xl px-6 py-4 text-sm font-bold placeholder:text-white/30 focus:bg-white/20 outline-none transition-all" placeholder="Enter other techniques...">
                            </div>
                        </section>

                        <!-- 4. Pathological Matrix -->
                        <section>
                            <div class="flex justify-between items-end mb-8">
                                <div>
                                    <span class="section-badge"><i class="fas fa-history"></i> 03. Past Injury History</span>
                                    <h3 class="text-lg font-black text-[#0a192f] tracking-tight">Injury Matrix Evaluation</h3>
                                </div>
                                <div class="flex gap-4 mb-2">
                                    <span class="flex items-center gap-2 text-[10px] font-black text-slate-400 uppercase"><span class="w-2 h-2 rounded bg-indigo-500"></span> Right</span>
                                    <span class="flex items-center gap-2 text-[10px] font-black text-slate-400 uppercase"><span class="w-2 h-2 rounded bg-blue-400"></span> Left</span>
                                    <span class="flex items-center gap-2 text-[10px] font-black text-slate-400 uppercase"><span class="w-2 h-2 rounded bg-slate-300"></span> Run Related</span>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <?php 
                                $all_injuries = [
                                    'Low back pain','ITB syndrome','Knee pain','Ankle pain','Foot pain',
                                    'Compartment syndrome','Shin splints','Achilles tendonitis','Plantar fasciitis','Hamstring strain'
                                ];
                                foreach($all_injuries as $injury): 
                                    $slug = strtolower(str_replace(' ', '_', $injury));
                                ?>
                                <div class="p-6 bg-slate-50 border border-slate-100 rounded-3xl flex items-center justify-between hover:bg-white hover:shadow-xl hover:shadow-slate-100 transition-all duration-300">
                                    <span class="text-sm font-black text-slate-700"><?php echo $injury; ?></span>
                                    <div class="flex gap-3">
                                        <label class="w-8 h-8 rounded-lg bg-indigo-100 flex items-center justify-center cursor-pointer has-[:checked]:bg-indigo-600 has-[:checked]:text-white transition-colors" title="Right"><input type="checkbox" name="injury_<?php echo $slug; ?>[]" value="Right" class="hidden"> <span class="text-[9px] font-black">R</span></label>
                                        <label class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center cursor-pointer has-[:checked]:bg-blue-600 has-[:checked]:text-white transition-colors" title="Left"><input type="checkbox" name="injury_<?php echo $slug; ?>[]" value="Left" class="hidden"> <span class="text-[9px] font-black">L</span></label>
                                        <label class="w-8 h-8 rounded-lg bg-slate-200 flex items-center justify-center cursor-pointer has-[:checked]:bg-slate-800 has-[:checked]:text-white transition-colors" title="Run Related"><input type="checkbox" name="injury_<?php echo $slug; ?>[]" value="RunRelated" class="hidden"> <span class="text-[9px] font-black">RR</span></label>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <!-- 5. Training Stats -->
                        <section class="grid grid-cols-1 md:grid-cols-2 gap-10">
                            <div class="space-y-6">
                                <span class="section-badge"><i class="fas fa-chart-area"></i> 04. Training Profile</span>
                                <div class="grid grid-cols-2 gap-6">
                                    <div class="space-y-2">
                                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Volume (km/wk)</label>
                                        <input type="text" name="training_volume" class="input-elegant" placeholder="00">
                                    </div>
                                    <div class="md:col-span-1 p-2 bg-white border border-slate-100 rounded-2xl shadow-sm">
                                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 ml-1">Training Days/Wk</p>
                                            <input type="number" name="training_days_wk" placeholder="0" class="w-full p-2 bg-slate-50 rounded-xl border-none text-xs font-bold text-slate-700 outline-none">
                                        </div>
                                        <div class="md:col-span-1 p-2 bg-white border border-slate-100 rounded-2xl shadow-sm">
                                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 ml-1">Months/Yr</p>
                                            <input type="number" name="training_months_yr" placeholder="0" class="w-full p-2 bg-slate-50 rounded-xl border-none text-xs font-bold text-slate-700 outline-none">
                                        </div>
                                        <div class="md:col-span-1 p-2 bg-white border border-slate-100 rounded-2xl shadow-sm">
                                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 ml-1">Avg Pace</p>
                                            <input type="text" name="training_avg_pace" placeholder="min/km" class="w-full p-2 bg-slate-50 rounded-xl border-none text-xs font-bold text-slate-700 outline-none">
                                        </div>
                                </div>
                                <div class="pt-4">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-3 block">Athlete Experience Level</label>
                                    <div class="md:col-span-2 p-2 bg-slate-50 border border-slate-100 rounded-[1.75rem] flex gap-2">
                                        <label class="flex-1 text-center py-3 rounded-xl cursor-pointer text-xs font-black tracking-tight transition-all has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow-lg select-none uppercase"><input type="radio" name="athlete_level" value="Recreational" class="hidden" checked> Recreational</label>
                                        <label class="flex-1 text-center py-3 rounded-xl cursor-pointer text-xs font-black tracking-tight transition-all has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow-lg select-none uppercase"><input type="radio" name="athlete_level" value="Competitive" class="hidden"> Competitive</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <span class="section-badge"><i class="fas fa-socks"></i> 05. Equipment</span>
                                <div class="space-y-6">
                                    <div>
                                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-2 block">Current Footwear Selection</label>
                                        <input type="text" name="footwear" class="input-elegant" placeholder="Manufacturer & Model Details">
                                    </div>
                                    <div class="grid grid-cols-2 gap-6">
                                        <div>
                                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-2 block">Duration (Months)</label>
                                            <input type="text" name="footwear_duration" class="input-elegant" placeholder="00">
                                        </div>
                                        <div>
                                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-2 block">Orthotics?</label>
                                            <div class="flex gap-2">
                                                <label class="flex-1 text-center py-3 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:bg-slate-800 has-[:checked]:text-white text-[10px] font-black transition-all uppercase"><input type="radio" name="orthotics" value="Yes" class="hidden"> YES</label>
                                                <label class="flex-1 text-center py-3 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:bg-slate-800 has-[:checked]:text-white text-[10px] font-black transition-all uppercase"><input type="radio" name="orthotics" value="No" class="hidden" checked> NO</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-6 bg-slate-50 border border-slate-100 rounded-3xl">
                                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4">Current Pain Level (0-10)</p>
                                    <input type="range" name="pain_level" min="0" max="10" step="1" value="0" class="w-full h-2 bg-indigo-100 rounded-lg appearance-none cursor-pointer accent-indigo-600">
                                    <div class="flex justify-between mt-2 text-[10px] font-black text-slate-400">
                                        <span>0 (NONE)</span>
                                        <span>10 (SEVERE)</span>
                                    </div>
                                </div>
                                    <div class="p-6 bg-slate-50 border border-slate-100 rounded-3xl">
                                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4">Comfort Perception</p>
                                        <div class="flex flex-wrap gap-2">
                                            <label class="px-4 py-2 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-500 has-[:checked]:bg-indigo-600 has-[:checked]:text-white has-[:checked]:shadow-lg uppercase">
                                                <input type="radio" name="comfort" value="Exceptional" class="hidden"> Exceptional
                                            </label>
                                            <label class="px-4 py-2 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-500 has-[:checked]:bg-indigo-600 has-[:checked]:text-white has-[:checked]:shadow-lg uppercase">
                                                <input type="radio" name="comfort" value="Adequate" class="hidden" checked> Adequate
                                            </label>
                                            <label class="px-4 py-2 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-red-500 has-[:checked]:bg-red-600 has-[:checked]:text-white has-[:checked]:shadow-lg uppercase">
                                                <input type="radio" name="comfort" value="Strenuous" class="hidden"> Strenuous
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>

                        <!-- Final Section: Clinical Summary -->
                        <section>
                            <span class="section-badge"><i class="fas fa-comment-medical"></i> 06. Professional Summary</span>
                            <div class="bg-indigo-50/30 p-8 rounded-[2.5rem] border border-dashed border-indigo-200">
                                <label class="text-[10px] font-black text-indigo-400 uppercase tracking-widest ml-1 mb-4 block">Assessment Narrative & Clinical Advice</label>
                                <textarea name="clinical_summary" rows="6" class="input-elegant bg-white/80" placeholder="Provide a holistic summary of clinical findings here..."></textarea>
                            </div>
                        </section>

                        <!-- Submission Panel -->
                        <footer class="flex flex-col md:flex-row justify-between items-center gap-8 pt-16 border-t border-slate-50 no-print">
                            <div class="hidden md:flex items-center gap-4 py-2 px-6 bg-slate-50 rounded-2xl border border-slate-100">
                                <div class="w-8 h-8 rounded-full bg-slate-200 flex items-center justify-center text-slate-400">
                                    <i class="fas fa-lock text-xs"></i>
                                </div>
                                <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest leading-normal">Encrypted Submission<br>Sports Science Engine Port 443</p>
                            </div>
                            
                            <div class="flex flex-col sm:flex-row gap-4 w-full md:w-auto">
                                <button type="submit" class="shimmer-btn px-14 py-5 rounded-3xl text-white font-black text-xs uppercase tracking-widest shadow-2xl shadow-indigo-200 transition-all transform hover:-translate-y-1 active:scale-95 flex items-center justify-center gap-3">
                                    Secure Transfer <i class="fas fa-paper-plane text-base"></i>
                                </button>
                            </div>
                        </footer>

                    </form>
                    <?php else: ?>
                        <div class="space-y-6">
                            <div class="rounded-3xl border border-slate-100 bg-slate-50 p-6">
                                <h2 class="text-xl font-black text-[#0a192f] mb-2">Submitted Running Assessment</h2>
                                <p class="text-sm text-slate-500">Athlete selections and responses captured from the assessment form.</p>
                                <div class="mt-3 text-xs text-slate-600">
                                    <p><span class="font-bold text-slate-700">Recipient:</span> <?php echo htmlspecialchars((string)($request_row['recipient_email'] ?? ($ath['email'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="mt-1"><span class="font-bold text-slate-700">Submitted at:</span> <?php echo htmlspecialchars((string)($request_row['submitted_at'] ?? '—'), ENT_QUOTES, 'UTF-8'); ?></p>
                                </div>
                            </div>

                            <div class="rounded-3xl border border-slate-100 overflow-hidden">
                                <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                                    <h3 class="text-sm font-black text-slate-700 uppercase tracking-widest">Response Details</h3>
                                </div>
                                <div class="max-h-[65vh] overflow-y-auto">
                                    <?php if (empty($flattened_payload)): ?>
                                        <p class="p-6 text-sm text-slate-500">No response values were captured.</p>
                                    <?php else: ?>
                                        <table class="w-full text-sm">
                                            <thead>
                                                <tr class="bg-white border-b border-slate-100">
                                                    <th class="text-left p-3 font-bold text-slate-600">Field</th>
                                                    <th class="text-left p-3 font-bold text-slate-600">Selection</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($flattened_payload as $key => $value): ?>
                                                <tr class="border-b border-slate-100">
                                                    <td class="p-3 text-slate-600"><?php echo htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td class="p-3 text-slate-800 font-medium"><?php echo htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- System Padding -->
            <div class="h-20 no-print"></div>

        </div>
    </div>

<script>
(function () {
    var form = document.getElementById('runningAssessmentForm');
    var payloadField = document.getElementById('assessmentPayload');
    if (!form || !payloadField) return;

    var autoIndex = 0;
    var elements = form.querySelectorAll('input, textarea, select');
    elements.forEach(function (el) {
        if (el.type === 'hidden' || el.name === 'assessment_payload') return;
        if (!el.name && !el.id) {
            autoIndex += 1;
            el.setAttribute('data-auto-key', 'field_' + autoIndex);
        }
    });

    form.addEventListener('submit', function () {
        var payload = {};
        var grouped = {};
        var nodes = form.querySelectorAll('input, textarea, select');

        nodes.forEach(function (el) {
            if (el.type === 'hidden' || el.name === 'assessment_payload') return;

            var key = el.name || el.id || el.getAttribute('data-auto-key');
            if (!key) return;

            if (el.type === 'radio') {
                if (el.checked) payload[key] = el.value || 'selected';
                return;
            }

            if (el.type === 'checkbox') {
                if (!grouped[key]) grouped[key] = [];
                if (el.checked) grouped[key].push(el.value || 'selected');
                return;
            }

            payload[key] = el.value || '';
        });

        Object.keys(grouped).forEach(function (k) {
            payload[k] = grouped[k];
        });

        payloadField.value = JSON.stringify(payload);
    });
})();
</script>
</body>
</html>
<?php $conn->close(); ?>
