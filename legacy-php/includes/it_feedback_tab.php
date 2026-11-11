<?php
/**
 * Forms Hub → Feedback form tab (Google Forms–style builder).
 * Expects: $conn, $feedback_edit_row (array|null), $feedback_forms_list (mysqli_result|false)
 */
$edit = $feedback_edit_row ?? null;
$fid = isset($edit['id']) ? (int)$edit['id'] : 0;
$ftitle = htmlspecialchars((string)($edit['title'] ?? ''));
$fdesc = htmlspecialchars((string)($edit['description'] ?? ''));
$qjson = (string)($edit['questions_json'] ?? '[]');
if ($qjson === '' || $qjson === 'null') {
    $qjson = '[]';
}
$feedback_questions_decoded = json_decode($qjson, true);
if (!is_array($feedback_questions_decoded)) {
    $feedback_questions_decoded = [];
}
?>
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-lg font-black text-[#0a192f]">Intern feedback form</h2>
            <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Published forms appear on the intern Internship Program page</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="intern_feedback_responses.php" class="px-4 py-2.5 bg-[#0a192f] text-white rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-slate-800">View responses</a>
            <a href="it_joining_form.php?tab=feedback" class="px-4 py-2.5 bg-white border border-slate-200 text-slate-600 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-slate-50">New form</a>
        </div>
    </div>

    <?php if ($feedback_forms_list && $feedback_forms_list->num_rows > 0): ?>
        <?php $feedback_forms_list->data_seek(0); ?>
        <div class="bg-white/90 border border-white/50 rounded-2xl p-6 shadow-sm">
            <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-3">Saved forms</p>
            <ul class="divide-y divide-slate-100">
                <?php while ($fr = $feedback_forms_list->fetch_assoc()): ?>
                    <li class="py-3 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-bold text-[#0a192f]"><?php echo htmlspecialchars($fr['title'] ?: 'Untitled'); ?></span>
                            <span class="text-xs text-slate-400 ml-2"><?php echo !empty($fr['is_published']) ? '● Live' : 'Draft'; ?></span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="it_joining_form.php?tab=feedback&feedback_edit=<?php echo (int)$fr['id']; ?>" class="text-[10px] font-black uppercase tracking-widest text-[#005af5]">Edit</a>
                            <form method="post" class="inline" onsubmit="return confirm('Publish this form for interns? Other published forms will be unpublished.');">
                                <input type="hidden" name="intern_feedback_publish_id" value="<?php echo (int)$fr['id']; ?>">
                                <button type="submit" class="text-[10px] font-black uppercase tracking-widest text-emerald-600 bg-transparent border-0 cursor-pointer p-0">Publish</button>
                            </form>
                            <form method="post" class="inline" onsubmit="return confirm('Delete this form and all its submissions?');">
                                <input type="hidden" name="intern_feedback_delete_id" value="<?php echo (int)$fr['id']; ?>">
                                <button type="submit" class="text-[10px] font-black uppercase tracking-widest text-red-500 bg-transparent border-0 cursor-pointer p-0">Delete</button>
                            </form>
                        </div>
                    </li>
                <?php endwhile; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- Google Forms–style editor -->
    <div class="rounded-xl overflow-hidden border border-violet-200 shadow-lg bg-[#f3edf7]">
        <div class="bg-[#673ab7] text-white px-6 py-8">
            <p class="text-[10px] font-black uppercase tracking-[0.2em] opacity-90 mb-2">Feedback form</p>
            <p class="text-xs opacity-80 mb-4">Design how interns will see questions (one published form at a time)</p>
        </div>
        <form method="post" action="it_joining_form.php?tab=feedback" id="intern-feedback-builder-form" class="p-4 md:p-8 space-y-4" autocomplete="off">
            <input type="hidden" name="intern_feedback_save" value="1">
            <input type="hidden" name="intern_feedback_id" value="<?php echo $fid; ?>">
            <input type="hidden" name="intern_feedback_questions_json" id="intern_feedback_questions_json" value="">

            <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6 -mt-10 relative z-10">
                <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Form title</label>
                <input type="text" name="intern_feedback_title" id="intern_feedback_title" required value="<?php echo $ftitle; ?>" placeholder="Untitled form" class="w-full text-2xl font-normal text-[#202124] border-0 border-b border-transparent hover:border-slate-200 focus:border-[#673ab7] focus:ring-0 outline-none pb-2 bg-transparent placeholder:text-slate-300">
                <label class="block text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2 mt-6">Form description</label>
                <textarea name="intern_feedback_description" rows="2" placeholder="Form description" class="w-full text-sm text-slate-600 border-0 border-b border-transparent hover:border-slate-200 focus:border-[#673ab7] focus:ring-0 outline-none resize-y bg-transparent"><?php echo $fdesc; ?></textarea>
            </div>

            <div id="feedback-questions-root" class="space-y-4"></div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" id="feedback-add-question" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full border border-dashed border-slate-300 bg-white text-sm font-medium text-[#5f6368] hover:bg-slate-50 hover:border-[#673ab7] hover:text-[#673ab7] transition-colors">
                    <span class="text-lg leading-none">+</span> Add question
                </button>
            </div>

            <div class="pt-4 flex flex-wrap gap-3">
                <button type="submit" class="px-6 py-3 bg-[#673ab7] hover:bg-[#5e35b1] text-white rounded-lg text-sm font-bold shadow">Save draft</button>
                <a href="it_joining_form.php?tab=feedback" class="px-6 py-3 bg-white border border-slate-300 rounded-lg text-sm font-medium text-[#5f6368] hover:bg-slate-50">Cancel</a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var parsed = <?php echo json_encode($feedback_questions_decoded, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    if (!Array.isArray(parsed) || parsed.length === 0) {
        parsed = [{ id: 'q_' + Date.now(), type: 'short', title: '', required: false, options: ['Option 1', 'Option 2', 'Option 3'] }];
    }

    var root = document.getElementById('feedback-questions-root');
    var hiddenJson = document.getElementById('intern_feedback_questions_json');
    var form = document.getElementById('intern-feedback-builder-form');

    function uid() { return 'q_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7); }

    function state() {
        var cards = root.querySelectorAll('[data-qid]');
        var out = [];
        cards.forEach(function (card) {
            var qid = card.getAttribute('data-qid');
            var typeEl = card.querySelector('[data-field="type"]');
            var titleEl = card.querySelector('[data-field="title"]');
            var reqEl = card.querySelector('[data-field="required"]');
            var type = typeEl ? typeEl.value : 'short';
            var title = titleEl ? titleEl.value.trim() : '';
            var required = reqEl && reqEl.checked;
            var q = { id: qid, type: type, title: title, required: required };
            if (type === 'multiple_choice' || type === 'checkboxes') {
                var opts = [];
                card.querySelectorAll('[data-option]').forEach(function (inp) {
                    opts.push(inp.value.trim());
                });
                q.options = opts.filter(function (o) { return o !== ''; });
                if (q.options.length === 0) q.options = ['Option 1'];
            }
            out.push(q);
        });
        return out;
    }

    function syncHidden() {
        hiddenJson.value = JSON.stringify(state());
    }

    function refreshOptionLetterLabels(wrap) {
        var rows = wrap.querySelectorAll('[data-option-row]');
        rows.forEach(function (row, i) {
            var lab = row.querySelector('[data-option-letter]');
            if (lab) lab.textContent = String.fromCharCode(65 + i);
        });
    }

    function renderOptionInputs(card, options) {
        var wrap = card.querySelector('[data-options-wrap]');
        if (!wrap) return;
        wrap.innerHTML = '';
        var opts = (options && options.length) ? options : ['Option 1', 'Option 2', 'Option 3'];
        opts.forEach(function (opt, i) {
            var row = document.createElement('div');
            row.className = 'flex items-center gap-2 mb-2';
            row.setAttribute('data-option-row', '1');
            row.innerHTML =
                '<span data-option-letter class="text-slate-400 w-6 text-center shrink-0">' + String.fromCharCode(65 + i) + '</span>' +
                '<input type="text" data-option class="flex-1 min-w-0 border border-slate-200 rounded-lg px-3 py-2 text-sm">' +
                '<button type="button" data-remove-option class="shrink-0 w-9 h-9 rounded-lg border border-slate-200 text-slate-400 hover:text-red-600 hover:border-red-200 text-lg leading-none" title="Remove option">&times;</button>';
            row.querySelector('[data-option]').value = opt || '';
            row.querySelector('[data-remove-option]').addEventListener('click', function () {
                var inputs = wrap.querySelectorAll('[data-option]');
                if (inputs.length <= 1) return;
                row.remove();
                refreshOptionLetterLabels(wrap);
                syncHidden();
            });
            wrap.appendChild(row);
        });
        var addBtn = document.createElement('button');
        addBtn.type = 'button';
        addBtn.className = 'text-xs font-bold text-[#673ab7] mt-2 block';
        addBtn.textContent = 'Add option';
        addBtn.addEventListener('click', function () {
            var n = wrap.querySelectorAll('[data-option]').length;
            var row = document.createElement('div');
            row.className = 'flex items-center gap-2 mb-2';
            row.setAttribute('data-option-row', '1');
            row.innerHTML =
                '<span data-option-letter class="text-slate-400 w-6 text-center shrink-0">' + String.fromCharCode(65 + n) + '</span>' +
                '<input type="text" data-option class="flex-1 min-w-0 border border-slate-200 rounded-lg px-3 py-2 text-sm" value="">' +
                '<button type="button" data-remove-option class="shrink-0 w-9 h-9 rounded-lg border border-slate-200 text-slate-400 hover:text-red-600 hover:border-red-200 text-lg leading-none" title="Remove option">&times;</button>';
            row.querySelector('[data-remove-option]').addEventListener('click', function () {
                var inputs = wrap.querySelectorAll('[data-option]');
                if (inputs.length <= 1) return;
                row.remove();
                refreshOptionLetterLabels(wrap);
                syncHidden();
            });
            wrap.insertBefore(row, addBtn);
            refreshOptionLetterLabels(wrap);
            syncHidden();
        });
        wrap.appendChild(addBtn);
    }

    function renderCard(q) {
        var card = document.createElement('div');
        card.className = 'bg-white rounded-xl border border-slate-200 shadow-sm p-6 relative';
        card.setAttribute('data-qid', q.id);
        card.innerHTML =
            '<div class="flex justify-between items-start gap-2 mb-4">' +
            '<select data-field="type" class="text-xs font-bold uppercase tracking-widest border border-slate-200 rounded-lg px-2 py-1.5 text-[#5f6368]">' +
            '<option value="short">Short answer</option>' +
            '<option value="paragraph">Paragraph</option>' +
            '<option value="multiple_choice">Multiple choice</option>' +
            '<option value="checkboxes">Checkboxes</option>' +
            '<option value="linear_scale">Linear scale</option>' +
            '</select>' +
            '<button type="button" data-remove class="text-slate-400 hover:text-red-500 text-sm font-bold">Remove</button>' +
            '</div>' +
            '<input type="text" data-field="title" class="w-full text-base border-0 border-b border-slate-100 focus:border-[#673ab7] outline-none pb-2 mb-4" placeholder="Question" value="">' +
            '<label class="flex items-center gap-2 text-sm text-slate-600 mb-4">' +
            '<input type="checkbox" data-field="required"> Required</label>' +
            '<div data-options-wrap class="hidden pl-2 border-l-2 border-violet-100"></div>' +
            '<div data-scale-wrap class="hidden text-sm text-slate-500">Scale 1–5 (fixed)</div>';

        card.querySelector('[data-field="title"]').value = q.title || '';
        card.querySelector('[data-field="type"]').value = q.type || 'short';
        card.querySelector('[data-field="required"]').checked = !!q.required;

        function toggleType() {
            var t = card.querySelector('[data-field="type"]').value;
            var ow = card.querySelector('[data-options-wrap]');
            var sw = card.querySelector('[data-scale-wrap]');
            if (t === 'multiple_choice' || t === 'checkboxes') {
                ow.classList.remove('hidden');
                sw.classList.add('hidden');
                renderOptionInputs(card, q.options);
            } else if (t === 'linear_scale') {
                ow.classList.add('hidden');
                sw.classList.remove('hidden');
            } else {
                ow.classList.add('hidden');
                sw.classList.add('hidden');
            }
        }
        card.querySelector('[data-field="type"]').addEventListener('change', toggleType);
        card.querySelector('[data-remove]').addEventListener('click', function () {
            card.remove();
            syncHidden();
        });
        [card.querySelector('[data-field="title"]'), card.querySelector('[data-field="required"]')].forEach(function (el) {
            if (el) el.addEventListener('input', syncHidden);
            if (el) el.addEventListener('change', syncHidden);
        });
        toggleType();
        root.appendChild(card);
    }

    parsed.forEach(function (q) {
        if (!q.id) q.id = uid();
        if (!q.options) q.options = ['Option 1', 'Option 2', 'Option 3'];
        renderCard(q);
    });

    document.getElementById('feedback-add-question').addEventListener('click', function () {
        renderCard({ id: uid(), type: 'short', title: '', required: false, options: ['Option 1', 'Option 2', 'Option 3'] });
        syncHidden();
    });

    root.addEventListener('input', function (e) {
        if (e.target.matches('[data-option]')) syncHidden();
    });
    root.addEventListener('change', syncHidden);

    form.addEventListener('submit', function () {
        syncHidden();
    });
    syncHidden();
})();
</script>
