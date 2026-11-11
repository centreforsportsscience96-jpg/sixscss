<?php
require_once __DIR__ . '/db.php';
/**
 * Floating FAQ & Roles Icons
 * Included in sidebars to provide quick help and role descriptions.
 */
if (isset($hide_floating_faq) && $hide_floating_faq === true) return;
if (defined('FLOATING_FAQ_RENDERED')) return;
define('FLOATING_FAQ_RENDERED', true);

// Use a private connection to avoid conflicts with global $conn (which may be closed)
$faq_conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if (!$faq_conn) return;

// 1. Verify table exists
$table_check = @mysqli_query($faq_conn, "SHOW TABLES LIKE 'app_faq_roles'");
if (!$table_check || mysqli_num_rows($table_check) === 0) {
    mysqli_close($faq_conn);
    return;
}

$current_role = $active_role ?? $_SESSION['role'] ?? 'Front Desk';
$current_role_trimmed = trim((string)$current_role);

// Exclude Admin and Frontdesk from floating FAQ and roles icons
$current_role_lower = strtolower($current_role_trimmed);
if (in_array($current_role_lower, ['admin', 'front desk', 'frontdesk', 'admin/frontdesk', 'front desk/admin', 'admin / front desk'], true)) {
    mysqli_close($faq_conn);
    return;
}

// 2. Mapping logic
$is_admin_staff = false;
$admin_identifiers = ['Admin', 'Front', 'Desk', 'Counsellor', 'Reception', 'Billing', 'Staff', 'IT Support', 'Director', 'Head', 'Support', 'Frontdesk'];

foreach ($admin_identifiers as $idnt) {
    if (stripos($current_role_trimmed, $idnt) !== false) {
        $is_admin_staff = true;
        break;
    }
}

// Build a list of potential target roles
$target_roles = ["'" . mysqli_real_escape_string($faq_conn, $current_role_trimmed) . "'"];
if ($is_admin_staff) {
    if ($current_role_trimmed !== 'Front Desk') $target_roles[] = "'Front Desk'";
    if ($current_role_trimmed !== 'Admin') $target_roles[] = "'Admin'";
}
if (stripos($current_role_trimmed, 'Intern') !== false) {
    if ($current_role_trimmed !== 'Intern') $target_roles[] = "'Intern'";
}
if (stripos($current_role_trimmed, 'Specialist') !== false || $current_role_trimmed === 'Centre Head') {
    if ($current_role_trimmed !== 'Specialist') $target_roles[] = "'Specialist'";
}
if (stripos($current_role_trimmed, 'Athlete') !== false || stripos($current_role_trimmed, 'Visitor') !== false) {
    if ($current_role_trimmed !== 'Athlete') $target_roles[] = "'Athlete'";
}
$target_list = implode(',', array_unique($target_roles));

// 3. Fetch items
$float_items = [];
$res = @mysqli_query($faq_conn, "SELECT * FROM app_faq_roles WHERE target_role IN ($target_list) ORDER BY FIELD(target_role, $target_list), item_type, sort_order, id");

if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $float_items[] = $row;
    }
}

// Clean up connection immediately
mysqli_close($faq_conn);

$float_faqs = array_filter($float_items, function($i) { return ($i['item_type'] ?? '') === 'FAQ'; });
$float_roles = array_filter($float_items, function($i) { return ($i['item_type'] ?? '') === 'ROLE'; });

if (empty($float_faqs) && empty($float_roles)) return;

// 4. Dynamic labels for UI
$faq_label = 'Staff FAQ';
if ($current_role_trimmed === 'Athlete' || $current_role_trimmed === 'Visitor') {
    $faq_label = 'Athlete FAQ';
} elseif (stripos($current_role_trimmed, 'Intern') !== false) {
    $faq_label = 'Intern FAQ';
} elseif (stripos($current_role_trimmed, 'Specialist') !== false) {
    $faq_label = 'Specialist FAQ';
}
?>

<!-- Floating UI Container -->
<div class="fixed bottom-6 right-6 z-[9999] flex flex-col gap-3 pointer-events-none">
    <?php if (!empty($float_faqs)): ?>
    <button type="button" onclick="toggleFloatModal('faq')" class="pointer-events-auto w-14 h-14 bg-blue-600 text-white rounded-full shadow-2xl flex items-center justify-center hover:scale-110 hover:bg-blue-700 transition-all group relative" title="View FAQs">
        <span class="text-2xl">❓</span>
        <span class="absolute right-full mr-3 px-3 py-1 bg-slate-800 text-white text-xs font-bold rounded-lg opacity-0 group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl"><?= $faq_label ?></span>
    </button>
    <?php endif; ?>

    <?php if (!empty($float_roles)): ?>
    <button type="button" onclick="toggleFloatModal('roles')" class="pointer-events-auto w-14 h-14 bg-purple-600 text-white rounded-full shadow-2xl flex items-center justify-center hover:scale-110 hover:bg-purple-700 transition-all group relative" title="View Roles">
        <span class="text-2xl">🛡️</span>
        <span class="absolute right-full mr-3 px-3 py-1 bg-slate-800 text-white text-xs font-bold rounded-lg opacity-0 group-hover:opacity-100 transition-opacity whitespace-nowrap shadow-xl">System Roles</span>
    </button>
    <?php endif; ?>
