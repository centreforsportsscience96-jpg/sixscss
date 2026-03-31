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
?>
<script>
(function () {
    const SPECIAL_TESTS_BY_JOINT = <?php echo $specialTestsByJointJson; ?>;
    const SPECIAL_TESTS_BY_CONDITION = <?php echo $specialTestsByConditionJson; ?>;
    let specialTestsActiveTab = 'joint';
    var searchIndexCache = null;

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

    function getConditionCardSummary(cat) {
        if (cat.summary) return cat.summary;
        var s = SPECIAL_CONDITION_SUMMARIES[cat.category];
        if (s) return s;
        var st = getStructuresLine(cat);
        return st ? ('Structures involved: ' + st + '.') : 'Clinical tests and documentation for this condition.';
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

    function buildSearchIndex() {
        if (searchIndexCache) return searchIndexCache;
        searchIndexCache = [];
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
        walk(SPECIAL_TESTS_BY_JOINT, 'joint');
        walk(SPECIAL_TESTS_BY_CONDITION, 'condition');
        return searchIndexCache;
    }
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
            el.className = (specialTestsActiveTab === t.key ? active : idle);
            el.setAttribute('aria-selected', specialTestsActiveTab === t.key ? 'true' : 'false');
        });
    }

    function updateLibraryChrome() {
        var strip = document.getElementById('library-search-strip');
        var addBtn = document.getElementById('btn-add-selected-tests');
        var sub = document.getElementById('library-subtitle');
        if (currentLibraryType === 'exercises') {
            if (strip) strip.classList.remove('hidden');
            if (addBtn) addBtn.classList.add('hidden');
            if (sub) sub.textContent = 'Tap an exercise to add to treatment notes.';
            return;
        }
        if (strip) {
            strip.classList.toggle('hidden', specialTestsActiveTab !== 'search');
        }
        if (addBtn) {
            addBtn.classList.toggle('hidden', specialTestsActiveTab !== 'joint');
        }
        if (sub) {
            if (specialTestsActiveTab === 'joint') {
                sub.textContent = 'Expand a joint, tick tests, then add to the report.';
            } else if (specialTestsActiveTab === 'condition') {
                sub.textContent = 'Insert a full protocol or open details for a diagnosis.';
            } else {
                sub.textContent = 'Search across all tests and tap to add.';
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
            specialTestsActiveTab = 'joint';
            if (tabsWrap) tabsWrap.classList.remove('hidden');
            syncLibraryTabButtons();
            updateLibraryChrome();
            renderSpecialTestsBody();
        } else {
            title.textContent = 'Exercise Library';
            if (tabsWrap) tabsWrap.classList.add('hidden');
            updateLibraryChrome();
            renderExerciseLibrary();
        }
    };

    function libraryExerciseItemButton(item) {
        return '<button type="button" class="library-ex-item flex items-start justify-between gap-2 w-full text-left rounded-lg border border-slate-200 bg-white px-3 py-2.5 hover:bg-sky-50 transition-colors" data-item="' + escapeAttr(item) + '">' +
            '<span class="text-sm font-medium text-slate-700 leading-snug">' + escapeHtml(item) + '</span>' +
            '<i class="fas fa-plus text-sky-400 text-xs shrink-0 mt-0.5"></i></button>';
    }

    function renderExerciseLibrary() {
        var container = document.getElementById('library-content');
        if (!container) return;
        container.innerHTML = EXERCISES_LIBRARY.map(function (cat) {
            return '<div class="library-category mb-6">' +
                '<h3 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">' + escapeHtml(cat.category) + '</h3>' +
                '<div class="grid gap-2 sm:grid-cols-2">' + cat.items.map(libraryExerciseItemButton).join('') + '</div></div>';
        }).join('');
        container.querySelectorAll('.library-ex-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                selectLibraryItem(btn.getAttribute('data-item') || '');
            });
        });
    }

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

    function renderConditionCardsView(data) {
        var container = document.getElementById('library-content');
        if (!container) return;
        var parts = [];
        data.forEach(function (cat, idx) {
            if (cat.is_intro) {
                parts.push('<div class="mb-4 rounded-lg bg-teal-50 border border-teal-100 px-3 py-2.5 text-xs text-teal-900 leading-relaxed">' +
                    escapeHtml((cat.items && cat.items[0]) ? cat.items[0] : '') + '</div>');
                return;
            }
            var summary = getConditionCardSummary(cat);
            var structures = getStructuresLine(cat);
            var structuresHtml = structures
                ? '<p class="text-xs text-slate-600 mt-2"><span class="font-semibold text-slate-700">Structures:</span> ' + escapeHtml(structures) + '</p>'
                : '';
            var red = cat.red_flag === true || String(cat.category).indexOf('RED FLAG') !== -1;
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
                structuresHtml +
                '<div class="mt-3"><button type="button" class="st-view-details text-sm font-semibold text-sky-600 hover:text-sky-700 hover:underline">View details</button></div>' +
                '</div>' +
                '<button type="button" class="st-insert-protocol order-1 sm:order-2 shrink-0 self-start rounded-lg bg-sky-600 hover:bg-sky-500 text-white text-xs font-bold px-3 py-2 shadow-sm transition-colors" data-cidx="' + idx + '">Insert protocol</button>' +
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
                appendToSpecialTests('• ' + (btn.getAttribute('data-item') || ''));
            });
        });
    }

    function renderSpecialTestsBody() {
        if (specialTestsActiveTab === 'joint') {
            renderJointAccordionView(SPECIAL_TESTS_BY_JOINT);
        } else if (specialTestsActiveTab === 'condition') {
            renderConditionCardsView(SPECIAL_TESTS_BY_CONDITION);
        } else {
            renderSearchTabView();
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
        if (currentLibraryType === 'exercises') {
            var term = (document.getElementById('library-search').value || '').toLowerCase();
            document.querySelectorAll('.library-ex-item').forEach(function (item) {
                var text = (item.textContent || '').toLowerCase();
                item.classList.toggle('hidden', term && text.indexOf(term) === -1);
            });
            document.querySelectorAll('#library-content .library-category').forEach(function (cat) {
                var visible = cat.querySelectorAll('.library-ex-item:not(.hidden)').length > 0;
                cat.classList.toggle('hidden', !visible);
            });
            return;
        }
        if (currentLibraryType === 'specialTests' && specialTestsActiveTab === 'search') {
            filterSearchTab();
        }
    };

    function selectLibraryItem(item) {
        var targetId = currentLibraryType === 'specialTests' ? 'textarea-special-tests' : 'textarea-exercises';
        var textarea = document.getElementById(targetId);
        if (!textarea) return;
        var currentVal = textarea.value.trim();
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

        function switchSpecialTestsTab(tab) {
            if (currentLibraryType !== 'specialTests') return;
            specialTestsActiveTab = tab;
            var s = document.getElementById('library-search');
            if (s) s.value = '';
            syncLibraryTabButtons();
            renderSpecialTestsBody();
            if (tab === 'search' && s) {
                setTimeout(function () { s.focus(); }, 50);
            }
        }
        var tabJoint = document.getElementById('library-tab-joint');
        var tabCondition = document.getElementById('library-tab-condition');
        var tabSearch = document.getElementById('library-tab-search');
        if (tabJoint) tabJoint.addEventListener('click', function () { switchSpecialTestsTab('joint'); });
        if (tabCondition) tabCondition.addEventListener('click', function () { switchSpecialTestsTab('condition'); });
        if (tabSearch) tabSearch.addEventListener('click', function () { switchSpecialTestsTab('search'); });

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
                appendToSpecialTests(block);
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
                var cat = SPECIAL_TESTS_BY_CONDITION[idx];
                if (cat && !cat.is_intro) {
                    appendToSpecialTests(formatConditionProtocol(cat));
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

        const form = document.getElementById('physio-clinical-form');
        if (form) {
            form.addEventListener('submit', function () {
                buildPhysioSoapPayload();
            });
        }
    });
})();
</script>
