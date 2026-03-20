<?php
// Leave buttons and Apply for Leave / Unscheduled Leave modals for Specialist/Admin/IT Support.
// Set $leave_apply_role before include: 'Specialist' | 'Admin' | 'IT Support'
$leave_apply_role = isset($leave_apply_role) ? $leave_apply_role : 'Specialist';
$is_slate = ($leave_apply_role === 'IT Support');
$btn_class = $is_slate ? 'px-4 py-2 rounded-xl font-medium border-2 transition bg-slate-700 border-slate-600 text-white hover:bg-slate-600' : 'px-4 py-2 rounded-xl font-medium border-2 transition bg-gray-700 border-gray-600 text-white hover:bg-gray-600';
$modal_bg = $is_slate ? 'bg-slate-800 border-slate-700' : 'bg-gray-800 border-gray-700';
$input_class = $is_slate ? 'w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-amber-500 outline-none' : 'w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg text-white focus:ring-2 focus:ring-amber-500 focus:border-transparent';
$label_class = $is_slate ? 'block text-sm font-medium text-slate-400 mb-1' : 'block text-sm font-medium text-gray-400 mb-1';

$super_admin_options = [];
$department_people_options = [];
$default_hod_user_id = 0;
$current_user_id = (int)($_SESSION['user_id'] ?? 0);

$conn_leave_ui = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn_leave_ui->connect_error) {
    $saq = $conn_leave_ui->query("SELECT id, COALESCE(NULLIF(TRIM(full_name), ''), username) AS display_name FROM users WHERE role = 'Super Admin' ORDER BY display_name ASC");
    while ($saq && ($r = $saq->fetch_assoc())) {
        $super_admin_options[] = ['id' => (int)$r['id'], 'name' => (string)$r['display_name']];
    }

    $dept_id = 0;
    if ($current_user_id > 0) {
        $st = $conn_leave_ui->prepare("SELECT department_id FROM users WHERE id = ? LIMIT 1");
        if ($st) {
            $st->bind_param("i", $current_user_id);
            $st->execute();
            $res = $st->get_result();
            if ($res && ($row = $res->fetch_assoc())) $dept_id = (int)($row['department_id'] ?? 0);
            $st->close();
        }
    }

    if ($dept_id > 0) {
        $dp = $conn_leave_ui->prepare("SELECT id, COALESCE(NULLIF(TRIM(full_name), ''), username) AS display_name, is_hod FROM users WHERE department_id = ? ORDER BY is_hod DESC, display_name ASC");
        if ($dp) {
            $dp->bind_param("i", $dept_id);
            $dp->execute();
            $res = $dp->get_result();
            while ($res && ($row = $res->fetch_assoc())) {
                $uid = (int)($row['id'] ?? 0);
                if ($uid <= 0 || $uid === $current_user_id) continue;
                $is_hod_row = (int)($row['is_hod'] ?? 0) === 1;
                if ($default_hod_user_id === 0 && $is_hod_row) $default_hod_user_id = $uid;
                $department_people_options[] = ['id' => $uid, 'name' => (string)($row['display_name'] ?? ''), 'is_hod' => $is_hod_row];
            }
            $dp->close();
        }
    }
    if ($default_hod_user_id === 0 && !empty($department_people_options)) $default_hod_user_id = (int)$department_people_options[0]['id'];
    $conn_leave_ui->close();
}
$default_super_admin_id = !empty($super_admin_options) ? (int)$super_admin_options[0]['id'] : 0;
?>
<div class="flex flex-wrap gap-3 mb-6">
    <button type="button" id="btnApplyLeave" class="<?php echo $btn_class; ?>">Apply for Leave</button>
    <button type="button" id="btnUnscheduledLeave" class="<?php echo $btn_class; ?>">Unscheduled Leave</button>
    <button type="button" id="leavePolicyButton" class="<?php echo $btn_class; ?>">View Leave Policy</button>
</div>

