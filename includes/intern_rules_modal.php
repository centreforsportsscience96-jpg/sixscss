<!-- Floating Rules & Regulations button (left of FAQ) -->
<button type="button" id="internRulesBtn" class="fixed bottom-6 right-24 z-40 w-14 h-14 rounded-2xl bg-white border border-slate-200 text-slate-900 font-bold shadow-2xl hover:bg-slate-50 transition-all flex items-center justify-center group" title="Open Rules & Regs">
    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="text-blue-600 group-hover:scale-110 transition-transform"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
</button>

<!-- Rules & Regulations modal -->
<div id="internRulesModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="fixed inset-0 bg-black/70 transition-opacity" id="internRulesBackdrop"></div>
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-3xl max-h-[90vh] flex flex-col bg-white border border-slate-200 rounded-[2.5rem] shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between p-6 border-b border-slate-50 shrink-0 bg-slate-50/50">
                <div>
                    <h2 class="text-xl font-black text-slate-800 tracking-tight uppercase">Rules and Regulations</h2>
                    <p class="text-slate-400 text-[0.65rem] font-bold mt-1 uppercase tracking-widest">SIXS S Sports Solutions - Center for Sports Science</p>
                </div>
                <button type="button" id="internRulesClose" class="p-2 rounded-xl text-slate-400 hover:text-slate-600 hover:bg-white transition-all border border-transparent hover:border-slate-200" aria-label="Close">✕</button>
            </div>
            <div class="p-6 md:p-10 overflow-y-auto flex-1">
                <ul class="space-y-4 list-disc list-inside pl-2 text-slate-600 text-sm leading-relaxed font-medium">
                    <li>Interns must maintain personal and workplace hygiene at all times.</li>
                    <li>Replace all equipment (mats, bands, weights, electrodes etc.) to their designated place after every use.</li>
                    <li><strong class="text-slate-900">Report on time as per the assigned schedule.</strong> Maximum reporting time: 9:30 am. Late arrivals beyond 10 minutes require prior intimation; otherwise 1 day of extension.</li>
                    <li>Students are eligible to take <strong class="text-slate-900">1 Sick Leave and 1 Casual Leave</strong> in the period of internship. Extension will be at the end of their internship only if more than 2 days of leave.</li>
                    <li>Attendance will be recorded daily and considered for completion certificate eligibility.</li>
                    <li>Maintain professional behavior with clients, staff, and athletes.</li>
                    <li>Use polite language and maintain confidentiality of patient information.</li>
                    <li>Mobile phone use during working hours is strictly limited to clinical purposes.</li>
                    <li>Always assist under supervision and avoid independent decision-making without senior guidance.</li>
                    <li>Record treatment notes accurately and update the therapist in charge.</li>
                    <li>Handle all equipment with care and report any malfunction immediately.</li>
                    <li>Participate actively in case discussions, demonstrations, and classes.</li>
                    <li>Maintain a weekly logbook of clinical activities and learning outcomes.</li>
                    <li>Seek feedback regularly to improve knowledge and skills.</li>
                    <li>Interns must wear sports attire and closed-toe shoes.</li>
                    <li>Long hair must be tied neatly; nails must be trimmed.</li>
                    <li>No strong perfumes, flashy accessories, or casual attire allowed.</li>
                    <li>Always greet patients politely and explain procedures clearly.</li>
                    <li>Immediately inform staff in case of injury, spillage, or any unsafe situation.</li>
                    <li>Never operate electrical or mechanical equipment without prior instruction.</li>
                    <li>Maintain daily patient records in prescribed formats.</li>
                    <li>Submit reports or assignments by the given deadlines.</li>
                    <li><strong class="text-red-400">Any violation of rules, misconduct, or negligence may lead to termination of internship.</strong></li>
                    <li>Certificate completion: 3 months.</li>
                    <li><strong class="text-slate-900">No photos &amp; videos of patients</strong> to be taken without written consent from Centre &amp; Athlete.</li>
                </ul>
                <div class="pt-8 mt-8 border-t border-slate-100">
                    <p class="text-slate-400 font-bold text-[0.65rem] uppercase tracking-widest mb-3">Any information regarding internship, contact:</p>
                    <div class="flex flex-col md:flex-row gap-4">
                        <div class="px-4 py-2 bg-slate-100 rounded-xl text-slate-700 font-bold text-xs flex items-center gap-2">
                             <span class="text-blue-600 font-black">Dr. Gayatri / Dr. Pravallika</span>
                        </div>
                        <div class="px-4 py-2 bg-slate-100 rounded-xl text-slate-700 font-bold text-xs">
                             +91 9730324664 / 7286906307
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function() {
    var btn = document.getElementById('internRulesBtn');
    var modal = document.getElementById('internRulesModal');
    var backdrop = document.getElementById('internRulesBackdrop');
    var closeBtn = document.getElementById('internRulesClose');
    if (!btn || !modal) return;
    function openRules() { modal.classList.remove('hidden'); document.body.style.overflow = 'hidden'; }
    function closeRules() { modal.classList.add('hidden'); document.body.style.overflow = ''; }
    btn.addEventListener('click', openRules);
    if (closeBtn) closeBtn.addEventListener('click', closeRules);
    if (backdrop) backdrop.addEventListener('click', closeRules);
    modal.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeRules(); });
})();
</script>
