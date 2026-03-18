<?php
require_once __DIR__ . '/includes/session_init.php';

// SECURITY KICK-OUT
if (!isset($_SESSION['is_logged_in'])) {
    header("Location: login.html");
    exit;
}

$active_role = $_SESSION['role'] ?? 'Admin';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Central Scheduler - CSS</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js'></script>
    <style>
        body { background-color: #0f172a; color: white; font-family: sans-serif; }
        ::-webkit-scrollbar { height: 8px; width: 8px; }
        ::-webkit-scrollbar-track { background: #1e293b; }
        ::-webkit-scrollbar-thumb { background: #475569; border-radius: 4px; }
        
        /* Overriding FullCalendar's default light theme to match your dark UI */
        .fc-theme-standard td, .fc-theme-standard th, .fc-theme-standard .fc-scrollgrid { border-color: #334155; }
        .fc .fc-button-primary { background-color: #2563eb; border-color: #2563eb; font-weight: bold; }
        .fc .fc-button-primary:hover { background-color: #1d4ed8; }
        .fc .fc-col-header-cell-cushion, .fc .fc-daygrid-day-number { color: #cbd5e1; text-decoration: none; }
        .fc-day-today { background-color: rgba(37, 99, 235, 0.1) !important; }
        .fc-timegrid-slot-label-cushion { color: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <!-- Decorative background blobs -->
    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>
    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>


    <aside class="w-64 bg-[#f4f7fb] border-r border-slate-200 shadow-sm z-10 hidden md:flex flex-col min-h-0 overflow-hidden">
        <div class="p-6 border-b border-white/50">
            <div class="text-xl font-bold tracking-wider flex items-center gap-2">
                <span class="text-blue-500 text-2xl">⚡</span> Centre for Sports
            </div>
            <p class="text-xs text-slate-500 mt-2">Logged in as: <span class="text-blue-400 font-bold"><?php echo $active_role; ?></span></p>
        </div>
        
        <nav class="p-4 space-y-2 flex-1 min-h-0 overflow-y-auto">
            <a href="admin_dashboard.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🏠 Dashboard Hub</a>
            <a href="scheduler.php" class="block px-4 py-3 bg-blue-600/20 border border-blue-500/50 text-blue-400 rounded-lg font-medium transition">📅 Central Scheduler</a>
            <a href="interns.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">🎓 Interns</a>
            <a href="billing.php" class="block px-4 py-3 text-slate-500 hover:text-[#005af5] hover:bg-white font-medium rounded-lg transition">💰 Billing</a>
        </nav>

        <div class="p-4 border-t border-white/50">
            <a href="login.html" class="block w-full text-center px-4 py-2 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/50 rounded-lg transition">Logout</a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden">
        
        <header class="bg-transparent z-10 relative p-6 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-[#0a192f]">Clinic Schedule</h1>
                <p class="text-slate-500 text-sm">Managing resources, athletes, and staff.</p>
            </div>
            <button class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg font-bold shadow-lg transition">
                + Manual Booking
            </button>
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
                
                // This fetches your actual database data!
                events: 'fetch_events.php', 
                
                eventClick: function(info) {
                    alert('You clicked on: ' + info.event.title);
                }
            });

            calendar.render();
        });
    </script>
</body>
</html>
