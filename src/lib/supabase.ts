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
  { id: 1, name: 'Physiotherapy & Rehabilitation', code: 'PHYSIO', description: 'Injury management, manual therapy & rehab', hod_name: 'Dr. Arunkumar Physio', is_active: true, roles: ['Specialist', 'Physiotherapist', 'Senior Physiotherapist', 'Rehab Specialist'] },
  { id: 2, name: 'Biomechanics & Motion Analysis', code: 'BIOMECH', description: '3D motion capture & force plate diagnostics', hod_name: 'Dr. Rajesh Biomechanics', is_active: true, roles: ['Biomechanist Lead', 'Motion Analyst'] },
  { id: 3, name: 'Strength & Conditioning', code: 'SNC', description: 'Power, speed, agility and athletic conditioning', hod_name: 'Coach Vikram S&C', is_active: true, roles: ['Coach', 'Head Strength Coach', 'Conditioning Trainer'] },
  { id: 4, name: 'Sports Nutrition', code: 'NUTRITION', description: 'Dietary planning and body composition assessment', hod_name: 'Dr. Sneha Nutrition', is_active: true, roles: ['Chief Sports Nutritionist', 'Performance Dietitian'] },
  { id: 5, name: 'Sports Psychology', code: 'PSYCH', description: 'Mental resilience, focus & cognitive training', hod_name: 'Dr. Priya Psychology', is_active: true, roles: ['Performance Psychologist', 'Mental Conditioning Specialist'] },
  { id: 6, name: 'Sports Medicine & Consultation', code: 'MEDICINE', description: 'Physician diagnosis, screening & injury clearance', hod_name: 'Dr. Ramanathan Medical', is_active: true, roles: ['Consultant Sports Physician', 'Medical Officer'] },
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
  { id: 1, athlete_uid: 'ATH-2026-001', full_name: 'Rahul A S', email: 'rahulas8431@gmail.com', phone: '8431855738', sport_type: 'Cricket', sport_discipline: 'Fast Bowling & Batting', category: 'Athlete', status: 'Active', gender: 'Male', created_at: '2026-11-01' },
  { id: 2, athlete_uid: 'ATH-2026-002', full_name: 'Test Specialist', email: 'sptest@css.com', phone: '8431855722', sport_type: 'Tennis', sport_discipline: 'Singles Competitor', category: 'Athlete', status: 'Active', gender: 'Female', created_at: '2026-11-02' },
  { id: 3, athlete_uid: 'ATH-2026-003', full_name: 'Test_Admin', email: 'admin@css.com', phone: '8431855725', sport_type: 'Track & Field', sport_discipline: '100m / 200m Sprint', category: 'Athlete', status: 'Active', gender: 'Male', created_at: '2026-11-03' },
  { id: 4, athlete_uid: 'ATH-2026-004', full_name: 'Arjun Mehta', email: 'arjun.m@example.com', phone: '+91 98801 11223', sport_type: 'Badminton', sport_discipline: 'Singles Professional', category: 'Athlete', status: 'Active', gender: 'Male', created_at: '2026-11-05' },
  { id: 5, athlete_uid: 'ATH-2026-005', full_name: 'Priya Sen', email: 'priya.sen@example.com', phone: '+91 98802 22334', sport_type: 'Athletics', sport_discipline: '400m Hurdles', category: 'Athlete', status: 'Active', gender: 'Female', created_at: '2026-11-06' },
  { id: 6, athlete_uid: 'ATH-2026-006', full_name: 'Kavitha Raman', email: 'kavitha.r@example.com', phone: '+91 98803 33445', sport_type: 'Swimming', sport_discipline: '200m Freestyle', category: 'Athlete', status: 'Active', gender: 'Female', created_at: '2026-11-07' },
  { id: 7, athlete_uid: 'ATH-2026-007', full_name: 'Rohit Sharma', email: 'rohit.s@example.com', phone: '+91 98804 44556', sport_type: 'Cricket', sport_discipline: 'Opening Batsman', category: 'Athlete', status: 'Active', gender: 'Male', created_at: '2026-11-08' },
  { id: 8, athlete_uid: 'ATH-2026-008', full_name: 'Test Athlete', email: 'test.athlete@example.com', phone: '+91 98805 55667', sport_type: 'Football', sport_discipline: 'Striker / Forward', category: 'Athlete', status: 'Active', gender: 'Male', created_at: '2026-11-09' }
];

