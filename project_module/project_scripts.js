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
                var opt = projectSelector.selectedOptions[0];
                if (!opt) return;
                var type = opt.getAttribute('data-structure-type') || 'school';
                if (typeInput) typeInput.value = type;

                // Sync toggles
                Array.prototype.forEach.call(toggles, function (b) {
                    b.classList.toggle('is-active', b.getAttribute('data-value') === type);
                });

                refreshHierarchyRows();
            });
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
                chosenParams: []
            };
        }
        var state = container.pjState;

        var projectSelect = container.querySelector('[data-pj-registration-project]');
        var previewBox = container.querySelector('#pj-chosen-parameters-container');
        var generateBtn = container.querySelector('#pj-generate-save-btn');
        var customInput = container.querySelector('#pj-custom-param-input');
        var linkArea = container.querySelector('#pj-generated-link-area');
        var endpoint = container.dataset.endpoint || 'pl_handler.php';

        function updatePreview() {
            var hasParams = state.chosenParams.length > 0;
            if (!hasParams) {
                previewBox.innerHTML = '<div class="pj-empty-state" style="text-align: center; color: #64748b; padding: 3rem 0;"><p>No parameters selected yet.</p></div>';
                generateBtn.disabled = true;
            } else {
                generateBtn.disabled = false;
                previewBox.innerHTML = '';
                state.chosenParams.forEach(function (param, index) {
                    var card = document.createElement('div');
                    card.className = 'pj-chosen-card';
                    card.innerHTML = `
                        <div class="pj-chosen-card__main">
                            <input type="text" class="pj-input pj-input--sm" value="${param.label}" data-index="${index}" data-pj-card-label>
                        </div>
                        <div class="pj-chosen-card__actions">
                            <label class="pj-toggle">
                                <input type="checkbox" ${param.required ? 'checked' : ''} data-index="${index}" data-pj-card-required>
                                <span class="pj-toggle-label">Required</span>
                            </label>
                            <button type="button" class="pj-btn-remove" data-index="${index}" data-pj-card-remove title="Remove">✕</button>
                        </div>
                    `;
                    previewBox.appendChild(card);
                });
            }

            // LINK VISIBILITY: Show the link area if a project is selected and has parameters (assuming it's saved if we fetched it)
            var projectId = projectSelect.value;
            if (projectId && hasParams) {
                var projectCode = projectSelect.selectedOptions[0].getAttribute('data-code');
                var pathParts = window.location.pathname.split('/');
                pathParts.pop();
                var baseUrl = window.location.origin + pathParts.join('/');
                if (!baseUrl.endsWith('/project_module')) {
                    baseUrl = baseUrl.replace(/\/$/, '') + '/project_module';
                }
                var regUrl = baseUrl + '/register_athlete.php?project_code=' + encodeURIComponent(projectCode);

                container.querySelector('#pj-final-registration-url').value = regUrl;
                container.querySelector('#pj-test-link-btn').href = regUrl;
                linkArea.hidden = false;
            } else {
                linkArea.hidden = true;
                if (generateBtn) {
                    generateBtn.disabled = !hasParams;
                    generateBtn.textContent = 'Generate & Save Registration Link';
                }
            }

            // REAL-TIME SYNC: Update the bottom "Active Configuration" table visibility
            var projectId = projectSelect.value;
            if (projectId) {
                var activeConfigCard = container.querySelector(`.pj-active-config-card[data-project-id="${projectId}"]`);
                if (activeConfigCard) {
                    activeConfigCard.querySelectorAll('tbody tr').forEach(row => {
                        var labelInput = row.querySelector('input[name="parameter_label"]');
                        if (labelInput) {
                            var isSelected = state.chosenParams.some(p => p.label === labelInput.value);
                            if (isSelected) {
                                row.style.background = 'rgba(16, 185, 129, 0.1)';
                                var purposeSelect = row.querySelector('select[name="parameter_purpose"]');
                                if (purposeSelect) purposeSelect.value = 'Registration';
                            } else {
                                row.style.background = '';
                            }
                        }
                    });
                }
            }
        }

        function togglePredefined(label, checked) {
            if (checked) {
                if (!state.chosenParams.some(p => p.label === label)) {
                    state.chosenParams.push({ label: label, required: false, predefined: true });
                }
            } else {
                state.chosenParams = state.chosenParams.filter(p => p.label !== label);
            }
            updatePreview();
        }

        container.addEventListener('change', function (e) {
            var check = e.target.closest('[data-pj-predefined-check]');
            if (check) {
                togglePredefined(check.value, check.checked);
                return;
            }

            var cardLabel = e.target.closest('[data-pj-card-label]');
            if (cardLabel) {
                var idx = parseInt(cardLabel.dataset.index, 10);
                if (state.chosenParams[idx]) state.chosenParams[idx].label = cardLabel.value;
                return;
            }

            var cardReq = e.target.closest('[data-pj-card-required]');
            if (cardReq) {
                var idx = parseInt(cardReq.dataset.index, 10);
                if (state.chosenParams[idx]) state.chosenParams[idx].required = cardReq.checked;
                return;
            }

            if (e.target === projectSelect) {
                var projectId = projectSelect.value;
                container.querySelectorAll('.pj-active-config-card').forEach(function (card) {
                    card.hidden = card.dataset.projectId !== projectId;
                });

                if (projectId) {
                    fetch(endpoint + '?action=get_project_config&project_id=' + projectId)
                        .then(r => r.json())
                        .then(data => {
                            if (data.ok) {
                                state.chosenParams = data.config;
                                // Update checkboxes on the left
                                container.querySelectorAll('[data-pj-predefined-check]').forEach(check => {
                                    check.checked = state.chosenParams.some(p => p.label === check.value && p.predefined);
                                });
                                updatePreview();
                            }
                        });
                } else {
                    state.chosenParams = [];
                    container.querySelectorAll('[data-pj-predefined-check]').forEach(check => check.checked = false);
                    updatePreview();
                }
            }
        });

        container.addEventListener('click', async function (e) {
            var addCustomBtn = e.target.closest('#pj-add-custom-param-btn');
            if (addCustomBtn) {
                var val = customInput.value.trim();
                if (val) {
                    state.chosenParams.push({ label: val, required: false, predefined: false });
                    customInput.value = '';
                    updatePreview();
                }
                return;
            }

            var removeBtn = e.target.closest('[data-pj-card-remove]');
            if (removeBtn) {
                var idx = parseInt(removeBtn.dataset.index, 10);
                var param = state.chosenParams[idx];
                if (param) {
                    if (param.predefined) {
                        var check = container.querySelector(`[data-pj-predefined-check][value="${param.label}"]`);
                        if (check) check.checked = false;
                    }
                    state.chosenParams.splice(idx, 1);
                    updatePreview();
                }
                return;
            }

            var saveBtn = e.target.closest('#pj-generate-save-btn');
            if (saveBtn) {
                var projectId = projectSelect.value;
                if (!projectId) { alert('Select a project first.'); return; }

                var payload = new FormData();
                payload.append('action', 'save_registration_config');
                payload.append('project_id', projectId);
                payload.append('params_json', JSON.stringify(state.chosenParams));

                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';

                try {
                    var resp = await fetch(endpoint, {
                        method: 'POST',
                        body: payload,
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    var data = await resp.json();
                    if (data.ok) {
                        // Lockdown UI
                        container.querySelectorAll('input, select, button').forEach(el => {
                            if (!el.closest('#pj-generated-link-area')) el.disabled = true;
                        });

                        var projectCode = projectSelect.selectedOptions[0].getAttribute('data-code');
                        var pathParts = window.location.pathname.split('/');
                        pathParts.pop(); // remove current script
                        var baseUrl = window.location.origin + pathParts.join('/');
                        if (!baseUrl.endsWith('/project_module')) {
                            baseUrl = baseUrl.replace(/\/$/, '') + '/project_module';
                        }
                        var regUrl = baseUrl + '/register_athlete.php?project_code=' + encodeURIComponent(projectCode);

                        container.querySelector('#pj-final-registration-url').value = regUrl;
                        container.querySelector('#pj-test-link-btn').href = regUrl;
                        linkArea.hidden = false;
                        saveBtn.textContent = 'Configuration Locked & Saved';

                        // Refresh the bottom table and other parts of the UI
                        setTimeout(() => {
                            refreshContainer('#pj-pl-module', 'pj-pl-parameters');
                        }, 500);
                    } else {
                        alert(data.message);
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Generate & Save Registration Link';
                    }
                } catch (err) {
                    alert('Server error saving configuration.');
                    saveBtn.disabled = false;
                }
                return;
            }

            if (e.target.closest('#pj-copy-link-btn')) {
                var urlInput = container.querySelector('#pj-final-registration-url');
                urlInput.select();
                document.execCommand('copy');
                alert('Link copied!');
            }
        });

        // AUTO-LOAD: If a project is already selected, load its config
        if (projectSelect && projectSelect.value) {
            projectSelect.dispatchEvent(new Event('change', { bubbles: true }));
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

        // Segmented Control Logic
        root.querySelectorAll('[data-pj-purpose-toggle]').forEach(control => {
            control.addEventListener('click', e => {
                const btn = e.target.closest('.pj-segment');
                if (!btn) return;
                const value = btn.getAttribute('data-value');
                const input = control.querySelector('[data-pj-param-purpose]');
                control.querySelectorAll('.pj-segment').forEach(s => s.classList.remove('is-active'));
                btn.classList.add('is-active');
                input.value = value;
                input.dispatchEvent(new Event('change', { bubbles: true }));

                // Toggle visibility of registration selection box if needed
                const regBox = document.querySelector('[data-pj-registration-selection-box]');
                if (regBox) {
                    regBox.hidden = (value !== 'Registration');
                }
            });
        });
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
