                <div id="content-explorer" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">IT Data Explorer</h2>
                                <p class="text-sm text-slate-500 mt-1">Inspect uploaded files, ingested rows, and registration submissions with the same controls IT uses for support and audit.</p>
                            </div>
                            <span class="px-4 py-2 rounded-full text-[10px] font-black uppercase tracking-widest bg-blue-100 text-blue-700">IT Override</span>
                        </div>

                        <div class="mb-8 grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Project</label>
                                <select id="explorer-project-select" onchange="loadExplorerFiles(); loadExplorerKPIs();" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Choose a Project --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Category</label>
                                <select id="explorer-category-select" onchange="loadExplorerFiles(); loadProjectData(); loadExplorerKPIs();" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- All Categories --</option>
                                    <option value="Physical">Physical</option>
                                    <option value="Cognitive">Cognitive</option>
                                    <option value="Nutritional">Nutrition</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select File</label>
                                <select id="explorer-file-select" onchange="loadProjectData(); loadExplorerKPIs();" disabled class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none disabled:opacity-50">
                                    <option value="">-- Choose Project First --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Search Athlete (Name or ID)</label>
                                <input type="text" id="explorer-search" oninput="filterExplorerTable()" placeholder="e.g. John Doe / 123" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            </div>
                        </div>

                        <div class="mb-6 rounded-2xl border border-blue-100 bg-blue-50/70 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-widest text-blue-600">Support Workflow</p>
                            <p class="mt-1 text-xs text-slate-600">This override keeps the submission and export tools visible so IT can debug intake issues without leaving the Projects module.</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
                            <div class="bg-blue-50/50 border border-blue-100 rounded-xl p-5">
                                <p class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-1">Total Athletes</p>
                                <p id="kpi-athletes" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="bg-purple-50/50 border border-purple-100 rounded-xl p-5">
                                <p class="text-xs font-bold text-purple-600 uppercase tracking-wider mb-1">Total Sessions</p>
                                <p id="kpi-files" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                            <div class="bg-emerald-50/50 border border-emerald-100 rounded-xl p-5">
                                <p class="text-xs font-bold text-emerald-600 uppercase tracking-wider mb-1">Total Data Points</p>
                                <p id="kpi-rows" class="text-3xl font-black text-slate-800">0</p>
                            </div>
                        </div>

                        <div class="mb-4 flex justify-end">
                            <button onclick="clearExplorer()" class="text-xs font-bold text-red-500 bg-red-50 px-3 py-1.5 rounded-lg hover:bg-red-100 transition-colors border border-red-200 shadow-sm">Close / Reset Viewer</button>
                        </div>

                        <div id="explorer-toolbar" class="mb-4 hidden flex items-center justify-between gap-3 flex-wrap">
                            <p id="explorer-summary" class="text-xs font-semibold text-slate-500"></p>
                            <div class="flex items-center gap-2">
                                <button type="button" id="explorer-prev-btn" onclick="changeExplorerPage(-1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-50" disabled>Previous</button>
                                <span id="explorer-page-indicator" class="text-xs font-bold text-slate-500">Page 1</span>
                                <button type="button" id="explorer-next-btn" onclick="changeExplorerPage(1)" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-50" disabled>Next</button>
                            </div>
                        </div>

                        <div id="explorer-table-container" class="overflow-x-auto border border-slate-100 rounded-xl hidden">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead id="explorer-thead" class="bg-slate-50 text-slate-600 uppercase tracking-wider text-[10px] font-black"></thead>
                                <tbody id="explorer-tbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                        <div id="explorer-empty" class="text-center py-20 text-slate-400 hidden">
                            <p>No results found for this project.</p>
                        </div>

                        <div class="mt-8 border-t border-slate-100 pt-8">
                            <h3 class="text-base font-bold text-[#0a192f] mb-3">Testee Submissions</h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 mb-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-600 mb-1">Project</label>
                                    <select id="it-testee-project-select" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg">
                                        <option value="">-- Select Project --</option>
                                    </select>
                                </div>
                                <div class="flex items-end gap-2">
                                    <button type="button" onclick="loadTesteeSubmissions()" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-800 text-white font-bold text-xs">View Submissions</button>
                                    <button type="button" onclick="exportTesteeSubmissions()" id="it-export-testees-btn" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs disabled:opacity-50" disabled>Export CSV</button>
                                </div>
                                <div class="flex items-end">
                                    <span id="it-testee-summary" class="text-xs text-slate-500"></span>
                                </div>
                            </div>
                            <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white">
                                <table class="w-full text-sm">
                                    <thead class="bg-slate-50 text-slate-500 uppercase text-[11px] tracking-wider">
                                        <tr>
                                            <th class="p-3 text-left">Unique ID</th>
                                            <th class="p-3 text-left">Name</th>
                                            <th class="p-3 text-left">Phone</th>
                                            <th class="p-3 text-left">Email</th>
                                            <th class="p-3 text-left">Submitted</th>
                                        </tr>
                                    </thead>
                                    <tbody id="it-testee-submissions-body">
                                        <tr><td colspan="5" class="p-4 text-slate-400">Select a project to view submissions.</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
