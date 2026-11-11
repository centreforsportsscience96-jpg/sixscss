import { createClient } from '@supabase/supabase-js';
import { 
  Department, 
  SpecialistStaff, 
  AthleteRegistration, 
  SessionAllocation, 
  Invoice, 
  PackageItem, 
  LeaveRequest, 
  StaffAttendanceRecord 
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
// DEMO / FALLBACK DATA
// Enables the software to run instantly with full fidelity prior to entering Supabase keys
// ============================================================================

export const DEMO_DEPARTMENTS: Department[] = [
  { id: 1, name: 'Physiotherapy & Rehabilitation', code: 'PHYSIO', description: 'Injury management, manual therapy & rehab', hod_name: 'Dr. Arunkumar Physio', is_active: true },
  { id: 2, name: 'Biomechanics & Motion Analysis', code: 'BIOMECH', description: '3D motion capture & force plate diagnostics', hod_name: 'Dr. Rajesh Biomechanics', is_active: true },
  { id: 3, name: 'Strength & Conditioning', code: 'SNC', description: 'Power, speed, agility and athletic conditioning', hod_name: 'Coach Vikram S&C', is_active: true },
  { id: 4, name: 'Sports Nutrition', code: 'NUTRITION', description: 'Dietary planning and body composition assessment', hod_name: 'Dr. Sneha Nutrition', is_active: true },
  { id: 5, name: 'Sports Psychology', code: 'PSYCH', description: 'Mental resilience, focus & cognitive training', hod_name: 'Dr. Priya Psychology', is_active: true },
  { id: 6, name: 'Sports Medicine', code: 'MEDICINE', description: 'Physician diagnosis, screening & injury clearance', hod_name: 'Dr. Ramanathan Medical', is_active: true },
];

export const DEMO_STAFF: SpecialistStaff[] = [
  { id: 1, staff_id: 'CSS-STF-001', full_name: 'Dr. Arunkumar', email: 'arun.physio@sixscss.com', phone: '+91 98401 23456', designation: 'Senior Physiotherapist & HOD', primary_department_id: 1, department_name: 'Physiotherapy & Rehabilitation', mapped_department_ids: [1, 2], is_active: true },
  { id: 2, staff_id: 'CSS-STF-002', full_name: 'Coach Vikram', email: 'vikram.snc@sixscss.com', phone: '+91 98402 34567', designation: 'Head Strength Coach', primary_department_id: 3, department_name: 'Strength & Conditioning', mapped_department_ids: [3], is_active: true },
  { id: 3, staff_id: 'CSS-STF-003', full_name: 'Dr. Rajesh', email: 'rajesh.bio@sixscss.com', phone: '+91 98403 45678', designation: 'Biomechanist Lead', primary_department_id: 2, department_name: 'Biomechanics & Motion Analysis', mapped_department_ids: [2, 1], is_active: true },
  { id: 4, staff_id: 'CSS-STF-004', full_name: 'Dr. Sneha', email: 'sneha.nutri@sixscss.com', phone: '+91 98404 56789', designation: 'Chief Sports Nutritionist', primary_department_id: 4, department_name: 'Sports Nutrition', mapped_department_ids: [4], is_active: true },
  { id: 5, staff_id: 'CSS-STF-005', full_name: 'Dr. Priya', email: 'priya.psych@sixscss.com', phone: '+91 98405 67890', designation: 'Performance Psychologist', primary_department_id: 5, department_name: 'Sports Psychology', mapped_department_ids: [5], is_active: true }
];

export const DEMO_ATHLETES: AthleteRegistration[] = [
  { id: 1, athlete_uid: 'ATH-2026-081', full_name: 'Rohan Sharma', dob: '2004-05-14', gender: 'Male', phone: '+91 91234 56789', email: 'rohan.sharma@example.com', address: '42 Sports Village Road', city: 'Bengaluru', category: 'Athlete', billing_category: 'Regular', sport_type: 'Cricket (Fast Bowler)', blood_group: 'B+', dominant_side: 'Right', current_role: 'State Player', visit_purpose: 'Lumbar spine biomechanics and rehabilitation', coach_name: 'Coach Ramesh', coach_phone: '+91 98888 11111', payment_mode: 'UPI', created_at: '2026-11-01' },
  { id: 2, athlete_uid: 'ATH-2026-082', full_name: 'Ananya Verma', dob: '2005-08-22', gender: 'Female', phone: '+91 92345 67890', email: 'ananya.verma@example.com', address: '12 Olympic Arena', city: 'Chennai', category: 'Athlete', billing_category: 'DYES', sport_type: 'Badminton (Singles)', blood_group: 'O+', dominant_side: 'Right', current_role: 'National Ranked', visit_purpose: 'Post-ACL reconstruction phase-3 conditioning', coach_name: 'Coach Gopichand Acad', coach_phone: '+91 98888 22222', payment_mode: 'DYES Sponsored', created_at: '2026-11-03' },
  { id: 3, athlete_uid: 'ATH-2026-083', full_name: 'Karthik Raja', dob: '2002-11-10', gender: 'Male', phone: '+91 93456 78901', email: 'karthik.raja@example.com', address: '77 Track Avenue', city: 'Bengaluru', category: 'Athlete', billing_category: 'Regular', sport_type: 'Athletics (100m Sprint)', blood_group: 'A+', dominant_side: 'Right', current_role: 'University Athlete', visit_purpose: 'Sprint biomechanics & hamstring power test', coach_name: 'Coach Suresh', coach_phone: '+91 98888 33333', payment_mode: 'Credit Card', created_at: '2026-11-05' },
  { id: 4, athlete_uid: 'ATH-2026-084', full_name: 'Meera Nair', dob: '2006-03-18', gender: 'Female', phone: '+91 94567 89012', email: 'meera.nair@example.com', address: '15 Lakefront Greens', city: 'Bengaluru', category: 'Athlete', billing_category: 'VIP', sport_type: 'Swimming (Freestyle)', blood_group: 'AB+', dominant_side: 'Right', current_role: 'Junior National', visit_purpose: 'Shoulder impingement evaluation and dry needling', coach_name: 'Coach David', coach_phone: '+91 98888 44444', payment_mode: 'Net Banking', created_at: '2026-11-08' },
  { id: 5, athlete_uid: 'ATH-2026-085', full_name: 'Devraj Patel', dob: '2001-09-05', gender: 'Male', phone: '+91 95678 90123', email: 'devraj.patel@example.com', address: '88 Ring Road', city: 'Ahmedabad', category: 'Visitor', billing_category: 'Regular', sport_type: 'General Fitness', blood_group: 'O-', dominant_side: 'Right', current_role: 'Club Member', visit_purpose: 'Comprehensive health & VO2 max test', coach_name: '', coach_phone: '', payment_mode: 'Cash', created_at: '2026-11-10' }
];

export const DEMO_SESSIONS: SessionAllocation[] = [
  { id: 1, registration_id: 1, athlete_name: 'Rohan Sharma', athlete_uid: 'ATH-2026-081', sport_type: 'Cricket', staff_id: 1, specialist_name: 'Dr. Arunkumar', department_id: 1, department_name: 'Physiotherapy & Rehabilitation', scheduled_date: '2026-11-11', scheduled_time: '10:00 AM', session_type: 'Lumbar Spine Manual Therapy', appointment_type: 'In-Person', status: 'in_progress', notes: 'Assess thoracic mobility and trigger points' },
  { id: 2, registration_id: 2, athlete_name: 'Ananya Verma', athlete_uid: 'ATH-2026-082', sport_type: 'Badminton', staff_id: 2, specialist_name: 'Coach Vikram', department_id: 3, department_name: 'Strength & Conditioning', scheduled_date: '2026-11-11', scheduled_time: '11:30 AM', session_type: 'ACL Phase-3 Jump Landing Protocols', appointment_type: 'In-Person', status: 'scheduled', notes: 'Force plate landing symmetry evaluation' },
  { id: 3, registration_id: 3, athlete_name: 'Karthik Raja', athlete_uid: 'ATH-2026-083', sport_type: 'Athletics', staff_id: 3, specialist_name: 'Dr. Rajesh', department_id: 2, department_name: 'Biomechanics & Motion Analysis', scheduled_date: '2026-11-11', scheduled_time: '02:00 PM', session_type: 'High Speed Video Sprint Analysis', appointment_type: 'In-Person', status: 'scheduled', notes: 'Ground contact time & stride frequency' },
  { id: 4, registration_id: 4, athlete_name: 'Meera Nair', athlete_uid: 'ATH-2026-084', sport_type: 'Swimming', staff_id: 1, specialist_name: 'Dr. Arunkumar', department_id: 1, department_name: 'Physiotherapy & Rehabilitation', scheduled_date: '2026-11-11', scheduled_time: '03:30 PM', session_type: 'Shoulder Dry Needling Therapy', appointment_type: 'In-Person', status: 'scheduled', notes: 'Rotator cuff subacromial space clearance' },
  { id: 5, registration_id: 5, athlete_name: 'Devraj Patel', athlete_uid: 'ATH-2026-085', sport_type: 'Fitness', staff_id: 4, specialist_name: 'Dr. Sneha', department_id: 4, department_name: 'Sports Nutrition', scheduled_date: '2026-11-12', scheduled_time: '10:30 AM', session_type: 'Body Composition & Fueling Strategy', appointment_type: 'Online', meeting_platform: 'Google Meet', meeting_link: 'https://meet.google.com/css-nutri-conf', status: 'scheduled', notes: 'Review 3-day food log' }
];

export const DEMO_INVOICES: Invoice[] = [
  { id: 1, invoice_id: 'INV-2026-1041', registration_id: 1, athlete_name: 'Rohan Sharma', billed_to: 'Rohan Sharma', total_amount: 10000, discount_amount: 1000, final_amount: 9000, payment_status: 'Paid', payment_mode: 'UPI', installment_plan: false, created_at: '2026-11-01', lines: [{ description: '10-Session Physio Rehab Package', quantity: 1, unit_price: 10000, total: 10000 }] },
  { id: 2, invoice_id: 'INV-2026-1042', registration_id: 2, athlete_name: 'Ananya Verma', billed_to: 'DYES Karnataka', total_amount: 9500, discount_amount: 0, final_amount: 9500, payment_status: 'Paid', payment_mode: 'Government Sponsored', installment_plan: false, created_at: '2026-11-03', lines: [{ description: '12-Session Athletic Conditioning', quantity: 1, unit_price: 9500, total: 9500 }] },
  { id: 3, invoice_id: 'INV-2026-1043', registration_id: 3, athlete_name: 'Karthik Raja', billed_to: 'Karthik Raja', total_amount: 3500, discount_amount: 0, final_amount: 3500, payment_status: 'Paid', payment_mode: 'Credit Card', installment_plan: false, created_at: '2026-11-05', lines: [{ description: 'Running Gait 3D Biomechanical Analysis', quantity: 1, unit_price: 3500, total: 3500 }] },
  { id: 4, invoice_id: 'INV-2026-1044', registration_id: 4, athlete_name: 'Meera Nair', billed_to: 'Meera Nair', total_amount: 18000, discount_amount: 1500, final_amount: 16500, payment_status: 'Partially Paid', payment_mode: 'Net Banking', installment_plan: true, created_at: '2026-11-08', lines: [{ description: 'Elite Athlete Comprehensive Package', quantity: 1, unit_price: 18000, total: 18000 }] },
  { id: 5, invoice_id: 'INV-2026-1045', registration_id: 5, athlete_name: 'Devraj Patel', billed_to: 'Devraj Patel', total_amount: 2500, discount_amount: 0, final_amount: 2500, payment_status: 'Pending', payment_mode: 'Cash', installment_plan: false, created_at: '2026-11-10', lines: [{ description: 'Comprehensive Sports Nutrition Plan', quantity: 1, unit_price: 2500, total: 2500 }] }
];

export const DEMO_PACKAGES: PackageItem[] = [
  { id: 1, name: 'PHYSIO_REHAB_10', display_name: '10-Session Physio Rehab Package', department_id: 1, department_name: 'Physiotherapy', total_sessions: 10, validity_days: 60, price: 10000 },
  { id: 2, name: 'SNC_PERF_12', display_name: '12-Session Athletic Conditioning', department_id: 3, department_name: 'Strength & Conditioning', total_sessions: 12, validity_days: 60, price: 9500 },
  { id: 3, name: 'ELITE_COMBO', display_name: 'Elite Athlete Comprehensive Care', department_id: 1, department_name: 'Multi-Department', total_sessions: 16, validity_days: 90, price: 18000 }
];

export const DEMO_LEAVE_REQUESTS: LeaveRequest[] = [
  { id: 1, staff_id: 2, staff_name: 'Coach Vikram', start_date: '2026-11-18', end_date: '2026-11-20', leave_type: 'Conference Duty', reason: 'Attending National High Performance Sports Summit', status: 'Approved', created_at: '2026-11-09' },
  { id: 2, staff_id: 4, staff_name: 'Dr. Sneha', start_date: '2026-11-25', end_date: '2026-11-26', leave_type: 'Casual Leave', reason: 'Personal commitments', status: 'Pending', created_at: '2026-11-10' }
];

export const DEMO_ATTENDANCE: StaffAttendanceRecord[] = [
  { id: 1, staff_id: 1, staff_name: 'Dr. Arunkumar', date: '2026-11-11', clock_in: '08:55 AM', clock_out: null, status: 'Present', total_hours: 4.5 },
  { id: 2, staff_id: 2, staff_name: 'Coach Vikram', date: '2026-11-11', clock_in: '09:02 AM', clock_out: null, status: 'Present', total_hours: 4.4 },
  { id: 3, staff_id: 3, staff_name: 'Dr. Rajesh', date: '2026-11-11', clock_in: '09:15 AM', clock_out: null, status: 'Late', total_hours: 4.2 },
  { id: 4, staff_id: 4, staff_name: 'Dr. Sneha', date: '2026-11-11', clock_in: '08:50 AM', clock_out: null, status: 'Present', total_hours: 4.6 },
  { id: 5, staff_id: 5, staff_name: 'Dr. Priya', date: '2026-11-11', clock_in: '09:00 AM', clock_out: null, status: 'Present', total_hours: 4.5 }
];
