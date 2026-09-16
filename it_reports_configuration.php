<?php
require_once __DIR__ . '/includes/session_init.php';
rbac_require_it_console_access();
require_once __DIR__ . '/includes/report_branding.php';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cfg = report_branding_load();
    $baseDir = report_branding_base_dir();

    if (!empty($_POST['remove_asset']) && (string) $_POST['remove_asset'] === 'logo') {
        $fn = (string) ($cfg['logo'] ?? '');
        if ($fn !== '' && is_file($baseDir . '/' . $fn)) {
            @unlink($baseDir . '/' . $fn);
        }
        $cfg['logo'] = '';
        if (report_branding_save_config($cfg)) {
            $msg = 'Logo removed.';
        } else {
            $err = 'Could not update configuration.';
        }
    } elseif (!empty($_POST['save_report_branding'])) {
        $cfg = report_branding_load();
        $maxLen = report_branding_max_text_len();
        $cfg['header'] = report_branding_trunc(trim((string) ($_POST['header_text'] ?? '')), $maxLen);
        $cfg['footer'] = report_branding_trunc(trim((string) ($_POST['footer_text'] ?? '')), $maxLen);
        $cfg['watermark'] = report_branding_trunc(trim((string) ($_POST['watermark_text'] ?? '')), $maxLen);

        if (!empty($_FILES['logo']) && is_array($_FILES['logo'])) {
            $res = report_branding_handle_logo_upload($_FILES['logo']);
            if (!$res['ok']) {
                $err = $res['err'];
            } elseif (!empty($res['name'])) {
                $old = (string) ($cfg['logo'] ?? '');
                if ($old !== '' && is_file($baseDir . '/' . $old)) {
                    @unlink($baseDir . '/' . $old);
                }
                $cfg['logo'] = $res['name'];
            }
        }

        if ($err === '') {
            if (report_branding_save_config($cfg)) {
                $msg = $msg !== '' ? $msg : 'Report branding saved.';
            } else {
                $err = 'Could not save configuration.';
            }
        }
    }
}

$br = report_branding_load();
$maxLen = report_branding_max_text_len();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports Configuration — IT</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gradient-to-br from-[#f4f8fb] via-[#edf3f8] to-[#e0eaf5] text-[#0a192f] antialiased flex h-screen overflow-hidden relative">
    <?php $it_nav_active = 'reports_configuration'; include __DIR__ . '/includes/it_sidebar.php'; ?>
    <main class="flex-1 flex flex-col overflow-hidden min-w-0">
        <?php
        $it_header_title = 'Reports Configuration';
        $it_header_subtitle = 'Logo (upload), header, footer, and watermark (text) for specialist clinical reports.';
        require __DIR__ . '/includes/it_header.php';
        ?>

        <div class="flex-1 overflow-y-auto p-4 md:p-8 custom-scrollbar">
            <div class="max-w-5xl mx-auto">
                <?php if ($msg !== ''): ?>
                    <div class="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-semibold"><?php echo htmlspecialchars($msg); ?></div>
                <?php endif; ?>
                <?php if ($err !== ''): ?>
                    <div class="mb-4 p-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm font-semibold"><?php echo htmlspecialchars($err); ?></div>
                <?php endif; ?>

                <div class="bg-white border border-slate-200 rounded-2xl shadow-sm p-6 md:p-8 space-y-8">
                    <form id="rb-remove-logo" method="post" class="hidden">
                        <input type="hidden" name="remove_asset" value="logo">
                    </form>

                    <p class="text-sm text-slate-600 leading-relaxed">
                        <strong>Logo</strong> is uploaded as an image (PNG, JPEG, GIF, or WebP; max 5 MB) and appears in the <strong>top left</strong> of each report page.
                        <strong>Header</strong>, <strong>footer</strong>, and <strong>watermark</strong> are typed below: header and footer align to the top and bottom of each printed page; the watermark appears faint and centered behind the report body.
                    </p>

                    <form method="post" enctype="multipart/form-data" class="space-y-8">
                        <input type="hidden" name="save_report_branding" value="1">

                        <div class="border border-slate-100 rounded-xl p-4 bg-slate-50/50">
                            <div class="flex flex-wrap items-start justify-between gap-3 mb-2">
                                <div>
                                    <h3 class="font-bold text-[#0a192f]">Logo</h3>
                                    <p class="text-xs text-slate-500 mt-0.5">Image in the top-left corner on each page.</p>
                                </div>
                                <?php if (!empty($br['logo_url'])): ?>
                                <button type="submit" form="rb-remove-logo" class="text-xs font-bold text-rose-600 hover:text-rose-700 px-2 py-1 rounded-lg border border-rose-200 bg-white" onclick="return confirm('Remove the logo?');">Remove</button>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($br['logo_url'])): ?>
                            <div class="mb-3 rounded-lg border border-slate-200 bg-white p-2 inline-block max-w-full">
                                <img src="<?php echo htmlspecialchars($br['logo_url'], ENT_QUOTES, 'UTF-8'); ?>" alt="" class="max-h-32 max-w-full object-contain">
                            </div>
                            <?php endif; ?>
                            <input type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp" class="block w-full text-sm text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:bg-sky-50 file:text-sky-800 file:font-semibold hover:file:bg-sky-100">
                        </div>

                        <?php
                        $textFields = [
                            'header_text' => [
                                'label' => 'Header',
                                'hint' => 'Shown at the top of each page (e.g. organisation name, address). Line breaks are kept.',
                                'value' => (string) ($br['header'] ?? ''),
                            ],
                            'footer_text' => [
                                'label' => 'Footer',
                                'hint' => 'Shown at the bottom of each page (e.g. disclaimer, contact). Line breaks are kept.',
                                'value' => (string) ($br['footer'] ?? ''),
                            ],
                            'watermark_text' => [
                                'label' => 'Watermark',
                                'hint' => 'Large faint text behind the report (e.g. CONFIDENTIAL or organisation name).',
                                'value' => (string) ($br['watermark'] ?? ''),
                            ],
                        ];
                        foreach ($textFields as $name => $meta):
                        ?>
                        <div class="border border-slate-100 rounded-xl p-4 bg-slate-50/50">
                            <h3 class="font-bold text-[#0a192f]"><?php echo htmlspecialchars($meta['label']); ?></h3>
                            <p class="text-xs text-slate-500 mt-0.5 mb-2"><?php echo htmlspecialchars($meta['hint']); ?></p>
                            <textarea name="<?php echo htmlspecialchars($name); ?>" rows="4" maxlength="<?php echo (int) $maxLen; ?>" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-sm text-slate-800 focus:border-sky-500 focus:ring-1 focus:ring-sky-500 outline-none resize-y" placeholder="Enter text…"><?php echo htmlspecialchars($meta['value'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            <p class="text-[10px] text-slate-400 mt-1">Up to <?php echo (int) $maxLen; ?> characters.</p>
                        </div>
                        <?php endforeach; ?>

                        <button type="submit" class="w-full md:w-auto px-6 py-3 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white font-bold text-sm shadow-sm">
                            Save branding
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </main>
</body>
</html>
