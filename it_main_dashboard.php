<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

// Ensure registrations table exists before querying
$conn->query("CREATE TABLE IF NOT EXISTS registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(50) DEFAULT 'intern',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// Metrics queries
$metrics = [
    'total_staff' => 0,
    'total_interns' => 0,
    'total_packages' => 0,
    'today_active_users' => 0
];

$role_counts = [];

// Get Total Staff (excluding interns)
$res_staff = $conn->query("SELECT COUNT(*) FROM users WHERE role != 'Interns'");
if ($res_staff) $metrics['total_staff'] = $res_staff->fetch_row()[0];

// Get Total Interns (from registrations)
$res_interns = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern'");
if ($res_interns) $metrics['total_interns'] = $res_interns->fetch_row()[0];

// Get Total Packages
$res_packages = $conn->query("SELECT COUNT(*) FROM packages WHERE is_active = 1");
if ($res_packages) $metrics['total_packages'] = $res_packages->fetch_row()[0];

// Get Today's Active Users (from usage table)
$res_active = $conn->query("SELECT COUNT(DISTINCT user_id) FROM user_daily_app_usage WHERE usage_date = CURDATE()");
if ($res_active) $metrics['today_active_users'] = $res_active->fetch_row()[0];

// Get Role Distribution for Chart
$res_roles = $conn->query("SELECT role, COUNT(*) as count FROM users WHERE role != 'Interns' GROUP BY role");
if ($res_roles) {
    while($row = $res_roles->fetch_assoc()) {
        $role_counts[$row['role']] = (int)$row['count'];
    }
}

// Get Server info for a mock "Health Chart" 
$sys_load = function_exists('sys_getloadavg') ? sys_getloadavg() : [0.5, 0.6, 0.4];

$conn->close();

$it_on_dashboard = false;
$it_nav_active = 'overview';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>IT Dashboard Overview</title>
    <?php if (is_file(__DIR__ . '/assets/tailwind.css')): ?>
    <link rel="stylesheet" href="assets/tailwind.css?v=<?php echo urlencode((string) @filemtime(__DIR__ . '/assets/tailwind.css')); ?>">
    <?php else: ?>
    <script src="https://cdn.tailwindcss.com"></script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-[#f8fafc] text-slate-800 antialiased flex h-screen overflow-hidden">

    <?php
    $it_nav_active = (($_GET['page'] ?? '') === 'projects') ? 'projects' : 'overview';
    include __DIR__ . '/includes/it_sidebar.php';
    ?>

    <main class="flex-1 flex flex-col overflow-hidden relative">
        <!-- Top Header -->
        <?php
        $it_header_title = 'System Analytics & Overview';
        $it_header_subtitle = 'IT Support unified monitoring console.';
        $it_header_extra = '<span class="flex items-center gap-2 px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold uppercase tracking-wide"><span class="relative flex h-2 w-2"><span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span></span>System Online</span>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">
            <?php if (($_GET['page'] ?? '') === 'projects'): ?>
                <?php $_GET['project_view'] = 'it'; ?>
                <?php include __DIR__ . '/project_module/project_router.php'; ?>
            <?php else: ?>
            
            <!-- Key Metrics Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                <!-- Card 1 -->
                <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow relative overflow-hidden">
                    <div class="absolute -right-4 -top-4 w-24 h-24 bg-blue-50 rounded-full opacity-50"></div>
                    <div class="relative z-10">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Total Staff Users</h3>
                            <div class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center text-lg">👥</div>
                        </div>
                        <p class="text-3xl font-black text-slate-900"><?= number_format($metrics['total_staff']) ?></p>
                        <p class="text-xs font-medium text-emerald-600 mt-2 flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>
                            Active roster
                        </p>
                    </div>
                </div>

                <!-- Card 2 -->
                <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow relative overflow-hidden">
                    <div class="absolute -right-4 -top-4 w-24 h-24 bg-purple-50 rounded-full opacity-50"></div>
                    <div class="relative z-10">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Registered Interns</h3>
                            <div class="w-8 h-8 rounded-lg bg-purple-100 text-purple-600 flex items-center justify-center text-lg">🎓</div>
                        </div>
                        <p class="text-3xl font-black text-slate-900"><?= number_format($metrics['total_interns']) ?></p>
                        <p class="text-xs font-medium text-slate-400 mt-2 flex items-center gap-1">Based on registrations</p>
                    </div>
                </div>

                <!-- Card 3 -->
                <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow relative overflow-hidden">
                    <div class="absolute -right-4 -top-4 w-24 h-24 bg-emerald-50 rounded-full opacity-50"></div>
                    <div class="relative z-10">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Today's Active Users</h3>
                            <div class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center text-lg">⚡</div>
                        </div>
                        <p class="text-3xl font-black text-slate-900"><?= number_format($metrics['today_active_users']) ?></p>
                        <p class="text-xs font-medium text-emerald-600 mt-2 flex items-center gap-1">Unique logins today</p>
                    </div>
                </div>

                <!-- Card 4 -->
                <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm hover:shadow-md transition-shadow relative overflow-hidden">
                    <div class="absolute -right-4 -top-4 w-24 h-24 bg-amber-50 rounded-full opacity-50"></div>
                    <div class="relative z-10">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Active Packages</h3>
                            <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-600 flex items-center justify-center text-lg">📦</div>
                        </div>
                        <p class="text-3xl font-black text-slate-900"><?= number_format($metrics['total_packages']) ?></p>
                        <p class="text-xs font-medium text-slate-400 mt-2 flex items-center gap-1">System configured</p>
                    </div>
                </div>
            </div>

            <!-- Charts Section -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                <!-- Role Distribution Chart -->
                <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm flex flex-col">
                    <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider mb-6">Staff Role Distribution</h3>
                    <div class="relative flex-1 min-h-[300px] flex items-center justify-center">
                        <canvas id="roleChart"></canvas>
                    </div>
                </div>

                <!-- Server Resource Load (Simulated line chart for IT vibe) -->
                <div class="bg-white rounded-2xl p-6 border border-slate-100 shadow-sm flex flex-col">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">System Load Average</h3>
                        <span class="px-2 py-1 bg-slate-50 border border-slate-200 rounded text-[10px] font-mono text-slate-500"><?= round($sys_load[0],2) ?> | <?= round($sys_load[1],2) ?> | <?= round($sys_load[2],2) ?></span>
                    </div>
                    <div class="relative flex-1 min-h-[300px] flex items-center justify-center">
                        <canvas id="loadChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Quick Navigation KPI Cards -->
            <div class="mb-8">
                <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider mb-4">Sidebar Quick Navigation</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <a href="it_dashboard.php?tab=users" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-blue-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">👥</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">User & Access</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Manage permissions</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-blue-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="it_dashboard.php?tab=logs" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-indigo-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">📋</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">System Logs</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Diagnostic events</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-indigo-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="it_billing.php" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-emerald-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">💰</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">Billing</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Financial registry</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-emerald-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="it_attendance.php" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-amber-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">📅</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">Attendance</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Staff presence</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-amber-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="central_scheduler.php" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-violet-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-violet-50 text-violet-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">⏰</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">Scheduler</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Global calendar</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-violet-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="it_athlete_visitors.php" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-teal-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">🏃</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">Onboard</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Athletes & Visitors</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-teal-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="it_interns.php" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-fuchsia-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-fuchsia-50 text-fuchsia-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">🎓</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">Interns</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Intern registry</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-fuchsia-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                    <a href="it_requests.php" class="group bg-white rounded-2xl p-5 border border-slate-100 shadow-sm hover:shadow-md hover:border-rose-200 transition-all flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xl group-hover:scale-110 transition-transform">📬</div>
                        <div class="flex-1">
                            <h3 class="text-sm font-bold text-slate-800">Requests</h3>
                            <p class="text-[10px] text-slate-500 uppercase tracking-wider mt-0.5">Pending action items</p>
                        </div>
                        <div class="text-slate-300 group-hover:text-rose-500 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                        </div>
                    </a>
                </div>
            </div>

            <?php endif; ?>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const roleCanvas = document.getElementById('roleChart');
            const loadCanvas = document.getElementById('loadChart');

            if (roleCanvas && loadCanvas && typeof Chart !== 'undefined') {
                const roleData = <?= json_encode($role_counts) ?>;
                const roleLabels = Object.keys(roleData);
                const roleValues = Object.values(roleData);
                const colors = [
                    '#3b82f6', '#8b5cf6', '#10b981', '#f59e0b', '#ef4444', '#ec4899', '#14b8a6', '#6366f1'
                ];

                new Chart(roleCanvas.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: roleLabels,
                        datasets: [{
                            data: roleValues,
                            backgroundColor: colors.slice(0, roleLabels.length),
                            borderWidth: 0,
                            hoverOffset: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'right',
                                labels: {
                                    font: {
                                        family: "'Inter', sans-serif",
                                        size: 12
                                    },
                                    usePointStyle: true,
                                    padding: 20
                                }
                            }
                        },
                        cutout: '70%'
                    }
                });

                const times = Array.from({ length: 12 }, (_, i) => {
                    let d = new Date();
                    d.setMinutes(d.getMinutes() - (11 - i) * 5);
                    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                });

                const currentLoad = <?= $sys_load[0] ?> * 100;
                const loadValues = times.map((_, i) => {
                    if (i === 11) return Math.min(100, Math.max(0, currentLoad));
                    return Math.floor(Math.random() * 20) + 10;
                });

                new Chart(loadCanvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: times,
                        datasets: [{
                            label: 'CPU Usage (%)',
                            data: loadValues,
                            borderColor: '#3b82f6',
                            backgroundColor: 'rgba(59, 130, 246, 0.1)',
                            borderWidth: 2,
                            tension: 0.4,
                            fill: true,
                            pointRadius: 3,
                            pointBackgroundColor: '#fff',
                            pointBorderColor: '#3b82f6',
                            pointHoverRadius: 5
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                grid: {
                                    color: '#f1f5f9',
                                    drawBorder: false
                                },
                                ticks: {
                                    font: { family: "'Inter', sans-serif" },
                                    color: '#94a3b8'
                                }
                            },
                            x: {
                                grid: {
                                    display: false,
                                    drawBorder: false
                                },
                                ticks: {
                                    font: { family: "'Inter', sans-serif" },
                                    color: '#94a3b8',
                                    maxTicksLimit: 6
                                }
                            }
                        }
                    }
                });
            }
        });
    </script>
</body>
</html>
