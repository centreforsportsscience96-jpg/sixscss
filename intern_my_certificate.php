<?php
/**
 * Intern-only: view or download the issued internship certificate (same layout as coordinator preview).
 */
require_once __DIR__ . '/includes/session_init.php';

if (!rbac_session_is_intern()) {
    header('Location: login.html');
    exit;
}

$reg_id = (int) ($_SESSION['registration_id'] ?? 0);
if ($reg_id <= 0) {
    header('Location: intern_dashboard.php');
    exit;
}

$download = isset($_GET['download']) && $_GET['download'] !== '' && $_GET['download'] !== '0';
$embed = isset($_GET['embed']) && $_GET['embed'] === '1';

$conn = new mysqli('localhost', 'ilitmysport_admin', 'CSSsixs@123', 'ilitmysport_sportdb');
if ($conn->connect_error) {
    http_response_code(500);
    echo 'Service temporarily unavailable.';
    exit;
}

$cr = $conn->query("SHOW COLUMNS FROM registrations LIKE 'certificate_issued'");
if (!$cr || $cr->num_rows === 0) {
    $conn->query("ALTER TABLE registrations ADD COLUMN certificate_issued TINYINT(1) NOT NULL DEFAULT 0");
}

$stmt = $conn->prepare("SELECT id, full_name, email, reg_date, batch_code, COALESCE(certificate_issued,0) AS certificate_issued FROM registrations WHERE id = ? AND LOWER(TRIM(COALESCE(category,''))) = 'intern' LIMIT 1");
$stmt->bind_param('i', $reg_id);
$stmt->execute();
$res = $stmt->get_result();
$intern = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$intern || empty($intern['certificate_issued'])) {
    $conn->close();
    header('Location: intern_dashboard.php');
    exit;
}

require_once __DIR__ . '/includes/internship_certificate_data.php';
require_once __DIR__ . '/includes/internship_certificate_settings.php';
require_once __DIR__ . '/includes/internship_certificate_render.php';

$defaults = internship_cert_defaults($conn, $intern);
$saved = internship_cert_load_saved($conn, $reg_id);
$data = internship_cert_merge($defaults, $saved);
$cert_text_defaults = internship_cert_get_text_defaults($conn);
$data = array_merge($cert_text_defaults, $data);
$cert_program_options = internship_cert_get_program_options($conn);
$cur_pt = (string) ($data['program_title'] ?? '');
if ($cur_pt !== '' && !in_array($cur_pt, $cert_program_options, true)) {
    $cert_program_options[] = $cur_pt;
}
$conn->close();

$html = internship_cert_render_preview_html($data);

