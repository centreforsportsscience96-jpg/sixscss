<?php
require_once __DIR__ . '/config/db.php';
// Section visibility is controlled from IT Control Panel (joining_form_settings).
$section_1_enabled = true;
$section_2_enabled = true;
$conn = null;
$servername = DB_HOST;
$username = DB_USER;
$password = DB_PASS;
$dbname = DB_NAME;
$conn = @new mysqli($servername, $username, $password, $dbname);
if (!$conn->connect_error) {
    $t = $conn->query("SELECT setting_key, setting_value FROM joining_form_settings WHERE setting_key IN ('section_1_enabled','section_2_enabled')");
    if ($t && $t->num_rows > 0) {
        while ($r = $t->fetch_assoc()) {
            if ($r['setting_key'] === 'section_1_enabled') $section_1_enabled = (int)$r['setting_value'] === 1;
            if ($r['setting_key'] === 'section_2_enabled') $section_2_enabled = (int)$r['setting_value'] === 1;
        }
    }
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="CSS Platform">
    <title>Joining Information Form</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/css/intlTelInput.css">
    <style>
        @media print {
            .no-print { display: none; }
            body { background-color: white; }
            .form-container { box-shadow: none; border: none; margin: 0; padding: 0; }
        }
        input:focus { outline: none; border-bottom-color: #2563eb !important; }
        .border-dotted-custom { border-bottom: 2px dotted #e5e7eb; }
        .iti { width: 100%; }
        .iti__input { width: 100% !important; }
    
        @supports (padding-top: env(safe-area-inset-top)) {
            body {
                padding-top: env(safe-area-inset-top);
                padding-bottom: env(safe-area-inset-bottom);
                padding-left: env(safe-area-inset-left);
                padding-right: env(safe-area-inset-right);
            }
        }
        * { -webkit-tap-highlight-color: transparent; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased min-h-screen py-8 px-4 font-sans relative">
    <?php
    $form_success = isset($_GET['success']) && $_GET['success'] === '1';
    $form_error = isset($_GET['error']);
    if ($form_success): ?>
    <div class="max-w-4xl mx-auto mb-4 p-4 bg-green-100 border border-green-500 text-green-800 rounded-xl text-center">Registration submitted successfully.</div>
    <?php endif; ?>
    <?php if ($form_error): ?>
    <div class="max-w-4xl mx-auto mb-4 p-4 bg-red-100 border border-red-500 text-red-800 rounded-xl text-center"><?php echo (isset($_GET['error']) && $_GET['error'] === 'duplicate') ? 'This person is already registered.' : 'Something went wrong. Please try again and ensure Full Name is filled.'; ?></div>
    <?php endif; ?>

    <div class="max-w-4xl mx-auto bg-white shadow-2xl rounded-xl overflow-hidden form-container">
        <form method="post" action="submit_joining_form.php">
        <!-- Header -->
        <div class="border-b border-gray-100 p-8 text-center relative">
            <div class="flex items-center justify-center gap-2 mb-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-blue-600"><rect width="16" height="16" x="4" y="4" rx="2"/><path d="M9 22v-4h6v4"/><path d="M8 4v.01"/><path d="M16 4v.01"/><path d="M12 4v.01"/><path d="M12 20v.01"/></svg>
                <h1 class="text-2xl font-bold uppercase tracking-widest border-b-2 border-black inline-block">Joining Information</h1>
            </div>

            <div class="mt-6 flex justify-center text-sm">
                <div class="flex items-center gap-2 max-w-xs w-full">
                    <label class="font-semibold whitespace-nowrap">Joining Date <span class="text-red-500">*</span>:</label>
                    <input type="date" name="joining_date" required class="w-full border-b border-gray-400 py-1 focus:border-blue-500 transition-colors bg-transparent">
                </div>
            </div>
        </div>

        <div class="p-8 space-y-10">
            <?php if ($section_1_enabled): ?>
            <!-- SECTION 1: Personal Details + Employment -->
            <section>
                <div class="flex items-center gap-2 mb-4">
                    <span class="bg-blue-600 text-white px-3 py-1 rounded text-xs font-bold uppercase">Section 1</span>
                </div>
                <div class="flex items-center gap-2 mb-6">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-500"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    <h2 class="text-lg font-bold text-[#0a192f]">Personal Details</h2>
                </div>

                <div class="grid grid-cols-1 gap-6">
                    <div>
                        <label class="block text-sm font-semibold mb-1">Full Name <span class="text-red-500">*</span></label>
                        <input type="text" name="full_name" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="Enter your full name">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold mb-1">Date of Birth <span class="text-red-500">*</span></label>
                            <input type="date" name="dob" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-3">Gender <span class="text-red-500">*</span></label>
                            <div class="flex gap-6">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="gender" value="Male" class="w-4 h-4 text-blue-600" required> <span>Male</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="gender" value="Female" class="w-4 h-4 text-blue-600"> <span>Female</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="radio" name="gender" value="Other" class="w-4 h-4 text-blue-600"> <span>Other</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold mb-1">Contact Number <span class="text-red-500">*</span></label>
                            <div class="border-b border-gray-300 focus-within:border-blue-500 transition-colors">
                                <input type="tel" id="contact_number_input" required class="w-full py-2 border-0 focus:ring-0 focus:outline-none">
                                <input type="hidden" name="contact_number" id="contact_number_hidden">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1">Email Address <span class="text-red-500">*</span></label>
                            <input type="email" name="email" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="example@domain.com">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold mb-1">Blood Group <span class="text-red-500">*</span></label>
                        <select name="blood_group" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors bg-transparent">
                            <option value="">Select blood group</option>
                            <option value="A+">A+</option>
                            <option value="A-">A-</option>
                            <option value="B+">B+</option>
                            <option value="B-">B-</option>
                            <option value="AB+">AB+</option>
                            <option value="AB-">AB-</option>
                            <option value="O+">O+</option>
                            <option value="O-">O-</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold mb-2">Permanent Address <span class="text-red-500">*</span></label>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs text-slate-500 mb-0.5">Address Line 1 <span class="text-red-500">*</span></label>
                                <input type="text" name="permanent_address_line1" id="permanent_address_line1" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="Street, building, area">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-500 mb-0.5">Address Line 2</label>
                                <input type="text" name="permanent_address_line2" id="permanent_address_line2" class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="Landmark, floor (optional)">
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">Postal code <span class="text-red-500">*</span></label>
                                    <input type="text" name="permanent_postal_code" id="permanent_postal_code" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="6-digit PIN code" maxlength="6" inputmode="numeric" pattern="[0-9]*">
                                    <p class="text-xs text-slate-500 mt-0.5">City, State & Country will auto-fill from PIN</p>
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">City <span class="text-red-500">*</span></label>
                                    <input type="text" name="permanent_city" id="permanent_city" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="Auto-filled from PIN">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">State <span class="text-red-500">*</span></label>
                                    <input type="text" name="permanent_state" id="permanent_state" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="Auto-filled from PIN">
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">Country <span class="text-red-500">*</span></label>
                                    <input type="text" name="permanent_country" id="permanent_country" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="Auto-filled from PIN">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold mb-1">Present Address <span class="text-red-500">*</span></label>
                        <label class="flex items-center gap-2 mb-3 cursor-pointer text-sm text-gray-600">
                            <input type="checkbox" id="same_as_permanent" name="same_as_permanent" value="1" class="w-4 h-4 rounded text-blue-600">
                            <span>Present address is same as permanent address</span>
                        </label>
                        <div class="space-y-4">
                            <div>
                                <label class="block text-xs text-slate-500 mb-0.5">Address Line 1 <span class="text-red-500">*</span></label>
                                <input type="text" name="present_address_line1" id="present_address_line1" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                            </div>
                            <div>
                                <label class="block text-xs text-slate-500 mb-0.5">Address Line 2</label>
                                <input type="text" name="present_address_line2" id="present_address_line2" class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">Postal code <span class="text-red-500">*</span></label>
                                    <input type="text" name="present_postal_code" id="present_postal_code" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="6-digit PIN code" maxlength="6" inputmode="numeric" pattern="[0-9]*">
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">City <span class="text-red-500">*</span></label>
                                    <input type="text" name="present_city" id="present_city" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                                </div>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">State <span class="text-red-500">*</span></label>
                                    <input type="text" name="present_state" id="present_state" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                                </div>
                                <div>
                                    <label class="block text-xs text-slate-500 mb-0.5">Country <span class="text-red-500">*</span></label>
                                    <input type="text" name="present_country" id="present_country" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Employment Details (still Section 1) -->
            <section>
                <div class="flex items-center gap-2 mb-6">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-500"><rect width="20" height="14" x="2" y="7" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                    <h2 class="text-lg font-bold text-[#0a192f]">Employment Details</h2>
                </div>

                <div class="space-y-6">
                    <div>
                        <label class="block text-sm font-semibold mb-1">Position / Job Title <span class="text-red-500">*</span></label>
                        <input type="text" name="position_job_title" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors" placeholder="e.g. Physiotherapy, Strength and Conditioning, etc.,">
                    </div>

                    <div>
                        <label class="block text-sm font-semibold mb-3">Type of Employment <span class="text-red-500">*</span></label>
                        <div class="flex flex-wrap gap-6">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="employment_type[]" value="Full-Time" class="w-4 h-4 rounded text-blue-600"> <span>Full-Time</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="employment_type[]" value="Part-Time" class="w-4 h-4 rounded text-blue-600"> <span>Part-Time</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="employment_type[]" value="Contract" class="w-4 h-4 rounded text-blue-600"> <span>Contract</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="employment_type[]" value="Intern" class="w-4 h-4 rounded text-blue-600"> <span>Intern</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="employment_type[]" value="Consulting" class="w-4 h-4 rounded text-blue-600"> <span>Consulting</span>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-semibold mb-1">Department <span class="text-red-500">*</span></label>
                        <select name="department" required class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors bg-transparent">
                            <option value="">Select department</option>
                            <option value="Physiotherapy">Physiotherapy</option>
                            <option value="Psychology">Psychology</option>
                            <option value="Strength and Conditioning">Strength and Conditioning</option>
                            <option value="Physiology">Physiology</option>
                            <option value="Biomechanics">Biomechanics</option>
                            <option value="Nutrition">Nutrition</option>
                            <option value="Admin / frontdesk">Admin / frontdesk</option>
                            <option value="IT">IT</option>
                            <option value="Management">Management</option>
                        </select>
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <?php if ($section_2_enabled): ?>
            <?php if ($section_1_enabled): ?><hr class="border-gray-100"><?php endif; ?>

            <!-- SECTION 2: Documents -->
            <section>
                <div class="flex items-center gap-2 mb-4">
                    <span class="bg-blue-600 text-white px-3 py-1 rounded text-xs font-bold uppercase">Section 2</span>
                </div>
                <div class="flex items-center gap-2 mb-6">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-500"><path d="M15.5 2H8.6c-.4 0-.8.2-1.1.5-.3.3-.5.7-.5 1.1v12.8c0 .4.2.8.5 1.1.3.3.7.5 1.1.5h9.8c.4 0 .8-.2 1.1-.5.3-.3.5-.7.5-1.1V6.5L15.5 2z"/><path d="M3 7.6v12.8c0 .4.2.8.5 1.1.3.3.7.5 1.1.5h9.8"/><path d="M15 2v5h5"/></svg>
                    <h2 class="text-lg font-bold text-[#0a192f]">Documents Submitted <span class="text-sm font-normal text-slate-500">(Check all that apply)</span></h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="Resume" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">Resume</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="ID Proof (e.g., Aadhaar, Passport, DL)" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">ID Proof (e.g., Aadhaar, Passport, DL)</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="Address Proof" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">Address Proof</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="Educational Certificates" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">Educational Certificates</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="Experience Letters (if applicable)" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">Experience Letters (if applicable)</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="Passport-size Photos" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">Passport-size Photos</span>
                    </label>
                    <label class="flex items-center gap-3 p-3 rounded-lg border border-gray-100 hover:bg-gray-50 transition-colors cursor-pointer">
                        <input type="checkbox" name="documents[]" value="PAN Card" class="w-5 h-5 rounded border-gray-300 text-blue-600">
                        <span class="text-sm">PAN Card</span>
                    </label>
                </div>
            </section>

            <!-- Bank Details -->
            <section>
                <div class="flex items-center gap-2 mb-6">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-500"><path d="M3 22h18"/><path d="M6 18v-7"/><path d="M10 18v-7"/><path d="M14 18v-7"/><path d="M18 18v-7"/><path d="m2 11 10-9 10 9"/><path d="M6 11h12"/></svg>
                    <h2 class="text-lg font-bold text-[#0a192f]">Bank Details</h2>
                </div>

                <div class="grid grid-cols-1 gap-6">
                    <div>
                        <label class="block text-sm font-semibold mb-1">Bank Name</label>
                        <input type="text" name="bank_name" class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold mb-1">Account Holder Name</label>
                        <input type="text" name="account_holder_name" class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-semibold mb-1">Account Number</label>
                            <input type="text" name="account_number" class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold mb-1">IFSC Code</label>
                            <input type="text" name="ifsc_code" class="w-full border-b border-gray-300 py-2 focus:border-blue-500 transition-colors">
                        </div>
                    </div>
                </div>
            </section>

            <!-- Declaration -->
            <section class="bg-blue-50 p-6 rounded-xl border border-blue-100">
                <div class="flex items-start gap-3 mb-8">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-blue-600 mt-1 flex-shrink-0"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <p class="text-sm italic text-gray-700 leading-relaxed">
                        <span class="font-bold uppercase not-italic">Declaration:</span> I hereby declare that the information provided above is true and accurate to the best of my knowledge. I understand that any false information may lead to disciplinary action or termination of employment.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-12 pt-4">
                    <div class="space-y-4">
                        <div class="border-b border-gray-400 pb-2 h-10"></div>
                        <div class="flex justify-between items-end">
                            <label class="text-sm font-bold">Employee Signature</label>
                            <div class="flex items-center gap-2">
                                <span class="text-xs uppercase font-semibold">Date:</span>
                                <input type="date" name="employee_signature_date" class="border-b border-gray-400 text-xs py-1">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="border-b border-gray-400 pb-2 h-10"></div>
                        <div class="flex justify-between items-end">
                            <label class="text-sm font-bold">HR Representative Name & Signature</label>
                            <div class="flex items-center gap-2">
                                <span class="text-xs uppercase font-semibold">Date:</span>
                                <input type="date" name="hr_signature_date" class="border-b border-gray-400 text-xs py-1">
                            </div>
                        </div>
                        <input type="text" name="hr_representative_name" class="w-full border-b border-gray-300 py-1 text-sm mt-2 focus:border-blue-500" placeholder="HR name (optional)">
                    </div>
                </div>
            </section>
            <?php endif; ?>

            <div class="flex justify-center gap-4 py-8 no-print">
                <button type="submit" class="bg-blue-600 text-white px-8 py-3 rounded-lg font-bold hover:bg-blue-700 transition-colors shadow-lg shadow-blue-200">
                    Submit Registration
                </button>
            </div>
        </div>
        </form>
    </div>

    <footer class="max-w-4xl mx-auto mt-8 text-center text-slate-500 text-xs no-print">
        &copy; 2026 HR Department. All rights reserved. Confidential Document.
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/intl-tel-input@18.2.1/build/js/intlTelInput.min.js"></script>
    <script>
    (function() {
        var cb = document.getElementById('same_as_permanent');
        var permFields = ['permanent_address_line1','permanent_address_line2','permanent_postal_code','permanent_city','permanent_state','permanent_country'];
        var presFields = ['present_address_line1','present_address_line2','present_postal_code','present_city','present_state','present_country'];
        if (!cb) return;
        function copyPermanentToPresent() {
            permFields.forEach(function(name, i) {
                var p = document.getElementById(name);
                var s = document.getElementById(presFields[i]);
                if (p && s) s.value = p.value;
            });
        }
        function clearPresent() {
            presFields.forEach(function(name) {
                var s = document.getElementById(name);
                if (s) s.value = '';
            });
        }
        cb.addEventListener('change', function() {
            if (this.checked) copyPermanentToPresent(); else clearPresent();
        });
    })();
    (function() {
        function fetchPincode(pincode, setCity, setState, setCountry) {
            var pin = String(pincode).replace(/\D/g, '').slice(0, 6);
            if (pin.length !== 6) return;
            fetch('https://api.postalpincode.in/pincode/' + pin)
                .then(function(r) { return r.json(); })
                .then(function(arr) {
                    if (!arr || !arr[0] || arr[0].Status !== 'Success' || !arr[0].PostOffice || !arr[0].PostOffice.length) return;
                    var po = arr[0].PostOffice[0];
                    if (setCity) setCity.value = po.District || po.Name || '';
                    if (setState) setState.value = po.State || '';
                    if (setCountry) setCountry.value = po.Country || 'India';
                })
                .catch(function() {});
        }
        var permPin = document.getElementById('permanent_postal_code');
        if (permPin) {
            permPin.addEventListener('blur', function() {
                fetchPincode(this.value, document.getElementById('permanent_city'), document.getElementById('permanent_state'), document.getElementById('permanent_country'));
            });
        }
        var presPin = document.getElementById('present_postal_code');
        if (presPin) {
            presPin.addEventListener('blur', function() {
                fetchPincode(this.value, document.getElementById('present_city'), document.getElementById('present_state'), document.getElementById('present_country'));
            });
        }
    })();
    (function() {
        var input = document.getElementById('contact_number_input');
        var hidden = document.getElementById('contact_number_hidden');
        if (!input || !hidden || typeof intlTelInput === 'undefined') return;
        window.contactTelInput = intlTelInput(input, {
            initialCountry: 'in',
            preferredCountries: ['in', 'us', 'gb', 'ae', 'au', 'sg'],
            separateDialCode: false,
            utilsScript: ''
        });
        function syncContactToHidden() {
            var iti = window.contactTelInput;
            if (!iti) return;
            var d = iti.getSelectedCountryData();
            var n = (input.value || '').trim().replace(/\s+/g, ' ');
            hidden.value = (d.dialCode && n) ? '+' + d.dialCode + ' ' + n : '';
        }
        input.addEventListener('blur', syncContactToHidden);
        input.addEventListener('change', syncContactToHidden);
        document.querySelector('form').addEventListener('submit', function() { syncContactToHidden(); });
    })();
    (function() {
        var form = document.querySelector('form');
        if (!form) return;
        form.addEventListener('submit', function(e) {
            var cbs = form.querySelectorAll('input[name="employment_type[]"]');
            var any = false;
            for (var i = 0; i < cbs.length; i++) { if (cbs[i].checked) { any = true; break; } }
            if (!any) {
                e.preventDefault();
                alert('Please select at least one Type of Employment.');
                return false;
            }
        });
    })();
    </script>
</body>
</html>

