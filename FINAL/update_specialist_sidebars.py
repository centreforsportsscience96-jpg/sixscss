import os
import re

files = [
    ('specialists_dashboard.html', 'Dashboard', 'D'),
    ('specialsists_attendance.html', 'Attendance', 'A'),
    ('specialists_scheduler.html', 'My Schedule', 'S'),
    ('specialists_invenetory.html', 'Inventory', 'I'),
    ('Specialists_reports.html', 'Reports', 'R'),
    ('specilaists_projects.html', 'Projects', 'P'),
    ('specialists_It_tickets.html', 'IT Tickets', 'T'),
    ('specialists_messages.html', 'Messages', 'M')
]

sidebar_template = """<aside id="sidebar" class="hidden md:flex w-72 shrink-0 bg-white/80 backdrop-blur-2xl border-r border-white/50 shadow-xl z-20 flex-col">
        <div class="p-6 border-b border-white/60">
            <a href="specialists_dashboard.html" class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl bg-[#005af5] text-white grid place-items-center font-black shadow-lg shadow-blue-500/20">SS</div>
                <div>
                    <p class="text-[0.6rem] uppercase tracking-[0.28em] text-slate-400 font-black">Specialist</p>
                    <h1 class="text-lg font-black text-[#0a192f]">Workspace</h1>
                </div>
            </a>
        </div>
        <nav class="flex-1 p-4 space-y-2 overflow-y-auto custom-scrollbar">
{nav_links}
        </nav>
        <div class="p-6 border-t border-white/50">
            <a href="../login.html" class="flex items-center justify-center gap-2 w-full text-center px-4 py-3 bg-red-500/10 text-red-500 hover:bg-red-500 hover:text-white border border-red-500/20 rounded-xl transition-all font-bold text-xs uppercase tracking-widest">Logout</a>
        </div>
    </aside>"""

active_class = "flex items-center gap-3 px-4 py-3 text-blue-600 bg-blue-50 font-semibold rounded-xl transition-all text-sm"
inactive_class = "flex items-center gap-3 px-4 py-3 text-slate-500 hover:text-blue-600 hover:bg-blue-50 font-semibold rounded-xl transition-all text-sm"

for active_filename, _, _ in files:
    filepath = active_filename
    if not os.path.exists(filepath): 
        print(f"Skipping {filepath}, not found")
        continue
    
    with open(filepath, 'r', encoding='utf-8') as f:
        content = f.read()
    
    nav_links_html = []
    for fn, label, icon in files:
        cls = active_class if fn == active_filename else inactive_class
        nav_links_html.append(f'            <a href="{fn}" class="{cls}"><span class="text-lg">{icon}</span> {label}</a>')
    
    new_sidebar = sidebar_template.format(nav_links='\n'.join(nav_links_html))
    
    # Find existing sidebar region: from <aside id="sidebar" to </aside>
    # Note: re.DOTALL is important if there are newlines within <aside ... > (though there shouldn't be).
    # We will search for <aside id="sidebar".*?</aside> using DOTALL
    import re
    # Just to be safe with multiline matching
    aside_pattern = re.compile(r'<aside\s+id="sidebar".*?</aside>', re.DOTALL | re.IGNORECASE)
    
    if aside_pattern.search(content):
        content = aside_pattern.sub(new_sidebar, content)
        with open(filepath, 'w', encoding='utf-8') as f:
            f.write(content)
        print(f'Updated {active_filename}')
    else:
        print(f'No sidebar found in {active_filename}')