<!-- Leave policy modal (SOP-style) -->
<div id="leavePolicyModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="fixed inset-0 bg-black/70 transition-opacity" id="leavePolicyModalBackdrop"></div>
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="relative w-full max-w-4xl max-h-[90vh] flex flex-col <?php echo $modal_bg; ?> border rounded-2xl shadow-xl">
            <div class="flex items-center justify-between p-4 border-b <?php echo $is_slate ? 'border-slate-700' : 'border-gray-700'; ?> shrink-0">
                <h2 class="text-xl font-bold text-white">CENTRE FOR SPORTS SCIENCE BANGALORE - CONSULTANT LEAVE POLICY</h2>
                <button type="button" id="leavePolicyModalClose" class="p-2 rounded-lg <?php echo $is_slate ? 'text-slate-400 hover:text-white hover:bg-slate-700' : 'text-gray-400 hover:text-white hover:bg-gray-700'; ?> transition" aria-label="Close">&times;</button>
            </div>
            <div class="p-6 overflow-y-auto flex-1 min-h-0">
                <div class="text-sm <?php echo $is_slate ? 'text-slate-200' : 'text-gray-200'; ?> space-y-2 leading-relaxed">
                    <p><strong>Purpose</strong><br>1. This policy outlines the leave structure applicable to consultants engaged with the Centre for Sports Science Bangalore (CSSB). Consultants are independent professionals, not employees, and therefore statutory labour laws do not apply. The leave structure below is an operational allowance for continuity of services.</p>
                    <p><strong>Consultant Status</strong><br>2. All individuals are engaged as Independent Consultants, not employees. No employer-employee relationship exists. Statutory employee benefits such as PF, ESI, gratuity, bonus, and maternity leave do not apply.</p>
                    <p><strong>3. Earned Leave (EL) - 15 Days Per Calendar Year</strong><br>CSSB grants consultants 15 days of Earned Leave per year.<br>Conditions:<br>- A minimum of 15 days prior notice is compulsory.<br>- If 15-day notice is not given, the leave will NOT be treated as Earned Leave.<br>- Such leave will be treated as Unpaid Leave (UPL) with payout deduction.<br>- EL cannot be carried forward or encashed.<br>- Approval is subject to operational schedules, athlete assessments, events, and center workload.</p>
                    <p><strong>4. Sick Leave (SL) - 6 Days Per Calendar Year</strong><br>Consultants are entitled to 6 days of Sick Leave per year.<br>Conditions:<br>- A doctor's medical certificate is mandatory for all Sick Leave.<br>- If certificate is not produced, the leave will be treated as Unpaid Leave.<br>- Sick Leave cannot be carried forward or encashed.</p>
                    <p><strong>5. Mandatory National Holidays</strong><br>CSSB will remain closed only on:<br>1. Republic Day (26 January)<br>2. Independence Day (15 August)<br>3. Gandhi Jayanthi (2 October)<br>4. Kannada Rajyotsava (01 November)<br>No other national or regional holidays will be observed.</p>
                    <p><strong>6. Festival Holidays - 2 Per Year</strong><br>CSSB will grant 2 festival holidays per calendar year.<br>- Festivals are chosen by management based on operational convenience.<br>- No additional festival holidays will be provided.</p>
                    <p><strong>7. All Other Holidays</strong><br>All other public, regional, or optional holidays are NOT observed. Consultants may take leave on such days, but it will be counted as Unpaid Leave.</p>
                    <p><strong>8. Weekly Off</strong><br>Sunday is normally the weekly off. However, consultants may be required to work on Sundays depending on athlete schedules, assessments, or camps. No compensatory leave is guaranteed unless expressly approved.</p>
                    <p><strong>9. Unpaid Leave (UPL)</strong><br>Any absence without available EL/SL or without proper notice/certificate will be treated as Unpaid Leave with deduction from the monthly payout.</p>
                    <p><strong>10. Leave Approval</strong><br>All leave requests must be communicated through official email. Leave approval depends on workload and operational needs. CSSB reserves full discretion to approve, reject, or reschedule leave.</p>
                    <p><strong>11. No Employee Claim</strong><br>Leave granted under this policy does not create employment rights or statutory leave benefits. Consultants cannot claim employee status now or in the future.</p>
                    <p><strong>12. Management Rights</strong><br>CSSB reserves the right to modify this policy at any time based on operational requirements.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Apply for Leave modal -->
