import re

INPUT_FILE  = 'Untitled Diagram.drawio (1).html'

with open(INPUT_FILE, 'r', encoding='utf-8') as f:
    raw = f.read()

# Extract the data-mxgraph attribute value (the big JSON blob)
match = re.search(r'(data-mxgraph="[^"]{10,}")', raw, re.DOTALL)
if not match:
    print('ERROR: could not find data-mxgraph attribute')
    exit(1)

data_attr = match.group(1)
print(f'Extracted data-mxgraph ({len(data_attr)} chars)')

# Build a clean, minimal HTML file with ONLY a back button + the diagram
new_html = """<!--[if IE]><meta http-equiv="X-UA-Compatible" content="IE=5,IE=9" ><![endif]-->
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin Navigation Hub</title>
    <style>
        body {
            margin: 0;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f8fafc;
        }

        .floating-nav {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 9999;
        }

        .floating-btn {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid rgba(0, 0, 0, 0.1);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            cursor: pointer;
            transition: all 0.2s;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(8px);
            color: #475569;
        }

        .floating-btn:hover { background: #fff; color: #2563eb; }
        .floating-btn:active { transform: scale(0.95); }
    </style>
</head>

<body>

    <!-- Back Button -->
    <div class="floating-nav">
        <button onclick="window.history.back()" class="floating-btn" title="Back">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
        </button>
    </div>

    <div class="mxgraph" style="max-width:100%;border:1px solid transparent;" DATAATTR></div>

    <script type="text/javascript" src="https://viewer.diagrams.net/js/viewer-static.min.js"></script>

</body>
</html>
"""

new_html = new_html.replace('DATAATTR', data_attr)

with open(INPUT_FILE, 'w', encoding='utf-8') as f:
    f.write(new_html)

print(f'Done. Written {len(new_html)} bytes.')
