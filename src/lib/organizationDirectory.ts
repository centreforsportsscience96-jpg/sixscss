/**
 * Organisation directory rules ported from legacy super_admin_coach_colleges.php / director_coach_colleges.php
 * and the coach dashboard list from coach_dashboard.php.
 */

const trimLower = (v: unknown) => String(v ?? '').trim().toLowerCase();

/** Legacy CAST(NULLIF(NULLIF(TRIM(amount_paid),''),'N/A') AS DECIMAL): blanks and "N/A" count as 0. */
export function parseAmountPaid(v: unknown): number {
  const s = String(v ?? '').trim();
  if (!s || s.toUpperCase() === 'N/A') return 0;
  const n = Number.parseFloat(s.replace(/,/g, ''));
  return Number.isFinite(n) ? n : 0;
}

export interface CoachDirectoryRow {
  id: number | string;
  coach_name: string;
  coach_email: string;
  phone_number: string;
  institution_name: string;
  institution_type: string;
  people_count: number;
  athlete_count: number;
  total_collection: number;
}

export function buildCoachDirectory(coachRegistrations: any[], registrations: any[]): CoachDirectoryRow[] {
  const stats = new Map<string, { people: number; athletes: number; total: number }>();
  for (const r of registrations || []) {
    const key = trimLower(r.coach_email);
    if (!key || !key.includes('@')) continue;
    const s = stats.get(key) || { people: 0, athletes: 0, total: 0 };
    s.people += 1;
    if (['athlete', 'special_athlete'].includes(trimLower(r.category))) s.athletes += 1;
    s.total += parseAmountPaid(r.amount_paid);
    stats.set(key, s);
  }
  return [...(coachRegistrations || [])]
    .sort((a, b) => String(b.created_at || '').localeCompare(String(a.created_at || '')) ||
      String(a.first_name || '').localeCompare(String(b.first_name || '')))
    .map((c) => {
      const key = trimLower(c.email);
      const s = stats.get(key) || { people: 0, athletes: 0, total: 0 };
      return {
        id: c.id,
        coach_name: [c.first_name, c.middle_name, c.last_name].map((x) => String(x || '').trim()).filter(Boolean).join(' '),
        coach_email: String(c.email || ''),
        phone_number: String(c.phone_number || ''),
        institution_name: String(c.institution_name || ''),
        institution_type: String(c.institution_type || ''),
        people_count: s.people,
        athlete_count: s.athletes,
        total_collection: s.total,
      };
    });
}

export interface CollegeDirectoryRow {
  college_name: string;
  coordinator_name: string;
  coordinator_phone: string;
  coordinator_email: string;
  intern_count: number;
  total_collection: number;
  last_registered_at?: string;
}

const isIntern = (r: any) => trimLower(r.category) === 'intern';
const maxNonEmpty = (values: unknown[]) =>
  values.map((v) => String(v ?? '').trim()).filter(Boolean).sort().pop() || '';

/** Colleges: interns grouped case-insensitively by college (legacy GROUP BY LOWER(TRIM(college))). */
export function buildCollegeDirectory(registrations: any[]): CollegeDirectoryRow[] {
  const groups = new Map<string, any[]>();
  for (const r of registrations || []) {
    const college = String(r.college ?? '').trim();
    if (!isIntern(r) || !college) continue;
    const key = college.toLowerCase();
    groups.set(key, [...(groups.get(key) || []), r]);
  }
  return [...groups.values()]
    .map((rows) => ({
      college_name: String(rows[0].college).trim(),
      coordinator_name: maxNonEmpty(rows.map((r) => r.coord_name)),
      coordinator_phone: maxNonEmpty(rows.map((r) => r.coord_phone)),
      coordinator_email: maxNonEmpty(rows.map((r) => r.coord_email)),
      intern_count: rows.length,
      total_collection: rows.reduce((sum, r) => sum + parseAmountPaid(r.amount_paid), 0),
    }))
    .sort((a, b) => a.college_name.localeCompare(b.college_name));
}

/** Companies: interns grouped by the exact trimmed organisation name (legacy GROUP BY org.company_name). */
export function buildCompanyDirectory(registrations: any[]): CollegeDirectoryRow[] {
  const groups = new Map<string, any[]>();
  for (const r of registrations || []) {
    const name = String(r.college ?? '').trim();
    if (!isIntern(r) || !name) continue;
    groups.set(name, [...(groups.get(name) || []), r]);
  }
  return [...groups.entries()]
    .map(([name, rows]) => ({
      college_name: name,
      coordinator_name: '',
      coordinator_phone: '',
      coordinator_email: maxNonEmpty(rows.map((r) => r.coord_email)),
      intern_count: rows.length,
      total_collection: rows.reduce((sum, r) => sum + parseAmountPaid(r.amount_paid), 0),
      last_registered_at: maxNonEmpty(rows.map((r) => r.reg_date || r.created_at)),
    }))
    .sort((a, b) => a.college_name.localeCompare(b.college_name));
}

/** Members of one college / company (legacy drill-down: interns whose college matches, newest first). */
export function internsOfOrganization(registrations: any[], name: string): any[] {
  const key = trimLower(name);
  return (registrations || [])
    .filter((r) => isIntern(r) && trimLower(r.college) === key)
    .sort((a, b) => String(b.reg_date || '').localeCompare(String(a.reg_date || '')) || Number(b.id) - Number(a.id));
}

/** Coach dashboard: registrations under this coach (category other than 'coach'), newest first. */
export function squadForCoach(registrations: any[], coachEmail: string): any[] {
  const email = trimLower(coachEmail);
  if (!email) return [];
  return (registrations || [])
    .filter((r) => trimLower(r.coach_email) === email && trimLower(r.category) !== 'coach')
    .sort((a, b) => String(b.reg_date || '').localeCompare(String(a.reg_date || '')));
}

/** Coach dashboard (coordinator view): interns whose internship coordinator email is this login. */
export function internsForCoordinator(registrations: any[], coordEmail: string): any[] {
  const email = trimLower(coordEmail);
  if (!email) return [];
  return (registrations || [])
    .filter((r) => isIntern(r) && trimLower(r.coord_email) === email)
    .sort((a, b) => Number(a.batch_number || 0) - Number(b.batch_number || 0) || String(a.full_name || '').localeCompare(String(b.full_name || '')));
}

/** Package credits per registration (legacy patient_package_get_global_credits; mirrors server/portalApi.js). */
export function computeGlobalCredits(packages: any[], allocations: any[]): { total: number; used: number; remaining: number } {
  const active = (packages || []).filter((p) => !p.status || trimLower(p.status) === 'active');
  if (active.length === 0) return { total: 0, used: 0, remaining: 0 };
  const total = active.reduce((sum, p) => sum + (Number(p.total_sessions) || 0), 0);
  const recorded = active.reduce((sum, p) => sum + (Number(p.sessions_completed) || 0), 0);
  const startedAt = active.map((p) => String(p.created_at || '')).filter(Boolean).sort()[0];
  const dynamic = (allocations || []).filter(
    (a) => trimLower(a.status) !== 'cancelled' && (!startedAt || String(a.created_at || '') >= startedAt)
  ).length;
  const used = Math.min(Math.max(recorded, dynamic), total);
  return { total, used, remaining: Math.max(0, total - used) };
}
