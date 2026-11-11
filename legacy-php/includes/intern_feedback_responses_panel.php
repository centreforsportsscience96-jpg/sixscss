<?php
/**
 * Shared UI: intern feedback list or single submission detail.
 * Expects: $ifb_rows (array), $ifb_detail (array|null), $ifb_base_url (string, no trailing id).
 */
$ifb_rows = $ifb_rows ?? [];
$ifb_detail = isset($ifb_detail) && is_array($ifb_detail) ? $ifb_detail : null;
$ifb_base_url = isset($ifb_base_url) ? (string)$ifb_base_url : 'intern_feedback_responses.php';
$ifb_q = (strpos($ifb_base_url, '?') !== false) ? '&' : '?';
?>
<?php if (!empty($ifb_detail)): ?>
    <?php
    $qlist = json_decode((string)($ifb_detail['questions_json'] ?? '[]'), true);
    if (!is_array($qlist)) {
        $qlist = [];
    }
    $ans = json_decode((string)($ifb_detail['answers_json'] ?? '{}'), true);
    if (!is_array($ans)) {
        $ans = [];
    }
    ?>
    <a href="<?php echo htmlspecialchars($ifb_base_url); ?>" class="text-sm font-bold text-[#005af5] mb-4 inline-block">&larr; All responses</a>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 bg-slate-50/80">
            <h2 class="text-lg font-black"><?php echo htmlspecialchars($ifb_detail['form_title'] ?? ''); ?></h2>
            <p class="text-sm text-slate-600 mt-1"><?php echo htmlspecialchars($ifb_detail['full_name'] ?? ''); ?> · <?php echo htmlspecialchars($ifb_detail['email'] ?? ''); ?></p>
            <p class="text-xs text-slate-400 font-bold mt-2"><?php echo date('M j, Y g:i A', strtotime($ifb_detail['submitted_at'])); ?></p>
        </div>
        <div class="p-6 space-y-6">
            <?php foreach ($qlist as $q): ?>
                <?php if (!is_array($q) || empty($q['id'])) {
                    continue;
                } ?>
                <?php
                $qid = (string)$q['id'];
                $label = (string)($q['title'] ?? 'Question');
                $val = $ans[$qid] ?? null;
                ?>
                <div class="border border-slate-100 rounded-xl p-4">
                    <p class="text-sm font-bold text-slate-800"><?php echo htmlspecialchars($label); ?></p>
                    <div class="mt-2 text-sm text-slate-600 whitespace-pre-wrap"><?php
                    if (is_array($val)) {
                        echo htmlspecialchars(implode(', ', $val));
                    } else {
                        echo htmlspecialchars((string)$val);
                    }
                    ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php else: ?>
    <?php if (count($ifb_rows) === 0): ?>
        <p class="text-center text-slate-500 font-bold py-16">No feedback submissions yet.</p>
    <?php else: ?>
        <div class="mb-4">
            <label for="ifbSubmissionsSearch" class="sr-only">Search feedback submissions</label>
            <div class="relative max-w-xl">
                <input type="search" id="ifbSubmissionsSearch" autocomplete="off" placeholder="Filter by name, email, form, or date…" class="w-full bg-slate-50 border border-slate-200 rounded-xl py-3 pl-4 pr-10 text-sm font-medium text-[#0a192f] outline-none focus:ring-2 focus:ring-[#005af5]/25 focus:border-[#005af5] placeholder:text-slate-400">
                <div class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" aria-hidden="true">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                </div>
            </div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="bg-slate-50 text-[10px] font-black uppercase tracking-widest text-slate-400">
                        <th class="p-4">Intern</th>
                        <th class="p-4">Form</th>
                        <th class="p-4">Submitted</th>
                        <th class="p-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($ifb_rows as $row): ?>
                        <?php
                        $ifb_ts = strtotime($row['submitted_at'] ?? '');
                        $ifb_date_disp = $ifb_ts ? date('M j, Y g:i A', $ifb_ts) : '';
                        $ifb_search_blob = strtolower(trim(
                            ($row['full_name'] ?? '') . ' '
                            . ($row['email'] ?? '') . ' '
                            . ($row['form_title'] ?? '') . ' '
                            . $ifb_date_disp . ' '
                            . ($ifb_ts ? date('Y-m-d H:i', $ifb_ts) : '') . ' '
                            . (string)($row['id'] ?? '')
                        ));
                        ?>
                        <tr class="hover:bg-slate-50/80 ifb-submission-row" data-search="<?php echo htmlspecialchars($ifb_search_blob, ENT_QUOTES, 'UTF-8'); ?>">
                            <td class="p-4 font-bold"><?php echo htmlspecialchars($row['full_name']); ?></td>
                            <td class="p-4 text-slate-600"><?php echo htmlspecialchars($row['form_title']); ?></td>
                            <td class="p-4 text-slate-500"><?php echo htmlspecialchars($ifb_date_disp); ?></td>
                            <td class="p-4 text-right">
                                <a href="<?php echo htmlspecialchars($ifb_base_url . $ifb_q . 'id=' . (int)$row['id']); ?>" class="inline-block px-3 py-1.5 bg-[#0a192f] text-white rounded-lg text-xs font-black uppercase tracking-widest">View</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr id="ifbNoMatchRow" class="hidden">
                        <td colspan="4" class="p-12 text-center text-slate-400 text-sm font-semibold">No submissions match your filter.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <script>
        (function () {
            var input = document.getElementById('ifbSubmissionsSearch');
            var rows = document.querySelectorAll('tr.ifb-submission-row');
            var noMatch = document.getElementById('ifbNoMatchRow');
            if (!input || !rows.length) return;
            function apply() {
                var q = (input.value || '').trim().toLowerCase();
                var visible = 0;
                rows.forEach(function (tr) {
                    var text = tr.getAttribute('data-search') || '';
                    var show = q === '' || text.indexOf(q) !== -1;
                    tr.style.display = show ? '' : 'none';
                    if (show) visible++;
                });
                if (noMatch) noMatch.classList.toggle('hidden', visible > 0 || q === '');
            }
            input.addEventListener('input', apply);
            input.addEventListener('search', apply);
        })();
        </script>
    <?php endif; ?>
<?php endif; ?>
