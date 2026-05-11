/**
 * Modes Controller
 * ----------------
 * Wires the Global vs Sport mode toggle on a [data-pj-modes-root] container.
 * Designed to coexist with the existing project_scripts.js — it touches only
 * the new mode-based DOM (elements scoped under [data-pj-modes-root]).
 *
 * Responsibilities:
 *   - Toggle between [data-pj-mode-panel="global"] and [data-pj-mode-panel="sport"]
 *   - Persist the chosen mode in sessionStorage (per-tab)
 *   - Re-trigger panel initialization when first revealed
 *   - Expose window.PJModes for programmatic switching
 */
(function () {
    'use strict';

    var STORAGE_KEY = 'pj-parameter-mode';

    function init(root) {
        if (!root || root.dataset.pjModesBound === '1') return;
        root.dataset.pjModesBound = '1';

        var toggle = root.querySelector('[data-pj-mode-toggle]');
        var buttons = root.querySelectorAll('[data-pj-mode-toggle] [data-pj-mode]');
        var panels = root.querySelectorAll('[data-pj-mode-panel]');

        var initial = root.getAttribute('data-initial-mode') || 'global';
        try {
            var stored = sessionStorage.getItem(STORAGE_KEY);
            if (stored === 'global' || stored === 'sport') {
                initial = stored;
            }
        } catch (e) { /* sessionStorage may be unavailable */ }

        function activate(mode) {
            if (mode !== 'global' && mode !== 'sport') return;
            for (var i = 0; i < buttons.length; i++) {
                var btn = buttons[i];
                var match = btn.getAttribute('data-pj-mode') === mode;
                btn.classList.toggle('is-active', match);
                btn.setAttribute('aria-selected', match ? 'true' : 'false');
            }
            for (var j = 0; j < panels.length; j++) {
                var panel = panels[j];
                var isTarget = panel.getAttribute('data-pj-mode-panel') === mode;
                panel.classList.toggle('is-active', isTarget);
                panel.hidden = !isTarget;
            }
            try { sessionStorage.setItem(STORAGE_KEY, mode); } catch (e) { /* ignore */ }

            // Re-init the visible panel's controller in case it was hidden when its
            // bootstrap ran (e.g. inside a tab system that lazy-renders).
            if (mode === 'sport' && window.PJSportMode) window.PJSportMode.bootstrap();
            if (mode === 'global' && window.PJGlobalMode) window.PJGlobalMode.bootstrap();
        }

        if (toggle) {
            toggle.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-pj-mode]');
                if (!btn || !toggle.contains(btn)) return;
                activate(btn.getAttribute('data-pj-mode'));
            });
        }

        activate(initial);

        root.pjModes = {
            activate: activate,
            getSelectedParameters: function () {
                var sportPanel = root.querySelector('[data-pj-mode-panel="sport"] [data-pj-sport-mode]');
                var globalPanel = root.querySelector('[data-pj-mode-panel="global"] [data-pj-global-mode]');
                var sportSelected = (sportPanel && sportPanel.pjSportMode)
                    ? sportPanel.pjSportMode.getSelected()
                    : [];
                var globalSelected = (globalPanel && globalPanel.pjGlobalMode)
                    ? globalPanel.pjGlobalMode.getSelected()
                    : [];
                return { sport: sportSelected, global: globalSelected };
            }
        };
    }

    function bootstrap() {
        var roots = document.querySelectorAll('[data-pj-modes-root]');
        for (var i = 0; i < roots.length; i++) init(roots[i]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bootstrap);
    } else {
        bootstrap();
    }

    window.PJModes = { init: init, bootstrap: bootstrap };
})();
