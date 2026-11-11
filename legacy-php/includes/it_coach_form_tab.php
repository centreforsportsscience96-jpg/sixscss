<?php
/**
 * Forms Hub -> Coach tab
 * Schema builder removed.
 * IT now works directly with the real coach registration form.
 */
?>
<div class="max-w-6xl mx-auto space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-lg font-black text-[#0a192f]">Coach Registration Form</h2>
            <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">
                Direct form access for IT. No schema builder.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" id="coach-form-reload-btn" class="px-4 py-2.5 bg-white border border-slate-300 rounded-xl text-[10px] font-black uppercase tracking-widest text-slate-600 hover:bg-slate-50">
                Reload Form
            </button>
            <a href="coach_registration_form.php" target="_blank" class="px-4 py-2.5 bg-[#005af5] text-white rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-blue-600">
                Open in New Tab
            </a>
        </div>
    </div>

    <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
        <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/80 flex items-center justify-between">
            <span class="text-[10px] font-black text-slate-500 uppercase tracking-widest">Coach Registration Form (Editable View)</span>
            <span class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">Submissions go to IT Onboard -> Coach</span>
        </div>
        <iframe
            id="coach-form-frame"
            src="coach_registration_form.php"
            class="w-full h-[80vh] min-h-[650px] border-0 bg-white"
            title="Coach Registration Form"
        ></iframe>
    </div>
</div>

<script>
(function () {
    var reloadBtn = document.getElementById('coach-form-reload-btn');
    var frame = document.getElementById('coach-form-frame');
    if (!reloadBtn || !frame) return;

    reloadBtn.addEventListener('click', function () {
        var src = 'coach_registration_form.php?t=' + Date.now();
        frame.setAttribute('src', src);
    });
})();
</script>
