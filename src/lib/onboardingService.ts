export type OnboardTabKey = 'athlete' | 'visitor' | 'college' | 'company' | 'coach';

export interface OnboardAccessRecord {
  registration_id: string;
  onboarded: boolean;
  is_active: boolean;
  username: string;
  password_display: string;
  logged_date: string;
}

export interface AssignedPackageRecord {
  registration_id: string;
  package_id: number | string;
  package_name: string;
  total_sessions: number;
  completed_sessions: number;
  remaining_sessions: number;
  updated_at: string;
}

/** Legacy: company tab excludes names that look like education institutions (no internship_colleges table). */
const INSTITUTION_NAME_RE = /(college|university|institute|school)/i;

const trimLower = (v: unknown) => String(v ?? '').trim().toLowerCase();
const truthy = (v: unknown) => v === true || v === 1 || v === '1' || v === 't' || v === 'true';

/** Which provisioning flow a tab uses on the server (/api/onboard). */
export function onboardTypeForTab(tab: OnboardTabKey): 'identity' | 'coach' {
  return tab === 'athlete' || tab === 'visitor' ? 'identity' : 'coach';
}

function regDateOf(r: any): string {
  return String(r?.reg_date || r?.created_at || '');
}

/** MAX(id), MAX(reg_date), MIN(coach_access_active), MAX(coach_onboarded) over a group (legacy GROUP BY). */
function aggregateCoachGroup(rows: any[], extra: Record<string, unknown>): any {
  const latest = rows.reduce((a, b) => (Number(b.id) > Number(a.id) ? b : a), rows[0]);
  return {
    ...latest,
    ...extra,
    id: latest.id,
    reg_date: rows.map(regDateOf).sort().pop() || regDateOf(latest),
    coach_access_active: rows.every((r) => truthy(r.coach_access_active)),
    coach_onboarded: rows.some((r) => truthy(r.coach_onboarded)),
    _group_size: rows.length,
  };
}

/**
 * Split registrations into the five onboarding tabs exactly as legacy it_athlete_visitors.php does:
 *   athlete  category athlete / special_athlete (plus the rebuilt app's existing_registration import category)
 *   visitor  category visitor
 *   college  rows with a college, grouped by college name
 *   company  rows with a valid coach email and a non-institution college name, grouped by (coach email, name)
 *   coach    rows with a valid coach email and no college, grouped by coach email
 * Rows linked to a research project (project_id) are excluded, as in legacy.
 */
export function categorizeOnboardRows(registrations: any[]): Record<OnboardTabKey, any[]> {
  const athlete: any[] = [];
  const visitor: any[] = [];
  const colleges = new Map<string, any[]>();
  const companies = new Map<string, any[]>();
  const coaches = new Map<string, any[]>();
  const push = (m: Map<string, any[]>, k: string, r: any) => {
    const list = m.get(k);
    if (list) list.push(r);
    else m.set(k, [r]);
  };

  for (const r of registrations || []) {
    if (r?.project_id && Number(r.project_id) !== 0) continue;
    const cat = trimLower(r.category || 'athlete').replace(/\s+/g, '_');
    if (cat === 'visitor') visitor.push(r);
    else if (cat === 'athlete' || cat === 'special_athlete' || cat === 'existing_registration') athlete.push(r);

    const college = String(r.college ?? '').trim();
    const coachEmail = trimLower(r.coach_email);
    const validCoachEmail = coachEmail !== '' && coachEmail.includes('@');

    if (college) push(colleges, college.toLowerCase(), r);
    if (validCoachEmail && college && !INSTITUTION_NAME_RE.test(college)) {
      push(companies, `${coachEmail}|${college}`, r);
    }
    if (validCoachEmail && !college) push(coaches, coachEmail, r);
  }

  const byRegDateDesc = (a: any, b: any) => regDateOf(b).localeCompare(regDateOf(a));
  return {
    athlete: athlete.sort(byRegDateDesc),
    visitor: visitor.sort(byRegDateDesc),
    college: [...colleges.values()]
      .map((rows) =>
        aggregateCoachGroup(rows, {
          college: String(rows[0].college).trim(),
          coach_name: '',
          coach_email: rows.map((r) => String(r.coach_email || '').trim()).filter(Boolean).sort().pop() || '',
        })
      )
      .sort(byRegDateDesc),
    company: [...companies.values()]
      .map((rows) =>
        aggregateCoachGroup(rows, {
          coach_name: rows.map((r) => String(r.coach_name || '').trim()).filter(Boolean).sort().pop() || '',
        })
      )
      .sort(byRegDateDesc),
    coach: [...coaches.values()]
      .map((rows) =>
        aggregateCoachGroup(rows, {
          college: '',
          coach_name: rows.map((r) => String(r.coach_name || '').trim()).filter(Boolean).sort().pop() || '',
        })
      )
      .sort(byRegDateDesc),
  };
}

