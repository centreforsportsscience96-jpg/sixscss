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

const supabaseUrl = import.meta.env.VITE_SUPABASE_URL || '';
const supabaseAnonKey = import.meta.env.VITE_SUPABASE_ANON_KEY || '';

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

// ============================================================================
// DEMO / MASTER DATA (Full Fidelity matching legacy PHP features)
// ============================================================================

export const DEMO_DEPARTMENTS: Department[] = [
  { id: 1, name: 'Physiotherapy & Rehabilitation', code: 'PHYSIO', description: 'Injury management, manual therapy & rehab', hod_name: 'Dr. Arunkumar Physio', is_active: true },
  { id: 2, name: 'Biomechanics & Motion Analysis', code: 'BIOMECH', description: '3D motion capture & force plate diagnostics', hod_name: 'Dr. Rajesh Biomechanics', is_active: true },
  { id: 3, name: 'Strength & Conditioning', code: 'SNC', description: 'Power, speed, agility and athletic conditioning', hod_name: 'Coach Vikram S&C', is_active: true },
  { id: 4, name: 'Sports Nutrition', code: 'NUTRITION', description: 'Dietary planning and body composition assessment', hod_name: 'Dr. Sneha Nutrition', is_active: true },
  { id: 5, name: 'Sports Psychology', code: 'PSYCH', description: 'Mental resilience, focus & cognitive training', hod_name: 'Dr. Priya Psychology', is_active: true },
  { id: 6, name: 'Sports Medicine & Consultation', code: 'MEDICINE', description: 'Physician diagnosis, screening & injury clearance', hod_name: 'Dr. Ramanathan Medical', is_active: true },
];

export const DEMO_STAFF: SpecialistStaff[] = [
  { id: 1, staff_id: 'CSS-STF-001', full_name: 'Dr. Arunkumar', email: 'arun.physio@sixscss.com', phone: '+91 98401 23456', designation: 'Senior Physiotherapist & HOD', primary_department_id: 1, department_name: 'Physiotherapy & Rehabilitation', mapped_department_ids: [1, 2], is_active: true },
  { id: 2, staff_id: 'CSS-STF-002', full_name: 'Coach Vikram', email: 'vikram.snc@sixscss.com', phone: '+91 98402 34567', designation: 'Head Strength Coach', primary_department_id: 3, department_name: 'Strength & Conditioning', mapped_department_ids: [3], is_active: true },
  { id: 3, staff_id: 'CSS-STF-003', full_name: 'Dr. Rajesh', email: 'rajesh.bio@sixscss.com', phone: '+91 98403 45678', designation: 'Biomechanist Lead', primary_department_id: 2, department_name: 'Biomechanics & Motion Analysis', mapped_department_ids: [2, 1], is_active: true },
  { id: 4, staff_id: 'CSS-STF-004', full_name: 'Dr. Sneha', email: 'sneha.nutri@sixscss.com', phone: '+91 98404 56789', designation: 'Chief Sports Nutritionist', primary_department_id: 4, department_name: 'Sports Nutrition', mapped_department_ids: [4], is_active: true },
  { id: 5, staff_id: 'CSS-STF-005', full_name: 'Dr. Priya', email: 'priya.psych@sixscss.com', phone: '+91 98405 67890', designation: 'Performance Psychologist', primary_department_id: 5, department_name: 'Sports Psychology', mapped_department_ids: [5], is_active: true },
  { id: 6, staff_id: 'CSS-STF-006', full_name: 'Dr. Ramanathan', email: 'dr.ram@sixscss.com', phone: '+91 98406 78901', designation: 'Consultant Sports Physician', primary_department_id: 6, department_name: 'Sports Medicine & Consultation', mapped_department_ids: [6], is_active: true }
];

