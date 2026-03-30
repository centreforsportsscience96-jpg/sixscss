<?php
// Embedded counselling form for view_profile.php. Expects: $counselling_reg_id, $counselling_mark_complete (bool), $counselling_submit_label
if (!isset($counselling_reg_id) || $counselling_reg_id <= 0) return;
$embed_reg_id = (int)$counselling_reg_id;
$embed_mark_complete = !empty($counselling_mark_complete);
$embed_label = isset($counselling_submit_label) ? $counselling_submit_label : 'Save Assessment & Package';
?>
<style>.counsel-embed .hidden { display: none !important; } .counsel-embed .fade-in { animation: counselFadeIn 0.4s ease-in-out; } @keyframes counselFadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }</style>
<div class="counsel-embed mt-10">
    <h2 class="text-xl font-bold border-b border-slate-200 pb-2 mb-6 flex items-center gap-2">
        <span class="text-indigo-400">📋</span> Counselling &amp; Assessment
    </h2>
    <form action="save_counselling.php" method="post" class="space-y-6">
        <input type="hidden" name="registration_id" value="<?php echo $embed_reg_id; ?>">
        <?php if ($embed_mark_complete): ?><input type="hidden" name="mark_counselling_complete" value="1"><?php endif; ?>

        <div class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-6">
            <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-gray-200">Profile &amp; Routing</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-500 mb-1">Occupation</label>
                    <select id="occupationSelect" name="occupation" onchange="toggleOccupationOther()" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f] focus:ring-2 focus:ring-indigo-500 outline-none">
                        <option value="">Select Occupation</option>
                        <option value="Student">Student</option>
                        <option value="Professional Athlete">Professional Athlete</option>
                        <option value="Corporate / IT">Corporate / IT Professional</option>
                        <option value="Coach / Trainer">Coach / Trainer</option>
                        <option value="Other">Other</option>
                    </select>
                    <div id="occupationOtherDiv" class="hidden mt-2 fade-in">
                        <input type="text" name="other_occupation" placeholder="Please specify" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-bold text-indigo-400 mb-1">Target Department</label>
                    <select id="departmentSelect" name="department" onchange="routeDepartment()" class="w-full px-4 py-2 bg-white border-2 border-indigo-500 rounded-lg text-[#0a192f] font-semibold">
                        <option value="">-- Select Department --</option>
                        <option value="physio">Physiotherapy & Rehab</option>
                        <option value="biomechanics">Biomechanics</option>
                        <option value="snc">Strength & Conditioning</option>
                        <option value="psychology">Sports Psychology</option>
                        <option value="massage">Massage</option>
                        <option value="integrated">Integrated Performance (Multi)</option>
                    </select>
                </div>
            </div>
        </div>

        <div id="dept_physio" class="dept-section hidden fade-in bg-slate-50 border border-red-500/50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-red-300 mb-4 border-b border-red-500/50 pb-2">⚕️ Physiotherapy Assessment</h3>
            <div class="grid grid-cols-1 gap-4">
                <div><label class="block text-sm text-slate-500 mb-1">Chief Complaint</label><textarea name="physio_complaint" rows="2" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"></textarea></div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div><label class="block text-sm text-slate-500 mb-1">Type of Problem</label><select name="problem_type" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"><option value="">Select</option><option value="Orthopaedic/Sport/Musculoskeletal">Orthopaedic / Sport / Musculoskeletal</option><option value="Neurology">Neurology</option><option value="Geriatric">Geriatric</option></select></div>
                    <div><label class="block text-sm text-slate-500 mb-1">Specific Pain Area</label><input type="text" name="pain_area" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"></div>
                </div>
                <div><label class="block text-sm text-slate-500 mb-1">Past Medical / Injury History</label><textarea name="medical_history" rows="2" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"></textarea></div>
            </div>
        </div>
        <div id="dept_biomechanics" class="dept-section hidden fade-in bg-slate-50 border border-green-500/50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-green-300 mb-4 border-b border-green-500/50 pb-2">🔬 Biomechanics Testing</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="block text-sm text-slate-500 mb-1">Category of Assessment</label><select name="bio_assessment_category" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"><option value="">Select</option><option value="General Fitness">General Fitness</option><option value="Performance">Performance Assessment</option><option value="Return to Sport">Return to Sport Testing</option></select></div>
                <div><label class="block text-sm text-slate-500 mb-2">Testing Parameters</label><div class="grid grid-cols-2 gap-2"><label class="flex items-center gap-2 text-sm text-[#0a192f]"><input type="checkbox" name="bio_tests[]" value="Posture" class="rounded text-green-500"> Posture</label><label class="flex items-center gap-2 text-sm text-[#0a192f]"><input type="checkbox" name="bio_tests[]" value="Mobility" class="rounded text-green-500"> Mobility</label><label class="flex items-center gap-2 text-sm text-[#0a192f]"><input type="checkbox" name="bio_tests[]" value="Power" class="rounded text-green-500"> Power & Strength</label><label class="flex items-center gap-2 text-sm text-[#0a192f]"><input type="checkbox" name="bio_tests[]" value="Agility" class="rounded text-green-500"> Speed & Agility</label></div></div>
            </div>
        </div>
        <div id="dept_snc" class="dept-section hidden fade-in bg-slate-50 border border-blue-500/50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-blue-300 mb-4 border-b border-blue-500/50 pb-2">🏋️ Strength &amp; Conditioning</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div><label class="block text-sm text-slate-500 mb-1">Testing / Goal Category</label><select name="snc_category" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"><option value="">Select</option><option value="General Fitness">General Fitness</option><option value="Performance Assessment">Performance Assessment</option></select></div>
                <div><label class="block text-sm text-slate-500 mb-1">Primary Fitness Goals</label><textarea name="snc_goals" rows="2" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"></textarea></div>
            </div>
        </div>
        <div id="dept_psychology" class="dept-section hidden fade-in bg-slate-50 border border-orange-500/50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-orange-300 mb-4 border-b border-orange-500/50 pb-2">🧠 Sports Psychology</h3>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-2 text-sm text-[#0a192f]">
                <label class="flex items-center gap-2"><input type="checkbox" name="psych_params[]" value="Focus & Attention" class="rounded text-orange-500"> Focus &amp; Attention</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="psych_params[]" value="Competitive Anxiety" class="rounded text-orange-500"> Competitive Anxiety</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="psych_params[]" value="Confidence" class="rounded text-orange-500"> Confidence</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="psych_params[]" value="Motivation" class="rounded text-orange-500"> Motivation</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="psych_params[]" value="Emotional Regulation" class="rounded text-orange-500"> Emotional Regulation</label>
            </div>
        </div>
        <div id="dept_massage" class="dept-section hidden fade-in bg-slate-50 border border-teal-500/50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-teal-300 mb-4 border-b border-teal-500/50 pb-2">💆 Massage</h3>
            <p class="text-sm text-slate-500">Select the package below.</p>
        </div>
        <div id="dept_integrated" class="dept-section hidden fade-in bg-slate-50 border border-indigo-500/50 rounded-xl p-6">
            <h3 class="text-lg font-bold text-indigo-300 mb-4 border-b border-indigo-500/50 pb-2">⚡ Integrated Performance</h3>
            <div><label class="block text-sm text-slate-500 mb-1">Multidisciplinary Goals</label><textarea name="integrated_goals" rows="2" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"></textarea></div>
        </div>

        <div id="packages_section" class="hidden fade-in bg-white/90 backdrop-blur-2xl border border-white/50 rounded-xl p-6">
            <h3 class="text-lg font-bold border-b border-white/50 pb-2 mb-4 text-yellow-400">💳 Recommended Package</h3>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3" id="packageList">
                <!-- Custom package (visible for every target department) -->
                <div class="pkg-card all-depts flex flex-col border-2 border-amber-500/60 rounded-lg overflow-hidden bg-amber-50/30 col-span-full">
                    <label class="flex gap-3 p-3 cursor-pointer hover:bg-amber-50/80 has-[:checked]:bg-amber-900/15">
                        <input type="radio" name="selected_package" value="Custom_Package" id="customPackageRadio" class="mt-1 w-4 h-4 text-amber-600 shrink-0">
                        <div class="min-w-0 flex-1">
                            <span class="font-bold text-[#0a192f]">Custom package</span>
                            <span class="text-xs text-slate-600 block mt-0.5">Set Physio, S&amp;C, and Psychology session counts and validity — works whichever target department you select above.</span>
                        </div>
                    </label>
                    <div id="customPackagePanel" class="hidden border-t border-amber-200/70 bg-amber-50/90 px-4 py-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-medium text-slate-600 mb-1">Package name (shown on profile / billing)</label>
                            <input type="text" name="custom_package_name" maxlength="100" placeholder="e.g. Mixed rehab — 6 physio + 8 S&amp;C" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f] text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Physio sessions</label>
                            <input type="number" name="custom_physio_total" min="0" max="500" value="0" class="custom-pkg-num w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f] text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">S&amp;C sessions</label>
                            <input type="number" name="custom_snc_total" min="0" max="500" value="0" class="custom-pkg-num w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f] text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Psychology sessions</label>
                            <input type="number" name="custom_psych_total" min="0" max="500" value="0" class="custom-pkg-num w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f] text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-600 mb-1">Validity (days)</label>
                            <input type="number" name="custom_package_validity_days" min="1" max="365" value="30" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f] text-sm">
                        </div>
                    </div>
                </div>
                <!-- 1. Physiotherapy Consultation -->
                <label class="pkg-card physio flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Physio_Consultation" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Physiotherapy Consultation</span><span class="text-xs text-slate-500 block">₹1,000 + GST · Single session (Typically 60 min)</span><span class="text-xs text-slate-500 block mt-1">Initial assessment &amp; treatment: Physiotherapy Assessment, Manual Therapy, Electrotherapy, Rehabilitation Exercises, Sports Conditioning / Functional Training, Patient Education &amp; Home Exercise Program.</span></div></label>
                <!-- 2. Follow-up Physio -->
                <label class="pkg-card physio flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Follow_up_Physio" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Follow-up Physio</span><span class="text-xs text-slate-500 block">₹800 · Per session</span><span class="text-xs text-slate-500 block mt-1">Continued care: Manual therapy, electrotherapy, rehabilitation exercises, functional training.</span></div></label>
                <!-- 3. Rehab 1 Week -->
                <label class="pkg-card physio flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Rehab_1Week" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Rehab Package (1 Week)</span><span class="text-xs text-slate-500 block">₹5,500 · 7 sessions (1 per day)</span><span class="text-xs text-slate-500 block mt-1">Pain relief &amp; muscle activation: Assessment, Manual Therapy, Electrotherapy, Rehabilitation Exercises.</span></div></label>
                <!-- 4. Rehab 15 Day -->
                <label class="pkg-card physio flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Rehab_15Day" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Rehab Package (15 Days)</span><span class="text-xs text-slate-500 block">₹11,500 · 14 sessions (1 per day)</span><span class="text-xs text-slate-500 block mt-1">Strength &amp; movement control: Manual therapy, electrotherapy, rehab exercises, functional training.</span></div></label>
                <!-- 5. Rehab 1 Month -->
                <label class="pkg-card physio flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Rehab_1Month" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Rehab Package (1 Month)</span><span class="text-xs text-slate-500 block">₹21,000 · 16 sessions (1 per day)</span><span class="text-xs text-slate-500 block mt-1">Full rehabilitation &amp; injury prevention: Manual therapy, electrotherapy, rehab exercises, functional training.</span></div></label>
                <!-- 6. Biomechanics Assessment -->
                <label class="pkg-card biomechanics flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Biomechanics_Assessment" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Biomechanics Assessment</span><span class="text-xs text-slate-500 block">₹5,000</span><span class="text-xs text-slate-500 block mt-1">Sport-specific testing, movement &amp; injury risk analysis, actionable report, performance optimization, technique &amp; movement efficiency.</span></div></label>
                <!-- 7. Sports Psychology Testing -->
                <label class="pkg-card psychology flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Psychology_Testing" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">Sports Psychology Testing</span><span class="text-xs text-slate-500 block">₹2,000</span><span class="text-xs text-slate-500 block mt-1">Psychological profiling, focus/anxiety/confidence/motivation/emotional regulation; athlete report &amp; mental training recommendations.</span></div></label>
                <!-- 8. S&C 1 Day -->
                <label class="pkg-card snc flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="SNC_1Day" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">S&C Session (1 Day)</span><span class="text-xs text-slate-500 block">₹1,000 · 1 session</span><span class="text-xs text-slate-500 block mt-1">Strength &amp; power: performance assessment, workout, technique correction, sport-specific focus. For athletes trying the service.</span></div></label>
                <!-- 9. S&C 1 Month -->
                <label class="pkg-card snc flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="SNC_1Month" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">S&C Package (1 Month)</span><span class="text-xs text-slate-500 block">₹15,000 · 16 sessions</span><span class="text-xs text-slate-500 block mt-1">Speed, strength, conditioning: full assessment, customized program, agility/power/endurance, mobility &amp; recovery, weekly monitoring.</span></div></label>
                <!-- 10. S&C 3 Month -->
                <label class="pkg-card snc flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="SNC_3Month" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">S&C Package (3 Month)</span><span class="text-xs text-slate-500 block">₹45,000 (10% OFF) · 48 sessions</span><span class="text-xs text-slate-500 block mt-1">Extended S&amp;C: speed, strength, conditioning.</span></div></label>
                <!-- 11. S&C 6 Month -->
                <label class="pkg-card snc flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="SNC_6Month" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">S&C Package (6 Month)</span><span class="text-xs text-slate-500 block">₹90,000 (20% OFF) · 96 sessions</span><span class="text-xs text-slate-500 block mt-1">Long-term S&amp;C: speed, strength, conditioning.</span></div></label>
                <!-- 12. Integrated Performance Package -->
                <label class="pkg-card integrated flex gap-3 p-3 border-2 border-indigo-500 rounded-lg cursor-pointer has-[:checked]:bg-indigo-900/30 col-span-full"><input type="radio" name="selected_package" value="Integrated_Performance" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-bold text-[#0a192f]">Integrated Performance Package</span><span class="text-xs text-indigo-300 block">₹20,000 · 16 S&amp;C + 4 Physio + 8–12 Psychology sessions</span><span class="text-xs text-slate-500 block mt-1">Physiotherapy, Strength &amp; Conditioning, and Sports Psychology combined.</span></div></label>
                <!-- 13. Massage - 1000 per session -->
                <label class="pkg-card massage flex gap-3 p-3 border border-slate-200 rounded-lg hover:border-indigo-500 cursor-pointer has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-900/20"><input type="radio" name="selected_package" value="Massage_1000_Per_Session" class="mt-1 w-4 h-4 text-indigo-500 shrink-0"><div class="min-w-0 flex-1"><span class="font-medium text-[#0a192f]">₹1,000 per session</span><span class="text-xs text-slate-500 block">Massage · Per session</span><span class="text-xs text-slate-500 block mt-1">Massage therapy session.</span></div></label>
            </div>
            <div class="mt-4 space-y-4">
                <label class="flex items-start gap-3 text-sm text-[#0a192f]"><input type="checkbox" name="financial_consent" value="1" class="mt-1 w-4 h-4 rounded text-indigo-500"> <span>Financial Discussion &amp; Consent Completed</span></label>
                <div><label class="block text-sm text-slate-500 mb-1">Referred to</label><select name="referred_to" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]"><option value="">-- Select Department --</option><option value="Physiotherapy">Physiotherapy</option><option value="Strength and Conditioning">Strength and Conditioning</option><option value="Biomechanics (Testing)">Biomechanics (Testing)</option><option value="Nutrition">Nutrition</option><option value="Psychology">Psychology</option><option value="Massage">Massage</option></select></div>

                <!-- VIP (optional): if selected, specialist enters referred by -->
                <div class="bg-amber-900/20 border border-amber-500/50 rounded-xl p-4">
                    <h4 class="text-sm font-bold text-amber-400 mb-2">VIP (optional)</h4>
                    <label class="flex items-center gap-2 text-sm text-[#0a192f] mb-3"><input type="checkbox" name="vip" value="1" id="vipCheckbox" class="w-4 h-4 rounded text-amber-500"> <span>This person is a VIP</span></label>
                    <div id="vipReferredByDiv" class="hidden">
                        <label class="block text-sm text-slate-500 mb-1">Referred by (who referred this VIP person)</label>
                        <input type="text" name="vip_referred_by" placeholder="Name or source" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]">
                    </div>
                </div>

                <div><label class="block text-sm text-slate-500 mb-1">Counsellor Remarks / Internal Notes</label><textarea name="counsellor_remarks" rows="3" class="w-full px-4 py-2 bg-white border border-slate-200 rounded-lg text-[#0a192f]" placeholder="Notes visible to Frontdesk..."></textarea></div>
            </div>
        </div>

        <div class="pt-4 border-t border-white/50 flex justify-end">
            <button type="submit" class="bg-indigo-600 hover:bg-indigo-500 text-[#0a192f] font-bold py-3 px-8 rounded-xl transition">
                <?php echo htmlspecialchars($embed_label); ?>
            </button>
        </div>
    </form>
