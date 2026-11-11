<!-- Bank Details Modal Component -->
<div id="bankDetailsModal" class="fixed inset-0 z-[100] hidden" aria-modal="true" role="dialog">
    <!-- Backdrop with fade transition -->
    <div class="absolute inset-0 bg-black/0 transition-all duration-300" id="bankDetailsBackdrop"></div>
    
    <!-- Modal Container -->
    <div class="relative z-10 min-h-full flex items-center justify-center p-4">
        <!-- Panel with scale and opacity transitions -->
        <div class="w-full max-w-md rounded-3xl border border-white/50 bg-white/95 backdrop-blur-xl shadow-2xl overflow-hidden transform scale-95 opacity-0 transition-all duration-300 ease-out" id="bankDetailsModalContent">
            
            <!-- Header -->
            <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-slate-50 to-slate-100/50">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-800">Bank & Salary Details</h3>
                    <p id="bankDetailsModalSubtitle" class="text-[10px] font-black text-slate-400 uppercase tracking-widest mt-1">Staff Name</p>
                </div>
                <button type="button" id="bankDetailsCloseBtn" class="w-8 h-8 rounded-xl flex items-center justify-center bg-white border border-slate-200 text-slate-400 hover:text-slate-800 hover:border-slate-300 shadow-sm transition-all">&times;</button>
            </div>
            
            <!-- Loading Indicator -->
            <div id="bankDetailsLoading" class="p-8 flex flex-col items-center justify-center gap-3">
                <svg class="animate-spin h-6 w-6 text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Retrieving Details...</span>
            </div>

            <!-- Form -->
            <form id="bankDetailsForm" class="hidden p-6 space-y-5">
                <input type="hidden" id="bankDetailsUserId" name="user_id">
                <input type="hidden" id="bankDetailsSalaryMonth" name="salary_month">
                
                <p class="text-[10px] text-slate-400 font-semibold leading-relaxed -mt-1">Bank Name, Account Number &amp; IFSC Code are saved once and apply to every month automatically.</p>

                <div>
                    <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5" for="bank_name">Bank Name</label>
                    <input type="text" id="bank_name" name="bank_name" required
                        class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 bg-white text-slate-800 transition-all"
                        placeholder="e.g. HDFC Bank">
                </div>

                <div>
                    <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5" for="account_number">Account Number</label>
                    <input type="text" id="account_number" name="account_number" required
                        class="w-full px-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 bg-white text-slate-800 transition-all"
                        placeholder="e.g. 50100123456789" pattern="\d{9,18}" title="Account number should be 9 to 18 digits.">
                </div>

                <div>
                    <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5" for="ifsc_code">IFSC Code</label>
                    <input type="text" id="ifsc_code" name="ifsc_code" required
                        class="w-full px-4 py-2.5 text-xs font-mono font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 bg-white text-slate-800 transition-all"
                        placeholder="e.g. HDFC0000123" pattern="^[A-Za-z]{4}0[A-Za-z0-9]{6}$" title="IFSC must be 11 characters (e.g. HDFC0000123: 4 letters, 0, and 6 alphanumeric digits)">
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5" for="bank_monthly_salary">Monthly Salary (₹) <span class="normal-case font-semibold text-slate-300">— this month only</span></label>
                    <div class="relative">
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 font-bold text-xs">₹</span>
                        <input type="number" id="bank_monthly_salary" name="monthly_salary" required min="0" step="100"
                            class="w-full pl-8 pr-4 py-2.5 text-xs font-bold border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/10 bg-white text-slate-800 transition-all"
                            placeholder="0.00">
                    </div>
                </div>
                
                <!-- Footer / Action Buttons -->
                <div class="pt-5 border-t border-slate-100 flex items-center justify-end gap-2.5">
                    <button type="button" id="bankDetailsCancelBtn"
                        class="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-500 hover:text-slate-800 rounded-xl font-bold text-xs shadow-sm transition-all">Cancel</button>
                    <button type="submit" id="bankDetailsSaveBtn"
                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-bold text-xs shadow-sm transition-all flex items-center gap-2">
                        <span id="bankDetailsBtnText">Save Details</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Fallback Dynamic Toast System -->
<div id="bankDetailsToast"
    class="fixed bottom-6 right-6 z-[110] hidden px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-2xl border transition-all duration-300 transform translate-y-2 opacity-0">
</div>

