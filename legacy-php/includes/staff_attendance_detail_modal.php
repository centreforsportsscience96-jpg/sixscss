<div id="attendanceDetailModal" class="fixed inset-0 z-[80] hidden" aria-modal="true" role="dialog">
    <div class="absolute inset-0 bg-black/60" id="attendanceDetailBackdrop"></div>
    <div class="relative z-10 min-h-full flex items-center justify-center p-4">
        <div class="w-full max-w-3xl rounded-2xl border border-slate-200 bg-white shadow-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 id="attendanceDetailTitle" class="text-lg font-black text-slate-900">Attendance details</h3>
                    <p id="attendanceDetailSub" class="text-xs text-slate-500 mt-1"></p>
                </div>
                <button type="button" id="attendanceDetailCloseX" class="text-slate-500 hover:text-slate-900">✕</button>
            </div>
            <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between gap-3">
                <button type="button" id="attendancePrevDayBtn" class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">← Previous day</button>
                <div id="attendanceDetailDateLabel" class="text-sm font-bold text-slate-700"></div>
                <button type="button" id="attendanceNextDayBtn" class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">Next day →</button>
            </div>
            <div class="p-5 space-y-4 max-h-[72vh] overflow-y-auto">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500 font-bold">Presence duration</p>
                        <p id="attendancePresenceLabel" class="text-lg font-black text-slate-900 mt-1">—</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 md:col-span-2">
                        <p class="text-[10px] uppercase tracking-wider text-slate-500 font-bold">Current month summary</p>
                        <p id="attendanceMonthSummary" class="text-sm font-bold text-slate-800 mt-1">—</p>
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-slate-500 font-bold">Leave / absence status</p>
                    <p id="attendanceLeaveStatus" class="text-sm font-semibold text-slate-800 mt-1">—</p>
                </div>
                <div id="updateAttendanceStatusBlock" class="rounded-xl border border-slate-200 p-3 bg-slate-50/50 flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div>
                        <p class="text-[10px] uppercase tracking-wider text-slate-500 font-bold">Update Attendance Status</p>
                        <p class="text-[11px] text-slate-400 mt-0.5">Change presence status for this day</p>
                    </div>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-center gap-2">
                            <select id="attendanceStatusSelect" class="rounded-lg border border-slate-200 text-xs font-bold text-slate-700 bg-white px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all">
                                <option value="Present">Present</option>
                                <option value="Absent">Absent</option>
                                <option value="On Leave">On Leave</option>
                            </select>
                            <button type="button" id="btnUpdateAttendanceStatus" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold shadow-sm hover:shadow transition-all flex items-center gap-2">
                                Update
                            </button>
                        </div>
                        <div id="attendanceTimeInputs" class="flex items-center gap-2 hidden">
                            <label class="text-[11px] font-bold text-slate-500 flex items-center">In
                                <input type="time" id="attendanceStartTime" class="ml-1 rounded-lg border border-slate-200 text-xs font-bold text-slate-700 bg-white px-2 py-1 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                            </label>
                            <label class="text-[11px] font-bold text-slate-500 flex items-center">Out
                                <input type="time" id="attendanceEndTime" class="ml-1 rounded-lg border border-slate-200 text-xs font-bold text-slate-700 bg-white px-2 py-1 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                            </label>
                        </div>
                    </div>
                </div>
                <div class="rounded-xl border border-slate-200 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-slate-500 font-bold mb-2">Full punch log (chronological)</p>
                    <div id="attendanceTimelineWrap" class="space-y-2 text-sm"></div>
                </div>
                <div class="rounded-xl border border-slate-200 p-3">
                    <p class="text-[10px] uppercase tracking-wider text-slate-500 font-bold mb-2">Today's assigned sessions (specialist)</p>
                    <div id="attendanceSessionsWrap" class="space-y-2 text-sm"></div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function() {
    var modal = document.getElementById('attendanceDetailModal');
    var backdrop = document.getElementById('attendanceDetailBackdrop');
    var closeX = document.getElementById('attendanceDetailCloseX');
    var prevBtn = document.getElementById('attendancePrevDayBtn');
    var nextBtn = document.getElementById('attendanceNextDayBtn');
    var titleEl = document.getElementById('attendanceDetailTitle');
    var subEl = document.getElementById('attendanceDetailSub');
    var dateLabelEl = document.getElementById('attendanceDetailDateLabel');
    var presenceEl = document.getElementById('attendancePresenceLabel');
    var monthEl = document.getElementById('attendanceMonthSummary');
    var leaveEl = document.getElementById('attendanceLeaveStatus');
    var timelineWrap = document.getElementById('attendanceTimelineWrap');
    var sessionsWrap = document.getElementById('attendanceSessionsWrap');
    var statusSelectEl = document.getElementById('attendanceStatusSelect');
    var updateBtnEl = document.getElementById('btnUpdateAttendanceStatus');
    var timeInputsEl = document.getElementById('attendanceTimeInputs');
    var startTimeEl = document.getElementById('attendanceStartTime');
    var endTimeEl = document.getElementById('attendanceEndTime');
    var state = { userId: 0, date: '' };

    function hhmm(ts) {
        if (!ts) return '';
        var m = String(ts).replace('T', ' ').match(/(\d{2}):(\d{2})/);
        return m ? (m[1] + ':' + m[2]) : '';
    }
    function syncTimeVisibility() {
        if (!timeInputsEl) return;
        timeInputsEl.classList.toggle('hidden', statusSelectEl.value !== 'Present');
    }

    function shiftDate(ymd, delta) {
        var d = new Date(ymd + 'T00:00:00');
        if (isNaN(d.getTime())) return ymd;
        d.setDate(d.getDate() + delta);
        var y = d.getFullYear();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var da = String(d.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + da;
    }
    function esc(s) {
        return String(s || '').replace(/[&<>"']/g, function(ch) {
            return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[ch];
        });
    }
    function closeModal() {
        if (modal) modal.classList.add('hidden');
    }
    function openModal() {
        if (modal) modal.classList.remove('hidden');
    }
    function renderData(d) {
        titleEl.textContent = 'Attendance details — ' + (d.staff && d.staff.name ? d.staff.name : 'Staff');
        subEl.textContent = (d.staff && d.staff.role ? d.staff.role : '') + ' · User #' + (d.staff && d.staff.user_id ? d.staff.user_id : '');
        dateLabelEl.textContent = d.date || '';
        presenceEl.textContent = d.presence_label || '0h 0m';
        var ms = d.month_summary || {};
        monthEl.textContent = 'Present: ' + (ms.present || 0) + ' days | Absent: ' + (ms.absent || 0) + ' days | On Leave: ' + (ms.on_leave || 0) + ' days';
        leaveEl.textContent = d.leave_status || '—';
        var updateBlock = document.getElementById('updateAttendanceStatusBlock');
        if (updateBlock) {
            if (d.show_update_controls) {
                updateBlock.classList.remove('hidden');
            } else {
                updateBlock.classList.add('hidden');
            }
        }
        if (statusSelectEl && d.current_status) {
            statusSelectEl.value = d.current_status;
        }
        if (startTimeEl) startTimeEl.value = hhmm(d.current_start_ts) || '09:00';
        if (endTimeEl) endTimeEl.value = hhmm(d.current_end_ts);
        syncTimeVisibility();

        var tl = Array.isArray(d.timeline) ? d.timeline : [];
        if (!tl.length) {
            timelineWrap.innerHTML = '<p class="text-slate-500 text-xs">No punch records for this date.</p>';
        } else {
            timelineWrap.innerHTML = tl.map(function(r) {
                var ts = r.timestamp ? String(r.timestamp).replace('T', ' ') : '—';
                var dev = r.device_tag ? ('<span class="ml-2 px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">' + esc(r.device_tag) + '</span>') : '';
                var locName = r.location_name ? ('<div class="text-[11px] font-bold text-emerald-700 mt-1">' + esc(r.location_name) + '</div>') : '';
                var geoBadge = r.is_verified === 1 ? '<span class="ml-2 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">Verified</span>' : (r.lat !== null && r.lng !== null ? '<span class="ml-2 px-2 py-0.5 rounded bg-red-50 text-red-700 text-[10px] font-bold">Outside geofence</span>' : '');
                return '<div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-2">' +
                    '<div><span class="font-bold text-slate-800">' + esc(r.kind || '-') + '</span> <span class="text-slate-700">' + esc(ts) + '</span>' + dev + geoBadge + locName + '</div>' +
                    '<div class="text-right text-xs text-slate-500">' + esc(r.location || '') + '</div>' +
                '</div>';
            }).join('');
        }

        var sessions = Array.isArray(d.sessions) ? d.sessions : [];
        if (!sessions.length) {
            sessionsWrap.innerHTML = '<p class="text-slate-500 text-xs">No assigned sessions for this date.</p>';
        } else {
            sessionsWrap.innerHTML = sessions.map(function(s) {
                return '<div class="border-b border-slate-100 pb-2">' +
                    '<p class="font-semibold text-slate-800">' + esc(s.athlete || 'Athlete') + '</p>' +
                    '<p class="text-xs text-slate-500">' + esc((s.start || '').replace('T', ' ')) + ' → ' + esc((s.end || '').replace('T', ' ')) + ' · ' + esc(s.status || '') + '</p>' +
                '</div>';
            }).join('');
        }
    }
    function loadDetail() {
        if (!state.userId || !state.date) return;
        fetch('api_staff_attendance_detail.php?user_id=' + encodeURIComponent(state.userId) + '&date=' + encodeURIComponent(state.date), { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d || !d.ok) {
                    alert((d && d.message) ? d.message : 'Could not load attendance detail.');
                    return;
                }
                renderData(d);
                openModal();
            })
            .catch(function() { alert('Failed to load attendance detail.'); });
    }

    document.addEventListener('click', function(e) {
        var tr = e.target.closest('tr[data-attendance-user][data-attendance-date]');
        if (!tr) return;
        if (e.target.closest('button, a, input, select, textarea, form')) return;
        state.userId = parseInt(tr.getAttribute('data-attendance-user'), 10) || 0;
        state.date = tr.getAttribute('data-attendance-date') || '';
        if (!state.userId || !state.date) return;
        loadDetail();
    });
    if (backdrop) backdrop.addEventListener('click', closeModal);
    if (closeX) closeX.addEventListener('click', closeModal);
    if (statusSelectEl) statusSelectEl.addEventListener('change', syncTimeVisibility);
    if (prevBtn) prevBtn.addEventListener('click', function() { state.date = shiftDate(state.date, -1); loadDetail(); });
    if (nextBtn) nextBtn.addEventListener('click', function() { state.date = shiftDate(state.date, 1); loadDetail(); });

    if (updateBtnEl) {
        updateBtnEl.addEventListener('click', function() {
            if (!state.userId || !state.date) return;
            var selectedStatus = statusSelectEl.value;
            var startVal = startTimeEl ? startTimeEl.value : '';
            var endVal = endTimeEl ? endTimeEl.value : '';
            if (selectedStatus === 'Present' && startVal && endVal && endVal <= startVal) {
                alert('Check-out time must be after check-in time.');
                return;
            }
            var confirmMsg = 'Are you sure you want to change this staff member\'s attendance to ' + selectedStatus +
                (selectedStatus === 'Present' && startVal ? ' (in ' + startVal + (endVal ? ', out ' + endVal : '') + ')' : '') +
                ' for ' + state.date + '?';
            if (!confirm(confirmMsg)) {
                return;
            }
            updateBtnEl.disabled = true;
            updateBtnEl.textContent = 'Updating...';

            var fd = new FormData();
            fd.append('user_id', state.userId);
            fd.append('date', state.date);
            fd.append('status', selectedStatus);
            if (selectedStatus === 'Present') {
                fd.append('start_time', startVal);
                fd.append('end_time', endVal);
            }

            fetch('save_it_staff_attendance.php', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            })
            .then(function(r) { return r.json(); })
            .then(function(res) {
                if (res.ok) {
                    alert(res.message || 'Attendance status updated.');
                    window.location.reload();
                } else {
                    alert(res.message || 'Failed to update attendance status.');
                    updateBtnEl.disabled = false;
                    updateBtnEl.textContent = 'Update';
                }
            })
            .catch(function(err) {
                console.error(err);
                alert('An error occurred while updating attendance status.');
                updateBtnEl.disabled = false;
                updateBtnEl.textContent = 'Update';
            });
        });
    }
})();
</script>

