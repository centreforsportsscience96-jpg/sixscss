(function () {
    function buildUrlWithParams(baseUrl, params) {
        if (!baseUrl) return '';
        var url;
        try {
            url = new URL(baseUrl, window.location.origin);
        } catch (e) {
            // Fallback for relative endpoints like "pl_handler.php"
            url = new URL(String(baseUrl), window.location.href);
        }
        Object.keys(params || {}).forEach(function (key) {
            if (params[key] === undefined || params[key] === null) return;
            url.searchParams.set(key, String(params[key]));
        });
        return url.toString();
    }

    function escapeHtml(value) {
        return String(value === undefined || value === null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function setLoading(form, loading) {
        var button = form ? form.querySelector('[data-pj-submit-button]') : null;
        if (!button) return;
        button.disabled = !!loading;
        button.classList.toggle('is-loading', !!loading);
    }

    function setResponse(node, message, ok) {
        if (!node) return;
        node.textContent = message || '';
        node.classList.remove('pj-response--ok', 'pj-response--error');
        node.classList.add(ok ? 'pj-response--ok' : 'pj-response--error');
    }

    function activateTabWithin(scope, targetId) {
        if (!scope || !targetId) return;

        var buttons = scope.querySelectorAll('[data-pj-tab-button]');
        var panels = scope.querySelectorAll('[data-pj-tab-panel]');

        Array.prototype.forEach.call(buttons, function (button) {
            button.classList.toggle('is-active', button.getAttribute('data-target') === targetId);
        });

        Array.prototype.forEach.call(panels, function (panel) {
            var isTarget = panel.id === targetId;
            panel.classList.toggle('is-active', isTarget);
            panel.hidden = !isTarget;
        });
    }

    async function refreshContainer(selector, activeTabId) {
        var current = document.querySelector(selector);
        if (!current) return;
        var refreshUrl = current.getAttribute('data-refresh-url');
        if (!refreshUrl) return;

        var response = await fetch(refreshUrl, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });

        if (!response.ok) return;
        var html = await response.text();
        var parser = new DOMParser();
        var doc = parser.parseFromString(html, 'text/html');
        var next = doc.querySelector(selector) || doc.querySelector('.pj-shell');
        if (next) {
            var imported = document.importNode(next, true);
            current.replaceWith(imported);
            initInteractive(imported);
            activateTabWithin(imported, activeTabId);
        }
    }

    async function handleSubmit(form) {
        var endpoint = form.getAttribute('data-endpoint');
        var refreshSelector = form.getAttribute('data-refresh');
        var responseNode = form.querySelector('[data-pj-response]');
        var payload = new FormData(form);
        var moduleContainer = form.closest('#pj-pm-module, #pj-pl-module, #pj-it-module');
        var activeTab = moduleContainer ? moduleContainer.querySelector('[data-pj-tab-panel].is-active') : null;
        var activeTabId = activeTab ? activeTab.id : '';

        setLoading(form, true);
        setResponse(responseNode, 'Saving...', true);

        try {
            var response = await fetch(endpoint, {
                method: 'POST',
                body: payload,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var raw = await response.text();
            var data;

            try {
                data = JSON.parse(raw);
            } catch (parseError) {
                var trimmed = (raw || '').replace(/\s+/g, ' ').trim();
                setResponse(
                    responseNode,
                    trimmed ? trimmed.slice(0, 220) : 'The server returned an unexpected response.',
                    false
                );
                return;
            }

            setResponse(responseNode, data.message || 'Done', !!data.ok);
            if (data.ok && refreshSelector) {
                await refreshContainer(refreshSelector, activeTabId);
            }
        } catch (error) {
            setResponse(responseNode, 'Unable to process request right now.', false);
        } finally {
            setLoading(form, false);
        }
    }

    function bindRowBuilder(container) {
        if (!container || container.dataset.pjBound === '1') return;
        container.dataset.pjBound = '1';

        var handlerForm = container.querySelector('form[data-pj-form]');
        var handlerEndpoint = handlerForm ? handlerForm.getAttribute('data-endpoint') : '';
        // Keep backwards compatibility with older installs, but prefer the real endpoint when present.
        var endpoint = handlerEndpoint || 'pl_handler.php';

        var typeInput = container.querySelector('[data-pj-structure-type-input]');
        var bulkBtn = container.querySelector('#pj-bulk-sports-btn');
        var bulkContainer = container.querySelector('#pj-bulk-sports-container');
        var currentHostelRow = null;

        function getStructureType() {
            return typeInput ? typeInput.value : 'school';
        }

        function levelValue(row) {
            var select = row ? row.querySelector('[data-pj-level]') : null;
            var level = parseInt(select && select.value ? select.value : '1', 10);
            if (!isFinite(level) || level < 1) level = 1;
            if (level > 3) level = 3;
            return level;
        }

        function childButtonLabel(level) {
            var type = getStructureType();
            if (level === 1) return type === 'school' ? 'Add Location' : 'Add Hostel';
            if (level === 2) return type === 'school' ? 'Add Class' : 'Add Sport';
            return 'Add Peer Row';
        }

        function parentLabel(level) {
            var type = getStructureType();
            if (level === 1) return type === 'school' ? 'Top-level School' : 'Top-level Organization';
            if (level === 2) return type === 'school' ? 'Linked to the nearest School above' : 'Linked to the nearest Organization above';
            return type === 'school' ? 'Linked to the nearest Location above' : 'Linked to the nearest Hostel above';
        }

        function insertAfter(referenceRow, newRow) {
            if (!referenceRow || !referenceRow.parentNode) return;
            referenceRow.parentNode.insertBefore(newRow, referenceRow.nextSibling);
        }

        function rowTemplate() {
            var template = container.querySelector('template[data-pj-row-template]');
            if (!template) return null;
            var wrapper = document.createElement('div');
            wrapper.innerHTML = template.innerHTML.trim();
            return wrapper.firstElementChild;
        }

        function applyRowLevel(row, level) {
            if (!row) return;
            var select = row.querySelector('[data-pj-level]');
            if (select) {
                select.value = String(level);
            }
        }

        function findInsertPoint(row, currentLevel) {
            var pointer = row;
            var next = row ? row.nextElementSibling : null;
            while (next && next.matches('.pj-subgroup-row') && levelValue(next) > currentLevel) {
                pointer = next;
                next = next.nextElementSibling;
            }
            return pointer;
        }

        function refreshHierarchyRows() {
            var type = getStructureType();
            var rows = container.querySelectorAll('.pj-subgroup-row');
            var lastByLevel = {};

            var desc = document.querySelector('[data-pj-structure-description]');
            if (desc) {
                desc.textContent = type === 'school'
                    ? 'Build the 3-level hierarchy: School > Location > Class.'
                    : 'Build the 3-level hierarchy: Organization > Hostel > Sport.';
            }

            var addRoot = container.querySelector('[data-pj-add-root]');
            if (addRoot) {
                addRoot.textContent = addRoot.getAttribute('data-' + type) || addRoot.textContent;
            }

            if (bulkBtn) bulkBtn.style.display = type === 'organization' ? 'inline-flex' : 'none';

            Array.prototype.forEach.call(rows, function (row, index) {
                var level = levelValue(row);
                var parentInput = row.querySelector('[data-pj-parent-ref]');
                var parentHint = row.querySelector('[data-pj-parent-label]');
                var childButton = row.querySelector('[data-pj-add-child]');
                var levelSelect = row.querySelector('[data-pj-level]');
                var nameLabel = row.querySelector('[data-pj-name-label]');
                var nameInput = row.querySelector('[data-pj-name-input]');

                row.dataset.rowIndex = String(index);
                row.classList.remove('pj-subgroup-row--level-1', 'pj-subgroup-row--level-2', 'pj-subgroup-row--level-3');
                row.classList.add('pj-subgroup-row--level-' + level);

                if (levelSelect) {
                    Array.prototype.forEach.call(levelSelect.options, function (opt) {
                        opt.textContent = opt.getAttribute('data-' + type) || opt.textContent;
                    });
                }

                if (nameLabel) {
                    nameLabel.textContent = (level === 1 ? (type === 'school' ? 'School Name' : 'Organization Name') :
                        (level === 2 ? (type === 'school' ? 'Location Name' : 'Hostel / Center Name') :
                            (type === 'school' ? 'Class Name' : 'Sport Discipline')));
                }

                if (nameInput) {
                    if (type === 'organization' && level === 3) {
                        nameInput.setAttribute('list', 'pj-sports-list');
                        nameInput.placeholder = "Select or type sport...";
                    } else {
                        nameInput.removeAttribute('list');
                        nameInput.placeholder = "";
                    }
                }

                if (parentInput) {
                    if (level === 1) {
                        parentInput.value = '';
                    } else {
                        parentInput.value = typeof lastByLevel[level - 1] === 'number' ? String(lastByLevel[level - 1]) : '';
                    }
                }

                if (parentHint) {
                    parentHint.textContent = parentLabel(level);
                }

                if (childButton) {
                    childButton.textContent = childButton.getAttribute('data-' + type) || childButtonLabel(level);
                }

                lastByLevel[level] = index;
                for (var deeper = level + 1; deeper <= 3; deeper++) {
                    delete lastByLevel[deeper];
                }
            });
        }

        function addRootRow() {
            var rows = container.querySelector('[data-pj-rows]');
            var newRow = rowTemplate();
            if (!rows || !newRow) return;
            applyRowLevel(newRow, 1);

            if (getStructureType() === 'organization') {
                var nameInput = newRow.querySelector('[data-pj-name-input]');
                if (nameInput) nameInput.value = 'DYES';
            }

            rows.appendChild(newRow);
            refreshHierarchyRows();
        }

        function addChildRow(row) {
            if (!row) return;
            var currentLevel = levelValue(row);
            var type = getStructureType();

            // Special Case: Organization Mode adding Sport (Level 3) under Hostel (Level 2)
            if (type === 'organization' && currentLevel === 2) {
                currentHostelRow = row;
                if (bulkContainer) {
                    insertAfter(row, bulkContainer);
                    bulkContainer.style.display = 'block';
                    bulkContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }

            var targetLevel = currentLevel < 3 ? currentLevel + 1 : 3;
            var newRow = rowTemplate();
            if (!newRow) return;

            applyRowLevel(newRow, targetLevel);
            insertAfter(findInsertPoint(row, currentLevel), newRow);
            refreshHierarchyRows();
        }

        var toggles = document.querySelectorAll('[data-pj-structure-type-toggle] .pj-segment');
        Array.prototype.forEach.call(toggles, function (btn) {
            btn.addEventListener('click', function () {
                Array.prototype.forEach.call(toggles, function (b) { b.classList.remove('is-active'); });
                btn.classList.add('is-active');
                if (typeInput) {
                    typeInput.value = btn.getAttribute('data-value');
                    refreshHierarchyRows();

                    var firstRow = container.querySelector('.pj-subgroup-row');
                    if (typeInput.value === 'organization' && firstRow && levelValue(firstRow) === 1) {
                        var nameInput = firstRow.querySelector('[data-pj-name-input]');
                        if (nameInput && !nameInput.value) nameInput.value = 'DYES';
                    }
                }
            });
        });

        container.addEventListener('click', function (event) {
            var addRootBtn = event.target.closest('[data-pj-add-root]');
            if (addRootBtn) {
                event.preventDefault();
                addRootRow();
                return;
            }

            var addChildBtn = event.target.closest('[data-pj-add-child]');
            if (addChildBtn) {
                event.preventDefault();
                addChildRow(addChildBtn.closest('.pj-subgroup-row'));
                return;
            }

            var removeBtn = event.target.closest('[data-pj-remove-row]');
            if (removeBtn) {
                event.preventDefault();
                var row = removeBtn.closest('.pj-subgroup-row');
                if (row) {
                    row.remove();
                    refreshHierarchyRows();
                }
            }

            if (event.target.closest('#pj-bulk-sports-cancel')) {
                bulkContainer.style.display = 'none';
                return;
            }

            if (event.target.closest('#pj-bulk-sports-add')) {
                var checks = bulkContainer.querySelectorAll('.pj-bulk-sport-check:checked');
                if (checks.length === 0) {
                    alert('Select at least one sport.');
                    return;
                }
                Array.prototype.forEach.call(checks, function (chk) {
                    var newRow = rowTemplate();
                    applyRowLevel(newRow, 3);
                    var nameInput = newRow.querySelector('[data-pj-name-input]');
                    if (nameInput) nameInput.value = chk.value;
                    insertAfter(findInsertPoint(currentHostelRow, 2), newRow);
                    chk.checked = false;
                });
                bulkContainer.style.display = 'none';
                refreshHierarchyRows();
            }
        });

        container.addEventListener('change', function (event) {
            if (event.target.closest('[data-pj-level]')) {
                refreshHierarchyRows();
            }
        });

        var projectSelector = container.querySelector('[data-pj-project-selector]');
        if (projectSelector) {
            projectSelector.addEventListener('change', function () {
                var pid = projectSelector.value;
                if (!pid) {
                    var rows = container.querySelector('[data-pj-rows]');
                    if (rows) rows.innerHTML = '';
                    addRootRow();
                    return;
                }

                var opt = projectSelector.selectedOptions[0];
                var type = opt.getAttribute('data-structure-type') || 'school';
                if (typeInput) typeInput.value = type;

                // Sync toggles
                Array.prototype.forEach.call(toggles, function (b) {
                    b.classList.toggle('is-active', b.getAttribute('data-value') === type);
                });

                // Fetch existing structure mapping (Structure Builder only).
                // IMPORTANT: Do not use get_project_structure here; other tabs depend on it.
                fetch(buildUrlWithParams(endpoint, { action: 'get_structure_mapping', project_id: pid }))
                    .then(r => r.json())
                    .then(data => {
                        if (data.ok && data.structure) {
                            renderLoadedStructure(data.structure);
                        }
                    })
                    .catch(err => console.error('Error fetching structure:', err));

                refreshHierarchyRows();
            });
        }

        function renderLoadedStructure(flatStructure) {
            var rowsContainer = container.querySelector('[data-pj-rows]');
            if (!rowsContainer) return;
            rowsContainer.innerHTML = '';

            if (!flatStructure || flatStructure.length === 0) {
                addRootRow();
                return;
            }

            // Group by parent_id
            var byParent = {};
            flatStructure.forEach(item => {
                var pid = item.parent_id || 'root';
                if (!byParent[pid]) byParent[pid] = [];
                byParent[pid].push(item);
            });

            // DFS to build tree in correct order for the existing parent_ref logic
            function process(parentId) {
                var children = byParent[parentId] || [];
                children.forEach(child => {
                    var newRow = rowTemplate();
                    if (!newRow) return;

                    applyRowLevel(newRow, parseInt(child.level, 10));
                    var nameInput = newRow.querySelector('[data-pj-name-input]');
                    if (nameInput) nameInput.value = child.name;

                    rowsContainer.appendChild(newRow);
                    process(child.id);
                });
            }

            process('root');
            refreshHierarchyRows();
        }

        refreshHierarchyRows();
    }

    function bindPmStructureSnapshot(container) {
        if (!container || container.dataset.pjBound === '1') return;
        container.dataset.pjBound = '1';

        var projectSelect = container.querySelector('[data-pj-structure-project]');
        var view = container.querySelector('[data-pj-structure-view]');
        var endpoint = container.getAttribute('data-endpoint') || 'pm_handler.php';

        function renderTree(rows) {
            if (!view) return;
            if (!rows || !rows.length) {
                view.innerHTML = '<div class="pj-empty">No structure saved yet for this project.</div>';
                return;
            }
            // Render in the order received (already ordered by level/name).
            view.innerHTML = rows.map(function (r) {
                var level = parseInt(r.level, 10) || 1;
                if (level < 1) level = 1;
                if (level > 3) level = 3;
                return '<div class="pj-tree-node pj-tree-node--level-' + level + '">' +
                    '<span>' + escapeHtml(r.name || '') + '</span>' +
                    '</div>';
            }).join('');
        }

        async function load(pid) {
            if (!pid) {
                if (view) view.innerHTML = '<div class="pj-empty">Select a project to view saved structure.</div>';
                return;
            }
            try {
                var resp = await fetch(buildUrlWithParams(endpoint, { action: 'get_project_structure', project_id: pid }), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                var data = await resp.json();
                if (data && data.ok) {
                    renderTree(data.structure || []);
                } else {
                    renderTree([]);
                }
            } catch (e) {
                renderTree([]);
            }
        }

        if (projectSelect) {
            projectSelect.addEventListener('change', function () {
                load(projectSelect.value);
            });
        }
        // Initial state
        load(projectSelect && projectSelect.value ? projectSelect.value : '');
    }

    function bindPLOverview(container) {
        if (!container || container.dataset.pjBound === '1') return;
        container.dataset.pjBound = '1';

        var modal = document.querySelector('#pj-pl-params-modal');
        var modalTitle = document.querySelector('#pj-pl-params-modal-title');
        var modalSubtitle = document.querySelector('#pj-pl-params-modal-subtitle');
        var modalBody = document.querySelector('#pj-pl-params-modal-body');

        function openModal() {
            if (!modal) return;
            modal.hidden = false;
            document.body.style.overflow = 'hidden';
        }

        function closeModal() {
            if (!modal) return;
            modal.hidden = true;
            document.body.style.overflow = '';
            if (modalBody) modalBody.innerHTML = '';
        }

        function parseMappingPayload(raw) {
            var list = Array.isArray(raw) ? raw : [];
            return list.map(function (m) {
                var loc = (m && (m.location_name || m.locationName)) ? (m.location_name || m.locationName) : (m && m.location_id ? ('#' + m.location_id) : 'Global');
                var sport = (m && (m.sport_name || m.sportName)) ? (m.sport_name || m.sportName) : (m && m.sport_id ? ('#' + m.sport_id) : 'All');
                var updatedAt = m && (m.updated_at || m.created_at || m.updatedAt || m.createdAt) ? (m.updated_at || m.created_at || m.updatedAt || m.createdAt) : null;

                var pids = [];
                try {
                    if (m && typeof m.parameter_ids === 'string') pids = JSON.parse(m.parameter_ids || '[]');
                    else if (m && Array.isArray(m.parameter_ids)) pids = m.parameter_ids;
                    else if (m && m.parameter_ids) pids = m.parameter_ids;
                } catch (e) {
                    pids = [];
                }

                var testing = [];
                var registration = [];
                pids.forEach(function (p) {
                    if (p && typeof p === 'object') {
                        var label = String(p.label || '').trim();
                        if (!label) return;
                        if (String(p.purpose || '') === 'Registration') registration.push(label);
                        else testing.push(label);
                    } else if (p !== null && p !== undefined) {
                        testing.push(String(p));
                    }
                });

                // Deduplicate while preserving order.
                function uniq(arr) {
                    var out = [];
                    var seen = {};
                    arr.forEach(function (x) {
                        var k = String(x);
                        if (seen[k]) return;
                        seen[k] = true;
                        out.push(x);
                    });
                    return out;
                }

                return {
                    location: String(loc || 'Global'),
                    sport: String(sport || 'All'),
                    testing: uniq(testing),
                    registration: uniq(registration),
                    updatedAt: updatedAt ? String(updatedAt) : ''
                };
            });
        }

        function chipList(items) {
            if (!items || !items.length) return '<span class="pj-badge pj-badge--subtle">None</span>';
            return '<div class="pj-chip-list" style="display:flex; gap:0.35rem; flex-wrap:wrap;">' +
                items.map(function (t) {
                    return '<span class="pj-badge pj-badge--subtle">' + escapeHtml(t) + '</span>';
                }).join('') +
                '</div>';
        }

        function renderModal(projectId) {
            if (!modalBody) return;
            var script = document.querySelector('#pj-pl-mappings-json-' + projectId);
            var raw = [];
            try {
                raw = script ? JSON.parse(script.textContent || '[]') : [];
            } catch (e) {
                raw = [];
            }
            var entries = parseMappingPayload(raw);

            // Group by Location → Sport
            var byLocation = {};
            entries.forEach(function (e) {
                var loc = e.location || 'Global';
                if (!byLocation[loc]) byLocation[loc] = [];
                byLocation[loc].push(e);
            });
            Object.keys(byLocation).forEach(function (loc) {
                byLocation[loc].sort(function (a, b) {
                    return String(a.sport).localeCompare(String(b.sport));
                });
            });

            var locKeys = Object.keys(byLocation);
            locKeys.sort(function (a, b) { return String(a).localeCompare(String(b)); });

            if (!locKeys.length) {
                modalBody.innerHTML = '<div class="pj-empty">No saved parameter mappings yet for this project.</div>';
                return;
            }

            modalBody.innerHTML = locKeys.map(function (loc) {
                var rows = byLocation[loc] || [];
                return (
                    '<div class="pj-card pj-card--nested" style="margin: 0 0 1rem 0;">' +
                    '<div class="pj-card-head" style="padding-bottom:0.75rem;">' +
                    '<h4 style="margin:0;">' + escapeHtml(loc) + '</h4>' +
                    '<span class="pj-badge pj-badge--subtle" style="margin-left:auto;">' + rows.length + ' context(s)</span>' +
                    '</div>' +
                    '<div class="pj-table-wrap">' +
                    '<table class="pj-table">' +
                    '<thead><tr><th style="width:160px;">Sport</th><th>Testing</th><th>Registration</th></tr></thead>' +
                    '<tbody>' +
                    rows.map(function (r) {
                        return (
                            '<tr>' +
                            '<td><strong>' + escapeHtml(r.sport) + '</strong></td>' +
                            '<td>' + chipList(r.testing) + '</td>' +
                            '<td>' + chipList(r.registration) + '</td>' +
                            '</tr>'
                        );
                    }).join('') +
                    '</tbody></table></div></div>'
                );
            }).join('');
        }

        container.addEventListener('click', function (e) {
            var viewBtn = e.target.closest('[data-pj-view-parameters]');
            if (viewBtn) {
                var projectId = viewBtn.getAttribute('data-project-id') || '';
                if (modalTitle) modalTitle.textContent = 'Parameters';
                if (modalSubtitle) modalSubtitle.textContent = 'By location and sport (saved mappings)';
                renderModal(projectId);
                openModal();
                return;
            }

            var copyBtn = e.target.closest('[data-pj-copy-reg-url]');
            if (copyBtn) {
                var pid = copyBtn.getAttribute('data-pj-copy-reg-url');
                var input = document.querySelector('[data-pj-reg-url="' + pid + '"]');
                var val = input ? input.value : '';
                if (!val) return;
                if (navigator && navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(val).then(function () {
                        copyBtn.textContent = 'Copied';
                        window.setTimeout(function () { copyBtn.textContent = 'Copy'; }, 1200);
                    });
                } else {
                    try {
                        input.focus();
                        input.select();
                        document.execCommand('copy');
                        copyBtn.textContent = 'Copied';
                        window.setTimeout(function () { copyBtn.textContent = 'Copy'; }, 1200);
                    } catch (err) { }
                }
                return;
            }

            if (e.target.closest('[data-pj-close-params-modal]')) {
                closeModal();
                return;
            }
        });

        if (modal) {
            modal.addEventListener('click', function (e) {
                // click outside card closes modal
                if (e.target === modal) closeModal();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (!modal || modal.hidden) return;
            if (e.key === 'Escape') closeModal();
        });
    }

    function bindParamBuilder(container) {
        if (!container || container.dataset.pjBound === '1') return;
        container.dataset.pjBound = '1';

        function rowTemplate() {
            var template = container.querySelector('template[data-pj-param-row-template]');
            if (!template) return null;
            var wrapper = document.createElement('div');
            wrapper.innerHTML = template.innerHTML.trim();
            return wrapper.firstElementChild;
        }

        container.addEventListener('click', function (event) {
            var addBtn = event.target.closest('[data-pj-add-param]');
            if (addBtn) {
                event.preventDefault();
                var rows = container.querySelector('[data-pj-param-rows]');
                var newRow = rowTemplate();
                if (rows && newRow) {
                    rows.appendChild(newRow);
                }
                return;
            }

            var removeBtn = event.target.closest('[data-pj-remove-row]');
            if (removeBtn) {
                event.preventDefault();
                var row = removeBtn.closest('[data-pj-row]');
                if (row) {
                    var allRows = container.querySelectorAll('[data-pj-row]');
                    if (allRows.length > 1) {
                        row.remove();
                    } else {
                        // Just clear inputs if it's the last row
                        row.querySelectorAll('input, select').forEach(function (el) { el.value = ''; });
                    }
                }
            }
        });
    }

    function bindUserFilter(container) {
        if (!container || container.dataset.pjUserFilterBound === '1') return;
        container.dataset.pjUserFilterBound = '1';

        var filter = container.querySelector('[data-pj-user-filter]');
        var select = container.querySelector('[data-pj-user-select]');
        if (!filter || !select) return;

        filter.addEventListener('input', function () {
            var query = String(filter.value || '').toLowerCase().trim();
            var firstVisible = null;

            Array.prototype.forEach.call(select.options, function (option) {
                var haystack = String(option.getAttribute('data-search') || option.text || '').toLowerCase();
                var matched = query === '' || haystack.indexOf(query) !== -1;
                option.hidden = !matched;
                if (matched && !firstVisible) {
                    firstVisible = option;
                }
            });

            if (firstVisible && (!select.value || (select.selectedOptions[0] && select.selectedOptions[0].hidden))) {
                select.value = firstVisible.value;
            }
        });
    }

    function bindTabs(container) {
        if (!container || container.dataset.pjTabsBound === '1') return;
        container.dataset.pjTabsBound = '1';

        container.addEventListener('click', function (event) {
            var button = event.target.closest('[data-pj-tab-button]');
            if (!button) return;

            var targetId = button.getAttribute('data-target');
            if (!targetId) return;
            activateTabWithin(container.parentElement || container, targetId);
        });
    }

    function bindTableSearch(container) {
        if (!container || container.dataset.pjSearchBound === '1') return;
        container.dataset.pjSearchBound = '1';

        var searchInput = container.querySelector('[data-pj-table-search]');
        if (!searchInput) return;

        searchInput.addEventListener('input', function () {
            var query = String(searchInput.value || '').toLowerCase().trim();
            var tables = container.querySelectorAll('[data-pj-searchable-table]');

            Array.prototype.forEach.call(tables, function (table) {
                var rows = table.querySelectorAll('tbody tr:not(.pj-table-group-row)');
                var groupRows = table.querySelectorAll('.pj-table-group-row');

                Array.prototype.forEach.call(rows, function (row) {
                    var content = String(row.getAttribute('data-search-content') || row.textContent || '').toLowerCase();
                    row.hidden = query !== '' && content.indexOf(query) === -1;
                });

                // Hide group headers if all rows in that group are hidden
                Array.prototype.forEach.call(groupRows, function (groupRow) {
                    var pointer = groupRow.nextElementSibling;
                    var hasVisible = false;
                    while (pointer && !pointer.matches('.pj-table-group-row')) {
                        if (!pointer.hidden) {
                            hasVisible = true;
                            break;
                        }
                        pointer = pointer.nextElementSibling;
                    }
                    groupRow.hidden = !hasVisible;
                });
            });
        });
    }

    function bindPLParameters(container) {
        if (!container || container.dataset.pjPLBound === '1') return;
        container.dataset.pjPLBound = '1';

        if (!container.pjState) {
            container.pjState = {
                globalParams: [],
                chosenParams: [],
                projectStructure: [],
                currentMapping: null
            };
        }
        var state = container.pjState;

        var projectSelect = container.querySelector('[data-pj-registration-project]');
        var locationSelect = container.querySelector('#pj-mapping-location-selector');
        var sportSelect = container.querySelector('#pj-mapping-sport-selector');
        var saveMappingBtn = container.querySelector('#pj-save-mapping-btn');
        var previewBox = container.querySelector('#pj-chosen-parameters-container');
        var generateBtn = container.querySelector('#pj-generate-save-btn');
        var customInput = container.querySelector('#pj-custom-param-input');
        var customPurpose = container.querySelector('#pj-custom-param-purpose');
        var linkArea = container.querySelector('#pj-generated-link-area');
        var endpoint = container.dataset.endpoint || 'pl_handler.php';

        var sportSelector = container.querySelector('#pj-sport-selector');
        var tierSelector = container.querySelector('#pj-tier-selector');
        var categorySelector = container.querySelector('#pj-category-selector');

        // Domain to Category Mapping (Fallback if JSON lacks category field)
        var categoryMap = {
            "Anthropometry & Maturity": "Physical",
            "Body Composition": "Physical",
            "Body Strength": "Performance",
            "Lower-Limb Power": "Performance",
            "Reactive Strength": "Performance",
            "Mobility": "Physical",
            "Balance": "Performance",
            "Dynamic Balance": "Performance",
            "Coordination": "Performance",
            "Upper-Limb Support": "Performance",
            "Speed": "Performance",
            "Neuromuscular Power": "Performance",
            "Aerobic Capacity": "Performance",
            "Anaerobic Capacity": "Performance",
            "Flexibility": "Physical",
            "Strength": "Performance",
            "Power": "Performance"
        };
        var hierarchyContainer = container.querySelector('#pj-testing-hierarchical-container');

        function syncCheckboxes() {
            var checks = container.querySelectorAll('[data-pj-predefined-check]');
            checks.forEach(chk => {
                var val = chk.value;
                var purpose = chk.getAttribute('data-purpose');
                var isChecked = state.chosenParams.some(p => p.label === val && p.purpose === purpose);
                chk.checked = isChecked;
            });
        }

        async function loadSportConfig(sport) {
            // When the legacy sport dropdowns have been replaced by the new
            // mode-based UI, the corresponding elements may not exist. Bail out
            // gracefully so the page does not throw.
            if (!tierSelector || !hierarchyContainer) {
                return;
            }
            var tier = parseInt(tierSelector.value, 10);
            var category = categorySelector ? categorySelector.value : 'All';

            if (!sport) {
                hierarchyContainer.innerHTML = '<div class="pj-empty-state" style="padding: 2rem 0;"><p>Select a sport to load parameters.</p></div>';
                return;
            }

            try {
                var configUrl = '/project_module/config/sports/' + sport + '.json';
                var resp = await fetch(configUrl);
                if (!resp.ok) throw new Error('Config file not found: ' + configUrl);
                var data = await resp.json();

                console.log(`[SportConfig] Loaded ${sport} from ${resp.url}:`, data);

                hierarchyContainer.innerHTML = '';
                var foundAnything = false;

                if (data.domains) {
                    data.domains.forEach((domain, domIdx) => {
                        // Category Filtering
                        var domainCategory = domain.category || categoryMap[domain.name] || 'Physical';
                        if (category !== 'All' && domainCategory !== category) return;

                        var testsFound = 0;
                        var paramsFound = 0;

                        var domainGroup = document.createElement('div');
                        domainGroup.className = 'pj-domain-group';
                        domainGroup.innerHTML = `
                            <button type="button" class="pj-domain-header" data-pj-accordion-trigger>
                                <h5>${domain.name}</h5>
                                <span class="pj-domain-icon">▼</span>
                            </button>
                            <div class="pj-domain-body"></div>
                        `;
                        var domainBody = domainGroup.querySelector('.pj-domain-body');
                        domain.tests.forEach(test => {
                            var filteredParams = test.parameters.filter(p => {
                                // Category is independent of Tier:
                                // when a specific category is selected, do NOT apply tier filtering.
                                if (category !== 'All') return true;

                                // Otherwise, apply cumulative Tier logic.
                                if (tier === 1) return p.tiers.includes(1);
                                if (tier === 2) return p.tiers.includes(1) || p.tiers.includes(2);
                                return true; // Tier 3: All
                            });

                            if (filteredParams.length === 0) return;
                            testsFound++;
                            paramsFound += filteredParams.length;

                            var testGroup = document.createElement('div');
                            testGroup.className = 'pj-test-subgroup';
                            testGroup.innerHTML = `
                                <div class="pj-test-header">${test.name}</div>
                                <div class="pj-parameter-list"></div>
                            `;
                            var paramList = testGroup.querySelector('.pj-parameter-list');

                            filteredParams.forEach(p => {
                                var displayLabel = `${p.name} (${p.unit})`;
                                var isChecked = state.chosenParams.some(cp => cp.label === displayLabel && cp.purpose === 'Testing');

                                var label = document.createElement('label');
                                label.className = 'pj-chip-select pj-chip-select--sm';
                                label.innerHTML = `
                                    <input type="checkbox" data-pj-predefined-check data-purpose="Testing" 
                                        data-test="${test.name}"
                                        data-name="${p.name}"
                                        data-unit="${p.unit || ''}"
                                        value="${displayLabel}" ${isChecked ? 'checked' : ''}>
                                    <div class="pj-chip-inner">
                                        <span class="pj-chip-icon"></span>
                                        <span class="pj-chip-label">${displayLabel}</span>
                                    </div>
                                `;
                                paramList.appendChild(label);
                            });
                            domainBody.appendChild(testGroup);
                        });

                        if (domainBody.children.length > 0) {
                            foundAnything = true;
                            // Open the first domain by default
                            if (hierarchyContainer.children.length === 0) {
                                domainGroup.classList.add('is-open');
                            }
                            hierarchyContainer.appendChild(domainGroup);
                        }
                    });
                }

                if (!foundAnything) {
                    var msg = category !== 'All'
                        ? `No parameters found in category "${category}".`
                        : `No parameters found for Tier ${tier} in category "${category}".`;
                    hierarchyContainer.innerHTML = `<div class="pj-empty-state" style="padding: 2rem 0;"><p>${msg}</p></div>`;
                }
            } catch (err) {
                console.error('Error loading sport config:', err);
                hierarchyContainer.innerHTML = '<div class="pj-note">Error loading sport configuration. Please check if the config file exists.</div>';
            }
        }

        container.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-pj-accordion-trigger]');
            if (trigger) {
                var group = trigger.closest('.pj-domain-group');
                var isOpen = group.classList.contains('is-open');

                // Close all others
                container.querySelectorAll('.pj-domain-group').forEach(g => g.classList.remove('is-open'));

                // Toggle the current one (if it wasn't open, open it)
                if (!isOpen) {
                    group.classList.add('is-open');
                }
                return;
            }
        });

        // The sport / tier / category dropdowns may have been removed when the
        // new mode-based UI is mounted. Bind only what is present.
        if (sportSelector) {
            sportSelector.addEventListener('change', function () {
                loadSportConfig(this.value).then(() => syncCheckboxes());
            });
        }
        if (tierSelector) {
            tierSelector.addEventListener('change', function () {
                loadSportConfig(sportSelector ? sportSelector.value : '').then(() => syncCheckboxes());
            });
        }
        if (categorySelector) {
            categorySelector.addEventListener('change', function () {
                loadSportConfig(sportSelector ? sportSelector.value : '').then(() => syncCheckboxes());
            });
        }

        // When sport_mode.js or global_mode.js renders new chips inside this
        // panel, re-apply the checked state from state.chosenParams.
        container.addEventListener('pj:params-rendered', function () {
            syncCheckboxes();
        });

        // Predefined Checkbox Click Handler
        container.addEventListener('change', function (e) {
            var chk = e.target.closest('[data-pj-predefined-check]');
            if (!chk) return;

            var label = chk.value;
            var purpose = chk.getAttribute('data-purpose');
            var type = chk.getAttribute('data-type') || 'number';
            var required = chk.getAttribute('data-required') === '1';
            var test = chk.getAttribute('data-test') || null;
            var unit = chk.getAttribute('data-unit') || '';
            var parameterId = chk.getAttribute('data-parameter-id') || '';
            var key = chk.getAttribute('data-key') || chk.getAttribute('data-name') || label;

            if (chk.checked) {
                if (!state.chosenParams.some(p => p.key === key && p.purpose === purpose)) {
                    state.chosenParams.push({
                        key: key,
                        label: label,
                        type: type,
                        purpose: purpose,
                        required: required,
                        test: test,
                        unit: unit,
                        parameter_id: parameterId
                    });
                }
            } else {
                state.chosenParams = state.chosenParams.filter(p => !(p.key === key && p.purpose === purpose));
            }
            updatePreview();
        });
        async function fetchStructure(projectId) {
            try {
                var resp = await fetch(`${endpoint}?action=get_project_structure&project_id=${projectId}`);
                var data = await resp.json();
                if (data.ok) {
                    state.projectStructure = data.structure;
                    renderLocationOptions();
                }
            } catch (err) { console.error('Error fetching structure:', err); }
        }

        function renderLocationOptions() {
            var locations = state.projectStructure.filter(s => s.level == 2);
            locationSelect.innerHTML = '<option value="">Select location...</option>';
            locations.forEach(l => {
                locationSelect.innerHTML += `<option value="${l.id}">${l.name}</option>`;
            });
            locationSelect.disabled = false;
            sportSelect.innerHTML = '<option value="">Select location first...</option>';
            sportSelect.disabled = true;
        }

        function renderSportOptions(parentId) {
            var sports = state.projectStructure.filter(s => s.level == 3 && s.parent_id == parentId);
            sportSelect.innerHTML = '<option value="">Select sport...</option>';
            sports.forEach(s => {
                sportSelect.innerHTML += `<option value="${s.id}">${s.name}</option>`;
            });
            sportSelect.disabled = false;
        }

        async function loadMapping(projectId, locationId, sportId) {
            try {
                // STRICT FETCH: Only load what is explicitly saved for this location/sport.
                // No falling back to project defaults here.
                var resp = await fetch(`${endpoint}?action=get_parameter_mapping&project_id=${projectId}&location_id=${locationId}&sport_id=${sportId}`);
                var data = await resp.json();

                if (data.ok && data.mapping) {
                    state.currentMapping = data.mapping;
                    var mappedData = JSON.parse(data.mapping.parameter_ids || '[]');

                    // Rebuild chosenParams with legacy support
                    state.chosenParams = mappedData.map(md => {
                        var key = (typeof md === 'object' && md !== null) ? md.key : null;
                        var label = (typeof md === 'object' && md !== null) ? md.label : md;

                        var global = key
                            ? state.globalParams.find(p => p.key === key)
                            : state.globalParams.find(p => p.label === label);

                        return {
                            key: global ? global.key : (key || label),
                            label: label,
                            type: (typeof md === 'object' && md !== null && md.type) ? md.type : (global ? global.type : 'text'),
                            purpose: (typeof md === 'object' && md !== null && md.purpose) ? md.purpose : (global ? global.purpose : 'Testing'),
                            required: (typeof md === 'object' && md !== null && md.required !== undefined) ? !!md.required : (global ? global.required : false),
                            test: global ? global.test : null,
                            unit: (typeof md === 'object' && md !== null && md.unit !== undefined) ? md.unit : (global && global.unit ? global.unit : ''),
                            parameter_id: (typeof md === 'object' && md !== null && md.parameter_id !== undefined) ? md.parameter_id : ((typeof md === 'object' && md !== null && md.id !== undefined) ? md.id : '')
                        };
                    });

                    // Sync registration mode
                    var mode = data.mapping.registration_mode || 'global';
                    var radio = container.querySelector(`input[name="registration_mode"][value="${mode}"]`);
                    if (radio) radio.checked = true;

                    saveMappingBtn.hidden = false;
                } else {
                    // Fresh Setup for this context
                    state.currentMapping = null;
                    state.chosenParams = [];
                    saveMappingBtn.hidden = false;

                    var radioGlobal = container.querySelector('input[name="registration_mode"][value="global"]');
                    if (radioGlobal) radioGlobal.checked = true;
                }

                syncCheckboxes();
                updatePreview();
            } catch (err) { console.error('Error loading mapping:', err); }
        }

        function updatePreview() {
            var dynamicBody = container.querySelector('#pj-dynamic-config-body');
            if (!dynamicBody) return;

            var registrationParams = state.chosenParams.filter(p => p.purpose === 'Registration');
            var hasRegParams = registrationParams.length > 0;
            var hasParams = state.chosenParams.length > 0;

            if (!hasParams) {
                dynamicBody.innerHTML = '<tr><td colspan="5" class="pj-empty-state" style="padding: 2rem;"><p>No parameters selected yet.</p></td></tr>';
            } else {
                dynamicBody.innerHTML = '';
                state.chosenParams.forEach((param, idx) => {
                    var row = document.createElement('tr');
                    row.innerHTML = `
                        <td><input type="text" class="pj-input pj-input--sm pj-param-label" value="${param.label}" data-index="${idx}"></td>
                        <td>
                            <select class="pj-input pj-input--sm pj-param-type" data-index="${idx}">
                                <option value="number" ${param.type === 'number' ? 'selected' : ''}>Number</option>
                                <option value="text" ${param.type === 'text' ? 'selected' : ''}>Text</option>
                                <option value="select" ${param.type === 'select' ? 'selected' : ''}>Select</option>
                                <option value="date" ${param.type === 'date' ? 'selected' : ''}>Date</option>
                                <option value="textarea" ${param.type === 'textarea' ? 'selected' : ''}>Textarea</option>
                            </select>
                        </td>
                        <td>
                            <select class="pj-input pj-input--sm pj-param-purpose" data-index="${idx}">
                                <option value="Testing" ${param.purpose === 'Testing' ? 'selected' : ''}>Testing</option>
                                <option value="Registration" ${param.purpose === 'Registration' ? 'selected' : ''}>Registration</option>
                            </select>
                        </td>
                        <td style="text-align: center;"><input type="checkbox" class="pj-param-required" ${param.required ? 'checked' : ''} data-index="${idx}"></td>
                        <td style="text-align: right;"><button type="button" class="pj-btn pj-btn--sm pj-btn--danger pj-btn--icon pj-param-remove" data-index="${idx}">✕</button></td>
                    `;
                    dynamicBody.appendChild(row);
                });
            }

            if (generateBtn) {
                generateBtn.hidden = !hasRegParams;
                generateBtn.disabled = !hasRegParams;
            }

            if (hasRegParams) {
                var projectId = projectSelect.value;
                var projectCode = projectSelect.selectedOptions[0].getAttribute('data-code');
                var baseUrl = window.location.origin + window.location.pathname.split('/').slice(0, -1).join('/') + '/project_module';
                // One project = one master registration link (no location/sport in URL).
                var regUrl = `${baseUrl}/register_athlete.php?project_code=${encodeURIComponent(projectCode)}`;

                container.querySelector('#pj-final-registration-url').value = regUrl;
                container.querySelector('#pj-test-link-btn').href = regUrl;
                linkArea.hidden = false;
            } else {
                linkArea.hidden = true;
            }
        }

        // Live Sync for Active Configuration Table
        container.addEventListener('input', function (e) {
            var target = e.target;
            var idx = target.getAttribute('data-index');
            if (idx === null || !state.chosenParams[idx]) return;

            if (target.classList.contains('pj-param-label')) {
                state.chosenParams[idx].label = target.value;
            }
        });

        container.addEventListener('change', function (e) {
            var target = e.target;
            var idx = target.getAttribute('data-index');
            if (idx === null || !state.chosenParams[idx]) return;

            if (target.classList.contains('pj-param-type')) {
                state.chosenParams[idx].type = target.value;
            } else if (target.classList.contains('pj-param-purpose')) {
                state.chosenParams[idx].purpose = target.value;
            } else if (target.classList.contains('pj-param-required')) {
                state.chosenParams[idx].required = target.checked;
            }
            updatePreview();
        });

        projectSelect.addEventListener('change', function () {
            var pid = this.value;
            if (pid) {
                fetchStructure(pid);
                fetch(`${endpoint}?action=get_project_config&project_id=${pid}`)
                    .then(r => r.json()).then(data => {
                        if (data.ok) {
                            state.globalParams = data.config || [];
                            // ONLY show global params if NO location and NO sport is selected.
                            if (!locationSelect.value && !sportSelect.value) {
                                state.chosenParams = [...state.globalParams];
                                syncCheckboxes();
                                updatePreview();
                            }
                        }
                    });
            } else {
                locationSelect.disabled = true;
                sportSelect.disabled = true;
                state.chosenParams = [];
                updatePreview();
            }
        });

        locationSelect.addEventListener('change', function () {
            // Immediate Reset to prevent leakage between locations
            state.chosenParams = [];
            syncCheckboxes();
            updatePreview();

            if (this.value) {
                renderSportOptions(this.value);
            } else {
                sportSelect.innerHTML = '<option value="">(Optional) Select sport...</option>';
                sportSelect.disabled = false;
            }

            if (projectSelect.value) {
                loadMapping(projectSelect.value, locationSelect.value || 0, sportSelect.value || 0);
            }
        });

        sportSelect.addEventListener('change', function () {
            // Immediate Reset to prevent leakage
            state.chosenParams = [];
            syncCheckboxes();
            updatePreview();

            if (projectSelect.value) {
                loadMapping(projectSelect.value, locationSelect.value || 0, this.value || 0);
            }
        });

        container.addEventListener('click', async function (e) {
            var saveMappingBtn = e.target.closest('#pj-save-mapping-btn');
            var generateSaveBtn = e.target.closest('#pj-generate-save-btn');
            var removeBtn = e.target.closest('.pj-param-remove');

            if (removeBtn) {
                var idx = removeBtn.getAttribute('data-index');
                if (idx !== null && state.chosenParams[idx]) {
                    state.chosenParams.splice(idx, 1);
                    syncCheckboxes();
                    updatePreview();
                }
                return;
            }

            if (saveMappingBtn || generateSaveBtn) {
                if (!projectSelect.value) { alert('Please select a project.'); return; }

                var payload = new FormData();
                payload.append('action', 'save_parameter_mapping');
                payload.append('project_id', projectSelect.value);
                payload.append('location_id', locationSelect.value || '0');
                payload.append('sport_id', sportSelect.value || '0');
                payload.append('parameter_ids', JSON.stringify(state.chosenParams.map(p => ({
                    key: p.key,
                    label: p.label,
                    type: p.type,
                    purpose: p.purpose,
                    required: p.required,
                    unit: p.unit || '',
                    parameter_id: p.parameter_id || ''
                }))));

                var modeInput = container.querySelector('input[name="registration_mode"]:checked');
                payload.append('registration_mode', modeInput ? modeInput.value : 'global');

                try {
                    var resp = await fetch(endpoint, { method: 'POST', body: payload });
                    var data = await resp.json();
                    if (data.ok) {
                        alert(generateSaveBtn ? 'Link generated and mapping saved successfully!' : 'Mapping saved successfully.');
                        if (generateSaveBtn) updatePreview(); // Ensure link area is visible
                    } else {
                        alert('Error: ' + (data.message || 'Unknown error'));
                    }
                } catch (err) { console.error('Error saving mapping:', err); }
            }
        });
    }

    function bindDataEntryTab(container) {
        if (!container || container.dataset.pjBound === '1') return;
        container.dataset.pjBound = '1';

        var projectSelect = container.querySelector('#pj-entry-project-selector');
        var locationSelect = container.querySelector('#pj-entry-location-selector');
        var sportSelect = container.querySelector('#pj-entry-sport-selector');
        var athleteSelect = container.querySelector('#pj-entry-athlete-selector');
        var athleteSearch = container.querySelector('#pj-entry-athlete-search');
        var searchResults = container.querySelector('#pj-entry-search-results');
        var formContainer = container.querySelector('#pj-entry-form-container');
        var resultsTable = container.querySelector('#pj-de-results-table');
        var refreshResultsBtn = container.querySelector('#pj-de-refresh-results');
        var exportProjectLink = container.querySelector('#pj-de-export-project');
        var exportContextLink = container.querySelector('#pj-de-export-context');
        // IMPORTANT: this module can be hosted from non-/project_module pages (e.g. specialist_dashboard.php).
        // Derive the correct /project_module base from the loaded script URL.
        function projectModuleBaseUrl() {
            try {
                var script = document.querySelector('script[src*="project_scripts.js"]');
                var src = script ? script.src : '';
                if (!src) return '';
                var u = new URL(src, window.location.origin);
                return u.origin + u.pathname.replace(/\/project_scripts\.js.*$/i, '');
            } catch (e) {
                return '';
            }
        }
        var endpoint = (projectModuleBaseUrl() || '') + '/pl_handler.php';

        var state = { structure: [], athletes: [], searchAthletes: [], resultsByKey: {}, currentAthleteId: '' };


        async function fetchStructure(pid) {
            var r = await fetch(`${endpoint}?action=get_project_structure&project_id=${pid}`);
            if (!r.ok) throw new Error('Failed to load structure');
            var d = await r.json();
            if (d.ok) {
                state.structure = d.structure;
                var locs = state.structure.filter(s => s.level == 2);
                locationSelect.innerHTML = '<option value="">(Optional) All locations</option>';
                locs.forEach(l => locationSelect.innerHTML += `<option value="${l.id}">${l.name}</option>`);
                locationSelect.disabled = false;

                // Sport selector becomes optional too; it will be populated on location selection.
                sportSelect.innerHTML = '<option value="">(Optional) All sports</option>';
                sportSelect.disabled = false;
            }
        }

        function rebuildAthleteSelectOptions() {
            athleteSelect.innerHTML = '<option value="">Select athlete...</option>';
            state.athletes.forEach(function (a) {
                athleteSelect.innerHTML += `<option value="${a.id}">${a.athlete_name} (${a.athlete_id_code || '—'})</option>`;
            });
            athleteSelect.disabled = false;
        }

        function mergeAthleteIntoStateIfMissing(row) {
            if (!row || row.id === undefined || row.id === null) return;
            var id = String(row.id);
            var exists = state.athletes.some(function (a) { return String(a.id) === id; });
            if (!exists) {
                state.athletes = state.athletes.concat([row]);
            }
        }

        async function fetchRegisteredAthletes(pid, lid, sid, mergeAthleteRow) {
            var r = await fetch(`${endpoint}?action=get_registered_athletes&project_id=${pid}&location_id=${lid || 0}&sport_id=${sid || 0}`);
            var d = await r.json();
            if (d.ok) {
                state.athletes = d.athletes || [];
                if (mergeAthleteRow) {
                    mergeAthleteIntoStateIfMissing(mergeAthleteRow);
                }
                rebuildAthleteSelectOptions();
            }
        }

        async function loadEntryWorkspace(athleteId) {
            if (!athleteId) return;

            var pid = projectSelect.value;
            var lid = locationSelect.value || 0;
            var sid = sportSelect.value || 0;

            // IMMEDIATE RESET: Prevent stale data from previous athlete during async load
            formContainer.innerHTML = '<div class="pj-loading" style="padding: 3rem 2rem;"><p>Loading athlete registration & testing history...</p></div>';

            // Generate a fresh request ID to invalidate any previous async loads that might finish later
            var currentLoadReq = Date.now();
            state.activeLoadReq = currentLoadReq;

            state.currentAthleteId = String(athleteId);
            state.resultsByKey = {};

            // Keep dropdown synced to the athlete whose form is loaded.
            if (athleteSelect && state.currentAthleteId) {
                athleteSelect.value = state.currentAthleteId;
            }

            var athlete = state.athletes.find(a => String(a.id) === String(athleteId));
            if (!athlete) {
                formContainer.innerHTML = '<div class="pj-alert pj-alert--danger">Athlete record not found in current context.</div>';
                return;
            }

            // Pull full registration payload/details
            var regResp = await fetch(`${endpoint}?action=get_athlete_registration&athlete_id=${athleteId}`);
            var regData = await regResp.json();
            if (state.activeLoadReq !== currentLoadReq) return;

            if (!regData.ok || !regData.athlete || String(regData.athlete.id) !== String(athleteId)) {
                formContainer.innerHTML = '<div class="pj-alert pj-alert--danger">Could not load this athlete record (ID mismatch). Pick the athlete again from search or the dropdown.</div>';
                return;
            }

            var payload = regData.athlete.captured_payload
                ? (typeof regData.athlete.captured_payload === 'string' ? JSON.parse(regData.athlete.captured_payload || '{}') : regData.athlete.captured_payload)
                : {};

            // Effective mapping for this context
            var mappingResp = await fetch(`${endpoint}?action=get_parameter_mapping_effective&project_id=${pid}&location_id=${lid}&sport_id=${sid}`);
            var mappingData = await mappingResp.json();
            var targetMapping = null;
            if (mappingData.ok && mappingData.mapping) {
                try { targetMapping = JSON.parse(mappingData.mapping.parameter_ids || '[]'); } catch (e) { targetMapping = null; }
            }

            // Existing saved testing results (edit support)
            var resResp = await fetch(`${endpoint}?action=get_athlete_testing_results&athlete_id=${athleteId}`);
            if (state.activeLoadReq !== currentLoadReq) return; // Stale request, another athlete was selected

            var resData = await resResp.json();
            if (state.activeLoadReq !== currentLoadReq) return;

            state.resultsByKey = {};
            if (resData.ok && Array.isArray(resData.results)) {
                resData.results.forEach(r => { state.resultsByKey[String(r.parameter_key)] = r.parameter_value; });
            }

            // Build testing + registration params from mapping JSON (preferred), falling back to project config.
            var testingParams = [];
            var regParams = null; // null means no specific mapping, show all
            if (targetMapping && targetMapping.length > 0 && typeof targetMapping[0] === 'object') {
                regParams = [];
                targetMapping.forEach(tm => {
                    if (tm && tm.purpose === 'Testing') {
                        testingParams.push({
                            key: tm.key || tm.label,
                            label: tm.label || tm.key,
                            type: tm.type || 'text',
                            unit: tm.unit || '',
                            parameter_id: tm.parameter_id || tm.id || ''
                        });
                    } else if (tm && tm.purpose === 'Registration') {
                        regParams.push(tm.key || tm.label);
                    }
                });
            } else {
                // Fallback: use project config metadata (older installs)
                var r = await fetch(`${endpoint}?action=get_project_config&project_id=${pid}`);
                var d = await r.json();
                if (d.ok) {
                    var allParams = d.config || [];
                    testingParams = allParams.filter(p => p.purpose === 'Testing').map(p => ({
                        key: p.key || p.label,
                        label: p.label,
                        type: p.type || 'text',
                        unit: p.unit || '',
                        parameter_id: p.parameter_id || p.id || ''
                    }));
                    regParams = allParams.filter(p => p.purpose === 'Registration').map(p => p.key || p.label);
                }
            }

            renderEntryForm({
                athlete: athlete,
                registration: payload || {},
                params: testingParams,
                regFilter: regParams
            });
        }


        function renderEntryForm(ctx) {
            var params = ctx.params || [];
            var athlete = ctx.athlete;
            var reg = ctx.registration || {};
            var regFilter = ctx.regFilter; // Array of keys to show, or null for all

            var athleteName = athlete.athlete_name || 'Athlete';
            var headerHtml = `
                <div style="margin-bottom:12px; display:flex; align-items:center; gap:12px;">
                    <div style="font-size:1.4rem; font-weight:800; color:#1e293b;">${athleteName}</div>
                    <span class="pj-badge">${athlete.athlete_id_code || 'No ID'}</span>
                </div>
            `;

            var regPairs = [];
            var keysToRender = new Set();

            if (regFilter && regFilter.length > 0) {
                regFilter.forEach(k => keysToRender.add(k));
            } else {
                // If no specific mapping filter, show anything already in reg
                Object.keys(reg || {}).forEach(k => keysToRender.add(k));
            }

            keysToRender.forEach(k => {
                var v = reg[k] !== undefined ? reg[k] : '';
                var vs = String(v).trim();

                // REDUNDANCY FIX: Don't show full name in reg details if it matches the header name
                if (k.toLowerCase().includes('name') && vs === athleteName) return;

                // Humanize key for display if it's a slug
                var label = k.replace(/reg__/g, '').replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());

                regPairs.push({ key: k, label: label, value: vs });
            });

            var regHtml = regPairs.length
                ? `<div class="pj-de-card" id="pj-de-reg-edit-card" style="margin-top:12px;">
                        <div class="pj-de-card__head">Registration Details (Editable)</div>
                        <div class="pj-de-card__body">
                            <div class="pj-de-formgrid">
                                ${regPairs.map(p => `
                                    <label class="pj-de-field">
                                        <span>${p.label}</span>
                                        <input type="text" class="pj-input" value="${escapeHtml(p.value)}" data-reg-key="${p.key}">
                                    </label>
                                `).join('')}
                            </div>
                        </div>
                   </div>`
                : '';

            if (!params || params.length === 0) {
                formContainer.innerHTML = headerHtml + regHtml + '<div class="pj-empty">No testing parameters mapped for this context.</div>';
                return;
            }

            var html = headerHtml + regHtml;
            html += '<div class="pj-de-grid" style="margin-top:12px;">';
            // Span full width so inputs can lay out horizontally.
            html += '<div class="pj-de-card" style="grid-column: 1 / -1;"><div class="pj-de-card__head">Testing Inputs</div><div class="pj-de-card__body">';
            // Explicitly bind the athlete identity to this specific form instance
            html += `<form class="pj-form" id="pj-test-data-form" data-athlete-id="${athlete.id}" data-athlete-code="${escapeHtml(String(athlete.athlete_id_code || '').trim())}" style="margin:0;">`;
            html += '<div class="pj-de-formgrid">';

            params.forEach(p => {
                var key = String(p.key || p.label || '').trim();
                if (!key) return;
                var label = String(p.label || key);
                var inputType = (p.type === 'number' || p.type === 'decimal') ? 'number' : 'text';
                var existing = state.resultsByKey[key] !== undefined ? state.resultsByKey[key] : '';
                var unit = String(p.unit || '');
                var parameterId = String(p.parameter_id || '');
                html += `
                    <label class="pj-de-field">
                        <span>${label}</span>
                        <input type="${inputType}" class="pj-input" placeholder="${label}" data-param-key="${escapeHtml(key)}" data-param-label="${escapeHtml(label)}"
                            data-param-type="${escapeHtml(String(p.type || 'text'))}" data-param-unit="${escapeHtml(unit)}" data-parameter-id="${escapeHtml(parameterId)}"
                            ${inputType === 'number' ? 'step="any"' : ''}
                            value="${String(existing || '').replace(/"/g, '&quot;')}">
                    </label>
                `;
            });

            html += '</div>';
            html += '<div class="pj-de-actions">';
            html += '<button type="button" class="pj-btn pj-btn--secondary pj-btn--sm" id="pj-test-reset-btn">Reset</button>';
            html += '<button type="submit" class="pj-btn pj-btn--primary">Save Testing Results</button>';
            html += '</div>';
            html += '</form></div></div></div>';
            formContainer.innerHTML = html;

            var boundAthleteId = String(athlete.id);
            formContainer.querySelector('form').addEventListener('submit', async function (e) {
                e.preventDefault();
                var currentFormAthleteId = e.currentTarget.dataset.athleteId;

                if (!currentFormAthleteId || currentFormAthleteId !== boundAthleteId) {
                    alert('CRITICAL ERROR: Form identity mismatch. Please reload the athlete.');
                    return;
                }

                if (String(state.currentAthleteId) !== boundAthleteId) {
                    alert('CRITICAL ERROR: Active state mismatch. Please reload the athlete.');
                    return;
                }

                if (athleteSelect && athleteSelect.value && String(athleteSelect.value) !== boundAthleteId) {
                    // Hard guard: prevent saving to a different athlete than the one currently shown.
                    alert('Athlete selection changed in dropdown. Please re-open the correct athlete before saving.');
                    return;
                }
                var results = {};
                var labels = {};
                var paramsMeta = [];
                formContainer.querySelectorAll('[data-param-key]').forEach(function (el) {
                    var k = el.getAttribute('data-param-key');
                    var l = el.getAttribute('data-param-label') || k;
                    results[k] = el.value;
                    labels[k] = l;
                    paramsMeta.push({
                        key: k,
                        label: l,
                        type: el.getAttribute('data-param-type') || 'text',
                        unit: el.getAttribute('data-param-unit') || '',
                        parameter_id: el.getAttribute('data-parameter-id') || ''
                    });
                });

                var registration = {};
                formContainer.querySelectorAll('[data-reg-key]').forEach(function (el) {
                    var k = el.getAttribute('data-reg-key');
                    registration[k] = el.value;
                });

                var payload = new FormData();
                payload.append('action', 'save_athlete_testing_results');
                payload.append('athlete_id', boundAthleteId);
                var expectedCode = (e.currentTarget.getAttribute('data-athlete-code') || '').trim();
                if (expectedCode) {
                    payload.append('expected_athlete_id_code', expectedCode);
                }

                payload.append('project_id', projectSelect.value);
                payload.append('location_id', locationSelect.value || '0');
                payload.append('sport_id', sportSelect.value || '0');
                payload.append('results_json', JSON.stringify(results));
                payload.append('labels_json', JSON.stringify(labels));
                payload.append('params_json', JSON.stringify(paramsMeta));
                payload.append('registration_json', JSON.stringify(registration));

                var resp = await fetch(endpoint, { method: 'POST', body: payload });
                var res = await resp.json();
                if (res.ok) {
                    // Reactive refresh: Re-fetch saved testing results for current context
                    await loadSavedResults();
                    // Clear active form context
                    athleteSelect.value = '';
                    state.currentAthleteId = '';
                    state.resultsByKey = {};
                    formContainer.innerHTML = '<div class="pj-empty-state" style="padding: 4rem 2rem;"><h4>Data Saved</h4><p>The results for the athlete have been persisted. Select another athlete to continue.</p></div>';
                } else {
                    alert('Error: ' + (res.message || 'Unable to save'));
                }
            });

            var resetBtn = formContainer.querySelector('#pj-test-reset-btn');
            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    formContainer.querySelectorAll('[data-param-key]').forEach(function (el) {
                        var k = el.getAttribute('data-param-key');
                        el.value = state.resultsByKey[k] !== undefined ? state.resultsByKey[k] : '';
                    });
                });
            }
        }

        function exportUrl(projectId, locationId, sportId) {
            var url = `${endpoint}?action=export_testing_results_csv&project_id=${projectId}`;
            if (locationId) url += `&location_id=${locationId}`;
            if (sportId) url += `&sport_id=${sportId}`;
            return url;
        }

        function renderSavedResultsTable(payload) {
            if (!resultsTable) return;
            var thead = resultsTable.querySelector('thead');
            var tbody = resultsTable.querySelector('tbody');
            if (!thead || !tbody) return;

            if (!payload || !payload.ok) {
                thead.innerHTML = '';
                tbody.innerHTML = '<tr><td class="pj-empty">Unable to load results.</td></tr>';
                return;
            }

            var cols = payload.columns || [];
            var params = payload.params || [];
            var rows = payload.rows || [];

            thead.innerHTML = '<tr>' + cols.concat(params).map(c => `<th>${c.label}</th>`).join('') + '</tr>';
            if (!rows.length) {
                tbody.innerHTML = '<tr><td colspan="' + (cols.length + params.length) + '" class="pj-empty">No saved testing results yet.</td></tr>';
                return;
            }

            tbody.innerHTML = rows.slice(0, 100).map(r => {
                var baseTds = cols.map(c => {
                    var val = (String(c.key || '').startsWith('reg__') && r.registration)
                        ? r.registration[String(c.key).slice(5)]
                        : r[c.key];
                    return `<td>${val ? String(val) : ''}</td>`;
                }).join('');
                var paramTds = params.map(p => {
                    var v = (r.values && r.values[p.key] !== undefined) ? r.values[p.key] : '';
                    return `<td>${v === null || v === undefined ? '' : String(v)}</td>`;
                }).join('');
                return `<tr>${baseTds}${paramTds}</tr>`;
            }).join('');
        }

        async function loadSavedResults() {
            if (!resultsTable) return;
            var pid = projectSelect.value;
            if (!pid) return;
            var lid = locationSelect.value || 0;
            var sid = sportSelect.value || 0;
            try {
                var r = await fetch(`${endpoint}?action=get_testing_results&project_id=${pid}&location_id=${lid}&sport_id=${sid}`);
                var d = await r.json();
                renderSavedResultsTable(d);
            } catch (e) {
                renderSavedResultsTable({ ok: false });
            }

            if (exportProjectLink) exportProjectLink.href = exportUrl(pid, 0, 0);
            if (exportContextLink) exportContextLink.href = exportUrl(pid, lid, sid);
        }

        async function reloadAthletesAndParams(options) {
            options = options || {};
            var clearForm = options.clearForm !== false;
            var pid = projectSelect.value;
            if (!pid) return;
            if (clearForm) {
                state.currentAthleteId = '';
                formContainer.innerHTML = '<div class="pj-empty-state" style="padding: 3rem 2rem;"><p>Select an athlete to load registration + mapped testing parameters.</p></div>';
            }
            await fetchRegisteredAthletes(pid, locationSelect.value || 0, sportSelect.value || 0, options.mergeAthleteRow || null);
            await loadSavedResults();
        }


        projectSelect.addEventListener('change', async function () {
            if (!this.value) return;
            athleteSelect.disabled = true;
            athleteSelect.innerHTML = '<option value="">Select athlete...</option>';
            if (athleteSearch) athleteSearch.value = '';
            if (searchResults) searchResults.style.display = 'none';
            await fetchStructure(this.value);
            await reloadAthletesAndParams();
        });
        locationSelect.addEventListener('change', function () {
            var lid = this.value;
            var sports = lid ? state.structure.filter(s => s.level == 3 && s.parent_id == lid) : [];
            sportSelect.innerHTML = '<option value="">(Optional) All sports</option>';
            sports.forEach(s => sportSelect.innerHTML += `<option value="${s.id}">${s.name}</option>`);
            sportSelect.disabled = false;
            reloadAthletesAndParams();
        });
        sportSelect.addEventListener('change', function () { reloadAthletesAndParams(); });
        athleteSelect.addEventListener('change', function () {
            if (this.value) {
                loadEntryWorkspace(this.value);
            } else {
                state.currentAthleteId = '';
                state.resultsByKey = {};
                formContainer.innerHTML = '<div class="pj-empty-state" style="padding: 3rem 2rem;"><p>Select an athlete to load registration + mapped testing parameters.</p></div>';
            }
        });

        // Search athletes (ID or name) within project and jump to entry.
        if (athleteSearch && searchResults) {
            var searchTimer = null;
            athleteSearch.addEventListener('input', function () {
                var q = String(athleteSearch.value || '').trim();
                if (searchTimer) window.clearTimeout(searchTimer);
                if (!projectSelect.value || q.length < 2) {
                    searchResults.style.display = 'none';
                    searchResults.innerHTML = '';
                    return;
                }
                searchTimer = window.setTimeout(async function () {
                    try {
                        var r = await fetch(`${endpoint}?action=search_registered_athletes&project_id=${projectSelect.value}&q=${encodeURIComponent(q)}`);
                        var d = await r.json();
                        var list = (d.ok && Array.isArray(d.athletes)) ? d.athletes : [];
                        state.searchAthletes = list;
                        if (!list.length) {
                            searchResults.style.display = 'block';
                            searchResults.innerHTML = '<div class="pj-empty" style="padding:0.5rem;">No matches</div>';
                            return;
                        }
                        searchResults.style.display = 'block';
                        searchResults.classList.add('pj-de-search-results');
                        searchResults.innerHTML = list.map(a => `
                            <button type="button" class="pj-btn pj-btn--ghost pj-btn--sm" style="width:100%; justify-content:flex-start; margin-bottom:0.35rem;"
                                data-athlete-id="${a.id}" data-location-id="${a.location_id || 0}" data-sport-id="${a.sport_id || 0}">
                                <strong style="min-width:90px;">${a.athlete_id_code || '—'}</strong>
                                <span style="margin-left:0.5rem;">${a.athlete_name}</span>
                            </button>
                        `).join('');
                    } catch (e) {
                        state.searchAthletes = [];
                        searchResults.style.display = 'none';
                        searchResults.innerHTML = '';
                    }
                }, 250);
            });

            searchResults.addEventListener('click', async function (e) {
                var btn = e.target.closest('[data-athlete-id]');
                if (!btn) return;
                var aid = btn.getAttribute('data-athlete-id');
                var lid = btn.getAttribute('data-location-id') || '0';
                var sid = btn.getAttribute('data-sport-id') || '0';

                var selected = (state.searchAthletes || []).find(function (a) { return String(a.id) === String(aid); });
                if (!selected) return;

                searchResults.style.display = 'none';
                searchResults.innerHTML = '';

                // Align filters WITHOUT dispatching change — that raced reloadAthletesAndParams vs loadEntryWorkspace and caused wrong-athlete saves.
                if (locationSelect && lid && lid !== '0') {
                    locationSelect.value = lid;
                    var lidNum = parseInt(lid, 10);
                    var sports = state.structure.filter(function (s) {
                        return s.level == 3 && String(s.parent_id) === String(lidNum);
                    });
                    sportSelect.innerHTML = '<option value="">(Optional) All sports</option>';
                    sports.forEach(function (s) {
                        sportSelect.innerHTML += `<option value="${s.id}">${s.name}</option>`;
                    });
                    sportSelect.disabled = false;
                }
                if (sportSelect && sid && sid !== '0') {
                    sportSelect.value = sid;
                }

                await reloadAthletesAndParams({
                    clearForm: true,
                    mergeAthleteRow: selected
                });

                athleteSelect.value = String(aid);
                await loadEntryWorkspace(aid);
            });
        }

        if (refreshResultsBtn) {
            refreshResultsBtn.addEventListener('click', function () {
                loadSavedResults();
            });
        }

        // If the project is already selected when the tab opens,
        // hydrate structure/athletes immediately.
        if (projectSelect && projectSelect.value) {
            projectSelect.dispatchEvent(new Event('change'));
        }
    }

    function bindResourcesTab(container) {
        if (!container || container.dataset.pjBound === '1') return;
        container.dataset.pjBound = '1';

        var projectSelect = container.querySelector('select[name="project_id"]');
        var specialistBudget = container.querySelector('input[name="specialist_budget"]');
        var internBudget = container.querySelector('input[name="intern_budget"]');
        var selectionsContainer = container.querySelector('#pj-specialist-selections-container');
        var dropdownsWrap = container.querySelector('#pj-specialist-dropdowns');
        var sourceSelect = container.querySelector('#pj-specialist-source');
        var form = container.querySelector('form');
        var endpoint = form ? form.getAttribute('data-endpoint') : 'pl_handler.php';

        var currentSpecialistIds = [];

        function renderDropdowns() {
            var count = parseInt(specialistBudget.value, 10) || 0;
            if (count <= 0) {
                selectionsContainer.style.display = 'none';
                dropdownsWrap.innerHTML = '';
                return;
            }

            selectionsContainer.style.display = 'block';
            dropdownsWrap.innerHTML = '';

            for (var i = 0; i < count; i++) {
                var label = document.createElement('label');
                label.innerHTML = `<span>Specialist ${i + 1}</span>`;
                var select = sourceSelect.cloneNode(true);
                select.removeAttribute('id');
                select.removeAttribute('hidden');
                select.name = 'specialist_ids[]';
                select.classList.add('pj-input');
                select.required = true;

                if (currentSpecialistIds[i]) {
                    select.value = currentSpecialistIds[i];
                }

                label.appendChild(select);
                dropdownsWrap.appendChild(label);
            }
        }

        specialistBudget.addEventListener('input', function () {
            // Preserve current selections if possible
            var selects = dropdownsWrap.querySelectorAll('select');
            currentSpecialistIds = Array.prototype.map.call(selects, s => s.value);
            renderDropdowns();
        });

        projectSelect.addEventListener('change', async function () {
            var projectId = projectSelect.value;
            if (!projectId) {
                specialistBudget.value = '';
                internBudget.value = '';
                currentSpecialistIds = [];
                renderDropdowns();
                return;
            }

            try {
                var resp = await fetch(endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + 'action=get_project_resources&project_id=' + projectId);
                var data = await resp.json();
                if (data.ok) {
                    specialistBudget.value = data.specialist_budget || 0;
                    internBudget.value = data.intern_budget || 0;
                    currentSpecialistIds = data.specialist_ids || [];
                    renderDropdowns();
                }
            } catch (err) {
                console.error('Error fetching project resources:', err);
            }
        });

        if (projectSelect.value) {
            projectSelect.dispatchEvent(new Event('change'));
        }
    }

    function initInteractive(scope) {
        var root = scope || document;
        root.querySelectorAll('[data-pj-row-builder]').forEach(bindRowBuilder);
        root.querySelectorAll('[data-pj-structure-snapshot]').forEach(bindPmStructureSnapshot);
        root.querySelectorAll('[data-pj-pl-overview]').forEach(bindPLOverview);
        root.querySelectorAll('[data-pj-param-rows]').forEach(function (el) {
            bindParamBuilder(el.closest('form') || el.parentElement);
        });
        root.querySelectorAll('.pj-shell').forEach(bindUserFilter);
        root.querySelectorAll('[data-pj-tabs]').forEach(bindTabs);
        root.querySelectorAll('[data-pj-tabs]').forEach(bindTableSearch);
        root.querySelectorAll('#pj-pl-parameters').forEach(bindPLParameters);
        root.querySelectorAll('#pj-pl-resources').forEach(bindResourcesTab);
        root.querySelectorAll('#pj-pl-data-entry').forEach(bindDataEntryTab);
    }

    document.addEventListener('submit', function (event) {
        var form = event.target.closest('[data-pj-form]');
        if (!form) return;
        event.preventDefault();
        handleSubmit(form);
    });

    document.addEventListener('DOMContentLoaded', function () {
        initInteractive(document);
    });

    document.addEventListener('click', function () {
        initInteractive(document);
    });
})();
