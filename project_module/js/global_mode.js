/**
 * Global Mode Controller
 * ----------------------
 * Drives the Tier → Category → Sections → Groups → Parameters workspace.
 *
 * Looks for a container with [data-pj-global-mode] and binds:
 *   [data-pj-global-tier]
 *   [data-pj-global-category]
 *   [data-pj-global-results]
 *   [data-pj-global-summary]
 *   [data-pj-global-clear]
 *
 * Loading strategy:
 *   1. If container has data-handler, fetch JSON via parameter_handler.php.
 *   2. Otherwise fall back to /project_module/config/global/tier{N}.json.
 */
(function () {
    'use strict';

    function init(container) {
        if (!container || container.dataset.pjGlobalBound === '1') return;
        container.dataset.pjGlobalBound = '1';

        var R = window.PJParameterRenderer;
        if (!R) {
            console.error('[GlobalMode] PJParameterRenderer not loaded.');
            return;
        }

        var handler = container.getAttribute('data-handler') || '';
        var tierSelect = container.querySelector('[data-pj-global-tier]');
        var categorySelect = container.querySelector('[data-pj-global-category]');
        var resultsBox = container.querySelector('[data-pj-global-results]');
        var summaryBox = container.querySelector('[data-pj-global-summary]');
        var clearBtn = container.querySelector('[data-pj-global-clear]');

        if (!resultsBox) return;

        R.bindAccordion(resultsBox);

        function paintSummary() {
            if (!summaryBox) return;
            var chosen = R.readSelected(resultsBox);
            summaryBox.textContent = chosen.length
                ? chosen.length + ' parameter' + (chosen.length === 1 ? '' : 's') + ' selected'
                : 'No parameters chosen.';
        }

        function showEmpty(message) {
            resultsBox.innerHTML = '';
            resultsBox.appendChild(R.emptyState(message));
            paintSummary();
        }

        function showError(message) {
            resultsBox.innerHTML = '';
            resultsBox.appendChild(R.errorState(message));
            paintSummary();
        }

        function buildSourceUrl(tier, category) {
            if (handler) {
                var p = new URLSearchParams({
                    action: 'get_parameters',
                    mode: 'global',
                    tier: String(tier || 1),
                    category: category || 'All'
                });
                return { url: handler + '?' + p.toString(), shape: 'handler' };
            }
            return {
                url: '/project_module/config/global/tier' + (tier || 1) + '.json',
                shape: 'raw'
            };
        }

        async function fetchTier(tier, category) {
            var src = buildSourceUrl(tier, category);
            try {
                var resp = await fetch(src.url);
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                var data = await resp.json();
                return { shape: src.shape, data: data };
            } catch (err) {
                console.error('[GlobalMode] Fetch failed:', err);
                return null;
            }
        }

        function renderHandlerShape(payload) {
            var categories = (payload && payload.categories) || [];
            renderCategories(categories);
        }

        function renderRawShape(data, category) {
            var categories = (data && data.categories) || [];
            if (category && category !== 'All') {
                var needle = String(category).toLowerCase();
                categories = categories.filter(function (c) {
                    return String(c.name || '').toLowerCase() === needle ||
                        String(c.key || '').toLowerCase() === needle;
                });
            }
            renderCategories(categories);
        }

        function renderCategories(categories) {
            resultsBox.innerHTML = '';
            if (!categories.length) {
                showEmpty('No categories match the current filter.');
                R.dispatchRendered(resultsBox, { mode: 'global', count: 0 });
                return;
            }

            categories.forEach(function (cat, idx) {
                var bodyParts = [];
                (cat.sections || []).forEach(function (section) {
                    bodyParts.push(R.sectionHeader(section.name || section.key || 'Section'));
                    (section.groups || []).forEach(function (group) {
                        bodyParts.push(R.groupHeader(group.name || group.key || 'Group'));
                        var list = document.createElement('div');
                        list.className = 'pj-parameter-list';
                        (group.parameters || []).forEach(function (p) {
                            // Support both schema shapes:
                            //   - Tier 1 (canonical): { key, label, unit, type }
                            //   - Tier 2 (legacy):    { key, name,  unit, type }
                            var displayName = p.label || p.name || '';
                            var hasUnit = p.unit && p.type !== 'select';
                            var chipLabel = hasUnit ? displayName + ' (' + p.unit + ')' : displayName;
                            list.appendChild(R.paramChip({
                                key: p.key || displayName.toLowerCase().replace(/[^a-z0-9]+/g, '_'),
                                label: chipLabel,
                                type: p.type || 'number',
                                purpose: cat.key === 'registration_metrics' ? 'Registration' : 'Testing',
                                required: !!p.required,
                                source: 'global',
                                dataset: {
                                    section: section.key || '',
                                    group: group.key || '',
                                    category: cat.key || '',
                                    unit: p.unit || '',
                                    'parameter-id': p.id || ''
                                }
                            }));
                        });
                        bodyParts.push(list);
                    });
                });

                var titleParts = [cat.icon ? cat.icon : '', cat.name || cat.key || 'Category'];
                var group = R.accordionGroup({
                    title: titleParts.filter(Boolean).join(' '),
                    body: bodyParts,
                    isOpen: idx === 0
                });
                resultsBox.appendChild(group);
            });
            paintSummary();
            R.dispatchRendered(resultsBox, {
                mode: 'global',
                count: resultsBox.querySelectorAll('[data-pj-mode-check]').length
            });
        }

        async function reload() {
            var tier = parseInt(tierSelect ? tierSelect.value : '1', 10) || 1;
            var category = categorySelect ? categorySelect.value : 'All';

            resultsBox.innerHTML = '';
            resultsBox.appendChild(R.emptyState('Loading Tier ' + tier + '…'));

            var result = await fetchTier(tier, category);
            if (!result) {
                showError('Could not load tier configuration. Check that config/global/tier' + tier + '.json exists.');
                return;
            }

            if (result.shape === 'handler') {
                if (result.data && result.data.ok === false) {
                    showError(result.data.message || 'Tier config not found.');
                    return;
                }
                renderHandlerShape(result.data);
            } else {
                renderRawShape(result.data, category);
            }
        }

        if (tierSelect) tierSelect.addEventListener('change', reload);
        if (categorySelect) categorySelect.addEventListener('change', reload);

        resultsBox.addEventListener('change', function (e) {
            if (e.target && e.target.matches('[data-pj-mode-check]')) {
                paintSummary();
            }
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', function () {
                var checks = resultsBox.querySelectorAll('[data-pj-mode-check]:checked');
                for (var i = 0; i < checks.length; i++) checks[i].checked = false;
                paintSummary();
            });
        }

        container.pjGlobalMode = {
            reload: reload,
            getSelected: function () { return R.readSelected(resultsBox); },
            clear: function () {
                if (clearBtn) clearBtn.click();
                else {
                    var checks = resultsBox.querySelectorAll('[data-pj-mode-check]:checked');
                    for (var i = 0; i < checks.length; i++) checks[i].checked = false;
                    paintSummary();
                }
            }
        };

        // Auto-load the first tier on mount.
        reload();
    }

    function bootstrap() {
        var nodes = document.querySelectorAll('[data-pj-global-mode]');
        for (var i = 0; i < nodes.length; i++) init(nodes[i]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootstrap);
    } else {
        bootstrap();
    }

    window.PJGlobalMode = { init: init, bootstrap: bootstrap };
})();
