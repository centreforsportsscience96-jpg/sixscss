                <div id="content-it-view" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">Administrative IT View</h2>
                                <p class="text-sm text-slate-500 mt-1">Central control for dataset export, workflow overrides, and cross-project support operations.</p>
                            </div>
                            <div class="flex gap-2">
                                <button onclick="loadMasterITDataset()"
                                    class="px-4 py-2 bg-slate-100 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-200 transition-all">Refresh Dataset</button>
                                <button onclick="exportMasterCSV()"
                                    class="px-4 py-2 bg-green-600 rounded-xl text-xs font-bold text-white shadow-md hover:bg-green-700 transition-all">Export CSV</button>
                            </div>
                        </div>

                        <div class="mb-6 rounded-2xl border border-blue-100 bg-blue-50/70 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-widest text-blue-600">Dedicated IT Module</p>
                            <p class="mt-1 text-xs text-slate-600">This tab is intentionally IT-only. Other roles can receive additional modules through permissions, but administrative force actions stay here.</p>
                        </div>

                        <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
                            <div class="xl:col-span-2 overflow-x-auto rounded-2xl border border-slate-100">
                                <table class="w-full text-left">
                                    <thead
                                        class="bg-slate-50 text-[9px] font-black uppercase text-slate-400 tracking-widest">
                                        <tr>
                                            <th class="px-6 py-3">Project</th>
                                            <th class="px-6 py-3">Athlete ID</th>
                                            <th class="px-6 py-3">Name</th>
                                            <th class="px-6 py-3">JSON Snapshot</th>
                                            <th class="px-6 py-3 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="it-master-body" class="divide-y divide-slate-50 text-xs">
                                        <tr>
                                            <td colspan="5"
                                                class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading
                                                master database...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="space-y-6">
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-200">
                                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">
                                        Workflow Override</h3>
                                    <div class="space-y-3">
                                        <button onclick="actionITForceLive()"
                                            class="w-full py-3 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-xl hover:bg-blue-700 transition-all shadow-md">Force
                                            Project Live</button>
                                        <button onclick="actionITWipeData()"
                                            class="w-full py-3 bg-red-50 text-red-600 border border-red-100 text-[10px] font-black uppercase tracking-widest rounded-xl hover:bg-red-100 transition-all">Wipe
                                            Results Data</button>
                                    </div>
                                </div>
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-200">
                                    <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Meta
                                        Management</h3>
                                    <p class="text-[10px] text-slate-500 mb-4">Open setup when IT needs to verify parameter mappings or support a stuck project handoff.</p>
                                    <button onclick="switchTab('setup')"
                                        class="w-full py-3 bg-white border border-slate-200 text-slate-600 text-[10px] font-black uppercase tracking-widest rounded-xl hover:bg-slate-50 transition-all">Open
                                        Parameter Setup</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
