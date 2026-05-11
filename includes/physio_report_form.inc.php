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
$physio_history_attachment_view_url = (string) ($physio_history_attachment_view_url ?? '');
$physio_history_document_display_name = (string) ($physio_history_document_display_name ?? '');
$physio_hist_ext = strtolower(pathinfo($physio_history_document_display_name, PATHINFO_EXTENSION));
$physio_hist_show_iframe = in_array($physio_hist_ext, ['pdf', 'txt'], true);
$physio_hist_show_img = in_array($physio_hist_ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true);
?>
<style>
/* Pain map SVG: default fill/stroke must exist on all pages (e.g. physio_report_view lacks clinical_workspace CSS). Without this, <path> defaults to black fill. */
#physio-report-root #anterior-map svg path.body-region,
#physio-report-root #posterior-map svg path.body-region {
    fill: #e5e7eb;
    stroke: #94a3b8;
    stroke-width: 2.5;
    cursor: pointer;
    transition: fill 0.3s ease, stroke 0.3s ease;
}
#physio-report-root #anterior-map svg path.body-region:hover,
#physio-report-root #posterior-map svg path.body-region:hover {
    stroke: #334155;
    stroke-width: 3;
}
#physio-report-root #anterior-map svg path.body-region.selected-for-edit,
#physio-report-root #posterior-map svg path.body-region.selected-for-edit {
    stroke: #0ea5e9;
    stroke-width: 4;
    filter: drop-shadow(0px 0px 4px rgba(14, 165, 233, 0.5));
}
#physio-report-root #anterior-map svg path.severity-1,
#physio-report-root #posterior-map svg path.severity-1 { fill: #d9f99d; }
#physio-report-root #anterior-map svg path.severity-2,
#physio-report-root #posterior-map svg path.severity-2 { fill: #bef264; }
#physio-report-root #anterior-map svg path.severity-3,
#physio-report-root #posterior-map svg path.severity-3 { fill: #fef08a; }
#physio-report-root #anterior-map svg path.severity-4,
#physio-report-root #posterior-map svg path.severity-4 { fill: #facc15; }
#physio-report-root #anterior-map svg path.severity-5,
#physio-report-root #posterior-map svg path.severity-5 { fill: #fb923c; }
#physio-report-root #anterior-map svg path.severity-6,
#physio-report-root #posterior-map svg path.severity-6 { fill: #f97316; }
#physio-report-root #anterior-map svg path.severity-7,
#physio-report-root #posterior-map svg path.severity-7 { fill: #ea580c; }
#physio-report-root #anterior-map svg path.severity-8,
#physio-report-root #posterior-map svg path.severity-8 { fill: #ef4444; }
#physio-report-root #anterior-map svg path.severity-9,
#physio-report-root #posterior-map svg path.severity-9 { fill: #dc2626; }
#physio-report-root #anterior-map svg path.severity-10,
#physio-report-root #posterior-map svg path.severity-10 { fill: #991b1b; }
</style>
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
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-observation"> Observation</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-palpation"> Palpation</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" class="physio-section-toggle" data-target="section-neuro"> Neuro Assessment</label>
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
                    <h3 class="text-sm font-semibold text-sky-600">1. History</h3>
                </div>
                <div class="grid gap-4">
                    <div>
                        <label class="form-label mb-2">History of Present Illness (HOPI)</label>
                        <textarea id="physio-hopi" class="textarea-base" rows="4" placeholder="Describe the history of present condition..."></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Past Medical History</label>
                        <textarea id="physio-past-medical-history" class="textarea-base" rows="3" placeholder="Enter past medical history"></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Past Trauma / Surgical History</label>
                        <textarea id="physio-past-surgical-history" class="textarea-base" rows="3" placeholder="Enter past trauma or surgical history"></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Relevant History</label>
                        <textarea id="physio-relevant-history" class="textarea-base" rows="3" placeholder="Enter any other relevant history"></textarea>
                    </div>
                    <div>
                        <label class="form-label mb-2">Ongoing Medications (if any)</label>
                        <textarea id="physio-ongoing-medications" class="textarea-base" rows="3" placeholder="List any ongoing medications..."></textarea>
                    </div>
                    <div class="border-t border-slate-100 pt-4 mt-2">
                        <label class="form-label mb-2">Upload Documents (Max 1 MB)</label>
                        <input type="file" id="history-file-upload" accept=".pdf,.png,.jpg,.jpeg,.gif,.webp,.txt,application/pdf,image/*,text/plain" class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 mt-1 border border-slate-300 rounded-md p-1 transition-colors cursor-pointer focus:outline-none focus:ring-1 focus:ring-sky-500">
                        <p id="file-upload-msg" class="text-xs mt-1 hidden"></p>
                        <input type="hidden" id="physio-history-document-path" value="">
                        <div id="physio-history-attachment-preview" class="mt-3 rounded-lg border border-slate-200 bg-slate-50 p-3 <?php echo $physio_history_attachment_view_url !== '' ? '' : 'hidden'; ?>">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-slate-600">Attached document</p>
                                <a id="physio-history-attachment-openlink" href="<?php echo $physio_history_attachment_view_url !== '' ? htmlspecialchars($physio_history_attachment_view_url, ENT_QUOTES, 'UTF-8') : '#'; ?>" target="_blank" rel="noopener" class="text-sm font-semibold text-sky-700 hover:text-sky-900 <?php echo $physio_history_attachment_view_url === '' ? 'hidden' : ''; ?>">Open in new tab</a>
                            </div>
                            <div id="physio-history-attachment-preview-body" class="mt-2">
                                <?php if ($physio_history_attachment_view_url !== ''): ?>
                                    <?php if ($physio_hist_show_iframe): ?>
                                        <iframe src="<?php echo htmlspecialchars($physio_history_attachment_view_url, ENT_QUOTES, 'UTF-8'); ?>" class="w-full min-h-[28rem] rounded border border-slate-200 bg-white" title="Uploaded attachment"></iframe>
                                    <?php elseif ($physio_hist_show_img): ?>
                                        <img src="<?php echo htmlspecialchars($physio_history_attachment_view_url, ENT_QUOTES, 'UTF-8'); ?>" alt="Uploaded attachment" class="max-w-full max-h-[32rem] object-contain rounded border border-slate-200 bg-white mx-auto block">
                                    <?php else: ?>
                                        <p class="text-xs text-slate-600">Use <span class="font-semibold">Open in new tab</span> to view or download this file.</p>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <div id="section-pain" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">2. Pain Assessment</h3>
                </div>
                <div class="grid gap-6 pt-4">
                    <div class="border border-slate-200 rounded-xl p-5 bg-slate-50">
                        <label class="form-label mb-4 text-sky-800 font-bold text-sm">Interactive Pain Mapping System</label>
                        <input type="hidden" id="physio-pain-location" value="">
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <div class="lg:col-span-2 flex flex-col md:flex-row gap-6 justify-around bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
                                <div class="flex-1 w-full text-center">
                                    <h4 class="text-xs font-semibold text-slate-500 mb-4 uppercase tracking-wide">Anterior (Front)</h4>
                                    <div id="anterior-map" class="w-full relative max-w-[220px] mx-auto"></div>
                                </div>
                                <div class="flex-1 w-full text-center">
                                    <h4 class="text-xs font-semibold text-slate-500 mb-4 uppercase tracking-wide">Posterior (Back)</h4>
                                    <div id="posterior-map" class="w-full relative max-w-[220px] mx-auto"></div>
                                </div>
                            </div>
                            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm flex flex-col h-full">
                                <h4 class="text-xs font-semibold text-slate-500 mb-3 uppercase tracking-wide">Pain Details</h4>
                                <div id="selection-info" class="hidden mb-4 p-4 bg-sky-50 rounded-xl border border-sky-100 transition-all">
                                    <p class="text-[10px] text-sky-600 font-bold uppercase mb-1">Selected Region</p>
                                    <h3 id="selected-region-name" class="text-sm font-bold text-slate-800 mb-4">None</h3>
                                    <label class="form-label mb-2">Severity (0-10)</label>
                                    <input type="range" id="map-severity-slider" min="0" max="10" value="0" class="w-full h-2 bg-slate-200 rounded-lg appearance-none cursor-pointer accent-sky-500">
                                    <div class="flex justify-between text-[10px] text-slate-500 mt-2 font-medium">
                                        <span>0</span><span>2</span><span>4</span><span>6</span><span>8</span><span>10</span>
                                    </div>
                                </div>
                                <div id="no-selection-msg" class="text-xs text-slate-500 italic mb-4 p-4 bg-slate-50 border border-slate-100 rounded-xl text-center">
                                    Select a body region on the map to report pain severity.
                                </div>
                                <h4 class="text-xs font-semibold text-slate-500 mb-3 uppercase tracking-wide border-t border-slate-100 pt-4">Recorded Pain Regions</h4>
                                <ul id="recorded-list" class="space-y-2 overflow-y-auto flex-1 min-h-[120px] max-h-[200px] pr-2 custom-scrollbar">
                                    <li class="text-xs text-slate-400 italic">No regions marked yet.</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label mb-2">VAS Scale</label>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-semibold text-slate-500">0</span>
                                <input type="range" id="vas-slider" min="0" max="10" value="5" class="flex-1 h-2 bg-gradient-to-r from-emerald-400 via-amber-400 to-rose-500 rounded-lg appearance-none cursor-pointer" />
                                <span class="text-xs font-semibold text-slate-500">10</span>
                            </div>
                            <div class="mt-2 text-center"><span id="vas-display" class="text-xs text-slate-600 font-medium">5/10</span></div>
                        </div>
                        <div>
                            <label class="form-label mb-1">Type of Pain</label>
                            <select id="physio-pain-type" class="select-base">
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
                            <textarea id="physio-aggravating-factors" class="textarea-base" rows="2" placeholder="What makes the pain worse?"></textarea>
                        </div>
                        <div>
                            <label class="form-label">Relieving Factors</label>
                            <textarea id="physio-relieving-factors" class="textarea-base" rows="2" placeholder="What makes the pain better?"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div id="section-neuro" class="mb-8 border-b border-slate-100 pb-8 transition-all duration-300">
                <div class="section-title">
                    <h3 class="text-sm font-semibold text-sky-600">3. Neuro Assessment</h3>
                </div>
                <div class="space-y-8">
                    <div>
                        <h4 class="mb-3 text-sm font-semibold text-slate-700">Reflexes</h4>
                        <div class="overflow-x-auto rounded-lg border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-200 text-sm text-left">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-[15%]"></th>
                                        <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 text-center w-[25%]">R</th>
                                        <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 text-center w-[25%]">L</th>
                                        <th class="px-4 py-3 font-semibold text-slate-700 text-center">Comments</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <tr>
                                        <td class="px-4 py-3 font-medium border-r border-slate-200">BTR</td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_btr_r" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_btr_r" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_btr_r" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_btr_l" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_btr_l" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_btr_l" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="p-0"><input type="text" id="neuro_btr_c" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 outline-none"></td>
                                    </tr>
                                    <tr>
                                        <td class="px-4 py-3 font-medium border-r border-slate-200">TTR</td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ttr_r" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ttr_r" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ttr_r" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ttr_l" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ttr_l" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ttr_l" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="p-0"><input type="text" id="neuro_ttr_c" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 outline-none"></td>
                                    </tr>
                                    <tr>
                                        <td class="px-4 py-3 font-medium border-r border-slate-200">KTR</td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ktr_r" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ktr_r" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ktr_r" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ktr_l" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ktr_l" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_ktr_l" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="p-0"><input type="text" id="neuro_ktr_c" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 outline-none"></td>
                                    </tr>
                                    <tr>
                                        <td class="px-4 py-3 font-medium border-r border-slate-200">ATR</td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_atr_r" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_atr_r" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_atr_r" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="px-2 py-3 border-r border-slate-200 text-center">
                                            <div class="flex items-center justify-center gap-3">
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_atr_l" value="+" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">+</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_atr_l" value="-" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="font-bold text-slate-700">-</span></label>
                                                <label class="inline-flex items-center gap-1 cursor-pointer"><input type="radio" name="neuro_atr_l" value="normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"><span class="text-slate-600">normal</span></label>
                                            </div>
                                        </td>
                                        <td class="p-0"><input type="text" id="neuro_atr_c" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 outline-none"></td>
                                    </tr>
                                    <tr>
                                        <td class="px-4 py-3 font-medium border-r border-slate-200">Babinsky</td>
                                        <td class="p-0 border-r border-slate-200"><input type="text" id="neuro_babinsky_r" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 text-center outline-none"></td>
                                        <td class="p-0 border-r border-slate-200"><input type="text" id="neuro_babinsky_l" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 text-center outline-none"></td>
                                        <td class="p-0"><input type="text" id="neuro_babinsky_c" class="w-full h-full px-3 py-3 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 outline-none"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-2 text-xs font-semibold text-slate-600"><b>+</b> Hyper reflex; <b>-</b> Hypo reflex</p>
                    </div>

                    <div>
                        <h4 class="mb-3 text-sm font-semibold text-slate-700">Neurodynamics</h4>
                        <div class="overflow-x-auto rounded-lg border border-slate-200">
                            <table class="min-w-full divide-y divide-slate-200 text-sm text-center">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-[15%]">Tests</th>
                                        <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-[15%]">R</th>
                                        <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-[15%]">L</th>
                                        <th class="px-4 py-3 font-semibold text-slate-700">Sensitive component</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200 bg-white">
                                    <?php foreach (['SLR','Slump','PKB','ULNT1','ULNT2','ULNT3'] as $t): $k = strtolower($t); ?>
                                    <tr>
                                        <td class="px-4 py-2 font-medium border-r border-slate-200"><?php echo htmlspecialchars($t, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="p-0 border-r border-slate-200"><input type="text" id="neurodyn_<?php echo $k; ?>_r" class="w-full h-full px-2 py-2 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 text-center outline-none"></td>
                                        <td class="p-0 border-r border-slate-200"><input type="text" id="neurodyn_<?php echo $k; ?>_l" class="w-full h-full px-2 py-2 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 text-center outline-none"></td>
                                        <td class="p-0"><input type="text" id="neurodyn_<?php echo $k; ?>_c" class="w-full h-full px-3 py-2 border-0 bg-transparent focus:ring-2 focus:ring-inset focus:ring-sky-500 outline-none"></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="pt-6 border-t border-slate-100">
                        <h4 class="mb-2 text-sm font-semibold text-slate-700 underline decoration-sky-300 underline-offset-4">Muscle Tone</h4>
                        <p class="mb-4 text-xs italic text-slate-500">• Muscle test should be recorded during first assessment and before discharging the patient</p>

                        <div class="mb-4 bg-orange-50/50 border border-orange-100 rounded-lg p-3 text-xs text-slate-600 no-print">
                            <p class="font-bold text-orange-800 mb-2">Muscle Tone Grading Scale:</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-1.5">
                                <p><span class="font-bold text-orange-700">0</span> - No increase in tone</p>
                                <p><span class="font-bold text-orange-700">1</span> - Slight increase in tone giving a catch when limb is moved</p>
                                <p><span class="font-bold text-orange-700">2</span> - More marked increase in tone</p>
                                <p><span class="font-bold text-orange-700">3</span> - Considerable increase in tone – passive movement difficult</p>
                                <p><span class="font-bold text-orange-700">4</span> - Limb rigid</p>
                            </div>
                        </div>

                        <div class="mb-4 flex items-center gap-3 no-print">
                            <select id="muscle-tone-select" class="select-base mt-0" style="max-width: 220px;">
                                <option value="">--Select Region--</option>
                                <optgroup label="Lower Limb">
                                    <option value="Hip">Hip</option>
                                    <option value="Knee">Knee</option>
                                    <option value="Ankle">Ankle</option>
                                    <option value="Foot">Foot</option>
                                    <option value="Trunk">Trunk</option>
                                </optgroup>
                                <optgroup label="Upper Limb">
                                    <option value="Shoulder">Shoulder</option>
                                    <option value="Elbow">Elbow</option>
                                    <option value="Forearm">Forearm</option>
                                    <option value="Wrist">Wrist</option>
                                    <option value="Fingers">Fingers</option>
                                </optgroup>
                            </select>
                            <button type="button" id="add-muscle-tone-btn" class="btn-primary py-2 px-3">
                                <i class="fas fa-plus text-xs mr-1"></i> Add Region
                            </button>
                        </div>
                        <div id="muscle-tone-container" class="space-y-4 grid gap-4 lg:grid-cols-2">
                            <p id="muscle-tone-empty" class="text-sm italic text-slate-500 lg:col-span-2">No muscle tone regions recorded.</p>
                        </div>
                    </div>

                    <div class="pt-6 border-t border-slate-100">
                        <div class="grid gap-8 lg:grid-cols-2">
                            <div>
                                <h4 class="mb-3 text-sm font-semibold text-slate-700 underline decoration-sky-300 underline-offset-4">Balance disorders</h4>
                                <div class="overflow-hidden rounded-lg border border-slate-200">
                                    <table class="min-w-full text-sm text-left divide-y divide-slate-200">
                                        <tbody class="divide-y divide-slate-200 bg-white">
                                            <tr>
                                                <td class="px-4 py-2 font-bold text-slate-700 border-r border-slate-200 w-1/3 bg-slate-50" rowspan="4">Sitting</td>
                                                <td class="px-4 py-2"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_sit" value="Normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Normal</label></td>
                                            </tr>
                                            <tr><td class="px-4 py-2 border-t border-slate-200"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_sit" value="Good" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Good</label></td></tr>
                                            <tr><td class="px-4 py-2 border-t border-slate-200"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_sit" value="Poor" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Poor</label></td></tr>
                                            <tr><td class="px-4 py-2 border-t border-slate-200"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_sit" value="Not possible" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Not possible</label></td></tr>
                                            <tr>
                                                <td class="px-4 py-2 font-bold text-slate-700 border-r border-slate-200 border-t border-slate-300 w-1/3 bg-slate-50" rowspan="4">Standing</td>
                                                <td class="px-4 py-2 border-t border-slate-300"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_stand" value="Normal" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Normal</label></td>
                                            </tr>
                                            <tr><td class="px-4 py-2 border-t border-slate-200"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_stand" value="Good" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Good</label></td></tr>
                                            <tr><td class="px-4 py-2 border-t border-slate-200"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_stand" value="Poor" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Poor</label></td></tr>
                                            <tr><td class="px-4 py-2 border-t border-slate-200"><label class="inline-flex items-center gap-2 cursor-pointer w-full"><input type="radio" name="bal_stand" value="Not possible" class="text-sky-600 focus:ring-sky-500 h-4 w-4"> Not possible</label></td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div>
                                <h4 class="mb-3 text-sm font-semibold text-slate-700 underline decoration-sky-300 underline-offset-4">Coordination</h4>
                                <div class="overflow-hidden rounded-lg border border-slate-200">
                                    <table class="min-w-full text-sm text-center divide-y divide-slate-200">
                                        <thead class="bg-slate-50 border-b border-slate-200">
                                            <tr>
                                                <th class="px-2 py-2 border-r border-slate-200"></th>
                                                <th class="px-2 py-2 border-r border-slate-200" colspan="2">Good</th>
                                                <th class="px-2 py-2 border-r border-slate-200" colspan="2">Poor</th>
                                                <th class="px-2 py-2" colspan="2">Not possible</th>
                                            </tr>
                                            <tr class="text-xs bg-slate-100">
                                                <th class="border-r border-slate-200"></th>
                                                <th class="px-1 py-1 border-r border-slate-200 font-medium">L</th><th class="px-1 py-1 border-r border-slate-200 font-medium">R</th>
                                                <th class="px-1 py-1 border-r border-slate-200 font-medium">L</th><th class="px-1 py-1 border-r border-slate-200 font-medium">R</th>
                                                <th class="px-1 py-1 border-r border-slate-200 font-medium">L</th><th class="px-1 py-1 font-medium">R</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200 bg-white">
                                            <tr>
                                                <td class="px-2 py-3 font-bold text-slate-700 border-r border-slate-200 text-left bg-slate-50">UPPER LIMBS</td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ul_l" value="Good" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ul_r" value="Good" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ul_l" value="Poor" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ul_r" value="Poor" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ul_l" value="Not Possible" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="p-0 text-center"><input type="radio" name="coord_ul_r" value="Not Possible" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                            </tr>
                                            <tr>
                                                <td class="px-2 py-3 font-bold text-slate-700 border-r border-slate-200 text-left bg-slate-50">LOWER LIMBS</td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ll_l" value="Good" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ll_r" value="Good" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ll_l" value="Poor" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ll_r" value="Poor" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="border-r border-slate-200 p-0 text-center"><input type="radio" name="coord_ll_l" value="Not Possible" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                                <td class="p-0 text-center"><input type="radio" name="coord_ll_r" value="Not Possible" class="h-4 w-4 text-sky-600 focus:ring-sky-500 cursor-pointer"></td>
                                            </tr>
                                            <tr>
                                                <td colspan="7" class="p-3 text-left bg-slate-50 border-t border-slate-200">
                                                    <label class="form-label text-slate-700 font-bold mb-1">Comments:</label>
                                                    <textarea id="coordination_comments" class="w-full border border-slate-200 bg-white focus:ring-2 focus:ring-sky-500 p-2 text-sm rounded-md resize-none shadow-sm" rows="2" placeholder="Add coordination comments..."></textarea>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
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
                        <div><label class="form-label" for="physio-posture">Posture</label><input type="text" id="physio-posture" class="input-base" placeholder="Enter posture observation" autocomplete="off"></div>
                        <div>
                            <label class="form-label" for="physio-gait">Gait</label>
                            <select id="physio-gait" class="select-base">
                                <option value="">Select gait</option>
                                <option value="Normal">Normal</option>
                                <option value="Antalgic (short stance on affected side)">Antalgic (short stance on affected side)</option>
                                <option value="Propulsive (parkinsonian)">Propulsive (parkinsonian)</option>
                                <option value="Spastic (hemiplagic)">Spastic (hemiplagic)</option>
                                <option value="Scissors (crossing legs)">Scissors (crossing legs)</option>
                                <option value="Ataxic (drunken-man)">Ataxic (drunken-man)</option>
                                <option value="Strppage (foot drop)">Strppage (foot drop)</option>
                                <option value="Waddling ( duck like)">Waddling ( duck like)</option>
                                <option value="Trendelenburg (pelvic drop)">Trendelenburg (pelvic drop)</option>
                                <option value="Magnetic ( shuffling- feet stuck on ground)">Magnetic ( shuffling- feet stuck on ground)</option>
                                <option value="Limping  (painful)">Limping  (painful)</option>
                            </select>
                        </div>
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
                        <div class="mb-4 bg-sky-50/50 border border-sky-100 rounded-lg p-3 text-xs text-slate-600 no-print">
                            <p class="font-bold text-sky-800 mb-2">MMT Grading Scale:</p>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-1.5">
                                <p><span class="font-bold text-sky-700">0</span> - No contraction present</p>
                                <p><span class="font-bold text-sky-700">1</span> - Contraction visible without movement</p>
                                <p><span class="font-bold text-sky-700">2</span> - Movement possible without gravity or incomplete against gravity</p>
                                <p><span class="font-bold text-sky-700">3</span> - Movement possible against gravity into the fullest available range</p>
                                <p><span class="font-bold text-sky-700">4</span> - Movement possible against gravity and an added moderate resistance</p>
                                <p><span class="font-bold text-sky-700">5</span> - Muscle functions normally</p>
                            </div>
                        </div>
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
                                <option value="Foot">Foot</option>
                                <option value="Trunk">Trunk</option>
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
                        <label class="form-label">Total Sessions Required</label>
                        <input type="number" id="physio-sessions-required" class="input-base" min="1" step="1" placeholder="Recommended total sessions">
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
