                <!-- Tab: Project Library -->
                <div id="content-project-library" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">Project Library</h2>
                                <p class="text-sm text-slate-500 mt-1">Uploaded data projects on one side, centre-head-created testing projects on the other.</p>
                            </div>
                            <span class="px-4 py-2 rounded-full text-[10px] font-black uppercase tracking-widest bg-blue-100 text-blue-700">Ingestion Linked</span>
                        </div>

                        <div class="space-y-8">
                            <div class="grid grid-cols-1 xl:grid-cols-2 gap-8">
                                <div class="rounded-2xl border border-slate-200 overflow-hidden">
                                    <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                                        <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Uploaded Data Projects</p>
                                        <p class="text-xs text-slate-500 mt-1">Projects already carrying imported files or legacy result data.</p>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left">
                                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                                <tr>
                                                    <th class="px-6 py-4">Project</th>
                                                    <th class="px-6 py-4">Files</th>
                                                    <th class="px-6 py-4">Data Rows</th>
                                                </tr>
                                            </thead>
                                            <tbody id="project-library-uploaded-body" class="divide-y divide-slate-50 text-sm">
                                                <tr>
                                                    <td colspan="3" class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading uploaded projects...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div class="rounded-2xl border border-slate-200 overflow-hidden">
                                    <div class="px-6 py-4 bg-blue-50/70 border-b border-blue-100">
                                        <p class="text-[10px] font-black uppercase tracking-widest text-blue-500">Centre Head Testing Projects</p>
                                        <p class="text-xs text-slate-500 mt-1">Projects created by Centre Head for workflow and parameter setup.</p>
                                    </div>
                                    <div class="overflow-x-auto">
                                        <table class="w-full text-left">
                                            <thead class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                                <tr>
                                                    <th class="px-6 py-4">Project</th>
                                                    <th class="px-6 py-4">Assigned HOD</th>
                                                    <th class="px-6 py-4">Data Rows</th>
                                                    <th class="px-6 py-4 text-right">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody id="project-library-workflow-body" class="divide-y divide-slate-50 text-sm">
                                                <tr>
                                                    <td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">Loading centre-head projects...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-slate-200 bg-slate-50/80 p-6">
                                <div class="flex flex-col gap-2 text-slate-500">
                                    <p class="text-sm font-bold text-slate-700">Uploaded project names are listed here without a separate view action.</p>
                                    <p class="text-xs">Open the <b>Data Explorer</b> tab to inspect project files, ingested rows, and IT submissions properly.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
