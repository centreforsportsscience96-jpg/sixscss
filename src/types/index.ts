export type UserRole =
  | 'Super Admin'
  | 'Director'
  | 'Centre Head'
  | 'Admin'
  | 'Specialist'
  | 'Accountant'
  | 'Intern Coordinator'
  | 'Interns'
  | 'College Coordinator'
  | 'Coach'
  | 'Athlete'
  | 'IT Support';

export interface Branch {
  id: number;
  branch_code: string;
  code?: string;
  name: string;
  city: string;
  state: string;
  address: string;
  contact_person: string;
  phone: string;
  email: string;
  is_active: boolean;
  staff_count?: number;
  athlete_count?: number;
  created_at: string;
  facilities?: string[];
  capacity?: number;
}

export interface UserAccount {
  id: string;
  username: string;
  role: string;
  full_name: string;
  email?: string;
  password?: string;
  branch_id: number;
  branch_name: string;
  is_active: boolean;
  is_locked: boolean;
  centre_head_permission: boolean;
  last_login: string;
  /** Portal logins (Athlete / Visitor / Intern) are linked to their registration. */
  registration_id?: number | null;
}

export interface JoiningSubmission {
  id: string;
  joining_date: string;
  full_name: string;
  dob: string;
  gender: string;
  contact_number: string;
  email: string;
  blood_group: string;
  permanent_address: string;
  permanent_city: string;
  permanent_state: string;
  permanent_postal_code: string;
  position_job_title: string;
  department: string;
  employment_type: string[];
  documents: string[];
  bank_name?: string;
  account_number?: string;
  ifsc_code?: string;
  pan_number?: string;
  emergency_contact_name?: string;
  emergency_contact_phone?: string;
  emergency_contact_relation?: string;
  created_at: string;
  onboarded_at?: string | null;
  onboarded_username?: string | null;
  initial_password?: string | null;
  onboarded_role?: string | null;
  onboarded_branch?: string | null;
  user_id?: string | null;
}

export interface UserProfile {
  id: string;
  email: string;
  full_name: string;
  name?: string;
  role: UserRole;
  primary_role?: UserRole;
  phone?: string;
  avatar_url?: string;
  department_name?: string;
  branch_id?: number;
  branch_name?: string;
}

export interface Department {
  id: number;
  name: string;
  code: string;
  description: string;
  hod_name: string;
  is_active: boolean;
  roles?: string[];
  created_at?: string;
  updated_at?: string;
}

export interface AppRole {
  id: string;
  label: string;
  department_id?: number;
  department_name?: string;
  description: string;
  icon?: string;
  iconBg?: string;
  iconColor?: string;
  is_system?: boolean;
  is_active: boolean;
  show_in_login: boolean;
  permissions?: string[];
  created_at?: string;
}

export interface SpecialistStaff {
  id: number;
  staff_id: string;
  full_name: string;
  email: string;
  phone: string;
  designation: string;
  primary_department_id: number;
  department_name?: string;
  mapped_department_ids?: number[];
  /** Login account (profiles.id) this specialist belongs to. */
  account_id?: string;
  /** False when the login has no `staff` row yet: its `id` is only a placeholder and must never be saved. */
  has_staff_record?: boolean;
  branch_id?: number;
  branch_name?: string;
  is_active: boolean;
}

export interface AthleteRegistration {
  id: number;
  athlete_uid: string;
  full_name: string;
  dob: string;
  gender: string;
  phone: string;
  email: string;
  address?: string;
  city?: string;
  branch_id?: number;
  branch_name?: string;
  category: 'Athlete' | 'Visitor' | 'Intern' | 'VIP' | 'DYES' | 'GETHNA';
  billing_category: 'Regular' | 'DYES' | 'GETHNA' | 'VIP';
  sport_type: string;
  sport?: string;
  assigned_specialist?: string;
  amount_paid?: number;
  counselling_completed?: boolean;
  counselling_status?: string;
  blood_group?: string;
  dominant_side?: string;
  current_role?: string;
  visit_purpose?: string;
  college?: string;
  coach_name?: string;
  coach_phone?: string;
  payment_mode?: string;
  created_at: string;
  vip_flag?: boolean;
  photo_path?: string;
  allotted_department_id?: number | null;
  medical_history_docs?: { name: string; url: string; date: string; type: string }[];
}