export const DEMO_ATHLETES: AthleteRegistration[] = [
  { 
    id: 1, 
    athlete_uid: 'ATH-2026-081', 
    full_name: 'Rohan Sharma', 
    dob: '2004-05-14', 
    gender: 'Male', 
    phone: '+91 91234 56789', 
    email: 'rohan.sharma@example.com', 
    address: '42 Sports Village Road', 
    city: 'Bengaluru', 
    category: 'Athlete', 
    billing_category: 'Regular', 
    sport_type: 'Cricket (Fast Bowler)', 
    blood_group: 'B+', 
    dominant_side: 'Right', 
    current_role: 'State Player', 
    visit_purpose: 'Lumbar spine biomechanics and rehabilitation', 
    coach_name: 'Coach Ramesh', 
    coach_phone: '+91 98888 11111', 
    payment_mode: 'UPI', 
    created_at: '2026-11-01',
    vip_flag: false,
    medical_history_docs: [
      { name: 'Lumbar Spine MRI Report (L4-L5)', url: '#', date: '2026-10-28', type: 'Radiology' },
      { name: 'Biochemical Blood Profile', url: '#', date: '2026-10-30', type: 'Laboratory' }
    ]
  },
  { 
    id: 2, 
    athlete_uid: 'ATH-2026-082', 
    full_name: 'Ananya Verma', 
    dob: '2005-08-22', 
    gender: 'Female', 
    phone: '+91 92345 67890', 
    email: 'ananya.verma@example.com', 
    address: '12 Olympic Arena', 
    city: 'Chennai', 
    category: 'Athlete', 
    billing_category: 'DYES', 
    sport_type: 'Badminton (Singles)', 
    blood_group: 'O+', 
    dominant_side: 'Right', 
    current_role: 'National Ranked', 
    visit_purpose: 'Post-ACL reconstruction phase-3 conditioning', 
    coach_name: 'Coach Gopichand Acad', 
    coach_phone: '+91 98888 22222', 
    payment_mode: 'DYES Sponsored', 
    created_at: '2026-11-03',
    vip_flag: true,
    medical_history_docs: [
      { name: 'Right Knee Arthroscopy Discharge Summary', url: '#', date: '2026-08-15', type: 'Surgical Record' }
    ]
  },
  { 
    id: 3, 
    athlete_uid: 'ATH-2026-083', 
    full_name: 'Karthik Raja', 
    dob: '2002-11-10', 
    gender: 'Male', 
    phone: '+91 93456 78901', 
    email: 'karthik.raja@example.com', 
    address: '77 Track Avenue', 
    city: 'Bengaluru', 
    category: 'Athlete', 
    billing_category: 'Regular', 
    sport_type: 'Athletics (100m Sprint)', 
    blood_group: 'A+', 
    dominant_side: 'Right', 
    current_role: 'University Athlete', 
    visit_purpose: 'Sprint biomechanics & hamstring power test', 
    coach_name: 'Coach Suresh', 
    coach_phone: '+91 98888 33333', 
    payment_mode: 'Credit Card', 
    created_at: '2026-11-05',
    vip_flag: false
  },
  { 
    id: 4, 
    athlete_uid: 'ATH-2026-084', 
    full_name: 'Meera Nair', 
    dob: '2006-03-18', 
    gender: 'Female', 
    phone: '+91 94567 89012', 
    email: 'meera.nair@example.com', 
    address: '15 Lakefront Greens', 
    city: 'Bengaluru', 
    category: 'Athlete', 
    billing_category: 'VIP', 
    sport_type: 'Swimming (Freestyle)', 
    blood_group: 'AB+', 
    dominant_side: 'Right', 
    current_role: 'Junior National', 
    visit_purpose: 'Shoulder impingement evaluation and dry needling', 
    coach_name: 'Coach David', 
    coach_phone: '+91 98888 44444', 
    payment_mode: 'Net Banking', 
    created_at: '2026-11-08',
    vip_flag: true
  },
  { 
    id: 5, 
    athlete_uid: 'ATH-2026-085', 
    full_name: 'Devraj Patel', 
    dob: '2001-09-05', 
    gender: 'Male', 
    phone: '+91 95678 90123', 
    email: 'devraj.patel@example.com', 
    address: '88 Ring Road', 
    city: 'Ahmedabad', 
    category: 'Visitor', 
    billing_category: 'Regular', 
    sport_type: 'General Fitness', 
    blood_group: 'O-', 
    dominant_side: 'Right', 
    current_role: 'Club Member', 
    visit_purpose: 'Comprehensive health & VO2 max test', 
    coach_name: '', 
    coach_phone: '', 
    payment_mode: 'Cash', 
    created_at: '2026-11-10',
    vip_flag: false
  }
];

