<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/session_init.php';
require_once __DIR__ . '/includes/department_session_helpers.php';

date_default_timezone_set('Asia/Kolkata');

if (!isset($_SESSION['is_logged_in']) || !rbac_user_is_specialist_equivalent()) {
    header('Location: login.html');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$staff_id = 0;
$user_departments = [];
$today = date('Y-m-d');

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    die('Database connection failed.');
}
$conn->set_charset('utf8mb4');
dept_session_backfill_existing_departments($conn);

if ($user_id > 0) {
    $cr = $conn->query("SHOW COLUMNS FROM users LIKE 'staff_id'");
    if ($cr && $cr->num_rows > 0) {
        $stmt = $conn->prepare("SELECT staff_id FROM users WHERE id = ? AND role IN ('Specialist','Centre Head','Department Head')");
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && ($row = $r->fetch_assoc()) && !empty($row['staff_id'])) {
                $staff_id = (int)$row['staff_id'];
            }
            $stmt->close();
        }
    }
    if ($staff_id <= 0) {
        $stmt = $conn->prepare('SELECT staff_id FROM staff WHERE user_id = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $r = $stmt->get_result();
            if ($r && ($row = $r->fetch_assoc())) {
                $staff_id = (int)$row['staff_id'];
            }
            $stmt->close();
        }
    }

    $map_stmt = $conn->prepare("
        SELECT udm.department_id, d.name AS dept_name, udm.is_primary
        FROM user_department_mapping udm
        INNER JOIN departments d ON d.id = udm.department_id
        WHERE udm.user_id = ?
        ORDER BY udm.is_primary DESC, d.name ASC
    ");
    if ($map_stmt) {
        $map_stmt->bind_param('i', $user_id);
        $map_stmt->execute();
        $map_res = $map_stmt->get_result();
        while ($map_res && ($m = $map_res->fetch_assoc())) {
            $user_departments[] = [
                'id' => (int)$m['department_id'],
                'name' => trim((string)$m['dept_name']),
            ];
        }
        $map_stmt->close();
    }
}

if ($staff_id <= 0) {
    $conn->close();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Account Not Linked — Book Appointment</title>
        <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] min-h-screen flex items-center justify-center p-6 antialiased">
        <div class="max-w-md w-full bg-white rounded-3xl shadow-xl border border-slate-200 p-8 text-center">
            <div class="text-4xl mb-3">🔒</div>
            <h1 class="text-lg font-black text-slate-800 mb-2">Account Not Linked to a Staff Profile</h1>
            <p class="text-sm text-slate-500 mb-6">Your login isn't linked to a specialist profile yet, so appointments can't be booked under your name. Ask an admin to link your account in <strong>Manage Staff</strong> (Link to login), then try again.</p>
            <a href="specialist_dashboard.php#specialist" class="inline-block px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs">&larr; Back to Dashboard</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$nav_active = 'book_appointment';
