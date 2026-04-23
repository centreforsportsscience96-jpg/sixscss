<?php
declare(strict_types=1);
/** Included after Chart.js; expects DOM with #snc-assessment-root */
?>
<script>
    (function () {
        const root = document.getElementById('snc-assessment-root');
        if (!root) return;

        function syncSncSectionToggles() {
            document.querySelectorAll('.snc-section-toggle').forEach(function (cb) {
                const targetId = cb.getAttribute('data-target');
                const section = targetId ? document.getElementById(targetId) : null;
                if (!section) return;
                cb.checked = !section.classList.contains('hidden');
            });
        }
        document.querySelectorAll('.snc-section-toggle').forEach(function (cb) {
            cb.addEventListener('change', function () {
                const targetId = cb.getAttribute('data-target');
                const section = targetId ? document.getElementById(targetId) : null;
                if (!section) return;
                section.classList.toggle('hidden', !cb.checked);
                if (cb.checked) section.classList.add('animate-fade-in');
            });
        });
        function applyDefaultSncVisibility() {
            document.querySelectorAll('.snc-section-toggle').forEach(function (cb) {
                const targetId = cb.getAttribute('data-target');
                const section = targetId ? document.getElementById(targetId) : null;
                if (!section) return;
                cb.checked = false;
                section.classList.add('hidden');
            });
        }
        const sncOtherToggle = document.getElementById('snc-other-toggle');
        const sncOtherWrap = document.getElementById('snc-other-wrap');
        function syncSncOther() {
            if (!sncOtherWrap || !sncOtherToggle) return;
            sncOtherWrap.classList.toggle('hidden', !sncOtherToggle.checked);
        }
        if (sncOtherToggle) sncOtherToggle.addEventListener('change', syncSncOther);
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.remove-trigger');
            if (btn && !btn.hasAttribute('disabled')) {
                const targetId = btn.getAttribute('data-target');
                const section = document.getElementById(targetId);
                if (section) section.classList.add('hidden');
                syncSncSectionToggles();
            }
            const exDel = e.target.closest('.snc-ex-del');
            if (exDel && !exDel.hasAttribute('disabled')) {
                const tr = exDel.closest('tr');
                const tb = document.getElementById('exercise-tbody');
                if (tr && tb && tb.rows.length > 1) tr.remove();
            }
        });

        const reportDateInput = document.getElementById('snc-report-date');
        if (reportDateInput && !String(reportDateInput.value || '').trim()) {
            reportDateInput.value = new Date().toISOString().split('T')[0];
        }

        ['wellness-sleep-quality', 'wellness-stress-level', 'wellness-soreness'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el && !String(el.value || '').trim()) el.value = '5';
        });

        const durInput = document.getElementById('snc-duration-mins');
        const rpeInput = document.getElementById('snc-session-rpe');
        const loadInput = document.getElementById('snc-session-load');
        function updateSessionLoadSummary() {
            const d = parseInt(durInput && durInput.value, 10) || 0;
            const r = parseInt(rpeInput && rpeInput.value, 10) || 0;
            if (loadInput) loadInput.value = d > 0 && r > 0 ? String(d * r) : '';
        }
        if (durInput) durInput.addEventListener('input', updateSessionLoadSummary);
        if (rpeInput) rpeInput.addEventListener('input', updateSessionLoadSummary);

        const skillDuration = document.getElementById('skill-duration');
        const scDuration = document.getElementById('sc-duration');
        const scRPE = document.getElementById('sc-rpe');
        const acuteInput = document.getElementById('acute-workload');
        const chronicInput = document.getElementById('chronic-workload');

        function syncDurationFromTrainingHours() {
            if (!durInput || durInput.dataset.userEdited === '1') return;
            const s = parseFloat(skillDuration && skillDuration.value) || 0;
            const sc = parseFloat(scDuration && scDuration.value) || 0;
            const totalH = s + sc;
            const mins = Math.round(totalH * 60);
            if (mins >= 1 && mins <= 360) durInput.value = String(mins);
            updateSessionLoadSummary();
        }
        if (durInput) {
            durInput.addEventListener('input', function () { durInput.dataset.userEdited = '1'; updateSessionLoadSummary(); });
        }
        [skillDuration, scDuration].forEach(function (inp) {
            if (inp) inp.addEventListener('input', syncDurationFromTrainingHours);
        });

        let wellnessChart = null;
        const chartEl = document.getElementById('wellnessChart');
        if (chartEl && typeof Chart !== 'undefined') {
            const ctx = chartEl.getContext('2d');
            wellnessChart = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: ['Sleep Duration', 'Sleep Quality', 'Stress', 'Soreness'],
                    datasets: [{
                        data: [0, 0, 0, 0],
                        backgroundColor: ['#60a5fa', '#34d399', '#fbbf24', '#f87171'],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom' } }
                }
            });
        }

        function updateWellnessChart() {
            if (!wellnessChart) return;
            const sd = parseFloat(document.getElementById('wellness-sleep-duration') && document.getElementById('wellness-sleep-duration').value) || 0;
            const sq = parseFloat(document.getElementById('wellness-sleep-quality') && document.getElementById('wellness-sleep-quality').value) || 0;
            const sl = parseFloat(document.getElementById('wellness-stress-level') && document.getElementById('wellness-stress-level').value) || 0;
            const ms = parseFloat(document.getElementById('wellness-soreness') && document.getElementById('wellness-soreness').value) || 0;
            wellnessChart.data.datasets[0].data = [sd, sq, sl, ms];
            wellnessChart.update();
        }

        document.querySelectorAll('.wellness-trigger').forEach(function (inp) {
            inp.addEventListener('input', updateWellnessChart);
        });
        updateWellnessChart();

        function clampExerciseReps(raw) {
            const n = parseInt(String(raw).replace(/[^0-9\-]/g, ''), 10);
            if (Number.isNaN(n)) {
                return '';
            }
            return String(Math.min(Math.max(n, 0), 30));
        }

        document.addEventListener('input', function (e) {
            const repsInput = e.target && e.target.closest('input[name="exercise_reps[]"]');
            if (!repsInput) return;
            repsInput.value = clampExerciseReps(repsInput.value);
        });

        function updateCalculations() {
            const s = parseFloat(skillDuration && skillDuration.value) || 0;
            const sc = parseFloat(scDuration && scDuration.value) || 0;
            const total = s + sc;
            const display = document.getElementById('total-duration-display');
            if (display) display.value = total.toFixed(2);

            const rpe = parseFloat(scRPE && scRPE.value) || 0;
            const dailyLoad = total * rpe;
            const dailyDisplay = document.getElementById('daily-workload-display');
            if (dailyDisplay) dailyDisplay.textContent = dailyLoad.toFixed(2);

            const a = parseFloat(acuteInput && acuteInput.value) || 0;
            const c = parseFloat(chronicInput && chronicInput.value) || 0;
            const ratioDisplay = document.getElementById('acwr-ratio');
            if (ratioDisplay) ratioDisplay.textContent = c > 0 ? (a / c).toFixed(2) : '0.00';
        }

        [skillDuration, scDuration, scRPE, acuteInput, chronicInput].forEach(function (inp) {
            if (inp) inp.addEventListener('input', updateCalculations);
        });
        updateCalculations();

        const fileUpload = document.getElementById('file-upload');
        const pdfLabel = document.getElementById('snc-pdf-label');
        if (fileUpload && pdfLabel) {
            fileUpload.addEventListener('change', function () {
                const f = fileUpload.files && fileUpload.files[0];
                pdfLabel.textContent = f ? f.name : 'No PDF uploaded';
                pdfLabel.classList.toggle('italic', !f);
            });
        }

        document.getElementById('add-match-btn') && document.getElementById('add-match-btn').addEventListener('click', function () {
            const matchList = document.getElementById('match-list');
            const emptyMsg = document.getElementById('empty-match-msg');
            if (!matchList || !emptyMsg) return;
            const count = matchList.children.length + 1;
            emptyMsg.style.display = 'none';
            const div = document.createElement('div');
            div.className = 'flex items-center gap-3 animate-fade-in';
            div.innerHTML = '<div class="flex-1"><label class="text-[10px] text-slate-400 font-bold uppercase block mb-1">Match Date ' + count + '</label><input type="date" name="match_date[]" class="input-base mt-0"></div>' +
                '<button type="button" class="mt-5 text-red-400 hover:text-red-600 p-2 snc-match-del"><i class="fas fa-trash"></i></button>';
            matchList.appendChild(div);
            div.querySelector('.snc-match-del').addEventListener('click', function () {
                div.remove();
                if (matchList.children.length === 0) emptyMsg.style.display = 'block';
            });
        });

        document.getElementById('add-exercise-btn') && document.getElementById('add-exercise-btn').addEventListener('click', function () {
            const tb = document.getElementById('exercise-tbody');
            if (!tb) return;
            const tr = document.createElement('tr');
            tr.innerHTML = '<td class="px-4 py-2"><input type="text" name="exercise_name[]" class="input-base mt-0 py-1.5" placeholder="Exercise"></td>' +
                '<td class="px-4 py-2"><input type="number" name="exercise_sets[]" class="input-base mt-0 py-1.5" placeholder="0"></td>' +
                '<td class="px-4 py-2"><input type="text" name="exercise_reps[]" class="input-base mt-0 py-1.5 snc-reps-input" placeholder="0" inputmode="numeric" pattern="[0-9]*" maxlength="2" data-max-reps="30"></td>' +
                '<td class="px-4 py-2"><input type="text" name="exercise_load[]" class="input-base mt-0 py-1.5" placeholder="0"></td>' +
                '<td class="px-4 py-2"><input type="number" name="exercise_rest[]" class="input-base mt-0 py-1.5" placeholder="0"></td>' +
                '<td class="px-4 py-2 text-center"><button type="button" class="snc-ex-del text-red-500 hover:text-red-700 p-1"><i class="fas fa-trash"></i></button></td>';
            tb.appendChild(tr);
        });

        window.collectSncAssessmentPayload = function () {
            const data = {};
            root.querySelectorAll('input, select, textarea').forEach(function (el) {
                if (el.id === 'snc-report-payload-field') return;
                const nm = el.name;
                if (!nm) return;
                if (el.type === 'file') {
                    data.pdf_filename = (el.files && el.files[0] && el.files[0].name) || data.pdf_filename || '';
                    return;
                }
                if (el.type === 'checkbox') {
                    data[nm] = el.checked ? '1' : '0';
                    return;
                }
                if (nm.slice(-2) === '[]') {
                    const k = nm.slice(0, -2);
                    if (!data[k]) data[k] = [];
                    const value = nm === 'exercise_reps[]' ? clampExerciseReps(el.value) : el.value;
                    data[k].push(value);
                } else {
                    data[nm] = el.value;
                }
            });
            data._hidden_sections = [].slice.call(root.querySelectorAll('#sections-container > .hidden[id^="section-"]')).map(function (e) { return e.id; });
            return data;
        };

        window.applySncAssessmentPayload = function (data) {
            if (!data || typeof data !== 'object') return;
            const hidden = data._hidden_sections;
            if (Array.isArray(hidden)) {
                hidden.forEach(function (id) {
                    const sec = document.getElementById(id);
                    if (sec) sec.classList.add('hidden');
                });
            }
            syncSncSectionToggles();

            const matchList = document.getElementById('match-list');
            const emptyMsg = document.getElementById('empty-match-msg');
            if (matchList && Array.isArray(data.match_date) && data.match_date.length) {
                if (emptyMsg) emptyMsg.style.display = 'none';
                matchList.innerHTML = '';
                data.match_date.forEach(function (d, idx) {
                    const div = document.createElement('div');
                    div.className = 'flex items-center gap-3';
                    div.innerHTML = '<div class="flex-1"><label class="text-[10px] text-slate-400 font-bold uppercase block mb-1">Match Date ' + (idx + 1) + '</label><input type="date" name="match_date[]" class="input-base mt-0" value="' + String(d).replace(/"/g, '&quot;') + '"></div>' +
                        '<button type="button" class="mt-5 text-red-400 hover:text-red-600 p-2 snc-match-del"><i class="fas fa-trash"></i></button>';
                    matchList.appendChild(div);
                    div.querySelector('.snc-match-del').addEventListener('click', function () {
                        div.remove();
                        if (matchList.children.length === 0 && emptyMsg) emptyMsg.style.display = 'block';
                    });
                });
            }

            const tb = document.getElementById('exercise-tbody');
            if (tb && Array.isArray(data.exercise_name)) {
                const n = data.exercise_name.length;
                tb.innerHTML = '';
                for (let i = 0; i < n; i++) {
                    const tr = document.createElement('tr');
                    const en = (data.exercise_name[i] || '').replace(/"/g, '&quot;');
                    const es = (data.exercise_sets && data.exercise_sets[i]) || '';
                    const er = clampExerciseReps((data.exercise_reps && data.exercise_reps[i]) || '');
                    const el = (data.exercise_load && data.exercise_load[i]) || '';
                    const erx = (data.exercise_rest && data.exercise_rest[i]) || '';
                    tr.innerHTML = '<td class="px-4 py-2"><input type="text" name="exercise_name[]" class="input-base mt-0 py-1.5" value="' + en + '"></td>' +
                        '<td class="px-4 py-2"><input type="number" name="exercise_sets[]" class="input-base mt-0 py-1.5" value="' + es + '"></td>' +
                        '<td class="px-4 py-2"><input type="text" name="exercise_reps[]" class="input-base mt-0 py-1.5 snc-reps-input" inputmode="numeric" pattern="[0-9]*" maxlength="2" data-max-reps="30" value="' + er + '"></td>' +
                        '<td class="px-4 py-2"><input type="text" name="exercise_load[]" class="input-base mt-0 py-1.5" value="' + String(el).replace(/"/g, '&quot;') + '"></td>' +
                        '<td class="px-4 py-2"><input type="number" name="exercise_rest[]" class="input-base mt-0 py-1.5" value="' + erx + '"></td>' +
                        '<td class="px-4 py-2 text-center"><button type="button" class="snc-ex-del text-red-500 hover:text-red-700 p-1"><i class="fas fa-trash"></i></button></td>';
                    tb.appendChild(tr);
                }
                if (n === 0) {
                    document.getElementById('add-exercise-btn') && document.getElementById('add-exercise-btn').click();
                }
            }

            root.querySelectorAll('input, select, textarea').forEach(function (el) {
                const k = el.name;
                if (!k || k.indexOf('[]') !== -1) return;
                if (el.id === 'snc-report-payload-field') return;
                if (!(k in data)) return;
                const val = data[k];
                if (val === undefined || val === null || Array.isArray(val)) return;
                if (el.type === 'checkbox') el.checked = String(val) === '1';
                else el.value = String(val);
            });

            if (data.pdf_filename && pdfLabel) {
                pdfLabel.textContent = data.pdf_filename;
                pdfLabel.classList.remove('italic');
            }
            updateWellnessChart();
            updateCalculations();
            updateSessionLoadSummary();
        };
        const btnImport = document.getElementById('btn-import-previous-snc');
        if (btnImport) {
            btnImport.addEventListener('click', function () {
                const athleteIdInput = document.querySelector('input[name="registration_id"]');
                if (!athleteIdInput || !athleteIdInput.value) {
                    alert('No valid athlete ID found.');
                    return;
                }

                const originalText = btnImport.innerHTML;
                btnImport.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i> Importing...';
                btnImport.disabled = true;

                fetch('ajax_get_previous_snc_session.php?athlete_id=' + athleteIdInput.value)
                    .then(r => r.json())
                    .then(res => {
                        btnImport.innerHTML = originalText;
                        btnImport.disabled = false;

                        if (!res.ok) {
                            alert(res.message || 'Failed to fetch previous session data.');
                            return;
                        }

                        if (res.data && res.data._nativeMap && window.applySncAssessmentPayload) {
                            window.applySncAssessmentPayload(res.data._nativeMap);

                            const alertBox = document.getElementById('sncAlert');
                            if (alertBox) {
                                alertBox.className = 'mb-4 rounded-xl border px-4 py-3 text-sm bg-emerald-50 border-emerald-200 text-emerald-800';
                                alertBox.innerHTML = '<i class="fas fa-check-circle mr-2"></i> Previous session data imported successfully (Report #' + res.data['Report Number'] + ').';
                                alertBox.classList.remove('hidden');
                                setTimeout(() => alertBox.classList.add('hidden'), 5000);
                            }
                        }
                    })
                    .catch(e => {
                        btnImport.innerHTML = originalText;
                        btnImport.disabled = false;
                        console.error('Import Error:', e);
                        alert('Network error while importing.');
                    });
            });
        }

        // Delete functionality
        document.addEventListener('click', function (e) {
            const btnDelete = e.target.closest('.btn-delete-snc-history');
            if (!btnDelete) return;

            const reportId = btnDelete.getAttribute('data-id');
            if (!reportId || !confirm('Are you sure you want to delete this report? This cannot be undone.')) return;

            const originalHtml = btnDelete.innerHTML;
            btnDelete.innerHTML = '<i class="fas fa-spinner fa-spin text-[10px]"></i>';
            btnDelete.disabled = true;

            fetch('ajax_delete_snc_report.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ report_id: reportId })
            })
                .then(r => r.json())
                .then(res => {
                    if (!res.ok) {
                        alert(res.message || 'Failed to delete report.');
                        btnDelete.innerHTML = originalHtml;
                        btnDelete.disabled = false;
                        return;
                    }

                    const article = btnDelete.closest('article[data-snc-history-id]');
                    if (article) {
                        article.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                        article.style.opacity = '0';
                        article.style.transform = 'scale(0.95)';
                        setTimeout(() => {
                            article.remove();
                            const countBadge = document.getElementById('snc-session-count');
                            if (countBadge) {
                                const m = countBadge.textContent.match(/\d+/);
                                if (m) {
                                    const newCount = Math.max(0, parseInt(m[0], 10) - 1);
                                    countBadge.innerHTML = newCount + ' Sessions';
                                }
                            }
                        }, 300);
                    }
                })
                .catch(e => {
                    console.error('Delete Error:', e);
                    alert('Network error while deleting.');
                    btnDelete.innerHTML = originalHtml;
                    btnDelete.disabled = false;
                });
        });

        applyDefaultSncVisibility();
        syncSncSectionToggles();
        syncSncOther();
    })();
</script>