export interface SessionAllocation {
  id: number;
  registration_id: number;
  athlete_name: string;
  athlete_uid: string;
  sport_type: string;
  staff_id: number;
  specialist_name: string;
  department_id: number;
  department_name: string;
  scheduled_date: string;
  scheduled_time: string;
  session_type: string;
  appointment_type: 'In-Person' | 'Online';
  meeting_platform?: string;
  meeting_link?: string;
  resource_name?: string;
  status: 'scheduled' | 'in_progress' | 'completed' | 'cancelled' | 'reassignment_required';
  notes?: string;
  programme_id?: number | string | null;
  session_number?: number;
  end_time?: string;
  reassigned_from_staff_id?: number | null;
  reassignment_reason?: string | null;
}

export interface GroupSession {
  id: number;
  title: string;
  department_name: string;
  coach_name: string;
  lead_staff_id?: number | null;
  scheduled_date: string;
  scheduled_time: string;
  location: string;
  athletes: string[];
  max_capacity: number;
  status: 'Scheduled' | 'Completed' | 'Cancelled';
}

export interface Invoice {
  id: number;
  invoice_id: string;
  registration_id: number;
  athlete_name: string;
  billed_to: string;
  total_amount: number;
  discount_amount: number;
  final_amount: number;
  payment_status: 'Paid' | 'Pending' | 'Partially Paid' | 'Cancelled';
  payment_mode: string;
  installment_plan: boolean;
  number_of_installments?: number;
  balance_due?: number;
  notes?: string;
  created_at: string;
  lines?: InvoiceLine[];
}

export interface InvoiceLine {
  id?: number;
  description: string;
  quantity: number;
  unit_price: number;
  total: number;
}

export interface TreatmentPrice {
  id: number;
  treatment_code: string;
  treatment_name: string;
  amount: number;
  department_id: number;
  department_name: string;
  is_extra_treatment: boolean;
  is_active: boolean;
}

export interface PackageItem {
  id: number;
  name: string;
  display_name: string;
  department_id: number;
  department_name?: string;
  total_sessions: number;
  validity_days: number;
  price: number;
}

export interface PatientPackage {
  id: number;
  registration_id: number;
  athlete_name: string;
  package_id: number;
  package_name: string;
  total_sessions: number;
  sessions_completed: number;
  status: 'Active' | 'Completed' | 'Expired';
  expiry_date: string;
}

export interface ExpenditureRecord {
  id: number;
  expense_date: string;
  category: 'Medical Consumables' | 'Gym Maintenance' | 'Office Supplies' | 'Travel & Camp' | 'Refreshments & Utilities';
  description: string;
  vendor: string;
  amount: number;
  payment_mode: string;
  authorized_by: string;
}

export interface LeaveRequest {
  id: number;
  staff_id: number;
  staff_name: string;
  department?: string;
  start_date: string;
  end_date: string;
  leave_type: string;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
  reviewer_notes?: string;
  created_at: string;
}

export interface TransferRequest {
  id: number;
  athlete_name: string;
  from_specialist: string;
  to_specialist: string;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
  created_at: string;
}

export interface CrossDepartmentMeeting {
  id: number;
  title: string;
  meeting_at: string;
  location: string;
  departments: string[];
  notes: string;
  host_name: string;
}

export interface PromotionRecord {
  id: number;
  staff_id: number;
  staff_name: string;
  current_designation: string;
  proposed_designation: string;
  current_salary: number;
  proposed_salary: number;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
  date: string;
}

export interface StaffAttendanceRecord {
  id: number;
  staff_id: number;
  staff_name: string;
  department_name?: string;
  date: string;
  clock_in: string | null;
  clock_out: string | null;
  status: 'Present' | 'Absent' | 'Half-day' | 'Late' | 'On Duty';
  total_hours: number;
  lunch_override?: boolean;
  notes?: string;
  start_type?: 'in_office' | 'out_of_office' | string;
  end_type?: string;
}

