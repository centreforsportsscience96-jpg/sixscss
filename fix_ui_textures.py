import os, re

ROOT = r"C:\Users\chanthani N R\Desktop\just for 5000\Sports-Science-Engine"
EXTENSIONS = (".php", ".html")
SKIP_FILES = {"fix_ui_textures.py", "login.html", "register.html"}

# ── Light-theme design tokens from admin_dashboard.php ─────────────────────
# card / section bg    : bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 rounded-2xl
# card header          : text-[#0a192f]
# label / caption      : text-slate-500
# value text           : text-[#0a192f]
# dividers             : border-white/50
# inputs               : bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f]
# body gradient        : bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5]
# sidebar              : bg-[#f4f7fb]
# Active sidebar item  : bg-blue-100 text-[#005af5]
# Inactive sidebar     : text-slate-500 hover:text-[#005af5] hover:bg-white
# Primary accent       : #005af5
# ───────────────────────────────────────────────────────────────────────────

# ordered substitutions: most specific first
REPLACEMENTS = [
    # ── duplicate blobs ──────────────────────────────────────────────────────
    # Remove the 2nd copy of the decorative blobs section (exact duplicate block)
    (
        re.compile(
            r"\n\s*<!-- Decorative background blobs -->\s*\n"
            r"\s*<div class=\"fixed top-\[-5%\][^>]+></div>\s*\n"
            r"\s*<div class=\"fixed bottom-\[-10%\][^>]+></div>\s*\n",
            re.MULTILINE,
        ),
        "\n",
        True,   # allow multiple — we'll keep first, delete extras via deduplicate step
    ),

    # ── dark section / card backgrounds → light glassmorphism ──────────────
    ("bg-gray-900 border border-gray-800", "bg-white/90 backdrop-blur-2xl border border-white/50", False),
    ("bg-gray-800 border border-gray-700", "bg-white/90 backdrop-blur-2xl border border-white/50", False),
    ("bg-gray-800 border border-gray-600", "bg-white/90 backdrop-blur-2xl border border-white/50", False),
    ("bg-gray-800 border border-white/50", "bg-white/90 backdrop-blur-2xl border border-white/50", False),
    ("class=\"bg-gray-800 ", 'class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 ', False),
    ("class=\"bg-gray-900 ", 'class="bg-white/90 backdrop-blur-2xl shadow-sm border border-white/50 ', False),

    # ── dark border dividers inside cards ────────────────────────────────────
    ("border-gray-700", "border-white/50",  False),
    ("border-gray-600", "border-slate-200", False),
    ("border-gray-800", "border-white/50",  False),
    ("divide-gray-700", "divide-white/50",  False),

    # ── label text colors ────────────────────────────────────────────────────
    ("text-gray-400", "text-slate-500", False),
    ("text-gray-500", "text-slate-500", False),
    # placeholder colors
    ("placeholder-gray-500", "placeholder-slate-400", False),
    ("placeholder-gray-400", "placeholder-slate-400", False),

    # ── value text inside cards ──────────────────────────────────────────────
    # Only when directly in <span class="... text-white ..."> inside attendance log
    # (buttons with white text intentionally are kept — matched by context)
    # We target text-gray-300 (data value colour)
    ("text-gray-300", "text-[#0a192f]", False),

    # ── dark form inputs ─────────────────────────────────────────────────────
    ("bg-gray-700 border border-gray-600 rounded-lg text-white", "bg-slate-50 border border-slate-300 rounded-lg text-[#0a192f]", False),
    ("bg-gray-700 border border-gray-600 rounded-lg", "bg-slate-50 border border-slate-300 rounded-lg", False),
    ("bg-gray-700 border border-gray-700", "bg-slate-50 border border-slate-300", False),
    ("bg-gray-700 border border-slate-300", "bg-slate-50 border border-slate-300", False),
    ("class=\"bg-gray-700 ", 'class="bg-slate-50 ', False),

    # ── back button dark bg used in attendance pages ─────────────────────────
    ("bg-gray-600 hover:bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased0 text-white",
     "bg-white hover:bg-slate-50 text-[#0a192f] border border-slate-200 shadow-sm",
     False),
    # generic back / secondary button dark
    ("class=\"bg-gray-600 hover:bg-gray-500 text-white", 'class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200', False),
    ("class=\"bg-gray-600 ", 'class="bg-slate-100 ', False),

    # ── heading/section label colours ───────────────────────────────────────
    ("text-sm font-bold text-gray-300", "text-sm font-bold text-slate-600", False),
    ("class=\"text-gray-300\"", 'class="text-[#0a192f]"', False),

    # ── message/feedback box colours (keep semantic colours) ─────────────────
    # red feedback already uses red-900/30 which is fine on light bg — keep
    # green feedback already uses green-900/30 — keep

    # ── Tailwind ring colours on dark inputs ─────────────────────────────────
    ("focus:ring-green-500 focus:border-transparent", "focus:ring-2 focus:ring-[#005af5]/20 focus:border-[#005af5]", False),
    ("focus:border-transparent", "focus:border-[#005af5]", False),

    # ── text-[#0a192f] on inline span labels inside generated HTML ──────────
    # NOTE: we only swap text-white that appears as a VALUE label (inside echo strings)
    # leaving button text-white alone (buttons have colored backgrounds)
    # Pattern: '"text-white font-medium">' followed by label text (not a button)
    # Done already in pass 2 — skip here
]

# ── special: attendance page duplicate blobs removal ─────────────────────────
DUPE_BLOB = re.compile(
    r"(<!-- Decorative background blobs -->\s*\n"
    r"    <div class=\"fixed top-\[-5%\][^>]+></div>\s*\n"
    r"    <div class=\"fixed bottom-\[-10%\][^>]+></div>)\s*\n"
    r"\s*\n?"
    r"\s*<!-- Decorative background blobs -->\s*\n"
    r"    <div class=\"fixed top-\[-5%\][^>]+></div>\s*\n"
    r"    <div class=\"fixed bottom-\[-10%\][^>]+></div>",
    re.MULTILINE,
)

changed_files = []

for fname in sorted(os.listdir(ROOT)):
    if not any(fname.endswith(ext) for ext in EXTENSIONS):
        continue
    if fname in SKIP_FILES:
        continue
    fpath = os.path.join(ROOT, fname)
    try:
        with open(fpath, "r", encoding="utf-8") as f:
            content = f.read()
    except Exception as e:
        print(f"  [SKIP] {fname}: {e}")
        continue

    original = content

    # 1. Remove duplicate blob sections
    content = DUPE_BLOB.sub(r"\1", content)

    # 2. Apply all string/regex substitutions
    for item in REPLACEMENTS:
        pat, repl, *_ = item
        if isinstance(pat, str):
            content = content.replace(pat, repl)
        else:
            content = pat.sub(repl, content)

    if content != original:
        with open(fpath, "w", encoding="utf-8") as f:
            f.write(content)
        changed_files.append(fname)
        print(f"  [FIXED] {fname}")

print(f"\n✅ Done. {len(changed_files)} file(s) updated.")