export const DEMO_SESSIONS: SessionAllocation[] = [
  // Nov 9, 2026
  {
    id: 1,
    registration_id: 4,
    athlete_name: 'Arjun Mehta',
    athlete_uid: 'ATH-2026-004',
    sport_type: 'Badminton',
    staff_id: 3,
    specialist_name: 'Dr. Rajesh',
    department_id: 2,
    department_name: 'Biomechanics & Motion Analysis',
    scheduled_date: '2026-11-09',
    scheduled_time: '09:30 AM',
    session_type: 'Running Gait 3D Biomechanical Analysis',
    appointment_type: 'In-Person',
    resource_name: 'Biomechanics Lab',
    status: 'completed',
    notes: 'Baseline smash mechanics and shoulder rotation capture.'
  },
  {
    id: 2,
    registration_id: 1,
    athlete_name: 'Rahul A S',
    athlete_uid: 'ATH-2026-001',
    sport_type: 'Cricket',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-09',
    scheduled_time: '11:00 AM',
    session_type: 'Physiotherapy Rehabilitation',
    appointment_type: 'In-Person',
    resource_name: 'Physio Bay 1',
    status: 'completed',
    notes: 'Hamstring eccentric loading and ultrasound therapy.'
  },

  // Nov 10, 2026
  {
    id: 3,
    registration_id: 5,
    athlete_name: 'Priya Sen',
    athlete_uid: 'ATH-2026-005',
    sport_type: 'Athletics',
    staff_id: 4,
    specialist_name: 'Dr. Sneha',
    department_id: 4,
    department_name: 'Sports Nutrition',
    scheduled_date: '2026-11-10',
    scheduled_time: '10:00 AM',
    session_type: 'Comprehensive Sports Nutrition Plan',
    appointment_type: 'In-Person',
    resource_name: 'Nutrition Consultation Room',
    status: 'completed',
    notes: 'Macro distribution for pre-competition training cycle.'
  },
  {
    id: 4,
    registration_id: 8,
    athlete_name: 'Test Athlete',
    athlete_uid: 'ATH-2026-008',
    sport_type: 'Football',
    staff_id: 2,
    specialist_name: 'Coach Vikram',
    department_id: 3,
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-10',
    scheduled_time: '02:30 PM',
    session_type: 'Strength & Conditioning Training',
    appointment_type: 'In-Person',
    resource_name: 'S&C Floor',
    status: 'completed',
    notes: 'Single leg power development and deceleration drills.'
  },
  {
    id: 5,
    registration_id: 6,
    athlete_name: 'Kavitha Raman',
    athlete_uid: 'ATH-2026-006',
    sport_type: 'Swimming',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-10',
    scheduled_time: '04:00 PM',
    session_type: 'Dry Needling Therapy',
    appointment_type: 'In-Person',
    resource_name: 'Physio Bay 2',
    status: 'completed',
    notes: 'Latissimus dorsi trigger point dry needling.'
  },

  // Nov 11, 2026
  {
    id: 6,
    registration_id: 7,
    athlete_name: 'Rohit Sharma',
    athlete_uid: 'ATH-2026-007',
    sport_type: 'Cricket',
    staff_id: 5,
    specialist_name: 'Dr. Priya',
    department_id: 5,
    department_name: 'Sports Psychology',
    scheduled_date: '2026-11-11',
    scheduled_time: '09:00 AM',
    session_type: 'Cognitive & Mental Conditioning',
    appointment_type: 'In-Person',
    resource_name: 'Psychology Room',
    status: 'completed',
    notes: 'Arousal control and pre-delivery breathwork focus.'
  },
  {
    id: 7,
    registration_id: 4,
    athlete_name: 'Arjun Mehta',
    athlete_uid: 'ATH-2026-004',
    sport_type: 'Badminton',
    staff_id: 3,
    specialist_name: 'Dr. Rajesh',
    department_id: 2,
    department_name: 'Biomechanics & Motion Analysis',
    scheduled_date: '2026-11-11',
    scheduled_time: '11:30 AM',
    session_type: 'Countermovement Jump Force Plate Profile',
    appointment_type: 'In-Person',
    resource_name: 'Biomechanics Lab',
    status: 'completed',
    notes: 'RSI-modified and eccentric rate of force development test.'
  },
  {
    id: 8,
    registration_id: 1,
    athlete_name: 'Rahul A S',
    athlete_uid: 'ATH-2026-001',
    sport_type: 'Cricket',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-11',
    scheduled_time: '03:00 PM',
    session_type: 'Manual Joint Mobilisation',
    appointment_type: 'In-Person',
    resource_name: 'Physio Bay 1',
    status: 'completed',
    notes: 'Glenohumeral posterior capsule release and rotator cuff loading.'
  },

  // Nov 12, 2026 (Today!)
  {
    id: 9,
    registration_id: 2,
    athlete_name: 'Test Specialist',
    athlete_uid: 'ATH-2026-002',
    sport_type: 'Tennis',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-12',
    scheduled_time: '09:30 AM',
    session_type: 'Initial Sports Assessment & Consultation',
    appointment_type: 'In-Person',
    resource_name: 'Physio Bay 1',
    status: 'completed',
    notes: 'Rotator cuff strength ratio testing and scapular dyskinesis check.'
  },
  {
    id: 10,
    registration_id: 1,
    athlete_name: 'Rahul A S',
    athlete_uid: 'ATH-2026-001',
    sport_type: 'Cricket',
    staff_id: 6,
    specialist_name: 'Dr. Ramanathan',
    department_id: 6,
    department_name: 'Sports Medicine & Consultation',
    scheduled_date: '2026-11-12',
    scheduled_time: '11:00 AM',
    session_type: 'Physician Injury Screening & Diagnostic Clearance',
    appointment_type: 'In-Person',
    resource_name: 'Sports Medicine Clinic',
    status: 'in_progress',
    notes: 'Lumbar stress reaction review with diagnostic MRI clearance.'
  },
  {
    id: 11,
    registration_id: 3,
    athlete_name: 'Test_Admin',
    athlete_uid: 'ATH-2026-003',
    sport_type: 'Track & Field',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-12',
    scheduled_time: '02:00 PM',
    session_type: 'Telehealth Video Consultation',
    appointment_type: 'Online',
    meeting_platform: 'Google Meet',
    meeting_link: 'https://meet.google.com/sixs-telehealth-001',
    resource_name: 'Telehealth Suite',
    status: 'scheduled',
    notes: 'Weekly progress check on patellar tendon eccentric exercises.'
  },
  {
    id: 12,
    registration_id: 4,
    athlete_name: 'Arjun Mehta',
    athlete_uid: 'ATH-2026-004',
    sport_type: 'Badminton',
    staff_id: 2,
    specialist_name: 'Coach Vikram',
    department_id: 3,
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-12',
    scheduled_time: '03:30 PM',
    session_type: 'Plyometric Power & Rate of Force Training',
    appointment_type: 'In-Person',
    resource_name: 'S&C Floor',
    status: 'scheduled',
    notes: 'Box jumps, medicine ball rotational throws and lateral bounds.'
  },
  {
    id: 13,
    registration_id: 5,
    athlete_name: 'Priya Sen',
    athlete_uid: 'ATH-2026-005',
    sport_type: 'Athletics',
    staff_id: 4,
    specialist_name: 'Dr. Sneha',
    department_id: 4,
    department_name: 'Sports Nutrition',
    scheduled_date: '2026-11-12',
    scheduled_time: '05:00 PM',
    session_type: 'Body Composition (ISAK Skinfolds & Bio-Impedance)',
    appointment_type: 'In-Person',
    resource_name: 'Nutrition Consultation Room',
    status: 'scheduled',
    notes: '7-site skinfold assessment and hydration status review.'
  },

  // Nov 13, 2026
  {
    id: 14,
    registration_id: 1,
    athlete_name: 'Rahul A S',
    athlete_uid: 'ATH-2026-001',
    sport_type: 'Cricket',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-13',
    scheduled_time: '10:00 AM',
    session_type: 'Physiotherapy Rehabilitation',
    appointment_type: 'In-Person',
    resource_name: 'Physio Bay 1',
    status: 'scheduled',
    notes: 'Thoracic extension and rotational trunk stability drills.'
  },
  {
    id: 15,
    registration_id: 7,
    athlete_name: 'Rohit Sharma',
    athlete_uid: 'ATH-2026-007',
    sport_type: 'Cricket',
    staff_id: 5,
    specialist_name: 'Dr. Priya',
    department_id: 5,
    department_name: 'Sports Psychology',
    scheduled_date: '2026-11-13',
    scheduled_time: '02:30 PM',
    session_type: 'Biofeedback & EEG Concentration Protocol',
    appointment_type: 'In-Person',
    resource_name: 'Psychology Room',
    status: 'scheduled',
    notes: 'Heart rate variability (HRV) biofeedback under stress simulations.'
  },

  // Nov 14, 2026
  {
    id: 16,
    registration_id: 6,
    athlete_name: 'Kavitha Raman',
    athlete_uid: 'ATH-2026-006',
    sport_type: 'Swimming',
    staff_id: 3,
    specialist_name: 'Dr. Rajesh',
    department_id: 2,
    department_name: 'Biomechanics & Motion Analysis',
    scheduled_date: '2026-11-14',
    scheduled_time: '11:00 AM',
    session_type: 'High-Speed Video Stroke Analysis',
    appointment_type: 'In-Person',
    resource_name: 'Motion Capture Lab',
    status: 'scheduled',
    notes: 'Catch phase elbow angle and underwater propulsive drag review.'
  },

  // Nov 16, 2026
  {
    id: 17,
    registration_id: 8,
    athlete_name: 'Test Athlete',
    athlete_uid: 'ATH-2026-008',
    sport_type: 'Football',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-16',
    scheduled_time: '10:30 AM',
    session_type: 'Return-to-Play Functional Movement Screen',
    appointment_type: 'In-Person',
    resource_name: 'Physio Bay 2',
    status: 'scheduled',
    notes: 'Y-balance test, triple hop for distance, and cutting agility.'
  },
  {
    id: 18,
    registration_id: 4,
    athlete_name: 'Arjun Mehta',
    athlete_uid: 'ATH-2026-004',
    sport_type: 'Badminton',
    staff_id: 3,
    specialist_name: 'Dr. Rajesh',
    department_id: 2,
    department_name: 'Biomechanics & Motion Analysis',
    scheduled_date: '2026-11-16',
    scheduled_time: '03:00 PM',
    session_type: 'Jump Landing Kinetic Asymmetry Test',
    appointment_type: 'In-Person',
    resource_name: 'Biomechanics Lab',
    status: 'scheduled',
    notes: 'Force plate bilateral symmetry index (BSI) during drop vertical jumps.'
  },

  // Nov 18, 2026
  {
    id: 19,
    registration_id: 5,
    athlete_name: 'Priya Sen',
    athlete_uid: 'ATH-2026-005',
    sport_type: 'Athletics',
    staff_id: 4,
    specialist_name: 'Dr. Sneha',
    department_id: 4,
    department_name: 'Sports Nutrition',
    scheduled_date: '2026-11-18',
    scheduled_time: '09:30 AM',
    session_type: 'Sweat Rate & Electrolyte Replacement Protocol',
    appointment_type: 'In-Person',
    resource_name: 'Nutrition Consultation Room',
    status: 'scheduled',
    notes: 'Sodium sweat patch testing and individualized electrolyte plan.'
  },
  {
    id: 20,
    registration_id: 1,
    athlete_name: 'Rahul A S',
    athlete_uid: 'ATH-2026-001',
    sport_type: 'Cricket',
    staff_id: 2,
    specialist_name: 'Coach Vikram',
    department_id: 3,
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-18',
    scheduled_time: '04:00 PM',
    session_type: 'Rotational Velocity & Medicine Ball Power',
    appointment_type: 'In-Person',
    resource_name: 'S&C Floor',
    status: 'scheduled',
    notes: 'Radar gun ball exit velocity and cable rotational chop test.'
  },

  // Nov 20, 2026
  {
    id: 21,
    registration_id: 2,
    athlete_name: 'Test Specialist',
    athlete_uid: 'ATH-2026-002',
    sport_type: 'Tennis',
    staff_id: 1,
    specialist_name: 'Dr. Arunkumar',
    department_id: 1,
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-20',
    scheduled_time: '11:00 AM',
    session_type: 'Telehealth Video Consultation',
    appointment_type: 'Online',
    meeting_platform: 'Google Meet',
    meeting_link: 'https://meet.google.com/sixs-telehealth-002',
    resource_name: 'Telehealth Suite',
    status: 'scheduled',
    notes: 'Remote monitoring of shoulder isometric resistance band regimen.'
  }
];