</div>

<!-- FAQ Modal -->
<div id="floatModalFaq" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[10000] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-[2rem] w-full max-w-2xl max-h-[85vh] shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-200">
        <div class="p-8 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-blue-50 to-white">
            <div>
                <h3 class="text-2xl font-black text-slate-800"><?= $faq_label ?></h3>
                <p class="text-xs font-bold text-blue-500 uppercase tracking-widest mt-1">Common Questions & Procedures</p>
            </div>
            <button onclick="toggleFloatModal('faq')" class="w-10 h-10 flex items-center justify-center rounded-xl bg-white border border-slate-100 text-slate-400 hover:text-red-500 hover:border-red-100 transition-all shadow-sm">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-8 custom-scrollbar space-y-6">
            <?php foreach ($float_faqs as $idx => $f): ?>
            <div class="group border-b border-slate-50 pb-6 last:border-0 last:pb-0">
                <div class="flex gap-4">
                    <span class="flex-shrink-0 w-8 h-8 rounded-lg bg-blue-50 text-blue-600 font-black text-sm flex items-center justify-center"><?= $idx + 1 ?></span>
                    <div class="flex-1">
                        <h4 class="font-bold text-slate-800 mb-2 leading-tight group-hover:text-blue-600 transition-colors"><?= htmlspecialchars($f['title']) ?></h4>
                        <div class="text-sm text-slate-600 leading-relaxed bg-slate-50/50 p-4 rounded-2xl border border-slate-100/50">
                            <?= nl2br(htmlspecialchars($f['content'])) ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="p-6 bg-slate-50 border-t border-slate-100 text-center">
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.2em]">End of Knowledge Base</p>
        </div>
    </div>
</div>

<!-- Roles Modal -->
<div id="floatModalRoles" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-[10000] hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-[2rem] w-full max-w-3xl max-h-[85vh] shadow-2xl overflow-hidden flex flex-col animate-in fade-in zoom-in duration-200">
        <div class="p-8 border-b border-slate-100 flex items-center justify-between bg-gradient-to-r from-purple-50 to-white">
            <div>
                <h3 class="text-2xl font-black text-slate-800">System Roles</h3>
                <p class="text-xs font-bold text-purple-500 uppercase tracking-widest mt-1">Access Levels & Responsibilities</p>
            </div>
            <button onclick="toggleFloatModal('roles')" class="w-10 h-10 flex items-center justify-center rounded-xl bg-white border border-slate-100 text-slate-400 hover:text-red-500 hover:border-red-100 transition-all shadow-sm">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <?php foreach ($float_roles as $r): ?>
                <div class="p-6 rounded-3xl bg-white border border-slate-100 shadow-sm hover:shadow-md transition-all relative overflow-hidden group">
                    <div class="absolute top-0 left-0 w-1 h-full bg-purple-500 opacity-20 group-hover:opacity-100 transition-opacity"></div>
                    <h4 class="font-black text-slate-800 mb-3 flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-purple-500"></span>
                        <?= htmlspecialchars($r['title']) ?>
                    </h4>
                    <div class="text-sm text-slate-600 leading-relaxed whitespace-pre-wrap">
                        <?= htmlspecialchars($r['content']) ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="p-6 bg-slate-50 border-t border-slate-100 text-center">
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.2em]">Contact IT Support for access changes</p>
        </div>
    </div>
</div>

<script>
    function toggleFloatModal(type) {
        const faqModal = document.getElementById('floatModalFaq');
        const rolesModal = document.getElementById('floatModalRoles');
        
        if (type === 'faq') {
            faqModal.classList.toggle('hidden');
            rolesModal.classList.add('hidden');
        } else if (type === 'roles') {
            rolesModal.classList.toggle('hidden');
            faqModal.classList.add('hidden');
        }
    }

    // Close on click outside
    window.addEventListener('click', function(e) {
        const faqModal = document.getElementById('floatModalFaq');
        const rolesModal = document.getElementById('floatModalRoles');
        if (e.target === faqModal) faqModal.classList.add('hidden');
        if (e.target === rolesModal) rolesModal.classList.add('hidden');
    });
</script>

<style>
    .custom-scrollbar::-webkit-scrollbar { width: 6px; }
    .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
    .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; border: 2px solid white; }
    .custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>
