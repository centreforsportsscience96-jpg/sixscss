import { createClient } from '@supabase/supabase-js';
import {
  Department,
  SpecialistStaff,
  AthleteRegistration,
  SessionAllocation,
  Invoice,
  PackageItem,
  PatientPackage,
  LeaveRequest,
  StaffAttendanceRecord,
  TreatmentPrice,
  ExpenditureRecord,
  StaffHoliday,
  GroupSession,
  InternMentorAssignment,
  InternWeeklyEvaluation,
  NutritionDietaryRecall,
  PsychologySessionReport,
  ITTicket,
  ReportUnlockRequest,
  PromotionRecord,
  TransferRequest,
  CrossDepartmentMeeting,
  Branch,
  UserAccount
} from '../types';

const supabaseUrl = (import.meta as { env?: Record<string, string | undefined> }).env?.VITE_SUPABASE_URL || '';
const supabaseAnonKey = (import.meta as { env?: Record<string, string | undefined> }).env?.VITE_SUPABASE_ANON_KEY || '';

// Check if valid credentials are provided (not default placeholders)
export const isSupabaseConfigured = Boolean(
  supabaseUrl &&
  supabaseAnonKey &&
  !supabaseUrl.includes('your-project-ref') &&
  !supabaseAnonKey.includes('your-supabase-anon-key')
);

// Create the Supabase client
export const supabase = createClient(
  isSupabaseConfigured ? supabaseUrl : 'https://placeholder.supabase.co',
  isSupabaseConfigured ? supabaseAnonKey : 'placeholder-anon-key'
);

/**
 * Verify a user's email & password directly against Supabase Auth without mutating the client session.
 */
export async function verifySupabasePassword(
  email: string,
  password: string
): Promise<'valid' | 'invalid_credentials' | 'unavailable'> {
  if (!isSupabaseConfigured || !email || !password) {
    return 'unavailable';
  }
  try {
    const res = await fetch(`${supabaseUrl}/auth/v1/token?grant_type=password`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        apikey: supabaseAnonKey,
      },
      body: JSON.stringify({ email: email.trim(), password }),
    });
    if (res.ok) return 'valid';
    const body = await res.json().catch(() => null);
    const errText = `${body?.error_code || ''} ${body?.msg || ''} ${body?.error_description || ''}`;
    if (res.status === 400 && /invalid_credentials|invalid login credentials/i.test(errText)) {
      return 'invalid_credentials';
    }
    return 'unavailable';
  } catch {
    return 'unavailable';
  }
}

