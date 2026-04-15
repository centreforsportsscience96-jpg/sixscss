                                <span class="font-semibold text-amber-900">Unlock closed slots</span> (Front desk / Admin): allow booking after the same-day deadline when you need to override.
                            </label>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="p-6 border-t border-white/50 flex justify-end gap-2">
                        <button type="button" onclick="closeBookAgainModal()" class="px-4 py-2 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-100 transition">Cancel</button>
                        <button type="button" id="bookAgainBtn" onclick="submitBookAgain()" disabled class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-500 transition disabled:opacity-50 disabled:cursor-not-allowed">Book Appointment</button>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
    window.openBookAgainModalFromElement = function(el) {
        if (!el) return;
        var regId = parseInt(el.getAttribute('data-reg-id') || '0', 10) || 0;
        var regName = String(el.getAttribute('data-reg-name') || '');
        var defaultDept = String(el.getAttribute('data-default-department') || '');
        var assignedStaffId = parseInt(el.getAttribute('data-assigned-staff-id') || '0', 10) || 0;
        var assignedStaffName = String(el.getAttribute('data-assigned-staff-name') || '');
        var fallbackUrl = String(el.getAttribute('data-fallback-url') || '');

        try {
            if (typeof window.openBookAgainModal === 'function') {
                window.openBookAgainModal(regId, regName, defaultDept, assignedStaffId, assignedStaffName);
                return;
            }
        } catch (bookAgainOpenErr) {
            if (fallbackUrl) {
                window.location.href = fallbackUrl;
                return;
            }
        }

        window.bookAgainRegId = regId;
        window.bookAgainStaffId = assignedStaffId;
        window.bookAgainSelectedTime = '';

        var modal = document.getElementById('bookAgainModal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.style.display = 'block';
        }

        ['expressBypassModal', 'counsellorModal', 'notesModal', 'scheduleModal'].forEach(function(id) {
            var m = document.getElementById(id);
            if (m) {
                m.classList.add('hidden');
                m.style.display = 'none';
            }
        });

        var nameEl = document.getElementById('bookAgainRegName');
        if (nameEl) nameEl.textContent = regName || ('Registration #' + regId);

        var deptEl = document.getElementById('bookAgainDepartment');
        if (deptEl) deptEl.value = defaultDept || '';

        var dateEl = document.getElementById('bookAgainDate');
        var today = new Date().toISOString().slice(0, 10);
        if (dateEl) {
            dateEl.min = today;
            dateEl.value = today;
        }

        var specialistEl = document.getElementById('bookAgainAssignedSpecialist');
        if (specialistEl) specialistEl.value = assignedStaffName || '';

        var hintEl = document.getElementById('bookAgainAssignedHint');
        if (hintEl) hintEl.classList.toggle('hidden', assignedStaffId > 0);

        var slotsEl = document.getElementById('bookAgainSlots');
        if (slotsEl) slotsEl.innerHTML = '';
        var noneEl = document.getElementById('bookAgainSlotsNone');
        if (noneEl) noneEl.classList.add('hidden');
        var btn = document.getElementById('bookAgainBtn');
        if (btn) btn.disabled = true;

        if (typeof window.loadBookAgainSlots === 'function') {
            window.loadBookAgainSlots();
        }
    };

    <?php if ($auto_book_again_open && $auto_book_again_reg_id > 0): ?>
    document.addEventListener('DOMContentLoaded', function() {
        var ghost = document.createElement('button');
        ghost.setAttribute('data-reg-id', <?php echo json_encode((string)$auto_book_again_reg_id); ?>);
        ghost.setAttribute('data-reg-name', <?php echo json_encode($auto_book_again_reg_name); ?>);
        ghost.setAttribute('data-default-department', <?php echo json_encode($auto_book_again_default_department); ?>);
        ghost.setAttribute('data-assigned-staff-id', <?php echo json_encode((string)$auto_book_again_assigned_staff_id); ?>);
        ghost.setAttribute('data-assigned-staff-name', <?php echo json_encode($auto_book_again_assigned_staff_name); ?>);
        window.openBookAgainModalFromElement(ghost);
    });
    <?php endif; ?>

    // --- Group Sessions (Frontdesk) ---
    function openGroupSessionsModal() {
        var modal = document.getElementById('groupSessionsModal');
        if (!modal) return;
        var nameEl = document.getElementById('groupSessionName');
        var dateEl = document.getElementById('groupSessionDate');
        var hintEl = document.getElementById('groupAthletesNoneHint');
        if (nameEl) nameEl.value = '';
        if (dateEl) {
            var d = new Date();
            var yyyy = d.getFullYear();
            var mm = String(d.getMonth() + 1).padStart(2, '0');
            var dd = String(d.getDate()).padStart(2, '0');
            dateEl.value = yyyy + '-' + mm + '-' + dd;
        }
        if (hintEl) hintEl.classList.add('hidden');
        var checks = document.querySelectorAll('#groupAthletesList input[type="checkbox"]');
        checks.forEach(function(c) { c.checked = false; });
        modal.classList.remove('hidden');
    }

    function closeGroupSessionsModal() {
        var modal = document.getElementById('groupSessionsModal');
        if (modal) modal.classList.add('hidden');
    }

    function createGroupSession() {
        var nameEl = document.getElementById('groupSessionName');
        var dateEl = document.getElementById('groupSessionDate');
        var hintEl = document.getElementById('groupAthletesNoneHint');
        var name = nameEl ? String(nameEl.value || '').trim() : '';
        var scheduled_date = dateEl ? String(dateEl.value || '').trim() : '';
        var selected = [];
        document.querySelectorAll('#groupAthletesList input[type="checkbox"]:checked').forEach(function(cb) {
            selected.push(cb.value);
        });

        if (!name) { alert('Please enter group name.'); return; }
        if (!scheduled_date) { alert('Please select date.'); return; }
        if (!selected.length) {
            if (hintEl) hintEl.classList.remove('hidden');
            alert('Please select at least one athlete.');
            return;
        }

        var fd = new FormData();
        fd.append('group_name', name);
        fd.append('scheduled_date', scheduled_date);
        selected.forEach(function(rid) { fd.append('athlete_ids[]', rid); });

        fetch('create_group_session.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data || !data.ok) {
                    alert((data && data.message) ? data.message : 'Could not create group.');
                    return;
                }
                closeGroupSessionsModal();
                window.location.reload();
            })
            .catch(function() {
                alert('Request failed while creating group.');
            });
    }

    function assignGroupSession(groupSessionId) {
        var select = document.getElementById('groupAssignStaffId-' + groupSessionId);
        if (!select) return;
        var staff_id = select.value ? parseInt(select.value, 10) : 0;
        if (!staff_id) {
            alert('Please choose a specialist.');
            return;
        }

        var fd = new FormData();
        fd.append('group_session_id', groupSessionId);
        fd.append('staff_id', staff_id);

        fetch('assign_group_session.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data || !data.ok) {
                    alert((data && data.message) ? data.message : 'Could not assign group.');
                    return;
                }
                window.location.reload();
            })
            .catch(function() {
                alert('Request failed while assigning group.');
            });
    }

    var scheduleRegId = 0;
    var counsellorRegId = 0;
    var scheduleStaffId = 0;
    var scheduleStaffName = '';
    var scheduleTime = '';
    var schedulePackage = null;

    // Schedule Appointment Functions
    function openScheduleModal(regId, regName) {
        scheduleRegId = regId;
        scheduleStaffId = 0;
        scheduleStaffName = '';
        scheduleTime = '';
        schedulePackage = null;
        document.getElementById('scheduleRegName').textContent = regName || ('Registration #' + regId);
        var badgeEl = document.getElementById('schedulePackageBadge');
        badgeEl.classList.add('hidden');
        badgeEl.textContent = '';
        document.getElementById('scheduleDepartment').value = '';
        document.getElementById('inOfficeSection').classList.add('hidden');
        document.getElementById('dateTimeSection').classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        var allocateToDeptSection = document.getElementById('allocateToDeptSection');
        if (allocateToDeptSection) allocateToDeptSection.classList.add('hidden');
        document.getElementById('scheduleModal').classList.remove('hidden');
        fetch('get_patient_package.php?registration_id=' + encodeURIComponent(regId))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok && data.package) {
                    schedulePackage = data.package;
                    var p = data.package;
                    var parts = ['Active Package: ' + (p.package_name || '—')];
                    if (p.physio_total > 0) parts.push('Physio: ' + p.physio_used + '/' + p.physio_total + ' used');
                    if (p.snc_total > 0) parts.push('S&C: ' + p.snc_used + '/' + p.snc_total + ' used');
                    if (p.psych_total > 0) parts.push('Psych: ' + p.psych_used + '/' + p.psych_total + ' used');
                    badgeEl.textContent = parts.join(' | ');
                    badgeEl.classList.remove('hidden');
                }
                updateScheduleBookButtonState();
            })
            .catch(function() {});
    }

    function updateScheduleBookButtonState() {
        var bookBtn = document.getElementById('bookBtn');
        var dept = document.getElementById('scheduleDepartment').value;
        if (!dept || dept === 'Specialists') {
            if (scheduleStaffId > 0 && scheduleTime) bookBtn.disabled = false;
            return;
        }
        var noCredits = false;
        if (dept === 'Physiotherapy') {
            if (!schedulePackage || schedulePackage.physio_total <= 0 || schedulePackage.physio_remaining <= 0) noCredits = true;
        } else if (dept === 'S and C') {
            if (!schedulePackage || schedulePackage.snc_total <= 0 || schedulePackage.snc_remaining <= 0) noCredits = true;
        } else if (dept === 'Psychology') {
            if (!schedulePackage || schedulePackage.psych_total <= 0 || schedulePackage.psych_remaining <= 0) noCredits = true;
        }
        if (noCredits) {
            bookBtn.disabled = true;
            return;
        }
        if (scheduleStaffId > 0 && scheduleTime) bookBtn.disabled = false;
    }

    function closeScheduleModal() {
        document.getElementById('scheduleModal').classList.add('hidden');
    }

    function allocateToDepartmentOnly() {
        var dept = document.getElementById('scheduleDepartment').value;
        if (!dept || dept === 'Specialists') {
            alert('Select a specific department (not Specialists) to allocate to department.');
            return;
        }
        if (scheduleRegId <= 0) return;
        var fd = new FormData();
        fd.append('registration_id', scheduleRegId);
        fd.append('department', dept);
        fetch('send_to_department.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert(data.message || 'Allocated to department.');
                    closeScheduleModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }
    
    var allocateToDeptBtn = document.getElementById('allocateToDeptBtn');
    if (allocateToDeptBtn) allocateToDeptBtn.addEventListener('click', allocateToDepartmentOnly);

    document.getElementById('scheduleDepartment').addEventListener('change', function() {
        var dept = this.value;
        document.getElementById('inOfficeList').innerHTML = '';
        document.getElementById('inOfficeNone').classList.add('hidden');
        document.getElementById('dateTimeSection').classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        scheduleStaffId = 0;
        scheduleStaffName = '';
        scheduleTime = '';
        var allocateToDeptSection = document.getElementById('allocateToDeptSection');
        if (allocateToDeptSection) {
            if (dept && dept !== 'Specialists') {
                allocateToDeptSection.classList.remove('hidden');
            } else {
                allocateToDeptSection.classList.add('hidden');
            }
        }
        if (!dept) {
            document.getElementById('inOfficeSection').classList.add('hidden');
            document.getElementById('scheduleDateTimeSection').classList.add('hidden');
            return;
        }
        document.getElementById('scheduleDateTimeSection').classList.remove('hidden');
        document.getElementById('inOfficeSection').classList.remove('hidden');
        var today = new Date().toISOString().slice(0, 10);
        document.getElementById('schedulePreferredDate').value = today;
        document.getElementById('schedulePreferredDate').min = today;
        document.getElementById('schedulePreferredTime').value = '09:00';
        loadScheduleSpecialists();
    });
    document.getElementById('schedulePreferredDate').addEventListener('change', loadScheduleSpecialists);
    document.getElementById('schedulePreferredTime').addEventListener('change', loadScheduleSpecialists);

    function loadScheduleSpecialists() {
        var dept = document.getElementById('scheduleDepartment').value;
        var date = document.getElementById('schedulePreferredDate').value;
        var time = document.getElementById('schedulePreferredTime').value;
        var list = document.getElementById('inOfficeList');
        var noneEl = document.getElementById('inOfficeNone');
        list.innerHTML = '';
        noneEl.classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        scheduleStaffId = 0;
        scheduleStaffName = '';
        scheduleTime = '';
        if (!dept || !date || !time) return;
        var url = 'get_in_office_specialists.php?department=' + encodeURIComponent(dept) + '&date=' + encodeURIComponent(date) + '&time=' + encodeURIComponent(time);
        fetch(url)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok && data.specialists && data.specialists.length > 0) {
                    data.specialists.forEach(function(s) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'block w-full text-left px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-900/20 text-slate-600 hover:text-green-300 transition';
                        btn.textContent = s.full_name;
                        btn.dataset.staffId = s.staff_id;
                        btn.dataset.fullName = s.full_name;
                        btn.onclick = function() {
                            document.querySelectorAll('#inOfficeList button').forEach(function(b) { b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800'); b.classList.add('border-slate-300', 'text-slate-600'); });
                            this.classList.remove('border-slate-300', 'text-slate-600'); this.classList.add('border-green-500', 'bg-green-100', 'text-green-800');
                            scheduleStaffId = parseInt(this.dataset.staffId, 10);
                            scheduleStaffName = this.dataset.fullName;
                            scheduleTime = document.getElementById('schedulePreferredTime').value;
                            updateScheduleBookButtonState();
                        };
                        list.appendChild(btn);
                    });
                } else {
                    noneEl.classList.remove('hidden');
                }
            })
            .catch(function() { noneEl.classList.remove('hidden'); });
    }

    function showDateTimeSection() {
        var today = new Date().toISOString().slice(0, 10);
        document.getElementById('scheduleDate').value = today;
        document.getElementById('scheduleDate').min = today;
        document.getElementById('dateTimeSection').classList.remove('hidden');
        loadSlots();
    }

    document.getElementById('scheduleDate').addEventListener('change', loadSlots);

    function loadSlots() {
        var date = document.getElementById('scheduleDate').value;
        document.getElementById('scheduleSlots').innerHTML = '';
        document.getElementById('slotsNone').classList.add('hidden');
        document.getElementById('bookBtn').disabled = true;
        scheduleTime = '';
        if (!date || scheduleStaffId <= 0) return;
        fetch('get_available_slots.php?staff_id=' + scheduleStaffId + '&date=' + encodeURIComponent(date))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var container = document.getElementById('scheduleSlots');
                if (data.ok && data.slots && data.slots.length > 0) {
                    data.slots.forEach(function(slot) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'px-3 py-2 rounded-lg border border-slate-300 hover:border-blue-500 hover:bg-blue-900/20 text-slate-600 hover:text-blue-300 transition';
                        btn.textContent = slot.label;
                        btn.dataset.time = slot.time;
                        btn.onclick = function() {
                            document.querySelectorAll('#scheduleSlots button').forEach(function(b) { b.classList.remove('border-blue-500', 'bg-blue-100', 'text-blue-800'); b.classList.add('border-slate-300', 'text-slate-600'); });
                            this.classList.remove('border-slate-300', 'text-slate-600'); this.classList.add('border-blue-500', 'bg-blue-100', 'text-blue-800');
                            scheduleTime = this.dataset.time;
                            document.getElementById('bookBtn').disabled = false;
                        };
                        container.appendChild(btn);
                    });
                } else {
                    document.getElementById('slotsNone').classList.remove('hidden');
                }
            });
    }

    function bookAppointment() {
        if (scheduleRegId <= 0 || scheduleStaffId <= 0 || !scheduleTime) return;
        var date = document.getElementById('schedulePreferredDate').value;
        var fd = new FormData();
        fd.append('registration_id', scheduleRegId);
        fd.append('staff_id', scheduleStaffId);
        fd.append('appointment_date', date);
        fd.append('appointment_time', scheduleTime);
        fetch('book_appointment.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert('Appointment booked successfully.');
                    closeScheduleModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Booking failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    // Express booking: Frontdesk books using HOD-assigned specialist.
    var expressRegId = 0;
    var expressStaffId = 0;
    var expressSelectedTime = '';
    var EXPRESS_SAME_DAY_DEADLINE_MINS_BEFORE_START = 41;
    function expressPad2(n) { return (n < 10 ? '0' : '') + n; }
    function expressTodayYmd() {
        var now = new Date();
        return now.getFullYear() + '-' + expressPad2(now.getMonth() + 1) + '-' + expressPad2(now.getDate());
    }
    function isExpressUnlockOn() {
        var unlockEl = document.getElementById('expressUnlockDeadline');
        return !!(unlockEl && unlockEl.checked);
    }
    function expressSlotDeadlineFromHm(hm) {
        if (!/^\d{2}:\d{2}$/.test(String(hm || ''))) return null;
        var d = document.getElementById('expressDate');
        var dateStr = d && d.value ? d.value : expressTodayYmd();
        if (!/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return null;
        var y = parseInt(dateStr.slice(0, 4), 10);
        var mo = parseInt(dateStr.slice(5, 7), 10) - 1;
        var da = parseInt(dateStr.slice(8, 10), 10);
        var h = parseInt(hm.slice(0, 2), 10);
        var m = parseInt(hm.slice(3, 5), 10);
        var slotStart = new Date(y, mo, da, h, m, 0, 0);
        if (isNaN(slotStart.getTime())) return null;
        return new Date(slotStart.getTime() - (EXPRESS_SAME_DAY_DEADLINE_MINS_BEFORE_START * 60000));
    }
    function isExpressTimeBookable(dateStr, hm) {
        if (!dateStr || !hm) return false;
        if (isExpressUnlockOn()) return true;
        if (dateStr !== expressTodayYmd()) return true;
        var dl = expressSlotDeadlineFromHm(hm);
        if (!dl || isNaN(dl.getTime())) return true;
        return new Date() <= dl;
    }
    function renderExpressTimeSlotAvailability() {
        var hint = document.getElementById('expressTimeSlotsHint');
        var dateEl = document.getElementById('expressDate');
        var dateStr = dateEl ? String(dateEl.value || '').trim() : '';
        var total = 0;
        var closed = 0;
        var selectedBtn = null;
        document.querySelectorAll('.express-time-slot-btn').forEach(function(btn) {
            total += 1;
            var hm = String(btn.dataset.time || '').trim();
            var open = isExpressTimeBookable(dateStr, hm);
            if (open) {
                btn.disabled = false;
                btn.title = '';
                if (!btn.classList.contains('border-blue-500')) {
                    btn.classList.remove('border-slate-300', 'bg-slate-100', 'text-slate-400', 'cursor-not-allowed');
                    btn.classList.add('border-slate-200', 'bg-white', 'text-slate-600');
                }
            } else {
                closed += 1;
                btn.disabled = true;
                var dl = expressSlotDeadlineFromHm(hm);
                btn.title = dl ? ('Same-day booking closed (must book on or before ' + dl.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false }) + ').') : 'Same-day booking closed for this slot.';
                btn.classList.remove('border-blue-500', 'bg-blue-900/10', 'text-blue-600', 'border-slate-200', 'bg-white', 'text-slate-600');
                btn.classList.add('border-slate-300', 'bg-slate-100', 'text-slate-400', 'cursor-not-allowed');
            }
            if (!btn.disabled && btn.classList.contains('border-blue-500')) {
                selectedBtn = btn;
            }
        });
        if (!selectedBtn) {
            var et = document.getElementById('expressTime');
            if (et) et.value = '';
            expressSelectedTime = '';
        }
        if (hint) {
            if (dateStr === expressTodayYmd() && isExpressUnlockOn()) {
                hint.className = 'text-[11px] text-amber-800 mt-2 font-medium';
                hint.textContent = 'Deadline override is on — all slots are selectable for Front desk.';
            } else if (dateStr === expressTodayYmd() && closed > 0) {
                hint.className = 'text-[11px] text-slate-500 mt-2';
                hint.textContent = closed === total
                    ? 'All times shown are past the same-day cutoff (e.g. 9:00 AM slot requires booking on or before 8:19 AM).'
                    : 'Greyed slots: same-day booking closed (e.g. 9:00 AM → by 8:19 AM).';
            } else {
                hint.className = 'text-[11px] text-slate-500 mt-2';
                hint.textContent = 'Tap a slot to set start time.';
            }
        }
    }
    function expressWalkInTimeFromInfo() {
        var et = document.getElementById('expressTime');
        return et ? String(et.value || '').trim() : '';
    }
    /** Book is allowed with Appointment-tab slot OR with Info-tab time (same-day walk-in) when slots grid has no exact match. */
    function refreshExpressBookButton() {
        var btn = document.getElementById('expressAssignBtn');
        if (!btn) return;
        var dateEl = document.getElementById('expressDate');
        var date = dateEl ? String(dateEl.value || '').trim() : '';
        var apptTime = expressSelectedTime || expressWalkInTimeFromInfo();
        if (date && apptTime && !isExpressTimeBookable(date, apptTime)) {
            apptTime = '';
        }
        var ok = expressRegId > 0 && expressStaffId > 0 && date !== '' && apptTime !== '';
        btn.disabled = !ok;
    }
    function setExpressActiveTab(tab) {
        var infoBtn = document.getElementById('expressTabInfoBtn');
        var infoTab = document.getElementById('expressTabInfo');
        var isInfo = tab === 'info';
        if (infoBtn) {
            infoBtn.classList.toggle('border-blue-600', isInfo);
            infoBtn.classList.toggle('text-blue-700', isInfo);
            infoBtn.classList.toggle('border-transparent', !isInfo);
            infoBtn.classList.toggle('text-slate-500', !isInfo);
        }
        if (infoTab) infoTab.classList.toggle('hidden', !isInfo);
    }
    function openExpressBypassModal(regId, regName) {
        var ebm = document.getElementById('expressBypassModal');
        if (ebm) {
            ebm.classList.remove('hidden');
            ebm.style.display = 'block';
        }
        // Hide others
        ['bookAgainModal', 'counsellorModal', 'notesModal', 'scheduleModal'].forEach(function(id) {
            var m = document.getElementById(id);
            if (m) {
                m.classList.add('hidden');
                m.style.display = 'none';
            }
        });

        expressRegId = parseInt(regId, 10) || 0;
        // expressUnlockDeadline removal logic
        expressStaffId = 0;
        expressSelectedTime = '';
        var nameEl = document.getElementById('expressRegName');
        if (nameEl) nameEl.textContent = regName || ('Registration #' + regId);
        var today = new Date().toISOString().slice(0, 10);
        var d = document.getElementById('expressDate');
        if (d) { d.value = today; d.min = today; }
        var et = document.getElementById('expressTime');
        if (et) et.value = '';
        document.querySelectorAll('.express-time-slot-btn').forEach(function(b) {
            b.classList.remove('border-blue-500', 'bg-blue-900/10', 'text-blue-600');
            b.classList.add('border-slate-200', 'bg-white', 'text-slate-600');
        });
        var ed = document.getElementById('expressDepartment');
        if (ed) ed.value = '';
        var esp = document.getElementById('expressSpecialists');
        if (esp) esp.innerHTML = '';
        var espNone = document.getElementById('expressSpecialistsNone');
        if (espNone) espNone.classList.add('hidden');
        var es = document.getElementById('expressSpecialistName');
        if (es) es.value = '';
        var esl = document.getElementById('expressSlots');
        if (esl) esl.innerHTML = '';
        var esn = document.getElementById('expressSlotsNone');
        if (esn) esn.classList.add('hidden');
        var abtn = document.getElementById('expressAssignBtn');
        if (abtn) abtn.disabled = true;
        renderExpressTimeSlotAvailability();
        setExpressActiveTab('info');
        fetch('get_athlete_info.php?registration_id=' + encodeURIComponent(String(expressRegId)), { credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (!data || !data.ok || !data.athlete) return;
                expressStaffId = parseInt(data.athlete.allotted_staff_id || '0', 10) || 0;
                var specName = String(data.athlete.specialist_name || '').trim();
                var specInput = document.getElementById('expressSpecialistName');
                if (specInput) specInput.value = specName || (expressStaffId > 0 ? ('Staff #' + expressStaffId) : 'Not assigned by HOD');
                if (expressStaffId > 0) loadExpressSlots();
                refreshExpressBookButton();
            })
            .catch(function() {});
    }
    function loadExpressSpecialists() {
        var dept = document.getElementById('expressDepartment').value;
        var time = document.getElementById('expressTime').value;
        var list = document.getElementById('expressSpecialists');
        var noneEl = document.getElementById('expressSpecialistsNone');
        if (!list || !noneEl) return;
        list.innerHTML = '';
        noneEl.classList.add('hidden');
        if (!dept || !time) {
            refreshExpressBookButton();
            return;
        }
        var today = new Date().toISOString().slice(0, 10);
        var url = 'get_in_office_specialists.php?department=' + encodeURIComponent(dept) + '&date=' + encodeURIComponent(today) + '&time=' + encodeURIComponent(time);
        
        var unlockBox = document.getElementById('expressUnlockDeadline');
        if (unlockBox && unlockBox.checked) {
            url += '&override_same_day_deadline=1';
        }

        fetch(url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.ok && Array.isArray(data.specialists) && data.specialists.length > 0) {
                    data.specialists.forEach(function(s) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'block w-full text-left px-3 py-2 rounded-lg border border-slate-300 hover:border-green-500 hover:bg-green-100 text-slate-600 transition';
                        btn.textContent = s.full_name;
                        btn.dataset.staffId = String(s.staff_id || '');
                        btn.onclick = function() {
                            list.querySelectorAll('button').forEach(function(b) {
                                b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800');
                                b.classList.add('border-slate-300', 'text-slate-600');
                            });
                            btn.classList.remove('border-slate-300', 'text-slate-600');
                            btn.classList.add('border-green-500', 'bg-green-100', 'text-green-800');
                            expressStaffId = parseInt(btn.dataset.staffId || '0', 10) || 0;
                            document.getElementById('expressSpecialistName').value = btn.textContent || '';
                            loadExpressSlots();
                            refreshExpressBookButton();
                        };
                        list.appendChild(btn);
                    });
                } else {
                    noneEl.classList.remove('hidden');
                }
                refreshExpressBookButton();
            })
            .catch(function() {
                noneEl.classList.remove('hidden');
                refreshExpressBookButton();
            });
    }

    function closeExpressBypassModal() {
        var ebm = document.getElementById('expressBypassModal');
        if (ebm) {
            ebm.classList.add('hidden');
            ebm.style.display = 'none';
        }
    }
    function loadExpressSlots() {
        var dateVal = document.getElementById('expressDate').value;
        var list = document.getElementById('expressSlots');
        var noneEl = document.getElementById('expressSlotsNone');
        if (!list || !noneEl) return;

        // Visual Reset
        list.innerHTML = '<div class="col-span-4 py-4 text-center"><p class="text-xs text-slate-400 italic animate-pulse">Updating slots...</p></div>';
        noneEl.classList.add('hidden');
        expressSelectedTime = '';

        if (!expressStaffId || !dateVal) {
            // If no specialist, clear "Updating" message and wait
            list.innerHTML = '';
            refreshExpressBookButton();
            return;
        }

        var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(String(expressStaffId)) + '&date=' + encodeURIComponent(dateVal);
        
        var unlockBox = document.getElementById('expressUnlockDeadline');
        if (unlockBox && unlockBox.checked) {
            url += '&override_same_day_deadline=1';
        }

        fetch(url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.ok && Array.isArray(data.slots) && data.slots.length > 0) {
                    data.slots.forEach(function(s) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        
                        var baseClass = 'block w-full text-left px-3 py-2 rounded-lg border transition ';
                        if (s.is_past) {
                            baseClass += 'border-amber-300 bg-amber-50/50 text-amber-700 hover:border-amber-500 hover:bg-amber-100';
                        } else {
                            baseClass += 'border-slate-300 text-slate-600 hover:border-green-500 hover:bg-green-100';
                        }
                        btn.className = baseClass;
                        
                        var labelText = s.label || s.time;
                        if (s.is_past) labelText += ' (Past)';
                        btn.textContent = labelText;
                        
                        btn.dataset.time = s.time;
                        btn.onclick = function() {
                            list.querySelectorAll('button').forEach(function(b) {
                                // Reset classes - this needs to be smarter if we have different base styles
                                b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800', 'border-amber-500', 'bg-amber-100', 'text-amber-900');
                                b.classList.add('border-slate-300', 'text-slate-600'); 
                                // Actually, it's easier to just re-apply original classes based on dataset? 
                                // Or just clear and let the individual btn logic handle it.
                            });
                            btn.classList.remove('border-slate-300', 'text-slate-600', 'border-amber-300', 'bg-amber-50/50', 'text-amber-700');
                            btn.classList.add('border-green-500', 'bg-green-100', 'text-green-800');
                            expressSelectedTime = String(btn.dataset.time || '');
                            refreshExpressBookButton();
                        };
                        list.appendChild(btn);
                    });
                } else {
                    if (noneEl) noneEl.classList.remove('hidden');
                }
                refreshExpressBookButton();
            })
            .catch(function() {
                if (noneEl) noneEl.classList.remove('hidden');
                refreshExpressBookButton();
            });
    }
    function selectExpressTimeSlot(time, btn) {
        if (!btn || btn.disabled) return;
        document.getElementById('expressTime').value = time;
        document.querySelectorAll('.express-time-slot-btn').forEach(function(b) {
            b.classList.remove('border-blue-500', 'bg-blue-900/10', 'text-blue-600');
            b.classList.add('border-slate-200', 'bg-white', 'text-slate-600');
        });
        btn.classList.remove('border-slate-200', 'bg-white', 'text-slate-600');
        btn.classList.add('border-blue-500', 'bg-blue-900/10', 'text-blue-600');
        loadExpressSpecialists();
    }
    function submitExpressBypass() {
        var date = document.getElementById('expressDate').value;
        var apptTime = expressSelectedTime || expressWalkInTimeFromInfo();
        if (!date || !apptTime || expressRegId <= 0 || expressStaffId <= 0) {
            alert('Choose department, walk-in time, and a specialist.');
            return;
        }
        if (!isExpressTimeBookable(date, apptTime)) {
            alert('Same-day booking for this slot has closed. Use “Unlock closed slots” if appropriate.');
            return;
        }
        var fd = new FormData();
        fd.append('registration_id', String(expressRegId));
        fd.append('staff_id', String(expressStaffId));
        fd.append('appointment_date', date);
        fd.append('appointment_time', apptTime);
        fd.append('express_booking', '1');
        var overrideBox = document.getElementById('expressUnlockDeadline');
        if (overrideBox && overrideBox.checked) {
            fd.append('override_same_day_deadline', '1');
            fd.append('override_booking_lead_time', '1');
        }
        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.ok) {
                    alert(data.message || 'Appointment booked successfully.');
                    closeExpressBypassModal();
                    window.location.reload();
                } else {
                    alert((data && data.message) ? data.message : 'Booking failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }
    // Event Delegation for Unlock Checkboxes removed
    document.addEventListener('change', function(e) {
        // Redundant listeners removed
    });

    if (document.getElementById('expressTabInfoBtn')) document.getElementById('expressTabInfoBtn').addEventListener('click', function(){ setExpressActiveTab('info'); });
    if (document.getElementById('expressDate')) document.getElementById('expressDate').addEventListener('change', function() {
        renderExpressTimeSlotAvailability();
        loadExpressSlots();
        refreshExpressBookButton();
    });
    if (document.getElementById('expressUnlockDeadline')) {
        document.getElementById('expressUnlockDeadline').addEventListener('change', function() {
            renderExpressTimeSlotAvailability();
            loadExpressSpecialists();
            loadExpressSlots();
            refreshExpressBookButton();
        });
    }

    var bookAgainRegId = 0;
    var bookAgainStaffId = 0;
    var bookAgainSelectedTime = '';
    function openBookAgainModal(regId, regName, defaultDepartment, assignedStaffId, assignedStaffName) {
        try {
            var modal = document.getElementById('bookAgainModal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.style.display = 'block';
            }
            // Ensure other potentially conflicting modals are hidden
            ['expressBypassModal', 'counsellorModal', 'notesModal', 'scheduleModal'].forEach(function(id) {
                var m = document.getElementById(id);
                if (m) {
                    m.classList.add('hidden');
                    m.style.display = 'none';
                }
            });

            bookAgainRegId = parseInt(regId, 10) || 0;
            bookAgainStaffId = parseInt(assignedStaffId, 10) || 0;
            bookAgainSelectedTime = '';
            var unlockBox = document.getElementById('bookAgainUnlockDeadline');
            if (unlockBox) unlockBox.checked = false;
            var nameEl = document.getElementById('bookAgainRegName');
            if (nameEl) nameEl.textContent = regName || ('Registration #' + regId);
            var deptEl = document.getElementById('bookAgainDepartment');
            var dateEl = document.getElementById('bookAgainDate');
            var specialistEl = document.getElementById('bookAgainAssignedSpecialist');
            var slotsEl = document.getElementById('bookAgainSlots');
            var noneEl = document.getElementById('bookAgainSlotsNone');
            var hintEl = document.getElementById('bookAgainAssignedHint');
            var btn = document.getElementById('bookAgainBtn');
            var today = new Date().toISOString().slice(0, 10);
            if (deptEl) deptEl.value = defaultDepartment || '';
            if (dateEl) {
                dateEl.min = today;
                dateEl.value = today;
            }
            if (specialistEl) specialistEl.value = assignedStaffName || '';
            if (hintEl) {
                if (bookAgainStaffId > 0) {
                    hintEl.classList.add('hidden');
                } else {
                    hintEl.classList.remove('hidden');
                }
            }
            if (slotsEl) slotsEl.innerHTML = '';
            if (noneEl) noneEl.classList.add('hidden');
            if (btn) btn.disabled = true;
            if (bookAgainRegId > 0) {
                fetch('get_athlete_info.php?registration_id=' + encodeURIComponent(String(bookAgainRegId)), { credentials: 'same-origin', cache: 'no-store' })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        try {
                            if (!data || !data.ok || !data.athlete) {
                                loadBookAgainSlots();
                                return;
                            }
                            var ath = data.athlete || {};
                            var sid = parseInt(ath.allotted_staff_id || '0', 10) || 0;
                            var sname = String(ath.specialist_name || '').trim();
                            if (sid > 0) {
                                bookAgainStaffId = sid;
                            }
                            if (specialistEl) {
                                specialistEl.value = sname || specialistEl.value || '';
                            }
                            if (hintEl) {
                                hintEl.classList.toggle('hidden', bookAgainStaffId > 0);
                            }
                            loadBookAgainSlots();
                        } catch(e2) {
                            console.error(e2);
                            loadBookAgainSlots();
                        }
                    })
                    .catch(function() {
                        loadBookAgainSlots();
                    });
            } else {
                loadBookAgainSlots();
            }
        } catch (e) {
            console.error(e);
            alert('Could not open Book Again window.');
        }
    }
    function closeBookAgainModal() {
        var modal = document.getElementById('bookAgainModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.style.display = 'none';
        }
    }
    function loadBookAgainSlots() {
        var dept = document.getElementById('bookAgainDepartment').value;
        var date = document.getElementById('bookAgainDate').value;
        var list = document.getElementById('bookAgainSlots');
        var noneEl = document.getElementById('bookAgainSlotsNone');
        var btn = document.getElementById('bookAgainBtn');
        if (!list || !noneEl) return;
        list.innerHTML = '';
        noneEl.classList.add('hidden');
        bookAgainSelectedTime = '';
        if (btn) btn.disabled = true;
        if (!dept || !date || bookAgainStaffId <= 0) return;
        var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(String(bookAgainStaffId)) + '&date=' + encodeURIComponent(date);

        var unlockBox = document.getElementById('bookAgainUnlockDeadline');
        if (unlockBox && unlockBox.checked) {
            url += '&override_same_day_deadline=1';
        }

        fetch(url, { credentials: 'same-origin', cache: 'no-store' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.ok && Array.isArray(data.slots) && data.slots.length > 0) {
                    data.slots.forEach(function(s) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        
                        var baseClass = 'px-3 py-2 rounded-lg border transition ';
                        if (s.is_past) {
                            baseClass += 'border-amber-300 bg-amber-50/50 text-amber-700 hover:border-amber-500 hover:bg-amber-100';
                        } else {
                            baseClass += 'border-slate-300 text-slate-600 hover:border-green-500 hover:bg-green-100';
                        }
                        btn.className = baseClass;
                        
                        var labelText = s.label || s.time;
                        if (s.is_past) labelText += ' (Past)';
                        btn.textContent = labelText;
                        
                        btn.dataset.time = String(s.time || '');
                        btn.onclick = function() {
                            list.querySelectorAll('button').forEach(function(b) {
                                b.classList.remove('border-green-500', 'bg-green-100', 'text-green-800', 'border-amber-500', 'bg-amber-100', 'text-amber-900');
                                b.classList.add('border-slate-300', 'text-slate-600');
                            });
                            btn.classList.remove('border-slate-300', 'text-slate-600', 'border-amber-300', 'bg-amber-50/50', 'text-amber-700');
                            btn.classList.add('border-green-500', 'bg-green-100', 'text-green-800');
                            bookAgainSelectedTime = String(btn.dataset.time || '');
                            if (document.getElementById('bookAgainBtn')) {
                                document.getElementById('bookAgainBtn').disabled = !(bookAgainStaffId > 0 && bookAgainSelectedTime !== '');
                            }
                        };
                        list.appendChild(btn);
                    });
                } else {
                    noneEl.classList.remove('hidden');
                }
            })
            .catch(function() {
                noneEl.classList.remove('hidden');
            });
    }
    function submitBookAgain() {
        var dept = document.getElementById('bookAgainDepartment').value;
        var date = document.getElementById('bookAgainDate').value;
        var time = bookAgainSelectedTime;
        if (!dept || !date || !time || bookAgainRegId <= 0 || bookAgainStaffId <= 0) {
            alert('Please select department, date, and a time slot. HOD-assigned specialist is required.');
            return;
        }
        var fd = new FormData();
        fd.append('registration_id', String(bookAgainRegId));
        fd.append('staff_id', String(bookAgainStaffId));
        fd.append('appointment_date', date);
        fd.append('appointment_time', time);
        var overrideBox = document.getElementById('bookAgainUnlockDeadline');
        if (overrideBox && overrideBox.checked) {
            fd.append('override_same_day_deadline', '1');
            fd.append('override_booking_lead_time', '1');
        }
        fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data && data.ok) {
                    alert(data.message || 'Appointment booked successfully.');
                    closeBookAgainModal();
                    window.location.reload();
                } else {
                    alert((data && data.message) ? data.message : 'Booking failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    window.openBookAgainModal = openBookAgainModal;
    window.closeBookAgainModal = closeBookAgainModal;
    window.loadBookAgainSlots = loadBookAgainSlots;
    window.submitBookAgain = submitBookAgain;

    function openBookAgainModalFromElement(el) {
        if (!el) return;
        var regId = parseInt(el.getAttribute('data-reg-id') || '0', 10) || 0;
        var regName = String(el.getAttribute('data-reg-name') || '');
        var defaultDept = String(el.getAttribute('data-default-department') || '');
        var assignedStaffId = parseInt(el.getAttribute('data-assigned-staff-id') || '0', 10) || 0;
        var assignedStaffName = String(el.getAttribute('data-assigned-staff-name') || '');
        openBookAgainModal(regId, regName, defaultDept, assignedStaffId, assignedStaffName);
    }
    window.openBookAgainModalFromElement = openBookAgainModalFromElement;

    document.addEventListener('click', function(e) {
        var btn = e.target && e.target.closest ? e.target.closest('.js-book-again-btn') : null;
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        var regId = parseInt(btn.getAttribute('data-reg-id') || '0', 10) || 0;
        var regName = String(btn.getAttribute('data-reg-name') || '');
        var defaultDept = String(btn.getAttribute('data-default-department') || '');
        var assignedStaffId = parseInt(btn.getAttribute('data-assigned-staff-id') || '0', 10) || 0;
        var assignedStaffName = String(btn.getAttribute('data-assigned-staff-name') || '');
        openBookAgainModal(regId, regName, defaultDept, assignedStaffId, assignedStaffName);
    });

    document.addEventListener('pointerdown', function(e) {
        var btn = e.target && e.target.closest ? e.target.closest('.js-book-again-btn') : null;
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        openBookAgainModalFromElement(btn);
    }, true);

    if (document.getElementById('bookAgainUnlockDeadline')) {
        document.getElementById('bookAgainUnlockDeadline').addEventListener('change', function() {
            loadBookAgainSlots();
        });
    }

    // Counsellor Assignment
    var counsellorSelectedTime = '';
    function openCounsellorModal(regId, regName) {
        counsellorRegId = regId;
        counsellorSelectedTime = '';
        var modal = document.getElementById('counsellorModal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.style.display = 'block';
        }
        // Hide others
        ['bookAgainModal', 'expressBypassModal', 'notesModal', 'scheduleModal'].forEach(function(id) {
            var m = document.getElementById(id);
            if (m) {
                m.classList.add('hidden');
                m.style.display = 'none';
            }
        });
        
        var nameEl = document.getElementById('counsellorRegName');
        if (nameEl) nameEl.textContent = regName || ('Registration #' + regId);

        var staffIdEl = document.getElementById('counsellorStaffId');
        if (staffIdEl) staffIdEl.value = '';

        var today = new Date().toISOString().slice(0, 10);
        var dateEl = document.getElementById('counsellorDate');
        if (dateEl) dateEl.value = today;

        var noneEl = document.getElementById('counsellorListNone');
        if (noneEl) noneEl.classList.add('hidden');

        var sectionEl = document.getElementById('counsellorSlotSection');
        if (sectionEl) sectionEl.classList.add('hidden');

        var gridEl = document.getElementById('counsellorSlotGrid');
        if (gridEl) gridEl.innerHTML = '';

        var btnEl = document.getElementById('assignCounsellorBtn');
        if (btnEl) btnEl.disabled = true;

        loadCounsellorList();
    }
    function loadCounsellorList() {
        var date = document.getElementById('counsellorDate').value || new Date().toISOString().slice(0, 10);
        var sel = document.getElementById('counsellorStaffId');
        var none = document.getElementById('counsellorListNone');
        sel.innerHTML = '<option value="">— Choose specialist —</option>';
        none.classList.add('hidden');
        document.getElementById('counsellorSlotSection').classList.add('hidden');
        document.getElementById('counsellorSlotGrid').innerHTML = '';
        counsellorSelectedTime = '';
        document.getElementById('assignCounsellorBtn').disabled = true;
        fetch('get_in_office_counsellors.php?counselling_date=' + encodeURIComponent(date))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok && data.counsellors && data.counsellors.length > 0) {
                    data.counsellors.forEach(function(c) {
                        var opt = document.createElement('option');
                        opt.value = c.staff_id;
                        var label = c.full_name || 'Specialist';
                        if (c.department && String(c.department).trim() !== '') {
                            label += ' – ' + String(c.department).trim();
                        }
                        opt.textContent = label;
                        sel.appendChild(opt);
                    });
                } else {
                    none.classList.remove('hidden');
                }
            })
            .catch(function() { none.classList.remove('hidden'); });
    }
    function loadCounsellorSlots() {
        var date = document.getElementById('counsellorDate').value;
        var staffId = document.getElementById('counsellorStaffId').value;
        var section = document.getElementById('counsellorSlotSection');
        var grid = document.getElementById('counsellorSlotGrid');
        var noneEl = document.getElementById('counsellorSlotNone');
        counsellorSelectedTime = '';
        document.getElementById('assignCounsellorBtn').disabled = true;
        if (!date || !staffId) {
            section.classList.add('hidden');
            return;
        }
        grid.innerHTML = '<p class="text-slate-500 col-span-3 py-4">Loading slots…</p>';
        section.classList.remove('hidden');
        noneEl.classList.add('hidden');
        var now = new Date();
        var todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        var nowParam = (date === todayStr) ? ('&now=' + String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0')) : '';
        fetch('get_counselling_available_slots.php?date=' + encodeURIComponent(date) + '&staff_id=' + encodeURIComponent(staffId) + nowParam)
            .then(function(r) { return r.json(); })
            .then(function(data) {
                grid.innerHTML = '';
                if (data.ok && data.slots && data.slots.length > 0) {
                    data.slots.forEach(function(slot) {
                        var card = document.createElement('button');
                        card.type = 'button';
                        card.className = 'counsellor-slot-card text-left px-4 py-3 rounded-xl border border-white/50 bg-white/50 hover:border-indigo-500 hover:bg-indigo-900/20 text-slate-600 hover:text-[#0a192f] transition flex flex-col gap-1';
                        card.dataset.start = slot.start;
                        card.dataset.end = slot.end;
                        card.innerHTML = '<span class="font-bold text-sm flex items-center justify-between"><span>' + (slot.label || slot.start + ' – ' + slot.end) + '</span><span class="text-slate-500">🕐</span></span><span class="text-xs text-slate-500">30 minutes</span>';
                        card.onclick = function() {
                            document.querySelectorAll('.counsellor-slot-card').forEach(function(c) {
                                c.classList.remove('border-indigo-500', 'bg-indigo-100', 'text-indigo-800', 'ring-2', 'ring-indigo-500');
                                c.classList.add('border-slate-300', 'text-slate-600');
                            });
                            this.classList.remove('border-slate-300', 'text-slate-600');
                            this.classList.add('border-indigo-500', 'bg-indigo-100', 'text-indigo-800', 'ring-2', 'ring-indigo-500');
                            counsellorSelectedTime = this.dataset.start;
                            document.getElementById('assignCounsellorBtn').disabled = false;
                        };
                        grid.appendChild(card);
                    });
                } else {
                    noneEl.classList.remove('hidden');
                }
            })
            .catch(function() { noneEl.classList.remove('hidden'); grid.innerHTML = ''; });
    }

    document.getElementById('counsellorDate').addEventListener('change', function() {
        loadCounsellorList();
        if (document.getElementById('counsellorStaffId').value) loadCounsellorSlots();
    });

    document.getElementById('counsellorStaffId').addEventListener('change', function() {
        if (!document.getElementById('counsellorDate').value || !this.value) {
            document.getElementById('counsellorSlotSection').classList.add('hidden');
            return;
        }
        loadCounsellorSlots();
    });

    function closeCounsellorModal() {
        var modal = document.getElementById('counsellorModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.style.display = 'none';
        }
    }

    function assignCounsellor() {
        var staffId = document.getElementById('counsellorStaffId').value;
        if (!staffId || counsellorRegId <= 0) {
            alert('Please select a specialist.');
            return;
        }
        if (!counsellorSelectedTime) {
            alert('Please select a time slot.');
            return;
        }
        var fd = new FormData();
        fd.append('registration_id', counsellorRegId);
        fd.append('counsellor_staff_id', staffId);
        fd.append('counselling_date', document.getElementById('counsellorDate').value || new Date().toISOString().slice(0, 10));
        fd.append('counselling_time', counsellorSelectedTime);
        fetch('assign_counsellor.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    alert(data.message || 'Assigned.');
                    closeCounsellorModal();
                    window.location.reload();
                } else {
                    alert(data.message || 'Failed.');
                }
            })
            .catch(function() { alert('Request failed.'); });
    }

    // Notes Modal Functions
    function openNotesModal(regId, regName) {
        document.getElementById('notesModalRegName').textContent = regName || ('Registration #' + regId);
        document.getElementById('notesModalContent').innerHTML = '<p class="text-slate-500">Loading…</p>';
        document.getElementById('notesModal').classList.remove('hidden');
        fetch('get_registration_notes.php?registration_id=' + encodeURIComponent(regId))
            .then(function(r) { return r.json(); })
            .then(function(data) {
                var el = document.getElementById('notesModalContent');
                if (!data.ok) {
                    el.innerHTML = '<p class="text-red-400">' + (data.message || 'Could not load notes.') + '</p>';
                    return;
                }
                var notes = data.notes || [];
                var reg = data.registration || null;
                function esc(s) { return String(s || '').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
                function nl(s) { return esc(s).replace(/\n/g, '<br>'); }
                function hasVipFlag(notesArr) {
                    if (!Array.isArray(notesArr)) return false;
                    for (var i = 0; i < notesArr.length; i++) {
                        var n = notesArr[i] || {};
                        var fd = n.form_data;
                        if (fd && typeof fd === 'object' && String(fd.vip || '') === '1') return true;
                    }
                    return false;
                }
                var vipBadge = '<span title="VIP" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 border border-amber-300 text-[10px] font-black uppercase tracking-wider">👑 VIP</span>';
                var notesNameEl = document.getElementById('notesModalRegName');
                var baseRegName = regName || ('Registration #' + regId);
                var anyVip = hasVipFlag(notes);
                if (notesNameEl) {
                    notesNameEl.innerHTML = esc(baseRegName) + (anyVip ? (' ' + vipBadge) : '');
                }
                var html = '';
                if (reg) {
                    html += '<div class="mb-6 p-4 bg-slate-50 border border-slate-200 shadow-inner border border-slate-300 rounded-xl text-sm">';
                    html += '<div class="font-medium text-slate-500 uppercase tracking-wider mb-2">Registration</div>';
                    html += '<div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-slate-600">';
                    if (reg.category) html += '<div><span class="text-slate-500">Category:</span> ' + esc(reg.category) + '</div>';
                    if (reg.sport_type) html += '<div><span class="text-slate-500">Sport:</span> ' + esc(reg.sport_type) + '</div>';
                    if (reg.visit_purpose) html += '<div><span class="text-slate-500">Visit purpose:</span> ' + esc(reg.visit_purpose) + '</div>';
                    if (reg.referred_to_department) html += '<div><span class="text-cyan-400">Referred to:</span> ' + esc(reg.referred_to_department) + '</div>';
                    html += '</div></div>';
                }
                if (notes.length === 0) {
                    el.innerHTML = html + '<p class="text-slate-500">No counselling notes yet for this registration.</p>';
                    return;
                }
                html += '<div class="space-y-4">';
                notes.forEach(function(n) {
                    var dateStr = n.note_date ? new Date(n.note_date).toLocaleDateString('en-IN', { year: 'numeric', month: 'short', day: 'numeric' }) : '—';
                    var specialist = esc(n.specialist_name || '—');
                    var referDept = esc(n.refer_to_department || '');
                    var text = nl(n.note_text || '');
                    var referLine = referDept ? '<div class="text-cyan-400 text-sm mb-2 font-medium">Referred to: ' + referDept + '</div>' : '';
                    var formBlock = '';
                    if (n.form_data && typeof n.form_data === 'object') {
                        var fd = n.form_data;
                        var packageVal = '';
                        var packageBreakdown = n.package_breakdown && typeof n.package_breakdown === 'object' ? n.package_breakdown : null;
                        if (fd.selected_package) {
                            if (fd.selected_package === 'Custom_Package') {
                                var cname = fd.custom_package_name && String(fd.custom_package_name).trim() ? String(fd.custom_package_name).trim() : 'Custom package';
                                var cp = parseInt(fd.custom_physio_total, 10) || 0;
                                var cs = parseInt(fd.custom_snc_total, 10) || 0;
                                var cy = parseInt(fd.custom_psych_total, 10) || 0;
                                var cd = parseInt(fd.custom_package_validity_days, 10) || 30;
                                packageVal = cname + ' — Physio ' + cp + ', S&C ' + cs + ', Psych ' + cy + ' (' + cd + ' days)';
                            } else {
                                packageVal = String(fd.selected_package).replace(/_/g, ' ');
                            }
                        }
                        formBlock = '<div class="mt-3 pt-3 border-t border-slate-200 text-sm space-y-2">';
                        if (packageVal) {
                            formBlock += '<div class="p-4 rounded-lg bg-amber-900/30 border-2 border-amber-500/60"><div class="text-amber-300 font-bold uppercase tracking-wider text-xs mb-1">Recommended package</div><div class="text-white font-semibold text-base">' + esc(packageVal) + '</div></div>';
                        }
                        if (packageBreakdown) {
                            var pbPhys = parseInt(packageBreakdown.physio, 10) || 0;
                            var pbSnc = parseInt(packageBreakdown.snc, 10) || 0;
                            var pbPsych = parseInt(packageBreakdown.psych, 10) || 0;
                            var pbTotal = parseInt(packageBreakdown.total, 10) || (pbPhys + pbSnc + pbPsych);
                            var pbLabel = packageBreakdown.package_label ? esc(packageBreakdown.package_label) : '';
                            var pbValidity = parseInt(packageBreakdown.validity_days, 10) || 0;

                            formBlock += '<div class="p-4 rounded-lg bg-white border border-slate-200">';
                            formBlock += '<div class="text-[11px] font-black uppercase tracking-wider text-slate-500 mb-2">Package Session Breakdown</div>';
