<?php
require_once __DIR__ . '/includes/session_init.php';

rbac_require_director_dashboard();

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) { die("Database connection failed."); }

// Revenue from Interns (amount_paid in registrations, category = intern)
$intern_revenue = 0;
$r = $conn->query("SELECT COALESCE(SUM(CAST(NULLIF(TRIM(COALESCE(amount_paid,'')),'') AS DECIMAL(10,2))), 0) AS total FROM registrations WHERE LOWER(TRIM(COALESCE(category,''))) = 'intern'");
if ($r && $row = $r->fetch_assoc()) $intern_revenue = (float)($row['total'] ?? 0);

$intern_payments = [];
$total_gst = 0;
$q = $conn->query("SELECT id, full_name, category, amount_paid, gst_amount, payment_mode, payment_bank, reg_date FROM registrations WHERE TRIM(COALESCE(amount_paid,'')) != '' AND CAST(NULLIF(TRIM(amount_paid),'') AS DECIMAL(10,2)) > 0 ORDER BY reg_date DESC");
if ($q && $q->num_rows > 0) {
    while ($row = $q->fetch_assoc()) {
        $intern_payments[] = $row;
        $total_gst += (float)($row['gst_amount'] ?? 0);
    }
}
$conn->close();

function fmtMoney($n) {
    return '₹' . number_format((float)$n, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Revenue - Director | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        ::-webkit-scrollbar { height: 6px; width: 6px; }
        ::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 8px; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 8px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'revenue'; include __DIR__ . '/includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Revenue Analytics';
        $it_header_subtitle = 'Financial overview and student registration diagnostics.';
        $it_header_extra = '<a href="director_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="mb-8">
                <div id="internRevenueCard" class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-8 shadow-xl shadow-slate-200/50 flex items-center justify-between cursor-pointer hover:border-blue-200/50 transition-all group active:scale-[0.98]" role="button" tabindex="0">
                    <div>
                        <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest leading-relaxed mb-2">Cumulative Intern Revenue</p>
                        <p class="text-4xl font-black text-[#0a192f] tracking-tight group-hover:text-blue-600 transition-colors"><?php echo fmtMoney($intern_revenue); ?></p>
                        <p class="text-slate-400 text-[10px] font-bold mt-4 uppercase tracking-widest flex items-center gap-2 italic">
                            <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-pulse"></span>
                            Live Registry Count: <?php echo count($intern_payments); ?> Entries
                        </p>
                    </div>
                    <div class="w-20 h-20 rounded-2xl bg-slate-50 border border-slate-100 flex items-center justify-center text-slate-400 text-3xl group-hover:bg-blue-50 group-hover:border-blue-100 group-hover:text-blue-600 transition-all">
                        <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>

                <div class="mt-6 bg-emerald-600 border border-emerald-500 rounded-3xl p-8 shadow-xl shadow-emerald-200/50 flex items-center justify-between text-white">
                    <div>
                        <p class="text-[10px] text-emerald-100 font-black uppercase tracking-widest leading-relaxed mb-2">Total GST Collected</p>
                        <p class="text-4xl font-black tracking-tight"><?php echo fmtMoney($total_gst); ?></p>
                        <p class="text-emerald-100 text-[10px] font-bold mt-4 uppercase tracking-widest">Calculated from verified receipts</p>
                    </div>
                    <div class="w-20 h-20 rounded-2xl bg-white/10 border border-white/20 flex items-center justify-center text-white text-3xl">
                        <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                </div>

                <?php if (!empty($intern_payments)): ?>
                    <div id="recentPaymentsList" class="mt-8 bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                        <div class="p-8 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 class="text-lg font-black text-[#0a192f]">Transaction Audit Trail</h3>
                                <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Registry Verified • Latest 50 Payments</p>
                            </div>
                            <button onclick="document.getElementById('recentPaymentsList').classList.add('hidden')" class="text-slate-400 hover:text-red-500 transition-colors">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>
                        <div class="p-4 md:p-6 border-b border-slate-100">
                            <div class="flex flex-col md:flex-row md:items-center gap-3">
                                <div class="w-full md:w-56">
                                    <select
                                        id="auditTrailTypeFilter"
                                        class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3 px-4 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all"
                                    >
                                        <option value="">All Registration Types</option>
                                        <option value="intern">Intern</option>
                                        <option value="athlete">Athlete</option>
                                        <option value="special_athlete">Special Athlete</option>
                                        <option value="visitor">Visitor</option>
                                    </select>
                                </div>
                                <div class="flex-1 relative">
                                    <input
                                        type="text"
                                        id="auditTrailSearch"
                                        placeholder="Search by name, bank, amount, stamp..."
                                        class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3 px-5 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all placeholder:text-slate-300"
                                    />
                                    <div class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-300 pointer-events-none">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                        </svg>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    id="auditTrailClearBtn"
                                    class="px-4 py-3 bg-white hover:bg-slate-50 text-slate-600 border border-slate-200 rounded-2xl text-[10px] font-black uppercase tracking-widest transition-all"
                                >
                                    Clear
                                </button>
                            </div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                        <th class="p-5">Payee Identity</th>
                                        <th class="p-5 text-center">Protocol / Bank</th>
                                        <th class="p-5 text-center">Stamp</th>
                                        <th class="p-5 text-right">GST</th>
                                        <th class="p-5 text-right">Total Credit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100" id="auditTrailTbody">
                                    <?php foreach (array_slice($intern_payments, 0, 50) as $p): ?>
                                        <?php
                                        $category = strtolower(trim((string)($p['category'] ?? '')));
                                        $search_blob = strtolower(
                                            trim(($p['full_name'] ?? '') . ' ' .
                                            ($p['id'] ?? '') . ' ' .
                                            ($p['category'] ?? '') . ' ' .
                                            ($p['payment_mode'] ?? '') . ' ' .
                                            ($p['payment_bank'] ?? '') . ' ' .
                                            ($p['reg_date'] ?? '') . ' ' .
                                            (string)($p['amount_paid'] ?? ''))
                                        );
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors" data-search="<?php echo htmlspecialchars($search_blob, ENT_QUOTES, 'UTF-8'); ?>" data-type="<?php echo htmlspecialchars($category, ENT_QUOTES, 'UTF-8'); ?>">
                                            <td class="p-5">
                                                <div class="flex flex-col">
                                                    <span class="text-sm font-bold text-[#0a192f] uppercase tracking-tight"><?php echo htmlspecialchars($p['full_name']); ?></span>
                                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5">ENTITY_ID: #<?php echo str_pad($p['id'], 4, '0', STR_PAD_LEFT); ?> · <?php echo htmlspecialchars(str_replace('_', ' ', $category ?: 'unknown')); ?></span>
                                                </div>
                                            </td>
                                            <td class="p-5 text-center">
                                                <div class="flex flex-col items-center">
                                                    <span class="text-[10px] font-black text-blue-600 uppercase tracking-widest px-2 py-0.5 bg-blue-50 border border-blue-100 rounded-lg"><?php echo htmlspecialchars($p['payment_mode'] ?? 'CORE'); ?></span>
                                                    <span class="text-[9px] text-slate-400 font-bold mt-1"><?php echo htmlspecialchars($p['payment_bank'] ?? 'VIRTUAL'); ?></span>
                                                </div>
                                            </td>
                                            <td class="p-5 text-center font-bold text-slate-500 text-xs uppercase tracking-tighter">
                                                <?php echo $p['reg_date'] ? date('M d, Y', strtotime($p['reg_date'])) : 'PENDING'; ?>
                                            </td>
                                            <td class="p-5 text-right font-bold text-slate-400 text-xs italic">
                                                <?php echo (float)($p['gst_amount'] ?? 0) > 0 ? fmtMoney($p['gst_amount']) : '—'; ?>
                                            </td>
                                            <td class="p-5 text-right font-black text-[#0a192f] text-sm tracking-tight italic">
                                                <?php echo fmtMoney($p['amount_paid']); ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="auditNoMatchRow" class="hidden">
                                        <td colspan="4" class="p-20 text-center text-slate-400 text-sm font-bold">No matching transactions found.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl p-12 text-center shadow-sm">
                <div class="w-16 h-16 bg-slate-100 rounded-2xl flex items-center justify-center text-slate-300 mx-auto mb-6">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
                <h3 class="text-sm font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Diagnostic Notice</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto leading-relaxed">External revenue streams from Sports Diagnostic Packages are currently being mapped to the registry. Analytics pending.</p>
            </div>
        </div>
    </main>
    <script>
        (function() {
            var card = document.getElementById('internRevenueCard');
            var list = document.getElementById('recentPaymentsList');
            if (card && list) {
                card.addEventListener('click', function() { list.classList.toggle('hidden'); });
                card.addEventListener('keydown', function(e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); list.classList.toggle('hidden'); } });
            }

            var searchEl = document.getElementById('auditTrailSearch');
            var typeEl = document.getElementById('auditTrailTypeFilter');
            var clearBtn = document.getElementById('auditTrailClearBtn');
            var tbody = document.getElementById('auditTrailTbody');
            var noMatchRow = document.getElementById('auditNoMatchRow');

            if (tbody) {
                var rows = tbody.querySelectorAll('tr[data-search]');
                var applyAuditFilters = function() {
                    var q = searchEl ? (searchEl.value || '').trim().toLowerCase() : '';
                    var selectedType = typeEl ? (typeEl.value || '').trim().toLowerCase() : '';
                    var visible = 0;
                    rows.forEach(function(tr) {
                        var text = (tr.getAttribute('data-search') || '');
                        var rowType = (tr.getAttribute('data-type') || '').toLowerCase();
                        var searchMatch = q === '' || text.indexOf(q) !== -1;
                        var typeMatch = selectedType === '' || rowType === selectedType;
                        var show = searchMatch && typeMatch;
                        tr.style.display = show ? '' : 'none';
                        if (show) visible++;
                    });
                    if (noMatchRow) noMatchRow.classList.toggle('hidden', visible > 0);
                };
                if (searchEl) searchEl.addEventListener('input', applyAuditFilters);
                if (typeEl) typeEl.addEventListener('change', applyAuditFilters);
                applyAuditFilters();
            }

            if (clearBtn && searchEl) {
                clearBtn.addEventListener('click', function() {
                    searchEl.value = '';
                    if (typeEl) typeEl.value = '';
                    searchEl.dispatchEvent(new Event('input', { bubbles: true }));
                    searchEl.focus();
                });
            }
        })();
    </script>
</body>
</html>