export async function createSupabaseUserDirect(userData: {
  username: string;
  email?: string;
  full_name: string;
  role: string;
  password: string;
  phone?: string;
  branch_id?: number;
  branch_name?: string;
  department_id?: number;
  is_active?: boolean;
  is_locked?: boolean;
  ams_permission?: boolean;
  centre_head_permission?: boolean;
}): Promise<{ success: boolean; message?: string; user?: UserAccount }> {
  if (!isSupabaseConfigured) {
    return { success: false, message: 'Supabase is not configured.' };
  }

  const cleanUsername = (userData.username || '').trim();
  const cleanFullName = (userData.full_name || '').trim();
  const cleanRole = (userData.role || 'Specialist').trim();
  const rawEmail = (userData.email || '').trim();
  const cleanEmail = rawEmail
    ? rawEmail.toLowerCase()
    : cleanUsername.includes('@')
      ? cleanUsername.toLowerCase()
      : `${cleanUsername.toLowerCase().replace(/[^a-z0-9._-]/g, '') || 'user'}@sixscss.com`;
  const cleanPassword = (userData.password || '').trim();

  if (!cleanUsername || !cleanFullName) {
    return { success: false, message: 'Full name and username are required.' };
  }
  if (cleanPassword.length < 6) {
    return { success: false, message: 'Password must be at least 6 characters long.' };
  }

  const branchId = userData.branch_id ?? 1;
  const branchName = userData.branch_name || 'Bengaluru - Main High Performance Centre';
  const amsPermission = userData.ams_permission !== undefined ? userData.ams_permission : true;
  const centreHeadPermission = Boolean(userData.centre_head_permission);
  const isActive = userData.is_active !== undefined ? userData.is_active : true;
  const isLocked = Boolean(userData.is_locked);

  try {
    // Use raw REST signup so the logged-in admin's client session is never altered
    const signupRes = await fetch(`${supabaseUrl}/auth/v1/signup`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        apikey: supabaseAnonKey,
      },
      body: JSON.stringify({
        email: cleanEmail,
        password: cleanPassword,
        data: {
          username: cleanUsername,
          full_name: cleanFullName,
          role: cleanRole,
          branch_id: branchId,
          branch_name: branchName,
          initial_password: cleanPassword,
          ams_permission: amsPermission,
          centre_head_permission: centreHeadPermission,
        },
      }),
    });

    const signupBody = await signupRes.json().catch(() => null);
    if (!signupRes.ok) {
      const errCode = String(signupBody?.error_code || signupBody?.code || '');
      const rawMsg =
        signupBody?.msg ||
        signupBody?.message ||
        signupBody?.error_description ||
        signupBody?.error ||
        `Supabase signup failed (${signupRes.status})`;
      if (/over_email_send_rate_limit|rate limit/i.test(`${errCode} ${rawMsg}`)) {
        return {
          success: false,
          message:
            'Supabase Auth signup rate limit reached. Add SUPABASE_SERVICE_ROLE_KEY in your deployment environment variables or increase Auth rate limits in Supabase.',
        };
      }
      return { success: false, message: rawMsg };
    }

    if (Array.isArray(signupBody?.identities) && signupBody.identities.length === 0) {
      return {
        success: false,
        message: `An account with email "${cleanEmail}" is already registered.`,
      };
    }

    const newUserId = signupBody?.user?.id || signupBody?.id;
    if (!newUserId) {
      return { success: false, message: 'Failed to create Auth user record in Supabase.' };
    }

    const baseProfile = {
      id: newUserId,
      email: cleanEmail,
      full_name: cleanFullName,
      role: cleanRole,
      phone: userData.phone || null,
      is_active: isActive,
      is_suspended: isLocked,
      ams_permission: amsPermission,
      centre_head_permission: centreHeadPermission,
      username: cleanUsername,
      branch_name: branchName,
      initial_password: cleanPassword,
      updated_at: new Date().toISOString(),
    };

    let { error: profErr } = await supabase
      .from('profiles')
      .upsert({ ...baseProfile, branch_id: branchId }, { onConflict: 'id' })
      .select();

    if (profErr) {
      // Retry without branch_id FK in case branch row does not exist yet
      const retry = await supabase
        .from('profiles')
        .upsert({ ...baseProfile, branch_id: null }, { onConflict: 'id' })
        .select();
      profErr = retry.error;
    }

    if (profErr) {
      return { success: false, message: `User profile save failed: ${profErr.message}` };
    }

    const clinicalRoles = ['specialist', 'physio', 'doctor', 'coach', 'centre head', 'nutrition', 'psychology'];
    if (clinicalRoles.some((r) => cleanRole.toLowerCase().includes(r))) {
      try {
        await supabase.from('staff').insert([
          {
            user_id: newUserId,
            staff_id: 'CSS-STF-' + String(Date.now()).slice(-4),
            full_name: cleanFullName,
            email: cleanEmail,
            designation: cleanRole,
            primary_department_id: userData.department_id || 1,
            is_active: true,
          },
        ]);
      } catch {
        // Non-blocking staff row mirror
      }
    }

    const persistedUser: UserAccount = {
      id: newUserId,
      username: cleanUsername,
      email: cleanEmail,
      full_name: cleanFullName,
      role: cleanRole,
      password: cleanPassword,
      branch_id: branchId,
      branch_name: branchName,
      is_active: isActive,
      is_locked: isLocked,
      ams_permission: amsPermission,
      centre_head_permission: centreHeadPermission,
      last_login: 'Never',
    };

    return { success: true, user: persistedUser };
  } catch (err: any) {
    return {
      success: false,
      message: err?.message || 'Failed to save user in database.',
    };
  }
}

// ============================================================================
// DEMO / MASTER DATA (Full Fidelity matching legacy PHP features)
// ============================================================================

