<?php
/**
 * Floating SOP button and modal for Super Admin, IT Support, Admin/Frontdesk, Specialist dashboards.
 * Include this file before </body> on the relevant dashboard pages.
 */
?>
<!-- Floating SOP button -->
<button type="button" id="sopFloatingBtn" class="fixed bottom-6 right-6 z-40 w-14 h-14 rounded-full bg-indigo-600 hover:bg-indigo-500 text-white font-bold shadow-lg hover:shadow-xl transition flex items-center justify-center text-xs uppercase tracking-wider" title="CSS Standard Operating Procedure">SOP</button>

<!-- SOP modal -->
<div id="sopModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="fixed inset-0 bg-black/70 transition-opacity" id="sopModalBackdrop"></div>
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-4xl max-h-[90vh] flex flex-col bg-gray-800 border border-gray-700 rounded-2xl shadow-xl">
            <div class="flex items-center justify-between p-4 border-b border-gray-700 shrink-0">
                <h2 class="text-xl font-bold text-white">CSS Standard Operating Procedure (SOP)</h2>
                <button type="button" id="sopModalClose" class="p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition" aria-label="Close">&times;</button>
            </div>
            <div class="p-6 overflow-y-auto flex-1 min-h-0">
                <?php require_once __DIR__ . '/sop_content.php'; ?>
            </div>
        </div>
    </div>
</div>
<script>
(function() {
    var btn = document.getElementById('sopFloatingBtn');
    var modal = document.getElementById('sopModal');
    var backdrop = document.getElementById('sopModalBackdrop');
    var closeBtn = document.getElementById('sopModalClose');
    if (!btn || !modal) return;
    function openSop() { modal.classList.remove('hidden'); document.body.style.overflow = 'hidden'; }
    function closeSop() { modal.classList.add('hidden'); document.body.style.overflow = ''; }
    btn.addEventListener('click', openSop);
    if (closeBtn) closeBtn.addEventListener('click', closeSop);
    if (backdrop) backdrop.addEventListener('click', closeSop);
    document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeSop(); });
})();
</script>
