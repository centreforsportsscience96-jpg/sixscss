<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Analytics — IT Control</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes slide-up {
            from { transform: translateY(10px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        .animate-in { animation: slide-up 0.3s ease-out forwards; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    </style>
</head>

<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php $it_nav_active = 'analytics';
    include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Patient Analytics';
        $it_header_subtitle = 'Registration and payment insights, filtered by date range.';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="max-w-7xl mx-auto">

                <!-- Date Filter Bar -->
                <div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-5 mb-6 animate-in">
                    <div class="flex items-center justify-between gap-4 flex-wrap mb-4">
                        <div class="inline-flex bg-slate-50 border border-slate-200 rounded-xl p-1">
                            <button type="button" id="paFilterLast7" class="pa-filter-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600">Last 7 Days</button>
                            <button type="button" id="paFilterLast30" class="pa-filter-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600">Last 30 Days</button>
                            <button type="button" id="paFilterCustom" class="pa-filter-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600">Custom Range</button>
                        </div>
                        <a id="paExportBtn" href="#" aria-disabled="true"
                            class="pointer-events-none opacity-40 flex items-center gap-2 px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-lg shadow-emerald-500/20 transition-all active:scale-95">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                            Export to Excel
                        </a>
                    </div>
                    <div id="paCustomRangeRow" class="hidden items-center gap-2 flex-wrap">
                        <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest">From</label>
                        <input type="date" id="paCustomFrom" class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:border-blue-500">
                        <label class="text-[9px] font-black text-slate-400 uppercase tracking-widest">To</label>
                        <input type="date" id="paCustomTo" class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg bg-white text-slate-700 focus:outline-none focus:border-blue-500">
                        <button type="button" id="paCustomApplyBtn" class="px-4 py-1.5 bg-[#005af5] hover:bg-blue-700 text-white rounded-lg text-[10px] font-black uppercase tracking-widest transition-all">Apply</button>
                    </div>
                    <p id="paRangeLabel" class="text-[10px] font-bold text-slate-400 mt-3 hidden"></p>
                </div>

                <!-- Placeholder before any filter selected -->
                <div id="paEmptyState" class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-16 text-center animate-in">
                    <div class="text-4xl mb-3">📅</div>
                    <h2 class="text-lg font-black text-[#0a192f] mb-2">Select a date filter to begin</h2>
                    <p class="text-sm text-slate-500">Choose Last 7 Days, Last 30 Days, or a Custom Range above — no data is shown until a filter is applied.</p>
                </div>

                <!-- Results (hidden until data loads) -->
                <div id="paResults" class="hidden">

                    <!-- Summary cards -->
                    <div id="paSummaryGrid" class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6"></div>

                    <!-- Revenue by service -->
                    <div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 p-5 mb-6 animate-in">
                        <h3 class="font-black text-[#0a192f] uppercase tracking-widest text-xs mb-3">Revenue By Service</h3>
                        <div id="paRevenueByService" class="flex flex-wrap gap-2"></div>
                    </div>

                    <!-- Patient table -->
                    <div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                        <div class="p-5 border-b border-white/50 bg-slate-50/30 flex items-center justify-between">
                            <h3 class="font-black text-[#0a192f] uppercase tracking-widest text-xs">Patient Registrations</h3>
                            <span id="paPatientCount" class="text-[10px] font-bold text-slate-400 uppercase bg-slate-100 px-2.5 py-1 rounded-full"></span>
                        </div>
                        <div class="overflow-x-auto max-h-[560px] overflow-y-auto custom-scrollbar">
                            <table class="w-full text-left text-sm">
                                <thead class="sticky top-0 z-10">
                                    <tr class="bg-slate-50 border-b border-slate-100 text-[9px] font-black text-slate-400 uppercase tracking-widest">
                                        <th class="p-4">Reg. Date</th>
                                        <th class="p-4">Patient</th>
                                        <th class="p-4 text-center">Client Type</th>
                                        <th class="p-4">Service</th>
                                        <th class="p-4">Package</th>
                                        <th class="p-4 text-right">Payment</th>
                                        <th class="p-4 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="paPatientTbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Payment History Modal -->
    <div id="paHistoryModal" class="fixed inset-0 bg-[#0a192f]/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 hidden">
        <div class="bg-white w-full max-w-2xl max-h-[85vh] flex flex-col rounded-3xl shadow-2xl overflow-hidden animate-in">
            <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/50 shrink-0">
                <div>
                    <h2 class="text-lg font-black text-[#0a192f]">Payment History</h2>
                    <p id="paHistoryPatientName" class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-0.5"></p>
                </div>
                <button type="button" id="paHistoryCloseBtn" class="w-8 h-8 flex items-center justify-center text-slate-400 hover:text-red-500 transition-colors">✕</button>
            </div>
            <div class="p-6 overflow-y-auto custom-scrollbar">
                <div id="paHistoryPackageBox" class="hidden mb-5 p-4 bg-indigo-50 border border-indigo-100 rounded-2xl"></div>
                <div id="paHistoryList" class="space-y-3"></div>
            </div>
        </div>
    </div>

    <script>
        var paState = null; // { filter, date_from, date_to }

        function paEscapeHtml(str) {
            var div = document.createElement('div');
            div.textContent = str === null || str === undefined ? '' : String(str);
            return div.innerHTML;
        }

        function paFmtMoney(n) {
            return '₹' + Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function paFmtDate(d) {
            if (!d) return '—';
            var dt = new Date(d);
            if (isNaN(dt.getTime())) return d;
            return dt.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
        }

        var paActiveBtnClass = 'pa-filter-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all bg-[#005af5] text-white shadow-sm';
        var paInactiveBtnClass = 'pa-filter-btn px-4 py-2 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all text-slate-500 hover:text-blue-600';

        function paSetActiveButton(id) {
            document.querySelectorAll('.pa-filter-btn').forEach(function (b) { b.className = paInactiveBtnClass; });
            if (id) document.getElementById(id).className = paActiveBtnClass;
        }

        function paClientTypeBadge(type) {
            var cls = 'bg-emerald-50 text-emerald-700 border-emerald-200';
            if (type === 'DYES') cls = 'bg-blue-50 text-blue-700 border-blue-200';
            else if (type === 'VIP') cls = 'bg-violet-50 text-violet-700 border-violet-200';
            return '<span class="px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest border ' + cls + '">' + paEscapeHtml(type) + '</span>';
        }

        function paStatusBadge(status) {
            var cls = status === 'Paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200';
            return '<span class="px-2.5 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest border ' + cls + '">' + paEscapeHtml(status) + '</span>';
        }

        function paRenderSummary(summary) {
            var cards = [
                { label: 'Total Patients', value: summary.total_patients, color: 'text-[#0a192f]' },
                { label: 'DYES', value: summary.dyes_count, color: 'text-blue-600' },
                { label: 'Paid', value: summary.paid_count, color: 'text-emerald-600' },
                { label: 'VIP', value: summary.vip_count, color: 'text-violet-600' },
                { label: 'Total Revenue', value: paFmtMoney(summary.total_revenue), color: 'text-[#0a192f]' },
                { label: 'Revenue From Packages', value: paFmtMoney(summary.revenue_from_packages), color: 'text-[#0a192f]' },
                { label: 'Package Enrollments', value: summary.package_enrollments, color: 'text-[#0a192f]' },
                { label: 'Avg Payment / Patient', value: paFmtMoney(summary.average_payment_per_patient), color: 'text-[#0a192f]' },
            ];
            document.getElementById('paSummaryGrid').innerHTML = cards.map(function (c) {
                return '<div class="bg-white/80 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-lg shadow-slate-200/40 p-5 animate-in">' +
                    '<p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">' + c.label + '</p>' +
                    '<p class="text-xl font-black ' + c.color + '">' + c.value + '</p>' +
                    '</div>';
            }).join('');

            var services = Object.keys(summary.revenue_by_service);
            var svcEl = document.getElementById('paRevenueByService');
            if (services.length === 0) {
                svcEl.innerHTML = '<span class="text-xs font-bold text-slate-300">No revenue recorded for this range.</span>';
            } else {
                svcEl.innerHTML = services.map(function (s) {
                    return '<div class="px-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-600">' +
                        paEscapeHtml(s) + ': <span class="text-[#0a192f]">' + paFmtMoney(summary.revenue_by_service[s]) + '</span></div>';
                }).join('');
            }
        }

        function paRenderPatientRow(p) {
            return '<tr class="hover:bg-slate-50/50 transition-colors cursor-pointer pa-patient-row" data-registration-id="' + p.registration_id + '" data-name="' + paEscapeHtml(p.name) + '">' +
                '<td class="p-4 text-xs font-bold text-slate-500">' + paFmtDate(p.reg_date) + '</td>' +
                '<td class="p-4 text-sm font-bold text-[#0a192f]">' + paEscapeHtml(p.name) + '</td>' +
                '<td class="p-4 text-center">' + paClientTypeBadge(p.client_type) + '</td>' +
                '<td class="p-4 text-xs font-semibold text-slate-600">' + paEscapeHtml(p.service_name) + '</td>' +
                '<td class="p-4 text-xs font-semibold text-slate-600">' + (p.package_name ? paEscapeHtml(p.package_name) : '<span class="text-slate-300">—</span>') + '</td>' +
                '<td class="p-4 text-right text-xs font-black text-[#0a192f]">' + paFmtMoney(p.payment_total) + '</td>' +
                '<td class="p-4 text-center">' + paStatusBadge(p.payment_status) + '</td>' +
                '</tr>';
        }

        function paLoadData() {
            if (!paState) return;
            var emptyState = document.getElementById('paEmptyState');
            var results = document.getElementById('paResults');
            var tbody = document.getElementById('paPatientTbody');
            var countEl = document.getElementById('paPatientCount');
            var rangeLabel = document.getElementById('paRangeLabel');
            var exportBtn = document.getElementById('paExportBtn');

            emptyState.classList.add('hidden');
            results.classList.remove('hidden');
            tbody.innerHTML = '<tr><td colspan="7" class="p-10 text-center text-xs font-bold text-slate-400">Loading…</td></tr>';
            countEl.textContent = '';

            var url = 'ajax_patient_analytics.php?action=get_patients&filter=' + encodeURIComponent(paState.filter);
            if (paState.date_from) url += '&date_from=' + encodeURIComponent(paState.date_from);
            if (paState.date_to) url += '&date_to=' + encodeURIComponent(paState.date_to);

            var exportUrl = 'export_patient_analytics.php?filter=' + encodeURIComponent(paState.filter);
            if (paState.date_from) exportUrl += '&date_from=' + encodeURIComponent(paState.date_from);
            if (paState.date_to) exportUrl += '&date_to=' + encodeURIComponent(paState.date_to);
            exportBtn.href = exportUrl;
            exportBtn.classList.remove('pointer-events-none', 'opacity-40');

            fetch(url)
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) {
                        tbody.innerHTML = '<tr><td colspan="7" class="p-10 text-center text-xs font-bold text-rose-500">' + paEscapeHtml(data.message || 'Failed to load analytics') + '</td></tr>';
                        return;
                    }
                    rangeLabel.textContent = 'Showing ' + paFmtDate(data.range.from) + ' — ' + paFmtDate(data.range.to);
                    rangeLabel.classList.remove('hidden');

                    paRenderSummary(data.summary);

                    var patients = data.patients || [];
                    countEl.textContent = patients.length + ' patient' + (patients.length === 1 ? '' : 's');
                    if (patients.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="7" class="p-10 text-center text-xs font-bold text-slate-400">No patients registered in this date range.</td></tr>';
                        return;
                    }
                    tbody.innerHTML = patients.map(paRenderPatientRow).join('');
                    tbody.querySelectorAll('.pa-patient-row').forEach(function (row) {
                        row.addEventListener('click', function () {
                            paOpenHistoryModal(row.getAttribute('data-registration-id'), row.getAttribute('data-name'));
                        });
                    });
                })
                .catch(function () {
                    tbody.innerHTML = '<tr><td colspan="7" class="p-10 text-center text-xs font-bold text-rose-500">Network error loading analytics.</td></tr>';
                });
        }

        document.getElementById('paFilterLast7').addEventListener('click', function () {
            paSetActiveButton('paFilterLast7');
            document.getElementById('paCustomRangeRow').classList.add('hidden');
            paState = { filter: 'last7', date_from: null, date_to: null };
            paLoadData();
        });
        document.getElementById('paFilterLast30').addEventListener('click', function () {
            paSetActiveButton('paFilterLast30');
            document.getElementById('paCustomRangeRow').classList.add('hidden');
            paState = { filter: 'last30', date_from: null, date_to: null };
            paLoadData();
        });
        document.getElementById('paFilterCustom').addEventListener('click', function () {
            paSetActiveButton('paFilterCustom');
            document.getElementById('paCustomRangeRow').classList.remove('hidden');
        });
        document.getElementById('paCustomApplyBtn').addEventListener('click', function () {
            var from = document.getElementById('paCustomFrom').value;
            var to = document.getElementById('paCustomTo').value;
            if (!from || !to) {
                alert('Please select both a From and To date.');
                return;
            }
            if (from > to) {
                alert('The From date must be before the To date.');
                return;
            }
            paState = { filter: 'custom', date_from: from, date_to: to };
            paLoadData();
        });

        // ---- Payment history modal ----
        var paHistoryModal = document.getElementById('paHistoryModal');
        function paOpenHistoryModal(registrationId, name) {
            document.getElementById('paHistoryPatientName').textContent = name;
            var list = document.getElementById('paHistoryList');
            var pkgBox = document.getElementById('paHistoryPackageBox');
            list.innerHTML = '<p class="text-xs font-bold text-slate-400 text-center py-6">Loading…</p>';
            pkgBox.classList.add('hidden');
            paHistoryModal.classList.remove('hidden');

            fetch('ajax_patient_analytics.php?action=get_payment_history&registration_id=' + encodeURIComponent(registrationId))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) {
                        list.innerHTML = '<p class="text-xs font-bold text-rose-500 text-center py-6">' + paEscapeHtml(data.message || 'Failed to load payment history') + '</p>';
                        return;
                    }
                    if (data.package) {
                        var pkg = data.package;
                        pkgBox.classList.remove('hidden');
                        pkgBox.innerHTML = '<p class="text-[9px] font-black text-indigo-400 uppercase tracking-widest mb-1">Package</p>' +
                            '<p class="text-sm font-black text-[#0a192f]">' + paEscapeHtml(pkg.package_name) + ' — ' + paFmtMoney(pkg.package_amount) + '</p>' +
                            '<p class="text-xs font-semibold text-slate-500 mt-1">' + pkg.completed_sessions + ' / ' + pkg.total_sessions + ' sessions used · ' + pkg.remaining_sessions + ' remaining' +
                            (pkg.start_date ? ' · ' + paFmtDate(pkg.start_date) + ' to ' + paFmtDate(pkg.end_date) : '') + '</p>';
                    }

                    var history = data.history || [];
                    if (history.length === 0) {
                        list.innerHTML = '<p class="text-xs font-bold text-slate-400 text-center py-6">No payments recorded for this patient.</p>';
                        return;
                    }
                    list.innerHTML = history.map(function (h) {
                        return '<div class="p-4 bg-slate-50 border border-slate-200 rounded-2xl">' +
                            '<div class="flex items-center justify-between gap-3 mb-1">' +
                            '<span class="text-sm font-black text-[#0a192f]">' + paFmtMoney(h.amount) + '</span>' +
                            paStatusBadge(h.status) +
                            '</div>' +
                            '<p class="text-xs font-semibold text-slate-500">' + paFmtDate(h.payment_date) + (h.mode ? ' · ' + paEscapeHtml(h.mode) : '') + (h.utr_no ? ' · UTR: ' + paEscapeHtml(h.utr_no) : '') + '</p>' +
                            (h.service ? '<p class="text-xs font-semibold text-slate-500 mt-1">Service: ' + paEscapeHtml(h.service) + '</p>' : '') +
                            (h.invoice_id ? '<p class="text-[10px] font-bold text-slate-400 mt-1">Invoice: ' + paEscapeHtml(h.invoice_id) + '</p>' : '') +
                            '</div>';
                    }).join('');
                })
                .catch(function () {
                    list.innerHTML = '<p class="text-xs font-bold text-rose-500 text-center py-6">Network error loading payment history.</p>';
                });
        }
        document.getElementById('paHistoryCloseBtn').addEventListener('click', function () { paHistoryModal.classList.add('hidden'); });
        paHistoryModal.addEventListener('click', function (e) { if (e.target === paHistoryModal) paHistoryModal.classList.add('hidden'); });
    </script>

</body>

</html>
