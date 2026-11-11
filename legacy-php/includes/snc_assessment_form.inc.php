<?php
/**
 * Strength & Conditioning full assessment form (SnC specialists only).
 * Expects: $snc_athlete_prefill (array), $snc_specialist_name (string),
 *          optional $snc_assessment_readonly (bool).
 */
declare(strict_types=1);

/**
 * These three are set by whichever page includes this file (snc_session_report.php,
 * snc_report_view.php) before including it — never defined in this file itself. The @var
 * annotations below are for the IDE/static analyzer only; the ?? / empty() guards on each
 * usage already make the runtime safe if an includer forgets to set one.
 * @var array|null $snc_athlete_prefill
 * @var string|null $snc_specialist_name
 * @var bool|null $snc_assessment_readonly
 */

$snc_ro = !empty($snc_assessment_readonly);
$snc_dis = $snc_ro ? ' disabled' : '';
$ath = is_array($snc_athlete_prefill ?? null) ? $snc_athlete_prefill : [];
$spec_nm = htmlspecialchars((string)($snc_specialist_name ?? 'Specialist'), ENT_QUOTES, 'UTF-8');

$snc_esc = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};

$an = $snc_esc($ath['full_name'] ?? '');
$aid = $snc_esc((string)($ath['id'] ?? ''));
$ph = $snc_esc($ath['phone'] ?? '');
$em = $snc_esc($ath['email'] ?? '');
$sp = $snc_esc($ath['sport_type'] ?? '');

$dob_raw = trim((string)($ath['dob'] ?? ''));
$dob_val = '';
if ($dob_raw !== '') {
    $ts = strtotime($dob_raw);
    if ($ts !== false) {
        $dob_val = date('Y-m-d', $ts);
    }
}
$dob_val_esc = $snc_esc($dob_val);

$gender_db = trim((string)($ath['gender'] ?? ''));
$g_sel = static function (string $opt) use ($gender_db): string {
    return strcasecmp($gender_db, $opt) === 0 ? ' selected' : '';
};

$dom_db = trim((string)($ath['dominant_side'] ?? ''));
$d_sel = static function (string $opt) use ($dom_db): string {
    return strcasecmp($dom_db, $opt) === 0 ? ' selected' : '';
};

$level_esc = $snc_esc(trim((string)($ath['level'] ?? '')));
$training_age_esc = $snc_esc(trim((string)($ath['training_age_years'] ?? '')));

$ro_btn = $snc_ro ? ' hidden' : '';

