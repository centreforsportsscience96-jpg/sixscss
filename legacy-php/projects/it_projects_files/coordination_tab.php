                <div id="content-coordination" class="tab-content">
                    <div class="glass-card p-8 shadow-sm border border-slate-200">
                        <div class="flex items-center justify-between mb-8">
                            <div>
                                <h2 class="text-xl font-bold">IT Coordination Console</h2>
                                <p class="text-sm text-slate-500 mt-1">Monitor workflow progression, unblock stalled projects, and step in when administrative intervention is required.</p>
                            </div>
                            <div id="coord-status-badge"
                                class="px-4 py-2 rounded-full text-[10px] font-black uppercase tracking-widest bg-slate-100 text-slate-500">
                                No project selected</div>
                        </div>

                        <div class="mb-5 rounded-2xl border border-blue-100 bg-blue-50/70 px-4 py-3">
                            <p class="text-[10px] font-black uppercase tracking-widest text-blue-600">IT Oversight</p>
                            <p class="mt-1 text-xs text-slate-600">Use this view to validate department assignment, approval path, and live handoff without depending on centre-head-only navigation.</p>
                        </div>

                        <div id="coord-listing" class="">
                            <div class="overflow-x-auto rounded-2xl border border-slate-100">
                                <table class="w-full text-left">
                                    <thead
                                        class="bg-slate-50 text-[10px] font-black uppercase text-slate-400 tracking-widest">
                                        <tr>
                                            <th class="px-6 py-4">Project</th>
                                            <th class="px-6 py-4">Workflow Phase</th>
                                            <th class="px-6 py-4">Stakeholders</th>
                                            <th class="px-6 py-4">Operational Status</th>
                                            <th class="px-6 py-4 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="coord-listing-body" class="divide-y divide-slate-50 text-sm">
                                        <tr>
                                            <td colspan="5" class="p-12 text-center text-slate-400 font-bold italic">
                                                Loading coordination registry...</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div id="coord-active" class="hidden space-y-12">
                            <div class="flex items-center gap-4 mb-4">
                                <button onclick="exitCoordinationConsole()"
                                    class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase hover:bg-slate-200 transition-all flex items-center gap-2">Back
                                    to Projects</button>
                                <div class="h-4 w-px bg-slate-200"></div>
                                <h3 id="active-coord-title"
                                    class="text-sm font-black text-slate-800 uppercase tracking-tight">Project Name
                                    Placeholder</h3>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                                <div id="card-init-hod"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow">
                                    <span class="text-2xl block mb-4">Review</span>
                                    <h3 class="font-bold text-slate-800">Stakeholder Review</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-4 leading-relaxed">Initiate or re-run the request for the HOD to define and tag testing parameters for this project.</p>
                                    <div id="hod-assigned-box"
                                        class="mb-4 p-3 bg-blue-50 rounded-xl border border-blue-100 hidden">
                                        <p class="text-[9px] font-black uppercase text-blue-400 tracking-widest">
                                            Assigned HOD</p>
                                        <p id="hod-assigned-name" class="text-xs font-bold text-blue-800">No HOD
                                            assigned</p>
                                    </div>
                                    <div id="hod-selector-group">
                                        <select id="request-dept-select" onchange="updateHODPreview(this.value)"
                                            class="w-full mb-3 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="">-- Target Department --</option>
                                        </select>
                                        <div id="hod-preview" class="mb-3 text-[10px] text-slate-500 italic hidden">
                                        </div>
                                        <button onclick="actionInitiateHODReview()"
                                            class="w-full py-2.5 bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-slate-800 transition-all">Initiate
                                            HOD Review</button>
                                    </div>
                                </div>
                                <div id="card-approve"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">Approve</span>
                                    <h3 class="font-bold text-slate-800">Verification & Approval</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-6 leading-relaxed">Review HOD parameters and push the project forward when administrative action is needed.</p>
                                    <div class="space-y-2">
                                        <button onclick="selectProject(state.activeProjectId, 'setup')"
                                            class="w-full py-2.5 bg-slate-100 text-slate-600 text-[10px] font-black uppercase tracking-widest rounded-lg border border-slate-200 hover:bg-slate-200 transition-all">Review
                                            Parameters</button>
                                        <button onclick="actionApproveProject()"
                                            class="w-full py-2.5 bg-green-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-green-700 transition-all">Grant
                                            LIVE Approval</button>
                                        <button onclick="actionITForceLive()"
                                            class="w-full py-2 bg-blue-50 text-blue-600 text-[10px] font-black uppercase tracking-widest rounded-lg border border-blue-100 hover:bg-blue-100 transition-all">Force
                                            Go-Live</button>
                                    </div>
                                </div>
                                <div id="card-live-tools"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">Live</span>
                                    <h3 class="font-bold text-slate-800">Operational Tools</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-4 leading-relaxed">Once this project is live, IT can verify the public registration link and support downstream access.</p>
                                    <div id="live-tools-link-display" class="mb-4"></div>
                                    <button onclick="copyRegistrationLink()"
                                        class="w-full py-2.5 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-blue-700 transition-all">Copy
                                        Registration Link</button>
                                    <div id="link-copy-success"
                                        class="text-[9px] font-bold text-green-600 mt-2 hidden text-center">Link
                                        copied to clipboard</div>
                                </div>
                                <div id="card-assign-lead"
                                    class="p-6 bg-white border border-slate-200 rounded-2xl shadow-sm hover:shadow-md transition-shadow hidden">
                                    <span class="text-2xl block mb-4">Lead</span>
                                    <h3 class="font-bold text-slate-800">Lead Assignment</h3>
                                    <p class="text-xs text-slate-500 mt-2 mb-6 leading-relaxed">Assign or toggle a specialist as project lead when workflow ownership needs correction.</p>
                                    <select id="assign-spec-select"
                                        class="w-full mb-3 px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">-- Choose Specialist --</option>
                                    </select>
                                    <button onclick="actionAssignLead()"
                                        class="w-full py-2.5 bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest rounded-lg hover:bg-blue-700 transition-all">Assign
                                        Lead</button>
                                </div>
                            </div>

                            <div class="pt-12 border-t border-slate-100">
                                <div class="flex items-center justify-between mb-6">
                                    <h3 class="text-sm font-black text-slate-400 uppercase tracking-widest">Recent
                                        Public Registrations</h3>
                                    <span
                                        class="px-2 py-0.5 rounded bg-blue-100 text-blue-600 text-[9px] font-black uppercase">Live
                                        Bridge</span>
                                </div>
                                <div class="overflow-x-auto rounded-2xl border border-slate-100">
                                    <table class="w-full text-left">
                                        <thead
                                            class="bg-slate-50 text-[9px] font-black uppercase text-slate-400 tracking-widest">
                                            <tr>
                                                <th class="px-6 py-3">Athlete ID</th>
                                                <th class="px-6 py-3">Name</th>
                                                <th class="px-6 py-3">Status</th>
                                                <th class="px-6 py-3 text-right">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="registrations-table-body" class="divide-y divide-slate-50 text-xs">
                                            <tr>
                                                <td colspan="4"
                                                    class="px-6 py-8 text-center text-slate-400 font-bold italic">No
                                                    recent registrations found</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
