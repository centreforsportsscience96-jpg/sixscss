import re

file_path = r"c:\Users\rahul\OneDrive\Desktop\ILitMySport_App\admin_dashboard.php"

with open(file_path, "r", encoding="utf-8") as f:
    content = f.read()

# Replace any sequence of 3 or more newlines (possibly with carriage returns/spaces) with 2 newlines
cleaned = re.sub(r'(\r?\n){3,}', r'\n\n', content)

# Convert all newlines to CRLF (\r\n) for consistency on Windows
cleaned = cleaned.replace('\r\n', '\n').replace('\n', '\r\n')

with open(file_path, "w", encoding="utf-8") as f:
    f.write(cleaned)

print("Cleaned up newlines!")
