/**
 * Internship completion certificate markup (legacy includes/internship_certificate_render.php).
 * Pure string builders, shared by the API (e-mail body) and the React views (print / preview window).
 *   - renderCertificatePrintHtml(): the landscape 11in × 8.5in preview page (legacy internship_cert_render_preview_html),
 *     with the Tailwind CDN classes replaced by equivalent inline CSS so the page needs no external script.
 *   - renderCertificateEmailHtml(): the table-based e-mail body (legacy internship_cert_render_email_html).
 */
import { CERT_TEXT_DEFAULTS } from './internshipRules.js';

const esc = (v) =>
  String(v ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

function fields(d) {
  const t = { ...CERT_TEXT_DEFAULTS };
  for (const k of Object.keys(CERT_TEXT_DEFAULTS)) {
    const v = String(d?.[k] ?? '').trim();
    if (v) t[k] = v;
  }
  return {
    ...t,
    full_name: d?.full_name || '',
    date_from: d?.date_from || '',
    date_to: d?.date_to || '',
    issued_on: d?.issued_on || '',
    coordinator_name: d?.coordinator_name || '',
    director_name: d?.director_name || '',
    program_title: d?.program_title || 'Internship Program',
  };
}

export function renderCertificatePrintHtml(data) {
  const f = fields(data);
  const seal = esc(f.seal_text).replace(/\n/g, '<br>');
  return `<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Internship Certificate - ${esc(f.full_name)}</title>
<style>
@import url('https://fonts.googleapis.com/css2?family=Noto+Serif:ital,wght@0,400;0,700;1,400;1,700&display=swap');
:root { --cert-navy: #022041; --cert-gold: #B8860B; --cert-diagonal-deg: -37.57deg; --wm-scale-x: 1.92; }
* { box-sizing: border-box; }
body { font-family: 'Noto Serif', Georgia, serif; background: #d1d5db; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
.cert-outer-wrapper { width: 11in; height: 8.5in; background: #fff; position: relative; box-shadow: 0 25px 50px -12px rgba(0,0,0,.25); display: flex; justify-content: center; align-items: center; overflow: hidden; }
.cert-container { width: 100%; height: 100%; position: relative; padding: .5in .7in; display: flex; flex-direction: column; align-items: center; justify-content: space-between; }
.watermark-zone { position: absolute; inset: .44in; overflow: hidden; z-index: 1; pointer-events: none; container-type: inline-size; contain: paint; }
.watermark { position: absolute; left: .22in; bottom: .2in; display: inline-block; transform-origin: left bottom; transform: rotate(var(--cert-diagonal-deg)) scaleX(var(--wm-scale-x)); font-size: 2.15rem; font-weight: 900; line-height: 1; color: rgba(2,32,65,.052); white-space: nowrap; user-select: none; text-transform: uppercase; letter-spacing: .06em; padding-left: .08em; }
@supports (font-size: 1cqi) { .watermark { font-size: clamp(1.55rem, 5.5cqi, 2.45rem); } }
.outer-border { position: absolute; inset: .25in; border: 6px solid var(--cert-navy); pointer-events: none; z-index: 5; }
.inner-border { position: absolute; inset: .35in; border: 2px solid var(--cert-gold); pointer-events: none; z-index: 5; }
.corner { position: absolute; width: 1.2in; height: 1.2in; z-index: 10; }
.corner-tl { top: .25in; left: .25in; background: linear-gradient(135deg, var(--cert-navy) 40%, var(--cert-gold) 40%, var(--cert-gold) 45%, transparent 45%); }
.corner-br { bottom: .25in; right: .25in; background: linear-gradient(-45deg, var(--cert-navy) 40%, var(--cert-gold) 40%, var(--cert-gold) 45%, transparent 45%); }
.navy { color: var(--cert-navy); } .gold { color: var(--cert-gold); }
.body { position: relative; z-index: 20; width: 100%; display: flex; flex-direction: column; align-items: center; text-align: center; }
.inst { font-size: 3.2rem; line-height: 1; letter-spacing: -.01em; word-spacing: .1em; white-space: nowrap; font-weight: 700; text-transform: uppercase; margin: 0; }
.assoc { font-size: .75rem; margin: .75rem 0 0; color: #374151; font-weight: 600; }
.addr { font-size: 10px; color: #6b7280; font-style: italic; margin: .125rem 0 0; }
.rule { height: 2px; width: 16.6%; background: #f3f4f6; margin: 1rem 0 1.5rem; }
h1 { font-size: 2.25rem; font-weight: 700; letter-spacing: .25em; margin: 0; }
h2 { font-size: 1.125rem; font-weight: 700; letter-spacing: .45em; margin: .25rem 0 0; }
.certify { font-style: italic; font-size: 1rem; color: #4b5563; margin: 1rem 0 .75rem; }
.name { font-size: 3rem; font-weight: 700; margin: 0; }
.name-rule { width: 18rem; height: 4px; background: #B8860B; margin: .75rem auto 0; }
.completion { font-size: 1rem; color: #374151; margin: 1.25rem 0 0; }
.program { font-size: 1.25rem; font-weight: 700; margin: .25rem 0 0; text-transform: uppercase; letter-spacing: .05em; }
.held { font-size: 1rem; margin: .25rem 0 0; font-style: italic; color: #4b5563; }
footer { position: relative; z-index: 20; width: 100%; padding: 0 3rem; display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 1rem; }
.sig { display: flex; flex-direction: column; align-items: center; width: 200px; }
.sig-line { width: 100%; height: 1.5px; background: var(--cert-navy); margin-bottom: 6px; }
.sig b { font-size: .875rem; } .sig span { font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: .1em; font-weight: 600; }
.seal { width: 4rem; height: 4rem; border-radius: 50%; border: 2px solid #B8860B; display: flex; align-items: center; justify-content: center; padding: 4px; margin-bottom: 4px; }
.seal div { width: 100%; height: 100%; border-radius: 50%; border: 1px dashed #B8860B; display: flex; align-items: center; justify-content: center; font: 700 8px/1 sans-serif; color: #B8860B; }
.issued { position: absolute; bottom: 2.5rem; width: 100%; text-align: center; pointer-events: none; font-size: 8px; color: #9ca3af; text-transform: uppercase; letter-spacing: .2em; margin: 0; }
@media print { body { background: #fff; padding: 0; } .cert-outer-wrapper { box-shadow: none; margin: 0; } @page { size: letter landscape; margin: 0; } }
</style>
</head>
<body>
<div class="cert-outer-wrapper">
  <div class="outer-border"></div><div class="inner-border"></div>
  <div class="corner corner-tl"></div><div class="corner corner-br"></div>
  <div class="watermark-zone" aria-hidden="true"><div class="watermark">${esc(f.watermark_text)}</div></div>
  <div class="cert-container">
    <div class="body">
      <p class="inst navy">${esc(f.institution_title)}</p>
      <p class="assoc">${esc(f.association_line)}</p>
      <p class="addr">${esc(f.address_line)}</p>
      <div class="rule"></div>
      <h1 class="navy">${esc(f.certificate_title)}</h1>
      <h2 class="gold">${esc(f.certificate_subtitle)}</h2>
      <p class="certify">${esc(f.certify_line)}</p>
      <p class="name navy">${esc(f.full_name)}</p>
      <div class="name-rule"></div>
      <p class="completion">${esc(f.completion_line)}</p>
      <p class="program navy">${esc(f.program_title)}</p>
      <p class="held">${esc(f.held_from_prefix)} <strong>${esc(f.date_from)}</strong> ${esc(f.held_to_connector)} <strong>${esc(f.date_to)}</strong></p>
    </div>
    <footer>
      <div class="sig"><div class="sig-line"></div><b class="navy">${esc(f.coordinator_name)}</b><span>${esc(f.coordinator_designation)}</span></div>
      <div class="seal"><div>${seal}</div></div>
      <div class="sig"><div class="sig-line"></div><b class="navy">${esc(f.director_name)}</b><span>${esc(f.director_designation)}</span></div>
    </footer>
    <p class="issued">${esc(f.issued_on_prefix)} ${esc(f.issued_on)}</p>
  </div>
</div>
</body>
</html>`;
}

export function renderCertificateEmailHtml(data, { year = new Date().getFullYear() } = {}) {
  const f = fields(data);
  const wm = esc(String(f.watermark_text).toUpperCase());
  const seal = esc(f.seal_text).replace(/\n/g, '<br>');
  const serif = "font-family:Georgia,'Times New Roman',serif;";
  const inner =
    '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;"><tr><td align="center" style="padding:8px 4px;">' +
    '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="816" style="width:100%;max-width:816px;border-collapse:collapse;background-color:#ffffff;border:6px solid #022041;">' +
    '<tr><td style="padding:4px;background-color:#ffffff;">' +
    '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;border:2px solid #B8860B;background-color:#ffffff;"><tr><td>' +
    '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;">' +
    `<tr><td style="padding:28px 36px 12px;${serif}">` +
    `<p style="margin:0;text-align:center;font-size:38px;font-weight:700;color:#022041;line-height:1.05;text-transform:uppercase;">${esc(f.institution_title)}</p>` +
    `<p style="margin:12px 0 0;text-align:center;font-size:11px;font-weight:600;color:#334155;">${esc(f.association_line)}</p>` +
    `<p style="margin:6px 0 0;text-align:center;font-size:10px;color:#64748b;font-style:italic;">${esc(f.address_line)}</p>` +
    '<div style="height:2px;width:16%;max-width:120px;background-color:#f1f5f9;margin:18px auto 0;"></div></td></tr>' +
    `<tr><td style="padding:8px 36px 20px;${serif}">` +
    `<h1 style="margin:0;text-align:center;color:#022041;font-size:26px;font-weight:700;letter-spacing:0.22em;">${esc(f.certificate_title)}</h1>` +
    `<h2 style="margin:6px 0 0;text-align:center;color:#B8860B;font-size:13px;font-weight:700;letter-spacing:0.38em;">${esc(f.certificate_subtitle)}</h2>` +
    `<p style="margin:18px 0 0;text-align:center;font-style:italic;font-size:15px;color:#475569;">${esc(f.certify_line)}</p>` +
    `<p style="margin:14px 0 0;text-align:center;font-size:34px;font-weight:700;color:#022041;">${esc(f.full_name)}</p>` +
    '<div style="width:288px;max-width:85%;height:3px;background-color:#B8860B;margin:12px auto 0;"></div>' +
    `<p style="margin:20px 0 0;text-align:center;font-size:15px;color:#334155;">${esc(f.completion_line)}</p>` +
    `<p style="margin:8px 0 0;text-align:center;font-size:17px;font-weight:700;color:#022041;text-transform:uppercase;letter-spacing:0.06em;">${esc(f.program_title)}</p>` +
    `<p style="margin:8px 0 0;text-align:center;font-size:15px;color:#475569;font-style:italic;">${esc(f.held_from_prefix)} <strong style="color:#022041;">${esc(f.date_from)}</strong> ${esc(f.held_to_connector)} <strong style="color:#022041;">${esc(f.date_to)}</strong></p>` +
    '</td></tr>' +
    `<tr><td style="padding:8px 28px 28px;${serif}">` +
    '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;"><tr>' +
    '<td width="32%" style="vertical-align:bottom;text-align:center;padding:0 6px;"><div style="border-top:2px solid #022041;width:100%;max-width:200px;margin:0 auto 8px;"></div>' +
    `<strong style="font-size:14px;color:#022041;">${esc(f.coordinator_name)}</strong><br><span style="font-size:8px;color:#64748b;letter-spacing:0.12em;font-weight:600;">${esc(f.coordinator_designation.toUpperCase())}</span></td>` +
    `<td width="36%" style="vertical-align:bottom;text-align:center;padding:0 8px;"><div style="width:68px;height:68px;border:2px solid #B8860B;border-radius:50%;margin:0 auto 8px;line-height:16px;padding:10px 6px 0;box-sizing:border-box;font-size:7px;color:#B8860B;font-weight:700;font-family:Arial,sans-serif;">${seal}</div></td>` +
    '<td width="32%" style="vertical-align:bottom;text-align:center;padding:0 6px;"><div style="border-top:2px solid #022041;width:100%;max-width:200px;margin:0 auto 8px;"></div>' +
    `<strong style="font-size:14px;color:#022041;">${esc(f.director_name)}</strong><br><span style="font-size:8px;color:#64748b;letter-spacing:0.12em;font-weight:600;">${esc(f.director_designation.toUpperCase())}</span></td>` +
    '</tr></table>' +
    `<div style="text-align:center;font-size:22px;font-weight:700;color:#e8eef6;letter-spacing:0.22em;text-transform:uppercase;margin:20px 0 0;padding:0 8px;${serif}">${wm}</div>` +
    `<p style="margin:16px 0 0;text-align:center;font-size:8px;color:#94a3b8;letter-spacing:0.18em;text-transform:uppercase;">${esc(f.issued_on_prefix.toUpperCase())} ${esc(String(f.issued_on).toUpperCase())}</p>` +
    `<p style="margin:16px 0 0;text-align:center;font-size:10px;color:#94a3b8;line-height:1.5;">© ${year} Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p>` +
    '</td></tr></table></td></tr></table></td></tr></table></td></tr></table>';
  return `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:16px;background-color:#d1d5db;">${inner}</body></html>`;
}
