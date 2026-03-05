<?php
session_start();

if (!isset($_SESSION['is_logged_in']) || ($_SESSION['role'] ?? '') !== 'Specialist') {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Specialist';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule - Specialist | CSS Clinical</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: #334155; }
        .fc .fc-button-primary { background-color: #16a34a; border-color: #16a34a; font-weight: bold; }
        .fc .fc-button-primary:hover { background-color: #15803d; border-color: #15803d; }
        .fc .fc-col-header-cell-cushion, .fc .fc-daygrid-day-number { color: #cbd5e1; text-decoration: none; }
        .fc-day-today { background-color: rgba(22, 163, 74, 0.1) !important; }
        .fc-timegrid-slot-label-cushion { color: #94a3b8; }
    </style>
</head>
<body class="flex h-screen overflow-hidden">

    <aside class="w-64 bg-gray-800 border-r border-gray-700 hidden md:flex flex-col">
        <div class="p-6 border-b border-gray-700">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> CSS Clinical
            </div>
            <p class="text-xs text-gray-400 mt-2">Logged in as: <span class="text-green-400 font-bold"><?php echo htmlspecialchars($active_role); ?></span></p>
        </div>

        <nav class="p-4 space-y-2 flex-1">
            <a href="specialist_dashboard.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🏠 My Workspace</a>
            <a href="my_profile.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👤 My Profile</a>
            <a href="specialist_attendance.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 My Attendance</a>
            <a href="specialist_scheduler.php" class="block px-4 py-3 bg-green-600/20 border border-green-500/50 text-green-400 rounded-lg font-medium transition">📅 My Schedule</a>
            <a href="specialist_interns.php" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">👥 Interns</a>
            <a href="#" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">📋 Patient Records</a>
            <a href="#" class="block px-4 py-3 text-gray-400 hover:text-white hover:bg-gray-700 rounded-lg transition">🧪 Lab Data & Reports</a>
        </nav>

        <div class="p-4 border-t border-gray-700">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="bg-gray-800 border-b border-gray-700 p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold">My Schedule</h1>
                <p class="text-gray-400 text-sm">Your clinic blocks and availability.</p>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8">
            <div id='calendar' class="bg-gray-800 p-4 rounded-2xl border border-gray-700 shadow-xl h-[750px]"></div>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var calendarEl = document.getElementById('calendar');
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'timeGridWeek',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                slotMinTime: '06:00:00',
                slotMaxTime: '21:00:00',
                allDaySlot: false,
                nowIndicator: true,
                events: 'fetch_events_specialist.php',
                eventClick: function(info) {
                    alert('You clicked on: ' + info.event.title);
                }
            });
            calendar.render();
        });
    </script>
</body>
</html>
