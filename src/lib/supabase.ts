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

// ============================================================================
// DEMO / MASTER DATA (Full Fidelity matching legacy PHP features)
// ============================================================================

export const DEMO_DEPARTMENTS: Department[] = [
  { id: 1, name: 'Physiotherapy & Rehabilitation', code: 'PHYSIO', description: 'Injury management, manual therapy & rehab', hod_name: 'Dr. Arunkumar Physio', is_active: true, roles: ['Specialist', 'Physiotherapist', 'Senior Physiotherapist', 'Rehab Specialist'] },
  { id: 2, name: 'Biomechanics & Motion Analysis', code: 'BIOMECH', description: '3D motion capture & force plate diagnostics', hod_name: 'Dr. Rajesh Biomechanics', is_active: true, roles: ['Biomechanist Lead', 'Motion Analyst'] },
  { id: 3, name: 'Strength & Conditioning', code: 'SNC', description: 'Power, speed, agility and athletic conditioning', hod_name: 'Coach Vikram S&C', is_active: true, roles: ['Coach', 'Head Strength Coach', 'Conditioning Trainer'] },
  { id: 4, name: 'Sports Nutrition', code: 'NUTRITION', description: 'Dietary planning and body composition assessment', hod_name: 'Dr. Sneha Nutrition', is_active: true, roles: ['Chief Sports Nutritionist', 'Performance Dietitian'] },
  { id: 5, name: 'Sports Psychology', code: 'PSYCH', description: 'Mental resilience, focus & cognitive training', hod_name: 'Dr. Priya Psychology', is_active: true, roles: ['Performance Psychologist', 'Mental Conditioning Specialist'] },
  { id: 6, name: 'Sports Medicine & Consultation', code: 'MEDICINE', description: 'Physician diagnosis, screening & injury clearance', hod_name: 'Dr. Ramanathan Medical', is_active: true, roles: ['Consultant Sports Physician', 'Medical Officer'] },
];

export const DEMO_STAFF: SpecialistStaff[] = [
  { id: 2, staff_id: 'CSS-STF-0087', full_name: 'Test Specialist', email: 'sp@gmail.com', phone: '8431855722', designation: 'Specialist', primary_department_id: 1, department_name: 'Physiotherapy & Rehabilitation', mapped_department_ids: [1], is_active: true },
  { id: 3, staff_id: 'CSS-STF-5664', full_name: 'Rahul A S', email: 'rahulas0431@gmail.com', phone: '8431855738', designation: 'Specialist', primary_department_id: 1, department_name: 'Physiotherapy & Rehabilitation', mapped_department_ids: [1], is_active: true }
];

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
    contact_person: 'Dr. Rajesh (HOD)',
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
    contact_person: 'Dr. Ramanathan',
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
    contact_person: 'Coach Vikram',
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
