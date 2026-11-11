                <div id="content-setup" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">HOD Parameter Setup</h2>
                                <p class="text-sm text-slate-500 mt-1">Build the department-approved testing schema and prepare the project for centre-head review.</p>
                            </div>
                        </div>
                        <div class="mb-5 rounded-2xl border border-emerald-100 bg-emerald-50/70 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-widest text-emerald-700">HOD Workspace</p>
                            <p class="mt-1 text-xs text-slate-600">This screen is optimized for department heads who define demographics, testing fields, and the review-ready project structure.</p>
                        </div>
                        <div id="setup-listing" class="">
                            <div class="overflow-x-auto rounded-2xl border border-slate-100">
                                <table class="w-full text-left">
                                    <thead
                                        class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                        <tr>
                                            <th class="px-6 py-4">Project</th>
                                            <th class="px-6 py-4">Workflow Phase</th>
                                            <th class="px-6 py-4">Stakeholders</th>
                                            <th class="px-6 py-4 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="setup-listing-body" class="divide-y divide-slate-50 text-sm">
                                        <tr>
                                            <td colspan="4" class="p-12 text-center text-slate-400 font-bold italic">
                                                Loading technical registry...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div id="hod-setup-active" class="hidden space-y-8">
                            <div class="flex items-center gap-4 mb-4">
                                <button onclick="exitSetupConsole()"
                                    class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase hover:bg-slate-200 transition-all flex items-center gap-2">Back
                                    to Projects</button>
                                <div class="h-4 w-px bg-slate-200"></div>
                                <h3 id="active-setup-title"
                                    class="text-sm font-black text-slate-800 uppercase tracking-tight">Project Name
                                    Placeholder</h3>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                                <div class="space-y-4">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Selected Project</p>
                                            <div class="px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-700" id="setup-project-name-display">Awaiting project</div>
                                        </div>
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Project Category</p>
                                            <div class="px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-700" id="setup-project-category-display">General</div>
                                        </div>
                                    </div>
                                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                        <div class="flex items-center justify-between gap-3">
                                            <div>
                                                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Selected Parameters</p>
                                                <p class="text-xs font-semibold text-slate-600 mt-1">Build the final review-ready schema for this department.</p>
                                            </div>
                                            <div id="setup-selected-pill" class="px-3 py-1 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-black uppercase tracking-widest">0 Selected</div>
                                        </div>
                                    </div>
                                    <div class="rounded-2xl border border-emerald-100 bg-emerald-50/50 p-4">
                                        <div class="flex items-center justify-between mb-3">
                                            <h3 class="text-sm font-black text-emerald-700 uppercase tracking-widest">Category A: Demographics</h3>
                                            <div class="flex items-center gap-2">
                                                <button type="button" onclick="addCustomFieldToBucket(0)" class="px-3 py-1 rounded-lg bg-white border border-emerald-200 text-emerald-700 text-[10px] font-black uppercase tracking-widest hover:bg-emerald-100 transition-all">+ Add Field</button>
                                                <span class="text-[9px] font-black uppercase tracking-widest text-emerald-500">Public</span>
                                            </div>
                                        </div>
                                        <div id="bucket-demo-fields" class="space-y-3"></div>
                                    </div>
                                    <div class="rounded-2xl border border-blue-100 bg-blue-50/50 p-4">
                                        <div class="flex items-center justify-between mb-3">
                                            <h3 class="text-sm font-black text-blue-700 uppercase tracking-widest">Category B: Laboratory / Testing</h3>
                                            <div class="flex items-center gap-2">
                                                <button type="button" onclick="addCustomFieldToBucket(1)" class="px-3 py-1 rounded-lg bg-white border border-blue-200 text-blue-700 text-[10px] font-black uppercase tracking-widest hover:bg-blue-100 transition-all">+ Add Field</button>
                                                <span class="text-[9px] font-black uppercase tracking-widest text-blue-500">Specialist</span>
                                            </div>
                                        </div>
                                        <div id="bucket-testing-fields" class="space-y-3"></div>
                                    </div>
                                    <div id="hod-active-fields" class="space-y-3 hidden">
                                        <div
                                            class="p-8 text-center border-2 border-dashed border-slate-200 rounded-2xl text-slate-400 text-xs font-bold italic">
                                            No parameters mapped yet. Search dictionary to add.
                                        </div>
                                    </div>
                                </div>
                                <div class="space-y-4">
                                    <div class="flex items-center justify-between">
                                        <h3 class="text-sm font-black text-slate-400 uppercase tracking-widest">Available Metrics</h3>
                                        <span class="text-[9px] font-black text-blue-500 animate-pulse">AUTO-DISCOVERED</span>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Filter by Category</p>
                                            <select id="setup-discovery-category-filter" onchange="setDiscoveryCategoryFilter(this.value)" class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                                <option value="all">All Categories</option>
                                                <option value="Physical">Physical</option>
                                                <option value="Cognitive">Cognitive</option>
                                                <option value="Nutrition">Nutrition</option>
                                            </select>
                                        </div>
                                        <div>
                                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Search Metrics</p>
                                            <input type="text" id="setup-discovery-search" oninput="setDiscoverySearch(this.value)" placeholder="Search discovered metrics..." class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <button type="button" onclick="toggleAllDisplayedDiscoveries()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-[10px] font-black uppercase tracking-widest hover:bg-slate-200 transition-all">Select All</button>
                                        <span id="legacy-discovery-pill" class="px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black uppercase tracking-widest">Awaiting Project</span>
                                    </div>
                                    <div id="legacy-discovery-list" class="space-y-3 max-h-[30rem] overflow-y-auto pr-1"></div>
                                    <div id="discovery-target-controls" class="hidden grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3">
                                        <select id="discovery-target-bucket" onchange="selectedDiscoveryTargetBucket = Number(this.value)" class="w-full px-4 py-3 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                            <option value="0">Add selected to Demographics</option>
                                            <option value="1" selected>Add selected to Testing</option>
                                        </select>
                                        <button type="button" onclick="addSelectedDiscoveries()" class="px-4 py-3 rounded-xl bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all">Add Selected</button>
                                    </div>
                                    <div class="relative">
                                        <input type="text" id="dict-search-input" oninput="searchDict(this.value)"
                                            placeholder="Add parameter from dictionary..."
                                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-bold shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        <div id="dict-results"
                                            class="absolute left-0 right-0 mt-2 bg-white border border-slate-200 rounded-xl shadow-xl z-20 hidden overflow-hidden divide-y divide-slate-50">
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-1 md:grid-cols-[1fr_auto] gap-3">
                                        <select id="dict-target-bucket" class="w-full px-4 py-3 bg-white border border-slate-300 rounded-xl text-sm font-bold text-slate-700 shadow-sm outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                            <option value="0">Add to Demographics</option>
                                            <option value="1">Add to Testing</option>
                                        </select>
                                        <button type="button" onclick="addSelectedDictionaryParam()" class="px-4 py-3 rounded-xl bg-slate-800 text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-900 transition-all">Add Parameter</button>
                                    </div>
                                    <div class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">
                                            Workflow Rules</p>
                                        <ul class="text-[10px] text-slate-500 space-y-2">
                                            <li>• <b>Demographic (Public)</b>: Field shown on registration link.</li>
                                            <li>• <b>Laboratory (Testing)</b>: Specialist-only manual entry.</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end pt-8 border-t border-slate-100 gap-4">
                                <div id="hod-setup-status" class="text-xs font-bold text-slate-400 flex items-center"></div>
                                <button id="setup-submit-btn" onclick="actionSaveHODParams()"
                                    class="px-8 py-3 btn-premium text-white font-black rounded-xl uppercase tracking-widest text-xs">Submit
                                    Setup</button>
                            </div>
                        </div>
                    </div>
                </div>
