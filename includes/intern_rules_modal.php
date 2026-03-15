<!-- Floating Rules & Regulations button (left of FAQ) -->
<button type="button" id="internRulesBtn" class="fixed bottom-6 right-24 z-40 w-14 h-14 rounded-full bg-blue-600 hover:bg-blue-500 text-white font-bold shadow-lg hover:shadow-xl transition flex items-center justify-center text-xl" title="Rules &amp; Regulations">📜</button>

<!-- Rules & Regulations modal -->
<div id="internRulesModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="fixed inset-0 bg-black/70 transition-opacity" id="internRulesBackdrop"></div>
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-3xl max-h-[90vh] flex flex-col bg-gray-800 border border-gray-700 rounded-2xl shadow-xl">
            <div class="flex items-center justify-between p-4 border-b border-gray-700 shrink-0">
                <div>
                    <h2 class="text-xl font-bold text-white">Rules and Regulations for the Interns</h2>
                    <p class="text-gray-400 text-sm mt-0.5">SIXS S Sports Solutions - Center for Sports Science, Kanteerava Stadium, Bangalore</p>
                </div>
                <button type="button" id="internRulesClose" class="p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition" aria-label="Close">✕</button>
            </div>
            <div class="p-4 md:p-6 overflow-y-auto flex-1">
                <ul class="space-y-3 list-disc list-inside pl-2 text-gray-300 text-sm leading-relaxed">
                    <li>Interns must maintain personal and workplace hygiene at all times.</li>
                    <li>Replace all equipment (mats, bands, weights, electrodes etc.) to their designated place after every use.</li>
                    <li><strong class="text-white">Report on time as per the assigned schedule.</strong> Maximum reporting time: 9:30 am. Late arrivals beyond 10 minutes require prior intimation; otherwise 1 day of extension.</li>
                    <li>Students are eligible to take <strong class="text-white">1 Sick Leave and 1 Casual Leave</strong> in the period of internship. Extension will be at the end of their internship only if more than 2 days of leave.</li>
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
                    <li><strong class="text-amber-400">Any violation of rules, misconduct, or negligence may lead to termination of internship.</strong></li>
                    <li>Certificate completion: 3 months.</li>
                    <li><strong class="text-white">No photos &amp; videos of patients</strong> to be taken without written consent from Centre &amp; Athlete.</li>
                </ul>
                <div class="pt-6 mt-6 border-t border-gray-700">
                    <p class="text-gray-400 font-semibold mb-2">Any information regarding internship, contact:</p>
                    <p class="text-yellow-400 font-medium">Dr. Gayatri / Dr. Pravallika</p>
                    <p class="text-white mt-1">+91 9730324664 / 7286906307</p>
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
