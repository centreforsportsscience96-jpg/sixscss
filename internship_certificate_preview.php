<?php
require_once __DIR__ . '/includes/session_init.php';

$user_id = (int)($_SESSION['user_id'] ?? 0);
$role = $_SESSION['role'] ?? '';
$is_super = ($role === 'Super Admin');
$has_coord = false;
if ($user_id > 0 && !$is_super) {
    $cx = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
    if (!$cx->connect_error) {
        $p = $cx->query("SELECT 1 FROM user_permissions up INNER JOIN permissions perm ON perm.id = up.permission_id WHERE up.user_id = $user_id AND perm.name = 'internship_coordinator' LIMIT 1");
        if ($p && $p->num_rows > 0) $has_coord = true;
        $cx->close();
    }
}
if (!$is_super && !$has_coord) {
    header('Location: login.html');
    exit;
}

$reg_id = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;
$embed = isset($_GET['embed']) && $_GET['embed'] === '1';
$return_batch = '';
if (isset($_GET['return_batch']) && preg_match('/^\d{4}-\d{2}$/', (string)$_GET['return_batch'])) {
    $return_batch = (string)$_GET['return_batch'];
}
$return_after_send_url = 'internship_coordinator.php' . ($return_batch !== '' ? '?batch=' . rawurlencode($return_batch) : '');
$back_url = 'internship_coordinator.php' . ($return_batch !== '' ? '?batch=' . rawurlencode($return_batch) : '');

$conn = new mysqli("localhost", "ilitmysport_admin", "CSSsixs@123", "ilitmysport_sportdb");
if ($conn->connect_error) die('Database error');

$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}

$stmt = $conn->prepare("SELECT id, full_name, email, reg_date, batch_code, COALESCE(certificate_issued,0) AS certificate_issued FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$stmt->bind_param("i", $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$intern = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$intern) {
    $conn->close();
    header('Location: internship_coordinator.php');
    exit;
}

require_once __DIR__ . '/includes/internship_holidays_helper.php';
require_once __DIR__ . '/includes/internship_certificate_data.php';
require_once __DIR__ . '/includes/internship_certificate_settings.php';
require_once __DIR__ . '/includes/internship_certificate_render.php';

$cert_period_start = get_intern_certificate_period_start_date($intern['reg_date'] ?? date('Y-m-d'));
$progress = get_intern_progress_excluding_sundays_only($cert_period_start);
$already_sent = !empty($intern['certificate_issued']);
$can_issue = ($progress['days_elapsed'] >= $progress['total_days']);

if (!$already_sent && !$can_issue) {
    $conn->close();
    header('Location: internship_coordinator.php?cert_err=not_ready');
    exit;
}

$defaults = internship_cert_defaults($conn, $intern);
$saved = internship_cert_load_saved($conn, $reg_id);
$data = internship_cert_merge($defaults, $saved);
$cert_program_options = internship_cert_get_program_options($conn);
$cert_text_defaults = internship_cert_get_text_defaults($conn);
$data = array_merge($cert_text_defaults, $data);
$cur_pt = (string)($data['program_title'] ?? '');
if ($cur_pt !== '' && !in_array($cur_pt, $cert_program_options, true)) {
    $cert_program_options[] = $cur_pt;
}
$conn->close();

if ($embed) {
    header('Content-Type: text/html; charset=utf-8');
    echo internship_cert_render_preview_html($data);
    exit;
}

$d = $data;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Internship Certificate Preview | <?php echo htmlspecialchars($d['full_name']); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { font-family: system-ui, sans-serif; }
        #certPreviewWrap { height: calc(100vh - 64px); }
        #certPreviewFrame { width: 100%; height: 100%; min-height: 520px; border: 0; background: #d1d5db; display: block; }
    </style>