// These Basic Information fields mirror data captured on the Registration form (name, DOB, gender,
// phone, email, sport, training age, competition level, dominant side) — a specialist filling in a
// session report should never be able to edit an athlete's registration details from here, so they
// stay reference-only regardless of report edit mode. Only session-specific fields (Report Date,
// Injury History) are actually editable.
// "disabled" (not "readonly") so this is airtight across every input type — some browsers still
// let a "readonly" date input's picker UI change the value, disabled blocks all interaction.
$snc_reg_ro_class = 'bg-slate-50 text-slate-500 cursor-not-allowed';
$snc_reg_ro_input = ' disabled title="From the registration form — not editable here"';
?>
<style>
@media (max-width: 767px) {
    /* Exercise Log Table Mobile Card Transformation */
    #section-log .overflow-x-auto {
        border: none !important;
        overflow: visible !important;
    }
    #section-log table.responsive-table,
    #section-log table.responsive-table tbody {
        display: block !important;
        width: 100% !important;
    }
    #section-log table.responsive-table thead {
        display: none !important;
    }
    #section-log table.responsive-table tbody tr {
        display: grid !important;
        grid-template-columns: 1fr 1fr !important;
        gap: 0.5rem 0.75rem !important;
        padding: 0.875rem !important;
        margin-bottom: 0.875rem !important;
        background: #f8fafc !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 0.75rem !important;
        position: relative !important;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03) !important;
    }
    #section-log table.responsive-table tbody tr td {
        display: block !important;
        padding: 0 !important;
        border: none !important;
    }
    /* Exercise Name (Full width top) */
    #section-log table.responsive-table tbody tr td:nth-child(1) {
        grid-column: span 2 !important;
        padding-right: 2rem !important;
    }
    #section-log table.responsive-table tbody tr td:nth-child(1)::before {
        content: "EXERCISE NAME";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Sets */
    #section-log table.responsive-table tbody tr td:nth-child(2)::before {
        content: "SETS";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Reps */
    #section-log table.responsive-table tbody tr td:nth-child(3)::before {
        content: "REPS";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Load */
    #section-log table.responsive-table tbody tr td:nth-child(4)::before {
        content: "LOAD";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Rest */
    #section-log table.responsive-table tbody tr td:nth-child(5)::before {
        content: "REST";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Time */
    #section-log table.responsive-table tbody tr td:nth-child(6)::before {
        content: "TIME";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Distance */
    #section-log table.responsive-table tbody tr td:nth-child(7)::before {
        content: "DISTANCE";
        display: block;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 2px;
        letter-spacing: 0.03em;
    }
    /* Action / Trash */
    #section-log table.responsive-table tbody tr td:nth-child(8) {
        position: absolute !important;
        top: 0.75rem !important;
        right: 0.75rem !important;
        grid-column: span 1 !important;
    }

    /* Screening & Assessment Tables: Enable smooth scroll and minimum width */
    #section-screening .overflow-x-auto table {
        min-width: 480px !important;
    }
    #section-screening input {
        min-width: 60px !important;
    }
}
</style>
<div id="snc-assessment-root" class="space-y-6">
    <div id="section-basic" class="card-base">
        <h2 class="card-title">Basic Information</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Athlete Name</label>
                <input type="text" name="basic_athlete_name" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="Enter name" value="<?php echo $an; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Athlete ID</label>
                <input type="text" name="basic_athlete_id" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="Registration ID" value="<?php echo $aid; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Date of Birth</label>
                <input type="date" name="basic_dob" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" value="<?php echo $dob_val_esc; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Gender</label>
                <select name="basic_gender" class="select-base mt-0 <?php echo $snc_reg_ro_class; ?>"<?php echo $snc_reg_ro_input; ?>>
                    <option value="">-- Select --</option>
                    <option value="Male"<?php echo $g_sel('Male'); ?>>Male</option>
                    <option value="Female"<?php echo $g_sel('Female'); ?>>Female</option>
                    <option value="Non-binary"<?php echo $g_sel('Non-binary'); ?>>Other</option>
                    <option value="Prefer not to say"<?php echo $g_sel('Prefer not to say'); ?>>Prefer not to say</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Phone</label>
                <input type="tel" name="basic_phone" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="Phone" value="<?php echo $ph; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Email</label>
                <input type="email" name="basic_email" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="Email" value="<?php echo $em; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Sport</label>
                <input type="text" name="basic_sport" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="e.g. Football" value="<?php echo $sp; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Training Age (years)</label>
                <input type="number" name="basic_training_age" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="0" min="0" value="<?php echo $training_age_esc; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Competition Level</label>
                <input type="text" name="basic_competition_level" class="input-base mt-0 <?php echo $snc_reg_ro_class; ?>" placeholder="e.g. State Level" value="<?php echo $level_esc; ?>"<?php echo $snc_reg_ro_input; ?>>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Dominant Side</label>
                <select name="basic_dominant_side" class="select-base mt-0 <?php echo $snc_reg_ro_class; ?>"<?php echo $snc_reg_ro_input; ?>>
                    <option value="">-- Select --</option>
                    <option value="Right"<?php echo $d_sel('Right'); ?>>Right</option>
                    <option value="Left"<?php echo $d_sel('Left'); ?>>Left</option>
                    <option value="Ambidextrous/Both"<?php echo $d_sel('Ambidextrous/Both'); ?>>Ambidextrous / Both</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500 mb-1">Report Date</label>
                <input type="date" name="basic_report_date" id="snc-report-date" class="input-base mt-0"<?php echo $snc_dis; ?>>
            </div>
            <div class="lg:col-span-4">
                <label class="block text-xs font-medium text-slate-500 mb-1">Injury History</label>
                <input type="text" name="basic_injury_history" class="input-base mt-0" placeholder="Past injuries and surgeries"<?php echo $snc_dis; ?>>
            </div>
        </div>

        <hr class="my-6 border-slate-100">
        <h3 class="text-sm font-bold text-sky-800 mb-3">Session summary (required for save)</h3>
        <p class="text-xs text-slate-500 mb-3">These fields map to the session record. You can sync duration from Training Details (hours) below.</p>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label class="form-label">Training type</label>
                <select name="training_type" id="snc-training-type" class="select-base" required<?php echo $snc_dis; ?>>
                    <option value="">-- Select --</option>
                    <option value="Strength">Strength</option>
                    <option value="Power">Power</option>
                    <option value="Agility">Agility</option>
                    <option value="Speed">Speed</option>
                    <option value="Endurance">Endurance</option>
                    <option value="Recovery">Recovery</option>
                </select>
            </div>
            <div>
                <label class="form-label">Duration (mins)</label>
                <input type="number" name="duration_mins" id="snc-duration-mins" min="1" max="360" class="input-base" required<?php echo $snc_dis; ?>>
            </div>
            <div>
                <label class="form-label">Session RPE (1–10)</label>
                <input type="number" name="session_rpe" id="snc-session-rpe" min="1" max="10" class="input-base" required<?php echo $snc_dis; ?>>
            </div>
            <div>
                <label class="form-label">Intensity</label>
                <input type="text" name="intensity" maxlength="80" class="input-base" placeholder="Low / Moderate / High"<?php echo $snc_dis; ?>>
            </div>
            <div class="lg:col-span-2">
                <label class="form-label">Session load (duration × RPE)</label>
                <input type="number" name="session_load" id="snc-session-load" class="input-base bg-slate-50" readonly<?php echo $snc_dis; ?>>
            </div>
        </div>
    </div>

    <div class="bg-white border border-slate-200 rounded-xl p-4 no-print<?php echo $ro_btn ? ' hidden' : ''; ?>">
        <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-3">Section visibility</p>
        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4 text-sm text-slate-700">
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-pdf"> Upload PDF</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-periodization"> Season Periodization</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-training"> Training Details</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-log"> Exercise Log</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-wellness"> Wellness Score</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-acwr"> ACWR Monitoring</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-screening"> Injury Risk Screening</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" class="snc-section-toggle" data-target="section-coach-notes"> Coach Notes</label>
            <label class="inline-flex items-center gap-2"><input type="checkbox" id="snc-other-toggle"> Other</label>
        </div>
        <div id="snc-other-wrap" class="mt-3 hidden">
            <label class="form-label">Other assessment details</label>
            <textarea name="other_assessment_details" class="textarea-base" rows="3" placeholder="Enter other assessment details"<?php echo $snc_dis; ?>></textarea>
        </div>
    </div>

    <div id="sections-container" class="space-y-6">
        <div id="section-pdf" class="card-base no-print">
            <h2 class="card-title">
                Upload PDF Document
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-pdf"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="flex items-start gap-4 flex-wrap">
                <div class="flex-1 min-w-[200px]">
                    <div class="mt-1 flex justify-center rounded-lg border border-dashed border-slate-300 px-6 py-8 hover:bg-slate-50 transition-colors text-center">
                        <div>
                            <i class="fas fa-file-pdf text-3xl text-slate-400 mb-3"></i>
                            <label for="file-upload" class="cursor-pointer block text-sm font-semibold text-sky-600 hover:text-sky-500">
                                Upload a file or drag and drop
                                <input id="file-upload" name="pdf_upload" type="file" class="sr-only" accept=".pdf"<?php echo $snc_dis; ?>>
                            </label>
                            <p class="text-xs text-slate-500 mt-1">File name is stored in the report snapshot (upload persistence optional).</p>
                        </div>
                    </div>
                </div>
                <div class="w-64 shrink-0 rounded-lg border border-slate-200 bg-slate-50 p-4">
                    <h3 class="text-sm font-medium text-slate-900 mb-2">Current File</h3>
                    <p id="snc-pdf-label" class="text-sm text-slate-500 italic">No PDF uploaded</p>
                </div>
            </div>
        </div>

        <div id="section-periodization" class="card-base">
            <h2 class="card-title">
                Season Periodization
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-periodization"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="space-y-6">
                <div class="max-w-md">
                    <label class="form-label">Season Phase</label>
                    <select name="periodization_phase" class="select-base"<?php echo $snc_dis; ?>>
                        <option value="">-- Select Phase --</option>
                        <option value="off_season">Off-Season</option>
                        <option value="on_season">On-Season</option>
                        <option value="competition">Competition</option>
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <label class="form-label mb-0">List of Matches</label>
                        <button type="button" id="add-match-btn" class="btn-secondary py-1 px-3 text-xs<?php echo $ro_btn; ?>"<?php echo $snc_dis; ?>><i class="fas fa-plus"></i> Add Match</button>
                    </div>
                    <div id="empty-match-msg" class="rounded-lg border border-slate-200 bg-slate-50 p-6 text-center">
                        <p class="text-sm text-slate-500">No match dates added yet.</p>
                    </div>
                    <div id="match-list" class="space-y-2 mt-3"></div>
                </div>
            </div>
        </div>

        <div id="section-training" class="card-base">
            <h2 class="card-title">
                Training Details
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-training"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="space-y-8">
                <div>
                    <h3 class="text-base font-medium text-sky-800 mb-3">1. Skill Training</h3>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div><label class="form-label">Type</label><select name="skill_training_type" class="select-base"<?php echo $snc_dis; ?>><option value="">-- Select --</option><option value="sports">Sports specific</option></select></div>
                        <div><label class="form-label">Duration (Hours)</label><input type="number" step="0.01" id="skill-duration" name="skill_duration_hours" class="input-base"<?php echo $snc_dis; ?>></div>
                        <div><label class="form-label">RPE - Planned (/10)</label><input type="number" min="0" max="10" name="skill_rpe_planned" class="input-base"<?php echo $snc_dis; ?>></div>
                        <div><label class="form-label">PRPE - Perceived (/10)</label><input type="number" min="0" max="10" name="skill_prpe" class="input-base"<?php echo $snc_dis; ?>></div>
                    </div>
                </div>
                <hr class="border-slate-100">
                <div>
                    <h3 class="text-base font-medium text-sky-800 mb-3">2. Strength &amp; Conditioning</h3>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div><label class="form-label">Type</label><select name="sc_training_type" class="select-base"<?php echo $snc_dis; ?>><option value="">-- Select --</option><option value="strength">Strength</option></select></div>
                        <div><label class="form-label">Duration (Hours)</label><input type="number" step="0.01" id="sc-duration" name="sc_duration_hours" class="input-base"<?php echo $snc_dis; ?>></div>
                        <div><label class="form-label">RPE - Planned (/10)</label><input type="number" min="0" max="10" name="sc_rpe_planned" class="input-base"<?php echo $snc_dis; ?>></div>
                        <div><label class="form-label">PRPE - Perceived (/10)</label><input type="number" min="0" max="10" id="sc-rpe" name="sc_prpe" class="input-base rpe-trigger"<?php echo $snc_dis; ?>></div>
                    </div>
                </div>
                <div class="rounded-md bg-slate-50 p-4 border border-slate-200">
                    <label class="form-label font-bold text-slate-800">Total Duration (Hours)</label>
                    <input type="text" id="total-duration-display" class="input-base max-w-xs font-semibold" value="0.00" disabled>
                </div>
            </div>
        </div>

        <div id="section-log" class="card-base">
            <h2 class="card-title">
                Exercise Log
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-log"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="flex justify-end mb-4">
                <button type="button" id="add-exercise-btn" class="btn-secondary py-1 px-3 text-xs<?php echo $ro_btn; ?>"<?php echo $snc_dis; ?>><i class="fas fa-plus"></i> Add Exercise</button>
            </div>
            <div class="overflow-x-auto custom-scrollbar rounded-lg border border-slate-200">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm responsive-table">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-4 py-3 font-semibold text-slate-700">Exercise Name</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-20">Sets</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-20">Reps</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-32">Load</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-28">Rest</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-28">Time</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-28">Distance</th>
                            <th class="px-4 py-3 font-semibold text-slate-700 w-16 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody id="exercise-tbody" class="divide-y divide-slate-200 bg-white">
                        <tr>
                            <td class="px-4 py-2"><input type="text" name="exercise_name[]" class="input-base mt-0 py-1.5" placeholder="Exercise"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2"><input type="number" name="exercise_sets[]" class="input-base mt-0 py-1.5" placeholder="0"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2"><input type="text" name="exercise_reps[]" class="input-base mt-0 py-1.5 snc-reps-input" placeholder="0" inputmode="numeric" pattern="[0-9]*" maxlength="2" data-max-reps="30"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2"><input type="text" name="exercise_load[]" class="input-base mt-0 py-1.5" placeholder="0"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2"><input type="number" name="exercise_rest[]" class="input-base mt-0 py-1.5" placeholder="0"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2"><input type="text" name="exercise_time[]" class="input-base mt-0 py-1.5" placeholder="Time"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2"><input type="text" name="exercise_distance[]" class="input-base mt-0 py-1.5" placeholder="Distance"<?php echo $snc_dis; ?>></td>
                            <td class="px-4 py-2 text-center">
                                <button type="button" class="snc-ex-del text-red-500 hover:text-red-700 p-1<?php echo $ro_btn; ?>"<?php echo $snc_dis; ?>><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div id="section-wellness" class="card-base">
            <h2 class="card-title">
                Wellness Score
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-wellness" title="Remove Section"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="grid gap-6 md:grid-cols-2">
                <div class="space-y-4">
                    <div>
                        <label class="form-label">Sleep Duration (hours)</label>
                        <input type="number" step="0.01" id="wellness-sleep-duration" name="wellness_sleep_duration" class="input-base wellness-trigger" placeholder="0.00"<?php echo $snc_dis; ?>>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label class="form-label">Sleep Quality (1–10)</label>
                            <input type="number" min="1" max="10" id="wellness-sleep-quality" name="sleep_quality" class="input-base wellness-trigger" placeholder="1-10"<?php echo $snc_dis; ?>>
                        </div>
                        <div>
                            <label class="form-label">Stress (maps to fatigue field)</label>
                            <input type="number" min="1" max="10" id="wellness-stress-level" name="fatigue_level" class="input-base wellness-trigger" placeholder="1-10"<?php echo $snc_dis; ?>>
                        </div>
                        <div>
                            <label class="form-label">Soreness (1–10)</label>
                            <input type="number" min="1" max="10" id="wellness-soreness" name="muscle_soreness" class="input-base wellness-trigger" placeholder="1-10"<?php echo $snc_dis; ?>>
                        </div>
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 sm:p-6 flex items-center justify-center h-[220px] sm:h-[260px] min-h-[200px]">
                    <canvas id="wellnessChart"></canvas>
                </div>
            </div>
        </div>

        <div id="section-acwr" class="card-base bg-sky-50/50 border-sky-100">
            <h2 class="card-title !border-sky-100">
                ACWR Monitoring
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-acwr"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="grid gap-4 md:grid-cols-4">
                <div class="rounded-lg bg-white p-4 border border-slate-200">
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide">Daily (A.U.)</label>
                    <p id="daily-workload-display" class="text-2xl font-bold">0.00</p>
                </div>
                <div class="rounded-lg bg-white p-4 border border-slate-200">
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide">Acute</label>
                    <input type="number" id="acute-workload" name="acwr_acute" step="0.01" class="input-base text-lg font-bold"<?php echo $snc_dis; ?>>
                </div>
                <div class="rounded-lg bg-white p-4 border border-slate-200">
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wide">Chronic</label>
                    <input type="number" id="chronic-workload" name="acwr_chronic" step="0.01" class="input-base text-lg font-bold"<?php echo $snc_dis; ?>>
                </div>
                <div class="rounded-lg bg-sky-600 p-4 border border-sky-700 text-white">
                    <label class="block text-xs font-semibold text-sky-200 uppercase tracking-wide">Ratio</label>
                    <p id="acwr-ratio" class="text-2xl font-bold">0.00</p>
                </div>
            </div>
        </div>

        <div id="section-screening" class="card-base">
            <h2 class="card-title">
                Injury Risk Screening
                <button type="button" class="btn-remove remove-trigger<?php echo $ro_btn; ?>" data-target="section-screening"<?php echo $snc_dis; ?>><i class="fas fa-times-circle"></i></button>
            </h2>
            <div class="space-y-6">
                <div>
                    <label class="form-label text-xs uppercase font-bold text-slate-400">Scapular Dyskinesia Test</label>
                    <input type="text" name="screening_scapular" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                </div>
                <div class="overflow-x-auto custom-scrollbar rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm responsive-table">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-1/3">Fields</th>
                                <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-1/3">Right</th>
                                <th class="px-4 py-3 font-semibold text-slate-700 w-1/3">Left</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            <tr>
                                <td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Upper Limb Flexibility</td>
                                <td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_ub_flex_r" class="w-full rounded-md border border-slate-200 px-2 py-1 outline-none focus:border-sky-500"<?php echo $snc_dis; ?>></td>
                                <td class="px-4 py-2"><input type="text" name="screen_ub_flex_l" class="w-full rounded-md border border-slate-200 px-2 py-1 outline-none focus:border-sky-500"<?php echo $snc_dis; ?>></td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Shoulder Internal Rotation</td>
                                <td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_sh_ir_r" class="w-full rounded-md border border-slate-200 px-2 py-1 outline-none focus:border-sky-500"<?php echo $snc_dis; ?>></td>
                                <td class="px-4 py-2"><input type="text" name="screen_sh_ir_l" class="w-full rounded-md border border-slate-200 px-2 py-1 outline-none focus:border-sky-500"<?php echo $snc_dis; ?>></td>
                            </tr>
                            <tr>
                                <td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Shoulder External Rotation</td>
                                <td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_sh_er_r" class="w-full rounded-md border border-slate-200 px-2 py-1 outline-none focus:border-sky-500"<?php echo $snc_dis; ?>></td>
                                <td class="px-4 py-2"><input type="text" name="screen_sh_er_l" class="w-full rounded-md border border-slate-200 px-2 py-1 outline-none focus:border-sky-500"<?php echo $snc_dis; ?>></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label text-xs uppercase font-bold text-slate-400">Thoracic Rotation</label>
                        <input type="text" name="screen_thor_rot" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                    </div>
                    <div>
                        <label class="form-label text-xs uppercase font-bold text-slate-400">Sit And Reach Test</label>
                        <input type="text" name="screen_sit_reach" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                    </div>
                </div>
                <div class="overflow-x-auto custom-scrollbar rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm responsive-table">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-1/3">Fields</th>
                                <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-1/3">Right</th>
                                <th class="px-4 py-3 font-semibold text-slate-700 w-1/3">Left</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Single Leg Squat</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_sls_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_sls_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Weight Bearing Lunge Test</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_wblt_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_wblt_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Hamstrings Flexibility</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_ham_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_ham_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Quadriceps Flexibility</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_quad_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_quad_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Hip External Rotation</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_hip_er_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_hip_er_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Hip Internal Rotation</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_hip_ir_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_hip_ir_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Hip Extension</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_hip_ext_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_hip_ext_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Active SLR</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_slr_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_slr_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <label class="form-label text-xs uppercase font-bold text-slate-400">Prone Plank</label>
                    <input type="text" name="screen_prone_plank" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                </div>
                <div class="overflow-x-auto custom-scrollbar rounded-lg border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-sm responsive-table">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-1/3">Fields</th>
                                <th class="px-4 py-3 font-semibold text-slate-700 border-r border-slate-200 w-1/3">Right</th>
                                <th class="px-4 py-3 font-semibold text-slate-700 w-1/3">Left</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Side Plank</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_side_plank_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_side_plank_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                            <tr><td class="px-4 py-3 border-r border-slate-200 font-medium text-slate-700">Stork Standing Balance Test</td><td class="px-4 py-2 border-r border-slate-200"><input type="text" name="screen_stork_r" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td><td class="px-4 py-2"><input type="text" name="screen_stork_l" class="w-full border border-slate-200 rounded px-2 py-1"<?php echo $snc_dis; ?>></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="form-label text-xs uppercase font-bold text-slate-400">Deep Squat</label>
                        <input type="text" name="screen_deep_squat" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                    </div>
                    <div>
                        <label class="form-label text-xs uppercase font-bold text-slate-400">Pushup</label>
                        <input type="text" name="screen_pushup" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                    </div>
                    <div>
                        <label class="form-label text-xs uppercase font-bold text-slate-400">FMS Score</label>
                        <input type="text" name="screen_fms" class="input-base mt-1" placeholder="Enter result"<?php echo $snc_dis; ?>>
                    </div>
                </div>
                <div>
                    <label class="form-label text-xs uppercase font-bold text-slate-400">Summary</label>
                    <textarea name="screening_summary" class="textarea-base mt-1" rows="4" placeholder="Overall assessment summary..."<?php echo $snc_dis; ?>></textarea>
                </div>
            </div>
        </div>
    </div>

    <div id="section-coach-notes" class="card-base">
        <h2 class="card-title">Coach Notes</h2>
        <textarea name="coach_notes" rows="4" class="textarea-base" placeholder="Observations, technique, tweaks..."<?php echo $snc_dis; ?>></textarea>
    </div>

    <div id="section-snc-signature" class="card-base border-t-2 border-sky-100">
        <h2 class="card-title">Specialist Signature</h2>
        <div class="max-w-md">
            <label class="form-label">Specialist Name</label>
            <input type="text" name="basic_therapist_name" id="snc-specialist-signature-name" class="input-base mt-1" placeholder="Enter name" value="<?php echo $spec_nm; ?>"<?php echo $snc_dis; ?>>
        </div>
    </div>

    <input type="hidden" name="report_payload" id="snc-report-payload-field" value="">
</div>
