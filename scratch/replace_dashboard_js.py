import re

file_path = r"c:\Users\rahul\OneDrive\Desktop\ILitMySport_App\admin_dashboard.php"

with open(file_path, "r", encoding="utf-8") as f:
    content = f.read()

# Define the pattern to look for inside assignPackageFromDetails()
pattern = r"""(\s+)fetch\('ajax_assign_user_package\.php',\s*\{\s*method:\s*'POST',\s*headers:\s*\{\s*'Content-Type':\s*'application/json'\s*\},\s*body:\s*JSON\.stringify\(payload\)\s*\}\)\s*\.then\(r\s*=>\s*r\.json\(\)\)\s*\.then\(data\s*=>\s*\{\s*if\s*\(data\.success\)\s*\{\s*alert\(data\.message\s*\|\|\s*'Package assigned successfully\.'\);\s*location\.reload\(\);\s*\}\s*else\s*\{\s*alert\(data\.message\s*\|\|\s*'Failed to assign package\.'\);\s*\}\s*\}\);"""

match = re.search(pattern, content)
if match:
    indent = match.group(1)
    replacement = f"""{indent}fetch('ajax_assign_user_package.php', {{
{indent}    method: 'POST',
{indent}    headers: {{ 'Content-Type': 'application/json' }},
{indent}    body: JSON.stringify(payload)
{indent}}})
{indent}    .then(r => r.json())
{indent}    .then(data => {{
{indent}        if (data.success) {{
{indent}            detailsModalNeedsReload = true;
{indent}            alert(data.message || 'Package assigned successfully.');
{indent}            showRegistrationDetails(currentRegDetailsId);
{indent}        }} else {{
{indent}            alert(data.message || 'Failed to assign package.');
{indent}        }}
{indent}    }});
{indent}}}

{indent}function removeAssignedPackage(userPackageId, event) {{
{indent}    if (event) event.preventDefault();
{indent}    if (!confirm('Are you sure you want to remove this package assignment?')) {{
{indent}        return;
{indent}    }}
{indent}    fetch('ajax_assign_user_package.php?action=delete', {{
{indent}        method: 'POST',
{indent}        headers: {{ 'Content-Type': 'application/json' }},
{indent}        body: JSON.stringify({{ user_package_id: userPackageId }})
{indent}    }})
{indent}    .then(r => r.json())
{indent}    .then(data => {{
{indent}        if (data.success) {{
{indent}            detailsModalNeedsReload = true;
{indent}            alert(data.message || 'Package removed successfully.');
{indent}            showRegistrationDetails(currentRegDetailsId);
{indent}        }} else {{
{indent}            alert(data.message || 'Failed to remove package.');
{indent}        }}
{indent}    }})
{indent}    .catch(err => {{
{indent}        alert('Error removing package.');
{indent}    }});"""
    
    # We replace the matched block
    new_content = content[:match.start()] + replacement + content[match.end():]
    with open(file_path, "w", encoding="utf-8") as f:
        f.write(new_content)
    print("Replacement successful!")
else:
    print("Pattern not found!")
