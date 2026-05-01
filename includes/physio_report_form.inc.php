<?php
/**
 * Full Physiotherapy report UI (embedded in specialist_clinical_workspace.php).
 * @var array $athlete Registration row
 * @var int $registration_id
 * @var string $spec_name
 */
$prefill_name = htmlspecialchars((string)($athlete['full_name'] ?? ''), ENT_QUOTES, 'UTF-8');
$prefill_id = (int)($registration_id);
$dob_raw = $athlete['dob'] ?? '';
$dob_val = '';
if ($dob_raw !== '' && $dob_raw !== null) {
    $ts = strtotime((string)$dob_raw);
    if ($ts) {
        $dob_val = date('Y-m-d', $ts);
    }
}
$prefill_dob = htmlspecialchars($dob_val, ENT_QUOTES, 'UTF-8');
$prefill_spec = htmlspecialchars($spec_name, ENT_QUOTES, 'UTF-8');
$show_chief_complaints = isset($physio_show_chief_complaints) ? (bool)$physio_show_chief_complaints : true;
$chief_complaint_prefill = htmlspecialchars((string)($physio_chief_complaint_prefill ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div id="physio-report-root" class="min-h-svh px-2 py-4 sm:px-4 sm:py-6 print:px-4 print:py-4 relative">
    <div class="mx-auto max-w-5xl space-y-6 bg-white rounded-2xl border border-slate-200 shadow-xl overflow-hidden">
        <fieldset <?php echo (isset($can_edit_report) && !$can_edit_report) ? 'disabled="disabled"' : ''; ?> class="block px-4 sm:px-6 py-6 sm:py-8 space-y-8 border-0 m-0 min-w-0">
            <div class="mb-6 border-b border-slate-200 pb-6">
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4 gap-4">
                    <h2 class="text-2xl font-bold text-sky-600">Physiotherapy Report</h2>
                    <div class="text-sm text-slate-600 font-medium">
                        <b>Date:</b> <span id="current-date"></span>
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="form-label">Athlete Name</label>
                        <input type="text" id="physio-athlete-name" placeholder="Enter name" class="input-base mt-1" value="<?php echo $prefill_name; ?>" />
                    </div>
                    <div>
                        <label class="form-label">Athlete ID</label>
                        <input type="text" id="physio-athlete-id" placeholder="Enter ID" class="input-base mt-1" value="<?php echo $prefill_id; ?>" />
                    </div>
                    <div>
                        <label class="form-label">Date of Birth</label>
                        <input type="date" id="physio-dob" class="input-base mt-1" value="<?php echo $prefill_dob; ?>" />
                    </div>
                    <div>
                        <label class="form-label">Report Date</label>
                        <input type="date" id="report-date-input" class="input-base" />
                    </div>
                    <div>
                        <label class="form-label">Referred by</label>
                        <input type="text" id="physio-referred-by" placeholder="Enter referral name" class="input-base" />
                    </div>
                    <?php if ($show_chief_complaints): ?>
                    <div class="lg:col-span-4">
                        <label class="form-label mb-1">Chief complaints</label>
                        <div id="chief-complaints-container" class="space-y-2">
                            <div class="flex items-start gap-2">
                                <input type="text" class="input-base mt-0 flex-1" placeholder="Enter chief complaint" value="<?php echo $chief_complaint_prefill; ?>">
                                <button type="button" id="btn-add-complaint" class="btn-secondary px-3 py-2 shrink-0 text-sky-600">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-xl p-4 no-print section-visibility-wrapper">
                <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-3">Section visibility</p>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4 text-sm text-slate-700">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-subjective"> Subjective Assessment</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-pain"> Pain Assessment</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-medical"> Medical History</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-observation"> Observation</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-palpation"> Palpation</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-examination"> On Examination</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-diagnosis"> Diagnosis & Investigation</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-management"> Physiotherapy Management</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" id="physio-other-toggle"> Other</label>
                </div>
                <div id="physio-other-wrap" class="mt-3 hidden">
                    <label class="form-label">Other assessment details</label>
                    <textarea id="physio-other-details" class="textarea-base" rows="3" placeholder="Enter other assessment details"></textarea>
                </div>
            </div>

            <div id="section-subjective" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">1. Subjective Assessment</h3>
                </div>
                    <label class="form-label mb-2">History of Present Illness (HOPI)</label>
                    <textarea class="textarea-base" rows="4" placeholder="Describe the history of present condition..."></textarea>

            </div>

            <div id="section-pain" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">2. Pain Assessment</h3>
                </div>
                <div class="grid gap-6 pt-4">
                    <div>
                        <label class="form-label mb-2">Pain Mapping System</label>
                        <input type="text" class="input-base" placeholder="Enter location description of pain" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label mb-2">VAS Scale</label>
                            <div class="flex items-center gap-4">
                                <span class="text-[10px] font-bold text-slate-400">0</span>
                                <input type="range" id="vas-slider" min="0" max="10" step="1" value="5" class="flex-1 h-1.5 bg-slate-200 rounded-lg appearance-none cursor-pointer accent-sky-600 transition-all hover:bg-slate-300">
                                <span class="text-[10px] font-bold text-slate-400">10</span>
                            </div>
                            <div class="mt-2 text-center">
                                <span id="vas-display" class="inline-block px-2 py-0.5 rounded bg-sky-50 text-sky-700 text-xs font-bold border border-sky-100">5/10</span>
                            </div>
                        </div>
                        <div>
                            <label class="form-label mb-1">Type of Pain</label>
                            <select class="select-base">
                                <option value="">Select type</option>
                                <option value="Sharp">Sharp</option>
                                <option value="Dull">Dull</option>
                                <option value="Aching">Aching</option>
                                <option value="Burning">Burning</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label">Aggravating Factors</label>
                            <textarea class="textarea-base" rows="2" placeholder="What makes the pain worse?"></textarea>
                        </div>
                        <div>
                            <label class="form-label">Relieving Factors</label>
                            <textarea class="textarea-base" rows="2" placeholder="What makes the pain better?"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div id="section-medical" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">3. Medical History</h3>
                </div>
                <div class="grid gap-4">
                    <div>
                        <label class="form-label mb-2">Past Medical History</label>
                        <textarea class="textarea-base" rows="3" placeholder="Enter past medical history"></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Past Surgical History</label>
                        <textarea class="textarea-base" rows="3" placeholder="Enter past surgical history"></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Relevant History</label>
                        <textarea class="textarea-base" rows="3" placeholder="Enter any other relevant history"></textarea>
                    </div>
                </div>
            </div>

            <div id="section-observation" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">4. Objective Assessment - Observation</h3>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="form-label mb-2">Local Observation</label>
                        <div id="local-observations-container" class="space-y-2">
                            <div class="flex items-start gap-2">
                                <input type="text" class="input-base mt-0 flex-1" placeholder="Describe local observation">
                                <button type="button" id="btn-add-observation" class="btn-secondary px-3 py-2 shrink-0 text-sky-600">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label class="form-label">Posture</label><input type="text" class="input-base" placeholder="Enter posture observation"></div>
                        <div><label class="form-label">Gait</label><input type="text" class="input-base" placeholder="Enter gait observation"></div>
                    </div>
                </div>
            </div>

            <div id="section-palpation" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">5. Objective Assessment - Palpation</h3>
                </div>
                <div class="space-y-4">
                    <div>
                        <label class="form-label mb-2">Tenderness</label>
                        <div id="tenderness-container" class="space-y-2">
                            <div class="flex items-start gap-2">
                                <input type="text" class="input-base mt-0 flex-1" placeholder="Grade/Description">
                                <button type="button" id="btn-add-tenderness" class="btn-secondary px-3 py-2 shrink-0 text-sky-600">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div><label class="form-label">Temperature</label><input type="text" class="input-base" placeholder="Normal/Elevated"></div>
                        <div><label class="form-label">ADIMA / Edema</label><input type="text" class="input-base" placeholder="Describe swelling"></div>
                    </div>
                </div>
            </div>

            <div id="section-examination" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">6. On Examination</h3>
                </div>
                <div class="space-y-8">
                    <div>
                        <h4 class="mb-3 text-sm font-semibold text-slate-700">i) Range of Motion Assessment</h4>
                        <div class="mb-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3 no-print">
                            <select id="rom-select" class="select-base mt-0 w-full sm:max-w-[220px]">
                                <option value="">--Select Joint--</option>
                                <option value="Cervical Spine">Cervical Spine</option>
                                <option value="Shoulder">Shoulder</option>
                                <option value="Elbow">Elbow</option>
                                <option value="Forearm">Forearm</option>
                                <option value="Wrist">Wrist</option>
                                <option value="Hand and thumb">Hand and thumb</option>
                                <option value="Fingers">Fingers</option>
                                <option value="Trunk and thoracic">Trunk and thoracic</option>
                                <option value="Hip">Hip</option>
                                <option value="Knee">Knee</option>
                                <option value="Ankle">Ankle</option>
                                <option value="Tarsal">Tarsal</option>
                            </select>
                            <button type="button" id="add-rom-btn" class="btn-primary py-2 px-3">
                                <i class="fas fa-plus text-xs mr-1"></i> Add Joint
                            </button>
                        </div>
                        <div id="rom-container" class="space-y-4"><p id="rom-empty" class="text-sm italic text-slate-500">No ROM joints recorded.</p></div>
                    </div>
                    <div>
                        <h4 class="mb-3 text-sm font-semibold text-slate-700">ii) Manual Muscle Testing</h4>
                        <div class="mb-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3 no-print">
                            <select id="mmt-select" class="select-base mt-0 w-full sm:max-w-[220px]">
                                <option value="">--Select Joint--</option>
                                <option value="Cervical Spine">Cervical Spine</option>
                                <option value="Shoulder">Shoulder</option>
                                <option value="Elbow">Elbow</option>
                                <option value="Forearm">Forearm</option>
                                <option value="Wrist">Wrist</option>
                                <option value="Hand and thumb">Hand and thumb</option>
                                <option value="Fingers">Fingers</option>
                                <option value="Trunk and thoracic">Trunk and thoracic</option>
                                <option value="Hip">Hip</option>
                                <option value="Knee">Knee</option>
                                <option value="Ankle">Ankle</option>
                                <option value="Tarsal">Tarsal</option>
                            </select>
                            <button type="button" id="add-mmt-btn" class="btn-primary py-2 px-3">
                                <i class="fas fa-plus text-xs mr-1"></i> Add Joint
                            </button>
                        </div>
                        <div id="mmt-container" class="space-y-4"><p id="mmt-empty" class="text-sm italic text-slate-500">No MMT joints recorded.</p></div>
                    </div>
                    <div class="border-t border-slate-100 pt-6 space-y-4">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div><label class="form-label">Joint Play Movement</label><input type="text" class="input-base"></div>
                            <div><label class="form-label">Accessory Joint Movement</label><input type="text" class="input-base"></div>
                        </div>
                        <div><label class="form-label">Additional Examination Notes</label><textarea class="textarea-base" rows="2" placeholder="Any additional notes..."></textarea></div>
                    </div>
                </div>
            </div>

            <div id="section-diagnosis" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">7. Diagnosis & Investigation</h3>
                </div>
                <div class="space-y-6">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="form-label">Special Tests</label>
                            <button type="button" onclick="openLibrary('specialTests')" class="inline-flex items-center gap-2 rounded-lg border border-sky-300 bg-sky-50 px-3 py-1.5 text-xs font-medium text-sky-700 transition hover:bg-sky-100">
                                <i class="fas fa-stethoscope"></i> Special Tests Library
                            </button>
                        </div>
                        <textarea id="textarea-special-tests" class="textarea-base" rows="4" placeholder="Findings..."></textarea>
                    </div>
                    <div>
                        <label class="form-label font-bold text-sky-800">Final Diagnosis</label>
                        <input type="text" id="physio-final-diagnosis" class="input-base">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label">Differential Diagnosis</label>
                            <textarea id="physio-differential-diagnosis" class="textarea-base" rows="3" placeholder="Enter differential diagnosis..."></textarea>
                        </div>
                        <div>
                            <label class="form-label">Assessment of Investigation</label>
                            <textarea id="physio-investigation-assessment" class="textarea-base" rows="3" placeholder="Enter assessment of investigation..."></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div id="section-management" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">8. Physiotherapy Management</h3>
                </div>
                <div class="space-y-8">
                    <div>
                        <label class="form-label text-sky-800">Patient Education (Select all that apply)</label>
                        <div class="grid gap-2 mt-2">
                            <label class="checkbox-label"><input type="checkbox" class="checkbox-input"> Explained the condition in detail</label>
                            <label class="checkbox-label"><input type="checkbox" class="checkbox-input"> Explained the outcome of short-term and long-term goals</label>
                            <label class="checkbox-label"><input type="checkbox" class="checkbox-input"> Explained the advantages and complications of the condition</label>
                            <div class="flex items-center gap-2">
                                <label class="checkbox-label"><input type="checkbox" class="checkbox-input"> Others:</label>
                                <input type="text" class="input-base mt-0 py-1 flex-1" placeholder="Specify others...">
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div><label class="form-label">Short Term Goals</label><textarea id="physio-short-term-goals" class="textarea-base" rows="3"></textarea></div>
                            <div><label class="form-label">Long Term Goals</label><textarea id="physio-long-term-goals" class="textarea-base" rows="3"></textarea></div>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Treatment Given</label>
                        <textarea id="physio-treatment-given" class="textarea-base" rows="3" placeholder="Enter treatments given (e.g. IFT, TENS, Manual Therapy)..."></textarea>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="form-label">Treatment Plan / Exercise Notes</label>
                            <button type="button" onclick="openLibrary('exercises')" class="inline-flex items-center gap-2 rounded-lg border border-sky-300 bg-sky-50 px-3 py-1.5 text-xs font-medium text-sky-700 transition hover:bg-sky-100">
                                <i class="fas fa-book-medical"></i> Exercise Library
                            </button>
                        </div>
                        <textarea id="textarea-exercises" class="textarea-base" rows="6" placeholder="Enter notes or use library..."></textarea>
                    </div>
                    <div><label class="form-label">Home Advice</label><textarea id="physio-home-advice" class="textarea-base" rows="3"></textarea></div>
                </div>
            </div>

            <div id="section-signature" class="mb-6 border-t border-slate-100 pt-6">
                <h3 class="mb-4 text-sm font-semibold text-indigo-600">Specialist Signature</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label">Specialist Name</label>
                        <input type="text" id="physio-specialist-name" placeholder="Enter name" class="input-base mt-1" value="<?php echo $prefill_spec; ?>" />
                    </div>
                </div>
            </div>
        </fieldset>
    </div>
