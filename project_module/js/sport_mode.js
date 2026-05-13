/**
 * Sport Mode Controller
 * ---------------------
 * Drives the Sport → Domain → Test → Parameters workspace.
 *
 * Looks for a container with [data-pj-sport-mode] and binds:
 *   [data-pj-sport-select]
 *   [data-pj-sport-tier]
 *   [data-pj-sport-category]
 *   [data-pj-sport-results]
 *   [data-pj-sport-summary]
 *   [data-pj-sport-clear]
 *
 * Loading strategy:
 *   1. If container has data-handler, fetch JSON via the PHP endpoint.
 *   2. Otherwise fetch /project_module/config/sports/{slug}.json — the single
 *      canonical source for sport configs.
 */
(function () {
    'use strict';

    function init(container) {
        if (!container || container.dataset.pjSportBound === '1') return;
        container.dataset.pjSportBound = '1';

        var R = window.PJParameterRenderer;
        if (!R) {
            console.error('[SportMode] PJParameterRenderer not loaded.');
            return;
        }

        var handler = container.getAttribute('data-handler') || '';
        var sportSelect = container.querySelector('[data-pj-sport-select]');
        var tierSelect = container.querySelector('[data-pj-sport-tier]');
        var categorySelect = container.querySelector('[data-pj-sport-category]');
        var resultsBox = container.querySelector('[data-pj-sport-results]');
        var summaryBox = container.querySelector('[data-pj-sport-summary]');
        var clearBtn = container.querySelector('[data-pj-sport-clear]');

        if (!sportSelect || !resultsBox) return;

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

        function buildSourceUrl(sport, tier, category) {
            if (handler) {
                var p = new URLSearchParams({
                    action: 'get_parameters',
                    mode: 'sport',
                    sport: sport,
                    tier: String(tier || 0),
                    category: category || 'All'
                });
                return { url: handler + '?' + p.toString(), shape: 'handler' };
            }
            // config/sports/ is the single source of truth for sport configs.
            return { url: '/project_module/config/sports/' + sport + '.json', shape: 'raw' };
        }

        async function fetchSport(sport, tier, category) {
            var src = buildSourceUrl(sport, tier, category);
            try {
                var resp = await fetch(src.url);
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                var data = await resp.json();
                return { shape: src.shape, data: data };
            } catch (err) {
                console.error('[SportMode] Fetch failed:', err);
                return null;
            }
        }

        function renderHandlerShape(payload) {
            // payload.domains is already filtered server-side
            var domains = (payload && payload.domains) || [];
            renderDomains(domains);
        }

        function renderRawShape(data, tier, category) {
            // Mirror the existing JS behavior: filter client-side.
            var domains = (data && data.domains) || [];
            var filtered = [];
            domains.forEach(function (domain) {
                var tests = [];
                (domain.tests || []).forEach(function (test) {
                    var params = (test.parameters || []).filter(function (p) {
                        if (category && category !== 'All') return true; // category-only relaxes tier
                        if (!tier || tier <= 0) return true;
                        if (tier === 1) return (p.tiers || []).indexOf(1) >= 0;
                        if (tier === 2) return (p.tiers || []).indexOf(1) >= 0 || (p.tiers || []).indexOf(2) >= 0;
                        return true;
                    }).map(function (p) {
                        return {
                            name: p.name,
                            unit: p.unit,
                            tiers: p.tiers || [],
                            label: (p.name + (p.unit ? ' (' + p.unit + ')' : '')).trim()
                        };
                    });
                    if (params.length) tests.push({ name: test.name, parameters: params });
                });
                if (tests.length) filtered.push({ name: domain.name, tests: tests });
            });
            renderDomains(filtered);
        }

        function renderDomains(domains) {
            resultsBox.innerHTML = '';
            if (!domains.length) {
                showEmpty('No parameters match the current Tier / Category filters.');
                R.dispatchRendered(resultsBox, { mode: 'sport', count: 0 });
                return;
            }
            domains.forEach(function (domain, idx) {
                var bodyParts = [];
                (domain.tests || []).forEach(function (test) {
                    var header = R.sectionHeader(test.name);
                    bodyParts.push(header);
                    var list = document.createElement('div');
                    list.className = 'pj-parameter-list';
                    (test.parameters || []).forEach(function (p) {
                        var label = p.label || (p.name + (p.unit ? ' (' + p.unit + ')' : '')).trim();
                        list.appendChild(R.paramChip({
                            key: (p.name || '').toLowerCase().replace(/[^a-z0-9]+/g, '_'),
                            label: label,
                            type: 'number',
                            purpose: 'Testing',
                            source: 'sport',
                            dataset: {
                                test: test.name || '',
                                name: p.name || '',
                                unit: p.unit || '',
                                'parameter-id': p.id || ''
                            }
                        }));
                    });
                    bodyParts.push(list);
                });
                var group = R.accordionGroup({
                    title: domain.name + (domain.category ? ' · ' + domain.category : ''),
                    body: bodyParts,
                    isOpen: idx === 0
                });
                resultsBox.appendChild(group);
            });
            paintSummary();
            R.dispatchRendered(resultsBox, {
                mode: 'sport',
                count: resultsBox.querySelectorAll('[data-pj-mode-check]').length
            });
        }

        async function reload() {
            var sport = sportSelect.value;
            var tier = parseInt(tierSelect ? tierSelect.value : '0', 10) || 0;
            var category = categorySelect ? categorySelect.value : 'All';

            if (!sport) {
                showEmpty('Select a sport to load parameters.');
                return;
            }

            resultsBox.innerHTML = '';
            resultsBox.appendChild(R.emptyState('Loading ' + sport + '…'));

            var result = await fetchSport(sport, tier, category);
            if (!result) {
                showError('Could not load sport configuration. Please check the config files.');
                return;
            }

            if (result.shape === 'handler') {
                if (result.data && result.data.ok === false) {
                    showError(result.data.message || 'Sport config not found.');
                    return;
                }
                renderHandlerShape(result.data);
            } else {
                renderRawShape(result.data, tier, category);
            }
        }

        sportSelect.addEventListener('change', reload);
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

        // Public API for modes.js / external consumers
        container.pjSportMode = {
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
    }

    function bootstrap() {
        var nodes = document.querySelectorAll('[data-pj-sport-mode]');
        for (var i = 0; i < nodes.length; i++) init(nodes[i]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootstrap);
    } else {
        bootstrap();
    }

    window.PJSportMode = { init: init, bootstrap: bootstrap };
})();