</div>
<script>
(function() {
    function toggleOccupationOther() {
        var select = document.getElementById('occupationSelect');
        var otherDiv = document.getElementById('occupationOtherDiv');
        if (!select || !otherDiv) return;
        if (select.value === 'Other') { otherDiv.classList.remove('hidden'); } else { otherDiv.classList.add('hidden'); var i = otherDiv.querySelector('input'); if (i) i.value = ''; }
    }
    function routeDepartment() {
        var dept = document.getElementById('departmentSelect') && document.getElementById('departmentSelect').value;
        document.querySelectorAll('.counsel-embed .dept-section').forEach(function(el) { el.classList.add('hidden'); });
        if (dept === 'physio') { var e = document.getElementById('dept_physio'); if (e) e.classList.remove('hidden'); }
        else if (dept === 'biomechanics') { var e = document.getElementById('dept_biomechanics'); if (e) e.classList.remove('hidden'); }
        else if (dept === 'snc') { var e = document.getElementById('dept_snc'); if (e) e.classList.remove('hidden'); }
        else if (dept === 'psychology') { var e = document.getElementById('dept_psychology'); if (e) e.classList.remove('hidden'); }
        else if (dept === 'massage') { var e = document.getElementById('dept_massage'); if (e) e.classList.remove('hidden'); }
        else if (dept === 'integrated') { var e = document.getElementById('dept_integrated'); if (e) e.classList.remove('hidden'); }
        var pkg = document.getElementById('packages_section');
        var cards = document.querySelectorAll('.counsel-embed .pkg-card');
        document.querySelectorAll('.counsel-embed input[name="selected_package"]').forEach(function(el) { el.checked = false; });
        if (!dept) { if (pkg) pkg.classList.add('hidden'); } else { if (pkg) pkg.classList.remove('hidden'); cards.forEach(function(c) { var show = c.classList.contains(dept) || c.classList.contains('all-depts'); c.style.display = show ? 'flex' : 'none'; }); }
        syncCustomPackagePanel();
    }
    function syncCustomPackagePanel() {
        var r = document.getElementById('customPackageRadio');
        var p = document.getElementById('customPackagePanel');
        if (!r || !p) return;
        if (r.checked) { p.classList.remove('hidden'); } else { p.classList.add('hidden'); }
    }
    function toggleVipReferredBy() {
        var cb = document.getElementById('vipCheckbox');
        var div = document.getElementById('vipReferredByDiv');
        if (!cb || !div) return;
        if (cb.checked) { div.classList.remove('hidden'); } else { div.classList.add('hidden'); var i = div.querySelector('input[name="vip_referred_by"]'); if (i) i.value = ''; }
    }
    if (document.getElementById('occupationSelect')) document.getElementById('occupationSelect').onchange = toggleOccupationOther;
    if (document.getElementById('departmentSelect')) document.getElementById('departmentSelect').onchange = routeDepartment;
    var vipCb = document.getElementById('vipCheckbox');
    if (vipCb) vipCb.addEventListener('change', toggleVipReferredBy);
    document.querySelectorAll('.counsel-embed input[name="selected_package"]').forEach(function(el) {
        el.addEventListener('change', syncCustomPackagePanel);
    });
    var counselForm = document.querySelector('.counsel-embed form');
    if (counselForm) {
        counselForm.addEventListener('submit', function(e) {
            var r = document.getElementById('customPackageRadio');
            if (!r || !r.checked) return;
            var a = parseInt((counselForm.querySelector('input[name="custom_physio_total"]') || {}).value, 10) || 0;
            var b = parseInt((counselForm.querySelector('input[name="custom_snc_total"]') || {}).value, 10) || 0;
            var c = parseInt((counselForm.querySelector('input[name="custom_psych_total"]') || {}).value, 10) || 0;
            if (a + b + c <= 0) {
                e.preventDefault();
                alert('Custom package: enter at least one session count (Physio, S&C, or Psychology) greater than zero.');
            }
        });
    }
})();
</script>