<script>
(function() {
    var modal = document.getElementById('bankDetailsModal');
    var backdrop = document.getElementById('bankDetailsBackdrop');
    var panel = document.getElementById('bankDetailsModalContent');
    var closeBtn = document.getElementById('bankDetailsCloseBtn');
    var cancelBtn = document.getElementById('bankDetailsCancelBtn');
    var form = document.getElementById('bankDetailsForm');
    var loading = document.getElementById('bankDetailsLoading');
    var subtitle = document.getElementById('bankDetailsModalSubtitle');
    
    var inputUserId = document.getElementById('bankDetailsUserId');
    var inputSalaryMonth = document.getElementById('bankDetailsSalaryMonth');
    var inputBankName = document.getElementById('bank_name');
    var inputAccNum = document.getElementById('account_number');
    var inputIfsc = document.getElementById('ifsc_code');
    var inputSalary = document.getElementById('bank_monthly_salary');
    var saveBtn = document.getElementById('bankDetailsSaveBtn');
    var btnText = document.getElementById('bankDetailsBtnText');
    
    // Custom Toast Helper
    function showBankToast(msg, ok) {
        // Try page-specific toast first
        if (typeof window.showToast === 'function') {
            window.showToast(msg, ok);
            return;
        }
        
        var t = document.getElementById('bankDetailsToast');
        if (!t) return;
        t.textContent = msg;
        
        t.className = 'fixed bottom-6 right-6 z-[110] px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-widest shadow-2xl border transition-all duration-300 transform ' +
            (ok ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-red-50 text-red-700 border-red-200');
        
        t.classList.remove('hidden');
        
        requestAnimationFrame(function() {
            t.classList.remove('translate-y-2', 'opacity-0');
            t.classList.add('translate-y-0', 'opacity-100');
        });
        
        setTimeout(function () {
            t.classList.remove('translate-y-0', 'opacity-100');
            t.classList.add('translate-y-2', 'opacity-0');
            setTimeout(function() {
                t.classList.add('hidden');
            }, 300);
        }, 2500);
    }
    
    function closeModal() {
        if (!modal) return;
        
        backdrop.className = 'absolute inset-0 bg-black/0 transition-all duration-300';
        panel.classList.remove('scale-100', 'opacity-100');
        panel.classList.add('scale-95', 'opacity-0');
        
        setTimeout(function() {
            modal.classList.add('hidden');
        }, 300);
    }
    
    window.openBankDetailsModal = function(userId, userName, month) {
        if (!modal) return;
        if (!month) {
            console.error('Month parameter is missing for bank details modal.');
            return;
        }
        
        // Reset view
        subtitle.textContent = userName + ' (' + month + ')';
        inputUserId.value = userId;
        inputSalaryMonth.value = month;
        form.classList.add('hidden');
        loading.classList.remove('hidden');
        
        // Set buttons default state
        saveBtn.disabled = false;
        btnText.textContent = 'Save Details';
        
        // Show container and animate in
        modal.classList.remove('hidden');
        
        requestAnimationFrame(function() {
            backdrop.className = 'absolute inset-0 bg-black/60 transition-all duration-300';
            panel.classList.remove('scale-95', 'opacity-0');
            panel.classList.add('scale-100', 'opacity-100');
        });
        
        // Fetch current details
        fetch('ajax_staff_bank_details.php?action=get&user_id=' + userId + '&salary_month=' + encodeURIComponent(month))
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok && d.data) {
                    inputBankName.value = d.data.bank_name || '';
                    inputAccNum.value = d.data.account_number || '';
                    inputIfsc.value = d.data.ifsc_code || '';
                    inputSalary.value = d.data.monthly_salary !== undefined ? parseFloat(d.data.monthly_salary) : '';
                    
                    loading.classList.add('hidden');
                    form.classList.remove('hidden');
                } else {
                    showBankToast(d.message || 'Failed to retrieve details', false);
                    closeModal();
                }
            })
            .catch(function() {
                showBankToast('Network error loading details', false);
                closeModal();
            });
    };
    
    // Close events
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    backdrop.addEventListener('click', closeModal);
    
    // Submit form
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        var userId = inputUserId.value;
        var month = inputSalaryMonth.value;
        var bankName = inputBankName.value.trim();
        var accNum = inputAccNum.value.trim();
        var ifsc = inputIfsc.value.trim().toUpperCase();
        var salary = parseFloat(inputSalary.value) || 0;
        
        if (!bankName || !accNum || !ifsc) {
            showBankToast('All fields are required', false);
            return;
        }
        
        saveBtn.disabled = true;
        btnText.textContent = 'Saving...';
        
        var fd = new FormData();
        fd.append('action', 'save');
        fd.append('user_id', userId);
        fd.append('salary_month', month);
        fd.append('bank_name', bankName);
        fd.append('account_number', accNum);
        fd.append('ifsc_code', ifsc);
        fd.append('monthly_salary', salary);
        
        fetch('ajax_staff_bank_details.php', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.ok) {
                    showBankToast('Bank and salary details saved', true);
                    
                    // Proactively update salary on UI if we are in it_salary_management.php
                    var salaryInput = document.querySelector('input.salary-input[data-uid="' + userId + '"]');
                    if (salaryInput) {
                        salaryInput.value = salary.toFixed(2);
                    }
                    
                    setTimeout(closeModal, 600);
                } else {
                    saveBtn.disabled = false;
                    btnText.textContent = 'Save Details';
                    showBankToast(d.message || 'Failed to save', false);
                }
            })
            .catch(function() {
                saveBtn.disabled = false;
                btnText.textContent = 'Save Details';
                showBankToast('Network error saving details', false);
            });
    });
})();
</script>
