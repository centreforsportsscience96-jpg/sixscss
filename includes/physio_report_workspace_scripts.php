<script>
(function () {
    const SPECIAL_TESTS_LIBRARY = [
        { category: 'Shoulder', items: ['Hawkins-Kennedy Test', 'Neers Test', "Speed's Test", 'Empty Can Test', 'Apprehension Test'] },
        { category: 'Knee', items: ['Lachman Test', 'Anterior Drawer Test', 'McMurray Test', 'Valgus Stress Test', "Apley's Compression"] },
        { category: 'Cervical Spine', items: ["Spurling's Test", 'Distraction Test', "Jackson's Compression"] },
        { category: 'Ankle', items: ['Talar Tilt Test', 'Thompson Test', 'Squeeze Test'] },
        { category: 'Hip', items: ['Faber Test', 'Thomas Test', 'Trendelenburg Sign', "Ober's Test"] }
    ];
    const EXERCISES_LIBRARY = [
        { category: 'Mobility', items: ['Cat-Camel', 'Dynamic Thoracic Extension', '90/90 Hip Switches', 'Ankle Dorsiflexion PNF'] },
        { category: 'Strength', items: ['Goblet Squats', 'Deadlifts', 'Single Leg Press', 'Isometric Shoulder Rotation'] },
        { category: 'Stability', items: ['Plank with Shoulder Taps', 'Bird-Dog', 'Dead-Bug', 'Pallof Press'] },
        { category: 'Plyometrics', items: ['Box Jumps', 'Single Leg Hops', 'Drop Jumps'] }
    ];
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
        sec.querySelectorAll('input, select, textarea').forEach(function (el) {
            if (el.type === 'button' || el.type === 'submit') return;
            if (el.closest('#library-modal')) return;
            if (el.type === 'checkbox') {
                if (el.checked) out.push((el.closest('label') && el.closest('label').innerText) ? el.closest('label').innerText.trim() : 'checked');
            } else if (el.type === 'range') {
                // Do not treat untouched default slider value as filled data.
                const def = (el.defaultValue !== undefined && el.defaultValue !== null) ? String(el.defaultValue) : '';
                if (String(el.value) !== def) {
                    out.push('VAS: ' + el.value + '/10');
                }
            } else if (el.value && String(el.value).trim()) {
                out.push(String(el.value).trim());
            }
        });
        return out.join('\n');
    }

    function serializePhysioReportJson() {
        const root = document.getElementById('physio-report-root');
        if (!root) return '';
        const fields = root.querySelectorAll('input, select, textarea');
        const payload = {};
        fields.forEach(function (el, idx) {
            if (el.closest('#library-modal')) return;
            const key = 'f_' + idx;
            if (el.type === 'checkbox') payload[key] = el.checked ? '1' : '0';
            else payload[key] = el.value || '';
        });
        return JSON.stringify(payload);
    }

    function buildPhysioSoapPayload() {
        const jsonField = document.getElementById('physio-report-json-field');
        if (jsonField) jsonField.value = serializePhysioReportJson();

        const sSubj = collectSectionText('section-subjective');
        const complaints = [];
        document.querySelectorAll('#chief-complaints-container input[type="text"]').forEach(function (inp) {
            if (inp.value.trim()) complaints.push(inp.value.trim());
        });
        const sPain = collectSectionText('section-pain');
        const sMed = collectSectionText('section-medical');
        const athleteLine = [];
        const an = document.getElementById('physio-athlete-name');
        const aid = document.getElementById('physio-athlete-id');
        const dob = document.getElementById('physio-dob');
        const rpt = document.getElementById('report-date-input');
        if (an && an.value.trim()) athleteLine.push('Athlete: ' + an.value.trim());
        if (aid && String(aid.value).trim()) athleteLine.push('ID: ' + String(aid.value).trim());
        if (dob && dob.value) athleteLine.push('DOB: ' + dob.value);
        if (rpt && rpt.value) athleteLine.push('Report date: ' + rpt.value);

        document.getElementById('soap-hidden-subjective').value = [
            athleteLine.join(' | '),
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
        const clr = document.getElementById('clearanceStatus');
        if (clr) {
            assess = (assess ? assess + '\n' : '') + 'Clearance status: ' + clr.value;
        }
        document.getElementById('soap-hidden-assessment').value = assess;

        const sig = document.getElementById('physio-specialist-name');
        const sigLine = sig && sig.value.trim() ? 'Specialist: ' + sig.value.trim() : '';
        document.getElementById('soap-hidden-plan').value = [
            collectSectionText('section-management'),
            sigLine
        ].filter(Boolean).join('\n---\n');
    }

    window.openLibrary = function (type) {
        currentLibraryType = type;
        const modal = document.getElementById('library-modal');
        const title = document.getElementById('library-title');
        const search = document.getElementById('library-search');
        if (!modal || !title) return;
        if (search) search.value = '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (type === 'specialTests') {
            title.textContent = 'Special Tests Library';
            renderLibraryContent(SPECIAL_TESTS_LIBRARY);
        } else {
            title.textContent = 'Exercise Library';
            renderLibraryContent(EXERCISES_LIBRARY);
        }
    };

    function renderLibraryContent(data) {
        const container = document.getElementById('library-content');
        if (!container) return;
        container.innerHTML = data.map(function (cat) {
            return '<div class="library-category">' +
                '<h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">' + escapeHtml(cat.category) + '</h3>' +
                '<div class="grid gap-2 sm:grid-cols-2">' +
                cat.items.map(function (item) {
                    return '<button type="button" class="library-item w-full text-left" data-item="' + escapeAttr(item) + '">' +
                        '<span class="text-sm font-medium text-slate-700">' + escapeHtml(item) + '</span>' +
                        '<i class="fas fa-plus text-sky-400 group-hover:text-sky-600 text-xs"></i></button>';
                }).join('') +
                '</div></div>';
        }).join('');
        container.querySelectorAll('.library-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                selectLibraryItem(btn.getAttribute('data-item') || '');
            });
        });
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
        const term = (document.getElementById('library-search').value || '').toLowerCase();
        document.querySelectorAll('.library-item').forEach(function (item) {
            const text = (item.textContent || '').toLowerCase();
            item.classList.toggle('hidden', !text.includes(term));
        });
        document.querySelectorAll('.library-category').forEach(function (cat) {
            const visible = cat.querySelectorAll('.library-item:not(.hidden)').length > 0;
            cat.classList.toggle('hidden', !visible);
        });
    };

    function selectLibraryItem(item) {
        const targetId = currentLibraryType === 'specialTests' ? 'textarea-special-tests' : 'textarea-exercises';
        const textarea = document.getElementById(targetId);
        if (!textarea) return;
        const currentVal = textarea.value.trim();
        textarea.value = currentVal ? (currentVal + '\n• ' + item) : ('• ' + item);
    }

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
        let html = '<div class="relative rounded-lg border border-slate-200 bg-white p-4 shadow-sm animate-fade-in">' +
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

        const form = document.getElementById('physio-clinical-form');
        if (form) {
            form.addEventListener('submit', function () {
                buildPhysioSoapPayload();
            });
        }
    });
})();
</script>
