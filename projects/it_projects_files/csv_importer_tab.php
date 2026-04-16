                <div id="content-importer" class="tab-content">
                    <div class="max-w-2xl mx-auto glass-card p-8 shadow-md border border-slate-200">
                        <div class="mb-8">
                            <h2 class="text-2xl font-black text-slate-800 leading-tight">IT CSV Importer</h2>
                            <p class="text-sm text-slate-500 mt-1">Ingest, append, and validate project files before they are exposed to the broader workflow.</p>
                        </div>
                        <div class="mb-6 rounded-2xl border border-amber-100 bg-amber-50/80 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-widest text-amber-600">Governance Note</p>
                            <p class="mt-1 text-xs text-slate-600">Use this screen when IT is acting as the intake gatekeeper. Centre Head rules still apply in the backend for metadata creation.</p>
                        </div>
                        <form id="importer-form" class="space-y-6">
                            <input type="hidden" name="action" value="upload_csv">
                            <div class="space-y-2">
                                <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Project
                                    Type</label>
                                <div class="grid grid-cols-2 gap-4">
                                    <button type="button" onclick="setImporterType('new')" id="btn-import-new"
                                        class="py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all">New
                                        Project</button>
                                    <button type="button" onclick="setImporterType('existing')" id="btn-import-exist"
                                        class="py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all">Append
                                        Existing</button>
                                </div>
                            </div>
                            <div id="import-new-fields" class="space-y-4">
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">Project Name</label>
                                    <input type="text" name="project_name"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                </div>
                            </div>
                            <div id="import-exist-fields" class="space-y-4 hidden">
                                <div>
                                    <label class="block text-sm font-bold text-slate-700 mb-1">Select Project</label>
                                    <select name="project_id" id="importer-project-select"
                                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all">
                                        <option value="">-- Choose Project --</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-slate-700 mb-1">Attach CSV</label>
                                <div class="relative">
                                    <input type="file" name="csv_file" accept=".csv" class="hidden" id="csv-input">
                                    <label for="csv-input"
                                        class="flex flex-col items-center justify-center p-8 border-2 border-dashed border-slate-200 bg-slate-50 rounded-2xl cursor-pointer hover:bg-slate-100 transition-all group">
                                        <span class="text-3xl mb-2 group-hover:scale-110 transition-transform">CSV</span>
                                        <span id="csv-filename" class="text-sm font-bold text-slate-600">Click to Browse
                                            or Drag file</span>
                                        <span
                                            class="text-[10px] text-slate-400 mt-1 uppercase font-black tracking-widest">CSV
                                            format only</span>
                                    </label>
                                </div>
                            </div>
                            <button type="submit"
                                class="w-full py-4 btn-premium text-white font-black rounded-xl uppercase tracking-widest text-sm">Start
                                Safe Ingestion</button>
                        </form>
                    </div>
                </div>