<div id="leaveApplyModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/60" id="leaveApplyModalBackdrop"></div>
        <div class="relative <?php echo $modal_bg; ?> border rounded-2xl shadow-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <h2 class="text-xl font-bold text-white border-b pb-3 mb-4 <?php echo $is_slate ? 'border-slate-600' : 'border-gray-700'; ?>">Apply for Leave</h2>
                <p class="text-xs <?php echo $is_slate ? 'text-slate-400' : 'text-gray-400'; ?> mb-4">CSSB Consultant Leave Policy: EL 15 days/year (min 15 days notice); SL 6 days/year (medical certificate mandatory); otherwise UPL.</p>
                <form id="leaveApplyForm">
                    <input type="hidden" name="leave_type" id="leaveApplyType" value="EL">
                    <input type="hidden" name="application_mode" value="scheduled">
                    <div class="space-y-4">
                        <div>
                            <label class="<?php echo $label_class; ?>">Leave type</label>
                            <select id="leaveTypeSelect" class="<?php echo $input_class; ?>">
                                <option value="EL">Earned Leave (EL) – 15 days/year, min 15 days notice</option>
                                <option value="SL">Sick Leave (SL) – 6 days/year, medical certificate required</option>
                                <option value="UPL">Unpaid Leave (UPL)</option>
                            </select>
                            <p id="leaveTypeHintEL" class="text-xs text-amber-400 mt-1">Less than 15 days notice will be treated as UPL.</p>
                            <p id="leaveTypeHintSL" class="text-xs text-amber-400 mt-1 hidden">Medical certificate is mandatory. You may upload below or submit later via email.</p>
                        </div>
                        <div>
                            <label for="leaveStartDate" class="<?php echo $label_class; ?>">From date <span class="text-red-400">*</span></label>
                            <input type="date" id="leaveStartDate" name="start_date" required class="<?php echo $input_class; ?>">
                        </div>
                        <div>
                            <label for="leaveEndDate" class="<?php echo $label_class; ?>">To date <span class="text-red-400">*</span></label>
                            <input type="date" id="leaveEndDate" name="end_date" required class="<?php echo $input_class; ?>">
                        </div>
                        <div>
                            <label for="leaveNoOfDays" class="<?php echo $label_class; ?>">No. of days</label>
                            <input type="text" id="leaveNoOfDays" readonly class="<?php echo $input_class; ?> opacity-80 cursor-not-allowed" value="0">
                        </div>
                        <div>
                            <label for="requestLeaveFrom" class="<?php echo $label_class; ?>">Request leave from <span class="text-red-400">*</span></label>
                            <select id="requestLeaveFrom" name="request_leave_from_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select Super Admin -</option>
                                <?php foreach ($super_admin_options as $sa): ?>
                                    <option value="<?php echo (int)$sa['id']; ?>" <?php echo ((int)$sa['id'] === $default_super_admin_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sa['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="handoverDuties" class="<?php echo $label_class; ?>">Handover duties <span class="text-red-400">*</span></label>
                            <select id="handoverDuties" name="handover_duties_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select Department Member -</option>
                                <?php foreach ($department_people_options as $dp): ?>
                                    <option value="<?php echo (int)$dp['id']; ?>" <?php echo ((int)$dp['id'] === $default_hod_user_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($dp['name']); ?><?php echo $dp['is_hod'] ? ' (HOD)' : ''; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div id="medicalCertWrap" class="hidden">
                            <label for="medicalCertificate" class="<?php echo $label_class; ?>">Medical certificate (PDF, JPG, PNG)</label>
                            <input type="file" id="medicalCertificate" name="medical_certificate" accept=".pdf,.jpg,.jpeg,.png" class="block text-sm <?php echo $is_slate ? 'text-slate-400' : 'text-gray-400'; ?> file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-amber-600 file:text-white">
                        </div>
                        <div>
                            <label for="leaveReason" class="<?php echo $label_class; ?>">Reason / remarks</label>
                            <textarea id="leaveReason" name="reason" rows="3" class="<?php echo $input_class; ?> resize-none" placeholder="Brief reason for leave"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 mt-6 pt-4 <?php echo $is_slate ? 'border-slate-600' : 'border-gray-700'; ?> border-t">
                        <button type="submit" class="px-5 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-lg transition">Submit application</button>
                        <button type="button" id="leaveApplyModalClose" class="px-5 py-2 <?php echo $is_slate ? 'bg-slate-600 hover:bg-slate-500' : 'bg-gray-600 hover:bg-gray-500'; ?> text-white font-medium rounded-lg transition">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Unscheduled Leave modal -->
<div id="unscheduledLeaveModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/60" id="unscheduledLeaveModalBackdrop"></div>
        <div class="relative <?php echo $modal_bg; ?> border rounded-2xl shadow-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <h2 class="text-xl font-bold text-white border-b pb-3 mb-4 <?php echo $is_slate ? 'border-slate-600' : 'border-gray-700'; ?>">Unscheduled Leave</h2>
                <p class="text-sm <?php echo $is_slate ? 'text-slate-300' : 'text-gray-300'; ?> mb-4">Leave without 15 days’ prior notice (EL) or without medical certificate (SL) is treated as <strong>Unpaid Leave (UPL)</strong> with payout deduction. Submit a request for record-keeping.</p>
                <form id="unscheduledLeaveForm">
                    <input type="hidden" name="leave_type" value="UPL">
                    <input type="hidden" name="application_mode" value="unscheduled">
                    <div class="space-y-4">
                        <div>
                            <label for="uplDate" class="<?php echo $label_class; ?>">Date <span class="text-red-400">*</span></label>
                            <input type="date" id="uplDate" name="start_date" required class="<?php echo $input_class; ?>">
                            <input type="hidden" id="uplEndDate" name="end_date">
                        </div>
                        <div>
                            <label for="uplRequestLeaveFrom" class="<?php echo $label_class; ?>">Request leave from <span class="text-red-400">*</span></label>
                            <select id="uplRequestLeaveFrom" name="request_leave_from_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select Super Admin -</option>
                                <?php foreach ($super_admin_options as $sa): ?>
                                    <option value="<?php echo (int)$sa['id']; ?>" <?php echo ((int)$sa['id'] === $default_super_admin_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sa['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="uplHandoverDuties" class="<?php echo $label_class; ?>">Handover duties <span class="text-red-400">*</span></label>
                            <select id="uplHandoverDuties" name="handover_duties_user_id" required class="<?php echo $input_class; ?>">
                                <option value="">- Select Department Member -</option>
                                <?php foreach ($department_people_options as $dp): ?>
                                    <option value="<?php echo (int)$dp['id']; ?>" <?php echo ((int)$dp['id'] === $default_hod_user_id) ? 'selected' : ''; ?>><?php echo htmlspecialchars($dp['name']); ?><?php echo $dp['is_hod'] ? ' (HOD)' : ''; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="uplReason" class="<?php echo $label_class; ?>">Reason</label>
                            <textarea id="uplReason" name="reason" rows="2" class="<?php echo $input_class; ?> resize-none" placeholder="Reason for unscheduled leave"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 mt-6 pt-4 <?php echo $is_slate ? 'border-slate-600' : 'border-gray-700'; ?> border-t">
                        <button type="submit" class="px-5 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-lg transition">Apply for Unscheduled Leave</button>
                        <button type="button" id="unscheduledLeaveModalClose" class="px-5 py-2 <?php echo $is_slate ? 'bg-slate-600 hover:bg-slate-500' : 'bg-gray-600 hover:bg-gray-500'; ?> text-white font-medium rounded-lg transition">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var leaveApplyModal = document.getElementById('leaveApplyModal');
    var unscheduledModal = document.getElementById('unscheduledLeaveModal');
    var leaveTypeSelect = document.getElementById('leaveTypeSelect');
    var leaveApplyType = document.getElementById('leaveApplyType');
    var leaveTypeHintEL = document.getElementById('leaveTypeHintEL');
    var leaveTypeHintSL = document.getElementById('leaveTypeHintSL');
    var medicalCertWrap = document.getElementById('medicalCertWrap');
    var leaveStartDate = document.getElementById('leaveStartDate');
    var leaveEndDate = document.getElementById('leaveEndDate');
    var leaveNoOfDays = document.getElementById('leaveNoOfDays');
    var uplDate = document.getElementById('uplDate');
    var uplEndDate = document.getElementById('uplEndDate');
    var leavePolicyBtn = document.getElementById('leavePolicyButton');
    var leavePolicyModal = document.getElementById('leavePolicyModal');
    var leavePolicyBackdrop = document.getElementById('leavePolicyModalBackdrop');
    var leavePolicyClose = document.getElementById('leavePolicyModalClose');

    function dateOnlyNow() {
        var d = new Date();
        var m = String(d.getMonth() + 1).padStart(2, '0');
        var day = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + m + '-' + day;
    }

    function updateNoOfDays() {
        if (!leaveStartDate || !leaveEndDate || !leaveNoOfDays) return;
        if (!leaveStartDate.value || !leaveEndDate.value) { leaveNoOfDays.value = '0'; return; }
        var s = new Date(leaveStartDate.value + 'T00:00:00');
        var e = new Date(leaveEndDate.value + 'T00:00:00');
        var diff = Math.floor((e - s) / 86400000) + 1;
        leaveNoOfDays.value = diff >= 1 ? String(diff) : '0';
    }

    function openApplyModal() {
        if (leaveApplyModal) leaveApplyModal.classList.remove('hidden');
    }
    function closeApplyModal() {
        if (leaveApplyModal) leaveApplyModal.classList.add('hidden');
    }
    function openUnscheduledModal() {
        if (unscheduledModal) unscheduledModal.classList.remove('hidden');
        if (uplDate) {
            var today = dateOnlyNow();
            uplDate.value = today;
            if (uplEndDate) uplEndDate.value = today;
        }
    }
    function closeUnscheduledModal() {
        if (unscheduledModal) unscheduledModal.classList.add('hidden');
    }

    if (leaveTypeSelect) {
        function updateLeaveTypeHints() {
            var v = leaveTypeSelect.value;
            if (leaveApplyType) leaveApplyType.value = v;
            if (leaveTypeHintEL) leaveTypeHintEL.classList.toggle('hidden', v !== 'EL');
            if (leaveTypeHintSL) leaveTypeHintSL.classList.toggle('hidden', v !== 'SL');
            if (medicalCertWrap) medicalCertWrap.classList.toggle('hidden', v !== 'SL');
        }
        leaveTypeSelect.addEventListener('change', updateLeaveTypeHints);
        updateLeaveTypeHints();
    }
    if (leaveStartDate) leaveStartDate.addEventListener('change', updateNoOfDays);
    if (leaveEndDate) leaveEndDate.addEventListener('change', updateNoOfDays);
    if (uplDate) uplDate.addEventListener('change', function(){ if (uplEndDate) uplEndDate.value = uplDate.value || ''; });

    document.getElementById('btnApplyLeave') && document.getElementById('btnApplyLeave').addEventListener('click', openApplyModal);
    document.getElementById('btnUnscheduledLeave') && document.getElementById('btnUnscheduledLeave').addEventListener('click', openUnscheduledModal);
    document.getElementById('leaveApplyModalBackdrop') && document.getElementById('leaveApplyModalBackdrop').addEventListener('click', closeApplyModal);
    document.getElementById('leaveApplyModalClose') && document.getElementById('leaveApplyModalClose').addEventListener('click', closeApplyModal);
    document.getElementById('unscheduledLeaveModalBackdrop') && document.getElementById('unscheduledLeaveModalBackdrop').addEventListener('click', closeUnscheduledModal);
    document.getElementById('unscheduledLeaveModalClose') && document.getElementById('unscheduledLeaveModalClose').addEventListener('click', closeUnscheduledModal);
    function openLeavePolicy() {
        if (!leavePolicyModal) return;
        leavePolicyModal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }
    function closeLeavePolicy() {
        if (!leavePolicyModal) return;
        leavePolicyModal.classList.add('hidden');
        document.body.style.overflow = '';
    }
    if (leavePolicyBtn) leavePolicyBtn.addEventListener('click', openLeavePolicy);
    if (leavePolicyBackdrop) leavePolicyBackdrop.addEventListener('click', closeLeavePolicy);
    if (leavePolicyClose) leavePolicyClose.addEventListener('click', closeLeavePolicy);
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && leavePolicyModal && !leavePolicyModal.classList.contains('hidden')) closeLeavePolicy();
    });

    function submitLeaveForm(formId, closeFn) {
        var form = document.getElementById(formId);
        if (!form) return;
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var fd = new FormData(form);
            fd.set('leave_type', formId === 'leaveApplyForm' ? document.getElementById('leaveTypeSelect').value : 'UPL');
            var unscheduledDate = document.getElementById('uplDate') ? document.getElementById('uplDate').value : '';
            fd.set('start_date', (formId === 'leaveApplyForm' ? document.getElementById('leaveStartDate') : document.getElementById('uplDate')).value);
            fd.set('end_date', formId === 'leaveApplyForm' ? document.getElementById('leaveEndDate').value : unscheduledDate);
            fd.set('reason', (formId === 'leaveApplyForm' ? document.getElementById('leaveReason') : document.getElementById('uplReason')).value);
            if (formId === 'leaveApplyForm') {
                var cert = document.getElementById('medicalCertificate');
                if (cert && cert.files && cert.files.length) fd.append('medical_certificate', cert.files[0]);
            }
            fetch('save_leave_application.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    alert(data.message || (data.ok ? 'Submitted.' : 'Error.'));
                    if (data.ok) { closeFn(); form.reset(); updateNoOfDays(); }
                })
                .catch(function() { alert('Request failed.'); });
        });
    }
    submitLeaveForm('leaveApplyForm', closeApplyModal);
    submitLeaveForm('unscheduledLeaveForm', closeUnscheduledModal);
})();
</script>
