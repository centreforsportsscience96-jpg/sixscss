<?php
require_once __DIR__ . '/includes/session_init.php';

rbac_require_director_dashboard();

$servername = "localhost";
$username = "ilitmysport_admin";
$password = "CSSsixs@123";
$dbname = "ilitmysport_sportdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Database Connection Failed.");
}

$success_msg = "";

$interns_list = $conn->query("SELECT u.id, u.username, u.created_at, u.registration_id, r.full_name, r.photo_path, r.email, r.certificate_issued FROM users u LEFT JOIN registrations r ON r.id = u.registration_id WHERE u.role = 'Interns' ORDER BY u.created_at DESC");

$intern_rows = [];
if ($interns_list && $interns_list->num_rows > 0) {
    $need_fallback_ids = [];
    while ($row = $interns_list->fetch_assoc()) {
        $intern_rows[] = $row;
        $fn = trim($row['full_name'] ?? '');
        if ($fn === '' && preg_match('/^INT(\d+)$/i', trim($row['username'] ?? ''), $m)) {
            $need_fallback_ids[(int) $m[1]] = true;
        }
    }
    if (!empty($need_fallback_ids)) {
        $ids = array_keys($need_fallback_ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $conn->prepare("SELECT id, full_name, photo_path, email, certificate_issued FROM registrations WHERE id IN ($placeholders)");
        if ($stmt) {
            $types = str_repeat('i', count($ids));
            $stmt->bind_param($types, ...$ids);
            $stmt->execute();
            $res = $stmt->get_result();
            $fallback_by_id = [];
            while ($r = $res->fetch_assoc())
                $fallback_by_id[(int) $r['id']] = $r;
            $stmt->close();
            foreach ($intern_rows as &$ir) {
                $fn = trim($ir['full_name'] ?? '');
                if ($fn === '' && preg_match('/^INT(\d+)$/i', trim($ir['username'] ?? ''), $m)) {
                    $fid = (int) $m[1];
                    if (isset($fallback_by_id[$fid])) {
                        $ir['full_name'] = $fallback_by_id[$fid]['full_name'] ?? '';
                        if (empty($ir['photo_path']) && !empty($fallback_by_id[$fid]['photo_path'])) {
                            $ir['photo_path'] = $fallback_by_id[$fid]['photo_path'];
                        }
                        if (empty($ir['email']) && !empty($fallback_by_id[$fid]['email'])) {
                            $ir['email'] = $fallback_by_id[$fid]['email'];
                        }
                        if (isset($fallback_by_id[$fid]['certificate_issued'])) {
                            $ir['certificate_issued'] = $fallback_by_id[$fid]['certificate_issued'];
                        }
                    }
                }
            }
            unset($ir);
        }
    }
}

$cap_per_batch = 50;
$intern_reg_count = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern'")->fetch_row()[0] ?? 0;

// Monthly Registrations
$cur_month_start = date('Y-m-01 00:00:00');
$cur_month_end = date('Y-m-t 23:59:59');
$monthly_reg_res = $conn->query("SELECT COUNT(*) FROM registrations WHERE category = 'intern' AND reg_date >= '$cur_month_start' AND reg_date <= '$cur_month_end'");
$monthly_reg_count = $monthly_reg_res ? ($monthly_reg_res->fetch_row()[0] ?? 0) : 0;

// Intern Clusters Logic
$selected_intern_month_raw = trim($_GET['intern_month'] ?? '');
if (preg_match('/^\d{4}-\d{2}$/', $selected_intern_month_raw)) {
    $selected_intern_month = $selected_intern_month_raw;
} else {
    $selected_intern_month = date('Y-m');
}
$cl_month_start = $selected_intern_month . '-01 00:00:00';
$cl_month_end = date('Y-m-t', strtotime($selected_intern_month . '-01')) . ' 23:59:59';
$prev_month = date('Y-m', strtotime($selected_intern_month . '-01 -1 month'));
$next_month = date('Y-m', strtotime($selected_intern_month . '-01 +1 month'));
$display_month = date('M Y', strtotime($selected_intern_month . '-01'));

$batch_counts = [];
$stmt_batch = $conn->prepare("SELECT COUNT(*) AS c FROM registrations WHERE category = 'intern' AND reg_date >= ? AND reg_date <= ?");
if ($stmt_batch) {
    $stmt_batch->bind_param("ss", $cl_month_start, $cl_month_end);
    $stmt_batch->execute();
    $batch_res = $stmt_batch->get_result();
    if ($r = $batch_res->fetch_assoc()) {
        $total_monthly_interns = (int) $r['c'];
        $remaining = $total_monthly_interns;
        $cluster_idx = 1;
        while ($remaining > 0) {
            $batch_counts[$cluster_idx] = min($cap_per_batch, $remaining);
            $remaining -= $cap_per_batch;
            $cluster_idx++;
        }
    }
    $stmt_batch->close();
}

$tab = isset($_GET['tab']) ? strtolower(trim((string) $_GET['tab'])) : 'registry';
if (!in_array($tab, ['registry', 'feedback'], true)) {
    $tab = 'registry';
}

$ifb_rows = [];
$ifb_detail = null;
$ifb_base_url = 'director_interns.php?tab=feedback';
if ($tab === 'feedback') {
    require_once __DIR__ . '/includes/intern_feedback_db.php';
    intern_feedback_ensure_tables($conn);
    $fb_detail_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($fb_detail_id > 0) {
        $st = $conn->prepare("SELECT s.id, s.form_id, s.registration_id, s.answers_json, s.submitted_at,
            r.full_name, r.email, r.batch_code,
            f.title AS form_title, f.questions_json
            FROM intern_feedback_submissions s
            INNER JOIN registrations r ON r.id = s.registration_id
            INNER JOIN intern_feedback_forms f ON f.id = s.form_id
            WHERE s.id = ? LIMIT 1");
        $st->bind_param('i', $fb_detail_id);
        $st->execute();
        $ifb_detail = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$ifb_detail) {
            header('Location: director_interns.php?tab=feedback');
            exit;
        }
    } else {
        $list = $conn->query("SELECT s.id, s.form_id, s.registration_id, s.submitted_at, r.full_name, r.email, f.title AS form_title
            FROM intern_feedback_submissions s
            INNER JOIN registrations r ON r.id = s.registration_id
            INNER JOIN intern_feedback_forms f ON f.id = s.form_id
            ORDER BY s.submitted_at DESC");
        if ($list && $list->num_rows > 0) {
            while ($r = $list->fetch_assoc()) {
                $ifb_rows[] = $r;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0">
    <title><?php echo $tab === 'feedback' ? 'Intern feedback' : 'Interns'; ?> - Director | I Lit My Sport</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        ::-webkit-scrollbar {
            height: 6px;
            width: 6px;
        }

        ::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 8px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }
    </style>
</head>

<body
    class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $nav_active = 'interns';
    include __DIR__ . '/includes/director_sidebar.php'; ?>

    <main class="flex-1 flex flex-col overflow-hidden">
        <?php
        $it_header_title = $tab === 'feedback' ? 'Intern feedback' : 'Intern Registry';
        $it_header_subtitle = $tab === 'feedback' ? 'Submissions from the internship program.' : 'Lifecycle management for academic and clinical intern cohorts.';

        ob_start();
        ?>
        <nav class="flex items-center gap-1.5 p-1 bg-white/80 backdrop-blur-xl border border-slate-200 rounded-xl mr-auto sm:ml-6"
            aria-label="Intern sections">
            <a href="director_interns.php"
                class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all <?php echo $tab === 'registry' ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-blue-50/50'; ?>">Registry</a>
            <a href="director_interns.php?tab=feedback"
                class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest transition-all <?php echo $tab === 'feedback' ? 'bg-[#005af5] text-white shadow-sm' : 'text-slate-500 hover:text-[#005af5] hover:bg-blue-50/50'; ?>">Feedback</a>
        </nav>
        <a href="director_dashboard.php"
            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-[#0a192f] border border-slate-200 flex items-center gap-2 rounded-lg font-bold text-xs shadow-sm transition-all focus:ring-2 focus:ring-[#005af5]/20">&larr;
            Dashboard</a>
        <?php
        $it_header_extra = ob_get_clean();
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-6 md:p-8 custom-scrollbar">


            <?php if ($tab === 'feedback'): ?>
                <div class="max-w-5xl">
                    <?php include __DIR__ . '/includes/intern_feedback_responses_panel.php'; ?>
                </div>
            <?php else: ?>

                <!-- Stats Bar -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8 items-start">
                    <div
                        class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-3xl shadow-xl shadow-slate-200/50 flex items-center justify-between">
                        <div>
                            <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest mb-1">Total
                                Registrations</p>
                            <p class="text-3xl font-black text-[#0a192f]"><?php echo (int) $intern_reg_count; ?></p>
                        </div>
                        <div
                            class="w-12 h-12 rounded-2xl bg-blue-50 text-blue-500 flex items-center justify-center text-xl">
                            👥</div>
                    </div>

                    <div
                        class="bg-white/90 backdrop-blur-2xl border border-white/50 p-6 rounded-3xl shadow-xl shadow-slate-200/50 flex items-center justify-between">
                        <div>
                            <p class="text-[10px] text-slate-400 font-black uppercase tracking-widest mb-1">Registrations
                                (This Month)</p>
                            <p class="text-3xl font-black text-[#0a192f]"><?php echo (int) $monthly_reg_count; ?></p>
                        </div>
                        <div
                            class="w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-500 flex items-center justify-center text-xl">
                            📅</div>
                    </div>

                    <div class="bg-blue-600 p-6 rounded-3xl shadow-xl shadow-blue-200/50 text-white">
                        <div class="flex items-center justify-between gap-2 mb-4">
                            <div class="flex items-center gap-2">
                                <div
                                    class="w-8 h-8 bg-white/20 rounded-lg flex items-center justify-center text-white flex-shrink-0">
                                    🎓</div>
                                <h2 class="text-[10px] font-black uppercase tracking-widest">Intern Clusters</h2>
                            </div>
                            <div
                                class="flex items-center gap-1.5 bg-black/10 p-1 rounded-lg border border-white/10 shrink-0">
                                <button type="button" id="btn-cluster-prev" data-month="<?php echo $prev_month; ?>"
                                    class="w-5 h-5 rounded-md bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-colors">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 19l-7-7 7-7"></path>
                                    </svg>
                                </button>
                                <span id="lbl-cluster-month"
                                    class="text-[8px] font-black tracking-widest uppercase text-center min-w-[40px] text-white"><?php echo $display_month; ?></span>
                                <button type="button" id="btn-cluster-next" data-month="<?php echo $next_month; ?>"
                                    class="w-5 h-5 rounded-md bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-colors">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div id="intern-cluster-list" class="space-y-2 relative">
                            <?php if (!empty($batch_counts)): ?>
                                <?php foreach ($batch_counts as $bn => $cnt): ?>
                                    <div
                                        class="flex items-center justify-between p-2.5 bg-white/10 border border-white/10 rounded-xl">
                                        <span class="text-[9px] font-black uppercase tracking-widest">Cluster
                                            <?php echo (int) $bn; ?></span>
                                        <span
                                            class="text-xs font-black"><?php echo (int) $cnt; ?>/<?php echo $cap_per_batch; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div
                                    class="p-2.5 bg-white/10 border border-white/10 rounded-xl text-[10px] font-bold text-blue-100">
                                    No data.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Table Section -->
                <div
                    class="bg-white/90 backdrop-blur-2xl border border-white/50 rounded-3xl shadow-xl shadow-slate-200/50 overflow-hidden animate-in">
                    <div
                        class="p-8 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-black text-[#0a192f]">Authorized Identities</h2>
                            <p class="text-slate-400 text-[10px] font-black uppercase tracking-widest mt-1">Intern Role
                                Records • Security Registry</p>
                        </div>
                        <div class="relative">
                            <input type="text" id="saInternSearch" placeholder="Filter by name or ID..."
                                class="w-full md:w-72 bg-slate-50 border border-slate-100 rounded-2xl py-3 px-5 text-sm font-semibold outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-200 transition-all placeholder:text-slate-300">
                            <div class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-300">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left">
                            <thead>
                                <tr
                                    class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-black text-slate-400 uppercase tracking-widest">
                                    <th class="p-5">Intern Manifest</th>
                                    <th class="p-5 text-center">Authorization</th>
                                    <th class="p-5 text-center">Registration Info</th>
                                    <th class="p-5 text-right">Certificate</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php if (!empty($intern_rows)): ?>
                                    <?php foreach ($intern_rows as $row): ?>
                                        <?php
                                        $fn = trim($row['full_name'] ?? '');
                                        $display_name = $fn !== '' ? $row['full_name'] : (trim($row['email'] ?? '') !== '' ? $row['email'] : $row['username']);
                                        $display_name = trim($display_name) ?: $row['username'];

                                        $reg_id = (int) ($row['registration_id'] ?? 0);
                                        if ($reg_id <= 0 && preg_match('/^INT(\d+)$/i', trim($row['username'] ?? ''), $m)) {
                                            $reg_id = (int) $m[1];
                                        }

                                        $sa_photo = trim($row['photo_path'] ?? '');
                                        $sa_initial = strtoupper(substr($display_name, 0, 1));
                                        $search_text = strtolower($display_name . ' ' . ($row['username'] ?? ''));
                                        ?>
                                        <tr class="hover:bg-slate-50/50 transition-colors sa-intern-row"
                                            data-search="<?php echo htmlspecialchars($search_text); ?>">
                                            <td class="p-5">
                                                <div class="flex items-center gap-4">
                                                    <div
                                                        class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 overflow-hidden flex-shrink-0 flex items-center justify-center">
                                                        <?php if ($sa_photo): ?>
                                                            <img src="<?php echo htmlspecialchars($sa_photo); ?>" alt=""
                                                                class="w-full h-full object-cover">
                                                        <?php else: ?>
                                                            <span
                                                                class="text-sm font-black text-slate-400"><?php echo $sa_initial; ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="flex flex-col">
                                                        <?php if ($reg_id > 0): ?>
                                                            <a href="specialist_intern_view.php?id=<?php echo $reg_id; ?>"
                                                                class="text-sm font-black text-[#0a192f] line-clamp-1 hover:text-blue-600 transition"><?php echo htmlspecialchars($display_name); ?></a>
                                                        <?php else: ?>
                                                            <span
                                                                class="text-sm font-black text-[#0a192f] line-clamp-1"><?php echo htmlspecialchars($display_name); ?></span>
                                                        <?php endif; ?>
                                                        <span
                                                            class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo htmlspecialchars($row['username']); ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="p-5 text-center">
                                                <span
                                                    class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-black uppercase tracking-widest border border-slate-200">Authorized</span>
                                            </td>
                                            <td class="p-5 text-center">
                                                <div class="flex flex-col items-center">
                                                    <span
                                                        class="text-xs font-bold text-slate-600"><?php echo date('M j, Y', strtotime($row['created_at'])); ?></span>
                                                </div>
                                            </td>
                                            <td class="p-5 text-right">
                                                <?php if (!empty($row['certificate_issued'])): ?>
                                                    <span
                                                        class="px-3 py-1 bg-emerald-50 text-emerald-600 rounded-lg text-[9px] font-black uppercase tracking-widest border border-emerald-200">
                                                        Certificate Issued
                                                    </span>
                                                <?php else: ?>
                                                    <span
                                                        class="px-3 py-1 bg-amber-50 text-amber-600 rounded-lg text-[9px] font-black uppercase tracking-widest border border-amber-200">
                                                        Not Issued
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="saNoMatchRow" class="hidden">
                                        <td colspan="4" class="p-20 text-center text-slate-400 text-sm font-bold">No matching
                                            records found.</td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="p-20 text-center">
                                            <div
                                                class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center mx-auto mb-4 text-slate-200 border border-slate-100">
                                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                                                    </path>
                                                </svg>
                                            </div>
                                            <p class="text-sm font-bold text-slate-400">Empty Intern Registry</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        </div>
    </main>
    <script>
        (function () {
            var searchEl = document.getElementById('saInternSearch');
            var rows = document.querySelectorAll('.sa-intern-row');
            var noMatchRow = document.getElementById('saNoMatchRow');
            if (searchEl && rows.length > 0) {
                searchEl.addEventListener('input', function () {
                    var q = (this.value || '').trim().toLowerCase();
                    var visible = 0;
                    rows.forEach(function (tr) {
                        var text = (tr.getAttribute('data-search') || '');
                        var show = q === '' || text.indexOf(q) !== -1;
                        tr.style.display = show ? '' : 'none';
                        if (show) visible++;
                    });
                    if (noMatchRow) noMatchRow.classList.toggle('hidden', visible > 0 || q === '');
                });
            }

            const listDiv = document.getElementById('intern-cluster-list');
            const lblMonth = document.getElementById('lbl-cluster-month');
            const btnPrev = document.getElementById('btn-cluster-prev');
            const btnNext = document.getElementById('btn-cluster-next');

            async function fetchClusters(month) {
                if (!listDiv) return;
                listDiv.style.opacity = '0.5';
                try {
                    const res = await fetch(`api_dashboard_intern_clusters.php?intern_month=${month}`);
                    const data = await res.json();
                    if (data.html) {
                        listDiv.innerHTML = data.html;
                        lblMonth.textContent = data.display_month;
                        btnPrev.setAttribute('data-month', data.prev_month);
                        btnNext.setAttribute('data-month', data.next_month);
                    }
                } catch (e) {
                    console.error('Failed to update clusters', e);
                }
                listDiv.style.opacity = '1';
            }

            if (btnPrev && btnNext) {
                btnPrev.addEventListener('click', function () { fetchClusters(this.getAttribute('data-month')); });
                btnNext.addEventListener('click', function () { fetchClusters(this.getAttribute('data-month')); });
            }
        })();
    </script>
</body>

</html>
<?php if (isset($conn))
    $conn->close(); ?>