$can_mentor = false;
$has_internship_coordinator_permission = false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book Appointment | Specialist</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .slot-btn.selected { background: #005af5; color: #fff; border-color: #005af5; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden">
    <?php include __DIR__ . '/includes/specialist_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <header class="h-[100px] min-h-[100px] specialist-header bg-gradient-to-r from-white via-slate-50 to-[#eef2f6] backdrop-blur-2xl shadow-sm border-b border-slate-200/80 z-10 relative px-6 flex justify-between items-center shrink-0" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 45%, #eef2f6 100%); border-bottom: 1px solid rgba(203, 213, 225, 0.8);">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" type="button" class="md:hidden text-slate-500" aria-label="Menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-2xl font-black text-slate-800 tracking-tight leading-tight">Book appointment</h1>
                        <?php if (!empty($specialist_display_dept_name)): ?>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-blue-50 text-blue-600 border border-blue-100">
                                🏢 <?php echo htmlspecialchars($specialist_display_dept_name); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs md:text-sm text-slate-500 font-medium mt-1">Schedule on your calendar for any registered person (except interns). Future dates are allowed.</p>
                </div>
            </div>
            <div class="flex items-center gap-4 ml-auto shrink-0">
                <a href="specialist_dashboard.php" class="bg-white/80 hover:bg-white text-blue-600 border border-blue-100 px-4 py-2 rounded-xl font-black text-[0.65rem] uppercase tracking-widest shadow-sm transition-all flex items-center gap-2">
                    &#8592; Workspace
                </a>
                <?php require __DIR__ . '/includes/specialist_header_profile.php'; ?>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="max-w-2xl mx-auto bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-sm p-6 md:p-8 space-y-6">
                <div id="bookMsg" class="hidden rounded-xl px-4 py-3 text-sm font-medium"></div>

                <div class="flex justify-between items-center mb-4 border-b border-slate-100 pb-4">
                    <h3 id="bookingModeTitle" class="text-lg font-bold text-slate-700">Single Session Booking</h3>
                    <button type="button" id="toggleModeBtn" class="bg-blue-50 text-blue-600 hover:bg-blue-100 px-4 py-2 rounded-xl text-xs font-bold transition shadow-sm border border-blue-200">
                        Book Group sessions
                    </button>
                </div>

                <div id="personSearchContainer">
                    <label for="clientSearch" class="block text-sm font-semibold text-slate-600 mb-2">Person</label>
                    <input type="text" id="clientSearch" autocomplete="off" placeholder="Type name (min. 2 characters)…"
                        class="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm">
                    <input type="hidden" id="registrationId" value="">
                    <ul id="clientResults" class="mt-2 border border-slate-200 rounded-xl bg-white shadow-lg max-h-48 overflow-y-auto hidden"></ul>
                    <p id="clientSelected" class="mt-2 text-sm text-emerald-700 font-semibold hidden"></p>
                </div>

                <!-- Selected People list for Group mode -->
                <div id="selectedGroupContainer" class="hidden space-y-2">
                    <label class="block text-sm font-semibold text-slate-600">Selected People</label>
                    <div id="groupMembersList" class="flex flex-wrap gap-2 min-h-[2.5rem] p-3 bg-slate-50 border border-slate-200 rounded-xl">
                        <span id="noMembersPlaceholder" class="text-slate-400 text-xs self-center">No people selected yet. Search and select above.</span>
                    </div>
                </div>


                <div>
                    <label for="bookDepartment" class="block text-sm font-semibold text-slate-600 mb-2">Department</label>
                    <select id="bookDepartment" class="w-full border border-slate-200 rounded-xl px-4 py-3 focus:border-blue-500 outline-none shadow-sm">
                        <option value="">— Select department —</option>
                        <?php foreach ($user_departments as $d): ?>
                            <option value="<?php echo (int)$d['id']; ?>" data-name="<?php echo htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($d['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($user_departments)): ?>
                        <p class="text-amber-700 text-xs mt-2">No department mapping found on your account. Contact IT to assign departments before booking.</p>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="bookDate" class="block text-sm font-semibold text-slate-600 mb-2">Appointment date</label>
                    <input type="date" id="bookDate" min="<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>"
                        class="w-full border border-slate-200 rounded-xl px-4 py-3 focus:border-blue-500 outline-none shadow-sm">
                </div>

                <div class="flex items-center gap-2">
                    <input type="checkbox" id="unlockSlots" class="rounded border-slate-300 text-blue-600">
                    <label for="unlockSlots" class="text-sm text-slate-600">Unlock closed / past same-day slots (if booking today)</label>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-600 mb-2">Time slot</label>
                    <div id="slotsWrap" class="flex flex-wrap gap-2 min-h-[3rem]"></div>
                    <p id="slotsHint" class="text-slate-500 text-sm mt-2">Choose department and date to load available slots.</p>
                </div>

                <div>
                    <label for="selectedTime" class="block text-sm font-semibold text-slate-600 mb-2">Start Time (editable)</label>
                    <input type="time" id="selectedTime"
                        class="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm bg-white">
                </div>

                <button type="button" id="bookSubmitBtn" disabled
                    class="w-full py-3 rounded-xl bg-[#005af5] hover:bg-blue-600 text-white font-bold shadow-md transition disabled:opacity-50 disabled:cursor-not-allowed">
                    Book appointment
                </button>
            </div>
        </div>
    </main>

    <script>
    (function () {
        var staffId = <?php echo (int)$staff_id; ?>;
        var searchTimer = null;
        var searchInput = document.getElementById('clientSearch');
        var resultsEl = document.getElementById('clientResults');
        var regIdEl = document.getElementById('registrationId');
        var selectedEl = document.getElementById('clientSelected');
        var deptEl = document.getElementById('bookDepartment');
        var dateEl = document.getElementById('bookDate');
        var unlockEl = document.getElementById('unlockSlots');
        var slotsWrap = document.getElementById('slotsWrap');
        var slotsHint = document.getElementById('slotsHint');
        var timeEl = document.getElementById('selectedTime');
        var submitBtn = document.getElementById('bookSubmitBtn');
        var msgEl = document.getElementById('bookMsg');

        var bookingMode = 'single'; // 'single' or 'group'
        var groupMembers = [];
        var loadedSlots = []; // stores loaded slots metadata for shifting

        var toggleModeBtn = document.getElementById('toggleModeBtn');
        var bookingModeTitle = document.getElementById('bookingModeTitle');
        var selectedGroupContainer = document.getElementById('selectedGroupContainer');

        // Helper to convert time label/string to minutes from midnight
        function parseTimeToMinutes(timeStr) {
            if (!timeStr) return 0;
            var ampmMatch = timeStr.match(/^(\d+):(\d+)\s*(AM|PM)$/i);
            if (ampmMatch) {
                var hours = parseInt(ampmMatch[1], 10);
                var minutes = parseInt(ampmMatch[2], 10);
                var ampm = ampmMatch[3].toUpperCase();
                if (ampm === 'PM' && hours < 12) hours += 12;
                if (ampm === 'AM' && hours === 12) hours = 0;
                return hours * 60 + minutes;
            }
            var hmMatch = timeStr.match(/^(\d+):(\d+)/);
            if (hmMatch) {
                return parseInt(hmMatch[1], 10) * 60 + parseInt(hmMatch[2], 10);
            }
            return 0;
        }

        // Helper to format minutes from midnight to HH:MM (24-hour format)
        function minutesToHHMM(mins) {
            var h = Math.floor(mins / 60) % 24;
            var m = mins % 60;
            return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
        }

        // Helper to format minutes from midnight to H:MM AM/PM
        function minutesToAP(mins) {
            var h = Math.floor(mins / 60) % 24;
            var m = mins % 60;
            var ampm = h >= 12 ? 'PM' : 'AM';
            var displayH = h % 12;
            if (displayH === 0) displayH = 12;
            return displayH + ':' + (m < 10 ? '0' : '') + m + ' ' + ampm;
        }

        // Shift slots sequentially from anchorIndex
        function shiftSlots(anchorIndex, newStartMins) {
            if (!loadedSlots || loadedSlots.length === 0) return;
            
            var anchorSlot = loadedSlots[anchorIndex];
            anchorSlot.startMins = newStartMins;
            anchorSlot.endMins = newStartMins + anchorSlot.duration;
            
            for (var j = anchorIndex + 1; j < loadedSlots.length; j++) {
                var prevSlot = loadedSlots[j - 1];
                var currSlot = loadedSlots[j];
                var gap = currSlot.originalStartMins - prevSlot.originalEndMins;
                currSlot.startMins = prevSlot.endMins + gap;
                currSlot.endMins = currSlot.startMins + currSlot.duration;
            }
            
            var buttons = slotsWrap.querySelectorAll('.slot-btn');
            buttons.forEach(function (btn) {
                var idx = parseInt(btn.dataset.index, 10);
                var slot = loadedSlots[idx];
                if (slot) {
                    var newTimeStr = minutesToHHMM(slot.startMins);
                    btn.dataset.time = newTimeStr;
                    btn.textContent = minutesToAP(slot.startMins) + ' - ' + minutesToAP(slot.endMins);
                }
            });
        }

        toggleModeBtn.addEventListener('click', function () {
            if (bookingMode === 'single') {
                bookingMode = 'group';
                bookingModeTitle.textContent = 'Group Session Booking';
                toggleModeBtn.textContent = 'Book Single session';
                toggleModeBtn.className = 'bg-amber-50 text-amber-600 hover:bg-amber-100 px-4 py-2 rounded-xl text-xs font-bold transition shadow-sm border border-amber-200';
                selectedGroupContainer.classList.remove('hidden');
                
                // Reset single person selection
                regIdEl.value = '';
                selectedEl.classList.add('hidden');
                searchInput.value = '';
            } else {
                bookingMode = 'single';
                bookingModeTitle.textContent = 'Single Session Booking';
                toggleModeBtn.textContent = 'Book Group sessions';
                toggleModeBtn.className = 'bg-blue-50 text-blue-600 hover:bg-blue-100 px-4 py-2 rounded-xl text-xs font-bold transition shadow-sm border border-blue-200';
                selectedGroupContainer.classList.add('hidden');
                
                // Reset group selection
                groupMembers = [];
                renderGroupMembers();
            }
            updateSubmitState();
        });

        function showMsg(text, ok) {
            msgEl.textContent = text;
            msgEl.className = 'rounded-xl px-4 py-3 text-sm font-medium ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
            msgEl.classList.remove('hidden');
        }

        function updateSubmitState() {
            if (bookingMode === 'single') {
                submitBtn.disabled = !(regIdEl.value && deptEl.value && dateEl.value && timeEl.value);
            } else {
                submitBtn.disabled = !(groupMembers.length > 0 && deptEl.value && dateEl.value && timeEl.value);
            }
        }

        function clearSlots() {
            slotsWrap.innerHTML = '';
            timeEl.value = '';
            loadedSlots = [];
            updateSubmitState();
        }

        function loadSlots() {
            clearSlots();
            var deptOpt = deptEl.options[deptEl.selectedIndex];
            var deptName = deptOpt ? (deptOpt.getAttribute('data-name') || '') : '';
            var date = dateEl.value;
            if (!deptName || !date) {
                slotsHint.textContent = 'Choose department and date to load available slots.';
                return;
            }
            slotsHint.textContent = 'Loading slots…';
            var unlock = unlockEl.checked ? '1' : '0';
            var url = 'get_available_slots.php?staff_id=' + encodeURIComponent(String(staffId))
                + '&date=' + encodeURIComponent(date)
                + '&department=' + encodeURIComponent(deptName)
                + '&override_same_day_deadline=' + unlock;
            fetch(url, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.in_office_required) {
                        slotsHint.textContent = 'Mark yourself In Office under My Attendance to see same-day slots, or pick a future date.';
                        return;
                    }
                    var slots = d.slots || [];
                    if (!slots.length) {
                        slotsHint.textContent = 'No slots available for this date. Try another date or unlock closed slots.';
                        return;
                    }
                    slotsHint.textContent = 'Select a time slot:';
                    loadedSlots = [];
                    slots.forEach(function (s, index) {
                        var parts = s.label.split('-');
                        var startStr = parts[0].trim();
                        var endStr = parts[1].trim();
                        var startMins = parseTimeToMinutes(startStr);
                        var endMins = parseTimeToMinutes(endStr);
                        
                        loadedSlots.push({
                            index: index,
                            originalStartMins: startMins,
                            originalEndMins: endMins,
                            startMins: startMins,
                            endMins: endMins,
                            duration: endMins - startMins,
                            time: s.time
                        });

                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'slot-btn px-3 py-2 rounded-lg border border-slate-200 text-sm font-semibold hover:border-blue-400 transition';
                        btn.textContent = s.label || s.time;
                        btn.dataset.time = s.time;
                        btn.dataset.index = index;
                        btn.addEventListener('click', function () {
                            document.querySelectorAll('.slot-btn').forEach(function (b) { b.classList.remove('selected'); });
                            btn.classList.add('selected');
                            timeEl.value = btn.dataset.time.slice(0, 5);
                            updateSubmitState();
                        });
                        slotsWrap.appendChild(btn);
                    });
                })
                .catch(function () {
                    slotsHint.textContent = 'Could not load slots.';
                });
        }

        timeEl.addEventListener('input', function () {
            var val = timeEl.value;
            if (!val) {
                document.querySelectorAll('.slot-btn').forEach(function (btn) {
                    btn.classList.remove('selected');
                });
                updateSubmitState();
                return;
            }
            
            var selectedBtn = slotsWrap.querySelector('.slot-btn.selected');
            var anchorIndex = 0;
            if (selectedBtn) {
                anchorIndex = parseInt(selectedBtn.dataset.index, 10);
            } else {
                var firstBtn = slotsWrap.querySelector('.slot-btn');
                if (firstBtn) {
                    firstBtn.classList.add('selected');
                    anchorIndex = parseInt(firstBtn.dataset.index, 10);
                } else {
                    updateSubmitState();
                    return;
                }
            }
            
            var newStartMins = parseTimeToMinutes(val);
            shiftSlots(anchorIndex, newStartMins);

            document.querySelectorAll('.slot-btn').forEach(function (btn) {
                var btnTime = btn.dataset.time;
                if (btnTime === val || btnTime.slice(0, 5) === val) {
                    btn.classList.add('selected');
                } else {
                    btn.classList.remove('selected');
                }
            });
            updateSubmitState();
        });

        searchInput.addEventListener('input', function () {
            var q = searchInput.value.trim();
            if (bookingMode === 'single') {
                regIdEl.value = '';
                selectedEl.classList.add('hidden');
            }
            updateSubmitState();
            if (q.length < 2) {
                resultsEl.classList.add('hidden');
                resultsEl.innerHTML = '';
                return;
            }
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                fetch('api_specialist_bookable_clients.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        resultsEl.innerHTML = '';
                        var list = d.clients || [];
                        if (!list.length) {
                            resultsEl.classList.add('hidden');
                            return;
                        }
                        list.forEach(function (c) {
                            var li = document.createElement('li');
                            li.className = 'px-4 py-2.5 hover:bg-blue-50 cursor-pointer text-sm border-b border-slate-100 last:border-0';
                            var label = c.full_name + (c.category ? ' (' + c.category + ')' : '');
                            li.textContent = label;
                            li.addEventListener('click', function () {
                                if (bookingMode === 'single') {
                                    regIdEl.value = String(c.id);
                                    searchInput.value = c.full_name;
                                    selectedEl.textContent = 'Selected: ' + label + ' · ID #' + c.id;
                                    selectedEl.classList.remove('hidden');
                                    resultsEl.classList.add('hidden');
                                } else {
                                    var exists = groupMembers.some(function (m) { return m.id === c.id; });
                                    if (!exists) {
                                        groupMembers.push({ id: c.id, name: c.full_name });
                                        renderGroupMembers();
                                    }
                                    searchInput.value = '';
                                    resultsEl.classList.add('hidden');
                                }
                                updateSubmitState();
                            });
                            resultsEl.appendChild(li);
                        });
                        resultsEl.classList.remove('hidden');
                    });
            }, 280);
        });

        function renderGroupMembers() {
            var listEl = document.getElementById('groupMembersList');
            var placeholder = document.getElementById('noMembersPlaceholder');
            if (!listEl) return;
            listEl.querySelectorAll('.member-badge').forEach(function (el) { el.remove(); });
            
            if (groupMembers.length === 0) {
                if (placeholder) placeholder.classList.remove('hidden');
                return;
            }
            if (placeholder) placeholder.classList.add('hidden');
            
            groupMembers.forEach(function (m) {
                var badge = document.createElement('span');
                badge.className = 'member-badge inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200 text-xs font-semibold';
                badge.textContent = m.name;
                
                var removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'text-blue-400 hover:text-blue-600 focus:outline-none ml-1';
                removeBtn.textContent = '✕';
                removeBtn.addEventListener('click', function () {
                    groupMembers = groupMembers.filter(function (x) { return x.id !== m.id; });
                    renderGroupMembers();
                    updateSubmitState();
                });
                
                badge.appendChild(removeBtn);
                listEl.appendChild(badge);
            });
        }

        deptEl.addEventListener('change', loadSlots);
        dateEl.addEventListener('change', loadSlots);
        unlockEl.addEventListener('change', loadSlots);

        submitBtn.addEventListener('click', async function () {
            if (submitBtn.disabled) return;
            submitBtn.disabled = true;
            
            var deptVal = deptEl.value;
            var dateVal = dateEl.value;
            var timeVal = timeEl.value;
            var unlockChecked = unlockEl.checked;
            
            if (bookingMode === 'single') {
                var fd = new FormData();
                fd.append('registration_id', regIdEl.value);
                fd.append('staff_id', String(staffId));
                fd.append('department_id', deptVal);
                fd.append('appointment_date', dateVal);
                fd.append('appointment_time', timeVal);
                fd.append('specialist_self_book', '1');
                if (unlockChecked) {
                    fd.append('override_same_day_deadline', '1');
                }
                showMsg('Booking appointment...', true);
                try {
                    let r = await fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                    let d = await r.json();
                    if (d.ok) {
                        showMsg(d.message || 'Appointment booked successfully.', true);
                        setTimeout(function () { window.location.href = 'specialist_dashboard.php'; }, 1200);
                    } else {
                        showMsg(d.message || 'Booking failed.', false);
                        submitBtn.disabled = false;
                        updateSubmitState();
                    }
                } catch (e) {
                    showMsg('Network error. Please try again.', false);
                    submitBtn.disabled = false;
                    updateSubmitState();
                }
            } else {
                // Group booking - auto-generate group name
                var groupName = 'Group Session - ' + dateVal + ' ' + timeVal;
                showMsg('Creating group session...', true);
                
                // 1. Create the group session record
                var fdGroup = new FormData();
                fdGroup.append('group_name', groupName);
                fdGroup.append('scheduled_date', dateVal);
                groupMembers.forEach(function (m) {
                    fdGroup.append('athlete_ids[]', String(m.id));
                });
                
                var groupSessionId = 0;
                try {
                    let r = await fetch('create_group_session.php', { method: 'POST', body: fdGroup, credentials: 'same-origin' });
                    let d = await r.json();
                    if (d.ok && d.group_session_id) {
                        groupSessionId = parseInt(d.group_session_id, 10);
                    } else {
                        showMsg(d.message || 'Could not create group session.', false);
                        submitBtn.disabled = false;
                        updateSubmitState();
                        return;
                    }
                } catch (e) {
                    showMsg('Network error creating group session. Please try again.', false);
                    submitBtn.disabled = false;
                    updateSubmitState();
                    return;
                }
                
                // 2. Book slots for each member sequentially
                var successCount = 0;
                var errors = [];
                for (var i = 0; i < groupMembers.length; i++) {
                    var member = groupMembers[i];
                    showMsg('Booking session for ' + member.name + ' (' + (i+1) + '/' + groupMembers.length + ')...', true);
                    
                    var fd = new FormData();
                    fd.append('registration_id', String(member.id));
                    fd.append('staff_id', String(staffId));
                    fd.append('department_id', deptVal);
                    fd.append('appointment_date', dateVal);
                    fd.append('appointment_time', timeVal);
                    fd.append('specialist_self_book', '1');
                    fd.append('allow_group_double_booking', '1');
                    fd.append('group_session_id', String(groupSessionId));
                    fd.append('group_name', groupName);
                    if (unlockChecked) {
                        fd.append('override_same_day_deadline', '1');
                    }
                    
                    try {
                        let r = await fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' });
                        let d = await r.json();
                        if (d.ok) {
                            successCount++;
                        } else {
                            errors.push(member.name + ': ' + (d.message || 'Failed'));
                        }
                    } catch (e) {
                        errors.push(member.name + ': Network error');
                    }
                }
                
                if (successCount === groupMembers.length) {
                    showMsg('Successfully booked ' + successCount + ' group appointments!', true);
                    setTimeout(function () { window.location.href = 'specialist_dashboard.php'; }, 1500);
                } else {
                    var errorMsg = 'Booked ' + successCount + ' of ' + groupMembers.length + ' sessions. Errors:\n' + errors.join('\n');
                    showMsg(errorMsg, false);
                    submitBtn.disabled = false;
                    updateSubmitState();
                }
            }
        });
    })();
    </script>
</body>
</html>
<?php $conn->close(); ?>