export interface PortalAccountLike {
  email?: string;
  username?: string;
  role?: string;
  is_active?: boolean;
  password?: string;
  registration_id?: number | string | null;
}

/** Access status for a tab row, derived from real logins (profiles) and registration flags. */
export function resolveOnboardStatus(
  tab: OnboardTabKey,
  row: any,
  accounts: PortalAccountLike[]
): OnboardAccessRecord {
  const rid = String(row.id);
  const logged = regDateOf(row).slice(0, 10);
  if (onboardTypeForTab(tab) === 'coach') {
    const email = trimLower(row.coach_email);
    const account = accounts.find((a) => trimLower(a.role) === 'coach' && (trimLower(a.email) === email || trimLower(a.username) === email));
    const onboarded = truthy(row.coach_onboarded);
    return {
      registration_id: rid,
      onboarded,
      is_active: onboarded && truthy(row.coach_access_active) && account?.is_active !== false,
      username: String(row.coach_email || '[No Email]'),
      password_display: account?.password || (account ? 'Configured' : 'Not Set'),
      logged_date: logged,
    };
  }
  const email = trimLower(row.email);
  const portalRoles = new Set(['athlete', 'visitor']);
  const account =
    accounts.find((a) => a.registration_id != null && String(a.registration_id) === rid && portalRoles.has(trimLower(a.role))) ||
    accounts.find((a) => email && portalRoles.has(trimLower(a.role)) && trimLower(a.email) === email);
  return {
    registration_id: rid,
    onboarded: Boolean(account),
    is_active: Boolean(account) && account!.is_active !== false,
    username: String(account?.email || row.email || '[No Email]'),
    password_display: account?.password || (account ? 'Configured' : 'Not Set'),
    logged_date: logged,
  };
}

/** Latest active patient_packages row per registration, shaped for the onboarding table. */
export function mapPatientPackages(rows: any[]): Record<string, AssignedPackageRecord & { db_id: number }> {
  const out: Record<string, AssignedPackageRecord & { db_id: number }> = {};
  const sorted = [...(rows || [])].sort((a, b) => Number(b.id) - Number(a.id));
  for (const r of sorted) {
    if (r?.registration_id == null) continue;
    const key = String(r.registration_id);
    if (out[key]) continue;
    if (r.status && String(r.status).toLowerCase() !== 'active') continue;
    const total = Number(r.total_sessions) || 0;
    const done = Math.min(Number(r.sessions_completed) || 0, total);
    out[key] = {
      db_id: Number(r.id),
      registration_id: key,
      package_id: r.package_id ?? 'custom_package',
      package_name: String(r.package_name || 'Package'),
      total_sessions: total,
      completed_sessions: done,
      remaining_sessions: Math.max(0, total - done),
      updated_at: String(r.updated_at || r.created_at || '').slice(0, 10),
    };
  }
  return out;
}

export function parseCounsellingSummaryNote(summary?: string | null): {
  breakdown: string[];
  remarks: string;
} {
  if (!summary) return { breakdown: [], remarks: '' };
  const text = String(summary).trim();
  if (!text) return { breakdown: [], remarks: '' };

  const breakdownMatch = text.match(/Recommended:\s*([^|\n]+)/i);
  const breakdown = breakdownMatch
    ? breakdownMatch[1]
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean)
    : [];
  const remarks = text.replace(/Recommended:\s*[^|\n]+\|?/i, '').trim();
  return { breakdown, remarks };
}