export interface StaffHoliday {
  id: number;
  holiday_date: string;
  holiday_name: string;
  holiday_type: 'National' | 'Festival' | 'Centre Mandatory';
}

export interface InternMentorAssignment {
  id: number;
  intern_id: number;
  intern_name: string;
  mentor_id: number;
  mentor_name: string;
  department: string;
  rotation_start: string;
  rotation_end: string;
  status: 'Active' | 'Completed';
}

export interface InternWeeklyEvaluation {
  id: number;
  intern_id: number;
  intern_name: string;
  week_number: number;
  mentor_name: string;
  clinical_score: number; // 1-5
  professionalism_score: number; // 1-5
  documentation_score: number; // 1-5
  feedback: string;
  date: string;
}

export interface NutritionDietaryRecall {
  id: number;
  athlete_id: number;
  athlete_name: string;
  date: string;
  breakfast: string;
  mid_morning: string;
  lunch: string;
  evening_snack: string;
  dinner: string;
  post_dinner: string;
  hydration_liters: number;
  target_calories: number;
  target_protein_g: number;
  target_carbs_g: number;
  target_fat_g: number;
  supplements: string;
}

export interface PsychologySessionReport {
  id: number;
  athlete_id: number;
  athlete_name: string;
  date: string;
  mental_state: string;
  arousal_level: number; // 1-10
  anxiety_index: number; // 1-10
  stress_score: number; // 1-10
  cognitive_drills: string;
  biofeedback_notes: string;
  competition_mindset: string;
}

export interface ITTicket {
  id: number;
  ticket_code: string;
  requested_by: string;
  department: string;
  category: 'Hardware/Printer' | 'Software/Bug' | 'Account Lockout' | 'Network' | 'Data Correction';
  priority: 'Low' | 'Medium' | 'High' | 'Urgent';
  subject: string;
  description: string;
  status: 'Open' | 'In Progress' | 'Resolved';
  created_at: string;
}

export interface ReportUnlockRequest {
  id: number;
  report_code: string;
  athlete_name: string;
  specialist_name: string;
  department: string;
  reason: string;
  status: 'Pending' | 'Granted' | 'Rejected';
  requested_at: string;
}

// ============================================================================
// SPECIALIST ECOSYSTEM TYPES (Legacy PHP Parity)
// ============================================================================

export type DepartmentKind = 'physio' | 'snc' | 'biomech' | 'psych' | 'nutrition';

export interface HodDepartmentContext {
  departmentId: number;
  departmentName: string;
  kind: DepartmentKind | 'other';
  isHod: boolean;
  isPrimary: boolean;
}

export interface ExtendedRegistration extends AthleteRegistration {
  allotted_department_id?: number | null;
  allotted_department_name?: string;
  allotted_staff_id?: number | null;
  referred_to_department_id?: number | null;
  appointment_date?: string | null;
  appointment_time?: string | null;
  appointment_status?: 'Pending' | 'Allotted' | 'Extended' | 'Stopped' | 'Completed' | 'Cancelled' | string;
  counsellor_staff_id?: number | null;
  counselling_notes?: string | null;
  counselling_scheduled_date?: string | null;
  counselling_scheduled_time?: string | null;
  age?: string | number;
  father_name?: string;
  mother_name?: string;
  state_city?: string;
  training_age_years?: string | number;
  competition_level?: string;
  dominant_side?: string;
  injury_history?: string;
}

export interface AppointmentRequestRecord {
  id: number;
  registration_id: number;
  athlete_name?: string;
  athlete_uid?: string;
  sport_type?: string;
  department_id: number;
  department_name?: string;
  assigned_staff_id?: number | null;
  specialist_name?: string;
  requested_date: string;
  slot_start_time: string;
  slot_end_time?: string;
  status: 'pending' | 'assigned' | 'auto_assigned' | 'booked' | 'scheduled' | 'cancelled' | string;
  notes?: string;
  created_at?: string;
}

export interface SessionExtensionRecord {
  id: number;
  registration_id: number;
  staff_id: number;
  original_start: string;
  original_end: string;
  extended_start: string;
  extended_end: string;
  department_name?: string;
  extension_status: 'pending' | 'approved' | 'declined' | string;
  extension_reason?: string;
  athlete_response_reason?: string;
  active_block: boolean;
  created_at?: string;
}

