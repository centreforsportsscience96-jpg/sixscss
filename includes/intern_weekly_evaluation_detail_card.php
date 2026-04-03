<?php
/**
 * Renders the score + ratings + comments card for a weekly eval row.
 * @var array $row DB row
 */
if (!function_exists('intern_weekly_evaluation_parse_row_columns')) {
    require_once __DIR__ . '/intern_weekly_evaluation_detail_helpers.php';
}
$__iw_cols = intern_weekly_evaluation_parse_row_columns($row);
$rating_cols = $__iw_cols['rating_cols'];
$text_cols = $__iw_cols['text_cols'];
unset($__iw_cols);
?>
<div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl overflow-hidden divide-y divide-white/50">
    <div class="px-6 py-6 bg-slate-800 border-b border-slate-700">
        <h2 class="text-[0.65rem] font-black text-slate-400 uppercase tracking-[0.2em] mb-2">Final Score</h2>
        <p class="text-4xl font-black text-emerald-400"><?php echo $row['final_score'] !== null ? htmlspecialchars((string) $row['final_score']) : '—'; ?></p>
    </div>

    <?php if (!empty($rating_cols)): ?>
    <div class="px-6 py-4">
        <h2 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-3">Ratings (1–5)</h2>
        <ul class="space-y-2 text-sm">
            <?php foreach ($rating_cols as $data): ?>
            <li class="flex justify-between gap-4 items-start text-[#0a192f]"><span class="min-w-0 flex-1"><?php echo htmlspecialchars($data['label']); ?></span><span class="font-semibold text-[#005af5] shrink-0 tabular-nums"><?php echo htmlspecialchars((string) $data['value']); ?></span></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <?php foreach ($text_cols as $data): ?>
    <div class="px-6 py-4">
        <h3 class="text-sm font-bold text-slate-500 uppercase tracking-wider mb-1"><?php echo htmlspecialchars($data['label']); ?></h3>
        <p class="text-[#0a192f] text-sm whitespace-pre-wrap"><?php echo htmlspecialchars((string) $data['value']); ?></p>
    </div>
    <?php endforeach; ?>
</div>