export const DEMO_GROUP_SESSIONS: GroupSession[] = [
  {
    id: 1,
    title: 'Elite Cricket Fast Bowlers Power & Conditioning',
    coach_name: 'Coach Vikram',
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-14',
    scheduled_time: '08:30 AM',
    location: 'High Performance Turf Zone',
    athletes: ['Rahul A S', 'Rohit Sharma', 'Test Athlete'],
    max_capacity: 8,
    status: 'Scheduled'
  },
  {
    id: 2,
    title: 'Badminton National Squad Agility & Footwork Clinic',
    coach_name: 'Coach Vikram',
    department_name: 'Strength & Conditioning',
    scheduled_date: '2026-11-17',
    scheduled_time: '07:30 AM',
    location: 'Indoor Sprint Track & Agility Area',
    athletes: ['Arjun Mehta', 'Priya Sen'],
    max_capacity: 6,
    status: 'Scheduled'
  },
  {
    id: 3,
    title: 'Pre-Competition Recovery & Mobility Immersion',
    coach_name: 'Dr. Arunkumar',
    department_name: 'Physiotherapy & Rehabilitation',
    scheduled_date: '2026-11-21',
    scheduled_time: '09:00 AM',
    location: 'Hydrotherapy & Recovery Suite',
    athletes: ['Rahul A S', 'Kavitha Raman', 'Test Specialist', 'Arjun Mehta'],
    max_capacity: 10,
    status: 'Scheduled'
  }
];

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

