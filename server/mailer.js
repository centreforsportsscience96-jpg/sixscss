/**
 * Outgoing e-mail (legacy includes/send_ilitmysport_mail.php).
 *
 * Legacy sent through one SMTP server (SSL, port 465) with three sender mailboxes:
 * registrations@ (registration / certificate mail), info@ (portal credentials) and reports@ (reports).
 * Credentials are NOT in the code: configure them in the environment.
 *
 *   SMTP_HOST, SMTP_PORT (default 465), SMTP_SECURE (default true when port is 465)
 *   SMTP_<SENDER>_USER, SMTP_<SENDER>_PASS, SMTP_<SENDER>_FROM   for SENDER = REGISTRATIONS | INFO | REPORTS
 *   (SMTP_USER / SMTP_PASS / SMTP_FROM are used for any sender without its own values.)
 *   MAIL_DISABLED=1 turns sending off (tests, staging).
 *
 * sendMail() never throws: it resolves { sent: true } or { sent: false, reason } so callers can report
 * honestly when mail is not configured instead of pretending it was delivered.
 */
import nodemailer from 'nodemailer';

const SENDERS = ['registrations', 'info', 'reports'];
const transports = new Map();
const EMAIL_RE = /^[^\s@<>,;"]+@[^\s@<>,;"]+\.[^\s@<>,;"]+$/;

export const isValidEmail = (v) => EMAIL_RE.test(String(v || '').trim());

function senderConfig(sender) {
  const key = SENDERS.includes(sender) ? sender.toUpperCase() : 'REGISTRATIONS';
  const env = process.env;
  const host = String(env.SMTP_HOST || '').trim();
  const user = String(env[`SMTP_${key}_USER`] || env.SMTP_USER || '').trim();
  const pass = String(env[`SMTP_${key}_PASS`] || env.SMTP_PASS || '');
  const from = String(env[`SMTP_${key}_FROM`] || env.SMTP_FROM || user).trim();
  const port = Number.parseInt(env.SMTP_PORT || '465', 10) || 465;
  const secure = env.SMTP_SECURE != null && env.SMTP_SECURE !== '' ? /^(1|true|yes)$/i.test(env.SMTP_SECURE) : port === 465;
  return { key, host, user, pass, from, port, secure };
}

export function mailStatus(sender = 'registrations') {
  if (/^(1|true|yes)$/i.test(String(process.env.MAIL_DISABLED || ''))) return { configured: false, reason: 'disabled' };
  const c = senderConfig(sender);
  if (!c.host || !c.user || !c.pass || !c.from) return { configured: false, reason: 'not_configured' };
  return { configured: true };
}

function transportFor(c) {
  const id = `${c.host}|${c.port}|${c.user}`;
  if (!transports.has(id)) {
    transports.set(
      id,
      nodemailer.createTransport({
        host: c.host,
        port: c.port,
        secure: c.secure,
        auth: { user: c.user, pass: c.pass },
        tls: { minVersion: 'TLSv1.2' },
      })
    );
  }
  return transports.get(id);
}

/**
 * @param {{ to: string, subject: string, html: string, sender?: 'registrations'|'info'|'reports',
 *           attachments?: Array<{ filename: string, content: Buffer|string, contentType?: string }> }} msg
 */
export async function sendMail({ to, subject, html, sender = 'registrations', attachments }) {
  const recipient = String(to || '').trim();
  if (!isValidEmail(recipient)) return { sent: false, reason: 'invalid_recipient' };
  const status = mailStatus(sender);
  if (!status.configured) return { sent: false, reason: status.reason };
  const c = senderConfig(sender);
  try {
    await transportFor(c).sendMail({
      from: c.from.includes('<') ? c.from : `Sports Science Engine <${c.from}>`,
      to: recipient,
      subject: String(subject || '').replace(/[\r\n]+/g, ' '),
      html,
      attachments,
    });
    return { sent: true };
  } catch (err) {
    console.warn(`mail to ${recipient.replace(/^(.).*(@.*)$/, '$1***$2')} failed:`, err?.message || err);
    return { sent: false, reason: 'send_failed' };
  }
}

export const mailReasonText = (reason) =>
  ({
    disabled: 'E-mail sending is turned off on this server (MAIL_DISABLED).',
    not_configured: 'E-mail is not configured on this server (SMTP settings missing).',
    invalid_recipient: 'No valid e-mail address on record.',
    send_failed: 'The mail server rejected or failed to deliver the message.',
  })[reason] || 'E-mail was not sent.';

// ---------------------------------------------------------------------------------------------------------
// Legacy message bodies (send_ilitmysport_mail.php builders), minus the stray Tailwind blobs legacy included.
// ---------------------------------------------------------------------------------------------------------
const esc = (v) =>
  String(v ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[ch]);

const FOOTER = (year) =>
  `<p>&copy; ${year} Sports Science Engine. All rights reserved.</p><p>This is an automated message, please do not reply directly to this email.</p>`;

export function buildRegistrationSuccessBody({ fullName, category, phone, date, internUsername, internPassword, year = new Date().getFullYear() }) {
  const creds =
    String(category).toLowerCase() === 'intern' && internUsername && internPassword
      ? `<div style="background-color:#fffbeb;border:1px solid #fde68a;padding:15px;border-radius:8px;margin-top:20px;">
           <strong style="color:#b45309;">🎓 Your Intern Portal Credentials</strong><br>
           <p style="margin:8px 0 0 0;"><strong>Username:</strong> ${esc(internUsername)}</p>
           <p style="margin:4px 0 0 0;"><strong>Password:</strong> ${esc(internPassword)}</p>
           <p style="font-size:12px;color:#92400e;margin-top:8px;">Please keep these safe to access your Intern Dashboard.</p>
         </div>`
      : '';
  return `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><style>
body{font-family:"Segoe UI",Arial,sans-serif;background-color:#f4f4f5;margin:0;padding:0;color:#374151}
.w{max-width:600px;margin:30px auto;background:#fff;border-radius:12px;overflow:hidden}
.h{background:#1e40af;color:#fff;padding:30px 20px;text-align:center}.h h1{margin:0;font-size:24px;letter-spacing:1px}
.c{padding:30px}.g{font-size:18px;font-weight:bold;color:#111827;margin-bottom:15px}
.d{background:#f8fafc;border-left:4px solid #3b82f6;padding:20px;border-radius:8px;margin:25px 0}.d p{margin:8px 0;font-size:15px}
.l{font-weight:bold;color:#4b5563}.hl{color:#1d4ed8;font-weight:bold}.n{background:#eff6ff;padding:15px;border-radius:8px;margin-top:25px;font-size:14px}
.f{background:#1f2937;color:#9ca3af;text-align:center;padding:20px;font-size:12px;line-height:1.5}
</style></head><body><div class="w"><div class="h"><h1>⚡ Sports Science Engine</h1></div><div class="c">
<div class="g">Dear ${esc(fullName)},</div>
<p>Welcome to the Sports Science Engine! We are thrilled to have you with us. Your registration has been successfully recorded in our system.</p>
<div class="d"><p><span class="l">Category:</span> <span class="hl">${esc(category)}</span></p><p><span class="l">Phone Number:</span> ${esc(phone)}</p><p><span class="l">Registered On:</span> ${esc(date)}</p></div>
${creds}
<div class="n"><strong>What's Next?</strong><br>Please proceed to the Front Desk or wait for your designated specialist/counsellor to call you in for your initial assessment.</div>
<p style="margin-top:30px;">Train Harder. Think Stronger. Perform Smarter.</p><p>Best Regards,<br><strong>The CSS Team</strong></p>
</div><div class="f">${FOOTER(year)}</div></div></body></html>`;
}

export function buildCoachAthleteNotificationBody({ coachName, athleteName, sport, date, year = new Date().getFullYear() }) {
  return `<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#1f2937;line-height:1.6;">
<p style="font-size:1.1em;font-weight:bold;color:#1e40af;">&#9889; Sports Science Engine</p>
<p>Dear ${esc(coachName || 'Coach')} (Coach),</p>
<p>We are pleased to inform you that your athlete, ${esc(athleteName)}, has successfully registered at the Sports Science Engine (CSS) for sports science support and assessment.</p>
<p style="margin-top:1.25em;"><strong>&#9619; Athlete Details</strong><br>Athlete Name: ${esc(athleteName)}<br>Sport: ${esc(sport)}<br>Registered On: ${esc(date)}</p>
<p>As their designated coach/trainer, we want to keep you informed. Depending on their chosen package, our specialists will be working on their performance, biomechanics, or rehabilitation.</p>
<p>We look forward to collaborating with you to maximize your athlete's potential.</p>
<p style="margin-top:1.25em;font-weight:600;">Train Harder. Think Stronger. Perform Smarter.</p><p>Best Regards,<br>The CSS Team</p>
<p style="margin-top:2em;font-size:0.85em;color:#6b7280;">&copy; ${year} Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p></body></html>`;
}

export function buildCoordinatorInternNotificationBody({ coordName, internName, college, courseType, date, year = new Date().getFullYear() }) {
  return `<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="font-family:sans-serif;max-width:600px;margin:0 auto;padding:20px;color:#1f2937;line-height:1.6;">
<p style="font-size:1.1em;font-weight:bold;color:#1e40af;">&#9889; Sports Science Engine</p>
<p>Dear ${esc(coordName || 'Coordinator')},</p>
<p>This is an automated notification to inform you that your student, ${esc(internName)}, has successfully registered for the practical Internship Program at the Sports Science Engine (CSS).</p>
<p style="margin-top:1.25em;"><strong>&#9619; Intern Details</strong><br>Intern Name: ${esc(internName)}<br>College/University: ${esc(college)}<br>Course Type: ${esc(courseType)}<br>Registered On: ${esc(date)}</p>
<p>We have successfully recorded their details and acknowledge their college affiliation. We look forward to hosting them and providing a high-quality, hands-on learning experience in sports science and rehabilitation.</p>
<p>Best Regards,<br>The CSS Team</p>
<p style="margin-top:2em;font-size:0.85em;color:#6b7280;">&copy; ${year} Sports Science Engine. All rights reserved.<br>This is an automated message, please do not reply directly to this email.</p></body></html>`;
}

export function buildPortalCredentialsBody({ fullName, roleLabel, username, password, loginUrl, year = new Date().getFullYear() }) {
  return `<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"></head><body style="font-family:'Segoe UI',Arial,sans-serif;background:#f4f4f5;margin:0;padding:0;color:#374151;">
<div style="max-width:600px;margin:30px auto;background:#fff;border-radius:12px;overflow:hidden;">
<div style="background:#1e40af;color:#fff;padding:30px 20px;text-align:center;"><h1 style="margin:0;font-size:24px;">⚡ Sports Science Engine</h1></div>
<div style="padding:30px;"><p style="font-size:18px;font-weight:bold;color:#111827;">Dear ${esc(fullName)},</p>
<p>Your ${esc(roleLabel)} portal account is ready.</p>
<div style="background:#fef3c7;border-left:4px solid #f59e0b;padding:20px;border-radius:8px;margin:25px 0;">
<p><strong>Your Login Credentials:</strong></p><p><b>Username:</b> ${esc(username)}</p><p><b>Password:</b> ${esc(password)}</p></div>
<p>For your security, please change this temporary password after your first login.</p>
${loginUrl ? `<p>Login: <a href="${esc(loginUrl)}" style="color:#1d4ed8;">${esc(loginUrl)}</a></p>` : ''}
<p>Best Regards,<br><strong>The CSS Team</strong></p></div>
<div style="background:#1f2937;color:#9ca3af;text-align:center;padding:20px;font-size:12px;line-height:1.5;">${FOOTER(year)}</div></div></body></html>`;
}
