/**
 * Parameter Renderer
 * ------------------
 * Shared rendering primitives used by both Sport Mode and Global Mode.
 * Exposes window.PJParameterRenderer with:
 *   - escape(text)
 *   - emptyState(message)
 *   - errorState(message)
 *   - paramChip({ key, label, type, purpose, required, isChecked, dataset })
 *   - accordionGroup({ title, body, isOpen })
 *   - sectionHeader(title)
 *   - groupHeader(title)
 *   - bindAccordion(container)
 *   - readSelected(container) -> [{ key, label, purpose, type, required, source }]
 *
 * No external dependencies. Works without breaking the existing
 * project_scripts.js since all hooks use distinct data-* attributes
 * (data-pj-mode-check, data-pj-mode-acc-trigger, etc).
 */
(function (root) {
    'use strict';

    function escape(text) {
        if (text === undefined || text === null) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function emptyState(message) {
        var div = document.createElement('div');
        div.className = 'pj-empty-state';
        div.style.padding = '2rem 0';
        div.innerHTML = '<p>' + escape(message || 'Nothing to show.') + '</p>';
        return div;
    }

    function errorState(message) {
        var div = document.createElement('div');
        div.className = 'pj-note';
        div.style.color = '#b91c1c';
        div.textContent = message || 'Something went wrong.';
        return div;
    }

    function paramChip(opts) {
        opts = opts || {};
        var label = document.createElement('label');
        label.className = 'pj-chip-select pj-chip-select--sm';

        var input = document.createElement('input');
        input.type = 'checkbox';
        // Primary attribute: matches the existing PL state machine in
        // project_scripts.js so chips auto-feed state.chosenParams.
        input.setAttribute('data-pj-predefined-check', '');
        // Secondary attribute lets mode-controllers query their own chips
        // without colliding with chips rendered by other systems.
        input.setAttribute('data-pj-mode-check', '1');
        input.value = opts.label || opts.key || '';
        if (opts.key) input.setAttribute('data-key', opts.key);
        if (opts.type) input.setAttribute('data-type', opts.type);
        if (opts.purpose) input.setAttribute('data-purpose', opts.purpose);
        if (opts.source) input.setAttribute('data-source', opts.source);
        input.setAttribute('data-required', opts.required ? '1' : '0');
        if (opts.isChecked) input.checked = true;
        if (opts.dataset && typeof opts.dataset === 'object') {
            Object.keys(opts.dataset).forEach(function (k) {
                input.setAttribute('data-' + k, String(opts.dataset[k]));
            });
        }

        var inner = document.createElement('div');
        inner.className = 'pj-chip-inner';
        inner.innerHTML =
            '<span class="pj-chip-icon"></span>' +
            '<span class="pj-chip-label">' + escape(opts.label || '') + '</span>';

        label.appendChild(input);
        label.appendChild(inner);
        return label;
    }

    function accordionGroup(opts) {
        opts = opts || {};
        var group = document.createElement('div');
        group.className = 'pj-domain-group' + (opts.isOpen ? ' is-open' : '');
        group.innerHTML =
            '<button type="button" class="pj-domain-header" data-pj-mode-acc-trigger>' +
            '<h5>' + escape(opts.title || '') + '</h5>' +
            '<span class="pj-domain-icon">▼</span>' +
            '</button>' +
            '<div class="pj-domain-body"></div>';
        var body = group.querySelector('.pj-domain-body');
        if (opts.body) {
            if (typeof opts.body === 'string') {
                body.innerHTML = opts.body;
            } else if (opts.body instanceof Node) {
                body.appendChild(opts.body);
            } else if (Array.isArray(opts.body)) {
                opts.body.forEach(function (node) {
                    if (node instanceof Node) body.appendChild(node);
                });
            }
        }
        return group;
    }

    function sectionHeader(title) {
        var div = document.createElement('div');
        div.className = 'pj-test-header';
        div.style.marginTop = '1rem';
        div.textContent = title || '';
        return div;
    }

    function groupHeader(title) {
        var div = document.createElement('div');
        div.className = 'pj-test-header';
        div.style.background = '#eef2ff';
        div.style.color = '#3730a3';
        div.textContent = title || '';
        return div;
    }

    function bindAccordion(container) {
        if (!container || container.dataset.pjModeAccBound === '1') return;
        container.dataset.pjModeAccBound = '1';
        container.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-pj-mode-acc-trigger]');
            if (!trigger || !container.contains(trigger)) return;
            var group = trigger.closest('.pj-domain-group');
            if (!group) return;
            var isOpen = group.classList.contains('is-open');
            var siblings = container.querySelectorAll('.pj-domain-group');
            for (var i = 0; i < siblings.length; i++) {
                siblings[i].classList.remove('is-open');
            }
            if (!isOpen) group.classList.add('is-open');
        });
    }

    function readSelected(container) {
        if (!container) return [];
        var checks = container.querySelectorAll('[data-pj-mode-check]:checked, [data-pj-predefined-check]:checked');
        var seen = {};
        var out = [];
        for (var i = 0; i < checks.length; i++) {
            var c = checks[i];
            var key = (c.getAttribute('data-key') || c.value || '') + '|' + (c.getAttribute('data-purpose') || '');
            if (seen[key]) continue;
            seen[key] = true;
            out.push({
                key: c.getAttribute('data-key') || '',
                label: c.value,
                purpose: c.getAttribute('data-purpose') || 'Testing',
                type: c.getAttribute('data-type') || 'number',
                required: c.getAttribute('data-required') === '1',
                source: c.getAttribute('data-source') || ''
            });
        }
        return out;
    }

    /**
     * Fires a bubbling `pj:params-rendered` CustomEvent so host state machines
     * (e.g. the legacy bindPLParameters in project_scripts.js) can re-sync
     * checked state on freshly-rendered chips.
     */
    function dispatchRendered(container, detail) {
        if (!container) return;
        try {
            var ev = new CustomEvent('pj:params-rendered', {
                bubbles: true,
                detail: detail || {}
            });
            container.dispatchEvent(ev);
        } catch (e) {
            // Older browsers without CustomEvent constructor — fall back.
            var legacy = document.createEvent('Event');
            legacy.initEvent('pj:params-rendered', true, false);
            container.dispatchEvent(legacy);
        }
    }

    root.PJParameterRenderer = {
        escape: escape,
        emptyState: emptyState,
        errorState: errorState,
        paramChip: paramChip,
        accordionGroup: accordionGroup,
        sectionHeader: sectionHeader,
        groupHeader: groupHeader,
        bindAccordion: bindAccordion,
        readSelected: readSelected,
        dispatchRendered: dispatchRendered
    };
})(typeof window !== 'undefined' ? window : this);
