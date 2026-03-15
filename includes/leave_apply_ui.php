<?php
// Leave buttons and Apply for Leave / Unscheduled Leave modals for Specialist, Front Desk, IT Support.
// Set $leave_apply_role before include: 'Specialist' | 'Admin' | 'IT Support'
$leave_apply_role = isset($leave_apply_role) ? $leave_apply_role : 'Specialist';
$is_slate = ($leave_apply_role === 'IT Support'); // IT uses slate theme
$btn_class = $is_slate ? 'px-4 py-2 rounded-xl font-medium border-2 transition bg-slate-700 border-slate-600 text-white hover:bg-slate-600' : 'px-4 py-2 rounded-xl font-medium border-2 transition bg-gray-700 border-gray-600 text-white hover:bg-gray-600';
$modal_bg = $is_slate ? 'bg-slate-800 border-slate-700' : 'bg-gray-800 border-gray-700';
$input_class = $is_slate ? 'w-full px-4 py-2 bg-slate-700 border border-slate-600 rounded-lg text-white focus:ring-2 focus:ring-amber-500 outline-none' : 'w-full px-4 py-2 bg-gray-700 border border-gray-600 rounded-lg text-white focus:ring-2 focus:ring-amber-500 focus:border-transparent';
$label_class = $is_slate ? 'block text-sm font-medium text-slate-400 mb-1' : 'block text-sm font-medium text-gray-400 mb-1';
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
                <h2 class="text-xl font-bold text-white border-b pb-3 mb-4 <?php echo $is_slate ? 'border-slate-600' : 'border-gray-700'; ?>">Apply for Leave</h2>
                <p class="text-xs <?php echo $is_slate ? 'text-slate-400' : 'text-gray-400'; ?> mb-4">CSSB Consultant Leave Policy: EL 15 days/year (min 15 days notice); SL 6 days/year (medical certificate mandatory); otherwise UPL.</p>
                <form id="leaveApplyForm">
                    <input type="hidden" name="leave_type" id="leaveApplyType" value="EL">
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
                    <div class="space-y-4">
                        <div>
                            <label for="uplStartDate" class="<?php echo $label_class; ?>">From date <span class="text-red-400">*</span></label>
                            <input type="date" id="uplStartDate" name="start_date" required class="<?php echo $input_class; ?>">
                        </div>
                        <div>
                            <label for="uplEndDate" class="<?php echo $label_class; ?>">To date <span class="text-red-400">*</span></label>
                            <input type="date" id="uplEndDate" name="end_date" required class="<?php echo $input_class; ?>">
                        </div>
                        <div>
                            <label for="uplReason" class="<?php echo $label_class; ?>">Reason</label>
                            <textarea id="uplReason" name="reason" rows="2" class="<?php echo $input_class; ?> resize-none" placeholder="Reason for unscheduled leave"></textarea>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3 mt-6 pt-4 <?php echo $is_slate ? 'border-slate-600' : 'border-gray-700'; ?> border-t">
                        <button type="submit" class="px-5 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium rounded-lg transition">Submit</button>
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

    function openApplyModal() {
        if (leaveApplyModal) leaveApplyModal.classList.remove('hidden');
    }
    function closeApplyModal() {
        if (leaveApplyModal) leaveApplyModal.classList.add('hidden');
    }
    function openUnscheduledModal() {
        if (unscheduledModal) unscheduledModal.classList.remove('hidden');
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
            fd.set('start_date', (formId === 'leaveApplyForm' ? document.getElementById('leaveStartDate') : document.getElementById('uplStartDate')).value);
            fd.set('end_date', (formId === 'leaveApplyForm' ? document.getElementById('leaveEndDate') : document.getElementById('uplEndDate')).value);
            fd.set('reason', (formId === 'leaveApplyForm' ? document.getElementById('leaveReason') : document.getElementById('uplReason')).value);
            if (formId === 'leaveApplyForm') {
                var cert = document.getElementById('medicalCertificate');
                if (cert && cert.files && cert.files.length) fd.append('medical_certificate', cert.files[0]);
            }
            fetch('save_leave_application.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    alert(data.message || (data.ok ? 'Submitted.' : 'Error.'));
                    if (data.ok) { closeFn(); form.reset(); }
                })
                .catch(function() { alert('Request failed.'); });
        });
    }
    submitLeaveForm('leaveApplyForm', closeApplyModal);
    submitLeaveForm('unscheduledLeaveForm', closeUnscheduledModal);
})();
</script>