export const DEMO_SESSIONS: SessionAllocation[] = [
  { id: 1, registration_id: 1, athlete_name: 'Rohan Sharma', athlete_uid: 'ATH-2026-081', sport_type: 'Cricket', staff_id: 1, specialist_name: 'Dr. Arunkumar', department_id: 1, department_name: 'Physiotherapy & Rehabilitation', scheduled_date: '2026-11-11', scheduled_time: '10:00 AM', session_type: 'Lumbar Spine Manual Therapy', appointment_type: 'In-Person', resource_name: 'Physio Bay 1', status: 'in_progress', notes: 'Assess thoracic mobility and trigger points' },
  { id: 2, registration_id: 2, athlete_name: 'Ananya Verma', athlete_uid: 'ATH-2026-082', sport_type: 'Badminton', staff_id: 2, specialist_name: 'Coach Vikram', department_id: 3, department_name: 'Strength & Conditioning', scheduled_date: '2026-11-11', scheduled_time: '11:30 AM', session_type: 'ACL Phase-3 Jump Landing Protocols', appointment_type: 'In-Person', resource_name: 'High Performance Turf', status: 'scheduled', notes: 'Force plate landing symmetry evaluation' },
  { id: 3, registration_id: 3, athlete_name: 'Karthik Raja', athlete_uid: 'ATH-2026-083', sport_type: 'Athletics', staff_id: 3, specialist_name: 'Dr. Rajesh', department_id: 2, department_name: 'Biomechanics & Motion Analysis', scheduled_date: '2026-11-11', scheduled_time: '02:00 PM', session_type: 'High Speed Video Sprint Analysis', appointment_type: 'In-Person', resource_name: '3D MoCap Lab', status: 'scheduled', notes: 'Ground contact time & stride frequency' },
  { id: 4, registration_id: 4, athlete_name: 'Meera Nair', athlete_uid: 'ATH-2026-084', sport_type: 'Swimming', staff_id: 1, specialist_name: 'Dr. Arunkumar', department_id: 1, department_name: 'Physiotherapy & Rehabilitation', scheduled_date: '2026-11-11', scheduled_time: '03:30 PM', session_type: 'Shoulder Dry Needling Therapy', appointment_type: 'In-Person', resource_name: 'Treatment Bay 3', status: 'scheduled', notes: 'Rotator cuff subacromial space clearance' },
  { id: 5, registration_id: 5, athlete_name: 'Devraj Patel', athlete_uid: 'ATH-2026-085', sport_type: 'Fitness', staff_id: 4, specialist_name: 'Dr. Sneha', department_id: 4, department_name: 'Sports Nutrition', scheduled_date: '2026-11-12', scheduled_time: '10:30 AM', session_type: 'Body Composition & Fueling Strategy', appointment_type: 'Online', meeting_platform: 'Google Meet', meeting_link: 'https://meet.google.com/css-nutri-conf', status: 'scheduled', notes: 'Review 3-day food log' }
];

export const DEMO_GROUP_SESSIONS: GroupSession[] = [
  { id: 1, title: 'State Cricket Fast Bowling Pre-Season Conditioning', department_name: 'Strength & Conditioning', coach_name: 'Coach Vikram', scheduled_date: '2026-11-12', scheduled_time: '07:00 AM', location: 'Indoor Athletics Track', athletes: ['Rohan Sharma', 'Karthik Raja', 'Devraj Patel'], max_capacity: 8, status: 'Scheduled' },
  { id: 2, title: 'Badminton Core Stability & Agility Drills', department_name: 'Strength & Conditioning', coach_name: 'Coach Vikram', scheduled_date: '2026-11-13', scheduled_time: '04:00 PM', location: 'Agility Turf Zone', athletes: ['Ananya Verma', 'Meera Nair'], max_capacity: 6, status: 'Scheduled' }
];

