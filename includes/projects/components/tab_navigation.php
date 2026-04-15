<?php
declare(strict_types=1);
?>
<div class="flex flex-wrap gap-2" id="nav-tabs">
    <?php foreach ($projects_visible_tabs as $tab_id => $tab_meta): ?>
        <button onclick="switchTab('<?php echo htmlspecialchars($tab_id, ENT_QUOTES, 'UTF-8'); ?>')"
            id="tab-btn-<?php echo htmlspecialchars($tab_id, ENT_QUOTES, 'UTF-8'); ?>"
            class="tab-btn px-4 py-2 rounded-xl text-xs font-bold bg-white text-slate-500 border border-slate-200 shadow-sm hover:bg-slate-50 transition-all">
            <?php echo htmlspecialchars($tab_meta['label'], ENT_QUOTES, 'UTF-8'); ?>
        </button>
    <?php endforeach; ?>
</div>
