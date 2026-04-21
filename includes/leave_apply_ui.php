<?php
// Leave buttons and Apply for Leave / Unscheduled Leave modals for Specialist/Admin/IT Support.
// Set $leave_apply_role before include: 'Specialist' | 'Admin' | 'IT Support'
$leave_apply_role = isset($leave_apply_role) ? $leave_apply_role : 'Specialist';
$is_slate = ($leave_apply_role === 'IT Support');
$btn_class = $is_slate ? 'px-4 py-2 rounded-xl font-medium border-2 transition bg-slate-700 border-slate-600 text-white hover:bg-slate-600' : 'px-5 py-2.5 rounded-xl font-black text-xs uppercase tracking-widest border-2 transition bg-white/80 text-blue-600 border-blue-100 hover:bg-blue-50 shadow-sm';
$modal_bg = $is_slate ? 'bg-slate-800 border-slate-700' : 'bg-white/95 backdrop-blur-3xl border-white/50 shadow-2xl';
$input_class = $is_slate ? 'w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-amber-500 outline-none' : 'w-full px-5 py-3.5 bg-slate-50 border border-slate-200 rounded-2xl font-semibold text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 outline-none';
$label_class = $is_slate ? 'block text-sm font-medium text-slate-400 mb-1' : 'block text-[0.6rem] font-black uppercase tracking-widest text-slate-400 mb-2 ml-1';
$modal_title = $is_slate ? 'text-white border-slate-600' : 'text-slate-800 border-slate-100';
$modal_desc = $is_slate ? 'text-slate-400' : 'text-slate-500';
$btn_primary = $is_slate ? 'bg-amber-600 hover:bg-amber-500 text-white' : 'bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-500/20';
$btn_cancel = $is_slate ? 'bg-slate-600 hover:bg-slate-500 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-600 border border-slate-200';
$file_class = $is_slate ? 'text-slate-400 file:bg-amber-600 file:text-white' : 'text-slate-500 file:bg-blue-50 file:text-blue-600 file:font-semibold file:px-4 file:py-2 file:rounded-xl file:border-0 file:mr-4';
$border_class = $is_slate ? 'border-slate-600' : 'border-slate-100';

$super_admin_options = [];
$department_people_options = [];
$default_hod_user_id = 0;
$current_user_id = (int)($_SESSION['user_id'] ?? 0);

$conn_leave_ui = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if (!$conn_leave_ui->connect_error) {
        $saq = $conn_leave_ui->query("SELECT id, COALESCE(NULLIF(TRIM(full_name), ''), username) AS display_name FROM users WHERE role IN ('Super Admin','Director') ORDER BY display_name ASC");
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
        $dp = $conn_leave_ui->prepare("SELECT id, COALESCE(NULLIF(TRIM(full_name), ''), username) AS display_name, is_hod FROM users WHERE department_id = ? OR role = 'IT Support' ORDER BY is_hod DESC, display_name ASC");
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
    if ($default_hod_user_id === 0 && !empty($department_people_options)) {
        $default_hod_user_id = (int)$department_people_options[0]['id'];
    }
    if (empty($department_people_options)) {
        $fb = $conn_leave_ui->prepare("SELECT id, COALESCE(NULLIF(TRIM(full_name), ''), username) AS display_name FROM users WHERE role IN ('Specialist', 'Department Head', 'Admin', 'IT Support', 'Frontdesk') AND id != ? ORDER BY display_name ASC LIMIT 60");
        if ($fb) {
            $fb->bind_param('i', $current_user_id);
            $fb->execute();
            $fbr = $fb->get_result();
            while ($fbr && ($fr = $fbr->fetch_assoc())) {
                $department_people_options[] = ['id' => (int)$fr['id'], 'name' => (string)($fr['display_name'] ?? ''), 'is_hod' => false];
            }
            $fb->close();
        }
        if ($default_hod_user_id === 0 && !empty($department_people_options)) {
            $default_hod_user_id = (int)$department_people_options[0]['id'];
        }
    }
    $conn_leave_ui->close();
}
$default_super_admin_id = !empty($super_admin_options) ? (int)$super_admin_options[0]['id'] : 0;
?>
<div class="flex flex-wrap gap-3 mb-6">
    <button type="button" id="btnApplyLeave" class="<?php echo $btn_class; ?>">Apply for Leave</button>
    <button type="button" id="btnUnscheduledLeave" class="<?php echo $btn_class; ?>">Unscheduled Leave</button>

