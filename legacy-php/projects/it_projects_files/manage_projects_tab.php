                <div id="content-manage" class="tab-content">
                    <div class="glass-card p-6 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h2 class="text-xl font-bold flex items-center gap-2">IT Project Registry</h2>
                                <p class="text-sm text-slate-500 mt-1">Create, inspect, and hand off projects while keeping access and workflow under IT control.</p>
                            </div>
                            <div class="flex gap-2">
                                <button onclick="openCreateProjectModal()"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white shadow-md hover:bg-blue-700 transition-all">+
                                    Create New Project</button>
                                <button onclick="switchTab('importer')"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200 transition-all">Open
                                    Importer</button>
                            </div>
                        </div>
                        <div class="mb-5 rounded-2xl border border-blue-100 bg-blue-50/70 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-widest text-blue-600">IT Override Layer</p>
                            <p class="mt-1 text-xs text-slate-600">This view is best for seeding projects, validating workflow ownership, and granting downstream module access through permissions.</p>
                        </div>
                        <div class="overflow-x-auto rounded-xl border border-slate-100">
                            <table class="w-full text-left">
                                <thead
                                    class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                    <tr>
                                        <th class="px-6 py-4">Project</th>
                                        <th class="px-6 py-4">Category</th>
                                        <th class="px-6 py-4">Lead</th>
                                        <th class="px-6 py-4">Workflow Status</th>
                                        <th class="px-6 py-4">Coordination Status</th>
                                        <th class="px-6 py-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="registry-table-body" class="divide-y divide-slate-50 text-sm">
                                    <!-- Loaded via JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
