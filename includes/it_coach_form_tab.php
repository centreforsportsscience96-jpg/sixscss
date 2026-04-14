<?php
/**
 * Forms Hub → Coach registration form tab (Google Forms–style builder).
 * Submissions go to Onboard Hub → Coach tab and send email from registrations@ilitmysport.com.
 */
$qjson = '[]';
$sq = $conn->query("SELECT setting_value FROM coach_form_settings WHERE setting_key = 'questions_json'");
if ($sq && $r = $sq->fetch_assoc()) {
    $qjson = (string)$r['setting_value'];
}

// Force update in builder if old schema is detected
if ($qjson !== '[]' && $qjson !== '' && $qjson !== 'null' && strpos($qjson, 'middleName') === false) {
    $qjson = '[]';
}

$default_fields = [
    ["id" => "firstName", "type" => "short", "title" => "First Name", "required" => true],
    ["id" => "middleName", "type" => "short", "title" => "Middle Name", "required" => false],
    ["id" => "lastName", "type" => "short", "title" => "Last Name", "required" => true],
    ["id" => "dob", "type" => "date", "title" => "Date of Birth", "required" => true],
    ["id" => "age", "type" => "number", "title" => "Age", "required" => false],
    ["id" => "gender", "type" => "multiple_choice", "title" => "Gender", "required" => true, "options" => ["Male", "Female", "Other", "Prefer not to say"]],
    ["id" => "nationality", "type" => "short", "title" => "Nationality", "required" => true],
    ["id" => "language", "type" => "short", "title" => "Primary Language", "required" => true],
    ["id" => "email", "type" => "email", "title" => "Primary Email Address", "required" => true],
    ["id" => "phone", "type" => "tel", "title" => "Mobile Number", "required" => true],
    ["id" => "address1", "type" => "short", "title" => "Work Address Line 1", "required" => true],
    ["id" => "address2", "type" => "short", "title" => "Address Line 2", "required" => false],
    ["id" => "pin", "type" => "short", "title" => "PIN Code", "required" => true],
    ["id" => "city", "type" => "short", "title" => "City", "required" => true],
    ["id" => "state", "type" => "short", "title" => "State", "required" => true],
    ["id" => "sport", "type" => "short", "title" => "Primary Sport(s)", "required" => true],
    ["id" => "experience", "type" => "number", "title" => "Years of Experience", "required" => true],
    ["id" => "role", "type" => "multiple_choice", "title" => "Coaching Specialization/Role", "required" => true, "options" => ["Head Coach", "Assistant Coach", "Strength & Conditioning Coach", "Technical/Skills Coach", "Rehab Specialist", "Other"]],
    ["id" => "level", "type" => "multiple_choice", "title" => "Coaching Level", "required" => true, "options" => ["Elite/Professional", "National", "State", "Collegiate/University", "Youth/Academy", "Amateur"]],
    ["id" => "certifications", "type" => "paragraph", "title" => "Certifications & Licenses", "required" => false],
    ["id" => "club", "type" => "multiple_choice", "title" => "Current Club / Team / Academy Name", "required" => true, "options" => ["ROOTS Academy", "Other"]],
    ["id" => "instType", "type" => "multiple_choice", "title" => "Institution Type", "required" => true, "options" => ["DYES", "Government", "Private Academy", "School/University", "Independent/Freelance"]],
    ["id" => "dyesLocation", "type" => "multiple_choice", "title" => "DYES Location (If applicable)", "required" => false, "options" => ["Bengaluru", "Mysuru", "Belagavi", "Dharwad", "Kalaburagi", "Mangaluru", "Other"]],
    ["id" => "consent", "type" => "checkbox", "title" => "Consent Declaration: I confirm I have permission from the athlete/parent to receive sensitive medical and performance reports.", "required" => true]
];

if ($qjson === '[]' || $qjson === '' || $qjson === 'null') {
    $qjson = json_encode($default_fields);
}

