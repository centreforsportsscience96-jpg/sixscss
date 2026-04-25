import re
import os

html_to_insert = """
            <!-- Tab 2: Mentor -->
            <div id="content-mentor" class="role-content hidden">
                <div class="mb-6 p-4 bg-purple-50/50 border border-purple-200 rounded-xl text-purple-800 text-sm shadow-sm">
                    <span class="font-bold text-purple-700">🎓 Mentor view</span> — Manage interns assigned to you, review pre-evaluation marks, conduct weekly assessments, and mark attendance.
                </div>
                
                <div class="pb-4 flex gap-2 border-b border-slate-100 bg-transparent mb-6">
                    <button type="button" id="tabBtnInternsList" class="tab-btn px-5 py-2.5 rounded-lg font-bold text-sm transition bg-blue-50 border border-blue-100 text-blue-600" data-tab="interns-list">Interns List</button>
                    <button type="button" id="tabBtnAttendance" class="tab-btn px-5 py-2.5 rounded-lg font-bold text-sm transition text-slate-500 hover:text-blue-600 hover:bg-blue-50" data-tab="attendance">Attendance</button>
                </div>

                <!-- Interns List Tab -->
                <div id="tab-interns-list" class="tab-panel animate-in">
                    <section class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-lg overflow-hidden">
                        <div class="p-6 border-b border-white/50">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="min-w-0 flex-1">
                                    <h2 class="text-lg font-bold text-[#0a192f]">Interns List</h2>
                                    <p class="text-slate-500 text-sm mt-1">Pre-evaluation marks. Use the weekly assessment buttons to open each assessment; green = completed, red = not completed.</p>
                                    <div class="mt-4 flex flex-wrap items-end gap-3">
                                        <div class="min-w-[140px]">
                                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Month</label>
                                            <select class="w-full bg-slate-50 border border-slate-200 text-slate-800 rounded-xl px-4 py-2 text-sm font-semibold focus:ring-2 focus:ring-blue-500/20 outline-none">
                                                <option>April</option>
                                                <option>May</option>
                                            </select>
                                        </div>
                                        <div class="min-w-[100px]">
                                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Year</label>
                                            <select class="w-full bg-slate-50 border border-slate-200 text-slate-800 rounded-xl px-4 py-2 text-sm font-semibold focus:ring-2 focus:ring-blue-500/20 outline-none">
                                                <option>2026</option>
                                            </select>
                                        </div>
                                        <p class="text-[10px] text-slate-400 self-end pb-2 max-w-xs">Cohort is interns who registered in this calendar month.</p>
                                    </div>
                                </div>
                                <div class="flex-shrink-0 w-full sm:w-72">
                                    <input type="text" id="internsSearch" placeholder="Search by name, batch, or college..." class="w-full bg-slate-50 border border-slate-200 text-slate-700 rounded-xl px-4 py-2 placeholder-slate-400 focus:ring-2 focus:ring-blue-500/20 outline-none text-sm">
                                </div>
                            </div>
                        </div>
                        
                        <div class="hidden md:block">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                            <th class="p-4 font-medium w-16">Photo</th>
                                            <th class="p-4 font-medium">Name</th>
                                            <th class="p-4 font-medium">Batch</th>
                                            <th class="p-4 font-medium">College</th>
                                            <th class="p-4 font-medium">Marks</th>
                                            <th class="p-4 font-medium text-right">Assessments</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/50 text-sm">
                                        <tr class="hover:bg-blue-50/50 transition">
                                            <td class="p-4">
                                                <span class="inline-flex w-10 h-10 rounded-full bg-slate-100 border border-slate-200 items-center justify-center font-bold text-slate-500">AS</span>
                                            </td>
                                            <td class="p-4 font-medium">
                                                <a href="#" class="text-slate-800 hover:text-blue-600 font-semibold underline underline-offset-2 transition">Anna Smith</a>
                                                <span class="ml-2 inline-block px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-600 border border-blue-100">Current Phase: Week 2 (Days 8-14)</span>
                                            </td>
                                            <td class="p-4 text-amber-600 font-semibold text-sm">BATCH-A</td>
                                            <td class="p-4 text-slate-500 text-sm">National Sports College</td>
                                            <td class="p-4 font-semibold text-sm text-slate-700">18 / 20</td>
                                            <td class="p-4 text-right">
                                                <div class="flex flex-wrap gap-2 justify-end">
                                                    <a href="#" class="bg-green-600 text-white px-3 py-1.5 rounded border border-green-600 text-xs font-medium transition">Sports Science</a>
                                                    <a href="#" class="bg-red-600 text-white px-3 py-1.5 rounded border border-red-600 text-xs font-medium transition">Sports Physio</a>
                                                </div>
                                            </td>
                                        </tr>
                                        <tr class="hover:bg-blue-50/50 transition">
                                            <td class="p-4">
                                                <span class="inline-flex w-10 h-10 rounded-full bg-slate-100 border border-slate-200 items-center justify-center font-bold text-slate-500">MJ</span>
                                            </td>
                                            <td class="p-4 font-medium">
                                                <a href="#" class="text-slate-800 hover:text-blue-600 font-semibold underline underline-offset-2 transition">Mark Johnson</a>
                                                <span class="ml-2 inline-block px-2 py-0.5 rounded text-xs font-medium bg-blue-50 text-blue-600 border border-blue-100">Current Phase: Week 1 (Days 1-7)</span>
                                            </td>
                                            <td class="p-4 text-amber-600 font-semibold text-sm">BATCH-B</td>
                                            <td class="p-4 text-slate-500 text-sm">City University</td>
                                            <td class="p-4 font-semibold text-sm text-slate-700"><span class="text-slate-400">Not submitted</span></td>
                                            <td class="p-4 text-right">
                                                <div class="flex flex-wrap gap-2 justify-end">
                                                    <a href="#" class="bg-red-600 text-white px-3 py-1.5 rounded border border-red-600 text-xs font-medium transition">Sports Science</a>
                                                    <a href="#" class="bg-red-600 text-white px-3 py-1.5 rounded border border-red-600 text-xs font-medium transition">Sports Physio</a>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Attendance Tab -->
                <div id="tab-attendance" class="tab-panel hidden animate-in">
                    <div class="mb-6 p-4 bg-blue-50/50 border border-blue-200 rounded-xl text-blue-800 text-sm">
                        The official attendance table will be updated when you save attendance. Status below is from interns who marked start of day; you can change any status and save.
                    </div>

                    <section class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-lg overflow-hidden mb-6">
                        <div class="p-6 border-b border-white/50 flex flex-wrap items-center justify-between gap-4">
                            <h2 class="text-lg font-bold text-[#0a192f]">Attendance</h2>
                            <div class="flex flex-wrap items-center gap-3">
                                <div class="flex items-center gap-2">
                                    <label class="text-slate-500 text-sm">Date</label>
                                    <input type="date" value="2026-04-24" class="bg-slate-50 border border-slate-200 text-slate-700 px-3 py-2 rounded-xl text-sm outline-none focus:ring-2 focus:ring-blue-500/20">
                                </div>
                                <button type="button" class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-4 py-2 rounded-lg font-medium transition border border-green-500/50 text-sm">
                                    Export Excel <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="border-b border-white/50 bg-white/90/30">
                            <p class="px-6 pt-3 text-xs text-slate-500 uppercase tracking-wider">Attendance by batch</p>
                            <div class="px-6 pt-1 flex gap-2">
                                <button type="button" class="px-5 py-3 rounded-t-lg font-bold text-sm transition bg-blue-50 border border-b-0 border-blue-100 text-blue-600">Batch 1</button>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-slate-50/50 text-slate-500 text-xs backdrop-blur-sm border-b border-white/50 uppercase tracking-wider">
                                        <th class="p-4 font-medium">#</th>
                                        <th class="p-4 font-medium w-14">Photo</th>
                                        <th class="p-4 font-medium">Intern Name</th>
                                        <th class="p-4 font-medium">Batch code</th>
                                        <th class="p-4 font-medium text-right">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/50 text-sm">
                                    <tr class="hover:bg-blue-50/50 transition">
                                        <td class="p-4 text-slate-400 text-sm">1</td>
                                        <td class="p-4">
                                            <div class="w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-500">AS</div>
                                        </td>
                                        <td class="p-4 font-semibold text-slate-800 text-sm">Anna Smith</td>
                                        <td class="p-4 text-slate-500 text-sm">BATCH-A</td>
                                        <td class="p-4 text-right">
                                            <button type="button" class="inline-block min-w-[100px] px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wide border transition bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100">Present</button>
                                        </td>
                                    </tr>
                                    <tr class="hover:bg-blue-50/50 transition">
                                        <td class="p-4 text-slate-400 text-sm">2</td>
                                        <td class="p-4">
                                            <div class="w-10 h-10 rounded-full bg-slate-100 border border-slate-200 flex items-center justify-center text-sm font-bold text-slate-500">MJ</div>
                                        </td>
                                        <td class="p-4 font-semibold text-slate-800 text-sm">Mark Johnson</td>
                                        <td class="p-4 text-slate-500 text-sm">BATCH-B</td>
                                        <td class="p-4 text-right">
                                            <button type="button" class="inline-block min-w-[100px] px-4 py-2 rounded-xl font-bold text-xs uppercase tracking-wide border transition bg-red-50 border-red-200 text-red-600 hover:bg-red-100">Absent</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="p-6 border-t border-white/50 flex justify-end">
                            <button type="button" class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-500 text-white px-6 py-3 rounded-lg font-bold transition border border-green-500/50 shadow-lg">
                                Save Attendance
                            </button>
                        </div>
                    </section>
                </div>
            </div>
"""