export interface RescheduleQueueRecord {
  id: number;
  registration_id: number;
  athlete_name?: string;
  original_appointment_date?: string | null;
  original_appointment_time?: string | null;
  reason: string;
  status: 'pending' | 'resolved';
  flagged_by_staff_id?: number | null;
  created_at?: string;
}

export interface SchedulerActivityRecord {
  id: number;
  staff_id: number;
  staff_name?: string;
  department_id?: number;
  title: string;
  activity_type: 'Appointment' | 'Meeting' | 'Activity' | 'Block';
  activity_date: string;
  start_time: string;
  end_time: string;
  resource_name?: string;
  notes?: string;
}

export interface PhysioCaseRecord {
  id: number;
  athlete_id: number;
  specialist_id: number;
  assessment_name: string;
  primary_complaint: string;
  current_phase: string;
  physio_phase_step: 1 | 2 | 3 | 4 | 5;
  physio_next_phase_requested: boolean;
  snc_referral_at?: string | null;
  created_at: string;
  closed_at?: string | null;
}

export interface PhysioJointRow {
  movement: string;
  left: string;
  right: string;
  value?: string;
}

export interface PhysioJointTable {
  joint: string;
  hasSide: boolean;
  rows: PhysioJointRow[];
}

export interface PhysioReflexRow {
  r: '' | '+' | '-' | 'normal';
  l: '' | '+' | '-' | 'normal';
  c: string;
}

export interface PhysioNeurodynamicsRow {
  r: string;
  l: string;
  c: string;
}

export interface PhysioReportPayload {
  id?: number;
  case_id: number;
  athlete_id: number;
  specialist_id?: number;
  specialist_name?: string;
  department_id?: number;
  /** The appointment this report was written for. */
  session_allocation_id?: number | null;
  report_date: string;
  dob?: string;
  referred_by?: string;
  phase_step: 1 | 2 | 3 | 4 | 5;
  workflow_status?: 'Draft' | 'Finalized';
  workflow_action?: string;
  visible_sections?: string[];
  other_enabled?: boolean;
  other_assessment_details?: string;
  chief_complaints: Record<string, any>;
  chief_complaints_list?: string[];
  hopi: string;
  past_medical_history: string;
  past_surgical_history?: string;
  relevant_history?: string;
  ongoing_medications?: string;
  history_document_name?: string;
  history_document_url?: string;
  pain_location: string;
  vas_score: number;
  pain_type: string;
  aggravating_factors: string;
  relieving_factors: string;
  pain_map_scores?: Record<string, number>;
  pain_map_data: { regions: string[]; intensity?: number; notes?: string };
  neuro_reflexes?: {
    btr: PhysioReflexRow;
    ttr: PhysioReflexRow;
    ktr: PhysioReflexRow;
    atr: PhysioReflexRow;
    babinsky: { r: string; l: string; c: string };
  };
  neuro_dynamics?: {
    slr: PhysioNeurodynamicsRow;
    slump: PhysioNeurodynamicsRow;
    pkb: PhysioNeurodynamicsRow;
    ulnt1: PhysioNeurodynamicsRow;
    ulnt2: PhysioNeurodynamicsRow;
    ulnt3: PhysioNeurodynamicsRow;
  };
  muscle_tone_data?: {
    joint: string;
    rows: { movement: string; l: string; r: string }[];
  }[];
  neuro_balance?: {
    sitting: '' | 'Normal' | 'Good' | 'Poor' | 'Not possible';
    standing: '' | 'Normal' | 'Good' | 'Poor' | 'Not possible';
  };
  neuro_coordination?: {
    ul_l: '' | 'Good' | 'Poor' | 'Not Possible';
    ul_r: '' | 'Good' | 'Poor' | 'Not Possible';
    ll_l: '' | 'Good' | 'Poor' | 'Not Possible';
    ll_r: '' | 'Good' | 'Poor' | 'Not Possible';
    comments: string;
  };
  neuro_data: {
    reflexes: string;
    neuro_dynamics: string;
    muscle_tone: string;
    balance: string;
    coordination: string;
  };
  observation: Record<string, any>;
  observation_local?: string[];
  posture?: string;
  gait?: string;
  palpation: Record<string, any>;
  palpation_tenderness?: string[];
  palpation_temperature?: string;
  palpation_edema?: string;
  rom_tables?: PhysioJointTable[];
  mmt_tables?: PhysioJointTable[];
  rom_data: { joint: string; movement: string; left: string; right: string; unit?: string }[];
  mmt_data: { muscle: string; movement?: string; left: string; right: string }[];
  joint_play_movement?: string;
  accessory_joint_movement?: string;
  additional_exam_notes?: string;
  special_tests_notes?: string;
  final_diagnosis?: string;
  differential_diagnosis?: string;
  investigation_assessment?: string;
  special_tests: { test_name: string; result: string; side?: string; notes?: string }[];
  provisional_diagnosis: string;
  patient_education?: string[];
  patient_education_others?: string;
  short_term_goals?: string;
  long_term_goals?: string;
  treatment_given?: string;
  total_sessions_required?: number | '';
  exercises_notes?: string;
  home_advice?: string;
  specialist_signature?: string;
  exercise_plan: { name: string; sets: string; reps: string; frequency: string; notes?: string }[];
  treatment_plan: string;
  specialist_free_edit_used?: boolean;
  created_at?: string;
}

