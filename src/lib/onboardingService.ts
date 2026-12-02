export type OnboardTabKey = 'athlete' | 'visitor' | 'college' | 'company' | 'coach';

export interface OnboardAccessRecord {
  registration_id: string;
  onboarded: boolean;
  is_active: boolean;
  username: string;
  password_display: string;
  logged_date: string;
}

export interface ManualCompanyEntry {
  id: string;
  company_name: string;
  company_email: string;
  created_at: string;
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

const KEYS = {
  access: 'sixs_onboard_access_v1',
  companies: 'sixs_onboard_companies_v1',
  packages: 'sixs_onboard_packages_v1',
};

function readJson<T>(key: string, fallback: T): T {
  try {
    const raw = localStorage.getItem(key);
    if (!raw) return fallback;
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function writeJson<T>(key: string, value: T): void {
  try {
    localStorage.setItem(key, JSON.stringify(value));
  } catch (err) {
    console.warn('Could not persist onboarding data:', err);
  }
}

export function loadOnboardAccessMap(): Record<string, OnboardAccessRecord> {
  return readJson<Record<string, OnboardAccessRecord>>(KEYS.access, {});
}

export function saveOnboardAccessRecord(rec: OnboardAccessRecord): Record<string, OnboardAccessRecord> {
  const map = loadOnboardAccessMap();
  const next = { ...map, [rec.registration_id]: rec };
  writeJson(KEYS.access, next);
  return next;
}

export function loadManualCompanies(): ManualCompanyEntry[] {
  return readJson<ManualCompanyEntry[]>(KEYS.companies, []);
}

export function addManualCompanyEntry(company_name: string, company_email: string): ManualCompanyEntry[] {
  const current = loadManualCompanies();
  const created: ManualCompanyEntry = {
    id: `comp-${Date.now()}`,
    company_name: company_name.trim(),
    company_email: company_email.trim().toLowerCase(),
    created_at: new Date().toISOString().slice(0, 10),
  };
  const next = [created, ...current];
  writeJson(KEYS.companies, next);
  return next;
}

export function loadAssignedPackagesMap(): Record<string, AssignedPackageRecord> {
  return readJson<Record<string, AssignedPackageRecord>>(KEYS.packages, {});
}

export function saveAssignedPackageRecord(rec: AssignedPackageRecord): Record<string, AssignedPackageRecord> {
  const map = loadAssignedPackagesMap();
  const next = { ...map, [rec.registration_id]: rec };
  writeJson(KEYS.packages, next);
  return next;
}

export function generatePortalPassword(): string {
  const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  let out = '';
  for (let i = 0; i < 10; i += 1) {
    out += chars.charAt(Math.floor(Math.random() * chars.length));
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