export const DEMO_HOLIDAYS: StaffHoliday[] = [
  { id: 1, holiday_date: '2026-01-26', holiday_name: 'Republic Day', holiday_type: 'National' },
  { id: 2, holiday_date: '2026-08-15', holiday_name: 'Independence Day', holiday_type: 'National' },
  { id: 3, holiday_date: '2026-10-02', holiday_name: 'Gandhi Jayanti', holiday_type: 'National' },
  { id: 4, holiday_date: '2026-11-01', holiday_name: 'Kannada Rajyotsava', holiday_type: 'Centre Mandatory' },
  { id: 5, holiday_date: '2026-12-25', holiday_name: 'Christmas', holiday_type: 'Festival' }
];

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
  { id: '1', username: 'itsupport@css.com', role: 'IT Support', full_name: 'IT Support Team', email: 'itsupport@css.com', password: 'qwerty123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-12 09:00 AM' },
  { id: '2', username: 'superadmin', role: 'Super Admin', full_name: 'System Administrator', email: 'admin@sixscss.com', password: 'password123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-11 10:45 AM' },
  { id: '3', username: 'dr.arunkumar', role: 'Specialist', full_name: 'Dr. Arunkumar Physio', email: 'arun.physio@sixscss.com', password: 'password123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 09:12 AM' },
  { id: '4', username: 'coach.vikram', role: 'Coach', full_name: 'Coach Vikram S&C', email: 'vikram.snc@sixscss.com', password: 'password123', branch_id: 3, branch_name: 'Mysuru - Chamundi Athletic Performance Hub', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 08:50 AM' },
  { id: '5', username: 'frontdesk', role: 'Admin', full_name: 'Frontdesk Team Lead', email: 'frontdesk@sixscss.com', password: 'password123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-11 08:30 AM' },
  { id: '6', username: 'centre.head', role: 'Centre Head', full_name: 'Dr. Rajesh (HOD)', email: 'rajesh.bio@sixscss.com', password: 'password123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: true, last_login: '2026-11-10 05:20 PM' },
  { id: '7', username: 'accountant', role: 'Accountant', full_name: 'Senior Finance Officer', email: 'accounts@sixscss.com', password: 'password123', branch_id: 1, branch_name: 'Bengaluru - Main High Performance Centre', is_active: true, is_locked: false, ams_permission: true, centre_head_permission: false, last_login: '2026-11-10 03:00 PM' }
];