export interface SncExerciseLogRow {
  exercise: string;
  sets: string;
  reps: string;
  load_kg: string;
  rest: string;
  time_str: string;
  distance_str: string;
  one_rm_est?: number;
}

export interface SncInjuryScreeningFull {
  scapular: string;
  ub_flex_r: string;
  ub_flex_l: string;
  sh_ir_r: string;
  sh_ir_l: string;
  sh_er_r: string;
  sh_er_l: string;
  thor_rot: string;
  sit_reach: string;
  sls_r: string;
  sls_l: string;
  wblt_r: string;
  wblt_l: string;
  ham_r: string;
  ham_l: string;
  quad_r: string;
  quad_l: string;
  hip_er_r: string;
  hip_er_l: string;
  hip_ir_r: string;
  hip_ir_l: string;
  hip_ext_r: string;
  hip_ext_l: string;
  slr_r: string;
  slr_l: string;
  prone_plank: string;
  side_plank_r: string;
  side_plank_l: string;
  stork_r: string;
  stork_l: string;
  deep_squat: string;
  pushup: string;
  fms_score: string;
  summary: string;
}

export interface SncReportPayload {
  id?: number;
  athlete_id: number;
  specialist_id?: number;
  specialist_name?: string;
  department_id?: number;
  appointment_id?: number | null;
  session_date: string;
  training_type: string;
  duration_mins: number;
  session_rpe: number;
  intensity: string;
  session_load: number;
  visible_sections?: string[];
  hidden_sections?: string[];
  other_enabled?: boolean;
  other_assessment_details?: string;
  training_age?: string | number;
  competition_level?: string;
  dominant_side?: string;
  injury_history?: string;
  season_phase: string;
  match_dates?: string[];
  matches_played: string;
  skill_training?: {
    type: string;
    duration_hours: number | '';
    rpe_planned: number | '';
    rpe_perceived: number | '';
  };
  sc_training?: {
    type: string;
    duration_hours: number | '';
    rpe_planned: number | '';
    rpe_perceived: number | '';
  };
  total_duration_hours?: number;
  skill_planned_rpe: number;
  skill_perceived_rpe: number;
  snc_planned_rpe: number;
  snc_perceived_rpe: number;
  warmup_notes: string;
  exercises: SncExerciseLogRow[];
  wellness: {
    sleep_duration: number;
    sleep_quality: number;
    stress: number;
    soreness: number;
    fatigue?: number;
  };
  acwr_metrics?: {
    daily_au: number;
    acute: number;
    chronic: number;
    ratio: number;
  };
  injury_screening: {
    fms_total: number;
    ankle_dorsiflexion_l: string;
    ankle_dorsiflexion_r: string;
    adductor_squeeze: string;
    notes: string;
  };
  screening_full?: SncInjuryScreeningFull;
  pdf_attachment_name?: string;
  coach_notes: string;
  recovery_notes: string;
  next_session_goals: string;
  signature_name: string;
  is_completed: boolean;
  specialist_free_edit_used?: boolean;
  created_at?: string;
}

