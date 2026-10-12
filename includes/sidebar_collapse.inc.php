<?php
/**
 * Shared "collapse the sidebar" control.
 *
 * Every role sidebar in this app renders its root as <aside id="mobile-sidebar" class="w-64 ...">
 * inside a flex page layout, with a <div id="sidebar-backdrop"> for the mobile drawer. This snippet
 * adds a desktop-only toggle that collapses that <aside> to zero width (reclaiming the horizontal
 * space for page content) and remembers the choice in localStorage. On phones the sidebar is already
 * a hamburger-driven drawer, so the toggle is hidden below the md breakpoint and does nothing there.
 *
 * Include once, at the very end of each *_sidebar.php file.
 */
if (!defined('ILMS_SIDEBAR_COLLAPSE_RENDERED')) {
    define('ILMS_SIDEBAR_COLLAPSE_RENDERED', true);
    ?>
    <style>
        /* Hidden by default; the desktop media query below (later in source order, so it wins on
           an equal-specificity ID selector) switches it on above the md breakpoint. The mobile
           drawer keeps its own hamburger + slide behaviour untouched. */
        #sidebar-collapse-toggle {
            display: none;
        }

        @media (min-width: 768px) {
            #mobile-sidebar {
                transition: width .24s ease;
            }

            /* Collapsed = narrow icon rail. Nav items keep only their first glyph. Text is killed
               with font-size:0 on the link AND on its first child element (covers both "<emoji>
               Label" in one text node and "<span><emoji></span>Label" markup); ::first-letter then
               restores just the leading emoji. Links are forced to display:block + centered so
               ::first-letter applies even on the flex rows that carry a badge. FontAwesome <i> /
               <svg> icons can't use ::first-letter, so they're sized directly. Branding, section
               headings, badges and the logout footer are hidden while collapsed. */
            html.sidebar-collapsed #mobile-sidebar {
                width: 4.25rem !important;
                min-width: 4.25rem !important;
            }

            html.sidebar-collapsed #mobile-sidebar > div:first-child,
            html.sidebar-collapsed #mobile-sidebar > div:last-child,
            html.sidebar-collapsed #mobile-sidebar nav > p,
            html.sidebar-collapsed #mobile-sidebar nav > h1,
            html.sidebar-collapsed #mobile-sidebar nav > h2,
            html.sidebar-collapsed #mobile-sidebar nav > h3,
            html.sidebar-collapsed #mobile-sidebar [id$="Badge"],
            html.sidebar-collapsed #mobile-sidebar [id$="badge"] {
                display: none !important;
            }

            html.sidebar-collapsed #mobile-sidebar nav {
                padding-left: 0 !important;
                padding-right: 0 !important;
            }

            html.sidebar-collapsed #mobile-sidebar nav a,
            html.sidebar-collapsed #mobile-sidebar nav > button {
                display: block !important;
                overflow: hidden !important;
                white-space: nowrap !important;
                text-align: center !important;
                padding: 0.55rem 0 !important;
                margin: 0 auto !important;
                font-size: 0 !important;
                line-height: 1.1 !important;
                gap: 0 !important;
            }

            html.sidebar-collapsed #mobile-sidebar nav a > *:first-child,
            html.sidebar-collapsed #mobile-sidebar nav > button > *:first-child {
                display: block !important;
                font-size: 0 !important;
                line-height: 1.1 !important;
                text-align: center !important;
                margin: 0 auto !important;
            }

            html.sidebar-collapsed #mobile-sidebar nav a::first-letter,
            html.sidebar-collapsed #mobile-sidebar nav > button::first-letter,
            html.sidebar-collapsed #mobile-sidebar nav a > *:first-child::first-letter,
            html.sidebar-collapsed #mobile-sidebar nav > button > *:first-child::first-letter {
                font-size: 1.15rem !important;
            }

            /* Icon fonts / SVGs — ::first-letter can't reach these, so size them explicitly. */
            html.sidebar-collapsed #mobile-sidebar nav a > i:first-child,
            html.sidebar-collapsed #mobile-sidebar nav a > svg:first-child,
            html.sidebar-collapsed #mobile-sidebar nav > button > i:first-child,
            html.sidebar-collapsed #mobile-sidebar nav > button > svg:first-child {
                font-size: 1.05rem !important;
                width: 1.05rem !important;
                height: 1.05rem !important;
            }

            #sidebar-collapse-toggle {
                position: fixed;
                top: 14px;
                left: calc(16rem - 15px);
                z-index: 70;
                display: flex;
                align-items: center;
                justify-content: center;
                width: 30px;
                height: 30px;
                border-radius: 9999px;
                border: 1px solid rgba(148, 163, 184, 0.45);
                background: #ffffff;
                color: #334155;
                box-shadow: 0 4px 12px rgba(15, 23, 42, 0.12);
                cursor: pointer;
                transition: left .28s ease, background .15s ease, color .15s ease;
                padding: 0;
            }

            #sidebar-collapse-toggle:hover {
                background: #f1f5f9;
                color: #0f172a;
            }

            #sidebar-collapse-toggle svg {
                width: 16px;
                height: 16px;
                transition: transform .28s ease;
            }

            html.sidebar-collapsed #sidebar-collapse-toggle {
                left: calc(4.25rem - 15px);
            }

            html.sidebar-collapsed #sidebar-collapse-toggle svg {
                transform: rotate(180deg);
            }
        }
    </style>

    <button type="button" id="sidebar-collapse-toggle" aria-label="Collapse sidebar" aria-expanded="true"
        title="Collapse / expand sidebar">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
            stroke-linejoin="round" aria-hidden="true">
            <polyline points="15 18 9 12 15 6"></polyline>
        </svg>
    </button>

    <script>
        (function () {
            var KEY = 'ilms_sidebar_collapsed';
            var root = document.documentElement;

            // Apply the saved state as early as possible to keep the flash minimal.
            try {
                if (localStorage.getItem(KEY) === '1') {
                    root.classList.add('sidebar-collapsed');
                }
            } catch (e) {}

            function sync() {
                var collapsed = root.classList.contains('sidebar-collapsed');
                var btn = document.getElementById('sidebar-collapse-toggle');
                if (btn) {
                    btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                    btn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
                }
            }

            function bind() {
                var btn = document.getElementById('sidebar-collapse-toggle');
                if (!btn || btn.dataset.bound === '1') return;
                btn.dataset.bound = '1';
                btn.addEventListener('click', function () {
                    var collapsed = root.classList.toggle('sidebar-collapsed');
                    try {
                        localStorage.setItem(KEY, collapsed ? '1' : '0');
                    } catch (e) {}
                    sync();
                });
                sync();
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bind);
            } else {
                bind();
            }
        })();
    </script>
    <?php
    // Mobile bottom-bar nav (phones only) — shares the same "once per page" lifecycle.
    include __DIR__ . '/sidebar_mobile_nav.inc.php';
}
