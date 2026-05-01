<?php
declare(strict_types=1);
$_physio_st_lib = require __DIR__ . '/physio_special_tests_library_data.php';
$specialTestsByJointJson = json_encode(
    $_physio_st_lib['byJoint'] ?? [],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
$specialTestsByConditionJson = json_encode(
    $_physio_st_lib['byCondition'] ?? [],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
if ($specialTestsByJointJson === false) {
    $specialTestsByJointJson = '[]';
}
if ($specialTestsByConditionJson === false) {
    $specialTestsByConditionJson = '[]';
}
unset($_physio_st_lib);
$_physio_ex_lib = require __DIR__ . '/physio_exercise_library_data.php';
$exercisesByJointJson = json_encode(
    $_physio_ex_lib['byJoint'] ?? [],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
$exercisesByConditionJson = json_encode(
    $_physio_ex_lib['byCondition'] ?? [],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);
if ($exercisesByJointJson === false) {
    $exercisesByJointJson = '[]';
}
if ($exercisesByConditionJson === false) {
    $exercisesByConditionJson = '[]';
}
unset($_physio_ex_lib);
?>
<script>
(function () {
    const SPECIAL_TESTS_BY_JOINT = <?php echo $specialTestsByJointJson; ?>;
    const SPECIAL_TESTS_BY_CONDITION = <?php echo $specialTestsByConditionJson; ?>;
    const EXERCISES_BY_JOINT = <?php echo $exercisesByJointJson; ?>;
    const EXERCISES_BY_CONDITION = <?php echo $exercisesByConditionJson; ?>;
    let libraryActiveTab = 'joint';
    var searchIndexCache = null;
    var searchIndexForType = '';

    var SPECIAL_CONDITION_SUMMARIES = {
        'Cervical Radiculopathy': 'Nerve root compression (C5–C8) with radicular pain, dermatomal symptoms, or referred upper-limb complaints.',
        'Cervical Myelopathy (RED FLAG)': 'Spinal cord dysfunction — bilateral or upper motor neuron signs; requires urgent escalation.',
        'Rotator Cuff Tendinopathy / Tear': 'Supraspinatus, infraspinatus, and subscapularis involvement with pain or weakness on resisted testing.',
        'Subacromial Impingement Syndrome': 'Compression or irritation of subacromial structures — often painful arc and positive impingement tests.',
        'Shoulder Instability (Anterior)': 'Anterior labrum and capsule — apprehension with abduction/external rotation.',
        'SLAP / Labral Lesion': 'Superior labral involvement — deep joint pain, clicking, overhead symptoms.',
        'Lateral Epicondylitis (Tennis Elbow)': 'Extensor tendon origin overload — pain with resisted wrist extension.',
        'Medial Epicondylitis (Golfer\'s Elbow)': 'Flexor–pronator mass irritation at the medial epicondyle.',
        'Carpal Tunnel Syndrome': 'Median nerve compression at the carpal tunnel — nocturnal symptoms and thenar involvement possible.',
        'De Quervain\'s Tenosynovitis': 'First dorsal compartment tendinopathy — pain over the radial styloid.',
        'Femoroacetabular Impingement (FAI)': 'Cam/pincer morphology — deep groin pain, limited internal rotation.',
        'Hip Labral Tear': 'Intra-articular hip pathology — clicking, locking, pivot-related pain.',
        'ACL Injury': 'Anterior tibial translation — pivot shift and Lachman often key.',
        'PCL Injury': 'Posterior tibial sag — posterior drawer and sag sign.',
        'Meniscal Injury': 'Joint-line symptoms — McMurray / Thessaly cluster with mechanical locking.',
        'Patellofemoral Pain Syndrome': 'Anterior knee pain — maltracking and load-related symptoms.',
        'Lateral Ankle Sprain (ATFL)': 'Inversion injury — anterior drawer and talar tilt.',
        'Achilles Tendon Rupture': 'Sudden calf pain — Thompson / squeeze test.',
        'Plantar Fasciitis': 'Proximal plantar fascia overload — first-step pain and medial heel tenderness.',
        'Sacroiliac Joint Dysfunction': 'SI cluster tests — thigh thrust, compression, distraction, Gaenslen, FABER.'
    };

    var EXERCISE_CONDITION_SUMMARIES = {
        'Rotator Cuff Tendinopathy / Partial Tear': 'Progressive loading for pain-free ROM, cuff and scapular control, then overhead demand.',
        'Frozen Shoulder (Adhesive Capsulitis)': 'Capsular mobility first; strengthen within available range — pain-guided pacing.',
        'ACL Reconstruction (Post-op)': 'Criteria-based phases from activation through running and return to sport.',
        'Meniscal Injury (Conservative / Post-op)': 'Protect healing tissue; closed-chain strength then agility — depth progressed carefully.',
        'Patellofemoral Pain Syndrome (PFPS)': 'Hip and quad control with squat mechanics and load progression.',
        'Lumbar Disc Bulge / Prolapse': 'Symptom modulation, then core stability and graded functional loading.',
        'Mechanical Low Back Pain': 'Movement, core endurance, and task-specific retraining.',
        'Scoliosis (Adolescent / Adult)': 'Curve-aware exercises — not generic symmetrical programmes alone.',
        'Ankle Sprain (Grade I–III)': 'ROM → strength → proprioception → return to run/cut.',
        'Plantar Fasciitis': 'Tissue capacity, calf mobility, and progressive heel loading.',
        'Tennis / Golfer\'s Elbow': 'Isometrics → eccentrics → functional grip and sport load.',
        'Hip OA / Hip Pain': 'Mobility, strength, and function for daily and recreational goals.'
    };

    function getGoalsLine(cat) {
        if (!cat.groups) return '';
        for (var gi = 0; gi < cat.groups.length; gi++) {
            var L = cat.groups[gi].label;
            if (L && /^goals$/i.test(String(L).trim())) {
                var it = cat.groups[gi].items;
                return (it && it.length) ? it.join(', ') : '';
            }
        }
        return '';
    }

    function getFocusLine(cat) {
        if (!cat.groups) return '';
        for (var gi = 0; gi < cat.groups.length; gi++) {
            var L = cat.groups[gi].label;
            if (L && /^focus$/i.test(String(L).trim())) {
                var it = cat.groups[gi].items;
                return (it && it.length) ? it.join(', ') : '';
            }
        }
        return '';
    }

    function getStructuresLine(cat) {
        if (!cat.groups) return '';
        var g = null;
        for (var si = 0; si < cat.groups.length; si++) {
            var L = cat.groups[si].label;
            if (L && /^structures$/i.test(String(L).trim())) {
                g = cat.groups[si];
                break;
            }
        }
        if (!g || !g.items || !g.items.length) return '';
        return g.items.join(', ');
    }

    function getConditionCardSummary(cat, libType) {
        if (cat.summary) return cat.summary;
        if (libType === 'exercise') {
            var se = EXERCISE_CONDITION_SUMMARIES[cat.category];
            if (se) return se;
            var g = getGoalsLine(cat);
            if (g) return 'Goals: ' + g + '.';
            var f = getFocusLine(cat);
            if (f) return 'Focus: ' + f + '.';
            return 'Phased exercises and progressions for this presentation.';
        }
        var s = SPECIAL_CONDITION_SUMMARIES[cat.category];
        if (s) return s;
        var st = getStructuresLine(cat);
        return st ? ('Structures involved: ' + st + '.') : 'Clinical tests and documentation for this condition.';
    }

    function getCardPreviewLine(cat, libType) {
        if (libType === 'exercise') {
            var goals = getGoalsLine(cat);
            if (goals) return { label: 'Goals', text: goals };
            var focus = getFocusLine(cat);
            if (focus) return { label: 'Focus', text: focus };
            return null;
        }
        var st = getStructuresLine(cat);
        return st ? { label: 'Structures', text: st } : null;
    }

    function formatConditionProtocol(cat) {
        var lines = [cat.category, ''];
        if (cat.groups) {
            cat.groups.forEach(function (g) {
                if (!g.items || !g.items.length) return;
                lines.push(g.label + ':');
                g.items.forEach(function (it) { lines.push('  • ' + it); });
                lines.push('');
            });
        } else if (cat.items) {
            cat.items.forEach(function (it) { lines.push('• ' + it); });
        }
        return lines.join('\n').replace(/\n+$/, '');
    }

    function appendToSpecialTests(text) {
        var ta = document.getElementById('textarea-special-tests');
        if (!ta || !text) return;
        var cur = ta.value.trim();
        ta.value = cur ? (cur + '\n\n' + text) : text;
    }

    function appendToExercises(text) {
        var ta = document.getElementById('textarea-exercises');
        if (!ta || !text) return;
        var cur = ta.value.trim();
        ta.value = cur ? (cur + '\n\n' + text) : text;
    }

    function appendToActiveLibrary(text) {
        if (currentLibraryType === 'exercises') appendToExercises(text);
        else appendToSpecialTests(text);
    }

    function buildSearchIndex() {
        if (searchIndexCache && searchIndexCache.length && searchIndexForType === currentLibraryType) {
            return searchIndexCache;
        }
        searchIndexCache = [];
        searchIndexForType = currentLibraryType || '';
        function walk(cats, kind) {
            cats.forEach(function (cat) {
                if (cat.is_intro) return;
                if (cat.groups) {
                    cat.groups.forEach(function (g) {
                        (g.items || []).forEach(function (item) {
                            searchIndexCache.push({ text: item, ctx: cat.category, sub: g.label || '', kind: kind });
                        });
                    });
                } else if (cat.items) {
                    cat.items.forEach(function (item) {
                        searchIndexCache.push({ text: item, ctx: cat.category, sub: '', kind: kind });
                    });
                }
            });
        }
        if (currentLibraryType === 'exercises') {
            walk(EXERCISES_BY_JOINT, 'joint');
            walk(EXERCISES_BY_CONDITION, 'condition');
        } else {
            walk(SPECIAL_TESTS_BY_JOINT, 'joint');
            walk(SPECIAL_TESTS_BY_CONDITION, 'condition');
        }
        return searchIndexCache;
    }
    let currentLibraryType = '';
    const JOINT_DATA = {
        'Cervical Spine': ['Flexion', 'Extension', 'Lateral Flexion Left', 'Lateral Flexion Right', 'Rotation Left', 'Rotation Right'],
        'Shoulder': ['Flexion', 'Extension', 'Abduction', 'Adduction', 'Internal Rotation', 'External Rotation'],
        'Elbow': ['Flexion', 'Extension'],
        'Forearm': ['Supination', 'Pronation'],
        'Wrist': ['Flexion', 'Extension'],
        'Hand and thumb': ['CMC Flexion', 'CMC Extension', 'MP Flexion', 'MP Extension'],
        'Fingers': ['MP Flexion', 'PIP Flexion', 'DIP Flexion'],
        'Trunk and thoracic': ['Flexion', 'Extension', 'Rotation L/R'],
        'Hip': ['Flexion', 'Extension', 'Abduction', 'Adduction', 'Internal Rotation', 'External Rotation'],
        'Knee': ['Flexion', 'Extension'],
        'Ankle': ['Dorsiflexion', 'Plantarflexion', 'Inversion', 'Eversion'],
        'Tarsal': ['Inversion', 'Eversion']
    };
    const JOINT_HAS_SIDE = {
        'Shoulder': true, 'Elbow': true, 'Forearm': true, 'Wrist': true,
        'Hand and thumb': true, 'Fingers': true, 'Hip': true, 'Knee': true,
        'Ankle': true, 'Tarsal': true
    };

    function collectSectionText(id) {
        const sec = document.getElementById(id);
        if (!sec) return '';
        const out = [];

        function findLabel(el) {
            if (!el) return '';
            let labelText = '';

            // 1. Explicit <label for="id">
            if (el.id) {
                const explLabel = document.querySelector('label[for="' + el.id + '"]');
                if (explLabel) labelText = explLabel.innerText.trim();
            }

            // 2. Implicit <label><input>...</label>
            if (!labelText) {
                const pLabel = el.closest('label');
                if (pLabel) labelText = pLabel.innerText.trim();
            }

            // 3. Robust Sibling/Parent Search
            if (!labelText) {
                // Check immediate siblings
                let prev = el.previousElementSibling;
                while (prev) {
                    if (/^(LABEL|H[1-6]|SPAN|P|B|STRONG)$/i.test(prev.tagName) && 
                        (prev.classList.contains('form-label') || prev.tagName === 'LABEL')) {
                        labelText = prev.innerText.trim();
                        break;
                    }
                    prev = prev.previousElementSibling;
                }

                // Check parent's siblings (common for field wrappers)
                if (!labelText && el.parentElement) {
                    let pPrev = el.parentElement.previousElementSibling;
                    while (pPrev) {
                        if (/^(LABEL|H[1-6]|SPAN|P|B|STRONG)$/i.test(pPrev.tagName)) {
                            labelText = pPrev.innerText.trim();
                            break;
                        }
                        pPrev = pPrev.previousElementSibling;
                    }
                    // Check parent's first child if parent is a container for label + input
                    if (!labelText) {
                        const firstChild = el.parentElement.firstElementChild;
                        if (firstChild && firstChild !== el && /^(LABEL|H[1-6]|SPAN|P|B|STRONG)$/i.test(firstChild.tagName)) {
                            labelText = firstChild.innerText.trim();
                        }
                    }
                }
            }

            // 4. Table Headers (ROM/MMT)
            if (!labelText && el.closest('td')) {
                const td = el.closest('td');
                const row = td.closest('tr');
                const table = td.closest('table');
                if (row && table) {
                    const cellIndex = td.cellIndex;
                    const firstTd = row.querySelector('td');
                    const jointLabel = (firstTd && firstTd !== td) ? firstTd.innerText.trim() : '';
                    const thead = table.querySelector('thead');
                    let colLabel = '';
                    if (thead) {
                        const headerRow = thead.querySelector('tr');
                        if (headerRow && headerRow.cells[cellIndex]) colLabel = headerRow.cells[cellIndex].innerText.trim();
                    }
                    labelText = jointLabel + (colLabel ? ' (' + colLabel + ')' : '');
                }
            }

            // 5. Section Fallback (Container title)
            if (!labelText) {
                const section = el.closest('[id^="section-"]');
                if (section) {
                    const title = section.querySelector('.section-title h3, h4, h5');
                    if (title) labelText = title.innerText.trim().replace(/^\d+\.\s*/, '');
                }
            }

            // 6. Placeholder / Attribute Fallback
            if (!labelText) {
                labelText = el.placeholder || el.title || el.getAttribute('aria-label') || '';
                if (labelText.length > 50) labelText = labelText.substring(0, 47) + '...';
            }

            return labelText ? labelText.replace(/[:*]+$/, '').trim() : '';
        }

        sec.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.type === 'button' || el.type === 'submit' || el.type === 'hidden') return;
            if (el.closest('#library-modal')) return;

            let labelText = findLabel(el);

            if (el.type === 'checkbox') {
                if (el.checked) {
                    out.push(labelText || 'Selected');
                }
            } else if (el.type === 'range') {
                const def = (el.defaultValue !== undefined && el.defaultValue !== null) ? String(el.defaultValue) : '';
                if (String(el.value) !== def) {
                    out.push('VAS: ' + el.value + '/10');
                }
            } else if (el.value && String(el.value).trim()) {
                const val = String(el.value).trim();
                if (labelText && labelText.toLowerCase() !== val.toLowerCase()) {
                    out.push(labelText + ': ' + val);
                } else {
                    out.push(val);
                }
            }
        });
        return out.join('\n');
    }

    function parseJointTable(containerSelector) {
        const results = [];
        const container = document.querySelector(containerSelector);
        if (!container) return results;

        container.querySelectorAll('div[data-joint]').forEach(jointDiv => {
            const jointName = jointDiv.getAttribute('data-joint');
            const rows = [];
            jointDiv.querySelectorAll('tbody tr').forEach(tr => {
                const cells = tr.querySelectorAll('td');
                if (cells.length >= 4) {
                    const movement = cells[0].innerText.trim();
                    const left = cells[1].querySelector('input')?.value.trim() || '';
                    const right = cells[3].querySelector('input')?.value.trim() || '';
                    if (left || right) {
                        rows.push({ movement, left, right });
                    }
                } else if (cells.length >= 2) {
                    const movement = cells[0].innerText.trim();
                    const value = cells[1].querySelector('input')?.value.trim() || '';
                    if (value) {
                        rows.push({ movement, value, left: value, right: '' });
                    }
                }
            });
            if (rows.length > 0) {
                results.push({ jointName, rows });
            }
        });
        return results;
    }

    function collectPhysioDetailedPayload() {
        const data = {};
        data.report_date = document.getElementById('report-date-input')?.value || '';
        
        // 1. Subjective
        data.chief_complaints = [];
        document.querySelectorAll('#chief-complaints-container input').forEach(inp => {
            if (inp.value.trim()) data.chief_complaints.push(inp.value.trim());
        });
        const hopiTextarea = document.querySelector('#section-subjective textarea');
        data.hopi = hopiTextarea ? hopiTextarea.value.trim() : '';
        data.referred_by = document.getElementById('physio-referred-by')?.value.trim() || '';

        // 2. Pain
        data.pain_location = document.querySelector('#section-pain input[placeholder*="location"]')?.value.trim() || '';
        data.vas_score = parseInt(document.getElementById('vas-slider')?.value || '0');
        data.pain_type = document.querySelector('#section-pain select')?.value || '';
        const painTextareas = document.querySelectorAll('#section-pain textarea');
        data.aggravating_factors = painTextareas[0]?.value.trim() || '';
        data.relieving_factors = painTextareas[1]?.value.trim() || '';

        // 3. Medical
        const medTextareas = document.querySelectorAll('#section-medical textarea');
        data.past_medical_history = medTextareas[0]?.value.trim() || '';
        data.past_surgical_history = medTextareas[1]?.value.trim() || '';
        data.relevant_history = medTextareas[2]?.value.trim() || '';

        // 4. Observation
        data.local_observation = [];
        document.querySelectorAll('#local-observations-container input').forEach(inp => {
            if (inp.value.trim()) data.local_observation.push(inp.value.trim());
        });
        const observationInputs = document.querySelectorAll('#section-observation input.input-base');
        data.posture = observationInputs[observationInputs.length - 2]?.value.trim() || '';
        data.gait = observationInputs[observationInputs.length - 1]?.value.trim() || '';

        // 5. Palpation
        data.tenderness = [];
        document.querySelectorAll('#tenderness-container input').forEach(inp => {
            if (inp.value.trim()) data.tenderness.push(inp.value.trim());
        });
        const palpationInputs = document.querySelectorAll('#section-palpation input.input-base');
        data.temperature = palpationInputs[palpationInputs.length - 2]?.value.trim() || '';
        data.edema = palpationInputs[palpationInputs.length - 1]?.value.trim() || '';

        // 6. On Examination
        data.rom_data = parseJointTable('#rom-container');
        data.mmt_data = parseJointTable('#mmt-container');
        const examinationInputs = document.querySelectorAll('#section-examination input.input-base');
        data.joint_play = examinationInputs[0]?.value.trim() || '';
        data.accessory_joint_movement = examinationInputs[1]?.value.trim() || '';
        data.additional_exam_notes = document.querySelector('#section-examination textarea')?.value.trim() || '';

        // 7. Diagnosis
        data.special_tests = document.getElementById('textarea-special-tests')?.value.trim() || '';
        data.final_diagnosis = document.getElementById('physio-final-diagnosis')?.value.trim() || '';
        data.differential_diagnosis = document.getElementById('physio-differential-diagnosis')?.value.trim() || '';
        data.investigation_assessment = document.getElementById('physio-investigation-assessment')?.value.trim() || '';

        // 8. Management
        data.patient_education = [];
        document.querySelectorAll('#section-management .checkbox-input').forEach(chk => {
            if (chk.checked) {
                const label = chk.closest('label');
                let text = label ? label.innerText.trim() : '';
                if (text.toLowerCase().includes('others')) {
                    const otherVal = document.querySelector('#section-management input[placeholder*="Specify others"]')?.value.trim();
                    if (otherVal) text = 'Others: ' + otherVal;
                }
                data.patient_education.push(text);
            }
        });
        data.treatment_notes = document.getElementById('textarea-exercises')?.value.trim() || '';
        data.home_advice = document.getElementById('physio-home-advice')?.value.trim() || '';
        data.short_term_goals = document.getElementById('physio-short-term-goals')?.value.trim() || '';
        data.long_term_goals = document.getElementById('physio-long-term-goals')?.value.trim() || '';
        data.treatment_given = document.getElementById('physio-treatment-given')?.value.trim() || '';

        return data;
    }

    function buildPhysioSoapPayload() {
        const jsonField = document.getElementById('physio-report-json-field');
        if (jsonField) jsonField.value = JSON.stringify(collectPhysioDetailedPayload());

        const sSubj = collectSectionText('section-subjective');
        const complaints = [];
        document.querySelectorAll('#chief-complaints-container input[type="text"]').forEach(function (inp) {
            if (inp.value.trim()) complaints.push(inp.value.trim());
        });
        const sPain = collectSectionText('section-pain');
        const sMed = collectSectionText('section-medical');

        // Legacy compatibility: Keep SOAP fields populated for now
        document.getElementById('soap-hidden-subjective').value = [
            complaints.length ? 'Chief complaints: ' + complaints.join('; ') : '',
            sSubj,
            sPain,
            sMed
        ].filter(Boolean).join('\n---\n');

        document.getElementById('soap-hidden-objective').value = [
            collectSectionText('section-observation'),
            collectSectionText('section-palpation'),
            collectSectionText('section-examination')
        ].filter(Boolean).join('\n---\n');

        let assess = collectSectionText('section-diagnosis');
        const otherDetails = document.getElementById('physio-other-details');
        if (otherDetails && String(otherDetails.value || '').trim()) {
            assess = (assess ? assess + '\n' : '') + 'Other assessment details:\n' + String(otherDetails.value).trim();
        }
        document.getElementById('soap-hidden-assessment').value = assess;

        document.getElementById('soap-hidden-plan').value = [
            collectSectionText('section-management')
        ].filter(Boolean).join('\n---\n');
    }

    function syncLibraryTabButtons() {
        var tabs = [
            { id: 'library-tab-joint', key: 'joint' },
            { id: 'library-tab-condition', key: 'condition' },
            { id: 'library-tab-search', key: 'search' }
        ];
        var active = 'px-4 py-3 text-sm font-semibold text-teal-700 border-b-2 border-teal-500 -mb-px bg-white library-st-tab';
        var idle = 'px-4 py-3 text-sm font-semibold text-slate-500 border-b-2 border-transparent hover:text-slate-800 -mb-px library-st-tab';
        tabs.forEach(function (t) {
            var el = document.getElementById(t.id);
            if (!el) return;
            el.className = (libraryActiveTab === t.key ? active : idle);
            el.setAttribute('aria-selected', libraryActiveTab === t.key ? 'true' : 'false');
        });
    }

    function updateLibraryChrome() {
        var strip = document.getElementById('library-search-strip');
        var addBtn = document.getElementById('btn-add-selected-tests');
        var sub = document.getElementById('library-subtitle');
        var isEx = currentLibraryType === 'exercises';
        if (strip) {
            strip.classList.toggle('hidden', libraryActiveTab !== 'search');
        }
        if (addBtn) {
            addBtn.classList.toggle('hidden', libraryActiveTab !== 'joint');
        }
        if (sub) {
            if (libraryActiveTab === 'joint') {
                sub.textContent = isEx
                    ? 'Expand a region, tick exercises, then add to treatment notes.'
                    : 'Expand a joint, tick tests, then add to the report.';
            } else if (libraryActiveTab === 'condition') {
                sub.textContent = isEx
                    ? 'Insert a full exercise bundle or open phased details.'
                    : 'Insert a full protocol or open details for a diagnosis.';
            } else {
                sub.textContent = isEx
                    ? 'Search all exercises and tap to add.'
                    : 'Search across all tests and tap to add.';
            }
        }
    }

    window.openLibrary = function (type) {
        currentLibraryType = type;
        var modal = document.getElementById('library-modal');
        var title = document.getElementById('library-title');
        var search = document.getElementById('library-search');
        var tabsWrap = document.getElementById('library-tabs-wrap');
        if (!modal || !title) return;
        if (search) search.value = '';
        searchIndexCache = null;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (type === 'specialTests') {
            title.textContent = 'Special Tests Library';
            libraryActiveTab = 'joint';
            if (tabsWrap) tabsWrap.classList.remove('hidden');
            syncLibraryTabButtons();
            renderLibraryBody();
        } else {
            title.textContent = 'Exercise Library';
            libraryActiveTab = 'joint';
            if (tabsWrap) tabsWrap.classList.remove('hidden');
            syncLibraryTabButtons();
            renderLibraryBody();
        }
    };

    function renderJointAccordionView(data) {
        var container = document.getElementById('library-content');
        if (!container) return;
        var html = [];
        var firstAccDone = false;
        data.forEach(function (cat, ci) {
            if (!cat.category) return;
            if (String(cat.category).indexOf('MASTER LIBRARY') !== -1) {
                var intro = (cat.items && cat.items[0]) ? cat.items[0] : '';
                html.push('<div class="mb-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600 leading-relaxed">' + escapeHtml(intro) + '</div>');
                return;
            }
            var title = String(cat.category).replace(/^[\d.\s]+/, '').trim();
            var open = !firstAccDone;
            firstAccDone = true;
            var bodyInner = '';
            if (cat.groups && cat.groups.length) {
                cat.groups.forEach(function (g) {
                    if (!g.items || !g.items.length) return;
                    bodyInner += '<div class="mb-4 last:mb-0">';
                    bodyInner += '<p class="text-[11px] font-bold uppercase tracking-wide text-slate-400 mb-2">' + escapeHtml(g.label || '') + '</p>';
                    bodyInner += '<div class="space-y-2">';
                    g.items.forEach(function (item) {
                        bodyInner += '<label class="flex items-start gap-3 cursor-pointer rounded-lg border border-slate-100 bg-slate-50/50 px-3 py-2.5 hover:bg-sky-50/60 transition-colors">' +
                            '<input type="checkbox" class="st-joint-cb mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-sky-600 focus:ring-sky-500">' +
                            '<span class="text-sm text-slate-800 leading-snug">' + escapeHtml(item) + '</span></label>';
                    });
                    bodyInner += '</div></div>';
                });
            } else if (cat.items && cat.items.length) {
                bodyInner += '<div class="space-y-2">';
                cat.items.forEach(function (item) {
                    bodyInner += '<label class="flex items-start gap-3 cursor-pointer rounded-lg border border-slate-100 bg-slate-50/50 px-3 py-2.5 hover:bg-sky-50/60 transition-colors">' +
                        '<input type="checkbox" class="st-joint-cb mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-sky-600 focus:ring-sky-500">' +
                        '<span class="text-sm text-slate-800 leading-snug">' + escapeHtml(item) + '</span></label>';
                });
                bodyInner += '</div>';
            }
            html.push('<div class="st-acc mb-2 rounded-xl border border-slate-200 bg-white overflow-hidden shadow-sm">' +
                '<button type="button" class="st-acc-head w-full flex items-center justify-between gap-2 px-4 py-3.5 text-left bg-slate-50 hover:bg-slate-100/80 transition-colors">' +
                '<span class="font-semibold text-slate-900">' + escapeHtml(title) + '</span>' +
                '<i class="fas fa-chevron-down st-acc-icon text-slate-400 text-sm transition-transform ' + (open ? 'rotate-180' : '') + '"></i></button>' +
                '<div class="st-acc-body border-t border-slate-100 px-4 py-4 ' + (open ? '' : 'hidden') + '">' + bodyInner + '</div></div>');
        });
        container.innerHTML = html.join('');
        container.querySelectorAll('.st-acc-head').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var acc = btn.closest('.st-acc');
                if (!acc) return;
                var body = acc.querySelector('.st-acc-body');
                var icon = acc.querySelector('.st-acc-icon');
                if (!body) return;
                body.classList.toggle('hidden');
                var hidden = body.classList.contains('hidden');
                if (icon) icon.classList.toggle('rotate-180', !hidden);
            });
        });
    }

    function renderConditionCardsView(data, libType) {
        libType = libType || 'special';
        var container = document.getElementById('library-content');
        if (!container) return;
        var parts = [];
        var insertLabel = libType === 'exercise' ? 'Insert bundle' : 'Insert protocol';
        data.forEach(function (cat, idx) {
            if (cat.is_intro) {
                parts.push('<div class="mb-4 rounded-lg bg-teal-50 border border-teal-100 px-3 py-2.5 text-xs text-teal-900 leading-relaxed">' +
                    escapeHtml((cat.items && cat.items[0]) ? cat.items[0] : '') + '</div>');
                return;
            }
            var summary = getConditionCardSummary(cat, libType);
            var preview = getCardPreviewLine(cat, libType);
            var previewHtml = preview
                ? '<p class="text-xs text-slate-600 mt-2"><span class="font-semibold text-slate-700">' + escapeHtml(preview.label) + ':</span> ' + escapeHtml(preview.text) + '</p>'
                : '';
            var red = libType === 'special' && (cat.red_flag === true || String(cat.category).indexOf('RED FLAG') !== -1);
            var redBanner = red
                ? '<div class="flex items-center gap-2 text-red-600 text-xs font-bold mt-2"><i class="fas fa-exclamation-triangle"></i> RED FLAG — Immediate referral</div>'
                : '';
            var detailHtml = '';
            if (cat.groups) {
                cat.groups.forEach(function (g) {
                    if (!g.items || !g.items.length) return;
                    detailHtml += '<div class="mb-3"><p class="text-[11px] font-bold uppercase text-slate-400 mb-1">' + escapeHtml(g.label || '') + '</p><ul class="list-disc list-inside text-sm text-slate-700 space-y-0.5">';
                    g.items.forEach(function (it) { detailHtml += '<li>' + escapeHtml(it) + '</li>'; });
                    detailHtml += '</ul></div>';
                });
            }
            parts.push('<div class="st-cond-card relative rounded-xl border border-slate-200 bg-white p-4 shadow-sm mb-4">' +
                '<div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">' +
                '<div class="min-w-0 flex-1 order-2 sm:order-1">' +
                '<h3 class="font-bold text-slate-900 text-base leading-tight">' + escapeHtml(cat.category) + '</h3>' +
                '<p class="text-sm text-slate-600 mt-1.5 leading-relaxed">' + escapeHtml(summary) + '</p>' +
                redBanner +
                previewHtml +
                '<div class="mt-3"><button type="button" class="st-view-details text-sm font-semibold text-sky-600 hover:text-sky-700 hover:underline">View details</button></div>' +
                '</div>' +
                '<button type="button" class="st-insert-protocol order-1 sm:order-2 shrink-0 self-start rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold px-3 py-2 shadow-sm transition-colors" data-cidx="' + idx + '" data-lib-type="' + escapeAttr(libType) + '">' + escapeHtml(insertLabel) + '</button>' +
                '</div>' +
                '<div class="st-details hidden mt-4 pt-4 border-t border-slate-100">' + detailHtml + '</div>' +
                '</div>');
        });
        container.innerHTML = parts.join('');
    }

    function renderSearchTabView() {
        var container = document.getElementById('library-content');
        if (!container) return;
        buildSearchIndex();
        container.innerHTML = '<p class="text-xs text-slate-500 mb-3">Results update as you type in the search bar above.</p><div id="library-search-results" class="space-y-2"></div>';
        filterSearchTab();
    }

    function filterSearchTab() {
        var input = document.getElementById('library-search');
        var wrap = document.getElementById('library-search-results');
        if (!input || !wrap) return;
        var term = (input.value || '').toLowerCase().trim();
        buildSearchIndex();
        var rows = searchIndexCache.filter(function (row) {
            return !term || (row.text + ' ' + row.ctx + ' ' + row.sub).toLowerCase().indexOf(term) !== -1;
        });
        if (!rows.length) {
            wrap.innerHTML = '<p class="text-sm text-slate-500 py-6 text-center">No results. Try another term.</p>';
            return;
        }
        wrap.innerHTML = rows.slice(0, 400).map(function (row) {
            return '<button type="button" class="library-search-hit w-full text-left rounded-lg border border-slate-200 bg-white px-3 py-2.5 hover:bg-sky-50 transition-colors" data-item="' + escapeAttr(row.text) + '">' +
                '<span class="text-sm font-medium text-slate-800">' + escapeHtml(row.text) + '</span>' +
                '<span class="block text-[10px] text-slate-400 mt-0.5">' + escapeHtml(row.kind === 'joint' ? 'Joint — ' : 'Condition — ') + escapeHtml(row.ctx) +
                (row.sub ? ' · ' + escapeHtml(row.sub) : '') + '</span></button>';
        }).join('');
        wrap.querySelectorAll('.library-search-hit').forEach(function (btn) {
            btn.addEventListener('click', function () {
                appendToActiveLibrary('• ' + (btn.getAttribute('data-item') || ''));
            });
        });
    }

    function renderLibraryBody() {
        if (currentLibraryType === 'specialTests') {
            if (libraryActiveTab === 'joint') {
                renderJointAccordionView(SPECIAL_TESTS_BY_JOINT);
            } else if (libraryActiveTab === 'condition') {
                renderConditionCardsView(SPECIAL_TESTS_BY_CONDITION, 'special');
            } else {
                renderSearchTabView();
            }
        } else if (currentLibraryType === 'exercises') {
            if (libraryActiveTab === 'joint') {
                renderJointAccordionView(EXERCISES_BY_JOINT);
            } else if (libraryActiveTab === 'condition') {
                renderConditionCardsView(EXERCISES_BY_CONDITION, 'exercise');
            } else {
                renderSearchTabView();
            }
        }
        updateLibraryChrome();
    }

    function escapeHtml(s) {
        const d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }
    function escapeAttr(s) {
        return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    }

    window.filterLibrary = function () {
        if ((currentLibraryType === 'specialTests' || currentLibraryType === 'exercises') && libraryActiveTab === 'search') {
            filterSearchTab();
        }
    };

    window.closeLibrary = function () {
        const modal = document.getElementById('library-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    function buildJointTable(joint, type) {
        const motions = JOINT_DATA[joint] || ['Movement'];
        const hasSide = JOINT_HAS_SIDE[joint];
        const valueLabel = type === 'rom' ? 'Val' : 'Grade';
        let html = '<div class="relative rounded-lg border border-slate-200 bg-white p-4 shadow-sm animate-fade-in" data-joint="' + escapeAttr(joint) + '">' +
            '<button type="button" class="absolute right-3 top-3 text-red-500 text-xs font-bold remove-rom-mmt">Remove</button>' +
            '<h6 class="mb-3 text-sm font-bold ' + (type === 'rom' ? 'text-sky-700' : 'text-indigo-700') + '">' + escapeHtml(joint) + '</h6>' +
            '<table class="min-w-full divide-y divide-slate-200 border border-slate-300 text-xs">';
        if (hasSide) {
            html += '<thead class="bg-slate-100"><tr><th colspan="2" class="px-2 py-1 text-center border-r">Left</th><th colspan="2" class="px-2 py-1 text-center">Right</th></tr></thead><tbody>';
            motions.forEach(function (m) {
                html += '<tr><td class="px-2 py-1.5 border-r border-b">' + escapeHtml(m) + '</td><td class="px-2 py-1.5 border-r border-b w-16"><input type="text" class="w-full border-none p-0 text-center"></td>' +
                    '<td class="px-2 py-1.5 border-r border-b">' + escapeHtml(m) + '</td><td class="px-2 py-1.5 border-b w-16"><input type="text" class="w-full border-none p-0 text-center"></td></tr>';
            });
        } else {
            html += '<tbody>' + motions.map(function (m) {
                return '<tr><td class="px-2 py-1.5 border-r border-b w-1/2">' + escapeHtml(m) + '</td><td class="px-2 py-1.5 border-b"><input type="text" class="w-full border-none p-0 text-center"></td></tr>';
            }).join('') + '</tbody>';
        }
        html += '</table></div>';
        return html;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const cd = document.getElementById('current-date');
        if (cd) cd.textContent = new Date().toLocaleDateString();
        const reportDateInput = document.getElementById('report-date-input');
        if (reportDateInput && !reportDateInput.value) reportDateInput.value = new Date().toISOString().split('T')[0];

        const hasInitialPayload = (function () {
            const jsonField = document.getElementById('physio-report-json-field');
            return !!(jsonField && String(jsonField.value || '').trim());
        })();
        function syncPhysioSectionToggles() {
            document.querySelectorAll('.physio-section-toggle').forEach(function (cb) {
                const targetId = cb.getAttribute('data-target');
                const section = targetId ? document.getElementById(targetId) : null;
                if (!section) return;
                cb.checked = !section.classList.contains('hidden');
            });
        }
        function applyDefaultPhysioVisibility() {
            if (hasInitialPayload) return;
            document.querySelectorAll('.physio-section-toggle').forEach(function (cb) {
                const targetId = cb.getAttribute('data-target');
                const section = targetId ? document.getElementById(targetId) : null;
                if (!section) return;
                cb.checked = false;
                section.classList.add('hidden');
            });
        }
        document.querySelectorAll('.physio-section-toggle').forEach(function (cb) {
            cb.addEventListener('change', function () {
                const targetId = cb.getAttribute('data-target');
                const section = targetId ? document.getElementById(targetId) : null;
                if (!section) return;
                section.classList.toggle('hidden', !cb.checked);
                if (cb.checked) section.classList.add('animate-fade-in');
            });
        });
        const physioOtherToggle = document.getElementById('physio-other-toggle');
        const physioOtherWrap = document.getElementById('physio-other-wrap');
        function syncPhysioOther() {
            if (!physioOtherWrap || !physioOtherToggle) return;
            physioOtherWrap.classList.toggle('hidden', !physioOtherToggle.checked);
        }
        if (physioOtherToggle) physioOtherToggle.addEventListener('change', syncPhysioOther);
        document.querySelectorAll('.remove-section').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetId = btn.getAttribute('data-target');
                if (targetId) {
                    const t = document.getElementById(targetId);
                    if (t) t.classList.add('hidden');
                }
                syncPhysioSectionToggles();
            });
        });
        applyDefaultPhysioVisibility();
        syncPhysioSectionToggles();
        syncPhysioOther();

        function switchLibraryTab(tab) {
            if (currentLibraryType !== 'specialTests' && currentLibraryType !== 'exercises') return;
            libraryActiveTab = tab;
            var s = document.getElementById('library-search');
            if (s) s.value = '';
            searchIndexCache = null;
            searchIndexForType = '';
            syncLibraryTabButtons();
            renderLibraryBody();
            if (tab === 'search' && s) {
                setTimeout(function () { s.focus(); }, 50);
            }
        }
        var tabJoint = document.getElementById('library-tab-joint');
        var tabCondition = document.getElementById('library-tab-condition');
        var tabSearch = document.getElementById('library-tab-search');
        if (tabJoint) tabJoint.addEventListener('click', function () { switchLibraryTab('joint'); });
        if (tabCondition) tabCondition.addEventListener('click', function () { switchLibraryTab('condition'); });
        if (tabSearch) tabSearch.addEventListener('click', function () { switchLibraryTab('search'); });

        var libSearch = document.getElementById('library-search');
        if (libSearch) {
            libSearch.addEventListener('input', function () { filterLibrary(); });
            libSearch.addEventListener('keyup', function () { filterLibrary(); });
        }

        var btnAddSel = document.getElementById('btn-add-selected-tests');
        if (btnAddSel) {
            btnAddSel.addEventListener('click', function () {
                var labels = [];
                document.querySelectorAll('#library-content .st-joint-cb:checked').forEach(function (cb) {
                    var lbl = cb.closest('label');
                    if (lbl) {
                        var span = lbl.querySelector('span');
                        if (span) labels.push(span.textContent.trim());
                    }
                });
                if (!labels.length) return;
                var block = labels.map(function (t) { return '• ' + t; }).join('\n');
                appendToActiveLibrary(block);
            });
        }

        document.body.addEventListener('click', function (e) {
            if (!e.target.closest('#library-modal')) return;
            var vd = e.target.closest('.st-view-details');
            if (vd) {
                var card = vd.closest('.st-cond-card');
                var det = card && card.querySelector('.st-details');
                if (det) det.classList.toggle('hidden');
                return;
            }
            var ins = e.target.closest('.st-insert-protocol');
            if (ins) {
                var idx = parseInt(ins.getAttribute('data-cidx'), 10);
                if (isNaN(idx)) return;
                var lt = ins.getAttribute('data-lib-type') || 'special';
                var cat = lt === 'exercise' ? EXERCISES_BY_CONDITION[idx] : SPECIAL_TESTS_BY_CONDITION[idx];
                if (cat && !cat.is_intro) {
                    appendToActiveLibrary(formatConditionProtocol(cat));
                }
            }
        });

        const vasSlider = document.getElementById('vas-slider');
        const vasDisplay = document.getElementById('vas-display');
        if (vasSlider && vasDisplay) {
            vasSlider.addEventListener('input', function (e) {
                const val = parseInt(e.target.value, 10);
                vasDisplay.textContent = val + '/10';
            });
            vasSlider.dispatchEvent(new Event('input'));
        }

        const addRomBtn = document.getElementById('add-rom-btn');
        if (addRomBtn) {
            addRomBtn.addEventListener('click', function () {
                const joint = document.getElementById('rom-select').value;
                if (!joint) return;
                const empty = document.getElementById('rom-empty');
                if (empty) empty.style.display = 'none';
                const cont = document.getElementById('rom-container');
                if (cont) cont.insertAdjacentHTML('beforeend', buildJointTable(joint, 'rom'));
            });
        }
        const addMmtBtn = document.getElementById('add-mmt-btn');
        if (addMmtBtn) {
            addMmtBtn.addEventListener('click', function () {
                const joint = document.getElementById('mmt-select').value;
                if (!joint) return;
                const empty = document.getElementById('mmt-empty');
                if (empty) empty.style.display = 'none';
                const cont = document.getElementById('mmt-container');
                if (cont) cont.insertAdjacentHTML('beforeend', buildJointTable(joint, 'mmt'));
            });
        }

        document.body.addEventListener('click', function (e) {
            const rm = e.target.closest('.remove-rom-mmt');
            if (rm && rm.parentElement) rm.parentElement.remove();
        });

        function addDynamicRow(btnId, containerId, placeholder) {
            const btn = document.getElementById(btnId);
            if (!btn) return;
            btn.addEventListener('click', function () {
                const row = document.createElement('div');
                row.className = 'flex items-start gap-2';
                row.innerHTML = '<input type="text" class="input-base mt-0 flex-1" placeholder="' + escapeAttr(placeholder) + '">' +
                    '<button type="button" class="btn-secondary px-3 py-2 text-red-500" aria-label="Remove row"><i class="fas fa-trash"></i></button>';
                const cont = document.getElementById(containerId);
                if (cont) {
                    cont.appendChild(row);
                    row.querySelector('button').addEventListener('click', function () { row.remove(); });
                }
            });
        }
        addDynamicRow('btn-add-complaint', 'chief-complaints-container', 'Enter complaint');
        addDynamicRow('btn-add-observation', 'local-observations-container', 'Describe observation');
        addDynamicRow('btn-add-tenderness', 'tenderness-container', 'Grade/Description');

        function submitPhysioReport(e) {
            e.preventDefault();
            const form = e.target;
            const btn = e.submitter;
            if (!btn) return;

            const workflow = btn.value || 'draft';
            const payload = collectPhysioDetailedPayload();
            
            // Add metadata
            payload.workflow_action = workflow;
            payload.case_id = document.querySelector('input[name="case_id"]')?.value || <?php echo (int)($case['id'] ?? 0); ?>;
            payload.athlete_id = <?php echo (int)($registration_id); ?>;
            payload.appointment_id = <?php echo (int)($appointment_id); ?>;
            payload.department_id = <?php echo (int)($session_department_id ?? 0); ?>;
            payload.report_date = document.getElementById('report-date-input')?.value || new Date().toISOString().split('T')[0];

            const btns = form.querySelectorAll('button');
            btns.forEach(b => b.disabled = true);

            fetch('ajax_save_physio_report.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Error: ' + data.message);
                    btns.forEach(b => b.disabled = false);
                }
            })
            .catch(err => {
                console.error('Save failed:', err);
                alert('Save failed: ' + err.message);
                btns.forEach(b => b.disabled = false);
            });
        }

         const clinicalForm = document.getElementById('physio-clinical-form');
         if (clinicalForm && clinicalForm.getAttribute('data-edit-report') === '1') {
             clinicalForm.addEventListener('submit', function () {
                 buildPhysioSoapPayload();
             });
         } else if (clinicalForm) {
             clinicalForm.addEventListener('submit', submitPhysioReport);
         }
         
         const phase4Form = document.getElementById('physio-phase-4-form');
         if (phase4Form) phase4Form.addEventListener('submit', submitPhysioReport);

         const previewBtn = document.getElementById('btn-physio-preview-current');
         if (previewBtn) {
             previewBtn.addEventListener('click', function() {
                 const payload = collectPhysioDetailedPayload();
                 payload.registration_id = <?php echo (int)($registration_id); ?>;
                 payload.report_date = document.getElementById('report-date-input')?.value || new Date().toISOString().split('T')[0];
                 
                 previewBtn.disabled = true;
                 const originalText = previewBtn.textContent;
                 previewBtn.textContent = 'Generating...';

                 fetch('ajax_preview_physio_report.php', {
                     method: 'POST',
                     headers: { 'Content-Type': 'application/json' },
                     body: JSON.stringify(payload)
                 })
                 .then(res => res.json())
                 .then(data => {
                     previewBtn.disabled = false;
                     previewBtn.textContent = originalText;
                     
                     if (data.success) {
                         const flow = document.getElementById('physio-report-flow-source');
                         const modal = document.getElementById('physio-report-modal');
                         const openBtn = document.getElementById('physio-open-report-modal');
                         
                         if (!flow || !modal) {
                             alert('Report modal components not found.');
                             return;
                         }
                         
                         const tempBlock = document.createElement('div');
                         tempBlock.className = 'physio-flow-block current-preview-block';
                         tempBlock.style.marginTop = '20px';
                         tempBlock.innerHTML = `
                             <div style="background: #f1f5f9; padding: 12px; border-radius: 8px; margin-bottom: 20px; border: 2px solid #3b82f6;">
                                 <h3 style="margin: 0; color: #1e40af; font-size: 1rem; font-weight: 800;">CURRENT SESSION PREVIEW</h3>
                                 <p style="margin: 4px 0 0; font-size: 0.75rem; color: #64748b;">This is a preview of your unsaved data in the clinical layout format.</p>
                             </div>
                             ${data.html}
                         `;
                         
                         const existing = flow.querySelector('.current-preview-block');
                         if (existing) existing.remove();
                         
                         const finalizedStart = flow.querySelector('.session-block');
                         if (finalizedStart) {
                             flow.insertBefore(tempBlock, finalizedStart);
                         } else {
                             // Find the first block that isn't the main athlete header
                             const blocks = flow.querySelectorAll('.physio-flow-block');
                             if (blocks.length > 1) {
                                 flow.insertBefore(tempBlock, blocks[1]);
                             } else {
                                 flow.appendChild(tempBlock);
                             }
                         }
                         
                         if (openBtn) {
                             openBtn.click();
                         } else {
                             modal.classList.remove('hidden');
                             // If the global pagination function is exposed
                             if (window.physioBuildPaginatedPreview) window.physioBuildPaginatedPreview();
                         }
                     } else {
                         alert('Preview failed: ' + data.message);
                     }
                 })
                 .catch(err => {
                     previewBtn.disabled = false;
                     previewBtn.textContent = originalText;
                     console.error('Preview failed:', err);
                     alert('Preview failed: ' + err.message);
                 });
             });
         }

        // Expose helpers for view mode (physio_report_view.php)
        window.buildJointTable = buildJointTable;
        window.escapeHtml = escapeHtml;
        window.escapeAttr = escapeAttr;
    });
})();
</script>