</div>

<div id="library-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 backdrop-blur-sm px-3 py-6 sm:px-4">
    <div class="w-full max-w-3xl h-[85vh] max-h-[900px] rounded-2xl border border-slate-200 bg-white shadow-2xl flex flex-col overflow-hidden animate-fade-in">
        <header class="flex items-center justify-between border-b border-slate-100 px-5 sm:px-6 py-4 flex-shrink-0 bg-white">
            <div>
                <h2 id="library-title" class="text-lg font-bold text-slate-900">Library</h2>
                <p id="library-subtitle" class="text-xs text-slate-500 mt-0.5">Select items to add to the assessment</p>
            </div>
            <button type="button" onclick="closeLibrary()" class="rounded-full p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition-colors" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </header>

        <div id="library-tabs-wrap" class="hidden flex-shrink-0 bg-white border-b border-slate-100" role="tablist" aria-label="Library sections">
            <div class="flex gap-1 px-5 sm:px-6">
                <button type="button" id="library-tab-joint" role="tab" aria-selected="true" class="library-st-tab px-4 py-3 text-sm font-semibold text-teal-700 border-b-2 border-teal-500 -mb-px bg-white">By Joint</button>
                <button type="button" id="library-tab-condition" role="tab" aria-selected="false" class="library-st-tab px-4 py-3 text-sm font-semibold text-slate-500 border-b-2 border-transparent hover:text-slate-800 -mb-px">By Condition</button>
                <button type="button" id="library-tab-search" role="tab" aria-selected="false" class="library-st-tab px-4 py-3 text-sm font-semibold text-slate-500 border-b-2 border-transparent hover:text-slate-800 -mb-px">Search</button>
            </div>
        </div>

        <div id="library-search-strip" class="hidden flex-shrink-0 px-5 sm:px-6 py-3 bg-slate-50 border-b border-slate-100">
            <div class="relative">
                <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm pointer-events-none"></i>
                <input type="text" id="library-search" autocomplete="off" class="input-base pl-10 mt-0 py-2.5 w-full bg-white" placeholder="Search tests or exercises...">
            </div>
        </div>

        <div id="library-content" class="flex-1 overflow-y-auto min-h-0 p-4 sm:p-6 bg-slate-50/40"></div>

        <footer id="library-modal-footer" class="border-t border-slate-100 px-5 sm:px-6 py-3 bg-slate-50 flex items-center justify-between gap-3 flex-shrink-0">
            <div class="min-h-[40px] flex items-center">
                <button type="button" id="btn-add-selected-tests" class="hidden inline-flex items-center gap-2 rounded-xl bg-sky-600 hover:bg-sky-500 text-white text-sm font-semibold px-4 py-2.5 shadow-sm transition-colors">
                    <i class="fas fa-plus-circle"></i> Add selected to report
                </button>
            </div>
            <button type="button" onclick="closeLibrary()" class="btn-secondary shrink-0">Close</button>
        </footer>
    </div>
</div>