export const DEMO_INVOICES: Invoice[] = [
  { id: 1, invoice_id: 'INV-2026-1041', registration_id: 1, athlete_name: 'Rohan Sharma', billed_to: 'Rohan Sharma', total_amount: 10000, discount_amount: 1000, final_amount: 9000, payment_status: 'Paid', payment_mode: 'UPI', installment_plan: false, created_at: '2026-11-01', lines: [{ description: '10-Session Physio Rehab Package', quantity: 1, unit_price: 10000, total: 10000 }] },
  { id: 2, invoice_id: 'INV-2026-1042', registration_id: 2, athlete_name: 'Ananya Verma', billed_to: 'DYES Karnataka', total_amount: 9500, discount_amount: 0, final_amount: 9500, payment_status: 'Paid', payment_mode: 'Government Sponsored', installment_plan: false, created_at: '2026-11-03', lines: [{ description: '12-Session Athletic Conditioning', quantity: 1, unit_price: 9500, total: 9500 }] },
  { id: 3, invoice_id: 'INV-2026-1043', registration_id: 3, athlete_name: 'Karthik Raja', billed_to: 'Karthik Raja', total_amount: 3500, discount_amount: 0, final_amount: 3500, payment_status: 'Paid', payment_mode: 'Credit Card', installment_plan: false, created_at: '2026-11-05', lines: [{ description: 'Running Gait 3D Biomechanical Analysis', quantity: 1, unit_price: 3500, total: 3500 }] },
  { id: 4, invoice_id: 'INV-2026-1044', registration_id: 4, athlete_name: 'Meera Nair', billed_to: 'Meera Nair', total_amount: 18000, discount_amount: 1500, final_amount: 16500, payment_status: 'Partially Paid', payment_mode: 'Net Banking', installment_plan: true, number_of_installments: 3, balance_due: 5500, created_at: '2026-11-08', lines: [{ description: 'Elite Athlete Comprehensive Package', quantity: 1, unit_price: 18000, total: 18000 }] },
  { id: 5, invoice_id: 'INV-2026-1045', registration_id: 5, athlete_name: 'Devraj Patel', billed_to: 'Devraj Patel', total_amount: 2500, discount_amount: 0, final_amount: 2500, payment_status: 'Pending', payment_mode: 'Cash', installment_plan: false, created_at: '2026-11-10', lines: [{ description: 'Comprehensive Sports Nutrition Plan', quantity: 1, unit_price: 2500, total: 2500 }] }
];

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

export const DEMO_PATIENT_PACKAGES: PatientPackage[] = [
  { id: 1, registration_id: 1, athlete_name: 'Rohan Sharma', package_id: 1, package_name: '10-Session Physio Rehab Package', total_sessions: 10, sessions_completed: 4, status: 'Active', expiry_date: '2026-12-30' },
  { id: 2, registration_id: 2, athlete_name: 'Ananya Verma', package_id: 2, package_name: '12-Session Athletic Conditioning', total_sessions: 12, sessions_completed: 7, status: 'Active', expiry_date: '2026-12-15' },
  { id: 3, registration_id: 4, athlete_name: 'Meera Nair', package_id: 3, package_name: 'Elite Athlete Comprehensive Care', total_sessions: 16, sessions_completed: 2, status: 'Active', expiry_date: '2027-02-08' }
];

