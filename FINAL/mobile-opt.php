<?php
/**
 * Mobile Optimization JS Utility (PHP), replaces mobile-opt.js.
 * This file can be included in other PHP files for quick mobile optimization.
 */
?>
<script>
/* Mobile Optimization JS Utils (Ported to PHP) */

(function() {
    'use strict';

    function initMobileOptimization() {
        // 1. Injected Mobile Header Logic (Handles both existing and injected buttons)
        const sidebar = document.getElementById('mobile-sidebar');
        const backdrop = document.getElementById('sidebar-backdrop') || document.getElementById('sidebar-backdrop-injected');
        const menuBtns = document.querySelectorAll('#mobile-menu-btn, #mobile-menu-btn-injected');

        if (menuBtns.length > 0 && sidebar) {
            menuBtns.forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    sidebar.classList.toggle('-translate-x-full');
                    if (backdrop) backdrop.classList.toggle('hidden');
                });
            });
        }

        if (backdrop) {
            backdrop.addEventListener('click', () => {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            });
        }

        // 2. Table Data Label Mapping
        // Automatically injects data-label into <td> based on <th> text for card view
        const tables = document.querySelectorAll('table');
        tables.forEach(table => {
            const headers = Array.from(table.querySelectorAll('thead th'));
            if (headers.length > 0) {
                const rows = table.querySelectorAll('tbody tr');
                rows.forEach(row => {
                    const cells = row.querySelectorAll('td');
                    cells.forEach((cell, i) => {
                        if (headers[i] && !cell.hasAttribute('data-label')) {
                            cell.setAttribute('data-label', headers[i].innerText.trim());
                        }
                    });
                });
            }
        });

        // 3. Diagram Handling (mxGraph)
        const mxContainers = document.querySelectorAll('.mxgraph');
        mxContainers.forEach(container => {
            // Force responsive scaling if the viewer supports it
            try {
                // If the viewer-static.min.js is present, we adjust its zoom
                if (window.GraphViewer && container.mxGraphViewer) {
                    container.mxGraphViewer.fit();
                    container.mxGraphViewer.setZoom(1.0);
                }
            } catch (e) {
                console.warn('mxGraph adjustment failed', e);
            }
            
            // Add touch panning class
            container.classList.add('touch-panning');
        });

        // 4. Hover to Tap (Popovers)
        // Ensure any 'title' based tooltips stay briefly on mobile
        document.querySelectorAll('[title]').forEach(el => {
            el.addEventListener('touchstart', (e) => {
                // Some prototypes use title for tooltips
                const tooltipText = el.getAttribute('title');
                if (tooltipText) {
                    console.log('Mobile Popover:', tooltipText);
                    // Minimal: native alert or custom toast
                }
            });
        });

        // 5. Visual Hierarchy Priority (Learning Paths)
        // Find links that contain 'training', 'learning', 'step', etc.
        document.querySelectorAll('a, button').forEach(el => {
            const text = el.innerText.toLowerCase();
            if (text.includes('learning') || text.includes('training') || text.includes('step')) {
                el.classList.add('learning-step');
            }
        });
    }

    // Wait for DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMobileOptimization);
    } else {
        initMobileOptimization();
    }
})();
</script>