js_to_insert = """
            // Simple Tabs Logic for Mentor Panel
            var btnList = document.getElementById('tabBtnInternsList');
            var btnAtt = document.getElementById('tabBtnAttendance');
            var tabList = document.getElementById('tab-interns-list');
            var tabAtt = document.getElementById('tab-attendance');

            if(btnList && btnAtt && tabList && tabAtt) {
                var activeClass = ['bg-blue-50', 'border', 'border-blue-100', 'text-blue-600'];
                var inactiveClass = ['text-slate-500', 'hover:text-blue-600', 'hover:bg-blue-50', 'border-transparent'];

                btnList.addEventListener('click', function() {
                    tabList.classList.remove('hidden');
                    tabAtt.classList.add('hidden');
                    inactiveClass.forEach(function(c) { btnList.classList.remove(c); });
                    activeClass.forEach(function(c) { btnList.classList.add(c); });
                    activeClass.forEach(function(c) { btnAtt.classList.remove(c); });
                    inactiveClass.forEach(function(c) { btnAtt.classList.add(c); });
                });

                btnAtt.addEventListener('click', function() {
                    tabAtt.classList.remove('hidden');
                    tabList.classList.add('hidden');
                    inactiveClass.forEach(function(c) { btnAtt.classList.remove(c); });
                    activeClass.forEach(function(c) { btnAtt.classList.add(c); });
                    activeClass.forEach(function(c) { btnList.classList.remove(c); });
                    inactiveClass.forEach(function(c) { btnList.classList.add(c); });
                });
            }
"""

