import re
import os

files = [
    "admin_dashboard.php",
    "super_admin_dashboard.php",
    "intern_dashboard.php",
    "specialist_dashboard.php",
    "athlete_dashboard.php",
    "coach_dashboard.php",
    "it_dashboard.php",
    "includes/it_sidebar.php"
]

def correct_ui(filepath):
    if not os.path.exists(filepath):
        return

    with open(filepath, "r", encoding="utf-8") as f:
        content = f.read()

    # 1. Sidebar Background - Make it solid off-white/light-grey
    content = re.sub(r'bg-white/60\s+backdrop-blur-xl\s+border-r\s+border-white/50\s+shadow-\[[^\]]+\]', 'bg-[#f4f7fb] border-r border-slate-200 shadow-sm', content)
    
    # 2. Header - Make it transparent, no border
    content = re.sub(r'bg-white/60\s+backdrop-blur-xl\s+shadow-\[[^\]]+\]\s+z-10\s+relative\s+border-b\s+border-white/50', 'bg-transparent z-10 relative', content)
    
    # Also fix some other headers that might have p-4 or p-6 explicitly inside
    content = content.replace('bg-white/60 backdrop-blur-xl shadow-[0_4px_24px_rgba(0,0,0,0.02)] z-10 relative border-b border-white/50 p-6 flex justify-between items-center', 'bg-transparent z-10 relative p-6 flex justify-between items-center')
    content = content.replace('bg-white/60 backdrop-blur-xl shadow-[0_4px_24px_rgba(0,0,0,0.02)] z-10 relative border-b border-white/50 p-4 flex justify-between items-center', 'bg-transparent z-10 relative p-6 flex justify-between items-center')
    
    # 3. Sidebar Borders 
    content = content.replace('border-white/50', 'border-slate-200/60') # Soften borders inside
    content = content.replace('border-b border-white/50', 'border-b border-slate-200')
    content = content.replace('border-t border-white/50', 'border-t border-slate-200')
    
    # 4. Content Cards - Make them more opaque white (like in the image)
    content = content.replace('bg-white/60 backdrop-blur-xl', 'bg-white/90 backdrop-blur-2xl shadow-sm')

    # Fix specific text colors
    content = content.replace('text-slate-500 hover:text-[#005af5] hover:bg-white/80', 'text-slate-500 hover:text-[#005af5] hover:bg-white')

    # Update active tab background to match the design (bg-blue-100 text-[#005af5] font-semibold)
    content = re.sub(r'bg-\[#005af5\]/10\s+border\s+border-\[#005af5\]/20\s+text-\[#005af5\]\s+shadow-sm', 'bg-blue-100 text-[#005af5]', content)
    
    with open(filepath, "w", encoding="utf-8") as f:
        f.write(content)
    print(f"Corrected UI styling in {filepath}")

for f in files:
    correct_ui(f)