$coach_questions_decoded = json_decode($qjson, true);
if (!is_array($coach_questions_decoded)) {
    $coach_questions_decoded = [];
}
?>
<div class="max-w-4xl mx-auto space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-lg font-black text-[#0a192f]">Coach Registration Form</h2>
            <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Configure fields for the public coach registration gateway</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="coach_registration_form.php" target="_blank" class="px-4 py-2.5 bg-[#005af5] text-white rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-blue-600">Open in New Tab</a>
        </div>
    </div>

    <!-- Live Preview Iframe -->
    <div class="rounded-3xl border-4 border-slate-200 shadow-2xl overflow-hidden bg-white mb-8">
        <div class="bg-slate-100 px-6 py-3 border-b border-slate-200 flex items-center justify-between">
            <span class="text-[10px] font-black text-slate-500 uppercase tracking-widest">Live Preview (Public View)</span>
            <div class="flex gap-1.5">
                <div class="w-2 h-2 rounded-full bg-red-400"></div>
                <div class="w-2 h-2 rounded-full bg-amber-400"></div>
                <div class="w-2 h-2 rounded-full bg-emerald-400"></div>
            </div>
        </div>
        <iframe src="coach_registration_form.php" class="w-full h-[500px] border-0"></iframe>
    </div>

    <!-- Google Forms–style editor -->
    <div class="rounded-xl overflow-hidden border border-blue-200 shadow-lg bg-[#f0f4f8]">
        <div class="bg-[#005af5] text-white px-6 py-8">
            <p class="text-[10px] font-black uppercase tracking-[0.2em] opacity-90 mb-2">Form Schema Builder</p>
            <p class="text-xs opacity-80 mb-4">treat it like a google form. Submissions appear in the Onboard Hub.</p>
        </div>
        <form method="post" action="it_joining_form.php?tab=coach" id="coach-form-builder-form" class="p-4 md:p-8 space-y-4" autocomplete="off">
            <input type="hidden" name="coach_form_save" value="1">
            <input type="hidden" name="coach_form_questions_json" id="coach_form_questions_json" value="">

            <div class="bg-white rounded-xl border border-slate-200/80 shadow-sm p-6 -mt-10 relative z-10">
                <h3 class="text-sm font-black text-[#0a192f] uppercase tracking-widest">Global Identifiers</h3>
                <p class="text-[10px] text-slate-400 font-bold mt-1">Email and Name are used to provision access.</p>
            </div>

            <div id="coach-questions-root" class="space-y-4"></div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" id="coach-add-question" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full border border-dashed border-slate-300 bg-white text-sm font-medium text-[#5f6368] hover:bg-slate-50 hover:border-[#005af5] hover:text-[#005af5] transition-colors">
                    <span class="text-lg leading-none">+</span> Add custom field
                </button>
            </div>

            <div class="pt-4 flex flex-wrap gap-3 border-t border-slate-200 mt-8">
                <button type="submit" class="px-6 py-3 bg-[#0a192f] hover:bg-slate-800 text-white rounded-lg text-sm font-bold shadow">Save Form Layout</button>
                <a href="it_joining_form.php?tab=coach" class="px-6 py-3 bg-white border border-slate-300 rounded-lg text-sm font-medium text-[#5f6368] hover:bg-slate-50">Reset</a>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var parsed = <?php echo json_encode($coach_questions_decoded, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    var root = document.getElementById('coach-questions-root');
    var hiddenJson = document.getElementById('coach_form_questions_json');
    var form = document.getElementById('coach-form-builder-form');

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
        var opts = (options && options.length) ? options : ['Option 1', 'Option 2'];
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
        addBtn.className = 'text-xs font-bold text-[#005af5] mt-2 block';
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
            '<option value="email">Email</option>' +
            '<option value="tel">Phone</option>' +
            '<option value="date">Date</option>' +
            '<option value="paragraph">Paragraph</option>' +
            '<option value="multiple_choice">Multiple choice</option>' +
            '<option value="checkboxes">Checkboxes</option>' +
            '<option value="checkbox">Single Consent Check</option>' +
            '</select>' +
            '<button type="button" data-remove class="text-slate-400 hover:text-red-500 text-sm font-bold">Remove</button>' +
            '</div>' +
            '<input type="text" data-field="title" class="w-full text-base border-0 border-b border-slate-100 focus:border-[#005af5] outline-none pb-2 mb-4" placeholder="Question" value="">' +
            '<label class="flex items-center gap-2 text-sm text-slate-600 mb-4">' +
            '<input type="checkbox" data-field="required"> Required</label>' +
            '<div data-options-wrap class="hidden pl-2 border-l-2 border-blue-100"></div>';

        card.querySelector('[data-field="title"]').value = q.title || '';
        card.querySelector('[data-field="type"]').value = q.type || 'short';
        card.querySelector('[data-field="required"]').checked = !!q.required;

        function toggleType() {
            var t = card.querySelector('[data-field="type"]').value;
            var ow = card.querySelector('[data-options-wrap]');
            if (t === 'multiple_choice' || t === 'checkboxes') {
                ow.classList.remove('hidden');
                renderOptionInputs(card, q.options);
            } else {
                ow.classList.add('hidden');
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
        renderCard(q);
    });

    document.getElementById('coach-add-question').addEventListener('click', function () {
        renderCard({ id: uid(), type: 'short', title: '', required: false });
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
