export type UserRole =
  | 'Super Admin'
  | 'Director'
  | 'Centre Head'
  | 'Admin'
  | 'Specialist'
  | 'Accountant'
  | 'Intern Coordinator'
  | 'Interns'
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
  ams_permission: boolean;
  centre_head_permission: boolean;
  last_login: string;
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
  status: 'scheduled' | 'in_progress' | 'completed' | 'cancelled';
  notes?: string;
}

export interface GroupSession {
  id: number;
  title: string;
  department_name: string;
  coach_name: string;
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
