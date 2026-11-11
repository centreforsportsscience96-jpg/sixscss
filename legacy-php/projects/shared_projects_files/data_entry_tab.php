                <!-- Tab: Data Entry -->
                <div id="content-entry" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div id="tester-entry-container">
                            <h3 class="font-bold text-lg mb-4 flex items-center gap-2"><span class="p-2 bg-emerald-100 text-emerald-700 rounded-lg">Entry</span> Tester Data Entry (Project Testees)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-5">
                                <div>
                                    <label class="block text-sm font-semibold text-slate-700 mb-1">Project</label>
                                    <select id="tester-project-select" onchange="onTesterProjectChange()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 outline-none">
                                        <option value="">-- Choose Project --</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-slate-700 mb-1">Testee</label>
                                    <select id="tester-testee-select" onchange="onTesterTesteeChange()" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 outline-none">
                                        <option value="">-- Choose Testee --</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-slate-700 mb-1">Search by Testee ID</label>
                                    <div class="flex gap-2">
                                        <input type="text" id="tester-testee-id-search" placeholder="e.g. PROJ-2026-002" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-emerald-500 outline-none">
                                        <button type="button" onclick="searchTesterByUniqueId()" class="px-4 py-3 bg-slate-700 hover:bg-slate-800 text-white rounded-xl text-xs font-bold">Search</button>
                                    </div>
                                </div>
                                <div class="flex items-end gap-2">
                                    <button type="button" onclick="saveTesterDataEntry()" class="px-5 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-bold">Save This Entry</button>
                                    <button type="button" onclick="finalizeTesterEntries()" class="px-5 py-3 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-sm font-bold">Save All And View</button>
                                    <button type="button" id="tester-export-btn" onclick="exportTesterDataEntry()" class="px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-bold disabled:opacity-50" disabled>Export</button>
                                </div>
                            </div>
                            <div id="tester-demographics-panel" class="mb-6 p-4 rounded-xl border border-emerald-200 bg-emerald-50/40 hidden">
                                <h4 class="text-sm font-bold text-emerald-800 mb-2">Testee Demographics</h4>
                                <div id="tester-demographics-body" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3"></div>
                            </div>
                            <form id="tester-entry-form" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-6"></form>
                            <div class="overflow-x-auto border border-slate-100 rounded-xl">
                                <table class="w-full text-left border-collapse text-sm">
                                    <thead id="tester-results-thead" class="bg-slate-50 text-slate-600 uppercase tracking-wider text-[10px] font-black"></thead>
                                    <tbody id="tester-results-tbody" class="divide-y divide-slate-100">
                                        <tr><td class="p-4 text-slate-400">Select project to view tester results.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