export interface BiomechCaseRecord {
  id: number;
  athlete_id: number;
  athlete_name?: string;
  specialist_id: number;
  department_id?: number | null;
  appointment_id?: number | null;
  test_type: string;
  test_date: string;
  status: 'Testing' | 'Analysis' | 'Interpretation' | 'Reporting' | 'Completed';
  summary_analysis?: string;
  recommendations?: string;
  /** Trials, analysis and the three reports */
  metrics?: { metrics?: BiomechSessionMetricRow[]; analysisFields?: Record<string, string>; report?: BiomechReportRecord };
  created_at: string;
}

export interface BiomechSessionMetricRow {
  id: number;
  case_id: number;
  category: string;
  test_name: string;
  parameter_name: string;
  unit: string;
  trials: string[]; // up to 6 trials
  final_value: string;
  benchmark_rating?: 'Excellent' | 'Good' | 'Average' | 'Poor' | 'Pending' | string;
}

export interface BiomechBenchmarkRecord {
  id: number;
  test_name: string;
  category: string;
  sub_category?: string;
  min_age: number;
  max_age: number;
  gender: 'All' | 'Male' | 'Female';
  direction: 'higher_better' | 'lower_better';
  excellent_min?: number;
  excellent_max?: number;
  excellent_label: string;
  good_min?: number;
  good_max?: number;
  good_label: string;
  average_min?: number;
  average_max?: number;
  average_label: string;
  poor_label: string;
  unit: string;
  reference_source: string;
  is_active: boolean;
}

export interface BiomechReportRecord {
  id?: number;
  case_id: number;
  athlete_summary: string;
  athlete_visualization_links: string;
  coach_technique_interpretation: string;
  coach_notes_text: string;
  tech_detailed_interpretation: string;
  tech_actionable_training_plan: string;
  report_values?: BiomechSessionMetricRow[];
  specialist_free_edit_used?: boolean;
  created_at?: string;
}

export interface PsychologyFullReportRecord {
  id?: number;
  athlete_id: number;
  specialist_id?: number;
  specialist_name?: string;
  department_id?: number;
  appointment_id?: number | null;
  report_payload: Record<string, any>;
  /** false while it is a draft */
  is_final?: boolean;
  created_at?: string;
}

export interface NutritionFullReportRecord {
  id?: number;
  athlete_id: number;
  specialist_id?: number;
  specialist_name?: string;
  department_id?: number;
  appointment_id?: number | null;
  hei_score: number;
  report_payload: Record<string, any>;
  /** false while it is a draft */
  is_final?: boolean;
  created_at?: string;
}

export interface NutritionRecallTokenRecord {
  id: number;
  registration_id: number;
  specialist_id?: number | null;
  token: string;
  status: 'Sent' | 'Submitted' | 'Invalidated';
  recall_date: string;
  client_name: string;
  height_cm?: string;
  weight_kg?: string;
  sport_reason?: string;
  age_gender?: string;
  meals_payload: Record<string, { time: string; items: string }>;
  specialist_comments: Record<string, string>;
  submitted_at?: string | null;
  created_at: string;
}

export interface ReportEditRequestRecord {
  id: number;
  context_type: 'physio_report' | 'snc_report' | 'biomech_case' | 'psychology_report' | 'nutrition_report';
  context_id: number;
  /** The report's id in the app */
  report_key?: string | null;
  report_date?: string | null;
  requester_staff_id?: number | null;
  requester_name: string;
  department?: string;
  athlete_name?: string;
  athlete_uid?: string;
  subject: string;
  description: string;
  status: 'Pending' | 'Granted' | 'Used' | 'Rejected';
  /** An approval allows one save until then */
  expires_at?: string | null;
  used_at?: string | null;
  reviewed_by?: string;
  reviewed_at?: string;
  decline_reason?: string;
  created_at: string;
}

