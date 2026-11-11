export type UserRole =
  | 'Super Admin'
  | 'Director'
  | 'Centre Head'
  | 'Admin'
  | 'Specialist'
  | 'Accountant'
  | 'Intern Coordinator'
  | 'Interns'
  | 'Athlete'
  | 'IT Support';

export interface UserProfile {
  id: string;
  email: string;
  full_name: string;
  role: UserRole;
  phone?: string;
  avatar_url?: string;
  department_name?: string;
}

export interface Department {
  id: number;
  name: string;
  code: string;
  description: string;
  hod_name: string;
  is_active: boolean;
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
  category: 'Athlete' | 'Visitor' | 'Intern' | 'VIP' | 'DYES' | 'GETHNA';
  billing_category: 'Regular' | 'DYES' | 'GETHNA' | 'VIP';
  sport_type: string;
  blood_group?: string;
  dominant_side?: string;
  current_role?: string;
  visit_purpose?: string;
  college?: string;
  coach_name?: string;
  coach_phone?: string;
  payment_mode?: string;
  created_at: string;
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
  status: 'scheduled' | 'in_progress' | 'completed' | 'cancelled';
  notes?: string;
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

export interface LeaveRequest {
  id: number;
  staff_id: number;
  staff_name: string;
  start_date: string;
  end_date: string;
  leave_type: string;
  reason: string;
  status: 'Pending' | 'Approved' | 'Rejected';
  created_at: string;
}

export interface StaffAttendanceRecord {
  id: number;
  staff_id: number;
  staff_name: string;
  date: string;
  clock_in: string | null;
  clock_out: string | null;
  status: 'Present' | 'Absent' | 'Half-day' | 'Late';
  total_hours: number;
}
