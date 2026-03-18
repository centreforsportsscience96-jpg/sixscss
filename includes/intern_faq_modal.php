<?php
if (!isset($intern_faq_data)) {
    $intern_faq_data = [
        'How can a candidate join the internship program?' => 'A candidate can join either through the Batch Internship Program or as an Independent Intern.',
        'Is registration mandatory for all interns?' => 'Yes, both Batch and Independent interns are required to complete the registration process.',
        'What happens immediately after an intern registers?' => 'After successful registration, the intern is moved into the Front Desk Queue.',
        'What does the administrative team verify in the Front Desk Queue?' => 'They verify the intern\'s registration details and confirm their payment (if applicable).',
        'What is the strict prerequisite before an intern can be officially onboarded?' => 'Payment verification must be fully completed before the intern proceeds to the onboarding stage.',
        'Who is responsible for officially onboarding the interns into the system?' => 'The Front Desk team handles the official onboarding of the intern.',
        'How do interns get their system login credentials?' => 'During onboarding, login credentials are automatically generated and sent directly to the intern.',
        'What is an intern\'s system status once onboarding is complete?' => 'They are marked as an "Active Intern."',
        'Which department provides the intern with access to their digital dashboard?' => 'IT Support is responsible for enabling and providing access to the Intern Dashboard.',
        'What is the main purpose of the Intern Dashboard?' => 'It acts as the central working interface for interns to manage their profile, assessments, attendance, and tasks.',
        'What specific sections are available on the Intern Dashboard?' => 'The dashboard includes Profile, Pre-evaluation, Assessments, Attendance, Document Upload, and Progress Reports (which hold weekly and final assessment marks).',
        'Can interns submit their required documents through the system?' => 'Yes, the dashboard features a "Document Upload" section for this purpose.',
        'Are interns assigned to specific departments?' => 'Yes, interns are assigned to specific departments on a weekly basis.',
        'What are the primary departments interns are assigned to?' => 'They are assigned to Physiotherapy, Biomechanics, and Strength & Conditioning (S&C).',
        'How do interns learn during their weekly assignments?' => 'They learn through a mix of weekly classes and mentor-assigned practical tasks.',
        'Are interns left to work independently during tasks?' => 'No, they are mapped to mentors who supervise them and provide training.',
        'What kind of learning exposure does this structure provide?' => 'It ensures interns receive both theoretical (classes) and applied (practical tasks) learning exposure.',
        'What kind of tasks do interns receive from their departments?' => 'Interns receive departmental tasks which often involve assisting specialists with data entry.',
        'What specific data do interns enter into the system?' => 'Interns are responsible for entering specific athlete or session data.',
        'Where do interns enter this data?' => 'Data entry is completed through the Front Desk interface or a specific Data Entry module.',
        'Where does the data go after an intern submits it?' => 'The entered data becomes visible in specific athlete reports.',
        'Is the data entered by interns trusted automatically?' => 'No, all data entered by interns is strictly verified by the specialists.',
        'Why is specialist verification required for data entry?' => 'It ensures strict data accuracy and reinforces supervised, practical learning for the intern.',
        'How is intern performance monitored?' => 'Performance is continuously monitored through a structured weekly evaluation mechanism.',
        'How many core weekly evaluations are there?' => 'There are four: Week 1, Week 2, Week 3, and Week 4 evaluations.',
        'Are there any regular tests during the training weeks?' => 'Yes, a knowledge test is conducted every 6th day of the week.',
        'What elements make up the overall weekly performance tracking loop?' => 'The tracking loop combines practical task reviews, knowledge assessments (tests), and mentor feedback.',
        'Can interns view their weekly evaluation scores?' => 'Yes, they can check their weekly assessment marks in the Progress Reports section of their dashboard.',
        'Do practical tasks impact the weekly evaluation?' => 'Yes, a review of practical tasks is a core component of the weekly evaluation loop.',
        'What happens after all four weekly evaluations are completed?' => 'A Final Assessment is conducted for the intern.',
        'What makes up the "Total Evaluation"?' => 'The Total Evaluation is a combination of the weekly evaluations, the 6th-day tests, and the final assessments.',
        'Who reviews the intern\'s performance after the Total Evaluation is compiled?' => 'The Department Head of Department (HOD) reviews the intern\'s final performance.',
        'What is the specific role of the HOD in this stage?' => 'The HOD determines whether the intern is officially eligible for certification and further progression.',
        'Are the final evaluation marks visible to the intern?' => 'Yes, final assessment marks are displayed under the Progress Reports section on the Intern Dashboard.',
        'What is the first condition for receiving a certificate?' => 'The intern must first be deemed "Eligible" by the HOD after the final evaluations.',
        'If an intern is eligible, what is the next step for certificate issuance?' => 'The system checks the intern\'s fee payment status (for both independent and college interns).',
        'What happens if an eligible intern\'s fees are fully paid?' => 'The certificate is issued, and a certification email is immediately sent to the intern, successfully closing their process.',
        'What happens if an eligible intern has unpaid fees?' => 'Their access to the certificate is blocked.',
        'How is the intern notified about a blocked certificate?' => 'The system sends a notification email explaining that the certificate is blocked and requesting fee payment.',
        'Can an intern still get their certificate after it is blocked?' => 'Yes, the certificate will be automatically unblocked and issued once the payment is cleared.',
        'Do independent interns follow a different certification rule?' => 'No, the flow shows that independent interns also proceed to certificate issuance based on eligibility.',
        'What happens to highly successful (eligible) candidates after final assessments?' => 'Eligible candidates can be "Shortlisted" for future pathways within the organization.',
        'What are the three possible outcome pathways for a shortlisted intern?' => 'They can be placed on a Hire Plan, offered a Further Internship, or put on a Wait List.',
        'What does the "Hire Plan" pathway mean?' => 'It means the intern is being considered or offered a full-time employment opportunity.',
        'What is the "Further Internship" pathway?' => 'It is an extension of their current program, allowing them to gain more advanced experience.',
        'What does it mean if an intern is put on the "Wait List"?' => 'They have successfully passed the program and are eligible, but will be contacted when a suitable role or advanced internship opens up.',
        'What happens to interns who pass but are not shortlisted for these specific pathways?' => 'Their internship cycle officially concludes after they receive their certification.',
        'How does the system ensure continuous learning?' => 'It enforces a "Continuous Learning Loop" through constant weekly classes, mentor assignments, practical exposure, and real-time evaluation feedback.',
        'Does the Intern Dashboard facilitate this learning loop?' => 'Yes, by providing continuous access to pre-evaluations, current assessments, and progress reports.',
        'Why is the 6th-day test placed before the final assessment?' => 'It ensures that knowledge retention is tested consistently throughout the learning loop.',
    ];
}
?>
<!-- Floating FAQ button -->
<button type="button" id="internFaqBtn" class="fixed bottom-6 right-6 z-40 w-14 h-14 rounded-full bg-amber-500 hover:bg-amber-400 text-gray-900 font-bold shadow-lg hover:shadow-xl transition flex items-center justify-center text-lg" title="FAQ">❓</button>

