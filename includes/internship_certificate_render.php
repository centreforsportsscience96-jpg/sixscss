<?php
/**
 * Render internship certificate HTML (browser preview) and email-safe HTML.
 * @param array $d keys: full_name, date_from, date_to, issued_on, coordinator_name, director_name, program_title, m_pre..m_final bool
 */
function internship_cert_cell($ok) {
    return $ok ? '<td style="text-align:center;font-weight:bold;color:#022041;">✓</td>' : '<td style="text-align:center;color:#94a3b8;">—</td>';
}

/**
 * SVG data-URI for a diagonal watermark; works in many clients as td background-image.
 */
function internship_cert_email_watermark_data_uri(string $text): string {
    $t = trim($text) !== '' ? $text : 'ILITMYSPORT';
    $safe = htmlspecialchars($t, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="880" height="680" viewBox="0 0 880 680"><text x="98" y="588" dominant-baseline="alphabetic" text-anchor="start" font-family="Georgia,Times New Roman,serif" font-size="48" font-weight="700" fill="#022041" fill-opacity="0.09" transform="rotate(-37.57 98 588)" textLength="720" lengthAdjust="spacing" letter-spacing="0.02em">' . $safe . '</text></svg>';
    return 'data:image/svg+xml;charset=utf-8,' . rawurlencode($svg);
}

function internship_cert_render_preview_html(array $d) {
    $n = htmlspecialchars($d['full_name'] ?? '');
    $df = htmlspecialchars($d['date_from'] ?? '');
    $dt = htmlspecialchars($d['date_to'] ?? '');
    $io = htmlspecialchars($d['issued_on'] ?? '');
    $cn = htmlspecialchars($d['coordinator_name'] ?? '');
    $dn = htmlspecialchars($d['director_name'] ?? '');
    $pt = htmlspecialchars($d['program_title'] ?? 'Internship Program');
    $institution_title = htmlspecialchars($d['institution_title'] ?? 'Sports Science Engine');
    $association_line = htmlspecialchars($d['association_line'] ?? '(In Association with Department of Youth Empowerment and Sports, Govt. of Karnataka)');
    $address_line = htmlspecialchars($d['address_line'] ?? 'Gate no. 8 & 10, Sree Kanteerava Stadium, Bangalore, 560027.');
    $certificate_title = htmlspecialchars($d['certificate_title'] ?? 'CERTIFICATE');
    $certificate_subtitle = htmlspecialchars($d['certificate_subtitle'] ?? 'OF COMPLETION');
    $certify_line = htmlspecialchars($d['certify_line'] ?? 'This is to certify');
    $completion_line = htmlspecialchars($d['completion_line'] ?? 'for the successful completion of the');
    $held_from_prefix = htmlspecialchars($d['held_from_prefix'] ?? 'held from');
    $held_to_connector = htmlspecialchars($d['held_to_connector'] ?? 'to');
    $milestone_heading = htmlspecialchars($d['milestone_heading'] ?? 'Assessment Milestones');
    $milestone_status_heading = htmlspecialchars($d['milestone_status_heading'] ?? 'Status');
    $milestone_pre_label = htmlspecialchars($d['milestone_pre_label'] ?? 'Pre - Evaluation');
    $milestone_w1_label = htmlspecialchars($d['milestone_w1_label'] ?? 'Weekly Assessment - 1');
    $milestone_w2_label = htmlspecialchars($d['milestone_w2_label'] ?? 'Weekly Assessment - 2');
    $milestone_w3_label = htmlspecialchars($d['milestone_w3_label'] ?? 'Weekly Assessment - 3');
    $milestone_w4_label = htmlspecialchars($d['milestone_w4_label'] ?? 'Weekly Assessment - 4');
    $milestone_final_label = htmlspecialchars($d['milestone_final_label'] ?? 'Final Assessment');
    $coordinator_designation = htmlspecialchars($d['coordinator_designation'] ?? 'Internship Coordinator');
    $director_designation = htmlspecialchars($d['director_designation'] ?? 'Director');
    $seal_text = htmlspecialchars($d['seal_text'] ?? 'OFFICIAL SEAL');
    $issued_on_prefix = htmlspecialchars($d['issued_on_prefix'] ?? 'Issued on');
    $watermark_text = htmlspecialchars($d['watermark_text'] ?? 'ILITMYSPORT');
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Internship Certificate - <?php echo $n; ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Noto+Serif:ital,wght@0,400;0,700;1,400;1,700&display=swap');
        :root {
            --cert-navy: #022041;
            --cert-gold: #B8860B;
            /* Landscape 11in × 8.5in: diagonal bottom-left → top-right */
            --cert-diagonal-deg: -37.57deg;
            /* Horizontal stretch after rotate; keep low enough that full string stays inside .watermark-zone */
            --wm-scale-x: 1.92;
        }
        body { font-family: 'Noto Serif', serif; background-color: #d1d5db; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .cert-outer-wrapper { width: 11in; height: 8.5in; background-color: white; position: relative; box-sizing: border-box; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); display: flex; justify-content: center; align-items: center; overflow: hidden; }
        .cert-container { width: 100%; height: 100%; position: relative; padding: 0.5in 0.7in; display: flex; flex-direction: column; align-items: center; justify-content: space-between; box-sizing: border-box; }
        /* Inset past inner gold line so clipped watermark never touches the physical border; overflow clips overflow from scaleX + font bearings */
        .watermark-zone {
            position: absolute;
            top: 0.44in;
            left: 0.44in;
            right: 0.44in;
            bottom: 0.44in;
            overflow: hidden;
            z-index: 1;
            pointer-events: none;
            container-type: inline-size;
            contain: paint;
        }
        .watermark {
            position: absolute;
            left: 0.22in;
            bottom: 0.2in;
            display: inline-block;
            transform-origin: left bottom;
            transform: rotate(var(--cert-diagonal-deg)) scaleX(var(--wm-scale-x));
            font-size: 2.15rem;
            font-weight: 900;
            line-height: 1;
            color: rgba(2, 32, 65, 0.052);
            text-align: left;
            white-space: nowrap;
            user-select: none;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            max-width: none;
            /* Keep glyphs from painting left of origin (serif overshoot) */
            padding-left: 0.08em;
            box-sizing: content-box;
        }
        @supports (font-size: 1cqi) {
            .watermark { font-size: clamp(1.55rem, 5.5cqi, 2.45rem); }
        }
        .outer-border { position: absolute; top: 0.25in; left: 0.25in; right: 0.25in; bottom: 0.25in; border: 6px solid var(--cert-navy); pointer-events: none; z-index: 5; }
        .inner-border { position: absolute; top: 0.35in; left: 0.35in; right: 0.35in; bottom: 0.35in; border: 2px solid var(--cert-gold); pointer-events: none; z-index: 5; }
        .corner-decoration { position: absolute; width: 1.2in; height: 1.2in; z-index: 10; }
        .corner-tl { top: 0.25in; left: 0.25in; background: linear-gradient(135deg, var(--cert-navy) 40%, var(--cert-gold) 40%, var(--cert-gold) 45%, transparent 45%); }
        .corner-br { bottom: 0.25in; right: 0.25in; background: linear-gradient(-45deg, var(--cert-navy) 40%, var(--cert-gold) 40%, var(--cert-gold) 45%, transparent 45%); }
        .navy-text { color: var(--cert-navy); }
        .gold-text { color: var(--cert-gold); }
        .milestone-table { border-collapse: collapse; width: 320px; margin-top: 5px; }
        .milestone-table th { background-color: #f8fafc; color: #1e293b; text-transform: uppercase; font-size: 0.65rem; letter-spacing: 0.12em; padding: 5px 12px; border: 1px solid #e2e8f0; }
        .milestone-table td { border: 1px solid #e2e8f0; padding: 4px 12px; font-size: 0.75rem; color: #475569; line-height: 1.2; }
        .signature-box { display: flex; flex-direction: column; align-items: center; width: 200px; }
        .signature-line { width: 100%; height: 1.5px; background-color: var(--cert-navy); margin-bottom: 6px; }
        .institution-title-container { width: 75%; display: flex; justify-content: center; align-items: center; }
        .institution-title { font-size: 3.2rem; text-align: center; line-height: 1; letter-spacing: -0.01em; word-spacing: 0.1em; white-space: nowrap; }
        @media print { body { background: white; padding: 0; } .cert-outer-wrapper { box-shadow: none; margin: 0; } @page { size: letter landscape; margin: 0; } }
    </style>
</head>
<body>
    <div class="cert-outer-wrapper">
        <div class="outer-border"></div>
        <div class="inner-border"></div>
        <div class="corner-decoration corner-tl"></div>
        <div class="corner-decoration corner-br"></div>
        <div class="watermark-zone" aria-hidden="true"><div class="watermark"><?php echo $watermark_text; ?></div></div>
        <div class="cert-container">
            <div class="relative z-20 w-full flex flex-col items-center">
                <header class="w-full flex flex-col items-center mb-4">
                    <div class="institution-title-container">
                        <span class="institution-title navy-text font-bold uppercase"><?php echo $institution_title; ?></span>
                    </div>
                    <p class="text-xs mt-3 text-gray-700 font-semibold"><?php echo $association_line; ?></p>
                    <p class="text-[10px] text-gray-500 italic mt-0.5"><?php echo $address_line; ?></p>
                </header>
                <div class="h-0.5 w-1/6 bg-gray-100 mb-6"></div>
                <div class="mb-4 text-center">
                    <h1 class="navy-text text-4xl font-bold tracking-[0.25em]"><?php echo $certificate_title; ?></h1>
                    <h2 class="gold-text text-lg font-bold tracking-[0.45em] mt-1"><?php echo $certificate_subtitle; ?></h2>
                </div>
                <p class="italic text-base text-gray-600 mb-3"><?php echo $certify_line; ?></p>
                <div class="text-center">
                    <h3 class="text-5xl font-bold navy-text"><?php echo $n; ?></h3>
                    <div class="flex justify-center mt-3"><div class="w-72 h-1 bg-[#B8860B]"></div></div>
                </div>
                <div class="text-center mt-5">
                    <p class="text-base text-gray-700"><?php echo $completion_line; ?></p>
                    <h4 class="text-xl font-bold navy-text mt-1 uppercase tracking-wider"><?php echo $pt; ?></h4>
                    <p class="text-base mt-1 italic text-gray-600"><?php echo $held_from_prefix; ?> <strong><?php echo $df; ?></strong> <?php echo $held_to_connector; ?> <strong><?php echo $dt; ?></strong></p>
                </div>
                <div class="mt-5">
                    <table class="milestone-table">
                        <thead><tr><th><?php echo $milestone_heading; ?></th><th class="text-center"><?php echo $milestone_status_heading; ?></th></tr></thead>
                        <tbody>
                            <tr><td><?php echo $milestone_pre_label; ?></td><?php echo internship_cert_cell(!empty($d['m_pre'])); ?></tr>
                            <tr><td><?php echo $milestone_w1_label; ?></td><?php echo internship_cert_cell(!empty($d['m_w1'])); ?></tr>
                            <tr><td><?php echo $milestone_w2_label; ?></td><?php echo internship_cert_cell(!empty($d['m_w2'])); ?></tr>
                            <tr><td><?php echo $milestone_w3_label; ?></td><?php echo internship_cert_cell(!empty($d['m_w3'])); ?></tr>
                            <tr><td><?php echo $milestone_w4_label; ?></td><?php echo internship_cert_cell(!empty($d['m_w4'])); ?></tr>
                            <tr><td><?php echo $milestone_final_label; ?></td><?php echo internship_cert_cell(!empty($d['m_final'])); ?></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <footer class="relative z-20 w-full px-12 flex justify-between items-end mb-4">
                <div class="signature-box">
                    <div style="height:60px; display:flex; align-items:flex-end; justify-content:center; margin-bottom:4px; width:100%;"></div>
                    <div class="signature-line"></div>
                    <span class="font-bold navy-text text-sm"><?php echo $cn; ?></span>
                    <span class="text-[9px] text-gray-500 uppercase tracking-widest font-semibold"><?php echo $coordinator_designation; ?></span>
                </div>
                <div class="pb-1">
                    <div class="w-16 h-16 rounded-full border-2 border-[#B8860B] flex items-center justify-center p-1">
                        <div class="w-full h-full rounded-full border border-[#B8860B] border-dashed flex items-center justify-center text-center">
                            <span class="gold-text font-bold leading-none" style="font-size: 8px; font-family: sans-serif;"><?php echo nl2br($seal_text); ?></span>
                        </div>
                    </div>
                </div>
                <div class="signature-box">
                    <div style="height:60px; display:flex; align-items:flex-end; justify-content:center; margin-bottom:4px; width:100%;">
                        <?php if (!empty($d['director_signature'])): ?>
                        <img src="<?php echo htmlspecialchars($d['director_signature']); ?>?v=<?php echo time(); ?>" style="max-height:60px; object-fit:contain; max-width:180px;" alt="Signature">
                        <?php endif; ?>
                    </div>
                    <div class="signature-line"></div>
                    <span class="font-bold navy-text text-sm"><?php echo $dn; ?></span>
                    <span class="text-[9px] text-gray-500 uppercase tracking-widest font-semibold"><?php echo $director_designation; ?></span>
                </div>
            </footer>
            <div class="absolute bottom-10 w-full text-center pointer-events-none">
                <p class="text-[8px] text-gray-400 uppercase tracking-[0.2em]"><?php echo $issued_on_prefix; ?> <?php echo $io; ?></p>
            </div>
        </div>
    </div>
</body>
</html>
    <?php
    return ob_get_clean();
}

function internship_cert_render_email_html(array $d, array $opts = []) {
    $include_automated_footer = $opts['include_automated_footer'] ?? true;
    $fragment_only = $opts['fragment_only'] ?? false;
    $include_bottom_watermark_repeat = $opts['include_bottom_watermark_repeat'] ?? true;
    $n = htmlspecialchars($d['full_name'] ?? '');
    $df = htmlspecialchars($d['date_from'] ?? '');
    $dt = htmlspecialchars($d['date_to'] ?? '');
    $io = htmlspecialchars($d['issued_on'] ?? '');
    $cn = htmlspecialchars($d['coordinator_name'] ?? '');
    $dn = htmlspecialchars($d['director_name'] ?? '');
    $pt = htmlspecialchars($d['program_title'] ?? 'Internship Program');
    $institution_title = htmlspecialchars($d['institution_title'] ?? 'Sports Science Engine');
    $association_line = htmlspecialchars($d['association_line'] ?? '(In Association with Department of Youth Empowerment and Sports, Govt. of Karnataka)');
    $address_line = htmlspecialchars($d['address_line'] ?? 'Gate no. 8 & 10, Sree Kanteerava Stadium, Bangalore, 560027.');
    $certificate_title = htmlspecialchars($d['certificate_title'] ?? 'CERTIFICATE');
    $certificate_subtitle = htmlspecialchars($d['certificate_subtitle'] ?? 'OF COMPLETION');
    $certify_line = htmlspecialchars($d['certify_line'] ?? 'This is to certify');
    $completion_line = htmlspecialchars($d['completion_line'] ?? 'for the successful completion of the');
    $held_from_prefix = htmlspecialchars($d['held_from_prefix'] ?? 'held from');
    $held_to_connector = htmlspecialchars($d['held_to_connector'] ?? 'to');
    $milestone_heading = htmlspecialchars($d['milestone_heading'] ?? 'Assessment Milestones');
    $milestone_status_heading = htmlspecialchars($d['milestone_status_heading'] ?? 'Status');
    $coordinator_designation = htmlspecialchars($d['coordinator_designation'] ?? 'Internship Coordinator');
    $director_designation = htmlspecialchars($d['director_designation'] ?? 'Director');
    $seal_text = nl2br(htmlspecialchars($d['seal_text'] ?? 'OFFICIAL SEAL'));
    $issued_on_prefix = htmlspecialchars($d['issued_on_prefix'] ?? 'Issued on');
    $wm_raw = trim((string)($d['watermark_text'] ?? 'ILITMYSPORT'));
    if ($wm_raw === '') {
        $wm_raw = 'ILITMYSPORT';
    }
    $wm_bg_uri = internship_cert_email_watermark_data_uri($wm_raw);
    $wm_upper = function_exists('mb_strtoupper') ? mb_strtoupper($wm_raw, 'UTF-8') : strtoupper($wm_raw);
    $wm_upper_esc = htmlspecialchars($wm_upper, ENT_QUOTES, 'UTF-8');
    $year = (int) date('Y');
    $automated_footer_p = $include_automated_footer
        ? '<p style="margin:16px 0 0;text-align:center;font-size:10px;color:#94a3b8;line-height:1.5;">© ' . $year . ' Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>'
        : '';

    $dir_sig_email_html = '<div style="height:60px;margin-bottom:4px;text-align:center;">';
    if (!empty($d['director_signature'])) {
        $sig_url = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'ilitmysport.com') . '/' . ltrim($d['director_signature'], '/');
        $dir_sig_email_html .= '<img src="' . htmlspecialchars($sig_url) . '" alt="Signature" style="max-height:60px;max-width:180px;height:auto;border:0;">';
    }
    $dir_sig_email_html .= '</div>';

    $rows = [
        [($d['milestone_pre_label'] ?? 'Pre - Evaluation'), !empty($d['m_pre'])],
        [($d['milestone_w1_label'] ?? 'Weekly Assessment - 1'), !empty($d['m_w1'])],
        [($d['milestone_w2_label'] ?? 'Weekly Assessment - 2'), !empty($d['m_w2'])],
        [($d['milestone_w3_label'] ?? 'Weekly Assessment - 3'), !empty($d['m_w3'])],
        [($d['milestone_w4_label'] ?? 'Weekly Assessment - 4'), !empty($d['m_w4'])],
        [($d['milestone_final_label'] ?? 'Final Assessment'), !empty($d['m_final'])],
    ];
    $tb = '';
    foreach ($rows as $r) {
        $st = $r[1] ? '✓' : '—';
        $tb .= '<tr><td style="border:1px solid #e2e8f0;padding:6px 12px;font-size:12px;line-height:1.35;color:#475569;font-family:Georgia,\'Times New Roman\',serif;">' . htmlspecialchars($r[0]) . '</td>'
            . '<td style="border:1px solid #e2e8f0;padding:6px 10px;text-align:center;font-weight:bold;font-size:12px;color:#022041;font-family:Georgia,\'Times New Roman\',serif;">' . $st . '</td></tr>';
    }

    // Landscape letter proportion (~11in × 8.5in), navy + gold double frame, SVG watermark (bg) + visible fallback for strict clients
    $content_td = 'padding:0;background-color:#ffffff;'
        . 'background-image:url(\'' . $wm_bg_uri . '\');'
        . 'background-repeat:no-repeat;'
        . 'background-position:center center;'
        . 'background-size:85% auto;';

    $inner = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;">'
        . '<tr><td align="center" style="padding:8px 4px;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="816" style="width:100%;max-width:816px;border-collapse:collapse;background-color:#ffffff;border:6px solid #022041;box-shadow:0 12px 40px rgba(0,0,0,0.12);">'
        . '<tr><td style="padding:4px;background-color:#ffffff;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;border:2px solid #B8860B;background-color:#ffffff;">'
        . '<tr><td style="' . $content_td . '">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;">'
        . '<tr><td style="padding:28px 36px 12px;font-family:Georgia,\'Times New Roman\',serif;">'
        . '<p style="margin:0;text-align:center;font-size:38px;font-weight:700;color:#022041;line-height:1.05;letter-spacing:-0.01em;text-transform:uppercase;">' . $institution_title . '</p>'
        . '<p style="margin:12px 0 0;text-align:center;font-size:11px;font-weight:600;color:#334155;line-height:1.4;">' . $association_line . '</p>'
        . '<p style="margin:6px 0 0;text-align:center;font-size:10px;color:#64748b;font-style:italic;line-height:1.35;">' . $address_line . '</p>'
        . '<div style="height:2px;width:16%;max-width:120px;background-color:#f1f5f9;margin:18px auto 0;"></div>'
        . '</td></tr>'
        . '<tr><td style="padding:8px 36px 20px;font-family:Georgia,\'Times New Roman\',serif;">'
        . '<h1 style="margin:0;text-align:center;color:#022041;font-size:26px;font-weight:700;letter-spacing:0.22em;line-height:1.2;">' . $certificate_title . '</h1>'
        . '<h2 style="margin:6px 0 0;text-align:center;color:#B8860B;font-size:13px;font-weight:700;letter-spacing:0.38em;line-height:1.3;">' . $certificate_subtitle . '</h2>'
        . '<p style="margin:18px 0 0;text-align:center;font-style:italic;font-size:15px;color:#475569;line-height:1.5;">' . $certify_line . '</p>'
        . '<p style="margin:14px 0 0;text-align:center;font-size:34px;font-weight:700;color:#022041;line-height:1.15;">' . $n . '</p>'
        . '<div style="width:288px;max-width:85%;height:3px;background-color:#B8860B;margin:12px auto 0;"></div>'
        . '<p style="margin:20px 0 0;text-align:center;font-size:15px;color:#334155;line-height:1.5;">' . $completion_line . '</p>'
        . '<p style="margin:8px 0 0;text-align:center;font-size:17px;font-weight:700;color:#022041;text-transform:uppercase;letter-spacing:0.06em;line-height:1.3;">' . $pt . '</p>'
        . '<p style="margin:8px 0 0;text-align:center;font-size:15px;color:#475569;font-style:italic;line-height:1.5;">' . $held_from_prefix . ' <strong style="color:#022041;">' . $df . '</strong> ' . $held_to_connector . ' <strong style="color:#022041;">' . $dt . '</strong></p>'
        . '</td></tr>'
        . '<tr><td style="padding:0 36px 24px;font-family:Georgia,\'Times New Roman\',serif;">'
        . '<table cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:320px;max-width:100%;margin:0 auto;">'
        . '<tr><th style="background-color:#f8fafc;border:1px solid #e2e8f0;padding:6px 10px;font-size:9px;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:0.1em;text-align:left;font-family:Georgia,\'Times New Roman\',serif;">' . $milestone_heading . '</th>'
        . '<th style="background-color:#f8fafc;border:1px solid #e2e8f0;padding:6px 10px;font-size:9px;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:0.1em;text-align:center;font-family:Georgia,\'Times New Roman\',serif;">' . $milestone_status_heading . '</th></tr>'
        . $tb
        . '</table>'
        . '</td></tr>'
        . '<tr><td style="padding:8px 28px 28px;font-family:Georgia,\'Times New Roman\',serif;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;">'
        . '<tr>'
        . '<td width="32%" style="vertical-align:bottom;text-align:center;padding:0 6px;">'
        . '<div style="height:60px;margin-bottom:4px;"></div>'
        . '<div style="border-top:2px solid #022041;width:100%;max-width:200px;margin:0 auto 8px;"></div>'
        . '<strong style="font-size:14px;color:#022041;">' . $cn . '</strong><br>'
        . '<span style="font-size:8px;color:#64748b;letter-spacing:0.12em;font-weight:600;">' . strtoupper($coordinator_designation) . '</span>'
        . '</td>'
        . '<td width="36%" style="vertical-align:bottom;text-align:center;padding:0 8px;">'
        . '<div style="width:68px;height:68px;border:2px solid #B8860B;border-radius:50%;margin:0 auto 8px;line-height:16px;padding:10px 6px 0;box-sizing:border-box;font-size:7px;color:#B8860B;font-weight:700;font-family:Arial,sans-serif;">' . $seal_text . '</div>'
        . '</td>'
        . '<td width="32%" style="vertical-align:bottom;text-align:center;padding:0 6px;">'
        . $dir_sig_email_html
        . '<div style="border-top:2px solid #022041;width:100%;max-width:200px;margin:0 auto 8px;"></div>'
        . '<strong style="font-size:14px;color:#022041;">' . $dn . '</strong><br>'
        . '<span style="font-size:8px;color:#64748b;letter-spacing:0.12em;font-weight:600;">' . strtoupper($director_designation) . '</span>'
        . '</td>'
        . '</tr></table>'
        . ($include_bottom_watermark_repeat
            ? '<div style="text-align:center;font-size:22px;font-weight:700;color:#e8eef6;letter-spacing:0.22em;text-transform:uppercase;margin:20px 0 0;padding:0 8px;line-height:1.2;font-family:Georgia,\'Times New Roman\',serif;">' . $wm_upper_esc . '</div>'
            : '')
        . '<p style="margin:16px 0 0;text-align:center;font-size:8px;color:#94a3b8;letter-spacing:0.18em;text-transform:uppercase;">' . strtoupper($issued_on_prefix) . ' ' . strtoupper($io) . '</p>'
        . $automated_footer_p
        . '</td></tr>'
        . '</table>'
        . '</td></tr></table>'
        . '</td></tr></table>'
        . '</td></tr></table>';

    if ($fragment_only) {
        return $inner;
    }

    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:16px;background-color:#d1d5db;-webkit-text-size-adjust:100%;">'
        . $inner
        . '</body></html>';
}
