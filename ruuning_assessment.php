<?php
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header("Location: login.html");
    exit;
}

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) {
    die("Database connection failed.");
}
$conn->set_charset('utf8mb4');

$user_id = (int)($_SESSION['user_id'] ?? 0);
$registration_id = (int)($_GET['registration_id'] ?? 0);

$ath = null;
if ($registration_id > 0) {
    $st = $conn->prepare("SELECT * FROM registrations WHERE id = ? LIMIT 1");
    $st->bind_param("i", $registration_id);
    $st->execute();
    $ath = $st->get_result()->fetch_assoc();
    $st->close();
}

$injuries = [
    ['Low back pain', 'Lumbar strain/Sprain'],
    ['ITB syndrome', 'Compartment syndrome'],
    ['Knee pain (runner\'s knee)', 'Shin splints'],
    ['Ankle pain', 'Achilles tendonitis'],
    ['Foot pain', 'Plantar fasciitis']
];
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
            @apply flex items-center gap-3 p-3 rounded-2xl border transition-all cursor-pointer;
            border-color: #f1f5f9;
            background: #f8fafc;
        }

        .check-box-wrapper:hover {
            @apply bg-indigo-50 border-indigo-100;
        }

        .check-box-wrapper.active {
            @apply bg-indigo-600 border-indigo-600 text-white shadow-lg shadow-indigo-200;
        }

        .custom-check {
            @apply w-5 h-5 rounded-md border-2 border-slate-200 flex items-center justify-center transition-all;
            background: white;
        }

        input:checked + .custom-check {
            @apply border-white bg-white text-indigo-600;
        }

        .section-badge {
            @apply inline-flex items-center gap-2 px-3 py-1 rounded-full bg-slate-100 text-[10px] font-black uppercase tracking-widest text-slate-500 mb-6;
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
                <a href="specialist_dashboard.php" class="flex items-center gap-2 text-slate-500 hover:text-indigo-600 font-bold transition-colors text-sm">
                    <i class="fas fa-arrow-left"></i>
                    <span>Control Center</span>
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

                    <form class="space-y-16" method="POST">
                        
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
                                    <input type="text" class="input-elegant" placeholder="00.0">
                                </div>
                                <div class="space-y-2">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Current Height (cm)</label>
                                    <input type="text" class="input-elegant" placeholder="000">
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
                                    <textarea rows="4" class="input-elegant" placeholder="Detailed description of symptoms, performance decline, or specific pain points..."></textarea>
                                </div>
                                <div class="md:col-span-4 space-y-6">
                                    <div class="bg-indigo-50/50 p-6 rounded-3xl border border-indigo-100 flex flex-col justify-between h-full">
                                        <div class="space-y-6">
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-black text-slate-600 uppercase">Running Pain?</span>
                                                <div class="flex gap-2">
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_run" class="hidden"> YES</label>
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_run" class="hidden"> NO</label>
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-between">
                                                <span class="text-xs font-black text-slate-600 uppercase">Progression?</span>
                                                <div class="flex gap-2">
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_prog" class="hidden"> ASC</label>
                                                    <label class="px-3 py-1.5 rounded-xl cursor-pointer text-[10px] font-black transition-all border border-slate-200 hover:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white"><input type="radio" name="p_prog" class="hidden"> DESC</label>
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
                                <?php foreach(['Medication','Rest','Stretching','Heat/Cold','Massage'] as $f): ?>
                                <label class="group flex flex-col items-center gap-4 cursor-pointer">
                                    <div class="w-14 h-14 rounded-2xl bg-white/10 flex items-center justify-center transition-all group-hover:bg-white/20 group-has-[:checked]:bg-white group-has-[:checked]:text-indigo-600">
                                        <i class="fas fa-check scale-50 opacity-0 group-has-[:checked]:scale-100 group-has-[:checked]:opacity-100 transition-all"></i>
                                        <input type="checkbox" class="hidden peer">
                                    </div>
                                    <span class="text-[10px] font-black uppercase tracking-widest text-white/80 group-hover:text-white transition-colors"><?php echo $f; ?></span>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="mt-10 border-t border-white/20 pt-8">
                                <label class="text-[10px] font-black uppercase tracking-widest text-white/50 mb-3 block">Secondary Mitigation Strategies</label>
                                <input type="text" class="w-full bg-white/10 border-none rounded-2xl px-6 py-4 text-sm font-bold placeholder:text-white/30 focus:bg-white/20 outline-none transition-all" placeholder="Enter other techniques...">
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
                                foreach($all_injuries as $injury): ?>
                                <div class="p-6 bg-slate-50 border border-slate-100 rounded-3xl flex items-center justify-between hover:bg-white hover:shadow-xl hover:shadow-slate-100 transition-all duration-300">
                                    <span class="text-sm font-black text-slate-700"><?php echo $injury; ?></span>
                                    <div class="flex gap-3">
                                        <label class="w-8 h-8 rounded-lg bg-indigo-100 flex items-center justify-center cursor-pointer has-[:checked]:bg-indigo-600 has-[:checked]:text-white transition-colors" title="Right"><input type="checkbox" class="hidden"> <span class="text-[9px] font-black">R</span></label>
                                        <label class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center cursor-pointer has-[:checked]:bg-blue-600 has-[:checked]:text-white transition-colors" title="Left"><input type="checkbox" class="hidden"> <span class="text-[9px] font-black">L</span></label>
                                        <label class="w-8 h-8 rounded-lg bg-slate-200 flex items-center justify-center cursor-pointer has-[:checked]:bg-slate-800 has-[:checked]:text-white transition-colors" title="Run Related"><input type="checkbox" class="hidden"> <span class="text-[9px] font-black">RR</span></label>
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
                                        <input type="text" class="input-elegant" placeholder="00">
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Days / Wk</label>
                                        <input type="text" class="input-elegant" placeholder="0">
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Months / Yr</label>
                                        <input type="text" class="input-elegant" placeholder="0">
                                    </div>
                                    <div class="space-y-2">
                                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Avg Pace</label>
                                        <input type="text" class="input-elegant" placeholder="min/km">
                                    </div>
                                </div>
                                <div class="pt-4">
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-3 block">Athlete Experience Level</label>
                                    <div class="flex p-1 bg-slate-100 rounded-2xl">
                                        <label class="flex-1 text-center py-3 rounded-xl cursor-pointer text-xs font-black tracking-tight transition-all has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow-lg select-none uppercase"><input type="radio" name="lvl" class="hidden" checked> Recreational</label>
                                        <label class="flex-1 text-center py-3 rounded-xl cursor-pointer text-xs font-black tracking-tight transition-all has-[:checked]:bg-white has-[:checked]:text-indigo-600 has-[:checked]:shadow-lg select-none uppercase"><input type="radio" name="lvl" class="hidden"> Competitive</label>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="space-y-6">
                                <span class="section-badge"><i class="fas fa-socks"></i> 05. Equipment</span>
                                <div class="space-y-6">
                                    <div>
                                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-2 block">Current Footwear Selection</label>
                                        <input type="text" class="input-elegant" placeholder="Manufacturer & Model Details">
                                    </div>
                                    <div class="grid grid-cols-2 gap-6">
                                        <div>
                                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-2 block">Duration (Months)</label>
                                            <input type="text" class="input-elegant" placeholder="00">
                                        </div>
                                        <div>
                                            <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1 mb-2 block">Orthotics?</label>
                                            <div class="flex gap-2">
                                                <label class="flex-1 text-center py-3 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:bg-slate-800 has-[:checked]:text-white text-[10px] font-black transition-all uppercase"><input type="radio" name="o" class="hidden"> YES</label>
                                                <label class="flex-1 text-center py-3 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:bg-slate-800 has-[:checked]:text-white text-[10px] font-black transition-all uppercase"><input type="radio" name="o" class="hidden" checked> NO</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-6 bg-slate-50 border border-slate-100 rounded-3xl">
                                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4">Comfort Perception</p>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-[10px] font-black text-slate-500 hover:border-indigo-500 hover:text-indigo-600 transition-all uppercase">Exceptional</button>
                                            <button type="button" class="px-4 py-2 rounded-xl bg-indigo-600 text-[10px] font-black text-white shadow-lg shadow-indigo-200 uppercase">Adequate</button>
                                            <button type="button" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-[10px] font-black text-slate-500 hover:border-red-500 hover:text-red-600 transition-all uppercase">Strenuous</button>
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
                                <textarea rows="6" class="input-elegant bg-white/80" placeholder="Provide a holistic summary of clinical findings here..."></textarea>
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
                                <button type="button" onclick="window.print()" class="px-10 py-5 rounded-2xl bg-white border-2 border-slate-100 text-slate-500 font-black text-xs uppercase tracking-widest hover:border-slate-300 transition-all flex items-center justify-center gap-3">
                                    <i class="fas fa-file-pdf text-base"></i> Export Data
                                </button>
                                <button type="submit" class="shimmer-btn px-14 py-5 rounded-3xl text-white font-black text-xs uppercase tracking-widest shadow-2xl shadow-indigo-200 transition-all transform hover:-translate-y-1 active:scale-95 flex items-center justify-center gap-3">
                                    Secure Transfer <i class="fas fa-paper-plane text-base"></i>
                                </button>
                            </div>
                        </footer>

                    </form>
                </div>
            </div>
            
            <!-- System Padding -->
            <div class="h-20 no-print"></div>

        </div>
    </div>

</body>
</html>
<?php $conn->close(); ?>