with open('specialists_dashboard.html', 'r', encoding='utf-8') as f:
    content = f.read()

# 1. Insert HTML right before <div id="appointmentCancelReasonModal"
# Actually, the end of the content panels is at the end of <div class="flex-1 overflow-y-auto p-6 md:p-8">
# Let's just look for the end of the counsellor block.
content = content.replace('<!-- Tab 2: Mentor - no content; clicking the tab navigates directly to mentor_dashboard.html -->', '')
content = content.replace('<!-- Tab 2: Mentor - no content; clicking the tab navigates directly to specialists_mentors.html -->', '')

# Find the end of content-counsellor
content_counsellor_index = content.find('id="content-counsellor"')
if content_counsellor_index != -1:
    # Find the next </div> that matches the level of content-counsellor. It's tricky to do with regex.
    # Instead, let's insert it right AFTER <div id="content-counsellor" class="role-content hidden"> ... </div>
    # The end of the flex-1 overflow block is 
    #       </div>
    #   </main>
    # So we can insert it right before </main> inside that block.
    # We will search for:
    #        </div>
    #    </main>
    # And insert there.
    pass

main_end_idx = content.find('</main>')
if main_end_idx != -1:
    # go back one </div> which is the end of flex-1 block
    div_end_idx = content.rfind('</div>', 0, main_end_idx)
    if div_end_idx != -1:
        content = content[:div_end_idx] + html_to_insert + content[div_end_idx:]

# 2. Update JavaScript to NOT redirect, but to show content-mentor
content = content.replace("var counsellorPanel = document.getElementById('content-counsellor');", "var counsellorPanel = document.getElementById('content-counsellor');\\n            var mentorPanel = document.getElementById('content-mentor');")

content = content.replace("if (specialistPanel) specialistPanel.classList.add('hidden');\\n                if (counsellorPanel) counsellorPanel.classList.add('hidden');", "if (specialistPanel) specialistPanel.classList.add('hidden');\\n                if (counsellorPanel) counsellorPanel.classList.add('hidden');\\n                if (mentorPanel) mentorPanel.classList.add('hidden');")

content = content.replace("if (counsellorPanel) counsellorPanel.classList.remove('hidden');\\n                    if (navCounsellor) navCounsellor.classList.remove('hidden');", "if (counsellorPanel) counsellorPanel.classList.remove('hidden');\\n                    if (navCounsellor) navCounsellor.classList.remove('hidden');")

content = content.replace("} else if (role === 'mentor') {\\n                    // Mentor role is handled by mentor_dashboard.html\\n                    setTabActive(tabMentor, true);\\n                }", "} else if (role === 'mentor') {\\n                    if (mentorPanel) mentorPanel.classList.remove('hidden');\\n                    if (navSpecialist) navSpecialist.classList.add('hidden');\\n                    if (navCounsellor) navCounsellor.classList.add('hidden');\\n                    setTabActive(tabMentor, true);\\n                }")

content = content.replace("window.location.href = 'specialists_mentors.html'; return;", "setActiveRole('mentor');")
content = content.replace("window.location.href = 'specialists_mentors.html';", "setActiveRole('mentor');")

# Fallback script replacements
content = content.replace("} else if (role === 'mentor') {\\n                    window.location.href = 'specialists_mentors.html';\\n                }", "} else if (role === 'mentor') {\\n                    if (mentorPanel) mentorPanel.classList.remove('hidden');\\n                    window.location.hash = 'mentor';\\n                }")

# Inject JS
js_inject_idx = content.find('// HOD: Patient list sub-tabs')
if js_inject_idx != -1:
    content = content[:js_inject_idx] + js_to_insert + content[js_inject_idx:]

with open('specialists_dashboard.html', 'w', encoding='utf-8') as f:
    f.write(content)

print("Modifications done!")
