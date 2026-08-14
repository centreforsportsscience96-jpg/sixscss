<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();
$hide_floating_faq = true;

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

// 1. Ensure the table exists
$conn->query("CREATE TABLE IF NOT EXISTS app_faq_roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    target_role VARCHAR(100) NOT NULL,
    item_type ENUM('FAQ', 'ROLE') NOT NULL,
    title TEXT NOT NULL,
    content TEXT NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_target_role (target_role),
    INDEX idx_item_type (item_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

// NEW: Unify "Admin" and "Frontdesk" into "Front Desk"
$conn->query("UPDATE app_faq_roles SET target_role = 'Front Desk' WHERE target_role IN ('Admin', 'Frontdesk')");

// 2. Initial Data Population (only if empty)
$check_empty = $conn->query("SELECT 1 FROM app_faq_roles LIMIT 1");
if ($check_empty && $check_empty->num_rows === 0) {
    require_once __DIR__ . '/includes/faq_initial_data.inc.php';

    $stmt = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES ('Front Desk', ?, ?, ?, ?)");
    
    $sort = 1;
    foreach ($initial_faqs as $faq) {
        $type = 'FAQ';
        $stmt->bind_param("sssi", $type, $faq[0], $faq[1], $sort);
        $stmt->execute();
        $sort++;
    }
    
    $sort = 1;
    foreach ($initial_roles as $role) {
        $type = 'ROLE';
        $stmt->bind_param("sssi", $type, $role[0], $role[1], $sort);
        $stmt->execute();
        $sort++;
    }
}

// NEW: Seed Intern FAQs from the system modal data if Intern module is empty
$check_intern = $conn->query("SELECT 1 FROM app_faq_roles WHERE target_role = 'Intern' LIMIT 1");
if ($check_intern && $check_intern->num_rows === 0) {
    include_once __DIR__ . '/includes/intern_faq_modal.php';
    if (isset($intern_faq_data) && !empty($intern_faq_data)) {
        $stmt_intern = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES ('Intern', 'FAQ', ?, ?, ?)");
        $si = 1;
        foreach ($intern_faq_data as $q => $a) {
            $stmt_intern->bind_param("ssi", $q, $a, $si);
            $stmt_intern->execute();
            $si++;
        }
        $stmt_intern->close();
    }
}

// NEW: Seed Athlete FAQs/Roles if empty
$check_athlete = $conn->query("SELECT 1 FROM app_faq_roles WHERE target_role = 'Athlete' LIMIT 1");
if ($check_athlete && $check_athlete->num_rows === 0) {
    include_once __DIR__ . '/includes/athlete_faq_initial_data.inc.php';
    if (isset($athlete_faqs) && !empty($athlete_faqs)) {
        $stmt_ath = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES ('Athlete', 'FAQ', ?, ?, ?)");
        $sa = 1;
        foreach ($athlete_faqs as $f) {
            $stmt_ath->bind_param("ssi", $f[0], $f[1], $sa);
            $stmt_ath->execute();
            $sa++;
        }
        $stmt_ath->close();
    }
    if (isset($athlete_roles) && !empty($athlete_roles)) {
        $stmt_ath_r = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES ('Athlete', 'ROLE', ?, ?, ?)");
        $sar = 1;
        foreach ($athlete_roles as $r) {
            $stmt_ath_r->bind_param("ssi", $r[0], $r[1], $sar);
            $stmt_ath_r->execute();
            $sar++;
        }
        $stmt_ath_r->close();
    }
}

// 3. Handle AJAX interactions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $response = ['success' => false, 'message' => 'Invalid action'];

    if ($action === 'save_item') {
        $id = (int)($_POST['id'] ?? 0);
        $target_role = trim($_POST['target_role'] ?? '');
        $item_type = $_POST['item_type'] ?? 'FAQ';
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);

        if ($target_role && $title) {
            if ($id > 0) {
                $stmt = $conn->prepare("UPDATE app_faq_roles SET target_role=?, item_type=?, title=?, content=?, sort_order=? WHERE id=?");
                $stmt->bind_param("ssssii", $target_role, $item_type, $title, $content, $sort_order, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO app_faq_roles (target_role, item_type, title, content, sort_order) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssi", $target_role, $item_type, $title, $content, $sort_order);
            }
            if ($stmt->execute()) {
                $response = ['success' => true, 'message' => 'Saved successfully'];
            }
        }
    } elseif ($action === 'delete_item') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare("DELETE FROM app_faq_roles WHERE id=?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) {
                $response = ['success' => true, 'message' => 'Deleted successfully'];
            }
        }
    }

    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// 4. Fetch Data
$target_roles_res = $conn->query("SELECT DISTINCT target_role FROM app_faq_roles ORDER BY target_role");
$db_roles = [];
if ($target_roles_res) while ($r = $target_roles_res->fetch_assoc()) $db_roles[] = $r['target_role'];