export const DEMO_DEPARTMENTS: Department[] = [
  { id: 1, name: 'Physiotherapy & Rehabilitation', code: 'PHYSIO', description: 'Injury management, manual therapy & rehab', hod_name: 'Unassigned', is_active: true, roles: ['Specialist', 'Physiotherapist', 'Senior Physiotherapist', 'Rehab Specialist'] },
  { id: 2, name: 'Biomechanics & Motion Analysis', code: 'BIOMECH', description: '3D motion capture & force plate diagnostics', hod_name: 'Unassigned', is_active: true, roles: ['Biomechanist Lead', 'Motion Analyst'] },
  { id: 3, name: 'Strength & Conditioning', code: 'SNC', description: 'Power, speed, agility and athletic conditioning', hod_name: 'Unassigned', is_active: true, roles: ['Coach', 'Head Strength Coach', 'Conditioning Trainer'] },
  { id: 4, name: 'Sports Nutrition', code: 'NUTRITION', description: 'Dietary planning and body composition assessment', hod_name: 'Unassigned', is_active: true, roles: ['Chief Sports Nutritionist', 'Performance Dietitian'] },
  { id: 5, name: 'Sports Psychology', code: 'PSYCH', description: 'Mental resilience, focus & cognitive training', hod_name: 'Unassigned', is_active: true, roles: ['Performance Psychologist', 'Mental Conditioning Specialist'] },
  { id: 6, name: 'Sports Medicine & Consultation', code: 'MEDICINE', description: 'Physician diagnosis, screening & injury clearance', hod_name: 'Unassigned', is_active: true, roles: ['Consultant Sports Physician', 'Medical Officer'] },
];

export const DEMO_STAFF: SpecialistStaff[] = [];

export const DEMO_ATHLETES: AthleteRegistration[] = [];

export const DEMO_SESSIONS: SessionAllocation[] = [];

export const DEMO_GROUP_SESSIONS: GroupSession[] = [];

export const DEMO_INVOICES: Invoice[] = [];

export const DEMO_TREATMENT_PRICES: TreatmentPrice[] = [
  { id: 1, treatment_code: 'CONS_INIT', treatment_name: 'Initial Sports Assessment & Consultation', amount: 1500.00, department_id: 1, department_name: 'Physiotherapy', is_extra_treatment: false, is_active: true },
  { id: 2, treatment_code: 'PHY_SESS', treatment_name: 'Physiotherapy Rehabilitation Session', amount: 1200.00, department_id: 1, department_name: 'Physiotherapy', is_extra_treatment: false, is_active: true },
  { id: 3, treatment_code: 'SNC_SESS', treatment_name: 'Strength & Conditioning Training Session', amount: 1000.00, department_id: 3, department_name: 'Strength & Conditioning', is_extra_treatment: false, is_active: true },
  { id: 4, treatment_code: 'BIO_RUN', treatment_name: 'Running Gait 3D Biomechanical Analysis', amount: 3500.00, department_id: 2, department_name: 'Biomechanics', is_extra_treatment: false, is_active: true },
  { id: 5, treatment_code: 'BIO_JUMP', treatment_name: 'Countermovement Jump Force Plate Profile', amount: 2000.00, department_id: 2, department_name: 'Biomechanics', is_extra_treatment: false, is_active: true },
  { id: 6, treatment_code: 'NUT_PLAN', treatment_name: 'Comprehensive Sports Nutrition Plan', amount: 2500.00, department_id: 4, department_name: 'Sports Nutrition', is_extra_treatment: false, is_active: true },
  { id: 7, treatment_code: 'DRY_NEEDLE', treatment_name: 'Dry Needling Therapy (Clinical Add-on)', amount: 500.00, department_id: 1, department_name: 'Physiotherapy', is_extra_treatment: true, is_active: true },
  { id: 8, treatment_code: 'CUPPING', treatment_name: 'Myofascial Cupping Therapy (Clinical Add-on)', amount: 400.00, department_id: 1, department_name: 'Physiotherapy', is_extra_treatment: true, is_active: true },
  { id: 9, treatment_code: 'TAPING', treatment_name: 'Kinesiology Sports Taping (Clinical Add-on)', amount: 300.00, department_id: 1, department_name: 'Physiotherapy', is_extra_treatment: true, is_active: true }
];

export const DEMO_PACKAGES: PackageItem[] = [
  { id: 1, name: 'PHYSIO_REHAB_10', display_name: '10-Session Physio Rehab Package', department_id: 1, department_name: 'Physiotherapy', total_sessions: 10, validity_days: 60, price: 10000 },
  { id: 2, name: 'SNC_PERF_12', display_name: '12-Session Athletic Conditioning', department_id: 3, department_name: 'Strength & Conditioning', total_sessions: 12, validity_days: 60, price: 9500 },
  { id: 3, name: 'ELITE_COMBO', display_name: 'Elite Athlete Comprehensive Care', department_id: 1, department_name: 'Multi-Department', total_sessions: 16, validity_days: 90, price: 18000 }
];