<!-- FAQ modal -->
<div id="internFaqModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="fixed inset-0 bg-black/70 transition-opacity" id="internFaqBackdrop"></div>
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-3xl max-h-[90vh] flex flex-col bg-gray-800 border border-gray-700 rounded-2xl shadow-xl">
            <div class="flex items-center justify-between p-4 border-b border-gray-700 shrink-0">
                <h2 class="text-xl font-bold text-white">Frequently Asked Questions</h2>
                <button type="button" id="internFaqClose" class="p-2 rounded-lg text-gray-400 hover:text-white hover:bg-gray-700 transition" aria-label="Close">✕</button>
            </div>
            <div class="p-4 overflow-y-auto flex-1 space-y-4">
                <?php $n = 1; foreach ($intern_faq_data as $q => $a): ?>
                <div class="bg-gray-700/50 border border-gray-600 rounded-xl p-4">
                    <p class="text-amber-400 font-semibold text-sm mb-1">Q<?php echo $n; ?></p>
                    <p class="text-white font-medium mb-2"><?php echo htmlspecialchars($q); ?></p>
                    <p class="text-slate-500 text-sm"><span class="text-gray-500">Ans:</span> <?php echo nl2br(htmlspecialchars($a)); ?></p>
                </div>
                <?php $n++; endforeach; ?>
            </div>
        </div>
    </div>
</div>
<script>
(function() {
    var btn = document.getElementById('internFaqBtn');
    var modal = document.getElementById('internFaqModal');
    var backdrop = document.getElementById('internFaqBackdrop');
    var closeBtn = document.getElementById('internFaqClose');
    if (!btn || !modal) return;
    function openFaq() { modal.classList.remove('hidden'); document.body.style.overflow = 'hidden'; }
    function closeFaq() { modal.classList.add('hidden'); document.body.style.overflow = ''; }
    btn.addEventListener('click', openFaq);
    if (closeBtn) closeBtn.addEventListener('click', closeFaq);
    if (backdrop) backdrop.addEventListener('click', closeFaq);
    modal.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeFaq(); });
})();
</script>