// Populate all relevant login/module options
$predefined = ['Front Desk', 'Intern', 'Specialist', 'Director', 'Coach', 'IT Support', 'Athlete'];
$target_roles = array_values(array_filter(array_unique(array_merge($predefined, $db_roles)), function($r) {
    return !in_array($r, ['Admin', 'Frontdesk']); // Remove legacy duplicates
}));
sort($target_roles);

if (empty($target_roles)) $target_roles = ['Front Desk'];

$selected_target_role = $_GET['role'] ?? $target_roles[0] ?? 'Front Desk';

$items_res = $conn->prepare("SELECT * FROM app_faq_roles WHERE target_role = ? ORDER BY item_type, sort_order, id");
$items_res->bind_param("s", $selected_target_role);
$items_res->execute();
$items = $items_res->get_result()->fetch_all(MYSQLI_ASSOC);

$it_nav_active = 'faq_roles';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ & Roles Management - IT Support</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
    </style>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">

    <?php include __DIR__ . '/includes/it_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden relative">
        <?php
        $it_header_title = 'FAQ & Roles Management';
        $it_header_subtitle = 'Manage help content and role descriptions for different modules.';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-8 custom-scrollbar">
            
            <div class="flex items-center justify-between mb-8">
                <div class="flex items-center gap-4">
                    <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Select Module/Login:</label>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($target_roles as $tr): ?>
                        <a href="?role=<?= urlencode($tr) ?>" 
                           class="px-4 py-2 rounded-xl text-sm font-semibold transition-all <?= $selected_target_role === $tr ? 'bg-blue-600 text-white shadow-lg shadow-blue-500/20' : 'bg-white text-slate-600 border border-slate-200 hover:border-blue-400' ?>">
                            <?= htmlspecialchars($tr) ?>
                        </a>
                        <?php endforeach; ?>
                        <button onclick="addNewRoleTab()" class="px-4 py-2 rounded-xl text-sm font-semibold bg-emerald-50 text-emerald-600 border border-emerald-200 hover:bg-emerald-100 transition-all">+ Add Module</button>
                    </div>
                </div>
                <button onclick="openModal()" class="px-6 py-2.5 bg-blue-600 text-white rounded-xl font-bold text-sm shadow-lg shadow-blue-500/20 hover:scale-[1.02] transition-all">
                    + Add New FAQ/Role
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- FAQs Column -->
                <div>
                    <h2 class="text-lg font-black text-slate-800 mb-6 flex items-center gap-2">
                        <span class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center text-sm">❓</span>
                        FAQs for <?= htmlspecialchars($selected_target_role) ?>
                    </h2>
                    <div class="space-y-4">
                        <?php 
                        $faqs = array_filter($items, function($i) { return $i['item_type'] === 'FAQ'; });
                        if (empty($faqs)): ?>
                        <div class="bg-white p-8 rounded-2xl border border-dashed border-slate-300 text-center text-slate-400">No FAQs added for this module yet.</div>
                        <?php else: foreach ($faqs as $f): ?>
                        <div class="group bg-white p-5 rounded-2xl border border-slate-100 shadow-sm hover:shadow-md transition-all">
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex-1">
                                    <h3 class="font-bold text-slate-800 mb-2"><?= htmlspecialchars($f['title']) ?></h3>
                                    <p class="text-sm text-slate-600 leading-relaxed"><?= nl2br(htmlspecialchars($f['content'])) ?></p>
                                </div>
                                <div class="flex flex-col gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button onclick="editItemFromBtn(this)" data-item='<?= htmlspecialchars(json_encode($f), ENT_QUOTES, 'UTF-8') ?>' class="p-2 bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors">✏️</button>
                                    <button onclick="deleteItem(<?= $f['id'] ?>)" class="p-2 bg-red-50 text-red-600 rounded-lg hover:bg-red-100 transition-colors">🗑️</button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <!-- Roles Column -->
                <div>
                    <h2 class="text-lg font-black text-slate-800 mb-6 flex items-center gap-2">
                        <span class="w-8 h-8 rounded-lg bg-purple-100 text-purple-600 flex items-center justify-center text-sm">🛡️</span>
                        Role Descriptions
                    </h2>
                    <div class="space-y-4">
                        <?php 
                        $roles = array_filter($items, function($i) { return $i['item_type'] === 'ROLE'; });
                        if (empty($roles)): ?>
                        <div class="bg-white p-8 rounded-2xl border border-dashed border-slate-300 text-center text-slate-400">No Roles added for this module yet.</div>
                        <?php else: foreach ($roles as $r): ?>
                        <div class="group bg-white p-5 rounded-2xl border border-slate-100 shadow-sm hover:shadow-md transition-all">
                            <div class="flex items-start justify-between gap-4">
                                <div class="flex-1">
                                    <h3 class="font-bold text-slate-800 mb-2 flex items-center gap-2">
                                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500"></span>
                                        <?= htmlspecialchars($r['title']) ?>
                                    </h3>
                                    <p class="text-sm text-slate-600 leading-relaxed whitespace-pre-wrap"><?= htmlspecialchars($r['content']) ?></p>
                                </div>
                                <div class="flex flex-col gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                    <button onclick="editItemFromBtn(this)" data-item='<?= htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8') ?>' class="p-2 bg-blue-50 text-blue-600 rounded-lg hover:bg-blue-100 transition-colors">✏️</button>
                                    <button onclick="deleteItem(<?= $r['id'] ?>)" class="p-2 bg-red-50 text-red-600 rounded-lg hover:bg-red-100 transition-colors">🗑️</button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Modal -->
    <div id="itemModal" class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white rounded-3xl w-full max-w-2xl shadow-2xl overflow-hidden animate-in fade-in zoom-in duration-200">
            <div class="p-6 border-b border-slate-100 flex items-center justify-between">
                <h3 id="modalTitle" class="text-xl font-black text-slate-800">Add New Entry</h3>
                <button onclick="closeModal()" class="text-slate-400 hover:text-slate-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <form id="itemForm" class="p-6 space-y-5">
                <input type="hidden" name="action" value="save_item">
                <input type="hidden" name="id" id="item_id">
                
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Target Module/Login</label>
                        <select name="target_role" id="f_target_role" 
                               class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" required>
                            <?php foreach ($target_roles as $tr): ?>
                                <option value="<?= htmlspecialchars($tr) ?>" <?= $selected_target_role === $tr ? 'selected' : '' ?>><?= htmlspecialchars($tr) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Type</label>
                        <select name="item_type" id="f_item_type" 
                                class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none">
                            <option value="FAQ">FAQ (Question & Answer)</option>
                            <option value="ROLE">ROLE (Title & Description)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label id="labelTitle" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Question / Role Title</label>
                    <input type="text" name="title" id="f_title" 
                           class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" required>
                </div>

                <div>
                    <label id="labelContent" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Answer / Responsibilities</label>
                    <textarea name="content" id="f_content" rows="6" 
                              class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" required></textarea>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-2">Sort Order</label>
                        <input type="number" name="sort_order" id="f_sort_order" 
                               class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none" value="0">
                    </div>
                </div>

                <div class="pt-4 flex justify-end gap-3">
                    <button type="button" onclick="closeModal()" class="px-6 py-2.5 bg-slate-100 text-slate-600 rounded-xl font-bold text-sm">Cancel</button>
                    <button type="submit" class="px-8 py-2.5 bg-blue-600 text-white rounded-xl font-bold text-sm shadow-lg shadow-blue-500/20">Save Entry</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function addNewRoleTab() {
            const role = prompt("Enter module/login name (e.g. Specialists, Counsellors):");
            if (role) {
                window.location.href = '?role=' + encodeURIComponent(role);
            }
        }

        function openModal() {
            document.getElementById('itemForm').reset();
            document.getElementById('item_id').value = '';
            document.getElementById('modalTitle').innerText = 'Add New Entry';
            document.getElementById('f_target_role').value = '<?= addslashes($selected_target_role) ?>';
            document.getElementById('itemModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('itemModal').classList.add('hidden');
        }

        function editItemFromBtn(btn) {
            try {
                const item = JSON.parse(btn.getAttribute('data-item'));
                editItem(item);
            } catch(e) {
                console.error("Failed to parse item data", e);
            }
        }

        function editItem(item) {
            document.getElementById('item_id').value = item.id;
            document.getElementById('modalTitle').innerText = 'Edit Entry';
            document.getElementById('f_target_role').value = item.target_role;
            document.getElementById('f_item_type').value = item.item_type;
            document.getElementById('f_title').value = item.title;
            document.getElementById('f_content').value = item.content;
            document.getElementById('f_sort_order').value = item.sort_order;
            document.getElementById('itemModal').classList.remove('hidden');
        }

        function deleteItem(id) {
            if (confirm('Are you sure you want to delete this entry?')) {
                const formData = new FormData();
                formData.append('action', 'delete_item');
                formData.append('id', id);
                
                fetch('', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(res => {
                    if (res.success) window.location.reload();
                    else alert(res.message);
                });
            }
        }

        document.getElementById('itemForm').addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            
            fetch('', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) window.location.reload();
                else alert(res.message);
            });
        });

        // Dynamic labels
        document.getElementById('f_item_type').addEventListener('change', function() {
            if (this.value === 'ROLE') {
                document.getElementById('labelTitle').innerText = 'Role Title';
                document.getElementById('labelContent').innerText = 'Responsibilities / Description';
            } else {
                document.getElementById('labelTitle').innerText = 'Question';
                document.getElementById('labelContent').innerText = 'Answer';
            }
        });
    </script>
</body>
</html>
