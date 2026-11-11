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
        'Tarsal': ['Inversion', 'Eversion'],
        'Foot': ['Flexors', 'Extensors'],
        'Trunk': ['Flexors', 'Extensor', 'R. Bending', 'L. Bending', 'R. Rotation', 'L. Rotation']
    };
    const JOINT_HAS_SIDE = {
        'Shoulder': true, 'Elbow': true, 'Forearm': true, 'Wrist': true,
        'Hand and thumb': true, 'Fingers': true, 'Hip': true, 'Knee': true,
        'Ankle': true, 'Tarsal': true, 'Foot': true, 'Trunk': true, 'Trunk and thoracic': true
    };

    const MMT_SCALE_FULL = {
        '0': 'No contraction present',
        '1': 'Contraction visible without movement',
        '2': 'Movement possible without gravity or incomplete against gravity',
        '3': 'Movement possible against gravity into the fullest available range',
        '4': 'Movement possible against gravity and an added moderate resistance',
        '5': 'Muscle functions normally'
    };

    window.updateMMTDesc = function (select) {
        const val = String(select.value || '').trim();
        const descDiv = select.parentElement ? select.parentElement.querySelector('.mmt-desc') : null;
        if (!descDiv) return;
        if (MMT_SCALE_FULL[val]) {
            descDiv.textContent = MMT_SCALE_FULL[val];
            descDiv.classList.remove('hidden');
        } else {
            descDiv.textContent = '';
            descDiv.classList.add('hidden');
        }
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

        /** ROM uses text inputs; MMT uses <select> grades — read either. */
        function readJointCellValue(cell) {
            if (!cell) return '';
            const sel = cell.querySelector('select');
            if (sel) return String(sel.value || '').trim();
            const inp = cell.querySelector('input');
            return inp ? String(inp.value || '').trim() : '';
        }

        container.querySelectorAll('div[data-joint]').forEach(jointDiv => {
            const jointName = jointDiv.getAttribute('data-joint');
            const rows = [];
            jointDiv.querySelectorAll('tbody tr').forEach(tr => {
                const cells = tr.querySelectorAll('td');
                if (cells.length >= 4) {
                    const movement = cells[0].innerText.trim();
                    const left = readJointCellValue(cells[1]);
                    const right = readJointCellValue(cells[3]);
                    if (left || right) {
                        rows.push({ movement, left, right });
                    }
                } else if (cells.length >= 2) {
                    const movement = cells[0].innerText.trim();
                    const value = readJointCellValue(cells[1]);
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
        
        // 1. History
        data.chief_complaints = [];
        document.querySelectorAll('#chief-complaints-container input').forEach(inp => {
            if (inp.value.trim()) data.chief_complaints.push(inp.value.trim());
        });
        data.hopi = document.getElementById('physio-hopi')?.value.trim() || '';
        data.past_medical_history = document.getElementById('physio-past-medical-history')?.value.trim() || '';
        data.past_surgical_history = document.getElementById('physio-past-surgical-history')?.value.trim() || '';
        data.relevant_history = document.getElementById('physio-relevant-history')?.value.trim() || '';
        data.ongoing_medications = document.getElementById('physio-ongoing-medications')?.value.trim() || '';
        data.history_document_path = document.getElementById('physio-history-document-path')?.value.trim() || '';
        data.referred_by = document.getElementById('physio-referred-by')?.value.trim() || '';

        // 2. Pain
        // pain_location kept for backward compatibility: computed from pain map selections.
        data.pain_location = document.getElementById('physio-pain-location')?.value.trim() || '';
        data.vas_score = parseInt(document.getElementById('vas-slider')?.value || '0');
        data.pain_type = document.getElementById('physio-pain-type')?.value || '';
        data.aggravating_factors = document.getElementById('physio-aggravating-factors')?.value.trim() || '';
        data.relieving_factors = document.getElementById('physio-relieving-factors')?.value.trim() || '';
        data.interactive_pain_map_data = (typeof window.__physioGetPainMapData === 'function') ? window.__physioGetPainMapData() : {};

        // 4. Observation
        data.local_observation = [];
        document.querySelectorAll('#local-observations-container input').forEach(inp => {
            if (inp.value.trim()) data.local_observation.push(inp.value.trim());
        });
        data.posture = document.getElementById('physio-posture')?.value.trim() || '';
        data.gait = (function () {
            const raw = document.getElementById('physio-gait')?.value || '';
            // Normalize legacy values like "Antalgic (short stance...)" -> "Antalgic"
            return String(raw).replace(/\s*\(.*?\)\s*/g, '').trim();
        })();

        // 5. Palpation
        data.tenderness = [];
        document.querySelectorAll('#tenderness-container input').forEach(inp => {
            if (inp.value.trim()) data.tenderness.push(inp.value.trim());
        });
        const palpationInputs = document.querySelectorAll('#section-palpation input.input-base');
        data.temperature = palpationInputs[palpationInputs.length - 2]?.value.trim() || '';
        data.edema = palpationInputs[palpationInputs.length - 1]?.value.trim() || '';

        // 6. Neuro Assessment
        data.neuro_reflexes = (function () {
            function pickRadio(name) {
                const el = document.querySelector('input[name="' + name + '"]:checked');
                return el ? el.value : '';
            }
            return {
                BTR: { R: pickRadio('neuro_btr_r'), L: pickRadio('neuro_btr_l'), comments: document.getElementById('neuro_btr_c')?.value.trim() || '' },
                TTR: { R: pickRadio('neuro_ttr_r'), L: pickRadio('neuro_ttr_l'), comments: document.getElementById('neuro_ttr_c')?.value.trim() || '' },
                KTR: { R: pickRadio('neuro_ktr_r'), L: pickRadio('neuro_ktr_l'), comments: document.getElementById('neuro_ktr_c')?.value.trim() || '' },
                ATR: { R: pickRadio('neuro_atr_r'), L: pickRadio('neuro_atr_l'), comments: document.getElementById('neuro_atr_c')?.value.trim() || '' },
                Babinsky: {
                    R: document.getElementById('neuro_babinsky_r')?.value.trim() || '',
                    L: document.getElementById('neuro_babinsky_l')?.value.trim() || '',
                    comments: document.getElementById('neuro_babinsky_c')?.value.trim() || ''
                }
            };
        })();

        data.neuro_dynamics = (function () {
            const tests = ['slr', 'slump', 'pkb', 'ulnt1', 'ulnt2', 'ulnt3'];
            const out = {};
            tests.forEach(t => {
                out[t.toUpperCase()] = {
                    R: document.getElementById('neurodyn_' + t + '_r')?.value.trim() || '',
                    L: document.getElementById('neurodyn_' + t + '_l')?.value.trim() || '',
                    sensitive_component: document.getElementById('neurodyn_' + t + '_c')?.value.trim() || ''
                };
            });
            return out;
        })();

        data.muscle_tone_data = (function () {
            const cont = document.getElementById('muscle-tone-container');
            if (!cont) return [];
            const out = [];
            cont.querySelectorAll('[data-muscle-tone-joint]').forEach(card => {
                const jointName = card.getAttribute('data-muscle-tone-joint') || '';
                const rows = [];
                card.querySelectorAll('tbody tr').forEach(tr => {
                    const tds = tr.querySelectorAll('td');
                    if (tds.length < 3) return;
                    const movement = (tds[0]?.innerText || '').trim();
                    const lSel = tds[1]?.querySelector('select');
                    const rSel = tds[2]?.querySelector('select');
                    const left = lSel ? String(lSel.value || '').trim() : '';
                    const right = rSel ? String(rSel.value || '').trim() : '';
                    if (!movement || (!left && !right)) return;
                    rows.push({ movement, left, right });
                });
                if (jointName && rows.length) out.push({ jointName, rows });
            });
            return out;
        })();

        data.balance_data = {
            sitting: document.querySelector('input[name="bal_sit"]:checked')?.value || '',
            standing: document.querySelector('input[name="bal_stand"]:checked')?.value || ''
        };

        data.coordination_data = (function () {
            function pick(name) {
                return document.querySelector('input[name="' + name + '"]:checked')?.value || '';
            }
            return {
                upper_limbs: { L: pick('coord_ul_l'), R: pick('coord_ul_r') },
                lower_limbs: { L: pick('coord_ll_l'), R: pick('coord_ll_r') },
                comments: document.getElementById('coordination_comments')?.value.trim() || ''
            };
        })();

        // 7. On Examination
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
        const sr = parseInt(document.getElementById('physio-sessions-required')?.value || '', 10);
        data.sessions_required = Number.isFinite(sr) ? sr : null;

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
        const sMed = '';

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
        const isMMT = type === 'mmt';
        const valueLabel = type === 'rom' ? 'Val' : 'Grade';

        function getInputHtml() {
            if (!isMMT) return '<input type="text" class="w-full border-none p-0 text-center">';
            return (
                '<div class="flex flex-col items-center justify-center w-full h-full p-1 bg-white">' +
                '<select class="w-full border-b border-transparent hover:border-slate-300 focus:border-sky-500 p-0.5 text-center font-bold text-sky-700 outline-none transition-colors cursor-pointer bg-transparent" onchange="updateMMTDesc(this)">' +
                '<option value="">-</option>' +
                '<option value="0">0</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option>' +
                '</select>' +
                '<div class="mmt-desc text-[9px] text-slate-500 leading-tight text-center mt-1 hidden w-full break-words"></div>' +
                '</div>'
            );
        }

        let html = '<div class="relative rounded-lg border border-slate-200 bg-white p-4 shadow-sm animate-fade-in" data-joint="' + escapeAttr(joint) + '">' +
            '<button type="button" class="absolute right-3 top-3 text-red-500 text-xs font-bold remove-rom-mmt">Remove</button>' +
            '<h6 class="mb-3 text-sm font-bold ' + (type === 'rom' ? 'text-sky-700' : 'text-indigo-700') + '">' + escapeHtml(joint) + '</h6>' +
            '<table class="min-w-full divide-y divide-slate-200 border border-slate-300 text-xs">';
        if (hasSide) {
            html += '<thead class="bg-slate-100"><tr><th colspan="2" class="px-2 py-1 text-center border-r">Left</th><th colspan="2" class="px-2 py-1 text-center">Right</th></tr></thead><tbody>';
            motions.forEach(function (m) {
                html += '<tr><td class="px-2 py-1.5 border-r border-b">' + escapeHtml(m) + '</td><td class="px-2 py-1.5 border-r border-b w-40 align-top">' + getInputHtml() + '</td>' +
                    '<td class="px-2 py-1.5 border-r border-b">' + escapeHtml(m) + '</td><td class="px-2 py-1.5 border-b w-40 align-top">' + getInputHtml() + '</td></tr>';
            });
        } else {
            html += '<tbody>' + motions.map(function (m) {
                return '<tr><td class="px-2 py-1.5 border-r border-b w-1/2">' + escapeHtml(m) + '</td><td class="px-2 py-1.5 border-b align-top">' + getInputHtml() + '</td></tr>';
            }).join('') + '</tbody>';
        }
        html += '</table></div>';
        return html;
    }

    window.__physioHistoryBlobUrl = window.__physioHistoryBlobUrl || null;
    window.__physioRevokeHistoryBlob = function () {
        if (window.__physioHistoryBlobUrl) {
            try { URL.revokeObjectURL(window.__physioHistoryBlobUrl); } catch (e) {}
            window.__physioHistoryBlobUrl = null;
        }
    };
    window.__physioRenderHistoryAttachmentPreview = function (openUrl, filename, blobUrl) {
        window.__physioRevokeHistoryBlob();
        var wrap = document.getElementById('physio-history-attachment-preview');
        var body = document.getElementById('physio-history-attachment-preview-body');
        var link = document.getElementById('physio-history-attachment-openlink');
        if (!wrap || !body) return;
        var src = blobUrl || openUrl || '';
        var ext = (filename || '').split('.').pop().toLowerCase();
        if (link) {
            if (openUrl) {
                link.href = openUrl;
                link.classList.remove('hidden');
            } else if (blobUrl) {
                link.href = blobUrl;
                link.classList.remove('hidden');
            } else {
                link.href = '#';
                link.classList.add('hidden');
            }
        }
        body.textContent = '';
        if (!src) {
            wrap.classList.add('hidden');
            return;
        }
        wrap.classList.remove('hidden');
        if (ext === 'pdf' || ext === 'txt') {
            var ifr = document.createElement('iframe');
            ifr.className = 'w-full min-h-[28rem] rounded border border-slate-200 bg-white';
            ifr.title = 'Uploaded attachment';
            ifr.setAttribute('src', src);
            body.appendChild(ifr);
        } else if (['png', 'jpg', 'jpeg', 'gif', 'webp'].indexOf(ext) !== -1) {
            var im = document.createElement('img');
            im.alt = 'Uploaded attachment';
            im.className = 'max-w-full max-h-[32rem] object-contain rounded border border-slate-200 bg-white mx-auto block';
            im.setAttribute('src', src);
            body.appendChild(im);
        } else {
            var p = document.createElement('p');
            p.className = 'text-xs text-slate-600';
            p.textContent = 'Use Open in new tab to view or download this file.';
            body.appendChild(p);
        }
        if (blobUrl) window.__physioHistoryBlobUrl = blobUrl;
    };

    document.addEventListener('DOMContentLoaded', function () {
        const cd = document.getElementById('current-date');
        if (cd) cd.textContent = new Date().toLocaleDateString();
        const reportDateInput = document.getElementById('report-date-input');
        if (reportDateInput && !reportDateInput.value) reportDateInput.value = new Date().toISOString().split('T')[0];

        // Gait select: keep full descriptions in the dropdown list, but collapse the
        // selected display text (native <select>) to just the main label.
        (function initGaitSelectDisplay() {
            const sel = document.getElementById('physio-gait');
            if (!sel) return;

            function collapseText(s) {
                return String(s || '').replace(/\s*\(.*?\)\s*/g, '').trim();
            }

            function ensureFullOptionText() {
                Array.prototype.forEach.call(sel.options, function (opt) {
                    if (!opt) return;
                    const full = opt.getAttribute('data-full-text');
                    if (full) opt.textContent = full;
                });
            }

            function stashFullOptionText() {
                Array.prototype.forEach.call(sel.options, function (opt) {
                    if (!opt) return;
                    if (!opt.getAttribute('data-full-text')) {
                        opt.setAttribute('data-full-text', opt.textContent || '');
                    }
                });
            }

            function applyCollapsedSelectedText() {
                const idx = sel.selectedIndex;
                if (idx < 0) return;
                const opt = sel.options[idx];
                if (!opt) return;
                const full = opt.getAttribute('data-full-text') || opt.textContent || '';
                const collapsed = collapseText(full);
                if (collapsed && collapsed !== full) opt.textContent = collapsed;
            }

            stashFullOptionText();
            // Initial state (e.g. when editing a saved report)
            applyCollapsedSelectedText();

            // When user opens the dropdown, show full labels.
            sel.addEventListener('focus', ensureFullOptionText);
            sel.addEventListener('mousedown', ensureFullOptionText);

            // After selection/closing, collapse selected label.
            sel.addEventListener('change', function () {
                ensureFullOptionText();
                applyCollapsedSelectedText();
            });
            sel.addEventListener('blur', function () {
                applyCollapsedSelectedText();
            });
        })();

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

        // File upload: multipart to server, path stored in hidden field on save
        const fileUpload = document.getElementById('history-file-upload');
        const fileMsg = document.getElementById('file-upload-msg');
        if (fileUpload) {
            fileUpload.addEventListener('change', function () {
                const file = this.files && this.files[0] ? this.files[0] : null;
                if (!file) {
                    if (fileMsg) fileMsg.classList.add('hidden');
                    return;
                }
                const maxSizeInBytes = 1 * 1024 * 1024;
                if (file.size > maxSizeInBytes) {
                    if (fileMsg) {
                        fileMsg.textContent = 'Error: File size exceeds the 1 MB limit. Please upload a smaller file.';
                        fileMsg.className = 'text-xs mt-1 text-rose-500 font-medium';
                        fileMsg.classList.remove('hidden');
                    }
                    this.value = '';
                    return;
                }
                const pathField = document.getElementById('physio-history-document-path');
                const fd = new FormData();
                fd.append('file', file, file.name);
                if (fileMsg) {
                    fileMsg.textContent = 'Uploading…';
                    fileMsg.className = 'text-xs mt-1 text-slate-600 font-medium';
                    fileMsg.classList.remove('hidden');
                }
                fetch('ajax_upload_physio_history_doc.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (!data || !data.success || !data.path) {
                            if (fileMsg) {
                                fileMsg.textContent = (data && data.message) ? data.message : 'Upload failed.';
                                fileMsg.className = 'text-xs mt-1 text-rose-500 font-medium';
                            }
                            fileUpload.value = '';
                            return;
                        }
                        if (pathField) pathField.value = data.path;
                        if (fileMsg) {
                            fileMsg.textContent = 'Attached: ' + (data.filename_display || file.name) + ' — save the report to keep it.';
                            fileMsg.className = 'text-xs mt-1 text-emerald-600 font-medium';
                        }
                        var blobUrl = URL.createObjectURL(file);
                        window.__physioRenderHistoryAttachmentPreview('', file.name, blobUrl);
                    })
                    .catch(function () {
                        if (fileMsg) {
                            fileMsg.textContent = 'Upload failed (network error).';
                            fileMsg.className = 'text-xs mt-1 text-rose-500 font-medium';
                        }
                        fileUpload.value = '';
                    });
            });
        }

        // --- Interactive Pain Mapping Logic (full body map as provided) ---
        (function initPainMap() {
            let selectedRegionId = null;
            const painData = {};

            // Expose for save payload
            window.__physioGetPainMapData = function () { return painData; };

            const viewBox = "0 0 300 650";

            const anteriorRegions = [
                { id: "ant-forehead", name: "Forehead", d: "M 126,45 C 126,10 174,10 174,45 Q 150,50 126,45 Z" },
                { id: "ant-face-left", name: "Left Face", d: "M 150,46.5 L 126,45 Q 124,65 132,72 L 150,72 Z" },
                { id: "ant-face-right", name: "Right Face", d: "M 150,46.5 L 174,45 Q 176,65 168,72 L 150,72 Z" },
                { id: "ant-jaw", name: "Jaw / Chin", d: "M 132,72 L 168,72 Q 160,88 150,90 Q 140,88 132,72 Z" },
                { id: "ant-neck", name: "Neck (Front)", d: "M 136,83 Q 150,92 164,83 L 168,105 L 132,105 Z" },
                { id: "ant-upper-chest-left", name: "Left Upper Chest", d: "M 150,105 L 132,105 Q 95,105 75,120 L 105,160 L 150,160 Z" },
                { id: "ant-upper-chest-right", name: "Right Upper Chest", d: "M 150,105 L 168,105 Q 205,105 225,120 L 195,160 L 150,160 Z" },
                { id: "ant-lower-chest-left", name: "Left Lower Chest", d: "M 150,160 L 105,160 L 115,210 L 150,210 Z" },
                { id: "ant-lower-chest-right", name: "Right Lower Chest", d: "M 150,160 L 195,160 L 185,210 L 150,210 Z" },
                { id: "ant-abdomen-upper", name: "Upper Abdomen", d: "M 115,210 L 185,210 L 182,250 L 118,250 Z" },
                { id: "ant-abdomen-lower", name: "Lower Abdomen", d: "M 118,250 L 182,250 L 190,290 L 150,300 L 110,290 Z" },
                { id: "ant-pelvis", name: "Pelvis / Groin", d: "M 110,290 L 150,300 L 190,290 L 200,320 L 150,340 L 100,320 Z" },
                { id: "ant-shoulder-left", name: "Left Shoulder", d: "M 75,120 Q 60,130 63,150 L 95,165 L 105,160 Z" },
                { id: "ant-upper-arm-left", name: "Left Upper Arm", d: "M 63,150 L 95,165 L 85,235 L 57,230 Z" },
                { id: "ant-elbow-left", name: "Left Elbow", d: "M 57,230 L 85,235 L 82,255 L 53,250 Z" },
                { id: "ant-forearm-left", name: "Left Forearm", d: "M 53,250 L 82,255 L 70,320 L 45,315 Z" },
                { id: "ant-wrist-left", name: "Left Wrist", d: "M 45,315 L 70,320 L 68,335 L 43,330 Z" },
                { id: "ant-palm-left", name: "Left Palm", d: "M 43,330 L 68,335 L 64,360 L 39,355 Z" },
                { id: "ant-fingers-left", name: "Left Fingers", d: "M 39,355 L 64,360 Q 60,390 54,390 Q 40,390 39,355 Z" },
                { id: "ant-shoulder-right", name: "Right Shoulder", d: "M 225,120 Q 240,130 237,150 L 205,165 L 195,160 Z" },
                { id: "ant-upper-arm-right", name: "Right Upper Arm", d: "M 237,150 L 205,165 L 215,235 L 243,230 Z" },
                { id: "ant-elbow-right", name: "Right Elbow", d: "M 243,230 L 215,235 L 218,255 L 247,250 Z" },
                { id: "ant-forearm-right", name: "Right Forearm", d: "M 247,250 L 218,255 L 230,320 L 255,315 Z" },
                { id: "ant-wrist-right", name: "Right Wrist", d: "M 255,315 L 230,320 L 232,335 L 257,330 Z" },
                { id: "ant-palm-right", name: "Right Palm", d: "M 257,330 L 232,335 L 236,360 L 261,355 Z" },
                { id: "ant-fingers-right", name: "Right Fingers", d: "M 261,355 L 236,360 Q 240,390 246,390 Q 260,390 261,355 Z" },
                { id: "ant-upper-thigh-left", name: "Left Upper Thigh", d: "M 100,320 L 150,340 L 145,400 L 95,390 Z" },
                { id: "ant-lower-thigh-left", name: "Left Lower Thigh", d: "M 95,390 L 145,400 L 138,460 L 100,455 Z" },
                { id: "ant-knee-left", name: "Left Knee", d: "M 100,455 L 138,460 L 135,485 L 100,480 Z" },
                { id: "ant-lower-leg-left", name: "Left Lower Leg", d: "M 100,480 L 135,485 L 130,560 L 108,555 Z" },
                { id: "ant-ankle-left", name: "Left Ankle", d: "M 108,555 L 130,560 L 128,575 L 106,570 Z" },
                { id: "ant-foot-top-left", name: "Left Top of Foot", d: "M 106,570 L 128,575 L 132,605 L 100,600 Z" },
                { id: "ant-toes-left", name: "Left Toes", d: "M 100,600 L 132,605 Q 125,620 115,620 Q 100,615 100,600 Z" },
                { id: "ant-upper-thigh-right", name: "Right Upper Thigh", d: "M 200,320 L 150,340 L 155,400 L 205,390 Z" },
                { id: "ant-lower-thigh-right", name: "Right Lower Thigh", d: "M 205,390 L 155,400 L 162,460 L 200,455 Z" },
                { id: "ant-knee-right", name: "Right Knee", d: "M 200,455 L 162,460 L 165,485 L 200,480 Z" },
                { id: "ant-lower-leg-right", name: "Right Lower Leg", d: "M 200,480 L 165,485 L 170,560 L 192,555 Z" },
                { id: "ant-ankle-right", name: "Right Ankle", d: "M 192,555 L 170,560 L 172,575 L 194,570 Z" },
                { id: "ant-foot-top-right", name: "Right Top of Foot", d: "M 194,570 L 172,575 L 168,605 L 200,600 Z" },
                { id: "ant-toes-right", name: "Right Toes", d: "M 200,600 L 168,605 Q 175,620 185,620 Q 200,615 200,600 Z" }
            ];

            const posteriorRegions = [
                { id: "post-crown", name: "Crown (Top of Head)", d: "M 126,45 C 126,10 174,10 174,45 Q 150,50 126,45 Z" },
                { id: "post-head-left", name: "Left Back of Head", d: "M 150,46.5 L 126,45 Q 124,65 132,72 L 150,72 Z" },
                { id: "post-head-right", name: "Right Back of Head", d: "M 150,46.5 L 174,45 Q 176,65 168,72 L 150,72 Z" },
                { id: "post-base-skull", name: "Base of Skull", d: "M 132,72 L 168,72 Q 160,88 150,90 Q 140,88 132,72 Z" },
                { id: "post-neck", name: "Neck (Back)", d: "M 136,83 Q 150,92 164,83 L 168,105 L 132,105 Z" },
                { id: "post-upper-back-left", name: "Left Upper Back", d: "M 150,105 L 132,105 Q 95,105 75,120 L 105,160 L 150,160 Z" },
                { id: "post-upper-back-right", name: "Right Upper Back", d: "M 150,105 L 168,105 Q 205,105 225,120 L 195,160 L 150,160 Z" },
                { id: "post-mid-back-left", name: "Left Mid Back", d: "M 150,160 L 105,160 L 115,210 L 150,210 Z" },
                { id: "post-mid-back-right", name: "Right Mid Back", d: "M 150,160 L 195,160 L 185,210 L 150,210 Z" },
                { id: "post-lower-back-left", name: "Left Lower Back", d: "M 150,210 L 115,210 L 118,250 L 114,270 L 150,270 Z" },
                { id: "post-lower-back-right", name: "Right Lower Back", d: "M 150,210 L 185,210 L 182,250 L 186,270 L 150,270 Z" },
                { id: "post-glutes-left", name: "Left Glute", d: "M 150,270 L 114,270 L 110,290 L 100,320 L 150,340 Z" },
                { id: "post-glutes-right", name: "Right Glute", d: "M 150,270 L 186,270 L 190,290 L 200,320 L 150,340 Z" },
                { id: "post-shoulder-left", name: "Left Shoulder", d: "M 75,120 Q 60,130 63,150 L 95,165 L 105,160 Z" },
                { id: "post-upper-arm-left", name: "Left Upper Arm", d: "M 63,150 L 95,165 L 85,235 L 57,230 Z" },
                { id: "post-elbow-left", name: "Left Elbow", d: "M 57,230 L 85,235 L 82,255 L 53,250 Z" },
                { id: "post-forearm-left", name: "Left Forearm", d: "M 53,250 L 82,255 L 70,320 L 45,315 Z" },
                { id: "post-wrist-left", name: "Left Wrist", d: "M 45,315 L 70,320 L 68,335 L 43,330 Z" },
                { id: "post-hand-back-left", name: "Left Back of Hand", d: "M 43,330 L 68,335 L 64,360 L 39,355 Z" },
                { id: "post-fingers-back-left", name: "Left Fingers", d: "M 39,355 L 64,360 Q 60,390 54,390 Q 40,390 39,355 Z" },
                { id: "post-shoulder-right", name: "Right Shoulder", d: "M 225,120 Q 240,130 237,150 L 205,165 L 195,160 Z" },
                { id: "post-upper-arm-right", name: "Right Upper Arm", d: "M 237,150 L 205,165 L 215,235 L 243,230 Z" },
                { id: "post-elbow-right", name: "Right Elbow", d: "M 243,230 L 215,235 L 218,255 L 247,250 Z" },
                { id: "post-forearm-right", name: "Right Forearm", d: "M 247,250 L 218,255 L 230,320 L 255,315 Z" },
                { id: "post-wrist-right", name: "Right Wrist", d: "M 255,315 L 230,320 L 232,335 L 257,330 Z" },
                { id: "post-hand-back-right", name: "Right Back of Hand", d: "M 257,330 L 232,335 L 236,360 L 261,355 Z" },
                { id: "post-fingers-back-right", name: "Right Fingers", d: "M 261,355 L 236,360 Q 240,390 246,390 Q 260,390 261,355 Z" },
                { id: "post-upper-thigh-left", name: "Left Upper Thigh", d: "M 100,320 L 150,340 L 145,400 L 95,390 Z" },
                { id: "post-lower-thigh-left", name: "Left Lower Thigh", d: "M 95,390 L 145,400 L 138,460 L 100,455 Z" },
                { id: "post-knee-left", name: "Left Back of Knee", d: "M 100,455 L 138,460 L 135,485 L 100,480 Z" },
                { id: "post-calf-left", name: "Left Calf", d: "M 100,480 L 135,485 L 130,560 L 108,555 Z" },
                { id: "post-ankle-left", name: "Left Ankle", d: "M 108,555 L 130,560 L 128,575 L 106,570 Z" },
                { id: "post-heel-left", name: "Left Heel", d: "M 106,570 L 128,575 L 132,605 L 100,600 Z" },
                { id: "post-sole-left", name: "Left Sole", d: "M 100,600 L 132,605 Q 125,620 115,620 Q 100,615 100,600 Z" },
                { id: "post-upper-thigh-right", name: "Right Upper Thigh", d: "M 200,320 L 150,340 L 155,400 L 205,390 Z" },
                { id: "post-lower-thigh-right", name: "Right Lower Thigh", d: "M 205,390 L 155,400 L 162,460 L 200,455 Z" },
                { id: "post-knee-right", name: "Right Back of Knee", d: "M 200,455 L 162,460 L 165,485 L 200,480 Z" },
                { id: "post-calf-right", name: "Right Calf", d: "M 200,480 L 165,485 L 170,560 L 192,555 Z" },
                { id: "post-ankle-right", name: "Right Ankle", d: "M 192,555 L 170,560 L 172,575 L 194,570 Z" },
                { id: "post-heel-right", name: "Right Heel", d: "M 194,570 L 172,575 L 168,605 L 200,600 Z" },
                { id: "post-sole-right", name: "Right Sole", d: "M 200,600 L 168,605 Q 175,620 185,620 Q 200,615 200,600 Z" }
            ];

            const anteriorContainer = document.getElementById('anterior-map');
            const posteriorContainer = document.getElementById('posterior-map');
            const selectionInfoArea = document.getElementById('selection-info');
            const noSelectionMsg = document.getElementById('no-selection-msg');
            const selectedRegionNameEl = document.getElementById('selected-region-name');
            const severitySlider = document.getElementById('map-severity-slider');
            const recordedListEl = document.getElementById('recorded-list');

            const allRegionsDict = {};
            [...anteriorRegions, ...posteriorRegions].forEach(r => { allRegionsDict[r.id] = r.name; });

            function createSVG(regions) {
                let svgContent = `<svg viewBox="${viewBox}" xmlns="http://www.w3.org/2000/svg" class="w-full h-auto drop-shadow-sm">`;
                regions.forEach(region => {
                    svgContent += `<path id="${region.id}" class="body-region" d="${region.d}" data-name="${region.name}"><title>${region.name}</title></path>`;
                });
                svgContent += `</svg>`;
                return svgContent;
            }

            function updateRegionVisuals(regionId, severity) {
                const el = document.getElementById(regionId);
                if (!el) return;
                for (let i = 1; i <= 10; i++) el.classList.remove('severity-' + i);
                if (severity > 0) el.classList.add('severity-' + severity);
            }

            function updateRecordedList() {
                if (!recordedListEl) return;
                recordedListEl.innerHTML = '';
                const keys = Object.keys(painData);
                if (keys.length === 0) {
                    recordedListEl.innerHTML = '<li class="text-xs text-slate-400 italic py-2 text-center">No regions marked yet.</li>';
                    return;
                }

                const severityLabels = {
                    0: { colorClass: 'bg-[#e5e7eb]' },
                    1: { colorClass: 'bg-[#d9f99d]' },
                    2: { colorClass: 'bg-[#bef264]' },
                    3: { colorClass: 'bg-[#fef08a]' },
                    4: { colorClass: 'bg-[#facc15]' },
                    5: { colorClass: 'bg-[#fb923c]' },
                    6: { colorClass: 'bg-[#f97316]' },
                    7: { colorClass: 'bg-[#ea580c]' },
                    8: { colorClass: 'bg-[#ef4444]' },
                    9: { colorClass: 'bg-[#dc2626]' },
                    10: { colorClass: 'bg-[#991b1b]' }
                };

                keys.sort((a, b) => (painData[b] || 0) - (painData[a] || 0)).forEach(id => {
                    const severity = parseInt(painData[id] || 0, 10);
                    const name = allRegionsDict[id] || id;
                    const labelInfo = severityLabels[severity] || severityLabels[0];
                    const li = document.createElement('li');
                    li.className = 'flex items-center justify-between py-2 px-3 rounded-lg bg-white border border-slate-100 shadow-sm mb-1';
                    li.innerHTML = `
                        <span class="font-medium text-slate-700 text-xs">${escapeHtml(name)}</span>
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] font-semibold text-slate-500 uppercase tracking-wide">Lvl ${severity}</span>
                            <div class="w-3 h-3 rounded-full ${labelInfo.colorClass} border border-slate-200"></div>
                            <button type="button" class="ml-1 text-slate-400 hover:text-rose-500 transition-colors cursor-pointer" onclick="removePainRegion('${escapeAttr(id)}')" title="Remove Region">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    `;
                    recordedListEl.appendChild(li);
                });

                // best-effort summary for pain_location
                const top = keys.slice(0, 4).map(k => allRegionsDict[k] || k);
                const summary = top.join(', ') + (keys.length > 4 ? '…' : '');
                // stored in closure variable via painData, but payload expects pain_location string too:
                // we keep it in a hidden field if present; otherwise payload sets empty.
                const hidden = document.getElementById('physio-pain-location');
                if (hidden) hidden.value = summary;
            }

            window.removePainRegion = function (id) {
                delete painData[id];
                const el = document.getElementById(id);
                if (el) {
                    el.classList.remove('selected-for-edit');
                    for (let i = 1; i <= 10; i++) el.classList.remove('severity-' + i);
                }
                if (selectedRegionId === id) {
                    selectedRegionId = null;
                    if (noSelectionMsg) noSelectionMsg.classList.remove('hidden');
                    if (selectionInfoArea) selectionInfoArea.classList.add('hidden');
                    if (severitySlider) severitySlider.value = 0;
                }
                updateRecordedList();
            };

            function handlePathClick(e) {
                const path = e.target.closest('path.body-region');
                if (!path) return;
                const id = path.id;
                const name = path.dataset.name || '';

                if (selectedRegionId) {
                    const prevEl = document.getElementById(selectedRegionId);
                    if (prevEl) prevEl.classList.remove('selected-for-edit');
                }
                selectedRegionId = id;
                path.classList.add('selected-for-edit');

                if (noSelectionMsg) noSelectionMsg.classList.add('hidden');
                if (selectionInfoArea) selectionInfoArea.classList.remove('hidden');
                if (selectedRegionNameEl) selectedRegionNameEl.textContent = name;

                if (!(id in painData)) painData[id] = 0;
                if (severitySlider) severitySlider.value = painData[id];
                updateRecordedList();
            }

            if (anteriorContainer && posteriorContainer) {
                anteriorContainer.innerHTML = createSVG(anteriorRegions);
                posteriorContainer.innerHTML = createSVG(posteriorRegions);
                anteriorContainer.addEventListener('click', handlePathClick);
                posteriorContainer.addEventListener('click', handlePathClick);
            }

            if (severitySlider) {
                severitySlider.addEventListener('input', function (e) {
                    if (!selectedRegionId) return;
                    const severity = parseInt(e.target.value, 10) || 0;
                    painData[selectedRegionId] = severity;
                    updateRegionVisuals(selectedRegionId, severity);
                    updateRecordedList();
                });
            }

            /** Restore saved pain map (used by physio_report_view.php View Report). */
            window.__physioSetPainMapData = function (saved) {
                if (!saved || typeof saved !== 'object') return;
                Object.keys(painData).forEach(function (k) { delete painData[k]; });
                Object.keys(saved).forEach(function (k) {
                    const sev = parseInt(saved[k], 10);
                    if (!isNaN(sev) && sev >= 0 && sev <= 10) {
                        painData[k] = sev;
                        updateRegionVisuals(k, sev);
                    }
                });
                selectedRegionId = null;
                if (noSelectionMsg) noSelectionMsg.classList.remove('hidden');
                if (selectionInfoArea) selectionInfoArea.classList.add('hidden');
                if (severitySlider) severitySlider.value = 0;
                updateRecordedList();
            };
        })();

        // --- Muscle Tone builder ---
        (function initMuscleToneBuilder() {
            const MUSCLE_TONE_DATA = {
                'Hip': ['Flexors', 'Extensors', 'Abductors', 'Adductors', 'Lateral Rot.', 'Medial Rot.'],
                'Knee': ['Flexors', 'Extensors'],
                'Ankle': ['Dorsi Flex.', 'Plantar Flex.', 'Inversors', 'Eversors'],
                'Foot': ['Flexors', 'Extensors'],
                'Trunk': ['Flexors', 'Extensor', 'R. Bending', 'L. Bending', 'R. Rotation', 'L. Rotation'],
                'Shoulder': ['Flexors', 'Extensors', 'Abductors', 'Adductors', 'Lateral Rot.', 'Medial Rot.', 'Elevators', 'Depressors', 'Antepulsors', 'Retropulsors'],
                'Elbow': ['Flexors', 'Extensors'],
                'Forearm': ['Supinators', 'Pronators'],
                'Wrist': ['Flexors', 'Extensors'],
                'Fingers': ['Flexors', 'Extensors', 'Abductors', 'Opposition']
            };

            const MUSCLE_TONE_SCALE = {
                '0': 'No increase in tone',
                '1': 'Slight increase in tone giving a catch when limb is moved',
                '2': 'More marked increase in tone',
                '3': 'Considerable increase in tone – passive movement difficult',
                '4': 'Limb rigid'
            };

            window.updateMuscleToneDesc = function (selectEl) {
                const val = String(selectEl.value || '').trim();
                const descDiv = selectEl.parentElement ? selectEl.parentElement.querySelector('.tone-desc') : null;
                if (!descDiv) return;
                if (MUSCLE_TONE_SCALE[val]) {
                    descDiv.textContent = MUSCLE_TONE_SCALE[val];
                    descDiv.classList.remove('hidden');
                } else {
                    descDiv.textContent = '';
                    descDiv.classList.add('hidden');
                }
            };

            function buildMuscleToneTable(joint) {
                const motions = MUSCLE_TONE_DATA[joint] || ['Movement'];
                const card = document.createElement('div');
                card.className = 'relative rounded-lg border border-slate-200 bg-white shadow-sm animate-fade-in overflow-hidden h-fit';
                card.setAttribute('data-muscle-tone-joint', joint);
                card.innerHTML = `
                    <button type="button" class="absolute right-3 top-3 text-rose-500 text-xs font-bold z-10" data-remove-tone="1">Remove</button>
                    <table class="min-w-full divide-y divide-slate-200 text-xs text-center">
                        <thead class="bg-slate-50">
                            <tr>
                                <th rowspan="2" class="px-3 py-2 border-r border-slate-300 text-left text-slate-700 font-bold text-sm uppercase tracking-wide w-1/3">${escapeHtml(joint)}</th>
                                <th colspan="2" class="px-2 py-1.5 border-b border-slate-300 text-slate-800"><div class="font-bold">Assessment</div></th>
                            </tr>
                            <tr class="bg-black/5">
                                <th class="px-1 py-1 border-r border-slate-300 font-bold text-slate-700 w-1/3">L</th>
                                <th class="px-1 py-1 font-bold text-slate-700 w-1/3">R</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            ${motions.map(m => `
                                <tr>
                                    <td class="px-3 py-1.5 border-r border-slate-200 text-left font-medium text-slate-600">${escapeHtml(m)}</td>
                                    <td class="p-0 border-r border-slate-200 w-32 align-top">
                                        <div class="flex flex-col items-center justify-center w-full h-full p-1 bg-white">
                                            <select class="w-full border-b border-transparent hover:border-slate-300 focus:border-sky-500 p-0.5 text-center font-bold text-sky-700 outline-none transition-colors cursor-pointer bg-transparent" onchange="updateMuscleToneDesc(this)">
                                                <option value="">-</option>
                                                <option value="0">0</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option>
                                            </select>
                                            <div class="tone-desc text-[9px] text-slate-500 leading-tight text-center mt-1 hidden w-full break-words"></div>
                                        </div>
                                    </td>
                                    <td class="p-0 w-32 align-top">
                                        <div class="flex flex-col items-center justify-center w-full h-full p-1 bg-white">
                                            <select class="w-full border-b border-transparent hover:border-slate-300 focus:border-sky-500 p-0.5 text-center font-bold text-sky-700 outline-none transition-colors cursor-pointer bg-transparent" onchange="updateMuscleToneDesc(this)">
                                                <option value="">-</option>
                                                <option value="0">0</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option>
                                            </select>
                                            <div class="tone-desc text-[9px] text-slate-500 leading-tight text-center mt-1 hidden w-full break-words"></div>
                                        </div>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;
                return card;
            }

            const addBtn = document.getElementById('add-muscle-tone-btn');
            const select = document.getElementById('muscle-tone-select');
            const cont = document.getElementById('muscle-tone-container');
            const empty = document.getElementById('muscle-tone-empty');
            if (!addBtn || !select || !cont) return;
            addBtn.addEventListener('click', function () {
                const joint = String(select.value || '').trim();
                if (!joint) return;
                if (empty) empty.style.display = 'none';
                cont.appendChild(buildMuscleToneTable(joint));
            });
            cont.addEventListener('click', function (e) {
                const rm = e.target.closest('button[data-remove-tone]');
                if (!rm) return;
                const card = rm.closest('[data-muscle-tone-joint]');
                if (card) card.remove();
            });

            /** Restore muscle tone cards (used by physio_report_view.php View Report). */
            window.__physioApplyMuscleToneData = function (list) {
                if (!Array.isArray(list) || !list.length) return;
                if (!cont) return;
                if (empty) empty.style.display = 'none';
                list.forEach(function (item) {
                    const joint = String(item.jointName || item.joint_name || '').trim();
                    if (!joint) return;
                    cont.appendChild(buildMuscleToneTable(joint));
                    const card = cont.lastElementChild;
                    if (!card) return;
                    const rows = item.rows || [];
                    const trs = card.querySelectorAll('tbody tr');
                    rows.forEach(function (rowData, idx) {
                        const tr = trs[idx];
                        if (!tr) return;
                        const selects = tr.querySelectorAll('select');
                        if (selects[0] && rowData.left !== undefined && rowData.left !== null) {
                            selects[0].value = String(rowData.left);
                            if (typeof window.updateMuscleToneDesc === 'function') window.updateMuscleToneDesc(selects[0]);
                        }
                        if (selects[1] && rowData.right !== undefined && rowData.right !== null) {
                            selects[1].value = String(rowData.right);
                            if (typeof window.updateMuscleToneDesc === 'function') window.updateMuscleToneDesc(selects[1]);
                        }
                    });
                });
            };
        })();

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
            const detailed = collectPhysioDetailedPayload();
            const payload = Object.assign({}, detailed);
            
            // Add metadata
            payload.workflow_action = workflow;
            payload.case_id = document.querySelector('input[name="case_id"]')?.value || <?php echo (int)($case['id'] ?? 0); ?>;
            payload.athlete_id = <?php echo (int)($registration_id); ?>;
            payload.appointment_id = <?php echo (int)($appointment_id); ?>;
            payload.department_id = <?php echo (int)($session_department_id ?? 0); ?>;
            payload.report_date = document.getElementById('report-date-input')?.value || new Date().toISOString().split('T')[0];
            // Store the full structured payload server-side for reuse (e.g. "Copy from Previous Notes").
            payload.report_json = JSON.stringify(detailed);

            const btns = form.querySelectorAll('button');
            btns.forEach(b => b.disabled = true);

            fetch('ajax_save_physio_report.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
                .then(data => {
                    if (data && data.success) {
                        window.location.reload();
                    } else {
                        const extra = (data && data.error) ? ('\n\n' + data.error) : '';
                        alert('Error: ' + ((data && data.message) ? data.message : 'Unknown error') + extra);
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
         
         // Phase 4 uses the same #physio-clinical-form as phases 1–3.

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
                             // Phase 1-4 pages don't have the Phase 5 modal markup.
                             // Create a lightweight preview modal on-demand.
                             let dyn = document.getElementById('physio-preview-dynamic-modal');
                             if (!dyn) {
                                 dyn = document.createElement('div');
                                 dyn.id = 'physio-preview-dynamic-modal';
                                 dyn.className = 'fixed inset-0 z-[120] hidden items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm';
                                 dyn.innerHTML = `
                                     <div class="bg-white rounded-2xl shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col border border-slate-200">
                                         <div class="flex items-center justify-between gap-3 p-4 border-b border-slate-100 shrink-0">
                                             <h3 class="font-black text-lg text-[#0a192f]">Preview Report</h3>
                                             <button type="button" id="physio-preview-dynamic-close" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0a192f] text-sm font-semibold">Close</button>
                                         </div>
                                         <div id="physio-preview-dynamic-body" class="flex-1 overflow-y-auto p-4 md:p-6 bg-slate-50"></div>
                                     </div>
                                 `;
                                 document.body.appendChild(dyn);
                                 dyn.addEventListener('click', (ev) => { if (ev.target === dyn) dyn.classList.add('hidden'); });
                                 dyn.querySelector('#physio-preview-dynamic-close')?.addEventListener('click', () => dyn.classList.add('hidden'));
                             }
                             const body = dyn.querySelector('#physio-preview-dynamic-body');
                             if (body) body.innerHTML = data.html || '<p class="text-slate-600">No preview available.</p>';
                             dyn.classList.remove('hidden');
                             dyn.classList.add('flex');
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

         // Copy from previous notes (Phase 2/3).
         (function initCopyFromPreviousNotes() {
             const btn = document.getElementById('btn-copy-from-prev-notes');
             if (!btn) return;

             function escapeAttr(s) {
                 return String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
             }
             function addRows(containerId, list, placeholder) {
                 if (!Array.isArray(list)) return;
                 const cont = document.getElementById(containerId);
                 if (!cont) return;
                 cont.innerHTML = '';
                 list.forEach(val => {
                     const row = document.createElement('div');
                     row.className = 'flex items-start gap-2';
                     row.innerHTML =
                         '<input type="text" class="input-base mt-0 flex-1" placeholder="' + escapeAttr(placeholder) + '" value="' + escapeAttr(val) + '">' +
                         '<button type="button" class="btn-secondary px-3 py-2 text-red-500" aria-label="Remove row"><i class="fas fa-trash"></i></button>';
                     cont.appendChild(row);
                     const rm = row.querySelector('button');
                     if (rm) rm.addEventListener('click', function () { row.remove(); });
                 });
             }
             function setRadioGroupChecked(name, value) {
                 if (value === undefined || value === null || value === '') return;
                 document.querySelectorAll('input[name="' + String(name).replace(/"/g, '') + '"]').forEach(function (inp) {
                     inp.checked = String(inp.value) === String(value);
                 });
             }
             function applyJointTable(containerId, data, type) {
                 if (!Array.isArray(data) || !data.length) return;
                 const cont = document.getElementById(containerId);
                 if (!cont || typeof window.buildJointTable !== 'function') return;
                 cont.innerHTML = '';
                 data.forEach(function (jointObj) {
                     const jointName = jointObj.jointName || jointObj.joint_name || jointObj.joint || jointObj.name || '';
                     if (!jointName) return;
                     const wrapper = document.createElement('div');
                     wrapper.innerHTML = window.buildJointTable(jointName, type);
                     if (!wrapper.firstElementChild) return;
                     cont.appendChild(wrapper.firstElementChild);

                     const lastTable = cont.lastElementChild;
                     const trs = lastTable ? lastTable.querySelectorAll('tbody tr') : [];
                     (jointObj.rows || []).forEach(function (rowData) {
                         const movementNorm = String(rowData.movement || '').trim();
                         for (const tr of trs) {
                             const movementCell = tr.querySelector('td:first-child');
                             const cellText = movementCell ? movementCell.innerText.replace(/\s+/g, ' ').trim() : '';
                             if (!movementCell || cellText !== movementNorm) continue;
                             const cells = tr.querySelectorAll('td');
                             const leftVal = rowData.left !== undefined && rowData.left !== null ? String(rowData.left) : (rowData.value !== undefined ? String(rowData.value) : '');
                             const rightVal = rowData.right !== undefined && rowData.right !== null ? String(rowData.right) : '';
                             if (cells.length >= 4) {
                                 const selL = cells[1].querySelector('select');
                                 const selR = cells[3].querySelector('select');
                                 const inpL = cells[1].querySelector('input');
                                 const inpR = cells[3].querySelector('input');
                                 if (selL) { selL.value = leftVal; if (typeof window.updateMMTDesc === 'function') window.updateMMTDesc(selL); }
                                 else if (inpL) inpL.value = leftVal;
                                 if (selR) { selR.value = rightVal; if (typeof window.updateMMTDesc === 'function') window.updateMMTDesc(selR); }
                                 else if (inpR) inpR.value = rightVal;
                             } else if (cells.length >= 2) {
                                 const v = (rowData.value !== undefined && rowData.value !== null && String(rowData.value) !== '') ? String(rowData.value) : leftVal;
                                 const sel = cells[1].querySelector('select');
                                 const inp = cells[1].querySelector('input');
                                 if (sel) { sel.value = v; if (typeof window.updateMMTDesc === 'function') window.updateMMTDesc(sel); }
                                 else if (inp) inp.value = v;
                             }
                             break;
                         }
                     });
                 });
             }

             function applyPayload(payload) {
                 if (!payload || typeof payload !== 'object') return;

                 // Preserve current report date by default.
                 const reportDateEl = document.getElementById('report-date-input');
                 const currentReportDate = reportDateEl ? String(reportDateEl.value || '').trim() : '';
                 
                 function hasAny(val) {
                     if (val === undefined || val === null) return false;
                     if (typeof val === 'string') return val.trim() !== '';
                     if (typeof val === 'number') return Number.isFinite(val) && val !== 0;
                     if (typeof val === 'boolean') return val === true;
                     if (Array.isArray(val)) return val.some(v => hasAny(v));
                     if (typeof val === 'object') {
                         for (const k in val) {
                             if (!Object.prototype.hasOwnProperty.call(val, k)) continue;
                             if (hasAny(val[k])) return true;
                         }
                         return false;
                     }
                     return String(val).trim() !== '';
                 }
                 function revealSection(id) {
                     const el = document.getElementById(id);
                     if (!el) return;
                     el.classList.remove('hidden');
                     el.classList.add('animate-fade-in');
                 }
                 function syncSectionVisibilityToggles() {
                     document.querySelectorAll('.physio-section-toggle').forEach(function (cb) {
                         const targetId = cb.getAttribute('data-target');
                         const section = targetId ? document.getElementById(targetId) : null;
                         if (!section) return;
                         cb.checked = !section.classList.contains('hidden');
                     });
                 }

                 // Header fields
                 const refBy = document.getElementById('physio-referred-by');
                 if (refBy && payload.referred_by !== undefined) refBy.value = String(payload.referred_by ?? '');

                 // History
                 addRows('chief-complaints-container', payload.chief_complaints, 'Enter complaint');
                 const hopiEl = document.getElementById('physio-hopi'); if (hopiEl) hopiEl.value = payload.hopi || '';
                 const pmh = document.getElementById('physio-past-medical-history'); if (pmh) pmh.value = payload.past_medical_history || '';
                 const psh = document.getElementById('physio-past-surgical-history'); if (psh) psh.value = payload.past_surgical_history || '';
                 const rh = document.getElementById('physio-relevant-history'); if (rh) rh.value = payload.relevant_history || '';
                 const om = document.getElementById('physio-ongoing-medications'); if (om) om.value = payload.ongoing_medications || '';
                 const hdoc = document.getElementById('physio-history-document-path'); if (hdoc) hdoc.value = payload.history_document_path || '';

                 // Pain
                 const painLocHidden = document.getElementById('physio-pain-location'); if (painLocHidden) painLocHidden.value = payload.pain_location || '';
                 const vasSlider = document.getElementById('vas-slider');
                 if (vasSlider) { vasSlider.value = (payload.vas_score !== undefined && payload.vas_score !== null) ? String(payload.vas_score) : '0'; vasSlider.dispatchEvent(new Event('input')); }
                 const painType = document.getElementById('physio-pain-type'); if (painType) painType.value = payload.pain_type || '';
                 const agg = document.getElementById('physio-aggravating-factors'); if (agg) agg.value = payload.aggravating_factors || '';
                 const rel = document.getElementById('physio-relieving-factors'); if (rel) rel.value = payload.relieving_factors || '';
                 if (typeof window.__physioSetPainMapData === 'function' && payload.interactive_pain_map_data && typeof payload.interactive_pain_map_data === 'object') {
                     window.__physioSetPainMapData(payload.interactive_pain_map_data);
                 }

                 // Neuro
                 const nr = payload.neuro_reflexes;
                 if (nr && typeof nr === 'object') {
                     [['BTR', 'neuro_btr_r', 'neuro_btr_l', 'neuro_btr_c'], ['TTR', 'neuro_ttr_r', 'neuro_ttr_l', 'neuro_ttr_c'], ['KTR', 'neuro_ktr_r', 'neuro_ktr_l', 'neuro_ktr_c'], ['ATR', 'neuro_atr_r', 'neuro_atr_l', 'neuro_atr_c']].forEach(function (row) {
                         const key = row[0];
                         const block = nr[key];
                         if (!block || typeof block !== 'object') return;
                         setRadioGroupChecked(row[1], block.R);
                         setRadioGroupChecked(row[2], block.L);
                         const cEl = document.getElementById(row[3]); if (cEl && block.comments !== undefined) cEl.value = block.comments || '';
                     });
                     const bab = nr.Babinsky || nr.babinsky;
                     if (bab && typeof bab === 'object') {
                         const br = document.getElementById('neuro_babinsky_r'); if (br) br.value = bab.R || '';
                         const bl = document.getElementById('neuro_babinsky_l'); if (bl) bl.value = bab.L || '';
                         const bc = document.getElementById('neuro_babinsky_c'); if (bc) bc.value = bab.comments || '';
                     }
                 }
                 const nd = payload.neuro_dynamics;
                 if (nd && typeof nd === 'object') {
                     ['slr', 'slump', 'pkb', 'ulnt1', 'ulnt2', 'ulnt3'].forEach(function (t) {
                         const row = nd[t.toUpperCase()] || nd[t];
                         if (!row || typeof row !== 'object') return;
                         const rEl = document.getElementById('neurodyn_' + t + '_r');
                         const lEl = document.getElementById('neurodyn_' + t + '_l');
                         const cEl = document.getElementById('neurodyn_' + t + '_c');
                         if (rEl) rEl.value = row.R || '';
                         if (lEl) lEl.value = row.L || '';
                         if (cEl) cEl.value = row.sensitive_component || row.comments || '';
                     });
                 }
                 if (payload.balance_data && typeof payload.balance_data === 'object') {
                     setRadioGroupChecked('bal_sit', payload.balance_data.sitting);
                     setRadioGroupChecked('bal_stand', payload.balance_data.standing);
                 }
                 const cd = payload.coordination_data;
                 if (cd && typeof cd === 'object') {
                     if (cd.upper_limbs) {
                         setRadioGroupChecked('coord_ul_l', cd.upper_limbs.L);
                         setRadioGroupChecked('coord_ul_r', cd.upper_limbs.R);
                     }
                     if (cd.lower_limbs) {
                         setRadioGroupChecked('coord_ll_l', cd.lower_limbs.L);
                         setRadioGroupChecked('coord_ll_r', cd.lower_limbs.R);
                     }
                     const cc = document.getElementById('coordination_comments'); if (cc) cc.value = cd.comments || '';
                 }
                 if (typeof window.__physioApplyMuscleToneData === 'function' && Array.isArray(payload.muscle_tone_data) && payload.muscle_tone_data.length) {
                     window.__physioApplyMuscleToneData(payload.muscle_tone_data);
                 }

                 // Observation
                 addRows('local-observations-container', payload.local_observation, 'Describe local observation');
                 const postureInp = document.getElementById('physio-posture'); if (postureInp) postureInp.value = payload.posture || '';
                 const gaitInp = document.getElementById('physio-gait'); if (gaitInp) gaitInp.value = String(payload.gait || '').replace(/\s*\(.*?\)\s*/g, '').trim();

                 // Palpation
                 addRows('tenderness-container', payload.tenderness, 'Grade/Description');
                 const palpationInputs = document.querySelectorAll('#section-palpation input.input-base');
                 if (palpationInputs.length >= 2) {
                     palpationInputs[palpationInputs.length - 2].value = payload.temperature || '';
                     palpationInputs[palpationInputs.length - 1].value = payload.edema || '';
                 }

                 // Examination
                 applyJointTable('rom-container', payload.rom_data, 'rom');
                 applyJointTable('mmt-container', payload.mmt_data, 'mmt');
                 const examinationInputs = document.querySelectorAll('#section-examination input.input-base');
                 if (examinationInputs.length >= 2) {
                     examinationInputs[0].value = payload.joint_play || '';
                     examinationInputs[1].value = payload.accessory_joint_movement || '';
                 }
                 const addNotes = document.querySelector('#section-examination textarea'); if (addNotes) addNotes.value = payload.additional_exam_notes || '';

                 // Diagnosis
                 const st = document.getElementById('textarea-special-tests'); if (st) st.value = payload.special_tests || '';
                 const dd = document.getElementById('physio-differential-diagnosis'); if (dd) dd.value = payload.differential_diagnosis || '';
                 const inv = document.getElementById('physio-investigation-assessment'); if (inv) inv.value = payload.investigation_assessment || '';
                 const fd = document.getElementById('physio-final-diagnosis'); if (fd) fd.value = payload.final_diagnosis || '';

                 // Management
                 document.querySelectorAll('#section-management .checkbox-input').forEach(function (chk) { chk.checked = false; });
                 (payload.patient_education || []).forEach(function (text) {
                     document.querySelectorAll('#section-management label').forEach(function (label) {
                         const cb = label.querySelector('input.checkbox-input');
                         if (!cb) return;
                         const labelText = String(label.innerText || '').trim();
                         if (labelText.includes(String(text).trim())) cb.checked = true;
                     });
                     if (String(text).startsWith('Others:')) {
                         const otherVal = String(text).replace('Others:', '').trim();
                         const otherInp = document.querySelector('#section-management input[placeholder*="Specify others"]');
                         if (otherInp) otherInp.value = otherVal;
                     }
                 });
                 const tn = document.getElementById('textarea-exercises'); if (tn) tn.value = payload.treatment_notes || '';
                 const ha = document.getElementById('physio-home-advice'); if (ha) ha.value = payload.home_advice || '';
                 const stg = document.getElementById('physio-short-term-goals'); if (stg) stg.value = payload.short_term_goals || '';
                 const ltg = document.getElementById('physio-long-term-goals'); if (ltg) ltg.value = payload.long_term_goals || '';
                 const tg = document.getElementById('physio-treatment-given'); if (tg) tg.value = payload.treatment_given || '';
                 const srEl = document.getElementById('physio-sessions-required');
                 if (srEl && payload.sessions_required !== undefined && payload.sessions_required !== null && String(payload.sessions_required) !== '') {
                     srEl.value = String(payload.sessions_required);
                 }

                 // Restore current report date (don’t overwrite today’s report date)
                 if (reportDateEl && currentReportDate) reportDateEl.value = currentReportDate;

                 // Keep gait display collapsed (from existing logic)
                 const gaitSel = document.getElementById('physio-gait');
                 if (gaitSel) gaitSel.dispatchEvent(new Event('blur'));

                 // Auto-select (show) sections that now have copied data.
                 // This updates the "Section Visibility" checkboxes immediately after copy.
                 const showSubjective = hasAny(payload.chief_complaints) || hasAny(payload.hopi) || hasAny(payload.past_medical_history) ||
                     hasAny(payload.past_surgical_history) || hasAny(payload.relevant_history) || hasAny(payload.ongoing_medications) || hasAny(payload.history_document_path);
                 const showPain = (payload.vas_score !== undefined && payload.vas_score !== null && Number(payload.vas_score) > 0) ||
                     hasAny(payload.pain_type) || hasAny(payload.aggravating_factors) || hasAny(payload.relieving_factors) || hasAny(payload.interactive_pain_map_data) || hasAny(payload.pain_location);
                 const showNeuro = hasAny(payload.neuro_reflexes) || hasAny(payload.neuro_dynamics) || hasAny(payload.muscle_tone_data) ||
                     hasAny(payload.balance_data) || hasAny(payload.coordination_data);
                 const showObservation = hasAny(payload.local_observation) || hasAny(payload.posture) || hasAny(payload.gait);
                 const showPalpation = hasAny(payload.tenderness) || hasAny(payload.temperature) || hasAny(payload.edema);
                 const showExam = hasAny(payload.rom_data) || hasAny(payload.mmt_data) || hasAny(payload.joint_play) ||
                     hasAny(payload.accessory_joint_movement) || hasAny(payload.additional_exam_notes);
                 const showDiagnosis = hasAny(payload.special_tests) || hasAny(payload.final_diagnosis) || hasAny(payload.differential_diagnosis) || hasAny(payload.investigation_assessment);
                 const showManagement = hasAny(payload.patient_education) || hasAny(payload.treatment_notes) || hasAny(payload.home_advice) ||
                     hasAny(payload.short_term_goals) || hasAny(payload.long_term_goals) || hasAny(payload.treatment_given) ||
                     (payload.sessions_required !== undefined && payload.sessions_required !== null && String(payload.sessions_required) !== '');

                 if (showSubjective) revealSection('section-subjective');
                 if (showPain) revealSection('section-pain');
                 if (showNeuro) revealSection('section-neuro');
                 if (showObservation) revealSection('section-observation');
                 if (showPalpation) revealSection('section-palpation');
                 if (showExam) revealSection('section-examination');
                 if (showDiagnosis) revealSection('section-diagnosis');
                 if (showManagement) revealSection('section-management');
                 syncSectionVisibilityToggles();
             }

             btn.addEventListener('click', function () {
                 const ok = confirm('Copy all fields from the last saved notes into the current report? This will overwrite current inputs.');
                 if (!ok) return;
                 btn.disabled = true;
                 fetch('ajax_get_previous_physio_report.php', {
                     method: 'POST',
                     headers: { 'Content-Type': 'application/json' },
                     body: JSON.stringify({
                         case_id: <?php echo (int)($case['id'] ?? 0); ?>,
                         athlete_id: <?php echo (int)($registration_id); ?>,
                         appointment_id: <?php echo (int)($appointment_id); ?>,
                         department_id: <?php echo (int)($session_department_id ?? 0); ?>
                     })
                 })
                 .then(function (r) { return r.json(); })
                 .then(function (data) {
                     if (!data || !data.success || !data.payload) {
                         alert((data && data.message) ? data.message : 'Unable to load previous notes.');
                         return;
                     }
                     applyPayload(data.payload);
                 })
                 .catch(function (err) {
                     console.error(err);
                     alert('Failed to copy: ' + err.message);
                 })
                 .finally(function () {
                     btn.disabled = false;
                 });
             });
         })();

         // Move to Final Phase (phase step 4) without saving the current report
         const moveFinalBtn = document.getElementById('btn-move-to-final-phase');
         if (moveFinalBtn) {
             moveFinalBtn.addEventListener('click', async function () {
                 moveFinalBtn.disabled = true;
                 const originalText = moveFinalBtn.textContent;
                 moveFinalBtn.textContent = 'Moving...';
                 try {
                     const resp = await fetch('ajax_set_physio_phase.php', {
                         method: 'POST',
                         headers: { 'Content-Type': 'application/json' },
                         body: JSON.stringify({ case_id: <?php echo (int)($case['id'] ?? 0); ?>, phase_step: 4 })
                     });
                     const data = await resp.json();
                     if (data && data.success) {
                         window.location.reload();
                         return;
                     }
                     alert('Move failed: ' + (data && data.message ? data.message : 'Unknown error'));
                 } catch (e) {
                     alert('Move failed: ' + (e && e.message ? e.message : e));
                 } finally {
                     moveFinalBtn.disabled = false;
                     moveFinalBtn.textContent = originalText;
                 }
             });
         }

        // Expose helpers for view mode (physio_report_view.php)
        window.buildJointTable = buildJointTable;
        window.escapeHtml = escapeHtml;
        window.escapeAttr = escapeAttr;
    });
})();
</script>
