import re
import os

files = {
    'admin_dashboard.html': 'Dashboard Hub',
    'admin_intern.html': 'Intern Registry',
    'admin_calender.html': 'Scheduler',
    'billing.html': 'Billing',
    'admin_staff_attendances.html': 'Staff Attendance Hub',
    'admin_messages.html': 'Messages & Hub',
    'admin_attendance.html': 'My Attendance'
}

sidebar_template = """    <!-- Navigation Buttons (Fixed) -->
    <div class="fixed bottom-6 right-6 flex gap-4 z-[9999]">
        <a href="FRONT DESK.drawio.html"
            class="flex items-center justify-center w-14 h-14 bg-white/80 backdrop-blur-md border border-slate-200 rounded-full shadow-xl hover:bg-white transition-all active:scale-95 group">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-slate-600 group-hover:text-blue-600" fill="none"
                viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                    d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
        </a>
        <a href="IT.drawio (1).html"
            class="flex items-center justify-center w-14 h-14 bg-blue-600 border border-blue-500 rounded-full shadow-xl hover:bg-blue-700 transition-all active:scale-95 group">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
            </svg>
        </a>
    </div>

    <!-- Sidebar (Desktop) -->
    <aside id="mobile-sidebar"
        class="w-72 bg-white/80 backdrop-blur-2xl border-r border-slate-200 shadow-xl z-50 fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 transition duration-300 ease-in-out flex flex-col flex-shrink-0 no-print">
        <div class="p-8 border-b border-slate-50">
            <div class="flex items-center gap-3 mb-6">
                <span class="text-[#005af5] text-3xl">⚡</span>
                <div class="font-black text-xl tracking-tighter text-[#1e293b] leading-tight uppercase">Sports
                    Science<br>Engineer</div>
            </div>
            <div class="flex items-center gap-3 p-3 bg-slate-50 rounded-2xl border border-slate-100">
                <div
                    class="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center text-white font-bold shadow-lg shadow-blue-200">
                    A</div>
                <div>
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Logged in</p>
                    <p class="text-xs font-bold text-slate-800">Admin Portal</p>
                </div>
            </div>
        </div>

        <nav class="p-6 space-y-2 flex-1 overflow-y-auto custom-scrollbar">
            <a href="admin_dashboard.html"
                class="{dashboard_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {dashboard_icon}"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="3" y="3" width="7" height="9"></rect>
                    <rect x="14" y="3" width="7" height="5"></rect>
                    <rect x="14" y="12" width="7" height="9"></rect>
                    <rect x="3" y="16" width="7" height="5"></rect>
                </svg>
                Dashboard Hub
            </a>
            <a href="admin_intern.html"
                class="{intern_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {intern_icon}"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
                Intern Registry
            </a>
            <a href="admin_calender.html"
                class="{calendar_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {calendar_icon}"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                Scheduler
            </a>
            <a href="billing.html"
                class="{billing_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {billing_icon}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                    <line x1="1" y1="10" x2="23" y2="10"></line>
                </svg>
                Billing
            </a>
            <a href="admin_staff_attendances.html"
                class="{staff_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {staff_icon}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <line x1="12" y1="11" x2="12" y2="15"></line>
                    <line x1="10" y1="13" x2="14" y2="13"></line>
                </svg>
                Staff Attendance Hub
            </a>
            <a href="admin_messages.html"
                class="{messages_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {messages_icon}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                    <polyline points="22,6 12,13 2,6"></polyline>
                </svg>
                Messages & Hub
            </a>
            <a href="admin_attendance.html"
                class="{attendance_classes}">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 {attendance_icon}"
                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                    <polyline points="22 4 12 14.01 9 11.01"></polyline>
                </svg>
                My Attendance
            </a>
        </nav>
    </aside>

    <!-- Sidebar backdrop -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-40 hidden md:hidden"></div>"""

active_class = "flex items-center gap-4 px-4 py-4 bg-blue-600 text-white rounded-[2rem] shadow-xl shadow-blue-200 transition-all font-black uppercase tracking-widest text-[10px]"
inactive_class = "flex items-center gap-4 px-4 py-4 text-slate-400 hover:text-blue-600 hover:bg-blue-50 rounded-[2rem] transition-all font-black uppercase tracking-widest text-[10px] group"
active_icon = ""
inactive_icon = "group-hover:scale-110 transition-transform"

js_block = """
        // Sidebar mobile toggle behavior
        var mobileMenuBtn = document.getElementById('mobile-menu-btn');
        var mobileSidebar = document.getElementById('mobile-sidebar');
        var sidebarBackdrop = document.getElementById('sidebar-backdrop');
        
        if (mobileMenuBtn && mobileSidebar && sidebarBackdrop) {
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
            window.addEventListener('click', function(e) {
                if (e.target.id === 'sidebar-backdrop') toggleSidebar();
            });
        }
"""

for fn, active_tab in files.items():
    filepath = 'FINAL/' + fn
    if not os.path.exists(filepath): continue
    
    with open(filepath, 'r', encoding='utf-8') as f:
        content = f.read()
    
    # Generate sidebar for this file
    render_args = {}
    for key, name in [('dashboard', 'Dashboard Hub'), ('intern', 'Intern Registry'), ('calendar', 'Scheduler'), ('billing', 'Billing'), ('staff', 'Staff Attendance Hub'), ('messages', 'Messages & Hub'), ('attendance', 'My Attendance')]:
        if name == active_tab:
            render_args[f'{key}_classes'] = active_class
            render_args[f'{key}_icon'] = active_icon
        else:
            render_args[f'{key}_classes'] = inactive_class
            render_args[f'{key}_icon'] = inactive_icon
            
    new_sidebar = sidebar_template.format(**render_args)
    
    # Find existing sidebar region. Starts around <!-- Navigation Buttons or <!-- Sidebar
    # and ends right before <main
    start_match = re.search(r'<!--\s*(Navigation|Sidebar).*?-->', content, re.IGNORECASE)
    end_match = re.search(r'<main\b', content, re.IGNORECASE)
    
    if start_match and end_match:
        content = content[:start_match.start()] + new_sidebar + "\n\n    " + content[end_match.start():]
    
    # Fix the JS for the mobile menu toggler.
    # Often it exists with "// Mobile Sidebar" or similar.
    js_start = re.search(r'//\s*Mobile Sidebar|//\s*Sidebar mobile toggle behavior', content)
    if js_start:
        # Find closing script tag
        script_end = content.find('</script>', js_start.start())
        if script_end != -1:
            # We want to replace between js_start and script_end but wait, there might be other listeners like window.click for modal.
            # Let's just blindly append our proper unified js block inside script if it's simpler, and remove ONLY the old mobile toggling block.
            old_js_block = content[js_start.start():script_end]
            
            # For admin_dashboard, there is window.addEventListener('click'... closeModals) there.
            # Let's cleanly replace the document.getElementById('mobile-menu-btn').addEventListener... parts.
            modified_js = re.sub(r"document\.getElementById\('mobile-menu-btn'\)\.addEventListener.*?\}\);", "", old_js_block, flags=re.DOTALL)
            # Remove any window click listener that references mobile-sidebar
            modified_js = re.sub(r"window\.addEventListener\('click', \(e\) => \{[^\}]*mobile-sidebar[^\}]*\}\);", "", modified_js, flags=re.DOTALL)
            
            new_js_region = modified_js + js_block
            content = content[:js_start.start()] + new_js_region + content[script_end:]
    
    with open(filepath, 'w', encoding='utf-8') as f:
        f.write(content)
    print(f'Updated {fn}')

