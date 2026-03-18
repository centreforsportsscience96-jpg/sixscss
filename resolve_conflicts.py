import os
import re

def resolve_file(filepath):
    with open(filepath, 'r', encoding='utf-8') as f:
        content = f.read()

    # Pattern for the main layout/sidebar conflict
    style_pattern = re.compile(r'<<<<<<< HEAD\n(.*?)\n=======\n(.*?)\n>>>>>>> [a-f0-9]+', re.DOTALL)
    
    def style_replacer(match):
        head = match.group(1)
        theirs = match.group(2)
        
        # If it's a style block
        if '<style>' in head or 'body {' in head:
            # Keep HEAD's light theme styles
            safe_area = re.search(r'@supports \(padding-top: env\(safe-area-inset-top\)\) \{.*?\}', theirs, re.DOTALL)
            safe_area_css = safe_area.group(0) if safe_area else ""
            tap_highlight = "* { -webkit-tap-highlight-color: transparent; }" if "-webkit-tap-highlight-color" in theirs else ""
            
            new_style = head.replace('</style>', f'\n    {safe_area_css}\n    {tap_highlight}\n    </style>')
            return new_style
        
        # If it's the body/sidebar start
        if '<body class=' in head:
            body_match = re.search(r'<body class="([^"]*)">', head)
            body_class = body_match.group(1) if body_match else "bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative"
            
            backdrop = '<div id="sidebar-backdrop" class="fixed inset-0 bg-black/60 z-40 hidden md:hidden"></div>'
            
            sidebar_match = re.search(r'<aside id="mobile-sidebar" class="([^"]*)".*?>(.*?)<div class="p-6 border-b [^"]*">', theirs, re.DOTALL)
            if sidebar_match:
                sidebar_class = sidebar_match.group(1)
                sidebar_class = sidebar_class.replace('bg-gray-800', 'bg-[#f4f7fb]').replace('bg-slate-900', 'bg-[#f4f7fb]').replace('border-gray-700', 'border-slate-200').replace('border-slate-700', 'border-slate-200')
                return f'<body class="{body_class}">\n\n    <!-- Decorative background blobs -->\n    <div class="fixed top-[-5%] left-[-5%] w-[50vw] h-[50vw] rounded-full bg-[#005af5] opacity-[0.06] blur-[100px] pointer-events-none z-0"></div>\n    <div class="fixed bottom-[-10%] right-[-5%] w-[45vw] h-[45vw] rounded-full bg-purple-600 opacity-[0.05] blur-[120px] pointer-events-none z-0"></div>\n\n    {backdrop}\n    <aside id="mobile-sidebar" class="{sidebar_class}">\n        <div class="p-6 border-b border-white/50">'

        # If it's the header conflict
        if '<header' in theirs and 'mobile-menu-btn' in theirs:
             menu_btn_match = re.search(r'<button id="mobile-menu-btn".*?</button>', theirs, re.DOTALL)
             menu_btn = menu_btn_match.group(0) if menu_btn_match else ""
             menu_btn = menu_btn.replace('text-gray-400', 'text-slate-500').replace('hover:text-white', 'hover:text-[#005af5]')
             
             head_header_match = re.search(r'<header class="([^"]*)".*?>', head)
             head_header_class = head_header_match.group(1) if head_header_match else "bg-transparent z-20 relative p-6 flex justify-between items-center"
             
             # If head already has h1, we need to extract it or something. 
             # For these files, they usually have exactly one h1.
             return f'<header class="{head_header_class}">\n            {menu_btn}\n            <div class="flex items-center flex-1">'

        return head

    new_content = style_pattern.sub(style_replacer, content)
    
    # Precise replacements to fix common broken components AND botched previous replaces
    def fix_colors(text):
        # 1. Fix botched replaces from previous run (if any)
        text = text.replace('bg-white/60/50', 'bg-white/30')
        text = text.replace('antialiased0/20', 'antialiased') # Fix botched role badge
        
        # 2. Fix header and general text colors
        text = text.replace('text-white font-bold', 'text-[#0a192f] font-bold')
        text = text.replace('text-white font-medium', 'text-[#0a192f] font-medium')
        text = text.replace('text-2xl font-bold text-white', 'text-2xl font-bold text-[#0a192f]')
        
        # 3. Fix background colors for cards and headers
        text = text.replace('bg-slate-700', 'bg-white/60')
        text = text.replace('bg-gray-800', 'bg-white/90')
        text = text.replace('border-slate-700', 'border-white/50')
        text = text.replace('border-gray-700', 'border-white/50')
        
        # 4. Fix specific text-white instances in light background
        # Be careful not to replace text-white in ACTUAL dark buttons
        # but in this repo, most components are now light.
        # Tables and labels specifically:
        text = text.replace('text-slate-400', 'text-slate-500')
        text = text.replace('text-slate-300', 'text-slate-500')
        
        return text

    # Apply color fixes but carefully
    new_content = fix_colors(new_content)
    
    # Final cleanup of any lingering mess from the botched body replace if it happened
    new_content = re.sub(r'\$badge = "bg-gradient-to-br.*antialiased', '$badge = "bg-blue-500/10', new_content)

    if new_content != content:
        with open(filepath, 'w', encoding='utf-8') as f:
            f.write(new_content)
        return True
    return False

# List of files
files = [
    "admin_dashboard.php",
    "athlete_dashboard.php",
    "batch_link.php",
    "billing.php",
    "central_scheduler.php",
    "coach_dashboard.php",
    "coach_intern_attendance_view.php",
    "coach_intern_pre_evaluation_view.php",
    "intern_attendance.php",
    "intern_dashboard.php",
    "intern_edit_profile.php",
    "intern_faq.php",
    "intern_internship_program.php",
    "intern_pre_evaluation.php",
    "intern_rules.php",
    "intern_upload_documents.php",
    "intern_weekly_evaluation_view.php",
    "internal_messages.php",
    "interns.php",
    "internship_coordinator.php",
    "it_athlete_visitors.php",
    "it_attendance.php",
    "it_interns.php",
    "it_interns_attendance.php",
    "it_joining_form.php",
    "it_my_attendance.php",
    "it_staff_attendance.php",
    "manage_colleges.php",
    "manage_holidays.php",
    "manage_staff.php",
    "my_profile.php",
    "scheduler.php",
    "send_intern_pre_eval_reminder.php",
    "specialist_attendance.php",
    "specialist_dashboard.php",
    "specialist_intern_assessments.php",
    "specialist_intern_pre_evaluation_view.php",
    "specialist_intern_view.php",
    "specialist_interns.php",
    "specialist_scheduler.php",
    "super_admin_branches.php",
    "super_admin_coach_colleges.php",
    "super_admin_departments.php",
    "super_admin_interns.php",
    "super_admin_revenue.php",
    "super_admin_staff_attendance.php"
]

for f in files:
    abspath = os.path.join(r"c:\Users\chanthani N R\Desktop\just for 5000\Sports-Science-Engine", f)
    if os.path.exists(abspath):
        try:
            if resolve_file(abspath):
                print(f"Resolved: {f}")
        except Exception as e:
            print(f"Error resolving {f}: {e}")
