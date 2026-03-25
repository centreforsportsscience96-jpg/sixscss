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
    <title>FAQ | Interns</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
        
        .glass {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.4);
        }
        
        .faq-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .faq-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 20px -5px rgba(0, 0, 0, 0.05);
            border-color: rgba(59, 130, 246, 0.2);
        }
    </style>
</head>
<body class="bg-[#f8fafc] text-[#0f172a] antialiased overflow-hidden selection:bg-blue-100 flex h-screen">

    <!-- Decorative background elements -->
    <div class="fixed top-[-10%] left-[-5%] w-[60vw] h-[60vw] rounded-full bg-blue-50 opacity-[0.4] blur-[120px] pointer-events-none -z-10"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[50vw] h-[50vw] rounded-full bg-indigo-50 opacity-[0.3] blur-[120px] pointer-events-none -z-10"></div>

    <?php 
    $intern_nav_active = 'faq';
    require_once __DIR__ . '/includes/intern_sidebar.php'; 
    ?>

    <main class="flex-1 flex flex-col relative overflow-hidden">
        <header class="h-20 flex items-center justify-between px-8 border-b border-slate-200/60 bg-white/50 backdrop-blur-md z-20 shrink-0">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" class="md:hidden p-2 rounded-lg hover:bg-slate-100 text-slate-500 transition-colors">
                    <i data-lucide="menu" class="w-6 h-6"></i>
                </button>
                <div>
                    <h1 class="text-xl font-black text-slate-900 tracking-tight flex items-center gap-2 uppercase">
                        <span class="text-blue-600">FAQ</span> Hub
                    </h1>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <a href="intern_dashboard.php" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-all flex items-center gap-2">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i> BACK
                </a>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar">
            <div class="max-w-4xl mx-auto space-y-10">
                <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
                    <div>
                        <h2 class="text-3xl font-black text-slate-900 tracking-tight">Got Questions?</h2>
                        <p class="text-slate-500 font-medium mt-2">Comprehensive answers to common internship queries.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4">
                    <?php $n = 1; foreach ($faq as $question => $answer): ?>
                    <div class="faq-card glass rounded-3xl p-6 md:p-8 flex flex-col gap-4">
                        <div class="flex items-start gap-4">
                            <div class="shrink-0 w-10 h-10 rounded-2xl bg-blue-600 flex items-center justify-center font-black text-white text-xs shadow-lg shadow-blue-200">
                                Q<?php echo $n; ?>
                            </div>
                            <div class="flex-1 pt-1.5">
                                <h3 class="text-lg font-black text-slate-900 leading-tight mb-4"><?php echo htmlspecialchars($question); ?></h3>
                                <div class="p-5 rounded-2xl bg-slate-50/80 border border-slate-100 text-slate-600 leading-relaxed font-medium text-sm">
                                    <span class="text-blue-600 font-black uppercase text-[0.65rem] tracking-widest block mb-2 opacity-60">Answer</span>
                                    <?php echo nl2br(htmlspecialchars($answer)); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php $n++; endforeach; ?>
                </div>

                <div class="pt-10 border-t border-slate-200 flex flex-col items-center text-center pb-12">
                     <div class="w-16 h-16 rounded-full bg-blue-50 flex items-center justify-center mb-4">
                        <i data-lucide="help-circle" class="w-8 h-8 text-blue-600"></i>
                     </div>
                     <p class="text-slate-500 font-bold max-w-sm lowercase">Cannot find what you are looking for? Please contact reaching out to your internship coordinator.</p>
                </div>
            </div>
        </div>
    </main>

    <script>
        lucide.createIcons();
        
        // Mobile Sidebar Toggle
        const mobileMenuBtn = document.getElementById('mobile-menu-btn');
        const sidebar = document.getElementById('sidebar');
        const sidebarBackdrop = document.getElementById('sidebar-backdrop');
        
        if (mobileMenuBtn && sidebar && sidebarBackdrop) {
            function toggleSidebar() {
                const isHidden = sidebar.classList.contains('hidden');
                if (isHidden) {
                    sidebar.classList.remove('hidden');
                    sidebar.classList.add('fixed', 'inset-y-0', 'left-0', 'shadow-2xl');
                    sidebarBackdrop.classList.remove('hidden');
                } else {
                    sidebar.classList.add('hidden');
                    sidebar.classList.remove('fixed', 'inset-y-0', 'left-0', 'shadow-2xl');
                    sidebarBackdrop.classList.add('hidden');
                }
            }
            mobileMenuBtn.addEventListener('click', toggleSidebar);
            sidebarBackdrop.addEventListener('click', toggleSidebar);
        }
    </script>
</body>
</html>
