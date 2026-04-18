<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';

rbac_require_director_dashboard();

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Projects — Director | I Lit My Sport</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', system-ui, -apple-system, sans-serif; }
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
        
        /* Premium Explorer Styles */
        .explorer-filter-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 8px 32px 0 rgba(15, 23, 42, 0.05);
        }

        .de-card {
            border-radius: 1.25rem;
            border: 1px solid rgba(226, 232, 240, 0.8);
            background: #fff;
            padding: 1.25rem;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }
        .de-card:hover {
            transform: translateY(-2px);
            border-color: #3b82f6;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        .de-card::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: #3b82f6;
            opacity: 0;
            transition: opacity 0.2s;
        }
        .de-card:hover::before {
            opacity: 1;
        }

        .de-kv {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.8125rem;
        }
        .de-kv:last-child { border-bottom: none; }
        .de-kv dt { color: #64748b; font-weight: 500; }
        .de-kv dd { color: #1e293b; font-weight: 600; text-align: right; }

        .select-modern {
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%2364748b' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.75rem center;
            background-repeat: no-repeat;
            background-size: 1.25em 1.25em;
            padding-right: 2.5rem;
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
        }

        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <!-- UI build <?php echo is_file(__FILE__) ? (string) filemtime(__FILE__) : '0'; ?> — if this number never changes in View Source, the server is serving an old file -->
    <?php $nav_active = 'projects'; include __DIR__ . '/includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = 'Projects';
        $it_header_subtitle = 'Registry, registrations, and ingested test data — read-only.';
        $it_header_extra = '<a href="director_dashboard.php" class="bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 px-4 py-2 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr; Dashboard</a>';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div id="loadError" class="hidden mb-6 p-4 bg-red-100 border border-red-200 text-red-700 rounded-2xl text-xs font-bold"></div>

            <!-- Module switcher: one Projects surface, two views -->
            <div class="mb-8 flex flex-col sm:flex-row sm:items-center gap-4">
                <div class="inline-flex rounded-2xl bg-white/90 backdrop-blur border border-white/50 p-1.5 gap-1 shadow-lg shadow-slate-200/40 w-full sm:w-auto" role="tablist" aria-label="Projects module">
                    <button type="button" id="moduleTabRegistry" data-module="registry" class="module-tab flex-1 sm:flex-none px-6 py-3 rounded-xl text-xs font-black uppercase tracking-widest bg-[#0a192f] text-white shadow-md transition-all">Project registry</button>
                    <button type="button" id="moduleTabExplorer" data-module="explorer" class="module-tab flex-1 sm:flex-none px-6 py-3 rounded-xl text-xs font-black uppercase tracking-widest text-slate-500 hover:text-slate-800 hover:bg-slate-50 transition-all">Data explorer</button>
                </div>
                <p class="text-[10px] text-slate-400 font-semibold sm:ml-2">Registry lists projects; Data explorer uses filters and a card list — open a row for full metrics.</p>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 md:gap-6 mb-8" id="kpiStrip">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-6 shadow-xl shadow-slate-200/50">
                    <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest">Total projects</p>
                    <p id="kpiTotal" class="text-2xl font-black text-[#0a192f] mt-1">—</p>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-6 shadow-xl shadow-slate-200/50">
                    <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest">Created (CH workflow)</p>
                    <p id="kpiCreated" class="text-2xl font-black text-[#0a192f] mt-1">—</p>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-6 shadow-xl shadow-slate-200/50">
                    <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest">Ingested data</p>
                    <p id="kpiIngested" class="text-2xl font-black text-[#0a192f] mt-1">—</p>
                    <p class="text-[9px] text-slate-400 mt-2 font-semibold">Files or legacy results &gt; 0</p>
                </div>
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-6 shadow-xl shadow-slate-200/50">
                    <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest">Registrations (sum)</p>
                    <p id="kpiRegSum" class="text-2xl font-black text-[#0a192f] mt-1">—</p>
                </div>
            </div>

            <div id="panelRegistry" class="space-y-6">
                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl p-6 shadow-xl shadow-slate-200/50">
                    <div class="flex flex-col lg:flex-row lg:items-center gap-4 flex-wrap">
                        <div class="flex rounded-2xl bg-slate-100 p-1 gap-1 flex-wrap" role="tablist">
                            <button type="button" data-filter="all" class="filter-tab px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest bg-white text-blue-600 shadow-sm">All</button>
                            <button type="button" data-filter="created" class="filter-tab px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest text-slate-500 hover:text-slate-700">Created</button>
                            <button type="button" data-filter="ingested" class="filter-tab px-4 py-2 rounded-xl text-xs font-black uppercase tracking-widest text-slate-500 hover:text-slate-700">Ingested</button>
                        </div>
                        <div class="flex-1 min-w-[200px] relative">
                            <input type="search" id="projectSearch" placeholder="Search name, category, HOD, lead, creator…" class="w-full bg-slate-50 border border-slate-100 rounded-2xl py-3 px-4 pr-10 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200" autocomplete="off">
                            <svg class="w-4 h-4 text-slate-300 absolute right-4 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                    </div>
                </div>

                <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex items-center justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-black text-[#0a192f]">Project list</h2>
                            <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1"><span id="rowCount">0</span> rows</p>
                        </div>
                        <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Read-only</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="bg-slate-50/80 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-4 whitespace-nowrap">ID</th>
                                    <th class="p-4 min-w-[160px]">Project</th>
                                    <th class="p-4">Category</th>
                                    <th class="p-4">Workflow</th>
                                    <th class="p-4">HOD</th>
                                    <th class="p-4">Lead</th>
                                    <th class="p-4 text-right">Testees</th>
                                    <th class="p-4 text-right">Files</th>
                                    <th class="p-4 text-right">Legacy</th>
                                    <th class="p-4 text-right">Mapped</th>
                                    <th class="p-4">Creator</th>
                                    <th class="p-4 whitespace-nowrap">Created</th>
                                    <th class="p-4 whitespace-nowrap text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="projectsTbody" class="divide-y divide-slate-100">
                                <tr><td colspan="13" class="p-8 text-center text-slate-400 font-semibold">Loading…</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div id="panelExplorer" class="hidden space-y-6">
                <!-- Explorer Controls -->
                <div class="explorer-filter-card rounded-[2.5rem] p-8 md:p-10 border border-white/60 shadow-2xl shadow-slate-200/60">
                    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-8 mb-10">
                        <div class="max-w-2xl">
                            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-blue-50 text-blue-600 border border-blue-100 mb-4">
                                <span class="relative flex h-2 w-2">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-blue-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2 w-2 bg-blue-500"></span>
                                </span>
                                <span class="text-[10px] font-black uppercase tracking-widest">Interactive Explorer</span>
                            </div>
                            <h2 class="text-3xl font-black text-slate-900 tracking-tight leading-tight">Data Intelligence Center</h2>
                            <p class="text-slate-500 mt-2 text-base font-medium leading-relaxed">Cross-analyze project results, athlete metrics, and sessions with real-time filters.</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <button type="button" id="explorer-btn-reset" class="group flex items-center gap-2 px-6 py-3.5 rounded-2xl bg-white border border-slate-200 text-sm font-bold text-slate-600 hover:text-red-600 hover:border-red-100 hover:bg-red-50 transition-all shadow-sm">
                                <svg class="w-4 h-4 transition-transform group-hover:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                Reset Filters
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 items-end">
                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-xs font-black text-slate-400 uppercase tracking-widest ml-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                Active Project
                            </label>
                            <select id="explorer-project-select" class="select-modern w-full px-5 py-4 bg-white/50 border border-slate-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-400 outline-none transition-all font-semibold text-slate-700">
                                <option value="">-- Choose a Project --</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-xs font-black text-slate-400 uppercase tracking-widest ml-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 11h.01M7 15h.01M11 7h.01M11 11h.01M11 15h.01M15 7h.01M15 11h.01M15 15h.01"/></svg>
                                Domain Category
                            </label>
                            <select id="explorer-category-select" class="select-modern w-full px-5 py-4 bg-white/50 border border-slate-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-400 outline-none transition-all font-semibold text-slate-700">
                                <option value="">-- All Categories --</option>
                                <option value="Physical">Physical</option>
                                <option value="Cognitive">Cognitive</option>
                                <option value="Nutritional">Nutrition</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-xs font-black text-slate-400 uppercase tracking-widest ml-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                Session File
                            </label>
                            <select id="explorer-file-select" disabled class="select-modern w-full px-5 py-4 bg-white/50 border border-slate-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-400 outline-none transition-all font-semibold text-slate-700 disabled:opacity-50 disabled:cursor-not-allowed">
                                <option value="">-- Choose Project First --</option>
                            </select>
                        </div>
                        <div class="space-y-2">
                            <label class="flex items-center gap-2 text-xs font-black text-slate-400 uppercase tracking-widest ml-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                Athlete Search
                            </label>
                            <div class="relative">
                                <input type="text" id="explorer-search" placeholder="Search Name or ID..." class="w-full px-5 py-4 bg-white/50 border border-slate-200 rounded-2xl focus:ring-4 focus:ring-blue-500/10 focus:border-blue-400 outline-none transition-all font-semibold text-slate-700 placeholder:text-slate-300" autocomplete="off">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- KPI Grid -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm flex items-center gap-5 transition-all hover:shadow-md">
                        <div class="h-14 w-14 rounded-2xl bg-blue-50 flex items-center justify-center text-blue-600">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        </div>
                        <div>
                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Total Athletes</p>
                            <p id="kpi-athletes" class="text-3xl font-black text-slate-900 leading-none">0</p>
                        </div>
                    </div>
                    <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm flex items-center gap-5 transition-all hover:shadow-md">
                        <div class="h-14 w-14 rounded-2xl bg-purple-50 flex items-center justify-center text-purple-600">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </div>
                        <div>
                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Total Sessions</p>
                            <p id="kpi-files" class="text-3xl font-black text-slate-900 leading-none">0</p>
                        </div>
                    </div>
                    <div class="bg-white rounded-3xl p-6 border border-slate-200 shadow-sm flex items-center gap-5 transition-all hover:shadow-md">
                        <div class="h-14 w-14 rounded-2xl bg-emerald-50 flex items-center justify-center text-emerald-600">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                        </div>
                        <div>
                            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-0.5">Total Data Points</p>
                            <p id="kpi-rows" class="text-3xl font-black text-slate-900 leading-none">0</p>
                        </div>
                    </div>
                </div>

                <!-- Explorer Toolbar & Results -->
                <div class="bg-white/90 rounded-[2rem] border border-slate-200/60 shadow-xl shadow-slate-200/30 overflow-hidden">
                    <div id="explorer-toolbar" class="hidden px-8 py-5 border-b border-slate-100 bg-slate-50/50">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-5">
                            <div class="flex items-center gap-3">
                                <div class="bg-blue-600 w-1 h-6 rounded-full"></div>
                                <p id="explorer-summary" class="text-sm font-bold text-slate-700"></p>
                            </div>
                            <div class="flex items-center gap-4" id="explorer-pagination-controls">
                                <div class="flex items-center bg-white border border-slate-200 rounded-xl p-1 shadow-sm">
                                    <button type="button" id="explorer-prev-btn" class="p-2 rounded-lg hover:bg-slate-50 text-slate-500 disabled:opacity-25 transition-all" disabled>
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                                    </button>
                                    <div class="h-4 w-px bg-slate-100 mx-1"></div>
                                    <span id="explorer-page-indicator" class="text-xs font-bold text-slate-500 min-w-[5rem] text-center px-2">Page 1</span>
                                    <div class="h-4 w-px bg-slate-100 mx-1"></div>
                                    <button type="button" id="explorer-next-btn" class="p-2 rounded-lg hover:bg-slate-50 text-slate-500 disabled:opacity-25 transition-all" disabled>
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="explorer-list-container" class="hidden"></div>

                    <div id="explorer-summary-container" class="hidden border-t border-slate-100 overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse min-w-max">
                            <thead class="bg-slate-50 sticky top-0 z-10 border-b border-slate-200 shadow-sm">
                                <tr id="explorer-table-header" class="text-[9px] font-black text-slate-500 uppercase tracking-widest">
                                    <!-- Dynamic Columns -->
                                </tr>
                            </thead>
                            <tbody id="explorer-table-body" class="divide-y divide-slate-100 bg-white">
                                <!-- Dynamic Rows -->
                            </tbody>
                        </table>
                    </div>

                    <div id="explorer-empty" class="hidden px-8 py-24 text-center">
                        <div class="mx-auto w-24 h-24 bg-slate-50 rounded-full flex items-center justify-center mb-6">
                            <svg class="w-10 h-10 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <h3 class="text-xl font-black text-slate-800">No results found</h3>
                        <p class="text-slate-400 mt-2 font-medium">Try adjusting your filters or search criteria.</p>
                    </div>

                    <div id="explorer-load-error" class="hidden m-8 p-6 bg-red-50 border border-red-100 rounded-2xl">
                        <div class="flex items-center gap-3 text-red-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <p class="font-bold text-sm" id="explorer-load-error-text"></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Explorer row detail (metrics) — Pages-style panel, not a spreadsheet -->
    <div id="explorerDetailModal" class="hidden fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-4 sm:p-6" aria-hidden="true">
        <div id="explorerDetailBackdrop" class="absolute inset-0 bg-slate-900/40 backdrop-blur-sm"></div>
        <div class="relative bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden">
            <div class="p-5 sm:p-6 border-b border-slate-100 flex items-start justify-between gap-4">
                <div>
                    <h3 id="explorerDetailTitle" class="text-lg font-black text-[#0a192f]">Test result</h3>
                    <p id="explorerDetailSubtitle" class="text-xs text-slate-500 mt-1 font-medium"></p>
                </div>
                <button type="button" id="explorerDetailClose" class="p-2 rounded-xl hover:bg-slate-100 text-slate-500 font-bold text-2xl leading-none" aria-label="Close">&times;</button>
            </div>
            <div id="explorerDetailSummary" class="px-5 sm:px-6 py-4 bg-slate-50/90 border-b border-slate-100 text-sm text-slate-600 space-y-1"></div>
            <div id="explorerDetailBody" class="flex-1 overflow-y-auto p-5 sm:p-6"></div>
        </div>
    </div>

    <!-- Registrations modal -->
    <div id="regModal" class="hidden fixed inset-0 z-[60] flex items-end sm:items-center justify-center p-4 sm:p-6" aria-hidden="true">
        <div id="regModalBackdrop" class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm"></div>
        <div class="relative bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-4xl max-h-[85vh] flex flex-col overflow-hidden">
            <div class="p-6 border-b border-slate-100 flex items-start justify-between gap-4">
                <div>
                    <h3 id="regModalTitle" class="text-lg font-black text-[#0a192f]">Registrations</h3>
                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">Read-only · up to 2000 rows</p>
                </div>
                <button type="button" id="regModalClose" class="p-2 rounded-xl hover:bg-slate-100 text-slate-500 font-bold" aria-label="Close">&times;</button>
            </div>
            <div id="regModalError" class="hidden mx-6 mt-4 p-3 bg-red-100 border border-red-200 text-red-700 rounded-xl text-xs font-bold"></div>
            <div class="flex-1 overflow-auto p-4 sm:p-6">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                            <th class="p-3">ID</th>
                            <th class="p-3">Testee ID</th>
                            <th class="p-3">Name</th>
                            <th class="p-3">Phone</th>
                            <th class="p-3">Email</th>
                            <th class="p-3 whitespace-nowrap">Registered</th>
                            <th class="p-3 min-w-[160px]">Demographics</th>
                        </tr>
                    </thead>
                    <tbody id="regModalTbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
(function () {
    const state = {
        projects: [],
        filter: 'all',
        search: '',
        module: 'registry'
    };

    const DIRECTOR_API = 'api_director_projects.php';
    let currentProjectResults = null;
    let currentProjectParams = null;
    let currentExplorerFilteredResults = [];
    let explorerCurrentPage = 1;
    const EXPLORER_PAGE_SIZE = 100;

    function updateModuleTabStyles() {
        const onReg = state.module === 'registry';
        document.querySelectorAll('.module-tab').forEach(btn => {
            const m = btn.getAttribute('data-module');
            const active = (m === 'registry' && onReg) || (m === 'explorer' && !onReg);
            btn.classList.toggle('bg-[#0a192f]', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('shadow-md', active);
            btn.classList.toggle('text-slate-500', !active);
            btn.classList.toggle('hover:text-slate-800', !active);
            btn.classList.toggle('hover:bg-slate-50', !active);
        });
    }

    function setModule(mod) {
        if (mod !== 'registry' && mod !== 'explorer') return;
        state.module = mod;
        const reg = document.getElementById('panelRegistry');
        const exp = document.getElementById('panelExplorer');
        if (mod === 'registry') {
            reg.classList.remove('hidden');
            exp.classList.add('hidden');
        } else {
            reg.classList.add('hidden');
            exp.classList.remove('hidden');
            loadDirectorExplorer();
        }
        updateModuleTabStyles();
    }

    document.getElementById('moduleTabRegistry').addEventListener('click', () => setModule('registry'));
    document.getElementById('moduleTabExplorer').addEventListener('click', () => setModule('explorer'));

    const regModal = document.getElementById('regModal');
    const regModalBackdrop = document.getElementById('regModalBackdrop');
    const regModalClose = document.getElementById('regModalClose');

    function closeRegModal() {
        regModal.classList.add('hidden');
        regModal.setAttribute('aria-hidden', 'true');
    }
    function openRegModal() {
        regModal.classList.remove('hidden');
        regModal.setAttribute('aria-hidden', 'false');
    }
    regModalBackdrop.addEventListener('click', closeRegModal);
    regModalClose.addEventListener('click', closeRegModal);

    async function fetchDirectorJson(url) {
        const r = await fetch(url, { credentials: 'same-origin' });
        const text = await r.text();
        if (!text.trim()) {
            throw new Error('Empty server response (HTTP ' + r.status + '). Often caused by a PHP fatal error or json_encode failure — check the server error log.');
        }
        let d;
        try {
            d = JSON.parse(text);
        } catch (err) {
            const snippet = text.length > 200 ? text.slice(0, 200).replace(/\s+/g, ' ') + '…' : text.replace(/\s+/g, ' ');
            throw new Error('Invalid JSON (HTTP ' + r.status + '): ' + snippet);
        }
        return d;
    }

    async function openProjectRegistrations(projectId, projectName) {
        document.getElementById('regModalTitle').textContent = 'Registrations — ' + (projectName || ('Project #' + projectId));
        document.getElementById('regModalError').classList.add('hidden');
        document.getElementById('regModalTbody').innerHTML = '<tr><td colspan="7" class="p-6 text-center text-slate-400">Loading…</td></tr>';
        openRegModal();
        try {
            const d = await fetchDirectorJson('api_director_projects.php?action=get_project_registrations&projectId=' + encodeURIComponent(projectId));
            if (!d.ok) throw new Error(d.message || 'Failed to load');
            const rows = Array.isArray(d.rows) ? d.rows : [];
            if (!rows.length) {
                document.getElementById('regModalTbody').innerHTML = '<tr><td colspan="7" class="p-6 text-center text-slate-400">No registrations for this project.</td></tr>';
                return;
            }
            document.getElementById('regModalTbody').innerHTML = rows.map(row => {
                const demo = row.project_demographics;
                let demoCell = '—';
                if (demo && typeof demo === 'object') {
                    const s = JSON.stringify(demo);
                    demoCell = '<span class="font-mono text-[10px] text-slate-600 block max-w-[220px] truncate" title="' + escapeHtml(s) + '">' + escapeHtml(s.length > 120 ? s.slice(0, 120) + '…' : s) + '</span>';
                }
                return `<tr class="align-top">
                    <td class="p-3 font-mono text-xs">${row.id}</td>
                    <td class="p-3 font-mono text-xs">${escapeHtml(String(row.unique_testee_id || ''))}</td>
                    <td class="p-3 font-semibold">${escapeHtml(String(row.full_name || ''))}</td>
                    <td class="p-3 text-slate-600">${escapeHtml(String(row.phone || ''))}</td>
                    <td class="p-3 text-slate-600 text-xs break-all">${escapeHtml(String(row.email || ''))}</td>
                    <td class="p-3 text-xs whitespace-nowrap text-slate-500">${escapeHtml(formatDate(row.reg_date))}</td>
                    <td class="p-3">${demoCell}</td>
                </tr>`;
            }).join('');
        } catch (e) {
            document.getElementById('regModalError').textContent = e.message || 'Could not load registrations.';
            document.getElementById('regModalError').classList.remove('hidden');
            document.getElementById('regModalTbody').innerHTML = '';
        }
    }

    function projectHasExplorerData(project) {
        return Number(project.file_count || 0) > 0 || Number(project.legacy_result_count || 0) > 0;
    }

    function explorerEligibleProjects() {
        const seen = new Set();
        return state.projects.filter(project => {
            if (!projectHasExplorerData(project)) return false;
            const projectId = String(project.ProjectID || '');
            if (!projectId || seen.has(projectId)) return false;
            seen.add(projectId);
            return true;
        });
    }

    function explorerProjectOptionLabel(project) {
        const name = project.ProjectName || 'Project';
        const files = Number(project.file_count || 0);
        const rows = Number(project.legacy_result_count || 0);
        const parts = [];
        if (files > 0) parts.push(files + ' file' + (files === 1 ? '' : 's'));
        if (rows > 0) parts.push(rows + ' row' + (rows === 1 ? '' : 's'));
        return parts.length ? name + ' • ' + parts.join(' • ') : name;
    }

    function preferredExplorerProjectId() {
        const projects = explorerEligibleProjects();
        if (!projects.length) return '';
        const christProject = projects.find(p => String(p.ProjectName || '').toLowerCase().includes('christ'));
        if (christProject) return String(christProject.ProjectID || '');
        return String(projects[0].ProjectID || '');
    }

    function syncExplorerProjectOptions() {
        const select = document.getElementById('explorer-project-select');
        if (!select) return;
        const current = select.value;
        select.innerHTML = '<option value="">-- Choose a Project --</option>';
        explorerEligibleProjects().forEach(p => {
            const option = document.createElement('option');
            option.value = String(p.ProjectID || '');
            option.textContent = explorerProjectOptionLabel(p);
            select.appendChild(option);
        });
        if (current && Array.from(select.options).some(opt => opt.value === current)) {
            select.value = current;
        } else {
            const preferred = preferredExplorerProjectId();
            if (preferred && Array.from(select.options).some(opt => opt.value === preferred)) {
                select.value = preferred;
            }
        }
    }

    async function loadDirectorExplorer() {
        syncExplorerProjectOptions();
        const projectSelect = document.getElementById('explorer-project-select');
        if (projectSelect && !projectSelect.value) {
            const preferred = preferredExplorerProjectId();
            if (preferred) projectSelect.value = preferred;
        }
        if (projectSelect && projectSelect.value) {
            loadExplorerFiles();
        } else {
            loadExplorerKPIs();
        }
    }

    function loadExplorerFiles() {
        const projectId = (document.getElementById('explorer-project-select') || {}).value || '';
        const category = (document.getElementById('explorer-category-select') || {}).value || '';
        const select = document.getElementById('explorer-file-select');
        const container = document.getElementById('explorer-list-container');
        const empty = document.getElementById('explorer-empty');
        const errEl = document.getElementById('explorer-load-error');
        if (errEl) errEl.classList.add('hidden');
        if (!select) return;

        const current = select.value;
        select.innerHTML = '<option value="">-- Select File to View Data --</option><option value="all">All Files</option>';
        if (container) container.classList.add('hidden');
        const listEl = document.getElementById('explorer-list');
        if (listEl) listEl.innerHTML = '';
        if (empty) empty.classList.add('hidden');

        if (!projectId) {
            select.disabled = true;
            select.innerHTML = '<option value="">-- Choose Project First --</option>';
            return;
        }

        select.disabled = false;
        fetch(DIRECTOR_API + '?action=get_project_files&projectId=' + encodeURIComponent(projectId) + '&category=' + encodeURIComponent(category))
            .then(r => r.json())
            .then(data => {
                if (!data.ok || !Array.isArray(data.files)) return;
                data.files.forEach(file => {
                    const option = document.createElement('option');
                    option.value = String(file.FileID || '');
                    option.textContent = file.FileName || ('File ' + file.FileID);
                    select.appendChild(option);
                });
                if (current && Array.from(select.options).some(opt => opt.value === current)) {
                    select.value = current;
                } else if (data.files.length) {
                    select.value = String(data.files[0].FileID || '');
                } else {
                    select.value = 'all';
                }
                if (select.value) {
                    loadProjectData();
                    loadExplorerKPIs();
                }
            })
            .catch(err => console.error('Explorer files load failed', err));
    }

    function clearExplorer() {
        const projectSelect = document.getElementById('explorer-project-select');
        const categorySelect = document.getElementById('explorer-category-select');
        const fileSelect = document.getElementById('explorer-file-select');
        const searchInput = document.getElementById('explorer-search');
        const container = document.getElementById('explorer-list-container');
        const empty = document.getElementById('explorer-empty');
        const listEl = document.getElementById('explorer-list');
        if (projectSelect) projectSelect.value = '';
        if (categorySelect) categorySelect.value = '';
        if (fileSelect) {
            fileSelect.innerHTML = '<option value="">-- Choose Project First --</option>';
            fileSelect.disabled = true;
        }
        if (searchInput) searchInput.value = '';
        if (listEl) listEl.innerHTML = '';
        if (container) container.classList.add('hidden');
        if (empty) empty.classList.add('hidden');
        currentProjectResults = null;
        currentProjectParams = null;
        currentExplorerFilteredResults = [];
        explorerCurrentPage = 1;
        updateExplorerToolbar();
        loadExplorerKPIs();
    }

    function loadExplorerKPIs() {
        const projectId = (document.getElementById('explorer-project-select') || {}).value || '';
        const categoryId = (document.getElementById('explorer-category-select') || {}).value || '';
        const fileId = (document.getElementById('explorer-file-select') || {}).value || '';
        const athletes = document.getElementById('kpi-athletes');
        const files = document.getElementById('kpi-files');
        const rows = document.getElementById('kpi-rows');
        if (!projectId) {
            if (athletes) athletes.textContent = '0';
            if (files) files.textContent = '0';
            if (rows) rows.textContent = '0';
            return;
        }
        let url = DIRECTOR_API + '?action=get_explorer_kpis';
        if (projectId) url += '&projectId=' + encodeURIComponent(projectId);
        if (categoryId) url += '&categoryId=' + encodeURIComponent(categoryId);
        if (fileId && fileId !== 'all') url += '&fileId=' + encodeURIComponent(fileId);
        fetch(url)
            .then(r => r.json())
            .then(data => {
                if (!data.ok) return;
                if (athletes) athletes.textContent = data.athletes || 0;
                if (files) files.textContent = data.files || 0;
                if (rows) rows.textContent = data.rows || 0;
            })
            .catch(err => console.error('Explorer KPI load failed', err));
    }

    function loadProjectData() {
        const projectId = (document.getElementById('explorer-project-select') || {}).value || '';
        const fileId = (document.getElementById('explorer-file-select') || {}).value || '';
        const categoryId = (document.getElementById('explorer-category-select') || {}).value || '';
        const container = document.getElementById('explorer-list-container');
        const empty = document.getElementById('explorer-empty');
        const listEl = document.getElementById('explorer-list');
        const summaryContainer = document.getElementById('explorer-summary-container');
        const errEl = document.getElementById('explorer-load-error');
        if (errEl) {
            errEl.classList.add('hidden');
            errEl.textContent = '';
        }

        if (!projectId || fileId === '') {
            if (container) container.classList.add('hidden');
            if (summaryContainer) summaryContainer.classList.add('hidden');
            if (empty) empty.classList.add('hidden');
            if (listEl) listEl.innerHTML = '';
            return;
        }

        currentProjectResults = null;
        currentProjectParams = null;
        currentExplorerFilteredResults = [];
        explorerCurrentPage = 1;
        if (listEl) listEl.innerHTML = '';
        updateExplorerToolbar();

        let paramsUrl = DIRECTOR_API + '?action=get_project_params&projectId=' + encodeURIComponent(projectId);
        if (categoryId) paramsUrl += '&category=' + encodeURIComponent(categoryId);

        fetch(paramsUrl)
            .then(r => r.json())
            .then(paramData => {
                if (!paramData.ok) throw new Error(paramData.message || 'Failed to load params');
                currentProjectParams = Array.isArray(paramData.parameters) ? paramData.parameters : [];
                return fetch(DIRECTOR_API + '?action=get_project_results&projectId=' + encodeURIComponent(projectId) + '&fileId=' + encodeURIComponent(fileId));
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok && Array.isArray(data.results) && data.results.length > 0) {
                    currentProjectResults = data.results;
                    currentExplorerFilteredResults = data.results.slice();
                    explorerCurrentPage = 1;

                    renderExplorerSummary();
                    if (summaryContainer) summaryContainer.classList.remove('hidden');
                    if (empty) empty.classList.add('hidden');
                } else {
                    currentProjectResults = [];
                    currentExplorerFilteredResults = [];
                    explorerCurrentPage = 1;
                    updateExplorerToolbar();
                    if (summaryContainer) summaryContainer.classList.add('hidden');
                    if (empty) empty.classList.remove('hidden');
                }
            })
            .catch(err => {
                console.error('Explorer data load failed', err);
                const errEl = document.getElementById('explorer-load-error');
                const errTxt = document.getElementById('explorer-load-error-text');
                if (errEl && errTxt) {
                    errTxt.textContent = err.message || 'Could not load explorer data.';
                    errEl.classList.remove('hidden');
                }
                currentProjectResults = [];
                currentExplorerFilteredResults = [];
                explorerCurrentPage = 1;
                updateExplorerToolbar();
                if (container) container.classList.add('hidden');
                if (empty) empty.classList.add('hidden');
            });
    }

    function formatIntegerishDisplay(val) {
        if (val === null || val === undefined || val === '') return val;
        if (typeof val === 'number' && Number.isFinite(val) && Math.round(val) === val) return String(Math.round(val));
        return val;
    }

    function explorerRowSystemKey(r) {
        const ref = r.system_athlete_ref;
        if (ref !== null && ref !== undefined && String(ref).trim() !== '') return String(ref).trim();
        if (r.ResultID != null && r.ResultID !== undefined) return 'legacy_row_' + r.ResultID;
        return '';
    }

    function normalizedMetricLookupMap(metrics) {
        const cleanMetricsMap = {};
        Object.keys(metrics || {}).forEach(key => {
            cleanMetricsMap[String(key).trim().toLowerCase().replace(/[^a-z0-9]/g, '')] = key;
        });
        return cleanMetricsMap;
    }

    function updateExplorerToolbar(totalRows, visibleRows) {
        const toolbar = document.getElementById('explorer-toolbar');
        const summary = document.getElementById('explorer-summary');
        const indicator = document.getElementById('explorer-page-indicator');
        const prevBtn = document.getElementById('explorer-prev-btn');
        const nextBtn = document.getElementById('explorer-next-btn');
        const tr = totalRows !== undefined ? totalRows : (Array.isArray(currentExplorerFilteredResults) ? currentExplorerFilteredResults.length : 0);
        const vr = visibleRows !== undefined ? visibleRows : 0;
        const totalPages = Math.max(1, Math.ceil((tr || 0) / EXPLORER_PAGE_SIZE));

        if (toolbar) toolbar.classList.toggle('hidden', tr <= 0);
        if (summary) {
            if (tr > 0) {
                const startRow = ((explorerCurrentPage - 1) * EXPLORER_PAGE_SIZE) + 1;
                const endRow = Math.min(tr, ((explorerCurrentPage - 1) * EXPLORER_PAGE_SIZE) + vr);
                summary.textContent = 'Showing ' + startRow + '-' + endRow + ' of ' + tr + ' rows';
            } else {
                summary.textContent = '';
            }
        }
        if (indicator) indicator.textContent = 'Page ' + (tr > 0 ? explorerCurrentPage : 1) + ' of ' + (tr > 0 ? totalPages : 1);
        if (prevBtn) prevBtn.disabled = tr <= 0 || explorerCurrentPage <= 1;
        if (nextBtn) nextBtn.disabled = tr <= 0 || explorerCurrentPage >= totalPages;
    }

    function changeExplorerPage(direction) {
        const totalRows = Array.isArray(currentExplorerFilteredResults) ? currentExplorerFilteredResults.length : 0;
        if (!totalRows) return;
        const totalPages = Math.max(1, Math.ceil(totalRows / EXPLORER_PAGE_SIZE));
        const nextPage = Math.min(totalPages, Math.max(1, explorerCurrentPage + Number(direction || 0)));
        if (nextPage === explorerCurrentPage) return;
        explorerCurrentPage = nextPage;
        renderExplorerSummary();
    }

    function explorerDisplayName(res) {
        const cleanMetricsMap = normalizedMetricLookupMap(res.Metrics || {});
        const rawName = cleanMetricsMap.athletename ? res.Metrics[cleanMetricsMap.athletename] : '';
        if (rawName !== undefined && rawName !== null && String(rawName).trim() !== '') return String(rawName).trim();
        if (res.AthleteName && String(res.AthleteName).trim() !== '') return String(res.AthleteName).trim();
        return 'Unnamed athlete';
    }

    function explorerDisplayAthleteId(res) {
        const cleanMetricsMap = normalizedMetricLookupMap(res.Metrics || {});
        const raw = cleanMetricsMap.athleteid ? res.Metrics[cleanMetricsMap.athleteid] : '';
        if (raw !== undefined && raw !== null && String(raw).trim() !== '') return formatIntegerishDisplay(raw);
        if (res.AthleteID != null && res.AthleteID !== '') return formatIntegerishDisplay(res.AthleteID);
        return '—';
    }

    function explorerDisplaySystemId(res) {
        if (res.system_athlete_ref && String(res.system_athlete_ref).trim() !== '') return String(res.system_athlete_ref).trim();
        if (res.Metrics && res.Metrics.system_id != null && String(res.Metrics.system_id).trim() !== '') return String(res.Metrics.system_id);
        const k = explorerRowSystemKey(res);
        return k || '—';
    }


    function renderExplorerSummary() {
        // renamed to renderExplorerTable internally but kept call site for compatibility
        const head = document.getElementById('explorer-table-header');
        const body = document.getElementById('explorer-table-body');
        if (!head || !body || !currentExplorerFilteredResults) return;

        const results = currentExplorerFilteredResults;
        const totalRows = results.length;
        const totalPages = Math.max(1, Math.ceil(totalRows / EXPLORER_PAGE_SIZE));
        if (explorerCurrentPage > totalPages) explorerCurrentPage = totalPages;
        const startIndex = (explorerCurrentPage - 1) * EXPLORER_PAGE_SIZE;
        const pageResults = results.slice(startIndex, startIndex + EXPLORER_PAGE_SIZE);

        // Identify all unique metric keys in this page
        const metricKeys = new Set();
        pageResults.forEach(r => {
            Object.keys(r.Metrics || {}).forEach(k => metricKeys.add(k));
        });
        const sortedKeys = Array.from(metricKeys).sort((a,b) => a.localeCompare(b));

        // Build Header
        head.innerHTML = `
            <th class="p-4 bg-slate-50 border-r border-slate-200 text-slate-900">Athlete ID</th>
            <th class="p-4 bg-slate-50 border-r border-slate-200 text-slate-900">Name</th>
            <th class="p-4 bg-slate-50 border-r border-slate-200 text-slate-900">System ID</th>
            ${sortedKeys.map(k => `<th class="p-4 bg-slate-50 border-r border-slate-100 whitespace-nowrap">${escapeHtml(k)}</th>`).join('')}
        `;

        // Build Body
        body.innerHTML = pageResults.map(res => {
            const m = res.Metrics || {};
            return `
                <tr class="hover:bg-blue-50/50 transition-colors border-b border-slate-100">
                    <td class="p-4 border-r border-slate-100 font-bold text-slate-900">${escapeHtml(String(explorerDisplayAthleteId(res)))}</td>
                    <td class="p-4 border-r border-slate-100 font-black text-slate-700 text-[11px] uppercase">${escapeHtml(explorerDisplayName(res))}</td>
                    <td class="p-4 border-r border-slate-100 font-mono text-[9px] text-slate-400 max-w-[120px] truncate">${escapeHtml(String(explorerDisplaySystemId(res)))}</td>
                    ${sortedKeys.map(k => `<td class="p-4 border-r border-slate-50 text-[11px] font-semibold text-slate-600">${m[k] !== undefined && m[k] !== null ? formatDetailVal(m[k]) : '—'}</td>`).join('')}
                </tr>
            `;
        }).join('');

        updateExplorerToolbar(totalRows, pageResults.length);
    }

    function formatNum(n) {
        if (n === null || n === undefined) return '—';
        if (n % 1 === 0) return String(n);
        return parseFloat(n.toFixed(2)).toString();
    }

    function formatDetailVal(v) {
        if (v === null || v === undefined) return '—';
        if (typeof v === 'object') return escapeHtml(JSON.stringify(v));
        return escapeHtml(String(v));
    }

    function openExplorerDetail(res) {
        const modal = document.getElementById('explorerDetailModal');
        if (!modal) return;
        const name = explorerDisplayName(res);
        document.getElementById('explorerDetailTitle').textContent = name || 'Test result';
        document.getElementById('explorerDetailSubtitle').textContent = 'Result #' + String(res.ResultID ?? '') + (res.FileName ? ' · ' + String(res.FileName) : '');
        document.getElementById('explorerDetailSummary').innerHTML = ''
            + '<p><span class="text-slate-500">Recorded</span> · ' + escapeHtml(formatDate(res.DateRecorded)) + '</p>'
            + '<p class="mt-1"><span class="text-slate-500">System ID</span> · <span class="font-mono text-xs text-slate-800">' + escapeHtml(String(explorerDisplaySystemId(res))) + '</span></p>';
        let metrics = res.Metrics;
        if (typeof metrics === 'string') {
            try {
                metrics = JSON.parse(metrics);
            } catch (err) {
                metrics = null;
            }
        }
        if (!metrics || typeof metrics !== 'object' || Array.isArray(metrics)) metrics = {};
        const keys = Object.keys(metrics).sort((a, b) => a.localeCompare(b));
        const body = document.getElementById('explorerDetailBody');
        if (!keys.length) {
            body.innerHTML = '<p class="text-sm text-slate-500">No metrics on this row.</p>';
        } else {
            body.innerHTML = '<dl>' + keys.map(k => '<div class="de-kv"><dt>' + escapeHtml(k) + '</dt><dd>' + formatDetailVal(metrics[k]) + '</dd></div>').join('') + '</dl>';
        }
        modal.classList.remove('hidden');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeExplorerDetail() {
        const modal = document.getElementById('explorerDetailModal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.setAttribute('aria-hidden', 'true');
    }

    function filterExplorerTable() {
        const query = String((document.getElementById('explorer-search') || {}).value || '').toLowerCase().trim();
        if (!Array.isArray(currentProjectResults)) return;
        const filtered = currentProjectResults.filter(r => {
            const metricsMap = normalizedMetricLookupMap(r.Metrics || {});
            const nameStr = String(r.AthleteName || '').toLowerCase();
            const metricAthId = metricsMap.athleteid && r.Metrics && r.Metrics[metricsMap.athleteid] !== undefined && r.Metrics[metricsMap.athleteid] !== null
                ? String(r.Metrics[metricsMap.athleteid]).toLowerCase()
                : '';
            const metricAthleteName = metricsMap.athletename && r.Metrics && r.Metrics[metricsMap.athletename] !== undefined && r.Metrics[metricsMap.athletename] !== null
                ? String(r.Metrics[metricsMap.athletename]).toLowerCase()
                : '';
            const athId = metricAthId || String(r.AthleteID || '').toLowerCase();
            const sys = String(r.system_athlete_ref || '').toLowerCase();
            return !query || nameStr.includes(query) || metricAthleteName.includes(query) || athId.includes(query) || sys.includes(query);
        });
        currentExplorerFilteredResults = filtered;
        explorerCurrentPage = 1;

        const summaryContainer = document.getElementById('explorer-summary-container');
        const empty = document.getElementById('explorer-empty');

        if (filtered.length > 0) {
            if (empty) empty.classList.add('hidden');
            renderExplorerSummary();
            if (summaryContainer) summaryContainer.classList.remove('hidden');
        } else {
            if (summaryContainer) summaryContainer.classList.add('hidden');
            if (empty) empty.classList.remove('hidden');
            updateExplorerToolbar(0, 0);
        }
    }

    document.getElementById('explorer-project-select').addEventListener('change', () => {
        loadExplorerFiles();
        loadExplorerKPIs();
    });
    document.getElementById('explorer-category-select').addEventListener('change', () => {
        loadExplorerFiles();
        loadProjectData();
        loadExplorerKPIs();
    });
    document.getElementById('explorer-file-select').addEventListener('change', () => {
        loadProjectData();
        loadExplorerKPIs();
    });
    document.getElementById('explorer-search').addEventListener('input', filterExplorerTable);
    document.getElementById('explorer-btn-reset').addEventListener('click', clearExplorer);
    document.getElementById('explorer-prev-btn').addEventListener('click', () => changeExplorerPage(-1));
    document.getElementById('explorer-next-btn').addEventListener('click', () => changeExplorerPage(1));

    document.getElementById('explorerDetailBackdrop').addEventListener('click', closeExplorerDetail);
    document.getElementById('explorerDetailClose').addEventListener('click', closeExplorerDetail);
    document.getElementById('explorer-list-container').addEventListener('click', function (e) {
        const btn = e.target.closest('.js-explorer-open');
        if (!btn) return;
        const idx = parseInt(btn.getAttribute('data-explorer-idx'), 10);
        if (Number.isNaN(idx) || !currentExplorerFilteredResults[idx]) return;
        openExplorerDetail(currentExplorerFilteredResults[idx]);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeExplorerDetail();
    });

    function isCentreHeadCreatedProject(p) {
        const normalizedCreatorRole = String(p.creator_role || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '');
        const normalizedCreatorName = String(p.creator_name || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '');
        const roleLooksLikeCentreHead = normalizedCreatorRole.includes('centrehead')
            || normalizedCreatorRole.includes('centerhead');
        const nameLooksLikeCentreHead = normalizedCreatorName.includes('centrehead')
            || normalizedCreatorName.includes('centerhead');
        return Number(p.is_centre_head_created || 0) === 1
            || roleLooksLikeCentreHead
            || nameLooksLikeCentreHead;
    }

    function hasIngestedData(p) {
        return Number(p.file_count || 0) > 0 || Number(p.legacy_result_count || 0) > 0;
    }

    function matchesFilter(p) {
        if (state.filter === 'created' && !isCentreHeadCreatedProject(p)) return false;
        if (state.filter === 'ingested' && !hasIngestedData(p)) return false;
        return true;
    }

    function matchesSearch(p) {
        const q = state.search.trim().toLowerCase();
        if (!q) return true;
        const blob = [
            p.ProjectName, p.Category, p.coordination_status, p.hod_name, p.lead_name,
            p.creator_name, p.creator_role, String(p.ProjectID)
        ].join(' ').toLowerCase();
        return blob.includes(q);
    }

    function formatDate(s) {
        if (!s) return '—';
        const d = new Date(s);
        if (Number.isNaN(d.getTime())) return String(s);
        return d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
    }

    function badgeClass(phase) {
        const x = String(phase || '').toLowerCase();
        if (x === 'live') return 'bg-green-100 text-green-700';
        if (x === 'verified') return 'bg-emerald-100 text-emerald-700';
        if (x.includes('pending') || x.includes('awaiting')) return 'bg-amber-100 text-amber-800';
        if (x === 'draft') return 'bg-slate-100 text-slate-600';
        return 'bg-blue-50 text-blue-700';
    }

    function updateKpis() {
        const list = state.projects;
        const total = list.length;
        let created = 0, ingested = 0, regSum = 0;
        list.forEach(p => {
            if (isCentreHeadCreatedProject(p)) created++;
            if (hasIngestedData(p)) ingested++;
            regSum += Number(p.testee_count || 0);
        });
        document.getElementById('kpiTotal').textContent = String(total);
        document.getElementById('kpiCreated').textContent = String(created);
        document.getElementById('kpiIngested').textContent = String(ingested);
        document.getElementById('kpiRegSum').textContent = String(regSum);
    }

    function renderTable() {
        const tbody = document.getElementById('projectsTbody');
        const filtered = state.projects.filter(p => matchesFilter(p) && matchesSearch(p));
        document.getElementById('rowCount').textContent = String(filtered.length);

        if (!state.projects.length) {
            tbody.innerHTML = '<tr><td colspan="13" class="p-8 text-center text-slate-400 font-semibold">No projects found.</td></tr>';
            return;
        }
        if (!filtered.length) {
            tbody.innerHTML = '<tr><td colspan="13" class="p-8 text-center text-slate-400 font-semibold">No projects match this filter or search.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(p => {
            const phase = String(p.coordination_status || 'Draft');
            const ch = isCentreHeadCreatedProject(p) ? '<span class="text-[9px] font-black text-violet-600 uppercase">CH</span> ' : '';
            const ing = hasIngestedData(p) ? '<span class="text-[9px] font-black text-teal-600 uppercase ml-1">Data</span>' : '';
            const pid = Number(p.ProjectID);
            return `<tr class="hover:bg-slate-50/80 transition-colors">
                <td class="p-4 font-mono text-xs text-slate-500">${p.ProjectID}</td>
                <td class="p-4 font-bold text-[#0a192f]">${ch}${escapeHtml(p.ProjectName || '')}${ing}</td>
                <td class="p-4 text-slate-600">${escapeHtml(p.Category || '')}</td>
                <td class="p-4"><span class="inline-block px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-tight ${badgeClass(phase)}">${escapeHtml(phase)}</span></td>
                <td class="p-4 text-slate-600">${escapeHtml(p.hod_name || '')}</td>
                <td class="p-4 text-slate-600">${escapeHtml(p.lead_name || '')}</td>
                <td class="p-4 text-right font-mono">${Number(p.testee_count || 0)}</td>
                <td class="p-4 text-right font-mono">${Number(p.file_count || 0)}</td>
                <td class="p-4 text-right font-mono">${Number(p.legacy_result_count || 0)}</td>
                <td class="p-4 text-right font-mono">${Number(p.mapped_field_count || 0)}</td>
                <td class="p-4 text-slate-600"><span class="block">${escapeHtml(p.creator_name || '')}</span><span class="text-[10px] text-slate-400">${escapeHtml(p.creator_role || '')}</span></td>
                <td class="p-4 text-slate-500 text-xs whitespace-nowrap">${escapeHtml(formatDate(p.created_at))}</td>
                <td class="p-4 text-right">
                    <button type="button" class="px-3 py-1.5 rounded-xl bg-blue-50 text-blue-700 border border-blue-100 text-[10px] font-black uppercase tracking-widest hover:bg-blue-100 transition-colors js-reg-btn" data-pid="${pid}">Registrations</button>
                </td>
            </tr>`;
        }).join('');

        tbody.querySelectorAll('button.js-reg-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = parseInt(btn.getAttribute('data-pid'), 10);
                const proj = state.projects.find(x => Number(x.ProjectID) === id);
                openProjectRegistrations(id, proj ? proj.ProjectName : '');
            });
        });
    }

    function escapeHtml(t) {
        const d = document.createElement('div');
        d.textContent = t;
        return d.innerHTML;
    }

    function setFilter(f) {
        state.filter = f;
        document.querySelectorAll('.filter-tab').forEach(btn => {
            const on = btn.getAttribute('data-filter') === f;
            btn.classList.toggle('bg-white', on);
            btn.classList.toggle('text-blue-600', on);
            btn.classList.toggle('shadow-sm', on);
            btn.classList.toggle('text-slate-500', !on);
            btn.classList.toggle('hover:text-slate-700', !on);
        });
        renderTable();
    }

    document.querySelectorAll('.filter-tab').forEach(btn => {
        btn.addEventListener('click', () => setFilter(btn.getAttribute('data-filter') || 'all'));
    });

    document.getElementById('projectSearch').addEventListener('input', e => {
        state.search = e.target.value || '';
        renderTable();
    });

    async function load() {
        const errEl = document.getElementById('loadError');
        errEl.classList.add('hidden');
        try {
            const d = await fetchDirectorJson('api_director_projects.php?action=get_manage_projects_registry');
            if (!d.ok) throw new Error(d.message || 'Failed to load');
            state.projects = Array.isArray(d.projects) ? d.projects : [];
            updateKpis();
            renderTable();
            if (state.module === 'explorer') {
                loadDirectorExplorer();
            }
        } catch (e) {
            errEl.textContent = e.message || 'Could not load projects.';
            errEl.classList.remove('hidden');
            document.getElementById('projectsTbody').innerHTML = '<tr><td colspan="13" class="p-8 text-center text-red-600 font-semibold">Failed to load.</td></tr>';
        }
    }

    load();
    updateModuleTabStyles();
})();
    </script>
</body>
</html>
