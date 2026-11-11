<?php
/**
 * Mobile-only bottom navigation.
 *
 * On phones (< md) the hamburger drawer is replaced with:
 *   - a fixed 4-button bottom bar: [Attendance] + 3 auto-filled "group" buttons that each open a
 *     bottom sheet listing that group's pages;
 *   - a fixed round profile button top-right → menu with "View My Profile" and "Log Out".
 *
 * It reads the links straight out of whatever role sidebar (#mobile-sidebar nav a) is already on the
 * page, so it works for every role with no per-file config. Desktop is completely untouched.
 *
 * Chained from includes/sidebar_collapse.inc.php, so it lands on all 9 role sidebars automatically.
 */
if (!defined('ILMS_SIDEBAR_MOBILE_NAV_RENDERED')) {
    define('ILMS_SIDEBAR_MOBILE_NAV_RENDERED', true);
    ?>
    <style>
        @media (min-width: 768px) {
            #m-bottombar,
            #m-profile-btn,
            #m-profile-menu,
            #m-sheet,
            #m-sheet-backdrop {
                display: none !important;
            }
        }

        @media (max-width: 767px) {
            /* "My Attendance" pages (every role): put the mark-attendance controls first, push the
               date badge / leave panel / declared holidays / history below. IDs are only present on
               those pages, so this is inert everywhere else. Desktop keeps its two-column layout. */
            #att-scroll-inner {
                display: flex;
                flex-direction: column;
            }
            #att-scroll-inner > #message {
                order: -2;
            }
            #att-scroll-inner > #att-marking-grid {
                order: -1;
            }

            /* Retire the drawer + hamburger on phones — the bottom bar is the nav now. The sidebar
               markup stays in the DOM (display:none) so this script can still read its links. */
            #mobile-sidebar,
            #sidebar-backdrop,
            #mobile-menu-btn {
                display: none !important;
            }

            /* Keep page content clear of the fixed bar. */
            body {
                padding-bottom: 64px !important;
            }
            body main,
            body [role="main"] {
                padding-bottom: 68px !important;
            }

            #m-bottombar {
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                display: flex;
                align-items: stretch;
                min-height: 58px;
                padding-bottom: env(safe-area-inset-bottom, 0px);
                background: #ffffff;
                border-top: 1px solid #e2e8f0;
                box-shadow: 0 -2px 12px rgba(15, 23, 42, 0.08);
                z-index: 90;
            }

            .m-bb-item {
                flex: 1 1 0;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                gap: 3px;
                padding: 7px 2px;
                border: 0;
                background: transparent;
                color: #64748b;
                text-decoration: none;
                font: inherit;
                cursor: pointer;
                -webkit-tap-highlight-color: transparent;
            }

            .m-bb-item[hidden] {
                display: none !important;
            }

            .m-bb-ico {
                font-size: 19px;
                line-height: 1;
            }

            .m-bb-lbl {
                font-size: 10px;
                font-weight: 700;
                letter-spacing: 0.02em;
                line-height: 1;
                white-space: nowrap;
            }

            .m-bb-item.is-active {
                color: #2563eb;
            }

            #m-profile-btn {
                position: fixed;
                top: 10px;
                right: 12px;
                width: 38px;
                height: 38px;
                border-radius: 9999px;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #2563eb;
                color: #ffffff;
                border: 2px solid #ffffff;
                box-shadow: 0 4px 14px rgba(15, 23, 42, 0.22);
                z-index: 95;
                padding: 0;
                cursor: pointer;
            }

            #m-profile-menu {
                position: fixed;
                top: 54px;
                right: 12px;
                min-width: 196px;
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 14px;
                box-shadow: 0 16px 40px rgba(15, 23, 42, 0.22);
                overflow: hidden;
                z-index: 95;
            }

            #m-profile-menu a {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 13px 15px;
                font-size: 14px;
                font-weight: 600;
                color: #0f172a;
                text-decoration: none;
            }

            #m-profile-menu a + a {
                border-top: 1px solid #eef2f7;
            }

            #m-profile-menu a:active {
                background: #f1f5f9;
            }

            #m-profile-menu a.m-logout {
                color: #dc2626;
            }

            #m-sheet-backdrop {
                position: fixed;
                inset: 0;
                background: rgba(15, 23, 42, 0.42);
                z-index: 96;
            }

            #m-sheet {
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                max-height: 72vh;
                overflow-y: auto;
                background: #ffffff;
                border-radius: 18px 18px 0 0;
                box-shadow: 0 -10px 34px rgba(15, 23, 42, 0.24);
                z-index: 97;
                padding-bottom: calc(14px + env(safe-area-inset-bottom, 0px));
                -webkit-overflow-scrolling: touch;
            }

            #m-sheet .m-sheet-grip {
                width: 40px;
                height: 4px;
                border-radius: 9999px;
                background: #cbd5e1;
                margin: 10px auto 4px;
            }

            #m-sheet .m-sheet-title {
                padding: 6px 18px 10px;
                font-size: 12px;
                font-weight: 800;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: #94a3b8;
            }

            #m-sheet a {
                display: flex;
                align-items: center;
                gap: 12px;
                padding: 14px 18px;
                font-size: 15px;
                font-weight: 600;
                color: #0f172a;
                text-decoration: none;
                border-top: 1px solid #f1f5f9;
            }

            #m-sheet a:active {
                background: #f1f5f9;
            }

            #m-sheet a.is-active {
                color: #2563eb;
                background: #eff6ff;
            }

            [hidden] {
                display: none !important;
            }
        }
    </style>

    <nav id="m-bottombar" aria-label="Primary navigation" hidden>
        <a class="m-bb-item" data-role="attendance" href="#"><span class="m-bb-ico">🗓️</span><span
                class="m-bb-lbl">Attendance</span></a>
        <button type="button" class="m-bb-item" data-role="group" data-group="0"><span class="m-bb-ico">🗂️</span><span
                class="m-bb-lbl">Menu</span></button>
        <button type="button" class="m-bb-item" data-role="group" data-group="1"><span class="m-bb-ico">🧰</span><span
                class="m-bb-lbl">Manage</span></button>
        <button type="button" class="m-bb-item" data-role="group" data-group="2"><span class="m-bb-ico">⋯</span><span
                class="m-bb-lbl">More</span></button>
    </nav>

    <button type="button" id="m-profile-btn" aria-label="Profile menu" aria-expanded="false" hidden>
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"
            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
            <circle cx="12" cy="7" r="4"></circle>
        </svg>
    </button>
    <div id="m-profile-menu" role="menu" hidden>
        <a href="#" class="m-view-profile" role="menuitem">👤 View My Profile</a>
        <a href="login.html" class="m-logout" role="menuitem">⎋ Log Out</a>
    </div>

    <div id="m-sheet-backdrop" hidden></div>
    <div id="m-sheet" role="dialog" aria-modal="true" hidden>
        <div class="m-sheet-grip"></div>
        <div class="m-sheet-title" id="m-sheet-title">Pages</div>
        <div id="m-sheet-list"></div>
    </div>

    <script>
        (function () {
            if (window.__ilmsMobileNavInit) return;
            window.__ilmsMobileNavInit = true;

            function ready(fn) {
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', fn);
                } else {
                    fn();
                }
            }

            ready(function () {
                var bar = document.getElementById('m-bottombar');
                var profileBtn = document.getElementById('m-profile-btn');
                var profileMenu = document.getElementById('m-profile-menu');
                var backdrop = document.getElementById('m-sheet-backdrop');
                var sheet = document.getElementById('m-sheet');
                var sheetList = document.getElementById('m-sheet-list');
                var sheetTitle = document.getElementById('m-sheet-title');
                if (!bar || !sheet) return;

                var currentFile = (location.pathname.split('/').pop() || '').toLowerCase();

                function fileOf(href) {
                    try {
                        return (new URL(href, location.href).pathname.split('/').pop() || '').toLowerCase();
                    } catch (e) {
                        return '';
                    }
                }

                // ---- Harvest the role sidebar's own links ----
                var raw = [].slice.call(document.querySelectorAll('#mobile-sidebar nav a, #mobile-sidebar a'));
                var seen = {};
                var links = [];
                raw.forEach(function (a) {
                    var href = a.getAttribute('href') || '';
                    if (!href || href === '#' || href.indexOf('javascript:') === 0) return;
                    var label = (a.textContent || '').replace(/\s+/g, ' ').replace(/\s*\d+\s*$/, '').trim();
                    if (!label) return;
                    var f = fileOf(href);
                    var key = f + '|' + label.toLowerCase();
                    if (seen[key]) return;
                    seen[key] = 1;
                    links.push({ href: href, label: label, lc: label.toLowerCase(), file: f });
                });

                function take(pred) {
                    for (var i = 0; i < links.length; i++) {
                        if (pred(links[i])) {
                            return links.splice(i, 1)[0];
                        }
                    }
                    return null;
                }

                var profileLink = take(function (l) { return l.lc.indexOf('profile') !== -1; });
                var logoutLink = take(function (l) { return l.lc.indexOf('logout') !== -1 || l.lc.indexOf('log out') !== -1 || l.file === 'login.html'; });
                var attendanceLink = take(function (l) { return l.lc.indexOf('attendance') !== -1; });

                // ---- Wire the profile menu ----
                var viewProfileEl = profileMenu ? profileMenu.querySelector('.m-view-profile') : null;
                var logoutEl = profileMenu ? profileMenu.querySelector('.m-logout') : null;
                if (viewProfileEl) viewProfileEl.setAttribute('href', profileLink ? profileLink.href : 'my_profile.php');
                if (logoutEl) logoutEl.setAttribute('href', logoutLink ? logoutLink.href : 'login.html');

                // ---- Bottom bar: button 1 ----
                var attBtn = bar.querySelector('[data-role="attendance"]');
                if (attendanceLink) {
                    attBtn.setAttribute('href', attendanceLink.href);
                    if (fileOf(attendanceLink.href) === currentFile) attBtn.classList.add('is-active');
                } else if (links.length) {
                    // No dedicated attendance page for this role — repurpose slot 1 as the first page.
                    var first = links.shift();
                    attBtn.setAttribute('href', first.href);
                    attBtn.querySelector('.m-bb-lbl').textContent = first.label.replace(/^[^\p{L}\p{N}]+/u, '').split(' ').slice(0, 1).join(' ') || 'Home';
                    attBtn.querySelector('.m-bb-ico').textContent = '🏠';
                    if (first.file === currentFile) attBtn.classList.add('is-active');
                } else {
                    attBtn.setAttribute('hidden', '');
                }

                // ---- Split the rest into 3 groups ----
                var groups = [[], [], []];
                var per = Math.max(1, Math.ceil(links.length / 3));
                links.forEach(function (l, i) {
                    var g = Math.min(2, Math.floor(i / per));
                    groups[g].push(l);
                });

                bar.querySelectorAll('[data-role="group"]').forEach(function (btn) {
                    var g = parseInt(btn.getAttribute('data-group'), 10);
                    var items = groups[g] || [];
                    if (!items.length) {
                        btn.setAttribute('hidden', '');
                        return;
                    }
                    if (items.some(function (l) { return l.file === currentFile; })) {
                        btn.classList.add('is-active');
                    }
                });

                // ---- Sheet open/close ----
                function openSheet(title, items) {
                    sheetTitle.textContent = title;
                    sheetList.innerHTML = '';
                    items.forEach(function (l) {
                        var a = document.createElement('a');
                        a.href = l.href;
                        a.textContent = l.label;
                        if (l.file === currentFile) a.className = 'is-active';
                        sheetList.appendChild(a);
                    });
                    backdrop.hidden = false;
                    sheet.hidden = false;
                    document.body.style.overflow = 'hidden';
                }
                function closeSheet() {
                    backdrop.hidden = true;
                    sheet.hidden = true;
                    document.body.style.overflow = '';
                }
                backdrop.addEventListener('click', closeSheet);

                bar.querySelectorAll('[data-role="group"]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var g = parseInt(btn.getAttribute('data-group'), 10);
                        var items = groups[g] || [];
                        if (!items.length) return;
                        var lbl = btn.querySelector('.m-bb-lbl');
                        openSheet(lbl ? lbl.textContent : 'Pages', items);
                    });
                });

                // ---- Profile menu open/close ----
                function closeProfile() {
                    if (profileMenu) profileMenu.hidden = true;
                    if (profileBtn) profileBtn.setAttribute('aria-expanded', 'false');
                }
                if (profileBtn && profileMenu) {
                    profileBtn.addEventListener('click', function (e) {
                        e.stopPropagation();
                        var willOpen = profileMenu.hidden;
                        profileMenu.hidden = !willOpen;
                        profileBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                    });
                    document.addEventListener('click', function (e) {
                        if (profileMenu.hidden) return;
                        if (!profileMenu.contains(e.target) && e.target !== profileBtn) closeProfile();
                    });
                }

                // Reveal (they start hidden so desktop never flashes them).
                bar.hidden = false;
                if (profileBtn) profileBtn.hidden = false;
            });
        })();
    </script>
    <?php
}
