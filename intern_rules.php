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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Rules &amp; Regulations | Intern</title>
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
    <aside id="mobile-sidebar" class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 md:z-10 md:shadow-sm transition duration-300 ease-in-out flex flex-col flex-shrink-0 min-h-0 overflow-hidden" >
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Sports Science Engine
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
                <span class="font-bold">Sports Science Engine</span>
            </div>
            <a href="intern_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-4xl">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-[#0a192f]">Rules and Regulations for the Interns</h1>
                <p class="text-slate-500 text-sm mt-1">SIXS S Sports Solutions - Center for Sports Science, Kanteerava Stadium, Bangalore</p>
            </div>

            <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl p-6 md:p-8 space-y-4 text-[#0a192f] text-sm leading-relaxed">
                <ul class="space-y-3 list-disc list-inside pl-2">
                    <li>Interns must maintain personal and workplace hygiene at all times.</li>
                    <li>Replace all equipment (mats, bands, weights, electrodes etc.) to their designated place after every use.</li>
                    <li><strong class="text-slate-900">Report on time as per the assigned schedule.</strong> Maximum reporting time: 9:30 am. Late arrivals beyond 10 minutes require prior intimation; otherwise 1 day of extension.</li>
                    <li>Students are eligible to take <strong class="text-slate-900">1 Sick Leave and 1 Casual Leave</strong> in the period of internship. Extension will be at the end of their internship only if more than 2 days of leave.</li>
                    <li>Attendance will be recorded daily and considered for completion certificate eligibility.</li>
                    <li>Maintain professional behavior with clients, staff, and athletes.</li>
                    <li>Use polite language and maintain confidentiality of patient information.</li>
                    <li>Mobile phone use during working hours is strictly limited to clinical purposes.</li>
                    <li>Always assist under supervision and avoid independent decision-making without senior guidance.</li>
                    <li>Record treatment notes accurately and update the therapist in charge.</li>
                    <li>Handle all equipment with care and report any malfunction immediately.</li>
                    <li>Participate actively in case discussions, demonstrations, and classes.</li>
                    <li>Maintain a weekly logbook of clinical activities and learning outcomes.</li>
                    <li>Seek feedback regularly to improve knowledge and skills.</li>
                    <li>Interns must wear sports attire and closed-toe shoes.</li>
                    <li>Long hair must be tied neatly; nails must be trimmed.</li>
                    <li>No strong perfumes, flashy accessories, or casual attire allowed.</li>
                    <li>Always greet patients politely and explain procedures clearly.</li>
                    <li>Immediately inform staff in case of injury, spillage, or any unsafe situation.</li>
                    <li>Never operate electrical or mechanical equipment without prior instruction.</li>
                    <li>Maintain daily patient records in prescribed formats.</li>
                    <li>Submit reports or assignments by the given deadlines.</li>
                    <li><strong class="text-red-600">Any violation of rules, misconduct, or negligence may lead to termination of internship.</strong></li>
                    <li>Certificate completion: 3 months.</li>
                    <li><strong class="text-slate-900">No photos &amp; videos of patients</strong> to be taken without written consent from Centre &amp; Athlete.</li>
                </ul>

                <div class="pt-6 mt-6 border-t border-white/50">
                    <p class="text-slate-500 font-semibold mb-2">Any information regarding internship, contact:</p>
                    <p class="text-blue-600 font-medium">Dr. Gayatri / Dr. Pravallika</p>
                    <p class="text-slate-700 mt-1">+91 9730324664 / 7286906307</p>
                </div>
            </div>
        </div>
    </main>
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