export interface SpecialistDepartmentMapping {
  id: number;
  staff_id: number;
  department_id: number;
  department_name?: string;
  department_kind?: DepartmentKind | 'other';
  is_primary: boolean;
  is_active: boolean;
  assigned_at: string;
  deactivated_at?: string | null;
  can_create_reports: boolean;
  can_view_department_analytics: boolean;
  is_department_hod: boolean;
  working_hours_json?: Record<string, { start: string; end: string; off?: boolean }> | null;
}

export interface AthleteProgramme {
  id: number;
  programme_code: string;
  athlete_id: number;
  athlete_name?: string;
  athlete_uid?: string;
  department_id: number;
  department_name?: string;
  department_kind?: DepartmentKind | 'other';
  package_id?: number | null;
  total_planned_sessions: number;
  completed_sessions: number;
  remaining_sessions: number;
  status: 'Active' | 'On Hold' | 'Completed' | 'Transferred' | 'Discharged';
  start_date: string;
  expected_completion_date?: string;
  primary_complaint?: string;
  created_by_staff_id?: number | null;
  created_at: string;
  updated_at: string;
}

export interface AssessmentReportContainer {
  id: number;
  report_code: string;
  programme_id?: number | null;
  appointment_id?: number | null;
  athlete_id: number;
  department_id: number;
  department_kind: DepartmentKind | 'other';
  specialist_id: number;
  actual_author_id: number;
  actual_author_name?: string;
  assessment_data: Record<string, any>;
  report_status: 'draft' | 'finalized' | 'amended';
  version_number: number;
  finalized_at?: string | null;
  finalized_by?: number | null;
  amendment_reason?: string | null;
  amended_by?: number | null;
  amended_at?: string | null;
  created_at: string;
  updated_at: string;
}

export interface ReportAccessGrant {
  id: number;
  athlete_id: number;
  programme_id?: number | null;
  department_id: number;
  report_id?: number | null;
  legacy_context_type?: ReportEditRequestRecord['context_type'] | null;
  legacy_context_id?: number | null;
  granted_to_specialist_id: number;
  granted_by_user_id?: string | number | null;
  access_level: 'read_only';
  reason: 'replacement_specialist' | 'hod_oversight' | 'it_admin_grant';
  is_active: boolean;
  created_at: string;
  expires_at?: string | null;
}

export interface AppointmentReassignmentRecord {
  id: number;
  appointment_id: number;
  programme_id?: number | null;
  athlete_id: number;
  athlete_name?: string;
  department_id: number;
  department_name?: string;
  previous_specialist_id: number;
  previous_specialist_name?: string;
  replacement_specialist_id: number;
  replacement_specialist_name?: string;
  reason: string;
  reassigned_by_user_id?: string | number | null;
  reassigned_by_name: string;
  created_at: string;
}

export interface SystemAuditLog {
  id: number;
  actor_id?: string | number | null;
  actor_name: string;
  actor_role: string;
  action_type:
    | 'specialist_created'
    | 'specialist_profile_edited'
    | 'department_mapping_added'
    | 'department_mapping_updated'
    | 'department_mapping_deactivated'
    | 'department_mapping_reactivated'
    | 'specialist_status_changed'
    | 'leave_created'
    | 'leave_approved'
    | 'leave_rejected'
    | 'appointment_reassigned'
    | 'appointment_flagged_leave'
    | 'appointment_waitlisted'
    | 'report_created'
    | 'report_finalized'
    | 'report_amended'
    | 'report_access_granted'
    | 'permission_changed';
  affected_record_type: string;
  affected_record_id: string | number;
  previous_value?: any;
  new_value?: any;
  reason?: string;
  created_at: string;
}

export interface SystemNotification {
  id: number;
  recipient_user_id?: string | null;
  recipient_staff_id?: number | null;
  title: string;
  message: string;
  notification_type: 'leave_approved' | 'reassignment_required' | 'appointment_reassigned' | 'report_unlocked' | 'appointment_request' | string;
  metadata?: Record<string, any>;
  is_read: boolean;
  created_at: string;
}
