                <!-- Tab: Data Entry -->
                <div id="content-entry" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <h2 class="text-xl font-bold mb-4">Dynamic Data Entry</h2>
                        <p class="text-slate-500 text-sm mb-6">Select a project to generate its specific entry form.</p>

                        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Project</label>
                                <select id="entry-project-select" onchange="loadProjectForm(); loadEntryFiles();"
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Choose a Project --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select File / Session</label>
                                <select id="entry-file-select"
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Manual Entry (No File) --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Select Athlete</label>
                                <select id="entry-athlete-select"
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- Choose Athlete --</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-slate-700 mb-1">Filter parameters</label>
                                <select id="entry-category-select" onchange="renderEntryForm()"
                                    class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                                    <option value="">-- All Categories --</option>
                                    <option value="physical">Physical</option>
                                    <option value="cognitive">Cognitive</option>
                                    <option value="nutritional">Nutritional</option>
                                </select>
                            </div>
                        </div>

                        <div id="dynamic-form-container" class="hidden border-t border-slate-100 pt-8">
                            <h3 class="font-bold text-lg mb-6 flex items-center gap-2">
                                <span class="p-2 bg-blue-100 text-blue-600 rounded-lg">Form</span>
                                Test Metrics for <span id="current-project-label" class="text-blue-600">...</span>
                            </h3>
                            <form id="manual-entry-form" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6"></form>
                            <div class="mt-8 flex justify-end">
                                <button type="button" onclick="saveManualResult()"
                                    class="px-8 py-3 bg-green-600 hover:bg-green-700 text-white font-bold rounded-xl shadow-lg transition-all">Save
                                    Test Results</button>
                            </div>
                        </div>

                        <div id="tester-entry-container" class="mt-10 border-t border-slate-100 pt-8">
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
                                    <button type="button" onclick="saveTesterDataEntry()" class="px-5 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-bold">Save Complete Form</button>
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
