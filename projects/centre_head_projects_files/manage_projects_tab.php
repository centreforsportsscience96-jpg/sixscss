                <!-- Tab: Manage Projects (Centre Head) -->
                <div id="content-manage" class="tab-content">
                    <div class="glass-card p-6 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-6">
                            <h2 class="text-xl font-bold flex items-center gap-2">🛡️ Project Registry</h2>
                            <div class="flex gap-2">
                                <button onclick="openCreateProjectModal()"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white shadow-md hover:bg-blue-700 transition-all">+
                                    Create New Project</button>
                                <button onclick="switchTab('importer')"
                                    class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-600 border border-slate-200 hover:bg-slate-200 transition-all">CSV
                                    Loader</button>
                            </div>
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
