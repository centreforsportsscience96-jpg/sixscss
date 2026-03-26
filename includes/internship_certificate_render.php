<?php
/**
 * Render internship certificate HTML (browser preview) and email-safe HTML.
 * @param array $d keys: full_name, date_from, date_to, issued_on, coordinator_name, director_name, program_title, m_pre..m_final bool
 */
function internship_cert_cell($ok) {
    return $ok ? '<td style="text-align:center;font-weight:bold;color:#022041;">✓</td>' : '<td style="text-align:center;color:#94a3b8;">—</td>';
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
        :root { --cert-navy: #022041; --cert-gold: #B8860B; }
        body { font-family: 'Noto Serif', serif; background-color: #d1d5db; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .cert-outer-wrapper { width: 11in; height: 8.5in; background-color: white; position: relative; box-sizing: border-box; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25); display: flex; justify-content: center; align-items: center; }
        .cert-container { width: 100%; height: 100%; position: relative; padding: 0.5in 0.7in; display: flex; flex-direction: column; align-items: center; justify-content: space-between; box-sizing: border-box; }
        .watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%) rotate(-25deg); font-size: 8rem; font-weight: 900; color: rgba(2, 32, 65, 0.04); white-space: nowrap; pointer-events: none; z-index: 1; user-select: none; text-transform: uppercase; letter-spacing: 0.15em; }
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
        <div class="watermark"><?php echo $watermark_text; ?></div>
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

function internship_cert_render_email_html(array $d) {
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
        $tb .= '<tr><td style="border:1px solid #e2e8f0;padding:8px 12px;font-size:13px;color:#475569;">' . htmlspecialchars($r[0]) . '</td>'
            . '<td style="border:1px solid #e2e8f0;padding:8px;text-align:center;font-weight:bold;color:#022041;">' . $st . '</td></tr>';
    }
    return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:20px;background:#f1f5f9;font-family:Georgia,serif;">'
        . '<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:720px;margin:0 auto;background:#fff;border:6px solid #022041;box-shadow:0 4px 20px rgba(0,0,0,0.1);">'
        . '<tr><td style="padding:32px 40px;border:2px solid #B8860B;margin:8px;">'
        . '<p style="text-align:center;font-size:28px;font-weight:bold;color:#022041;margin:0 0 8px;letter-spacing:2px;">' . $institution_title . '</p>'
        . '<p style="text-align:center;font-size:11px;color:#334155;margin:0 0 4px;">' . $association_line . '</p>'
        . '<p style="text-align:center;font-size:10px;color:#64748b;font-style:italic;margin:0 0 24px;">' . $address_line . '</p>'
        . '<h1 style="text-align:center;color:#022041;font-size:28px;letter-spacing:8px;margin:16px 0 4px;">' . $certificate_title . '</h1>'
        . '<h2 style="text-align:center;color:#B8860B;font-size:14px;letter-spacing:6px;margin:0 0 20px;">' . $certificate_subtitle . '</h2>'
        . '<p style="text-align:center;font-style:italic;color:#64748b;margin:0 0 12px;">' . $certify_line . '</p>'
        . '<p style="text-align:center;font-size:32px;font-weight:bold;color:#022041;margin:0 0 8px;">' . $n . '</p>'
        . '<div style="width:280px;height:4px;background:#B8860B;margin:0 auto 20px;"></div>'
        . '<p style="text-align:center;color:#334155;margin:0 0 8px;">' . $completion_line . '</p>'
        . '<p style="text-align:center;font-size:18px;font-weight:bold;color:#022041;margin:0 0 8px;text-transform:uppercase;">' . $pt . '</p>'
        . '<p style="text-align:center;color:#64748b;font-style:italic;margin:0 0 24px;">' . $held_from_prefix . ' <strong>' . $df . '</strong> ' . $held_to_connector . ' <strong>' . $dt . '</strong></p>'
        . '<table style="border-collapse:collapse;width:100%;max-width:360px;margin:0 auto 32px;">'
        . '<tr><th style="background:#f8fafc;border:1px solid #e2e8f0;padding:8px;font-size:10px;text-transform:uppercase;">' . $milestone_heading . '</th>'
        . '<th style="background:#f8fafc;border:1px solid #e2e8f0;padding:8px;font-size:10px;">' . $milestone_status_heading . '</th></tr>' . $tb . '</table>'
        . '<table role="presentation" width="100%" style="margin-top:24px;"><tr>'
        . '<td style="width:33%;vertical-align:bottom;text-align:center;"><div style="border-top:2px solid #022041;margin-bottom:8px;"></div><strong style="color:#022041;">' . $cn . '</strong><br><span style="font-size:9px;color:#64748b;">' . strtoupper($coordinator_designation) . '</span></td>'
        . '<td style="width:33%;vertical-align:bottom;text-align:center;"><div style="width:64px;height:64px;border:2px solid #B8860B;border-radius:50%;margin:0 auto 8px;line-height:18px;padding-top:12px;font-size:8px;color:#B8860B;font-weight:bold;">' . $seal_text . '</div></td>'
        . '<td style="width:33%;vertical-align:bottom;text-align:center;"><div style="border-top:2px solid #022041;margin-bottom:8px;"></div><strong style="color:#022041;">' . $dn . '</strong><br><span style="font-size:9px;color:#64748b;">' . strtoupper($director_designation) . '</span></td>'
        . '</tr></table>'
        . '<p style="text-align:center;font-size:9px;color:#94a3b8;margin-top:32px;letter-spacing:2px;">' . strtoupper($issued_on_prefix) . ' ' . strtoupper($io) . '</p>'
        . '<p style="text-align:center;font-size:10px;color:#94a3b8;margin-top:16px;">© 2026 Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>'
        . '</td></tr></table></body></html>';
}
