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

$faq = [
    'How can a candidate join the internship program?' => 'A candidate can join either through the Batch Internship Program or as an Independent Intern.',
    'Is registration mandatory for all interns?' => 'Yes, both Batch and Independent interns are required to complete the registration process.',
    'What happens immediately after an intern registers?' => 'After successful registration, the intern is moved into the Front Desk Queue.',
    'What does the administrative team verify in the Front Desk Queue?' => 'They verify the intern\'s registration details and confirm their payment (if applicable).',
    'What is the strict prerequisite before an intern can be officially onboarded?' => 'Payment verification must be fully completed before the intern proceeds to the onboarding stage.',
    'Who is responsible for officially onboarding the interns into the system?' => 'The Front Desk team handles the official onboarding of the intern.',
    'How do interns get their system login credentials?' => 'During onboarding, login credentials are automatically generated and sent directly to the intern.',
    'What is an intern\'s system status once onboarding is complete?' => 'They are marked as an "Active Intern."',
    'Which department provides the intern with access to their digital dashboard?' => 'IT Support is responsible for enabling and providing access to the Intern Dashboard.',
    'What is the main purpose of the Intern Dashboard?' => 'It acts as the central working interface for interns to manage their profile, assessments, attendance, and tasks.',
    'What specific sections are available on the Intern Dashboard?' => 'The dashboard includes Profile, Pre-evaluation, Assessments, Attendance, Document Upload, and Progress Reports (which hold weekly and final assessment marks).',
    'Can interns submit their required documents through the system?' => 'Yes, the dashboard features a "Document Upload" section for this purpose.',
    'Are interns assigned to specific departments?' => 'Yes, interns are assigned to specific departments on a weekly basis.',
    'What are the primary departments interns are assigned to?' => 'They are assigned to Physiotherapy, Biomechanics, and Strength & Conditioning (S&C).',
    'How do interns learn during their weekly assignments?' => 'They learn through a mix of weekly classes and mentor-assigned practical tasks.',
    'Are interns left to work independently during tasks?' => 'No, they are mapped to mentors who supervise them and provide training.',
    'What kind of learning exposure does this structure provide?' => 'It ensures interns receive both theoretical (classes) and applied (practical tasks) learning exposure.',
    'What kind of tasks do interns receive from their departments?' => 'Interns receive departmental tasks which often involve assisting specialists with data entry.',
    'What specific data do interns enter into the system?' => 'Interns are responsible for entering specific athlete or session data.',
    'Where do interns enter this data?' => 'Data entry is completed through the Front Desk interface or a specific Data Entry module.',
    'Where does the data go after an intern submits it?' => 'The entered data becomes visible in specific athlete reports.',
    'Is the data entered by interns trusted automatically?' => 'No, all data entered by interns is strictly verified by the specialists.',
    'Why is specialist verification required for data entry?' => 'It ensures strict data accuracy and reinforces supervised, practical learning for the intern.',
    'How is intern performance monitored?' => 'Performance is continuously monitored through a structured weekly evaluation mechanism.',
    'How many core weekly evaluations are there?' => 'There are four: Week 1, Week 2, Week 3, and Week 4 evaluations.',
    'Are there any regular tests during the training weeks?' => 'Yes, a knowledge test is conducted every 6th day of the week.',
    'What elements make up the overall weekly performance tracking loop?' => 'The tracking loop combines practical task reviews, knowledge assessments (tests), and mentor feedback.',
    'Can interns view their weekly evaluation scores?' => 'Yes, they can check their weekly assessment marks in the Progress Reports section of their dashboard.',
    'Do practical tasks impact the weekly evaluation?' => 'Yes, a review of practical tasks is a core component of the weekly evaluation loop.',
    'What happens after all four weekly evaluations are completed?' => 'A Final Assessment is conducted for the intern.',
    'What makes up the "Total Evaluation"?' => 'The Total Evaluation is a combination of the weekly evaluations, the 6th-day tests, and the final assessments.',
    'Who reviews the intern\'s performance after the Total Evaluation is compiled?' => 'The Department Head of Department (HOD) reviews the intern\'s final performance.',
    'What is the specific role of the HOD in this stage?' => 'The HOD determines whether the intern is officially eligible for certification and further progression.',
    'Are the final evaluation marks visible to the intern?' => 'Yes, final assessment marks are displayed under the Progress Reports section on the Intern Dashboard.',
    'What is the first condition for receiving a certificate?' => 'The intern must first be deemed "Eligible" by the HOD after the final evaluations.',
    'If an intern is eligible, what is the next step for certificate issuance?' => 'The system checks the intern\'s fee payment status (for both independent and college interns).',
    'What happens if an eligible intern\'s fees are fully paid?' => 'The certificate is issued, and a certification email is immediately sent to the intern, successfully closing their process.',
    'What happens if an eligible intern has unpaid fees?' => 'Their access to the certificate is blocked.',
    'How is the intern notified about a blocked certificate?' => 'The system sends a notification email explaining that the certificate is blocked and requesting fee payment.',
    'Can an intern still get their certificate after it is blocked?' => 'Yes, the certificate will be automatically unblocked and issued once the payment is cleared.',
    'Do independent interns follow a different certification rule?' => 'No, the flow shows that independent interns also proceed to certificate issuance based on eligibility.',
    'What happens to highly successful (eligible) candidates after final assessments?' => 'Eligible candidates can be "Shortlisted" for future pathways within the organization.',
    'What are the three possible outcome pathways for a shortlisted intern?' => 'They can be placed on a Hire Plan, offered a Further Internship, or put on a Wait List.',
    'What does the "Hire Plan" pathway mean?' => 'It means the intern is being considered or offered a full-time employment opportunity.',
    'What is the "Further Internship" pathway?' => 'It is an extension of their current program, allowing them to gain more advanced experience.',
    'What does it mean if an intern is put on the "Wait List"?' => 'They have successfully passed the program and are eligible, but will be contacted when a suitable role or advanced internship opens up.',
    'What happens to interns who pass but are not shortlisted for these specific pathways?' => 'Their internship cycle officially concludes after they receive their certification.',
    'How does the system ensure continuous learning?' => 'It enforces a "Continuous Learning Loop" through constant weekly classes, mentor assignments, practical exposure, and real-time evaluation feedback.',
    'Does the Intern Dashboard facilitate this learning loop?' => 'Yes, by providing continuous access to pre-evaluations, current assessments, and progress reports.',
    'Why is the 6th-day test placed before the final assessment?' => 'It ensures that knowledge retention is tested consistently throughout the learning loop.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>FAQ | Intern</title>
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
                <span class="font-bold">Frequently Asked Questions</span>
            </div>
            <a href="intern_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-4xl">
            <h1 class="text-2xl font-bold text-[#0a192f] mb-2">FAQ</h1>
            <p class="text-slate-500 text-sm mb-6">Common questions about the internship program, dashboard, evaluations, and certification.</p>

            <div class="space-y-6">
                <?php $num = 1; foreach ($faq as $question => $answer): ?>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-4 md:p-5">
                    <p class="font-semibold text-yellow-400 text-sm mb-1">Q<?php echo $num; ?></p>
                    <p class="font-medium text-white mb-2"><?php echo htmlspecialchars($question); ?></p>
                    <p class="text-sm text-slate-500 mb-0"><span class="text-slate-500">Ans:</span> <?php echo nl2br(htmlspecialchars($answer)); ?></p>
                </div>
                <?php $num++; endforeach; ?>
            </div>
        </div>
    </main>
<?php $intern_faq_data = $faq; include __DIR__ . '/includes/intern_faq_modal.php'; ?>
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