</div>



<!-- Apply for Leave modal -->
<div id="leaveApplyModal" class="fixed inset-0 z-50 hidden overflow-y-auto" aria-hidden="true">
    <div class="flex min-h-full items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/60" id="leaveApplyModalBackdrop"></div>
        <div class="relative <?php echo $modal_bg; ?> border rounded-2xl shadow-xl max-w-lg w-full max-h-[90vh] overflow-y-auto">
            <div class="p-6">
                <h2 class="text-xl font-black border-b pb-4 mb-5 <?php echo $modal_title; ?>">Apply for Leave</h2>
                <p class="text-xs <?php echo $modal_desc; ?> mb-6 leading-relaxed">CSSB Consultant Leave Policy: EL 15 days/year (min 15 days notice); SL 6 days/year (medical certificate mandatory); otherwise UPL.</p>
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
                            <input type="text" id="leaveNoOfDays" readonly class="<?php echo $input_class; ?> opacity-60 cursor-not-allowed bg-slate-100" value="0">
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
                            <input type="file" id="medicalCertificate" name="medical_certificate" accept=".pdf,.jpg,.jpeg,.png" class="block text-sm w-full <?php echo $file_class; ?>">
                        </div>
                        <div>
                            <label for="leaveReason" class="<?php echo $label_class; ?>">Reason / remarks</label>
                            <textarea id="leaveReason" name="reason" rows="3" class="<?php echo $input_class; ?> resize-none" placeholder="Brief reason for leave"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 mt-7 pt-5 <?php echo $border_class; ?> border-t">
                        <button type="submit" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_primary; ?>">Submit application</button>
                        <button type="button" id="leaveApplyModalClose" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_cancel; ?>">Cancel</button>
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
                <h2 class="text-xl font-black border-b pb-4 mb-5 <?php echo $modal_title; ?>">Unscheduled Leave</h2>
                <p class="text-xs <?php echo $modal_desc; ?> mb-6 leading-relaxed">Leave without 15 days’ prior notice (EL) or without medical certificate (SL) is treated as <strong class="text-slate-700">Unpaid Leave (UPL)</strong> with payout deduction. Submit a request for record-keeping.</p>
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
                    <div class="flex flex-wrap gap-3 mt-7 pt-5 <?php echo $border_class; ?> border-t">
                        <button type="submit" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_primary; ?>">Apply for Unscheduled Leave</button>
                        <button type="button" id="unscheduledLeaveModalClose" class="px-6 py-3 font-black text-[0.65rem] uppercase tracking-widest rounded-xl transition <?php echo $btn_cancel; ?>">Cancel</button>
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
                .then(function(r) {
                    return r.text().then(function(text) {
                        var data;
                        try {
                            data = JSON.parse(text);
                        } catch (e) {
                            throw new Error(text && text.length ? text.replace(/<[^>]+>/g, '').slice(0, 300) : ('Server error (HTTP ' + r.status + ')'));
                        }
                        if (!r.ok) {
                            throw new Error(data.message || ('HTTP ' + r.status));
                        }
                        return data;
                    });
                })
                .then(function(data) {
                    alert(data.message || (data.ok ? 'Submitted.' : 'Error.'));
                    if (data.ok) { closeFn(); form.reset(); updateNoOfDays(); }
                })
                .catch(function(err) {
                    alert(err.message ? err.message : 'Request failed.');
                });
        });
    }
    submitLeaveForm('leaveApplyForm', closeApplyModal);
    submitLeaveForm('unscheduledLeaveForm', closeUnscheduledModal);
})();
</script>