export const DEMO_EXPENDITURES: ExpenditureRecord[] = [
  { id: 1, expense_date: '2026-11-02', category: 'Medical Consumables', description: 'Kinesiology Tapes (20 rolls) & Dry Needles box', vendor: 'MedSupply Sports India', amount: 8400, payment_mode: 'Company Card', authorized_by: 'Centre Head' },
  { id: 2, expense_date: '2026-11-05', category: 'Gym Maintenance', description: 'Force plate calibration & barbell collar replacements', vendor: 'Kistler Instruments India', amount: 14500, payment_mode: 'Bank Transfer', authorized_by: 'Director' },
  { id: 3, expense_date: '2026-11-09', category: 'Office Supplies', description: 'Frontdesk clinical badge printer cartridges & files', vendor: 'Apex Office Supplies', amount: 3200, payment_mode: 'UPI', authorized_by: 'Admin' }
];

export const DEMO_LEAVE_REQUESTS: LeaveRequest[] = [
  { id: 1, staff_id: 2, staff_name: 'Coach Vikram', department: 'Strength & Conditioning', start_date: '2026-11-18', end_date: '2026-11-20', leave_type: 'Conference Duty', reason: 'Attending National High Performance Sports Summit', status: 'Approved', reviewer_notes: 'Approved. Reliever: Coach S&C Assistant', created_at: '2026-11-09' },
  { id: 2, staff_id: 4, staff_name: 'Dr. Sneha', department: 'Sports Nutrition', start_date: '2026-11-25', end_date: '2026-11-26', leave_type: 'Casual Leave', reason: 'Personal commitments', status: 'Pending', created_at: '2026-11-10' }
];

export const DEMO_TRANSFERS: TransferRequest[] = [
  { id: 1, athlete_name: 'Rohan Sharma', from_specialist: 'Dr. Arunkumar (Physio)', to_specialist: 'Dr. Rajesh (Biomechanics)', reason: 'Patient completed acute pain phase; requires force plate running analysis before completing return-to-bowling phase', status: 'Pending', created_at: '2026-11-10' }
];

export const DEMO_MEETINGS: CrossDepartmentMeeting[] = [
  { id: 1, title: 'Ananya Verma (Badminton ACL) Return-to-Competition Case Review', meeting_at: '2026-11-13 03:00 PM', location: 'Conference Boardroom A', departments: ['Physiotherapy', 'Strength & Conditioning', 'Sports Medicine'], notes: 'Review isokinetic quad/hamstring index and hop-test clearance prior to state ranking tournament entry.', host_name: 'Dr. Rajesh (HOD)' },
  { id: 2, title: 'Quarterly High Performance Protocol Alignment', meeting_at: '2026-11-18 11:00 AM', location: 'Auditorium & Virtual Stream', departments: ['All Sports Science Departments'], notes: 'Sync across all departments for DYES squad winter training schedule.', host_name: 'Centre Head' }
];

export const DEMO_ATTENDANCE: StaffAttendanceRecord[] = [
  { id: 1, staff_id: 1, staff_name: 'Dr. Arunkumar', department_name: 'Physiotherapy', date: '2026-11-11', clock_in: '08:55 AM', clock_out: null, status: 'Present', total_hours: 4.5, lunch_override: false },
  { id: 2, staff_id: 2, staff_name: 'Coach Vikram', department_name: 'Strength & Conditioning', date: '2026-11-11', clock_in: '09:02 AM', clock_out: null, status: 'Present', total_hours: 4.4, lunch_override: false },
  { id: 3, staff_id: 3, staff_name: 'Dr. Rajesh', department_name: 'Biomechanics', date: '2026-11-11', clock_in: '09:15 AM', clock_out: null, status: 'Late', total_hours: 4.2, lunch_override: false },
  { id: 4, staff_id: 4, staff_name: 'Dr. Sneha', department_name: 'Sports Nutrition', date: '2026-11-11', clock_in: '08:50 AM', clock_out: null, status: 'Present', total_hours: 4.6, lunch_override: false },
  { id: 5, staff_id: 5, staff_name: 'Dr. Priya', department_name: 'Sports Psychology', date: '2026-11-11', clock_in: '09:00 AM', clock_out: null, status: 'Present', total_hours: 4.5, lunch_override: false },
  { id: 6, staff_id: 6, staff_name: 'Dr. Ramanathan', department_name: 'Sports Medicine', date: '2026-11-11', clock_in: '09:30 AM', clock_out: null, status: 'On Duty', total_hours: 4.0, lunch_override: false }
];

