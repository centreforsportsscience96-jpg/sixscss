(function () {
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

        var typeInput = container.querySelector('[data-pj-structure-type-input]');
        var bulkBtn = container.querySelector('#pj-bulk-sports-btn');
        var bulkContainer = container.querySelector('#pj-bulk-sports-container');
        var currentHostelRow = null;
        var endpoint = 'pl_handler.php';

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
                fetch(`${endpoint}?action=get_structure_mapping&project_id=${pid}`)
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
            var tier = parseInt(tierSelector.value, 10);
            var category = categorySelector ? categorySelector.value : 'All';

            if (!sport) {
                hierarchyContainer.innerHTML = '<div class="pj-empty-state" style="padding: 2rem 0;"><p>Select a sport to load parameters.</p></div>';
                return;
            }

            try {
                var configUrl = '/project_module/config/' + sport + '.json';

                var resp = await fetch(configUrl);
                if (!resp.ok) throw new Error('Config file not found: ' + configUrl);
                var data = await resp.json();

                console.log(`[SportConfig] Loaded ${sport}:`, data);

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

        sportSelector.addEventListener('change', function () {
            loadSportConfig(this.value).then(() => syncCheckboxes());
        });

        tierSelector.addEventListener('change', function () {
            loadSportConfig(sportSelector.value).then(() => syncCheckboxes());
        });

        categorySelector.addEventListener('change', function () {
            loadSportConfig(sportSelector.value).then(() => syncCheckboxes());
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
            var key = chk.getAttribute('data-key') || chk.getAttribute('data-name') || label;

            if (chk.checked) {
                if (!state.chosenParams.some(p => p.key === key && p.purpose === purpose)) {
                    state.chosenParams.push({
                        key: key,
                        label: label,
                        type: type,
                        purpose: purpose,
                        required: required,
                        test: test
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
                var resp = await fetch(`${endpoint}?action=get_parameter_mapping_effective&project_id=${projectId}&location_id=${locationId}&sport_id=${sportId}`);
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
                            type: global ? global.type : 'text',
                            purpose: global ? global.purpose : 'Testing',
                            required: global ? global.required : false,
                            test: global ? global.test : null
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
                            // If no location/sport selected, show global
                            if (!locationSelect.value || !sportSelect.value) {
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
            if (projectSelect.value) loadMapping(projectSelect.value, locationSelect.value || 0, this.value || 0);
        });

        container.addEventListener('click', async function (e) {
            var saveMappingBtn = e.target.closest('#pj-save-mapping-btn');
            var generateSaveBtn = e.target.closest('#pj-generate-save-btn');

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
                    required: p.required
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
        var formContainer = container.querySelector('#pj-entry-form-container');
        var endpoint = 'pl_handler.php';

        var state = { structure: [], athletes: [], parameters: [] };

        async function fetchStructure(pid) {
            var r = await fetch(`${endpoint}?action=get_project_structure&project_id=${pid}`);
            var d = await r.json();
            if (d.ok) {
                state.structure = d.structure;
                var locs = state.structure.filter(s => s.level == 2);
                locationSelect.innerHTML = '<option value="">Select location...</option>';
                locs.forEach(l => locationSelect.innerHTML += `<option value="${l.id}">${l.name}</option>`);
                locationSelect.disabled = false;
            }
        }

        async function fetchAthletes(pid, lid, sid) {
            var r = await fetch(`${endpoint}?action=get_mapped_athletes&project_id=${pid}&location_id=${lid}&sport_id=${sid}`);
            var d = await r.json();
            if (d.ok) {
                state.athletes = d.athletes;
                athleteSelect.innerHTML = '<option value="">Select athlete...</option>';
                state.athletes.forEach(a => athleteSelect.innerHTML += `<option value="${a.id}">${a.athlete_name} (${a.athlete_id_code})</option>`);
                athleteSelect.disabled = false;
            }
        }

        async function loadEntryForm(athleteId) {
            var pid = projectSelect.value;
            var lid = locationSelect.value;
            var sid = sportSelect.value;

            var athlete = state.athletes.find(a => a.id == athleteId);
            var infoHtml = athlete ? `<div class="pj-note" style="margin-bottom: 1rem;"><strong>Testing:</strong> ${athlete.athlete_name} (${athlete.athlete_id_code})</div>` : '';

            // Fetch context-specific mapping first
            var mappingResp = await fetch(`${endpoint}?action=get_parameter_mapping_effective&project_id=${pid}&location_id=${lid}&sport_id=${sid}`);
            var mappingData = await mappingResp.json();

            var targetMapping = null;
            if (mappingData.ok && mappingData.mapping) {
                targetMapping = JSON.parse(mappingData.mapping.parameter_ids || '[]');
            }

            // Fetch all project parameters to get full metadata
            var r = await fetch(`${endpoint}?action=get_project_config&project_id=${pid}`);
            var d = await r.json();
            if (d.ok) {
                var allParams = d.config || [];
                var testingParams = allParams.filter(p => p.purpose === 'Testing');

                // If mapping exists, filter and override labels
                if (targetMapping && targetMapping.length > 0 && typeof targetMapping[0] === 'object') {
                    testingParams = targetMapping
                        .map(tm => {
                            var p = allParams.find(ap => ap.key === tm.key && ap.purpose === 'Testing');
                            if (!p) return null;
                            return { ...p, label: tm.label };
                        })
                        .filter(p => p !== null);
                } else if (targetMapping) {
                    // Legacy support for label-only arrays
                    testingParams = testingParams.filter(p => targetMapping.includes(p.label));
                }

                renderEntryForm(testingParams, infoHtml);
            }
        }

        function renderEntryForm(params, infoHtml) {
            if (params.length === 0) {
                formContainer.innerHTML = (infoHtml || '') + '<div class="pj-empty">No testing parameters mapped for this context.</div>';
                return;
            }

            var html = (infoHtml || '') + '<form class="pj-form" id="pj-test-data-form" style="display: grid; gap: 1rem;">';
            params.forEach(p => {
                html += `<label><span>${p.label}</span><input type="${p.type === 'number' ? 'number' : 'text'}" name="${p.label}" class="pj-input" required></label>`;
            });
            html += '<button type="submit" class="pj-btn pj-btn--primary">Save Test Data</button></form>';
            formContainer.innerHTML = html;

            formContainer.querySelector('form').addEventListener('submit', async function (e) {
                e.preventDefault();
                var formData = new FormData(this);
                var data = {};
                formData.forEach((v, k) => data[k] = v);

                var payload = new FormData();
                payload.append('action', 'save_test_data');
                payload.append('athlete_id', athleteSelect.value);
                payload.append('project_id', projectSelect.value);
                payload.append('test_data', JSON.stringify(data));

                var resp = await fetch(endpoint, { method: 'POST', body: payload });
                var res = await resp.json();
                if (res.ok) alert('Test data saved successfully!');
            });
        }

        projectSelect.addEventListener('change', function () { if (this.value) fetchStructure(this.value); });
        locationSelect.addEventListener('change', function () {
            var lid = this.value;
            var sports = state.structure.filter(s => s.level == 3 && s.parent_id == lid);
            sportSelect.innerHTML = '<option value="">Select sport...</option>';
            sports.forEach(s => sportSelect.innerHTML += `<option value="${s.id}">${s.name}</option>`);
            sportSelect.disabled = false;
        });
        sportSelect.addEventListener('change', function () { if (this.value) fetchAthletes(projectSelect.value, locationSelect.value, this.value); });
        athleteSelect.addEventListener('change', function () { if (this.value) loadEntryForm(this.value); });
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