export const DEMO_PATIENT_PACKAGES: PatientPackage[] = [];

export const DEMO_EXPENDITURES: ExpenditureRecord[] = [];

export const DEMO_LEAVE_REQUESTS: LeaveRequest[] = [];

export const DEMO_TRANSFERS: TransferRequest[] = [];

export const DEMO_MEETINGS: CrossDepartmentMeeting[] = [];

export const DEMO_ATTENDANCE: StaffAttendanceRecord[] = [];

export const DEMO_HOLIDAYS: StaffHoliday[] = [];

export const DEMO_INTERN_MENTORS: InternMentorAssignment[] = [];

export const DEMO_WEEKLY_EVALUATIONS: InternWeeklyEvaluation[] = [];

export const DEMO_NUTRITION_RECALLS: NutritionDietaryRecall[] = [];

export const DEMO_PSYCHOLOGY_REPORTS: PsychologySessionReport[] = [];

export const DEMO_IT_TICKETS: ITTicket[] = [];

export const DEMO_REPORT_UNLOCKS: ReportUnlockRequest[] = [];

export const DEMO_PROMOTIONS: PromotionRecord[] = [];

export const DEMO_BRANCHES: Branch[] = [
  {
    id: 1,
    branch_code: 'BLR-CENTRAL',
    name: 'Bengaluru - Main High Performance Centre',
    city: 'Bengaluru',
    state: 'Karnataka',
    address: 'Kanteerava Sports Complex, Kasturba Road, Bengaluru 560001',
    contact_person: 'Unassigned',
    phone: '+91 80 2221 4455',
    email: 'blr.central@sixscss.com',
    is_active: true,
    staff_count: 0,
    athlete_count: 0,
    created_at: '2026-01-01'
  },
  {
    id: 2,
    branch_code: 'CHN-ANNEX',
    name: 'Chennai - Sports Science & Rehab Annex',
    city: 'Chennai',
    state: 'Tamil Nadu',
    address: 'Nehru Stadium Sports Science Wing, Park Town, Chennai 600003',
    contact_person: 'Unassigned',
    phone: '+91 44 2538 1122',
    email: 'chn.annex@sixscss.com',
    is_active: true,
    staff_count: 0,
    athlete_count: 0,
    created_at: '2026-03-15'
  },
  {
    id: 3,
    branch_code: 'MYS-ACAD',
    name: 'Mysuru - Chamundi Athletic Performance Hub',
    city: 'Mysuru',
    state: 'Karnataka',
    address: 'Chamundi Vihar Sports Complex, Nazarbad, Mysuru 570010',
    contact_person: 'Unassigned',
    phone: '+91 821 244 5566',
    email: 'mys.acad@sixscss.com',
    is_active: true,
    staff_count: 0,
    athlete_count: 0,
    created_at: '2026-06-01'
  }
];

export const DEMO_USERS: UserAccount[] = [
  { id: '1', username: 'itsupport@css.com', role: 'IT Support', full_name: 'IT Support Team', email: 'itsupport@css.com', password: 'qwerty123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-12 09:00 AM' }
];

/**
 * Return true only for clinical / coaching / department-head roles who appear as bookable Specialists.
 */
export function isClinicalSpecialistRole(role?: string | null): boolean {
  const r = (role || '').trim().toLowerCase();
  if (!r) return false;
  const clinicalKeywords = [
    'specialist',
    'physio',
    'doctor',
    'coach',
    'centre head',
    'center head',
    'department head',
    'nutrition',
    'psychology',
    'biomechan',
    'counsellor',
  ];
  return clinicalKeywords.some((kw) => r.includes(kw));
}

/**
 * Filter active, unlocked staff/system accounts from the Users & Access directory (excludes client roles).
 */
export function getActiveStaffUsers(usersList: UserAccount[]): UserAccount[] {
  return (usersList || [])
    .filter((u) => {
      if (u.is_active === false || u.is_locked) return false;
      const r = (u.role || '').trim().toLowerCase();
      return r !== 'athlete' && r !== 'visitor';
    })
    .sort((a, b) => {
      const nameA = ((a.full_name || '').trim() || a.username || '').toLowerCase();
      const nameB = ((b.full_name || '').trim() || b.username || '').toLowerCase();
      return nameA.localeCompare(nameB);
    });
}

