<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Front Desk Mockup - Reschedule Tab</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .active-tab {
            background-color: #005af5;
            color: white;
            box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
        }
    </style>
</head>
<body class="bg-[#f4f8fb] p-8">

    <!-- Header Area -->
    <div class="max-w-6xl mx-auto">
        <div class="flex justify-between items-center mb-8">
            <h1 class="text-2xl font-bold text-[#0a192f]">Front Desk</h1>
            <button class="bg-blue-600 text-white px-5 py-2 rounded-lg font-bold shadow-lg">+ New Registration</button>
        </div>

        <!-- Tab Navigation Mockup -->
        <div class="mb-6">
            <div class="inline-flex bg-white border border-gray-200 rounded-xl p-1 gap-1">
                <button class="px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider text-slate-600 hover:bg-gray-50">
                    Recent Walk-ins & Registrations
                </button>
                <button class="px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider text-slate-600 hover:bg-gray-50">
                    Group Sessions
                </button>
                <button class="px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wider active-tab">
                    Reschedule
                </button>
            </div>
        </div>

        <!-- Reschedule Panel Mockup -->
        <div class="bg-white shadow-sm border border-gray-200 rounded-2xl overflow-hidden">
            <div class="p-6 border-b border-gray-100">
                <h2 class="text-lg font-bold text-[#0a192f]">🕒 Reschedule Queue</h2>
                <p class="text-xs text-slate-500 mt-1">Athletes who missed their slots or were marked 'Late/Stopped' by specialists.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-gray-100">
                            <th class="p-4 font-medium">Athlete Name</th>
                            <th class="p-4 font-medium">Original Slot</th>
                            <th class="p-4 font-medium">Reason/Status</th>
                            <th class="p-4 font-medium text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <!-- Sample Row 1 -->
                        <tr class="hover:bg-red-50/30 transition">
                            <td class="p-4">
                                <div class="font-bold text-[#0a192f]">testing athlete</div>
                                <div class="text-xs text-slate-400">ID: #8429</div>
                            </td>
                            <td class="p-4 text-slate-600">
                                Mar 28, 2026<br>
                                <span class="text-xs">12:00 PM - 01:00 PM</span>
                            </td>
                            <td class="p-4">
                                <span class="px-2 py-1 rounded bg-red-100 text-red-600 text-[10px] font-bold uppercase">Late Arrival</span>
                            </td>
                            <td class="p-4 text-right">
                                <button class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs font-bold shadow-sm transition">
                                    Reschedule
                                </button>
                            </td>
                        </tr>
                        <!-- Sample Row 2 -->
                        <tr class="hover:bg-red-50/30 transition">
                            <td class="p-4">
                                <div class="font-bold text-[#0a192f]">ath test</div>
                                <div class="text-xs text-slate-400">ID: #8430</div>
                            </td>
                            <td class="p-4 text-slate-600">
                                Mar 27, 2026<br>
                                <span class="text-xs">10:00 AM - 11:00 AM</span>
                            </td>
                            <td class="p-4">
                                <span class="px-2 py-1 rounded bg-orange-100 text-orange-600 text-[10px] font-bold uppercase">Session Stopped</span>
                            </td>
                            <td class="p-4 text-right">
                                <button class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs font-bold shadow-sm transition">
                                    Reschedule
                                </button>
                            </td>
                        </tr>
                        <!-- Empty State Example -->
                        <tr class="hidden">
                            <td colspan="4" class="p-12 text-center text-slate-400 italic">
                                No pending reschedules found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <div class="p-4 bg-slate-50 border-t border-gray-100">
                <p class="text-[10px] text-slate-400 flex items-center gap-1">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    Note: Clicking "Reschedule" will open the specialist scheduler for the selected athlete.
                </p>
            </div>
        </div>
    </div>

</body>
</html>