</head>
<body class="bg-slate-900 text-white min-h-screen">
    <div class="sticky top-0 z-50 bg-slate-800 border-b border-slate-600 px-4 py-3 flex flex-wrap items-center gap-3 shadow-lg">
        <a href="<?php echo htmlspecialchars($back_url, ENT_QUOTES, 'UTF-8'); ?>" class="text-slate-400 hover:text-white text-sm">← Back</a>
        <span class="text-slate-500">|</span>
        <span class="font-medium text-amber-400"><?php echo htmlspecialchars($d['full_name']); ?></span>
        <span class="text-slate-500 text-sm"><?php echo htmlspecialchars($intern['email'] ?? ''); ?></span>
        <?php if ($already_sent): ?>
        <span class="ml-auto px-3 py-1 rounded-full text-xs bg-green-900/50 text-green-400 border border-green-500/50">Certificate already sent</span>
        <?php else: ?>
        <button type="button" id="btnEdit" class="ml-auto px-4 py-2 bg-slate-600 hover:bg-slate-500 rounded-lg text-sm font-medium">Edit certificate</button>
        <button type="button" id="btnSave" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 rounded-lg text-sm font-medium hidden">Save changes</button>
        <button type="button" id="btnSend" class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-gray-900 rounded-lg text-sm font-bold">Send internship certificate</button>
        <?php endif; ?>
    </div>

    <div id="editPanel" class="hidden bg-slate-800 border-b border-slate-600 p-4 max-w-4xl mx-auto">
        <h3 class="text-sm font-bold text-slate-300 mb-3">Edit certificate fields</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
            <label class="block"><span class="text-slate-400">Intern name</span>
                <input type="text" id="f_full_name" value="<?php echo htmlspecialchars($d['full_name']); ?>" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white"></label>
            <label class="block"><span class="text-slate-400">Date from (display)</span>
                <input type="text" id="f_date_from" value="<?php echo htmlspecialchars($d['date_from']); ?>" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white" placeholder="March 2, 2026"></label>
            <label class="block"><span class="text-slate-400">Date to (display)</span>
                <input type="text" id="f_date_to" value="<?php echo htmlspecialchars($d['date_to']); ?>" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white" placeholder="31st of March, 2026"></label>
            <label class="block"><span class="text-slate-400">Issued on</span>
                <input type="text" id="f_issued_on" value="<?php echo htmlspecialchars($d['issued_on']); ?>" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white"></label>
            <label class="block"><span class="text-slate-400">Coordinator name</span>
                <input type="text" id="f_coordinator_name" value="<?php echo htmlspecialchars($d['coordinator_name']); ?>" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white"></label>
            <label class="block"><span class="text-slate-400">Director name</span>
                <input type="text" id="f_director_name" value="<?php echo htmlspecialchars($d['director_name']); ?>" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white"></label>
            <label class="block md:col-span-2"><span class="text-slate-400">Internship program</span>
                <select id="f_program_title" class="w-full mt-1 px-3 py-2 bg-slate-700 border border-slate-600 rounded text-white">
                    <?php foreach ($cert_program_options as $opt): ?>
                        <option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?>"<?php echo ($opt === ($d['program_title'] ?? '')) ? ' selected' : ''; ?>><?php echo htmlspecialchars($opt); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="hidden mt-4 flex flex-wrap gap-4 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" id="m_pre" class="rounded" <?php echo !empty($d['m_pre']) ? 'checked' : ''; ?>> Pre-Evaluation</label>
            <label class="flex items-center gap-2"><input type="checkbox" id="m_w1" class="rounded" <?php echo !empty($d['m_w1']) ? 'checked' : ''; ?>> Weekly 1</label>
            <label class="flex items-center gap-2"><input type="checkbox" id="m_w2" class="rounded" <?php echo !empty($d['m_w2']) ? 'checked' : ''; ?>> Weekly 2</label>
            <label class="flex items-center gap-2"><input type="checkbox" id="m_w3" class="rounded" <?php echo !empty($d['m_w3']) ? 'checked' : ''; ?>> Weekly 3</label>
            <label class="flex items-center gap-2"><input type="checkbox" id="m_w4" class="rounded" <?php echo !empty($d['m_w4']) ? 'checked' : ''; ?>> Weekly 4</label>
            <label class="flex items-center gap-2"><input type="checkbox" id="m_final" class="rounded" <?php echo !empty($d['m_final']) ? 'checked' : ''; ?>> Final</label>
        </div>
    </div>

    <div id="certPreviewWrap" class="p-2 overflow-auto">
        <iframe id="certPreviewFrame" title="Certificate preview" src="internship_certificate_preview.php?registration_id=<?php echo (int)$reg_id; ?>&amp;embed=1"></iframe>
    </div>

    <p id="statusMsg" class="text-center text-sm py-2 text-slate-400 hidden"></p>

    <?php if (!$already_sent): ?>
    <script>
    (function() {
        var regId = <?php echo (int)$reg_id; ?>;
        var frame = document.getElementById('certPreviewFrame');
        var editPanel = document.getElementById('editPanel');
        var btnEdit = document.getElementById('btnEdit');
        var btnSave = document.getElementById('btnSave');
        var btnSend = document.getElementById('btnSend');
        var statusMsg = document.getElementById('statusMsg');

        function collectFd() {
            var fd = new FormData();
            fd.append('registration_id', regId);
            fd.append('full_name', document.getElementById('f_full_name').value.trim());
            fd.append('date_from', document.getElementById('f_date_from').value.trim());
            fd.append('date_to', document.getElementById('f_date_to').value.trim());
            fd.append('issued_on', document.getElementById('f_issued_on').value.trim());
            fd.append('coordinator_name', document.getElementById('f_coordinator_name').value.trim());
            fd.append('director_name', document.getElementById('f_director_name').value.trim());
            var ps = document.getElementById('f_program_title');
            fd.append('program_title', ps ? ps.value : '');
            ['m_pre','m_w1','m_w2','m_w3','m_w4','m_final'].forEach(function(k) {
                fd.append(k, document.getElementById(k).checked ? '1' : '0');
            });
            return fd;
        }

        function refreshPreview() {
            fetch('api_internship_certificate_preview_render.php', { method: 'POST', body: collectFd(), credentials: 'same-origin' })
                .then(function(r) { return r.text(); })
                .then(function(html) {
                    if (html.indexOf('Permission denied') !== -1 || html.indexOf('Not logged in') !== -1) return;
                    frame.srcdoc = html;
                })
                .catch(function() { /* keep previous preview */ });
        }

        btnEdit.addEventListener('click', function() {
            var on = editPanel.classList.toggle('hidden');
            btnSave.classList.toggle('hidden', on);
        });

        btnSave.addEventListener('click', function() {
            btnSave.disabled = true;
            fetch('api_internship_certificate_save.php', { method: 'POST', body: collectFd(), credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    statusMsg.classList.remove('hidden', 'text-red-400', 'text-green-400');
                    statusMsg.classList.add(d.ok ? 'text-green-400' : 'text-red-400');
                    statusMsg.textContent = d.ok ? (d.message || 'Saved.') : (d.error || 'Save failed.');
                    if (d.ok) refreshPreview();
                })
                .catch(function() {
                    statusMsg.classList.remove('hidden');
                    statusMsg.classList.add('text-red-400');
                    statusMsg.textContent = 'Request failed.';
                })
                .finally(function() { btnSave.disabled = false; });
        });

        ['f_full_name','f_date_from','f_date_to','f_issued_on','f_coordinator_name','f_director_name','f_program_title','m_pre','m_w1','m_w2','m_w3','m_w4','m_final'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('change', function() { refreshPreview(); });
            if (el && el.type === 'text') el.addEventListener('input', function() {
                clearTimeout(window._certPrevT);
                window._certPrevT = setTimeout(refreshPreview, 400);
            });
        });

        btnSend.addEventListener('click', function() {
            if (!confirm('Send the internship certificate to <?php echo htmlspecialchars(addslashes($intern['email'] ?? '')); ?>? This can only be done once.')) return;
            btnSend.disabled = true;
            fetch('api_internship_certificate_send.php', { method: 'POST', body: collectFd(), credentials: 'same-origin' })
                .then(function(r) {
                    return r.text().then(function(text) {
                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            return { ok: false, error: text ? text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim() : 'Request failed.' };
                        }
                    });
                })
                .then(function(d) {
                    if (d.ok) {
                        alert(d.message || 'Sent.');
                        window.location.href = <?php echo json_encode($return_after_send_url); ?>;
                    } else {
                        alert(d.error || 'Failed.');
                        btnSend.disabled = false;
                    }
                })
                .catch(function() {
                    alert('Request failed.');
                    btnSend.disabled = false;
                });
        });
    })();
    </script>
    <?php endif; ?>
</body>
</html>
