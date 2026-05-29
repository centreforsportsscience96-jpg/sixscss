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
$conn->close();

if ($staff_id <= 0) {
    die('Your account is not linked to a specialist profile. Contact IT Support.');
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
        <header class="p-6 flex justify-between items-center border-b border-white/50 bg-white/40">
            <div class="flex items-center gap-4">
                <button id="mobile-menu-btn" type="button" class="md:hidden text-slate-500" aria-label="Menu">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div>
                    <h1 class="text-2xl font-black text-slate-800 tracking-tight">Book appointment</h1>
                    <p class="text-xs text-slate-500 font-medium mt-1">Schedule on your calendar for any registered person (except interns). Future dates are allowed.</p>
                </div>
            </div>
            <a href="specialist_dashboard.php" class="text-sm font-bold text-blue-600 hover:underline">← Workspace</a>
        </header>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">
            <div class="max-w-2xl mx-auto bg-white/90 backdrop-blur-2xl border border-white/50 rounded-2xl shadow-sm p-6 md:p-8 space-y-6">
                <div id="bookMsg" class="hidden rounded-xl px-4 py-3 text-sm font-medium"></div>

                <div>
                    <label for="clientSearch" class="block text-sm font-semibold text-slate-600 mb-2">Person</label>
                    <input type="text" id="clientSearch" autocomplete="off" placeholder="Type name (min. 2 characters)…"
                        class="w-full border border-slate-200 rounded-xl px-4 py-3 text-[#0a192f] focus:border-blue-500 outline-none shadow-sm">
                    <input type="hidden" id="registrationId" value="">
                    <ul id="clientResults" class="mt-2 border border-slate-200 rounded-xl bg-white shadow-lg max-h-48 overflow-y-auto hidden"></ul>
                    <p id="clientSelected" class="mt-2 text-sm text-emerald-700 font-semibold hidden"></p>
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
                    <input type="hidden" id="selectedTime" value="">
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

        function showMsg(text, ok) {
            msgEl.textContent = text;
            msgEl.className = 'rounded-xl px-4 py-3 text-sm font-medium ' + (ok ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-red-50 text-red-800 border border-red-200');
            msgEl.classList.remove('hidden');
        }

        function updateSubmitState() {
            submitBtn.disabled = !(regIdEl.value && deptEl.value && dateEl.value && timeEl.value);
        }

        function clearSlots() {
            slotsWrap.innerHTML = '';
            timeEl.value = '';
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
                    slots.forEach(function (s) {
                        var btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'slot-btn px-3 py-2 rounded-lg border border-slate-200 text-sm font-semibold hover:border-blue-400 transition';
                        btn.textContent = s.label || s.time;
                        btn.dataset.time = s.time;
                        btn.addEventListener('click', function () {
                            document.querySelectorAll('.slot-btn').forEach(function (b) { b.classList.remove('selected'); });
                            btn.classList.add('selected');
                            timeEl.value = s.time;
                            updateSubmitState();
                        });
                        slotsWrap.appendChild(btn);
                    });
                })
                .catch(function () {
                    slotsHint.textContent = 'Could not load slots.';
                });
        }

        searchInput.addEventListener('input', function () {
            var q = searchInput.value.trim();
            regIdEl.value = '';
            selectedEl.classList.add('hidden');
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
                                regIdEl.value = String(c.id);
                                searchInput.value = c.full_name;
                                selectedEl.textContent = 'Selected: ' + label + ' · ID #' + c.id;
                                selectedEl.classList.remove('hidden');
                                resultsEl.classList.add('hidden');
                                updateSubmitState();
                            });
                            resultsEl.appendChild(li);
                        });
                        resultsEl.classList.remove('hidden');
                    });
            }, 280);
        });

        deptEl.addEventListener('change', loadSlots);
        dateEl.addEventListener('change', loadSlots);
        unlockEl.addEventListener('change', loadSlots);

        submitBtn.addEventListener('click', function () {
            if (submitBtn.disabled) return;
            submitBtn.disabled = true;
            var fd = new FormData();
            fd.append('registration_id', regIdEl.value);
            fd.append('staff_id', String(staffId));
            fd.append('department_id', deptEl.value);
            fd.append('appointment_date', dateEl.value);
            fd.append('appointment_time', timeEl.value);
            fd.append('specialist_self_book', '1');
            if (unlockEl.checked) {
                fd.append('override_same_day_deadline', '1');
            }
            fetch('book_appointment.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.ok) {
                        showMsg(d.message || 'Appointment booked successfully.', true);
                        setTimeout(function () { window.location.href = 'specialist_dashboard.php'; }, 1200);
                    } else {
                        showMsg(d.message || 'Booking failed.', false);
                        submitBtn.disabled = false;
                        updateSubmitState();
                    }
                })
                .catch(function () {
                    showMsg('Network error. Please try again.', false);
                    submitBtn.disabled = false;
                    updateSubmitState();
                });
        });
    })();
    </script>
</body>
</html>