export const DEMO_HOLIDAYS: StaffHoliday[] = [
  { id: 1, holiday_date: '2026-01-26', holiday_name: 'Republic Day', holiday_type: 'National' },
  { id: 2, holiday_date: '2026-08-15', holiday_name: 'Independence Day', holiday_type: 'National' },
  { id: 3, holiday_date: '2026-10-02', holiday_name: 'Gandhi Jayanti', holiday_type: 'National' },
  { id: 4, holiday_date: '2026-11-01', holiday_name: 'Kannada Rajyotsava', holiday_type: 'Centre Mandatory' },
  { id: 5, holiday_date: '2026-12-25', holiday_name: 'Christmas', holiday_type: 'Festival' }
];

export const DEMO_INTERN_MENTORS: InternMentorAssignment[] = [
  { id: 1, intern_id: 1, intern_name: 'Kavya S.', mentor_id: 1, mentor_name: 'Dr. Arunkumar', department: 'Physiotherapy & Rehabilitation', rotation_start: '2026-06-01', rotation_end: '2026-12-01', status: 'Active' },
  { id: 2, intern_id: 2, intern_name: 'Nikhil Gowda', mentor_id: 3, mentor_name: 'Dr. Rajesh', department: 'Biomechanics & Motion Analysis', rotation_start: '2026-06-01', rotation_end: '2026-12-01', status: 'Active' },
  { id: 3, intern_id: 3, intern_name: 'Pooja Hegde', mentor_id: 2, mentor_name: 'Coach Vikram', department: 'Strength & Conditioning', rotation_start: '2026-09-01', rotation_end: '2026-12-01', status: 'Active' },
  { id: 4, intern_id: 4, intern_name: 'Aditya Rao', mentor_id: 4, mentor_name: 'Dr. Sneha', department: 'Sports Nutrition', rotation_start: '2026-09-01', rotation_end: '2026-12-01', status: 'Active' }
];

export const DEMO_WEEKLY_EVALUATIONS: InternWeeklyEvaluation[] = [
  { id: 1, intern_id: 1, intern_name: 'Kavya S.', week_number: 12, mentor_name: 'Dr. Arunkumar', clinical_score: 4, professionalism_score: 5, documentation_score: 4, feedback: 'Strong grasp of goniometric evaluation; demonstrating good palpation technique on patellar tendon patients.', date: '2026-11-08' },
  { id: 2, intern_id: 2, intern_name: 'Nikhil Gowda', week_number: 12, mentor_name: 'Dr. Rajesh', clinical_score: 4, professionalism_score: 4, documentation_score: 5, feedback: 'Accurately calibrated 3D high-speed retro-reflective cameras for runner testing.', date: '2026-11-08' }
];

export const DEMO_NUTRITION_RECALLS: NutritionDietaryRecall[] = [
  { 
    id: 1, 
    athlete_id: 1, 
    athlete_name: 'Rohan Sharma', 
    date: '2026-11-10', 
    breakfast: '4 egg whites + 2 whole grain toasts + 250ml milk + 1 banana',
    mid_morning: 'Handful almonds & walnuts + 1 apple',
    lunch: '150g grilled chicken breast + 1.5 cups brown rice + mixed greens dal salad',
    evening_snack: 'Whey protein isolate shake (1 scoop) + oats porridge',
    dinner: '2 rotis + 150g paneer bhurji + cucumber salad',
    post_dinner: 'Chamomile tea + 5 soaked badams',
    hydration_liters: 3.8,
    target_calories: 2800,
    target_protein_g: 160,
    target_carbs_g: 340,
    target_fat_g: 65,
    supplements: 'Creatine Monohydrate 5g, Whey Isolate 30g, Omega-3 1000mg, Vitamin D3 2000 IU'
  }
];

