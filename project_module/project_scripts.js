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

        function levelValue(row) {
            var select = row ? row.querySelector('[data-pj-level]') : null;
            var level = parseInt(select && select.value ? select.value : '1', 10);
            if (!isFinite(level) || level < 1) level = 1;
            if (level > 3) level = 3;
            return level;
        }

        function childButtonLabel(level) {
            if (level === 1) return 'Add Location';
            if (level === 2) return 'Add Class';
            return 'Add Peer Row';
        }

        function parentLabel(level) {
            if (level === 1) return 'Top-level School';
            if (level === 2) return 'Linked to the nearest School above';
            return 'Linked to the nearest Location above';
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
            var rows = container.querySelectorAll('.pj-subgroup-row');
            var lastByLevel = {};

            Array.prototype.forEach.call(rows, function (row, index) {
                var level = levelValue(row);
                var parentInput = row.querySelector('[data-pj-parent-ref]');
                var parentHint = row.querySelector('[data-pj-parent-label]');
                var childButton = row.querySelector('[data-pj-add-child]');

                row.dataset.rowIndex = String(index);
                row.classList.remove('pj-subgroup-row--level-1', 'pj-subgroup-row--level-2', 'pj-subgroup-row--level-3');
                row.classList.add('pj-subgroup-row--level-' + level);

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
                    childButton.textContent = childButtonLabel(level);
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
            rows.appendChild(newRow);
            refreshHierarchyRows();
        }

        function addChildRow(row) {
            if (!row) return;
            var currentLevel = levelValue(row);
            var targetLevel = currentLevel < 3 ? currentLevel + 1 : 3;
            var newRow = rowTemplate();
            if (!newRow) return;

            applyRowLevel(newRow, targetLevel);
            insertAfter(findInsertPoint(row, currentLevel), newRow);
            refreshHierarchyRows();
        }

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
        });

        container.addEventListener('change', function (event) {
            if (event.target.closest('[data-pj-level]')) {
                refreshHierarchyRows();
            }
        });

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

    function initInteractive(scope) {
        var root = scope || document;
        root.querySelectorAll('[data-pj-row-builder]').forEach(bindRowBuilder);
        root.querySelectorAll('[data-pj-param-rows]').forEach(function (el) {
            bindParamBuilder(el.closest('form') || el.parentElement);
        });
        root.querySelectorAll('.pj-shell').forEach(bindUserFilter);
        root.querySelectorAll('[data-pj-tabs]').forEach(bindTabs);
        root.querySelectorAll('[data-pj-tabs]').forEach(bindTableSearch);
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
