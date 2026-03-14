<?php
session_start();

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rules &amp; Regulations | Intern</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-yellow-400 font-bold">Intern</span></p>
        </div>
        <nav class="p-4 space-y-2 flex-1">
            <a href="intern_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 Dashboard</a>
            <a href="intern_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="intern_rules.php" class="block px-4 py-3 bg-yellow-600/20 border border-yellow-500/50 text-yellow-400 rounded-lg font-medium transition">📜 Rules &amp; Regulations</a>
            <a href="intern_internship_program.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📅 Internship Program</a>
            <a href="intern_upload_documents.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📄 Upload Documents</a>
        </nav>
        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-4 flex justify-between items-center">
            <div class="flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span>
                <span class="font-bold">Centre for Sports Science</span>
            </div>
            <a href="intern_dashboard.php" class="bg-gray-600 hover:bg-gray-500 text-white px-5 py-2 rounded-lg font-medium transition text-sm">← Back to Dashboard</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 max-w-4xl">
            <div class="mb-6">
                <h1 class="text-2xl font-bold text-white">Rules and Regulations for the Interns</h1>
                <p class="text-gray-400 text-sm mt-1">SIXS S Sports Solutions - Center for Sports Science, Kanteerava Stadium, Bangalore</p>
            </div>

            <div class="bg-gray-800 border border-gray-700 rounded-2xl p-6 md:p-8 space-y-4 text-gray-300 text-sm leading-relaxed">
                <ul class="space-y-3 list-disc list-inside pl-2">
                    <li>Interns must maintain personal and workplace hygiene at all times.</li>
                    <li>Replace all equipment (mats, bands, weights, electrodes etc.) to their designated place after every use.</li>
                    <li><strong class="text-white">Report on time as per the assigned schedule.</strong> Maximum reporting time: 9:30 am. Late arrivals beyond 10 minutes require prior intimation; otherwise 1 day of extension.</li>
                    <li>Students are eligible to take <strong class="text-white">1 Sick Leave and 1 Casual Leave</strong> in the period of internship. Extension will be at the end of their internship only if more than 2 days of leave.</li>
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
                    <li><strong class="text-amber-400">Any violation of rules, misconduct, or negligence may lead to termination of internship.</strong></li>
                    <li>Certificate completion: 3 months.</li>
                    <li><strong class="text-white">No photos &amp; videos of patients</strong> to be taken without written consent from Centre &amp; Athlete.</li>
                </ul>

                <div class="pt-6 mt-6 border-t border-gray-700">
                    <p class="text-gray-400 font-semibold mb-2">Any information regarding internship, contact:</p>
                    <p class="text-yellow-400 font-medium">Dr. Gayatri / Dr. Pravallika</p>
                    <p class="text-white mt-1">+91 9730324664 / 7286906307</p>
                </div>
            </div>
        </div>
    </main>
<?php include __DIR__ . '/includes/intern_faq_modal.php'; ?>
</body>
</html>
