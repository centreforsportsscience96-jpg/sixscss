
        // State Management
        const state = {
            userId: <?php echo $user_id; ?>,
            role: '<?php echo $user_role; ?>',
            isCH: <?php echo $is_centre_head ? 'true' : 'false'; ?>,
            isSpecialist: <?php echo rbac_user_is_specialist_equivalent() ? 'true' : 'false'; ?>,
            isHOD: <?php echo $is_hod ? 'true' : 'false'; ?>,
            isIT: <?php echo $is_it_support ? 'true' : 'false'; ?>,
            deptId: <?php echo $user_dept_id; ?>,
            projects: [],
            activeProjectId: null,
            activeProject: null,
            importerType: 'new'
        };

        // Initialize UI
        document.addEventListener('DOMContentLoaded', () => {
            loadProjects();
            loadDepartments();
            loadSpecialists();

            // Set initial tab based on role
            if (state.isCH || state.isIT) switchTab('manage');
            else if (state.isHOD || state.isSpecialist) switchTab('coordination');
            else switchTab('entry');

            // Form listeners
            document.getElementById('importer-form').onsubmit = handleUpload;
            document.getElementById('csv-input').onchange = (e) => {
                document.getElementById('csv-filename').textContent = e.target.files[0]?.name || 'Click to Browse';
                document.getElementById('csv-filename').classList.add('text-blue-600');
            };

            document.getElementById('global-project-select').onchange = (e) => {
                selectProject(parseInt(e.target.value));
            };
        });

        function switchTab(tabId) {
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('bg-blue-100', 'text-blue-600', 'font-bold');
                b.classList.add('bg-white', 'text-slate-500');
            });

            const btn = document.getElementById('tab-btn-' + tabId);
            const content = document.getElementById('content-' + tabId);
            if (content) content.classList.add('active');
            if (btn) {
                btn.classList.add('bg-blue-100', 'text-blue-600', 'font-bold');
                btn.classList.remove('bg-white', 'text-slate-500');
            }

            if (tabId === 'explorer') loadExplorer();
            if (tabId === 'it-view') loadMasterITDataset();
            if (tabId === 'manage') loadProjects();
            if (tabId === 'project-library') renderProjectLibrary();
            if (tabId === 'live-registry') renderLiveRegistry();
            if (tabId === 'coordination') {
                if (!state.activeProjectId) {
                    renderCoordinationListing();
                }
            }
            if (tabId === 'setup') {
                if (!state.activeProjectId) {
                    renderSetupListing();
                }
            }
        }

        async function loadProjects() {
            const registry = document.getElementById('registry-table-body');
            if (!registry) return;

            try {
                const r = await fetch('api_dynamic_handler.php?action=get_manage_projects_registry');
                const d = await r.json();
                if (d.ok) {
                    state.projects = d.projects;
                    updateProjectDropdowns();
                    renderProjectsTable(d.projects);

                    // Automatically render the active tab view if it depends on project data
                    const activeTab = document.querySelector('.tab-content.active')?.id.replace('content-', '');
                    if (activeTab === 'coordination' && !state.activeProjectId) {
                        renderCoordinationListing();
                    }
                    if (activeTab === 'project-library') {
                        renderProjectLibrary();
                    }
                    if (activeTab === 'setup' && !state.activeProjectId) {
                        renderSetupListing();
                    }

                } else {
                    console.error('API Error:', d.message);
                    alert('Registry Diagnostic: ' + (d.message || 'Unknown Server Error'));
                }
            } catch (e) {
                console.error('Load projects failed', e);
                alert('Connection Diagnostic: Failed to fetch registry rows. Please check console.');
            }
        }

        function renderProjectsTable(data) {
            const registry = document.getElementById('registry-table-body');
            if (!registry) return;

            if (!data || data.length === 0) {
                registry.innerHTML = '<tr><td colspan="6" class="p-8 text-center text-slate-400 font-bold italic">No projects found. Use "+ Create New Project" to begin.</td></tr>';
                return;
            }

            registry.innerHTML = data.map(p => {
                const isMyLead = p.lead_id == state.userId;
                const isMyHOD = p.assigned_hod_id == state.userId;
                const statusCls = p.status === 'Published' ? 'bg-green-100 text-green-700' : 'bg-orange-100 text-orange-700';

                // Coordination Status Highlighting
                let coordStatusHtml = `<span class="text-xs font-bold text-slate-600">${p.coordination_status || 'Draft'}</span>`;
                if (isMyHOD && p.coordination_status === 'Pending HOD') {
                    coordStatusHtml = `<span class="px-2 py-1 rounded bg-red-100 text-red-600 text-[10px] font-black animate-pulse">AWAITING SETUP</span>`;
                }

                const createdDate = p.created_at ? new Date(p.created_at).toLocaleDateString() : 'N/A';

                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-[#1e293b]">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">Created by: ${p.creator_name || 'Admin'} • ${createdDate}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-blue-50 text-blue-600 text-[10px] font-black uppercase">${p.Category}</span></td>
                        <td class="px-6 py-4">
                             ${p.lead_name
                        ? `<span class="text-xs font-semibold text-slate-700 flex items-center gap-1">👤 ${p.lead_name} ${isMyLead ? '<span class="text-[8px] bg-indigo-100 text-indigo-600 px-1 rounded">My Project</span>' : ''}</span>`
                        : '<span class="text-slate-300 text-[10px]">Unassigned</span>'
                    }
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded-full text-[9px] font-black uppercase tracking-wider ${statusCls}">${p.status}</span></td>
                        <td class="px-6 py-4">${coordStatusHtml}</td>
                        <td class="px-6 py-4 text-right">
                                <button onclick="selectProject(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest transition-all">Coordinate</button>
                                <button onclick="selectProject(${p.ProjectID}, 'explorer')" class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-600 text-[10px] font-black uppercase tracking-widest transition-all">Explore</button>


                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderCoordinationListing() {
            const body = document.getElementById('coord-listing-body');
            if (!body) return;

            document.getElementById('coord-listing').classList.remove('hidden');
            document.getElementById('coord-active').classList.add('hidden');
            document.getElementById('coord-status-badge').textContent = 'Project Registry';

            if (state.projects.length === 0) {
                body.innerHTML = '<tr><td colspan="5" class="p-12 text-center text-slate-400 font-bold italic">No projects available for coordination.</td></tr>';
                return;
            }

            // Filter projects based on role if needed (CH/IT see all, HOD/Leads see assigned)
            const filtered = state.projects.filter(p => {
                if (state.isCH || state.isIT) return true;
                return p.assigned_hod_id == state.userId || p.lead_id == state.userId;
            });

            body.innerHTML = filtered.map(p => {
                const isMyLead = p.lead_id == state.userId;
                const isMyHOD = p.assigned_hod_id == state.userId;
                const phase = p.coordination_status || 'Initialization';

                let phaseCls = 'bg-slate-100 text-slate-500';
                if (phase === 'Live') phaseCls = 'bg-green-100 text-green-700';
                else if (phase === 'Pending HOD') phaseCls = 'bg-orange-100 text-orange-700';
                else if (phase === 'Pending PM') phaseCls = 'bg-blue-100 text-blue-700';

                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${phaseCls}">${phase}</span>
                        </td>
                        <td class="px-6 py-4">
                            <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase ${p.status === 'Published' ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-50 text-slate-400'}">${p.status}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex justify-end gap-2">
                                ${isMyHOD && phase === 'Pending HOD' ?
                        `<button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">Choose Parameters</button>` : ''
                    }
                                <button onclick="selectProject(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">
                                    ${(state.isCH || state.isIT || isMyLead) ? 'Manage Workflow' : 'View Status'}
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function exitCoordinationConsole() {
            state.activeProjectId = null;
            state.activeProject = null;
            renderCoordinationListing();

            // Hide secondary UI markers
            document.getElementById('workflow-nav')?.classList.add('hidden');
            document.getElementById('project-selector-container')?.classList.add('hidden');
        }

        function selectProjectDropdown(id) {
            const gps = document.getElementById('global-project-select');
            if (gps) {
                gps.value = id;
                gps.dispatchEvent(new Event('change'));
            }
        }

        function renderSetupListing() {
            const body = document.getElementById('setup-listing-body');
            if (!body) return;

            document.getElementById('setup-listing').classList.remove('hidden');
            document.getElementById('hod-setup-active').classList.add('hidden');

            if (state.projects.length === 0) {
                body.innerHTML = '<tr><td colspan="4" class="p-12 text-center text-slate-400 font-bold italic">No projects available for technical setup.</td></tr>';
                return;
            }

            // Filter projects based on role: CH and IT see all, HOD sees assigned
            const filtered = state.projects.filter(p => {
                if (state.isIT || state.isCH) return true;
                return p.assigned_hod_id == state.userId;
            });

            body.innerHTML = filtered.map(p => {
                const phase = p.coordination_status || 'Initialization';
                const isMyPending = p.assigned_hod_id == state.userId && phase === 'Pending HOD';

                let phaseCls = 'bg-slate-100 text-slate-500';
                if (phase === 'Live') phaseCls = 'bg-green-100 text-green-700';
                else if (phase === 'Pending HOD') phaseCls = 'bg-amber-100 text-amber-700';
                else if (phase === 'Pending PM') phaseCls = 'bg-blue-100 text-blue-700';

                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${phaseCls}">${phase}</span>
                            ${isMyPending ? '<span class="ml-2 px-1.5 py-0.5 rounded bg-red-100 text-red-600 text-[8px] font-black animate-pulse">ACTION REQUIRED</span>' : ''}
                        </td>
                        <td class="px-6 py-4">
                             <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="flex justify-end gap-2">
                                <button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">
                                    ${phase === 'Pending HOD' ? 'Setup Parameters' : 'View Mapping'}
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function exitSetupConsole() {
            state.activeProjectId = null;
            state.activeProject = null;
            renderSetupListing();

            // Hide secondary UI markers
            document.getElementById('workflow-nav')?.classList.add('hidden');
            document.getElementById('project-selector-container')?.classList.add('hidden');
        }

        function updateProjectDropdowns() {
            const selects = ['importer-project-select', 'global-project-select'];
            selects.forEach(id => {
                const s = document.getElementById(id);
                if (!s) return;
                const val = s.value;
                s.innerHTML = '<option value="">-- Choose Project --</option>' +
                    state.projects.map(p => `<option value="${p.ProjectID}" ${p.ProjectID == val ? 'selected' : ''}>${p.ProjectName}</option>`).join('');
            });
        }

        async function selectProject(id, targetTab = 'coordination') {
            state.activeProjectId = id;
            state.activeProject = state.projects.find(p => p.ProjectID == id);

            if (!state.activeProject) {
                console.warn('Project not found in registry:', id);
                return;
            }

            // Show secondary UI
            document.getElementById('workflow-nav')?.classList.remove('hidden');
            document.getElementById('project-selector-container')?.classList.remove('hidden');
            const gps = document.getElementById('global-project-select');
            if (gps) gps.value = id;

            updateWorkflowBar(state.activeProject.coordination_status || 'Draft');

            // UI Toggle logic for tabs
            if (targetTab === 'coordination') {
                document.getElementById('coord-listing')?.classList.add('hidden');
                document.getElementById('coord-active')?.classList.remove('hidden');
                document.getElementById('active-coord-title').textContent = state.activeProject.ProjectName;
            } else if (targetTab === 'setup') {
                document.getElementById('setup-listing')?.classList.add('hidden');
                document.getElementById('hod-setup-active')?.classList.remove('hidden');
                document.getElementById('active-setup-title').textContent = state.activeProject.ProjectName;
                loadHODMappedFields();
            }

            const csb = document.getElementById('coord-status-badge');
            if (csb) csb.textContent = state.activeProject.coordination_status || 'Draft';

            // Toggle setup tab button visibility if needed (though it should mostly stay visible for HODs)
            const setupTabBtn = document.getElementById('tab-btn-setup');
            if (setupTabBtn) {
                const isRelevantHOD = state.isHOD && state.activeProject.assigned_hod_id == state.userId;
                if (!state.isIT && !isRelevantHOD) setupTabBtn.classList.add('hidden');
                else setupTabBtn.classList.remove('hidden');
            }

            // --- ROBUST CARD VISIBILITY LOGIC ---
            const statusRaw = state.activeProject.coordination_status || 'Draft';
            const status = statusRaw.trim().toUpperCase();
            state.isLead = (state.activeProject.lead_id == state.userId);
            const isCH_or_IT = state.isCH || state.isIT;
            const canApprove = isCH_or_IT || state.isLead;

            // HOD Identity Preview
            const hab = document.getElementById('hod-assigned-box');
            const hsg = document.getElementById('hod-selector-group');
            if (state.activeProject.assigned_hod_id && state.activeProject.assigned_hod_id != "0") {
                if (hab) {
                    hab.classList.remove('hidden');
                    document.getElementById('hod-assigned-name').textContent = state.activeProject.hod_name || 'Assigned HOD';
                }
                if (hsg) hsg.classList.add('hidden');
            } else {
                if (hab) hab.classList.add('hidden');
                if (hsg) hsg.classList.remove('hidden');
            }

            // Card Toggle References
            const cInit = document.getElementById('card-init-hod');
            const cApprove = document.getElementById('card-approve');
            const cLive = document.getElementById('card-live-tools');
            const cLead = document.getElementById('card-assign-lead');

            // Hide initialize card if we've moved past Draft phase
            if (cInit) {
                const shouldHideInit = (status !== 'DRAFT');
                cInit.classList.toggle('hidden', shouldHideInit);
            }

            // Show approval card for CH/IT/Lead when project is Pending PM
            if (cApprove) {
                const isPendingPM = (status === 'PENDING PM');
                cApprove.classList.toggle('hidden', !canApprove || !isPendingPM);
            }

            // Show live tools for everyone when project is Live
            if (cLive) {
                cLive.classList.toggle('hidden', status !== 'LIVE');
                if (status === 'LIVE') updateLiveProjectUI();
            }

            // Allow Lead Assignment for CH/IT always
            if (cLead) {
                cLead.classList.toggle('hidden', !isCH_or_IT);
            }
            // --- END ROBUST LOGIC ---

            switchTab(targetTab);
            loadRegistrations(id);
        }

        function updateWorkflowBar(status) {
            const steps = ['Draft', 'Pending HOD', 'Pending PM', 'Live'];
            const curIdx = steps.indexOf(status);
            const progress = (curIdx / (steps.length - 1)) * 100;

            const fill = document.getElementById('status-progress-fill');
            if (fill) fill.style.width = `${progress}%`;

            const badge = document.getElementById('lifecycle-badge');
            if (badge) {
                badge.textContent = status;
                badge.className = `px-2 py-0.5 rounded text-[9px] font-black uppercase ${status === 'Live' ? 'bg-green-100 text-green-600' : 'bg-blue-100 text-blue-600'}`;
            }

            document.querySelectorAll('.workflow-step').forEach((el, idx) => {
                el.classList.remove('active', 'completed');
                if (idx < curIdx) el.classList.add('completed');
                if (idx === curIdx) el.classList.add('active');
            });
        }

        async function loadRegistrations(projectId) {
            const tbody = document.getElementById('registrations-table-body');
            if (!tbody) return;

            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_registrations&projectId=${projectId}`);
                const d = await r.json();
                if (d.ok && d.registrations) {
                    if (d.registrations.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-8 text-center text-slate-400 font-bold italic">No recent registrations found</td></tr>';
                        return;
                    }
                    tbody.innerHTML = d.registrations.map(reg => `
                        <tr class="hover:bg-slate-50/80 transition-all border-b border-slate-50">
                            <td class="px-6 py-3 font-bold text-slate-800">${reg.unique_testee_id}</td>
                            <td class="px-6 py-3 font-semibold text-slate-600">${reg.full_name}</td>
                            <td class="px-6 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase ${reg.is_completed_test ? 'bg-green-50 text-green-600' : 'bg-amber-50 text-amber-600'}">
                                    ${reg.is_completed_test ? 'Completed' : 'Pending Test'}
                                </span>
                            </td>
                            <td class="px-6 py-3 text-right">
                                <button onclick="openBridgeModal('${projectId}', '${reg.unique_testee_id}')" class="text-[10px] font-black text-blue-600 uppercase tracking-widest hover:underline">Start Testing</button>
                            </td>
                        </tr>
                    `).join('');
                }
            } catch (e) { console.error('Load registrations failed', e); }
        }

        function searchTestee() {
            const id = document.getElementById('bridge-search-input').value.trim();
            if (!id || !state.activeProjectId) return alert('Enter an ID and select a project');
            openBridgeModal(state.activeProjectId, id);
        }

        let bridgeState = {
            activeDemo: {},
            testingFields: [],
            registrationId: null,
            isEditingDemo: false
        };

        async function openBridgeModal(projectId, testeeId) {
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_testee_bridge_data&projectId=${projectId}&testeeId=${testeeId}`);
                const d = await r.json();
                if (!d.ok) {
                    if (confirm(d.message + ' \n\nCreate a new athlete record manually instead?')) {
                        switchTab('entry');
                    }
                    return;
                }

                bridgeState.activeDemo = d.demographics;
                bridgeState.testingFields = d.testingFields;
                bridgeState.registrationId = d.registrationId;
                bridgeState.isEditingDemo = false;

                document.getElementById('bridge-modal-subtitle').textContent = `Athlete ID: ${testeeId}`;
                renderBridgeUI();
                document.getElementById('bridgeModal').classList.remove('hidden');
            } catch (e) { alert('Failed to load bridge data'); }
        }

        function renderBridgeUI() {
            const demoContainer = document.getElementById('bridge-demographic-container');
            const testForm = document.getElementById('bridge-testing-form');

            // Render Demographics
            demoContainer.innerHTML = Object.keys(bridgeState.activeDemo).map(key => `
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">${key}</label>
                    ${bridgeState.isEditingDemo ?
                    `<input type="text" data-key="${key}" value="${bridgeState.activeDemo[key] || ''}" class="w-full px-3 py-1.5 bg-white border border-slate-200 rounded-lg text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500 transition-all">` :
                    `<p class="text-sm font-bold text-slate-700 break-words">${bridgeState.activeDemo[key] || '—'}</p>`
                }
                </div>
            `).join('');

            // Render Testing Form
            testForm.innerHTML = bridgeState.testingFields.map(f => `
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">${f.field_label}${f.is_mandatory ? ' *' : ''}</label>
                    <input type="${f.field_type === 'number' ? 'number' : 'text'}" 
                           name="field_${f.id}" 
                           data-label="${f.field_label}"
                           class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all text-sm font-semibold"
                           ${f.is_mandatory ? 'required' : ''}>
                </div>
            `).join('');

            document.getElementById('btn-edit-demo').textContent = bridgeState.isEditingDemo ? 'Save View' : 'Edit Fields';
        }

        function toggleDemographicEdit() {
            if (bridgeState.isEditingDemo) {
                // Save values from inputs back to state
                const inputs = document.querySelectorAll('#bridge-demographic-container input');
                inputs.forEach(i => {
                    bridgeState.activeDemo[i.dataset.key] = i.value;
                });
            }
            bridgeState.isEditingDemo = !bridgeState.isEditingDemo;
            renderBridgeUI();
        }

        async function submitBridgeTest() {
            const form = document.getElementById('bridge-testing-form');
            if (!form.reportValidity()) return;

            const labData = {};
            new FormData(form).forEach((value, key) => {
                const input = form.querySelector(`[name="${key}"]`);
                labData[input.dataset.label] = value;
            });

            const btn = document.getElementById('btn-submit-bridge');
            btn.disabled = true;
            btn.textContent = 'Bridging Data...';

            try {
                const fd = new FormData();
                fd.append('action', 'submit_bridge_test');
                fd.append('projectId', state.activeProjectId);
                fd.append('registrationId', bridgeState.registrationId);
                fd.append('demographics_json', JSON.stringify(bridgeState.activeDemo));
                fd.append('testing_json', JSON.stringify(labData));

                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const d = await r.json();

                if (d.ok) {
                    alert('Bridge Successful! Record synced to Live Study.');
                    closeBridgeModal();
                    loadRegistrations(state.activeProjectId);
                } else {
                    alert(d.message);
                }
            } catch (e) { alert('Submission error'); }
            finally {
                btn.disabled = false;
                btn.textContent = 'Submit Test Results';
            }
        }

        function closeBridgeModal() {
            document.getElementById('bridgeModal').classList.add('hidden');
        }

        async function actionInitiateHODReview() {
            const deptId = document.getElementById('request-dept-select').value;
            if (!deptId) return alert('Select a department');

            // First get the HOD for this dept
            const hr = await fetch('api_dynamic_handler.php?action=get_hod_for_department&deptId=' + deptId);
            const hd = await hr.json();
            if (!hd.ok) return alert(hd.message);

            if (!confirm(`Initiate review with ${hd.hod.name}?`)) return;

            const formData = new FormData();
            formData.append('action', 'initiate_hod_review');
            formData.append('projectId', state.activeProjectId);
            formData.append('hodId', hd.hod.id);

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        async function updateHODPreview(deptId) {
            const preview = document.getElementById('hod-preview');
            if (!deptId) { preview.classList.add('hidden'); return; }
            const r = await fetch('api_dynamic_handler.php?action=get_hod_for_department&deptId=' + deptId);
            const d = await r.json();
            preview.classList.remove('hidden');
            preview.textContent = d.ok ? `Identified HOD: ${d.hod.name}` : `⚠️ ${d.message}`;
        }

        // HOD Parameter Mapper Logic
        let hodMappedFields = [];

        async function searchDict(q) {
            const resBox = document.getElementById('dict-results');
            if (q.length < 2) { resBox.classList.add('hidden'); return; }
            const r = await fetch('api_dynamic_handler.php?action=search_parameters_dict&q=' + encodeURIComponent(q));
            const d = await r.json();
            if (d.ok && d.results.length > 0) {
                resBox.classList.remove('hidden');
                resBox.innerHTML = d.results.map(p => `
                    <div onclick="addParamToMap('${p.name}')" class="px-4 py-2 hover:bg-blue-50 cursor-pointer flex justify-between items-center group">
                        <span class="text-xs font-bold text-slate-700">${p.name}</span>
                        <span class="text-[9px] font-black uppercase text-slate-400 group-hover:text-blue-500">${p.Category}</span>
                    </div>
                `).join('');
            } else {
                resBox.classList.add('hidden');
            }
        }

        function addParamToMap(name) {
            document.getElementById('dict-results').classList.add('hidden');
            document.getElementById('dict-search-input').value = '';
            if (hodMappedFields.some(f => (f.field_label || f.label) === name)) return;
            hodMappedFields.push({ field_label: name, type: 'text', is_mandatory: 0, is_demographic: 0 });
            renderHODFields();
        }

        function renderHODFields() {
            const container = document.getElementById('hod-active-fields');
            if (!container) return;
            if (hodMappedFields.length === 0) {
                container.innerHTML = '<div class="p-8 text-center border-2 border-dashed border-slate-200 rounded-2xl text-slate-400 text-xs font-bold italic">No parameters mapped yet. Search dictionary to add.</div>';
                return;
            }
            const statusRaw = state.activeProject?.coordination_status || 'Draft';
            const status = statusRaw.trim().toUpperCase();
            const isReadOnly = (status === 'PENDING PM' || status === 'LIVE');

            container.innerHTML = hodMappedFields.map((f, i) => {
                const label = (f.field_label && f.field_label !== 'undefined') ? f.field_label : (f.label && f.label !== 'undefined') ? f.label : 'Untitled';
                return `
                    <div class="p-4 bg-white border border-slate-200 rounded-xl shadow-sm flex items-center justify-between gap-4 transition-all hover:border-slate-300">
                        <div class="flex-1">
                            <p class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1">Parameter</p>
                            <p class="text-xs font-bold text-slate-800">${label}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <select onchange="hodMappedFields[${i}].type = this.value" ${isReadOnly ? 'disabled' : ''} class="px-2 py-1 bg-slate-50 border border-slate-200 rounded-lg text-[10px] font-bold outline-none ${isReadOnly ? 'opacity-50 cursor-not-allowed' : ''}">
                                <option value="text" ${f.type === 'text' ? 'selected' : ''}>Text</option>
                                <option value="number" ${f.type === 'number' ? 'selected' : ''}>Number</option>
                            </select>
                            <label class="flex items-center gap-2 px-3 py-1 bg-slate-50 rounded-lg border border-slate-200 cursor-pointer">
                                 <input type="checkbox" ${f.is_demographic ? 'checked' : ''} ${isReadOnly ? 'disabled' : ''} onchange="hodMappedFields[${i}].is_demographic = this.checked ? 1 : 0" class="w-3 h-3">
                                 <span class="text-[9px] font-bold text-slate-500 uppercase">Public</span>
                            </label>
                            ${!isReadOnly ? `
                                <button onclick="hodMappedFields.splice(${i}, 1); renderHODFields();" class="p-2 text-slate-300 hover:text-red-500 hover:bg-red-50 rounded-lg transition-all">🗑️</button>
                            ` : ''}
                        </div>
                    </div>
                `;
            }).join('');

            const searchGroup = document.getElementById('dict-search-input')?.closest('.space-y-4');
            if (searchGroup) {
                searchGroup.classList.toggle('opacity-50', isReadOnly);
                searchGroup.classList.toggle('pointer-events-none', isReadOnly);
            }
        }

        function updateHODFieldType(idx, val) { hodMappedFields[idx].type = val; }

        async function actionSaveHODParams() {
            if (hodMappedFields.length === 0) return alert('Add at least one parameter');
            const btn = event.target;
            btn.disabled = true;
            btn.textContent = 'Saving Metadata...';

            const fd = new FormData();
            fd.append('action', 'save_project_form_fields_bulk');
            fd.append('projectId', state.activeProjectId);
            fd.append('fields_json', JSON.stringify(hodMappedFields));

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const d = await r.json();
                if (d.ok) {
                    // Update project status to Pending PM
                    const upr = await fetch('api_dynamic_handler.php', {
                        method: 'POST',
                        body: new URLSearchParams({ action: 'submit_hod_params', projectId: state.activeProjectId })
                    });
                    const upd = await upr.json();
                    alert('Parameters saved and submitted for PM verification!');
                    loadProjects().then(() => selectProject(state.activeProjectId));
                } else { alert(d.message); }
            } catch (e) { alert('Save failed'); }
            finally { btn.disabled = false; btn.textContent = 'Submit for Verification'; }
        }

        async function loadHODMappedFields() {
            if (!state.activeProjectId) return;
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_form_fields&projectId=${state.activeProjectId}`);
                const d = await r.json();
                if (d.ok) {
                    hodMappedFields = d.fields || [];
                    renderHODFields();
                }
            } catch (e) {
                console.error('Failed to load fields', e);
                hodMappedFields = [];
                renderHODFields();
            }
        }

        // IT Master View Logic
        async function loadMasterITDataset() {
            const tbody = document.getElementById('it-master-body');
            if (!tbody) return;
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_master_it_dataset');
                const d = await r.json();
                if (d.ok) {
                    tbody.innerHTML = d.dataset.map(row => `
                        <tr class="hover:bg-slate-50 transition-all">
                            <td class="px-6 py-4 font-bold text-slate-800">${row.ProjectName}</td>
                            <td class="px-6 py-4 font-mono text-[10px]">${row.unique_testee_id}</td>
                            <td class="px-6 py-4 font-bold text-slate-600">${row.full_name || 'N/A'}</td>
                            <td class="px-6 py-4"><code class="text-[9px] text-slate-400 bg-slate-50 px-2 py-1 rounded">Metrics Snapshot...</code></td>
                            <td class="px-6 py-4 text-right">
                                <button onclick="selectProjectByIT('${row.unique_testee_id}')" class="text-blue-600 font-bold">Inspect</button>
                            </td>
                        </tr>
                    `).join('');
                }
            } catch (e) { }
        }

        async function actionITForceLive() {
            if (!confirm('BYPASS WORKFLOW: Force this project into LIVE status?')) return;
            const fd = new FormData();
            fd.append('action', 'force_live_project');
            fd.append('projectId', state.activeProjectId);
            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        async function actionAssignLead() {
            const userId = document.getElementById('assign-spec-select').value;
            if (!userId) return alert('Select a specialist');

            const fd = new FormData();
            fd.append('action', 'assign_project_lead');
            fd.append('projectId', state.activeProjectId);
            fd.append('userId', userId);
            fd.append('isLead', '1');

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
            const d = await r.json();
            if (d.ok) {
                alert('Project Lead Assigned!');
                loadProjects();
            } else { alert(d.message); }
        }

        async function actionApproveProject() {
            const formData = new FormData();
            formData.append('action', 'approve_project_workflow');
            formData.append('projectId', state.activeProjectId);

            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) loadProjects().then(() => selectProject(state.activeProjectId));
        }

        function setImporterType(type) {
            state.importerType = type;
            document.getElementById('import-new-fields').classList.toggle('hidden', type !== 'new');
            document.getElementById('import-exist-fields').classList.toggle('hidden', type !== 'existing');

            document.getElementById('btn-import-new').className = type === 'new' ? 'py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all' : 'py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all';
            document.getElementById('btn-import-exist').className = type === 'existing' ? 'py-3 rounded-xl text-sm font-bold bg-blue-600 text-white shadow-md transition-all' : 'py-3 rounded-xl text-sm font-bold bg-slate-100 text-slate-600 hover:bg-slate-200 transition-all';
        }

        async function handleUpload(e) {
            e.preventDefault();
            const btn = e.target.querySelector('button[type="submit"]');
            btn.disabled = true;
            btn.textContent = 'Ingesting Data...';

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: new FormData(e.target) });
                const d = await r.json();
                if (d.ok) {
                    alert('Ingestion Complete! Check Management Registry.');
                    loadProjects();
                    if (d.projectId) selectProject(d.projectId);
                } else {
                    alert('Error: ' + d.message);
                }
            } catch (err) { alert('Network error'); }
            finally {
                btn.disabled = false;
                btn.textContent = 'Start Safe Ingestion';
            }
        }

        async function loadDepartments() {
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_departments');
                const d = await r.json();
                if (d.ok) {
                    const s = document.getElementById('request-dept-select');
                    if (s) s.innerHTML = '<option value="">-- Target Department --</option>' +
                        d.departments.map(dt => `<option value="${dt.id}">${dt.name}</option>`).join('');
                }
            } catch (e) { console.error('Load depts failed', e); }
        }

        async function loadSpecialists() {
            // No strict isCH guard since IT and leads need it too
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_assignable_specialists');
                const d = await r.json();
                if (d.ok && d.users) {
                    const list = document.getElementById('lead-spec-list');
                    if (list) list.innerHTML = d.users.map(u => `
                        <div class="flex items-center justify-between p-3 bg-slate-50 rounded-xl">
                            <span class="text-xs font-bold text-slate-700">${u.display_name}</span>
                            <button onclick="toggleLead(${u.id}, this)" class="px-3 py-1 bg-white border border-slate-200 rounded-lg text-[10px] font-black uppercase tracking-widest text-slate-400 hover:text-blue-600 transition-all">Assign</button>
                        </div>
                    `).join('');

                    const drop = document.getElementById('assign-spec-select');
                    if (drop) {
                        drop.innerHTML = '<option value="">-- Choose Specialist --</option>' +
                            d.users.map(u => `<option value="${u.id}">${u.display_name}</option>`).join('');
                    }
                }
            } catch (e) { console.error('Load specialists failed', e); }
        }



        async function openCreateProjectModal() {
            console.log('Opening Create Project Modal...');
            const modal = document.getElementById('createProjectModal');
            if (modal) modal.classList.remove('hidden');

            // Load stakeholders
            try {
                const r = await fetch('api_dynamic_handler.php?action=get_assignable_stakeholders');
                const d = await r.json();
                console.log('Stakeholders Response:', d);
                if (d.ok) {
                    const hodSel = document.getElementById('new-proj-hod');
                    const leadSel = document.getElementById('new-proj-lead');
                    if (hodSel) hodSel.innerHTML = '<option value="">-- Select HOD --</option>' + d.hods.map(h => `<option value="${h.id}">${h.display_name}</option>`).join('');
                    if (leadSel) leadSel.innerHTML = '<option value="">-- Select Lead --</option>' + d.leads.map(l => `<option value="${l.id}">${l.display_name}</option>`).join('');
                } else {
                    console.error('Stakeholder fetch failed:', d.message);
                }
            } catch (e) {
                console.error('Network error during stakeholder fetch:', e);
            }
        }

        function closeCreateProjectModal() {
            document.getElementById('createProjectModal').classList.add('hidden');
        }

        async function submitCreateProject() {
            const name = document.getElementById('new-proj-name').value.trim();
            if (!name) return alert('Project Name is required');

            const fd = new FormData();
            fd.append('action', 'create_new_project');
            fd.append('name', name);
            fd.append('description', document.getElementById('new-proj-desc').value);
            fd.append('category', document.getElementById('new-proj-cat').value);
            fd.append('hodId', document.getElementById('new-proj-hod').value);
            fd.append('leadId', document.getElementById('new-proj-lead').value);

            try {
                const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
                const d = await r.json();
                if (d.ok) {
                    // Success Toast logic could be expanded, but for now simple feedback
                    alert(`✅ Project Created!\nAssigned Lead: ${document.getElementById('new-proj-lead').selectedOptions[0]?.text || 'None'}\nAssigned HOD: ${document.getElementById('new-proj-hod').selectedOptions[0]?.text || 'None'}`);
                    closeCreateProjectModal();
                    loadProjects().then(() => selectProject(d.projectId));
                } else { alert(d.message); }
            } catch (e) { console.error(e); alert('Creation failed'); }
        }

        function copyRegistrationLink() {
            if (!state.activeProject || !state.activeProject.slug) return alert('Link not available for this project.');
            const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(state.activeProject.slug)}`;
            navigator.clipboard.writeText(link).then(() => {
                const s = document.getElementById('link-copy-success');
                if (s) s.classList.remove('hidden');
                showToast('Registration link copied!');
                setTimeout(() => { if (s) s.classList.add('hidden'); }, 3000);
            });
        }

        function updateLiveProjectUI() {
            const container = document.getElementById('live-tools-link-display');
            if (!container || !state.activeProject) return;
            const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(state.activeProject.slug || '')}`;
            container.innerHTML = `
                <div class="p-4 bg-blue-50 rounded-2xl border border-blue-100 flex items-center justify-between">
                    <div class="flex-1 min-w-0 pr-4">
                        <p class="text-[9px] font-black uppercase text-blue-400 tracking-widest mb-1">Direct Registration URL</p>
                        <p class="text-xs font-bold text-blue-800 truncate">${link}</p>
                    </div>
                </div>
            `;
        }

        function renderLiveRegistry() {
            const body = document.getElementById('live-registry-body');
            if (!body) return;

            // Filter for projects currently LIVE
            const liveProjects = state.projects.filter(p => (p.coordination_status || '').toLowerCase() === 'live');
            
            // Further filter for Leads (CH/IT see all)
            const filtered = liveProjects.filter(p => {
                if (state.isCH || state.isIT) return true;
                return p.lead_id == state.userId;
            });

            if (filtered.length === 0) {
                body.innerHTML = '<tr><td colspan="4" class="px-6 py-12 text-center text-slate-400 italic font-bold">No live projects currently assigned to you.</td></tr>';
                return;
            }

            body.innerHTML = filtered.map(p => {
                const link = `https://ilitmysport.com/register.php?project=${encodeURIComponent(p.slug || '')}`;
                return `
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase bg-green-100 text-green-700">Live</span>
                        </td>
                        <td class="px-6 py-4">
                            <span class="text-xs font-medium text-slate-500 truncate block max-w-xs cursor-pointer hover:text-blue-600" onclick="copyValueToClipboard('${link}')">${link}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="copyValueToClipboard('${link}')" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-[9px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all shadow-sm">Copy URL</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function copyValueToClipboard(text) {
            navigator.clipboard.writeText(text).then(() => {
                showToast('Link copied to clipboard!');
            });
        }

        async function openProjectLibraryProject(projectId) {
            const detail = document.getElementById('project-library-detail');
            if (!detail) return;
            detail.innerHTML = '<div class="text-center text-slate-400 py-12 text-sm font-bold">Loading project library detail...</div>';
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_library_detail&projectId=${projectId}`);
                const d = await r.json();
                if (!d.ok) throw new Error(d.message || 'Failed to load project library detail');

                const filesHtml = (d.files || []).length
                    ? d.files.map(file => `
                        <div class="p-3 rounded-xl border border-slate-200 bg-white">
                            <p class="text-xs font-bold text-slate-800">${file.FileName}</p>
                            <p class="text-[10px] text-slate-500 mt-1">${file.Category} • ${file.UploadedAt}</p>
                        </div>
                    `).join('')
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No imported files yet.</div>';

                const metricsHtml = (d.rows || []).length
                    ? d.rows.slice(0, 8).map(row => {
                        const metrics = Object.entries(row.Metrics || {});
                        const metricsPreview = metrics.length
                            ? metrics.slice(0, 4).map(([key, value]) => `
                                <div class="flex items-start justify-between gap-3 text-[11px]">
                                    <span class="font-semibold text-slate-500 break-all">${key}</span>
                                    <span class="font-bold text-slate-700 text-right break-all">${String(value ?? '-')}</span>
                                </div>
                            `).join('')
                            : '<div class="text-[11px] text-slate-400 italic">No captured values in this row.</div>';
                        const athleteRef = row.system_athlete_ref
                            ? `<p class="text-[10px] text-slate-400 mt-1">Testee: ${row.system_athlete_ref}</p>`
                            : '';
                        return `
                            <div class="p-3 rounded-xl border border-slate-200 bg-white space-y-2">
                                <div>
                                    <p class="text-xs font-bold text-slate-800">Result #${row.ResultID}</p>
                                    <p class="text-[10px] text-slate-500">${row.DateRecorded || 'No date available'}</p>
                                    ${athleteRef}
                                </div>
                                <div class="space-y-1">${metricsPreview}</div>
                            </div>
                        `;
                    }).join('')
                    : '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No project data captured yet.</div>';

                const statsHtml = `
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Files</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.file_count || 0)}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Data Rows</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.legacy_result_count || 0)}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white p-3 text-center">
                            <p class="text-[9px] font-black uppercase tracking-widest text-slate-400">Parameters</p>
                            <p class="mt-1 text-lg font-black text-slate-800">${Number(d.summary?.mapped_field_count || 0)}</p>
                        </div>
                    </div>
                `;

                detail.innerHTML = `
                    <div class="space-y-6">
                        <div>
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-widest text-slate-400">Library Project</p>
                                    <h3 class="text-lg font-black text-slate-800 mt-1">${d.project.ProjectName}</h3>
                                    <p class="text-[11px] text-slate-500 mt-1">${d.project.Category} • ${normalizedProjectStatus(d.project.coordination_status)}</p>
                                </div>
                                <button onclick="selectProject(${projectId}, 'setup')" class="px-4 py-2 rounded-xl bg-blue-600 text-white text-[10px] font-black uppercase tracking-widest hover:bg-blue-700 transition-all">${setupActionLabel({ ...d.project, mapped_field_count: d.summary?.mapped_field_count || 0 })}</button>
                            </div>
                        </div>
                        ${statsHtml}
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Imported Files</p>
                            <div class="space-y-2 max-h-48 overflow-y-auto">${filesHtml}</div>
                        </div>
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Recent Data</p>
                            <div class="space-y-2 max-h-[22rem] overflow-y-auto">${metricsHtml}</div>
                        </div>
                    </div>
                `;
            } catch (e) {
                detail.innerHTML = `<div class="text-center text-red-500 py-12 text-sm font-bold">${e.message || 'Failed to load project library detail.'}</div>`;
            }
        }

        function renderProjectLibrary() {
            const body = document.getElementById('project-library-body');
            if (!body) return;
            const visibleProjects = state.projects.filter(p => (state.isCH || state.isIT) || p.assigned_hod_id == state.userId || p.lead_id == state.userId);
            if (!visibleProjects.length) {
                body.innerHTML = '<tr><td colspan="5" class="px-6 py-12 text-center text-slate-400 italic font-bold">No dynamic-ingested projects available in the library yet.</td></tr>';
                return;
            }
            body.innerHTML = visibleProjects.map(p => `
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-6 py-4">
                        <div class="flex flex-col">
                            <button type="button" onclick="openProjectLibraryProject(${p.ProjectID})" class="text-left text-sm font-bold text-slate-800 hover:text-blue-600 transition-colors">${p.ProjectName}</button>
                            <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category}</span>
                        </div>
                    </td>
                    <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 text-[10px] font-black uppercase">${p.file_count || 0}</span></td>
                    <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-blue-50 text-blue-700 text-[10px] font-black uppercase">${p.legacy_result_count || 0}</span></td>
                    <td class="px-6 py-4"><span class="px-2 py-1 rounded-lg bg-emerald-50 text-emerald-700 text-[10px] font-black uppercase">${p.mapped_field_count || 0}</span></td>
                    <td class="px-6 py-4 text-right">
                        <button onclick="openProjectLibraryProject(${p.ProjectID})" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">View Data</button>
                    </td>
                </tr>
            `).join('');
        }

        // Legacy-to-Live workflow overrides
        function workflowPhases() {
            return ['Draft', 'Pending HOD', 'Awaiting Lead Refinement', 'Awaiting Centre Head Approval', 'Live'];
        }

        function normalizedProjectStatus(status) {
            const raw = String(status || 'Draft').trim();
            if (raw === 'Pending PM') return 'Awaiting Centre Head Approval';
            return raw;
        }

        function setupActionLabel(project) {
            const mappedCount = Number(project?.mapped_field_count || 0);
            const phase = normalizedProjectStatus(project?.coordination_status || 'Draft');
            if (mappedCount > 0) {
                if (phase === 'Live') return 'View Parameters';
                if (phase === 'Awaiting Centre Head Approval') return 'Review Parameters';
                return 'Edit Parameters';
            }
            return 'Set Parameters';
        }

        function coordinationActionLabel(project) {
            const phase = normalizedProjectStatus(project?.coordination_status || 'Draft');
            const mappedCount = Number(project?.mapped_field_count || 0);
            if (phase === 'Draft' || phase === 'Pending HOD') return mappedCount > 0 ? 'Review Workflow' : 'Set Parameters';
            if (phase === 'Awaiting Lead Refinement' || phase === 'Awaiting Centre Head Approval') return 'Continue Workflow';
            if (phase === 'Live') return 'Open Project';
            return 'Manage Workflow';
        }

        function statusBadgeClass(phase) {
            if (phase === 'Live') return 'bg-green-100 text-green-700';
            if (phase === 'Pending HOD') return 'bg-amber-100 text-amber-700';
            if (phase === 'Awaiting Lead Refinement') return 'bg-blue-100 text-blue-700';
            if (phase === 'Awaiting Centre Head Approval') return 'bg-violet-100 text-violet-700';
            return 'bg-slate-100 text-slate-500';
        }

        function updateWorkflowBar(status) {
            const normalized = normalizedProjectStatus(status);
            const steps = workflowPhases();
            const curIdx = Math.max(0, steps.indexOf(normalized));
            const progress = (curIdx / Math.max(1, (steps.length - 1))) * 100;

            const fill = document.getElementById('status-progress-fill');
            if (fill) fill.style.width = `${progress}%`;

            const badge = document.getElementById('lifecycle-badge');
            if (badge) {
                badge.textContent = normalized;
                badge.className = `px-2 py-0.5 rounded text-[9px] font-black uppercase ${normalized === 'Live' ? 'bg-green-100 text-green-600' : 'bg-blue-100 text-blue-600'}`;
            }

            document.querySelectorAll('.workflow-step').forEach((el, idx) => {
                el.classList.remove('active', 'completed');
                if (idx < curIdx) el.classList.add('completed');
                if (idx === curIdx) el.classList.add('active');
            });
        }

        async function selectProject(id, targetTab = 'coordination') {
            state.activeProjectId = id;
            state.activeProject = state.projects.find(p => p.ProjectID == id);
            if (!state.activeProject) return;

            state.activeProject.coordination_status = normalizedProjectStatus(state.activeProject.coordination_status);
            document.getElementById('workflow-nav')?.classList.remove('hidden');
            document.getElementById('project-selector-container')?.classList.remove('hidden');
            const gps = document.getElementById('global-project-select');
            if (gps) gps.value = id;
            updateWorkflowBar(state.activeProject.coordination_status);

            if (targetTab === 'coordination') {
                document.getElementById('coord-listing')?.classList.add('hidden');
                document.getElementById('coord-active')?.classList.remove('hidden');
                document.getElementById('active-coord-title').textContent = state.activeProject.ProjectName;
            } else if (targetTab === 'setup') {
                document.getElementById('setup-listing')?.classList.add('hidden');
                document.getElementById('hod-setup-active')?.classList.remove('hidden');
                document.getElementById('active-setup-title').textContent = state.activeProject.ProjectName;
                loadHODMappedFields();
            }

            const csb = document.getElementById('coord-status-badge');
            if (csb) csb.textContent = state.activeProject.coordination_status || 'Draft';

            const isAssignedHOD = state.activeProject.assigned_hod_id == state.userId;
            const isLead = state.activeProject.lead_id == state.userId;
            const status = normalizedProjectStatus(state.activeProject.coordination_status).toUpperCase();

            const setupTabBtn = document.getElementById('tab-btn-setup');
            if (setupTabBtn) {
                const showSetup = state.isIT || state.isCH || isAssignedHOD || isLead;
                setupTabBtn.classList.toggle('hidden', !showSetup);
            }

            const hab = document.getElementById('hod-assigned-box');
            const hsg = document.getElementById('hod-selector-group');
            if (state.activeProject.assigned_hod_id && state.activeProject.assigned_hod_id != "0") {
                if (hab) {
                    hab.classList.remove('hidden');
                    document.getElementById('hod-assigned-name').textContent = state.activeProject.hod_name || 'Assigned HOD';
                }
                if (hsg) hsg.classList.add('hidden');
            } else {
                if (hab) hab.classList.add('hidden');
                if (hsg) hsg.classList.remove('hidden');
            }

            document.getElementById('card-init-hod')?.classList.toggle('hidden', status !== 'DRAFT');
            document.getElementById('card-approve')?.classList.toggle('hidden', !(state.isCH || state.isIT) || status !== 'AWAITING CENTRE HEAD APPROVAL');
            document.getElementById('card-live-tools')?.classList.toggle('hidden', status !== 'LIVE');
            document.getElementById('card-assign-lead')?.classList.toggle('hidden', !(state.isCH || state.isIT));
            if (status === 'LIVE') updateLiveProjectUI();

            switchTab(targetTab);
            loadRegistrations(id);
        }

        function renderCoordinationListing() {
            const body = document.getElementById('coord-listing-body');
            if (!body) return;
            document.getElementById('coord-listing').classList.remove('hidden');
            document.getElementById('coord-active').classList.add('hidden');
            document.getElementById('coord-status-badge').textContent = 'Project Registry';
            const filtered = state.projects.filter(p => (state.isCH || state.isIT) || p.assigned_hod_id == state.userId || p.lead_id == state.userId);
            if (!filtered.length) {
                body.innerHTML = '<tr><td colspan="5" class="p-12 text-center text-slate-400 font-bold italic">No projects available for coordination.</td></tr>';
                return;
            }
            body.innerHTML = filtered.map(p => {
                const phase = normalizedProjectStatus(p.coordination_status || 'Draft');
                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase">${p.Category}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${statusBadgeClass(phase)}">${phase}</span></td>
                        <td class="px-6 py-4">
                            <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase ${p.status === 'Published' ? 'bg-indigo-50 text-indigo-600' : 'bg-slate-50 text-slate-400'}">${p.status}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="selectProject(${p.ProjectID}, '${coordinationActionLabel(p) === 'Set Parameters' ? 'setup' : 'coordination'}')" class="px-3 py-1.5 rounded-lg bg-[#0a192f] text-white text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all">${coordinationActionLabel(p)}</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        function renderSetupListing() {
            const body = document.getElementById('setup-listing-body');
            if (!body) return;
            document.getElementById('setup-listing').classList.remove('hidden');
            document.getElementById('hod-setup-active').classList.add('hidden');
            const filtered = state.projects.filter(p => (state.isCH || state.isIT) || p.assigned_hod_id == state.userId || p.lead_id == state.userId);
            if (!filtered.length) {
                body.innerHTML = '<tr><td colspan="4" class="p-12 text-center text-slate-400 font-bold italic">No projects available for technical setup.</td></tr>';
                return;
            }
            body.innerHTML = filtered.map(p => {
                const phase = normalizedProjectStatus(p.coordination_status || 'Draft');
                return `
                    <tr class="group hover:bg-slate-50 border-b border-slate-50 transition-colors">
                        <td class="px-6 py-4">
                            <div class="flex flex-col">
                                <span class="text-sm font-bold text-slate-800">${p.ProjectName}</span>
                                <span class="text-[9px] text-slate-400 font-medium uppercase tracking-tight">${p.Category} • ${p.legacy_result_count || 0} legacy rows</span>
                            </div>
                        </td>
                        <td class="px-6 py-4"><span class="px-2 py-1 rounded text-[10px] font-black uppercase tracking-wider ${statusBadgeClass(phase)}">${phase}</span></td>
                        <td class="px-6 py-4">
                             <div class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold text-slate-600">HOD: ${p.hod_name || 'Unassigned'}</span>
                                <span class="text-[10px] font-semibold text-slate-600">Lead: ${p.lead_name || 'Unassigned'}</span>
                            </div>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button onclick="selectProject(${p.ProjectID}, 'setup')" class="px-3 py-1.5 rounded-lg bg-amber-500 text-white text-[10px] font-black uppercase tracking-widest hover:bg-amber-600 transition-all">${setupActionLabel(p)}</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        let hodMappedFields = [];

        function currentWorkflowStatus() {
            return normalizedProjectStatus(state.activeProject?.coordination_status || 'Draft');
        }

        function canEditProjectSchema() {
            const status = currentWorkflowStatus();
            const isAssignedHOD = state.activeProject?.assigned_hod_id == state.userId;
            const isLead = state.activeProject?.lead_id == state.userId;
            if (state.isCH || state.isIT) return true;
            if (status === 'Pending HOD') return state.isHOD && isAssignedHOD;
            if (status === 'Awaiting Lead Refinement') return isLead;
            return false;
        }

        function setupSubmitLabel() {
            const status = currentWorkflowStatus();
            if (status === 'Awaiting Lead Refinement') return 'Submit Lead Refinement';
            if (status === 'Awaiting Centre Head Approval') return 'Centre Head Preview';
            if (status === 'Live') return 'Live Schema';
            return 'Submit HOD Setup';
        }

        async function searchDict(q) {
            const resBox = document.getElementById('dict-results');
            if (q.length < 2) { resBox.classList.add('hidden'); return; }
            const r = await fetch('api_dynamic_handler.php?action=search_parameters_dict&q=' + encodeURIComponent(q));
            const d = await r.json();
            if (d.ok && d.results.length > 0) {
                resBox.classList.remove('hidden');
                resBox.innerHTML = d.results.map(p => `
                    <div onclick="addParamToMap(${p.id}, '${String(p.name).replace(/'/g, "\\'")}')" class="px-4 py-2 hover:bg-blue-50 cursor-pointer flex justify-between items-center group">
                        <span class="text-xs font-bold text-slate-700">${p.name}</span>
                        <span class="text-[9px] font-black uppercase text-slate-400 group-hover:text-blue-500">${p.Category}</span>
                    </div>
                `).join('');
            } else {
                resBox.classList.add('hidden');
            }
        }

        async function persistEntireMapping() {
            const fd = new FormData();
            fd.append('action', 'save_project_form_fields_bulk');
            fd.append('projectId', state.activeProjectId);
            fd.append('fields_json', JSON.stringify(hodMappedFields.map((f, idx) => ({
                mapping_id: f.mapping_id || 0,
                ParameterID: f.ParameterID || 0,
                field_label: f.field_label || f.label || '',
                type: f.field_type || f.type || 'text',
                is_mandatory: Number(f.is_mandatory) ? 1 : 0,
                field_category: Number(f.field_category ?? (f.is_demographic ? 0 : 1)),
                source_key: f.source_key || f.field_label || f.label || '',
                source_origin: f.source_origin || 'workflow',
                sort_order: idx
            }))));
            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: fd });
            return r.json();
        }

        async function addParamToMap(parameterId, name) {
            document.getElementById('dict-results').classList.add('hidden');
            document.getElementById('dict-search-input').value = '';
            if (hodMappedFields.some(f => (f.field_label || f.label) === name)) return;
            hodMappedFields.push({ ParameterID: parameterId || 0, field_label: name, field_type: 'text', is_mandatory: 0, field_category: 1, source_key: name, source_origin: 'manual' });
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        function updateDiscoverySummary(discoveries = []) {
            const summary = document.getElementById('legacy-discovery-summary');
            const pill = document.getElementById('legacy-discovery-pill');
            const list = document.getElementById('legacy-discovery-list');
            if (summary) summary.textContent = discoveries.length ? `${discoveries.length} unique legacy keys discovered for this project.` : 'No legacy metrics detected yet for this project.';
            if (pill) pill.textContent = discoveries.length ? `${discoveries.length} Keys Found` : 'No Legacy Keys';
            if (list) {
                list.innerHTML = discoveries.length
                    ? discoveries.slice(0, 24).map(item => `<button type="button" onclick="addParamToMap(${item.ParameterID || 0}, '${String(item.field_label).replace(/'/g, "\\'")}')" class="px-2 py-1 rounded-lg bg-blue-50 text-blue-700 text-[10px] font-black uppercase tracking-widest hover:bg-blue-100 transition-all">${item.field_label}</button>`).join('')
                    : '<span class="text-xs font-semibold text-slate-400">No discovered parameters yet.</span>';
            }
        }

        function renderBucketFields(bucketId, categoryValue) {
            const container = document.getElementById(bucketId);
            if (!container) return;
            const editable = canEditProjectSchema();
            const rows = hodMappedFields.filter(f => Number(f.field_category ?? (f.is_demographic ? 0 : 1)) === categoryValue);
            if (!rows.length) {
                container.innerHTML = '<div class="p-4 text-center border border-dashed border-slate-200 rounded-xl text-slate-400 text-xs font-bold italic">No parameters in this bucket.</div>';
                return;
            }
            container.innerHTML = rows.map((f) => {
                const absoluteIndex = hodMappedFields.indexOf(f);
                const label = f.field_label || f.label || 'Untitled';
                const fieldType = f.field_type || f.type || 'text';
                const bucketValue = Number(f.field_category ?? (f.is_demographic ? 0 : 1));
                return `
                    <div class="p-4 bg-white border border-slate-200 rounded-xl shadow-sm space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex-1">
                                <p class="text-[10px] font-black uppercase text-slate-400 tracking-widest mb-1">Parameter</p>
                                ${editable ? `<input type="text" value="${label}" onchange="updateMappedField(${absoluteIndex}, 'field_label', this.value)" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-xs font-bold outline-none focus:ring-2 focus:ring-blue-500">` : `<p class="text-xs font-bold text-slate-800">${label}</p>`}
                            </div>
                            <div class="flex gap-2">
                                <button type="button" onclick="viewMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-slate-100 text-slate-600 text-[10px] font-black uppercase">View</button>
                                ${editable ? `<button type="button" onclick="moveMappedField(${absoluteIndex}, ${bucketValue === 0 ? 1 : 0})" class="px-2 py-1 rounded-lg bg-amber-50 text-amber-700 text-[10px] font-black uppercase">Edit</button>` : ''}
                                ${editable ? `<button type="button" onclick="removeMappedField(${absoluteIndex})" class="px-2 py-1 rounded-lg bg-red-50 text-red-600 text-[10px] font-black uppercase">Remove</button>` : ''}
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <label class="text-[10px] font-black uppercase text-slate-400">Type
                                <select onchange="updateMappedField(${absoluteIndex}, 'field_type', this.value)" ${editable ? '' : 'disabled'} class="mt-1 w-full px-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold ${editable ? '' : 'opacity-60'}">
                                    <option value="text" ${fieldType === 'text' ? 'selected' : ''}>Text</option>
                                    <option value="number" ${fieldType === 'number' ? 'selected' : ''}>Number</option>
                                    <option value="date" ${fieldType === 'date' ? 'selected' : ''}>Date</option>
                                    <option value="email" ${fieldType === 'email' ? 'selected' : ''}>Email</option>
                                </select>
                            </label>
                            <label class="text-[10px] font-black uppercase text-slate-400">Required
                                <select onchange="updateMappedField(${absoluteIndex}, 'is_mandatory', Number(this.value))" ${editable ? '' : 'disabled'} class="mt-1 w-full px-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold ${editable ? '' : 'opacity-60'}">
                                    <option value="0" ${Number(f.is_mandatory) ? '' : 'selected'}>Optional</option>
                                    <option value="1" ${Number(f.is_mandatory) ? 'selected' : ''}>Required</option>
                                </select>
                            </label>
                            <label class="text-[10px] font-black uppercase text-slate-400">Bucket
                                <select onchange="moveMappedField(${absoluteIndex}, Number(this.value))" ${editable ? '' : 'disabled'} class="mt-1 w-full px-2 py-2 bg-slate-50 border border-slate-200 rounded-lg text-[11px] font-bold ${editable ? '' : 'opacity-60'}">
                                    <option value="0" ${bucketValue === 0 ? 'selected' : ''}>Demographics</option>
                                    <option value="1" ${bucketValue === 1 ? 'selected' : ''}>Testing</option>
                                </select>
                            </label>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function renderHODFields(discoveries = []) {
            updateDiscoverySummary(discoveries);
            renderBucketFields('bucket-demo-fields', 0);
            renderBucketFields('bucket-testing-fields', 1);
            const submitBtn = document.getElementById('setup-submit-btn');
            if (submitBtn) {
                submitBtn.textContent = setupSubmitLabel();
                submitBtn.disabled = !canEditProjectSchema() || !hodMappedFields.length;
                submitBtn.classList.toggle('opacity-60', submitBtn.disabled);
            }
        }

        async function updateMappedField(index, key, value) {
            hodMappedFields[index][key] = value;
            if (key === 'field_type') hodMappedFields[index].type = value;
            if (key === 'field_category') hodMappedFields[index].is_demographic = Number(value) === 0 ? 1 : 0;
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        async function moveMappedField(index, categoryValue) {
            hodMappedFields[index].field_category = Number(categoryValue);
            hodMappedFields[index].is_demographic = Number(categoryValue) === 0 ? 1 : 0;
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        function viewMappedField(index) {
            const f = hodMappedFields[index];
            alert(`Field: ${f.field_label || f.label}\nType: ${f.field_type || f.type || 'text'}\nBucket: ${Number(f.field_category ?? 1) === 0 ? 'Demographics' : 'Testing'}`);
        }

        async function removeMappedField(index) {
            const f = hodMappedFields[index];
            if (!confirm(`Remove "${f.field_label || f.label}" from this project?`)) return;
            hodMappedFields.splice(index, 1);
            await persistEntireMapping();
            await loadHODMappedFields();
        }

        async function actionSaveHODParams() {
            if (!hodMappedFields.length) return alert('Add at least one parameter');
            const btn = document.getElementById('setup-submit-btn');
            if (!btn || btn.disabled) return;
            btn.disabled = true;
            btn.textContent = 'Saving...';
            try {
                const saveResp = await persistEntireMapping();
                if (!saveResp.ok) throw new Error(saveResp.message || 'Save failed');
                const nextAction = currentWorkflowStatus() === 'Awaiting Lead Refinement' ? 'submit_lead_refinement' : 'submit_hod_params';
                const r = await fetch('api_dynamic_handler.php', {
                    method: 'POST',
                    body: new URLSearchParams({ action: nextAction, projectId: state.activeProjectId })
                });
                const d = await r.json();
                alert(d.message || 'Project schema submitted.');
                await loadProjects();
                await selectProject(state.activeProjectId, 'setup');
            } catch (e) {
                alert(e.message || 'Save failed');
            } finally {
                btn.disabled = false;
                btn.textContent = setupSubmitLabel();
            }
        }

        async function loadHODMappedFields() {
            if (!state.activeProjectId) return;
            try {
                const r = await fetch(`api_dynamic_handler.php?action=get_project_parameter_mapping&projectId=${state.activeProjectId}`);
                const d = await r.json();
                if (d.ok) {
                    hodMappedFields = d.fields || [];
                    renderHODFields(d.discoveries || []);
                }
            } catch (e) {
                console.error('Failed to load fields', e);
                hodMappedFields = [];
                renderHODFields();
            }
        }

        async function actionApproveProject() {
            const formData = new FormData();
            formData.append('action', 'approve_project_workflow');
            formData.append('projectId', state.activeProjectId);
            const r = await fetch('api_dynamic_handler.php', { method: 'POST', body: formData });
            const d = await r.json();
            alert(d.message);
            if (d.ok) {
                await loadProjects();
                await selectProject(state.activeProjectId);
            }
        }

        function toggleDemographicEdit() {
            showToast('Demographic data is read-only during testing.');
        }

        function renderBridgeUI() {
            const demoContainer = document.getElementById('bridge-demographic-container');
            const testForm = document.getElementById('bridge-testing-form');
            const editBtn = document.getElementById('btn-edit-demo');
            if (editBtn) editBtn.classList.add('hidden');
            demoContainer.innerHTML = Object.keys(bridgeState.activeDemo || {}).map(key => `
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">${key}</label>
                    <p class="text-sm font-bold text-slate-700 break-words">${bridgeState.activeDemo[key] || '—'}</p>
                </div>
            `).join('');
            testForm.innerHTML = (bridgeState.testingFields || []).map(f => `
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-700">${f.field_label}${f.is_mandatory ? ' *' : ''}</label>
                    <input type="${f.field_type === 'number' ? 'number' : 'text'}"
                           name="field_${f.id}"
                           data-label="${f.field_label}"
                           class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:ring-2 focus:ring-blue-500 transition-all text-sm font-semibold"
                           ${f.is_mandatory ? 'required' : ''}>
                </div>
            `).join('');
        }
        
        function showToast(msg) {
            const old = document.getElementById('custom-toast');
            if (old) old.remove();
            
            const t = document.createElement('div');
            t.id = 'custom-toast';
            t.className = 'fixed bottom-8 left-1/2 -translate-x-1/2 px-6 py-3 bg-slate-800 text-white text-xs font-bold rounded-full shadow-2xl z-[9999] transition-all transform';
            t.style.animation = 'slideUp 0.3s ease-out';
            t.textContent = msg;
            document.body.appendChild(t);
            setTimeout(() => {
                t.style.opacity = '0';
                t.style.transform = 'translate(-50%, 20px)';
                setTimeout(() => t.remove(), 500);
            }, 3000);
        }
    