if ($download) {
    $safe = preg_replace('/[^A-Za-z0-9]+/', '-', trim($data['full_name'] ?? 'certificate'));
    $safe = trim($safe, '-') ?: 'certificate';
    $pdf_filename = 'Internship-Certificate-' . $safe . '.pdf';
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: SAMEORIGIN');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Download certificate</title>
    <style>
        body { margin: 0; min-height: 100vh; background: #0f172a; display: flex; flex-direction: column; align-items: center; justify-content: flex-start; padding: 24px 12px; box-sizing: border-box; }
        #certCapFrame { position: fixed; left: -8000px; top: 0; width: 1200px; height: 920px; border: 0; opacity: 0.02; pointer-events: none; }
        #pdf-status { font-family: system-ui, sans-serif; color: #94a3b8; text-align: center; margin-top: 20px; font-size: 14px; max-width: 28rem; line-height: 1.5; }
        #pdf-status.error { color: #fca5a5; }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js" crossorigin="anonymous"></script>
</head>
<body>
    <iframe id="certCapFrame" title="Certificate capture" src="intern_my_certificate.php?embed=1"></iframe>
    <p id="pdf-status">Loading certificate preview…</p>
    <script>
(function () {
    var filename = <?php echo json_encode($pdf_filename, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var statusEl = document.getElementById('pdf-status');
    var iframe = document.getElementById('certCapFrame');
    var tries = 0;
    var maxTries = 45;
    function fail(msg) {
        if (statusEl) {
            statusEl.textContent = msg;
            statusEl.classList.add('error');
        }
    }
    function runCapture() {
        if (typeof html2canvas !== 'function') {
            fail('Could not load PDF helper. Check your connection and try again.');
            return;
        }
        var jspdf = window.jspdf;
        if (!jspdf || !jspdf.jsPDF) {
            fail('Could not load PDF library. Check your connection and try again.');
            return;
        }
        var doc = null;
        try {
            doc = iframe.contentDocument || (iframe.contentWindow && iframe.contentWindow.document);
        } catch (e) {
            doc = null;
        }
        if (!doc) {
            fail('Could not read certificate page.');
            return;
        }
        var el = doc.querySelector('.cert-outer-wrapper');
        if (!el || el.offsetWidth < 200) {
            tries++;
            if (tries < maxTries) {
                if (statusEl) statusEl.textContent = 'Rendering certificate…';
                return setTimeout(runCapture, 200);
            }
            fail('Certificate did not finish loading. Refresh this page or use View certificate → Print → Save as PDF.');
            return;
        }
        if (statusEl) statusEl.textContent = 'Creating PDF…';
        html2canvas(el, {
            scale: 2,
            useCORS: true,
            allowTaint: true,
            backgroundColor: '#ffffff',
            logging: false,
            scrollX: 0,
            scrollY: 0
        }).then(function (canvas) {
            var imgData = canvas.toDataURL('image/png');
            var PDF = jspdf.jsPDF;
            var pdf = new PDF({ orientation: 'landscape', unit: 'pt', format: 'letter' });
            var pageW = pdf.internal.pageSize.getWidth();
            var pageH = pdf.internal.pageSize.getHeight();
            pdf.addImage(imgData, 'PNG', 0, 0, pageW, pageH, undefined, 'FAST');
            pdf.save(filename);
            if (statusEl) {
                statusEl.textContent = 'Download started. You can close this tab.';
            }
        }).catch(function () {
            fail('Could not create PDF. Use View certificate → Print → Save as PDF.');
        });
    }
    if (!iframe) {
        fail('Certificate frame missing.');
        return;
    }
    var loadScheduled = false;
    iframe.addEventListener('load', function () {
        if (loadScheduled) return;
        loadScheduled = true;
        if (statusEl) statusEl.textContent = 'Preparing PDF (matching on-screen certificate)…';
        setTimeout(runCapture, 1600);
    });
    iframe.addEventListener('error', function () {
        fail('Could not load certificate. Try again or use Print → Save as PDF.');
    });
})();
    </script>
</body>
</html>
    <?php
    exit;
}

if ($embed) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: SAMEORIGIN');
    echo $html;
    exit;
}

$name = htmlspecialchars($data['full_name'] ?? 'Intern', ENT_QUOTES, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Internship certificate — <?php echo $name; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { margin: 0; }
        #certFrame { width: 100%; height: calc(100vh - 56px); min-height: 400px; border: 0; display: block; background: #d1d5db; }
    </style>
</head>
<body class="bg-slate-900 text-white antialiased">
    <header class="sticky top-0 z-50 flex h-14 items-center justify-center border-b border-slate-700 bg-slate-800 px-4 shadow-md">
        <a href="intern_my_certificate.php?download=1" class="inline-flex items-center justify-center rounded-lg bg-amber-500 px-5 py-2.5 text-sm font-bold text-gray-900 shadow-sm transition hover:bg-amber-400 focus:outline-none focus:ring-2 focus:ring-amber-300 focus:ring-offset-2 focus:ring-offset-slate-800">Download PDF</a>
    </header>
    <iframe id="certFrame" title="Internship certificate" src="intern_my_certificate.php?embed=1"></iframe>
</body>
</html>