export const DEMO_PSYCHOLOGY_REPORTS: PsychologySessionReport[] = [
  {
    id: 1,
    athlete_id: 2,
    athlete_name: 'Ananya Verma',
    date: '2026-11-09',
    mental_state: 'Focused, mild re-injury anxiety on sudden court deceleration',
    arousal_level: 6,
    anxiety_index: 4,
    stress_score: 5,
    cognitive_drills: 'Box breathing (4-4-4-4) before match simulation, self-talk cueing ("Strong & planted")',
    biofeedback_notes: 'HRV coherence achieved at 0.1 Hz pacing; recovery heart rate within normal athletic baseline',
    competition_mindset: 'High motivation to return to state circuit; shifting focus from injury protection to shot execution'
  }
];

export const DEMO_IT_TICKETS: ITTicket[] = [
  { id: 1, ticket_code: 'IT-TCK-101', requested_by: 'Dr. Arunkumar', department: 'Physiotherapy', category: 'Hardware/Printer', priority: 'Medium', subject: 'Rehab Bay 2 thermal label printer offline', description: 'Label printer not picking up IP address on CSS internal subnet.', status: 'In Progress', created_at: '2026-11-11 09:30 AM' },
  { id: 2, ticket_code: 'IT-TCK-102', requested_by: 'Frontdesk Team', department: 'Admin', category: 'Account Lockout', priority: 'High', subject: 'Intern registration batch portal password sync', description: 'Batch 2026-B interns need credentials dispatch triggered to college emails.', status: 'Open', created_at: '2026-11-11 10:15 AM' }
];

export const DEMO_REPORT_UNLOCKS: ReportUnlockRequest[] = [
  { id: 1, report_code: 'PHY-REP-2026-081', athlete_name: 'Rohan Sharma', specialist_name: 'Dr. Arunkumar', department: 'Physiotherapy', reason: 'Need to add physician differential diagnosis from external MRI second opinion', status: 'Pending', requested_at: '2026-11-11 10:20 AM' }
];

export const DEMO_PROMOTIONS: PromotionRecord[] = [
  { id: 1, staff_id: 1, staff_name: 'Dr. Arunkumar', current_designation: 'Senior Physiotherapist', proposed_designation: 'Head of Clinical Physiotherapy & Sports Rehab', current_salary: 85000, proposed_salary: 105000, reason: 'Exemplary clinical outcomes, mentored 4 intern batches, 98% patient satisfaction', status: 'Pending', date: '2026-11-01' }
];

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
    staff_count: 5,
    athlete_count: 32,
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
    staff_count: 3,
    athlete_count: 18,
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
    staff_count: 2,
    athlete_count: 14,
    created_at: '2026-06-01'
  }
];

export const DEMO_USERS: UserAccount[] = [
  { id: '1', username: 'superadmin', role: 'Super Admin', full_name: 'System Administrator', email: 'admin@sixscss.com', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-11 10:45 AM' },
  { id: '2', username: 'dr.arunkumar', role: 'Specialist', full_name: 'Dr. Arunkumar Physio', email: 'arun.physio@sixscss.com', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 09:12 AM' },
  { id: '3', username: 'coach.vikram', role: 'Specialist', full_name: 'Coach Vikram S&C', email: 'vikram.snc@sixscss.com', branch_id: 3, branch_name: 'Mysuru - Chamundi Athletic Performance Hub', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 08:50 AM' },
  { id: '4', username: 'frontdesk', role: 'Admin', full_name: 'Frontdesk Team Lead', email: 'frontdesk@sixscss.com', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 08:30 AM' },
  { id: '5', username: 'centre.head', role: 'Centre Head', full_name: 'Dr. Rajesh (HOD)', email: 'rajesh.bio@sixscss.com', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-10 05:20 PM' },
  { id: '6', username: 'dr.ramanathan', role: 'Specialist', full_name: 'Dr. Ramanathan', email: 'dr.ram@sixscss.com', branch_id: 2, branch_name: 'Chennai - Sports Science & Rehab Annex', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-10 02:15 PM' }
];