/**
 * Verify whether a stored display/username string corresponds to a live user in Users & Access.
 * Returns the live user's display name if found, or fallback (default 'Unassigned') otherwise.
 */
export function resolveExistingUserName(
  storedName: string | null | undefined,
  usersList: UserAccount[],
  fallback = 'Unassigned'
): string {
  const clean = (storedName || '').trim();
  if (!clean || clean.toLowerCase() === 'unassigned') return fallback;
  if (!usersList || usersList.length === 0) return fallback;

  const lower = clean.toLowerCase();
  const matched = usersList.find((u) => {
    if (u.is_active === false || u.is_locked) return false;
    return (
      (u.full_name && u.full_name.trim().toLowerCase() === lower) ||
      (u.username && u.username.trim().toLowerCase() === lower) ||
      (u.email && u.email.trim().toLowerCase() === lower)
    );
  });
  return matched ? (matched.full_name || '').trim() || matched.username : fallback;
}

/**
 * Derive clinical SpecialistStaff entries strictly from active Specialists/Coaches/HODs in Users & Access.
 */
export function usersToStaffList(usersList: UserAccount[]): SpecialistStaff[] {
  return getActiveStaffUsers(usersList)
    .filter((u) => isClinicalSpecialistRole(u.role))
    .map((u, idx) => ({
      id: !isNaN(Number(u.id)) && Number(u.id) > 0 ? Number(u.id) : 1000 + idx,
      user_id: !isNaN(Number(u.id)) ? Number(u.id) : undefined,
      staff_id: `CSS-USR-${String(u.id).slice(0, 4).toUpperCase()}`,
      full_name: (u.full_name || '').trim() || u.username,
      email: u.email || u.username,
      phone: (u as any).phone || '',
      designation: u.role || 'Specialist',
      primary_department_id: 1,
      department_name: 'Clinical & Sports Science',
      mapped_department_ids: [1],
      is_active: u.is_active !== false,
    }));
}

/**
 * Reconcile Supabase `staff` table rows against live `usersList` so phantom, deleted,
 * inactive, or non-specialist users never appear in Specialist lists.
 */
export function filterStaffByExistingUsers(
  staffRows: any[],
  usersList: UserAccount[]
): SpecialistStaff[] {
  const activeUsers = getActiveStaffUsers(usersList).filter((u) =>
    isClinicalSpecialistRole(u.role)
  );
  if (activeUsers.length === 0) return [];

  const byId = new Map(activeUsers.map((u) => [String(u.id), u]));
  const byEmail = new Map(activeUsers.filter((u) => u.email).map((u) => [u.email!.trim().toLowerCase(), u]));
  const byName = new Map(
    activeUsers.map((u) => [((u.full_name || '').trim() || u.username).toLowerCase(), u])
  );

  const validRows: SpecialistStaff[] = [];
  const seenEmails = new Set<string>();

  for (const row of staffRows || []) {
    if (row.is_active === false) continue;
    const matched =
      (row.user_id && byId.get(String(row.user_id))) ||
      (row.email && byEmail.get(String(row.email).trim().toLowerCase())) ||
      (row.full_name && byName.get(String(row.full_name).trim().toLowerCase()));
    if (!matched) continue;
    const key = (matched.email || matched.username || '').toLowerCase();
    if (key) seenEmails.add(key);
    validRows.push({
      ...row,
      full_name: (matched.full_name || '').trim() || row.full_name || matched.username,
      email: matched.email || row.email || '',
      designation: matched.role || row.designation || 'Specialist',
      is_active: true,
    });
  }

  // Append active clinical specialists not yet present in staffRows
  activeUsers.forEach((u, idx) => {
    const key = (u.email || u.username || '').toLowerCase();
    if (key && seenEmails.has(key)) return;
    if (key) seenEmails.add(key);
    validRows.push({
      id: 2000 + idx,
      staff_id: `CSS-USR-${String(u.id).slice(0, 4).toUpperCase()}`,
      full_name: (u.full_name || '').trim() || u.username,
      email: u.email || u.username,
      phone: (u as any).phone || '',
      designation: u.role || 'Specialist',
      primary_department_id: 1,
      department_name: 'Clinical & Sports Science',
      mapped_department_ids: [1],
      is_active: true,
    });
  });

  return validRows;
}
