import { UserAccount } from '../types';
import { apiLoadAppSetting, apiSaveAppSetting } from './db';
import { isSupabaseConfigured, supabase } from './supabase';

export interface StaffEmployeePayrollInfo {
  staffKey: string;
  employee_number: string;
  function_dept: string;
  designation: string;
  location: string;
  tax_regime: string;
  tds_amount: number;
  bank_name: string;
  account_number: string;
  ifsc_code: string;
  updated_at?: string;
}

export interface StaffMonthlySalaryData {
  monthly_salary: number;
  allowances: number;
  deduct_pt: boolean;
}

export interface StaffAttendanceAdjustment {
  present_days: number | null;
  absent_days: number | null;
  paid_leave_days: number | null;
  note: string;
}

export interface ResolvedStaffPayslip {
  staffKey: string;
  id: number | string;
  staff_id: string;
  name: string;
  email: string;
  role: string;
  department: string;
  employee_number: string;
  function_dept: string;
  designation: string;
  location: string;
  bank_name: string;
  account_number: string;
  ifsc_code: string;
  date_of_joining: string;
  tax_regime: string;
  aadhaar_no: string;
  pan_no: string;
  present_days: number;
  paid_leave_days: number;
  absent_days: number;
  deduction_days: number;
  isAdjusted: boolean;
  adjustmentNote: string;
  basicPay: number;
  allowances: number;
  deductPT: boolean;
  professionalTax: number;
  tds: number;
  leaveDeduction: number;
  totalDeductions: number;
  netPay: number;
  month: string;
  paymentStatus: 'Disbursed' | 'Processed';
}

const STORAGE_EMP_INFO = 'sixs_payroll_emp_info_v1';
const STORAGE_MONTHLY_SAL = 'sixs_payroll_monthly_salary_v1';
const STORAGE_ATT_ADJ = 'sixs_payroll_att_adj_v1';
const STORAGE_PUBLISH = 'sixs_payroll_publish_v1';

const PAYROLL_SETTING_KEYS = {
  empInfo: 'payroll_employee_info',
  monthlySalary: 'payroll_monthly_salary',
  attAdj: 'payroll_attendance_adjustments',
  publish: 'payroll_month_publish',
};

export async function fetchAllPayrollSettingsFromDb(): Promise<void> {
  const [empRes, salRes, adjRes, pubRes] = await Promise.all([
    apiLoadAppSetting<Record<string, StaffEmployeePayrollInfo>>(PAYROLL_SETTING_KEYS.empInfo),
    apiLoadAppSetting<Record<string, StaffMonthlySalaryData>>(PAYROLL_SETTING_KEYS.monthlySalary),
    apiLoadAppSetting<Record<string, StaffAttendanceAdjustment>>(PAYROLL_SETTING_KEYS.attAdj),
    apiLoadAppSetting<Record<string, boolean>>(PAYROLL_SETTING_KEYS.publish),
  ]);
  let changed = false;
  if (empRes.success && empRes.found && empRes.value) {
    localStorage.setItem(STORAGE_EMP_INFO, JSON.stringify(empRes.value));
    changed = true;
  }
  if (salRes.success && salRes.found && salRes.value) {
    localStorage.setItem(STORAGE_MONTHLY_SAL, JSON.stringify(salRes.value));
    changed = true;
  }
  if (adjRes.success && adjRes.found && adjRes.value) {
    localStorage.setItem(STORAGE_ATT_ADJ, JSON.stringify(adjRes.value));
    changed = true;
  }
  if (pubRes.success && pubRes.found && pubRes.value) {
    localStorage.setItem(STORAGE_PUBLISH, JSON.stringify(pubRes.value));
    changed = true;
  }
  if (await cacheStaffProfileExtrasFromDb()) changed = true;
  if (changed && typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent('sixs-payroll-updated'));
  }
}

/**
 * Staff "My Profile" extras (Aadhaar, PAN, date of joining) are saved per user in app_settings
 * (`user_profile_<id>`). Payslips read them through lookupMyProfileOverrides(), so cache every row this
 * account may read. RLS only returns other people's rows to payroll managers and the IT console.
 */
async function cacheStaffProfileExtrasFromDb(): Promise<boolean> {
  if (!isSupabaseConfigured) return false;
  try {
    const { data, error } = await supabase
      .from('app_settings')
      .select('setting_key, setting_value')
      .like('setting_key', 'user\\_profile\\_%')
      .limit(5000);
    if (error || !Array.isArray(data)) return false;
    for (const row of data as Array<{ setting_key: string; setting_value: unknown }>) {
      if (!row?.setting_key || !row.setting_value || typeof row.setting_value !== 'object') continue;
      localStorage.setItem(`css_${row.setting_key}`, JSON.stringify(row.setting_value));
    }
    return data.length > 0;
  } catch {
    return false;
  }
}

const AUTHORIZED_PAYROLL_EMAILS = new Set([
  'bennz@css.com',
  'rahul@css.com',
  'imaya@css.com',
  'chanthani@css.com',
  'itsupport@css.com',
]);

export function canUserEditPayslip(role?: string | null, email?: string | null, username?: string | null): boolean {
  const r = (role || '').trim();
  const em = (email || '').trim().toLowerCase();
  const un = (username || '').trim().toLowerCase();
  if (r === 'IT Support' || r === 'Super Admin') return true;
  if (AUTHORIZED_PAYROLL_EMAILS.has(em) || AUTHORIZED_PAYROLL_EMAILS.has(un)) return true;
  return false;
}

export function normalizeStaffKey(identifier: {
  staffKey?: string;
  email?: string;
  staff_id?: string;
  id?: string | number;
  name?: string;
}): string {
  if (identifier.staffKey) return identifier.staffKey.toLowerCase();
  if (identifier.email) return identifier.email.trim().toLowerCase();
  if (identifier.staff_id) return identifier.staff_id.trim().toLowerCase();
  if (identifier.id !== undefined && identifier.id !== null) return String(identifier.id).toLowerCase();
  return (identifier.name || 'staff').trim().toLowerCase();
}

function readJsonMap<T>(key: string, fallback: Record<string, T> = {}): Record<string, T> {
  try {
    const raw = localStorage.getItem(key);
    if (!raw) return fallback;
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === 'object' ? parsed : fallback;
  } catch {
    return fallback;
  }
}

function writeJsonMap<T>(key: string, data: Record<string, T>): void {
  try {
    localStorage.setItem(key, JSON.stringify(data));
    if (typeof window !== 'undefined') {
      window.dispatchEvent(new CustomEvent('sixs-payroll-updated'));
    }
  } catch (e) {
    console.warn('Could not persist payroll data:', e);
  }
}

export function getCalendarDaysInMonth(monthStr: string): number {
  if (!/^\d{4}-\d{2}$/.test(monthStr)) return 30;
  const [y, m] = monthStr.split('-').map(Number);
  return new Date(y, m, 0).getDate();
}

export function getEmployeePayrollInfo(staffKey: string): Partial<StaffEmployeePayrollInfo> {
  const map = readJsonMap<StaffEmployeePayrollInfo>(STORAGE_EMP_INFO);
  return map[staffKey.toLowerCase()] || {};
}

export function saveEmployeePayrollInfo(
  staffKey: string,
  updates: Partial<StaffEmployeePayrollInfo>
): StaffEmployeePayrollInfo {
  const key = staffKey.toLowerCase();
  const map = readJsonMap<StaffEmployeePayrollInfo>(STORAGE_EMP_INFO);
  const existing = map[key] || {
    staffKey: key,
    employee_number: '',
    function_dept: '',
    designation: '',
    location: '',
    tax_regime: 'Regular Tax Regime',
    tds_amount: 0,
    bank_name: 'HDFC Bank',
    account_number: '50100492817263',
    ifsc_code: '',
  };
  const next: StaffEmployeePayrollInfo = {
    ...existing,
    ...updates,
    staffKey: key,
    updated_at: new Date().toISOString(),
  };
  map[key] = next;
  writeJsonMap(STORAGE_EMP_INFO, map);
  void apiSaveAppSetting(PAYROLL_SETTING_KEYS.empInfo, map);
  return next;
}

export function getMonthlySalaryData(
  staffKey: string,
  month: string,
  defaults?: Partial<StaffMonthlySalaryData>
): StaffMonthlySalaryData {
  const map = readJsonMap<StaffMonthlySalaryData>(STORAGE_MONTHLY_SAL);
  const compositeKey = `${staffKey.toLowerCase()}::${month}`;
  const saved = map[compositeKey];
  return {
    monthly_salary: saved?.monthly_salary !== undefined ? Number(saved.monthly_salary) : (defaults?.monthly_salary ?? 65000),
    allowances: saved?.allowances !== undefined ? Number(saved.allowances) : (defaults?.allowances ?? 5000),
    deduct_pt: saved?.deduct_pt !== undefined ? Boolean(saved.deduct_pt) : (defaults?.deduct_pt ?? true),
  };
}

export function saveMonthlySalaryData(
  staffKey: string,
  month: string,
  updates: Partial<StaffMonthlySalaryData>
): StaffMonthlySalaryData {
  const map = readJsonMap<StaffMonthlySalaryData>(STORAGE_MONTHLY_SAL);
  const compositeKey = `${staffKey.toLowerCase()}::${month}`;
  const existing = map[compositeKey] || {
    monthly_salary: 65000,
    allowances: 5000,
    deduct_pt: true,
  };
  const next: StaffMonthlySalaryData = {
    ...existing,
    ...updates,
  };
  map[compositeKey] = next;
  writeJsonMap(STORAGE_MONTHLY_SAL, map);
  void apiSaveAppSetting(PAYROLL_SETTING_KEYS.monthlySalary, map);
  return next;
}

export function getAttendanceAdjustment(staffKey: string, month: string): StaffAttendanceAdjustment | null {
  const map = readJsonMap<StaffAttendanceAdjustment>(STORAGE_ATT_ADJ);
  return map[`${staffKey.toLowerCase()}::${month}`] || null;
}

export function saveAttendanceAdjustment(
  staffKey: string,
  month: string,
  adjustment: StaffAttendanceAdjustment
): StaffAttendanceAdjustment {
  const map = readJsonMap<StaffAttendanceAdjustment>(STORAGE_ATT_ADJ);
  map[`${staffKey.toLowerCase()}::${month}`] = adjustment;
  writeJsonMap(STORAGE_ATT_ADJ, map);
  void apiSaveAppSetting(PAYROLL_SETTING_KEYS.attAdj, map);
  return adjustment;
}

export function clearAttendanceAdjustment(staffKey: string, month: string): void {
  const map = readJsonMap<StaffAttendanceAdjustment>(STORAGE_ATT_ADJ);
  delete map[`${staffKey.toLowerCase()}::${month}`];
  writeJsonMap(STORAGE_ATT_ADJ, map);
  void apiSaveAppSetting(PAYROLL_SETTING_KEYS.attAdj, map);
}

export function isPayrollMonthPublished(month: string): boolean {
  const map = readJsonMap<boolean>(STORAGE_PUBLISH);
  if (month in map) return Boolean(map[month]);
  return true;
}

export function setPayrollMonthPublished(month: string, published: boolean): boolean {
  const map = readJsonMap<boolean>(STORAGE_PUBLISH);
  map[month] = published;
  writeJsonMap(STORAGE_PUBLISH, map);
  void apiSaveAppSetting(PAYROLL_SETTING_KEYS.publish, map);
  return published;
}

/**
 * Look up Aadhaar No, PAN No, and Date of Joining saved in the user's My Profile page
 */
function lookupMyProfileOverrides(staff: { id?: string | number; email?: string; full_name?: string }): {
  aadhaar_number?: string;
  pan_number?: string;
  date_of_joining?: string;
} {
  const candidates = [
    staff.id ? `css_user_profile_${staff.id}` : '',
    staff.email ? `css_user_profile_${staff.email}` : '',
    'css_user_profile_default',
  ].filter(Boolean);

  for (const key of candidates) {
    try {
      const raw = localStorage.getItem(key);
      if (raw) {
        const parsed = JSON.parse(raw);
        if (parsed && (!staff.email || !parsed.email || parsed.email.toLowerCase() === staff.email.toLowerCase())) {
          return {
            aadhaar_number: parsed.aadhaar_number,
            pan_number: parsed.pan_number,
            date_of_joining: parsed.date_of_joining,
          };
        }
      }
    } catch {
      // ignore malformed JSON
    }
  }
  return {};
}

export function buildMergedStaffDirectory(usersList: UserAccount[] = []) {
  const excludedRoles = new Set(['Athlete', 'Visitor', 'College/Company', 'College Coordinator', 'Interns', 'Intern']);
  const seenEmails = new Set<string>();
  const combined: Array<{
    id: string | number;
    staff_id: string;
    full_name: string;
    email: string;
    designation: string;
    department_name: string;
    location: string;
  }> = [];

  for (const u of usersList) {
    if (u.is_active === false || u.is_locked) continue;
    if (excludedRoles.has(u.role)) continue;
    const emailKey = (u.email || u.username || '').toLowerCase();
    if (emailKey && seenEmails.has(emailKey)) continue;
    if (emailKey) seenEmails.add(emailKey);
    combined.push({
      id: u.id,
      staff_id: `CSS-STF-${String(u.id).slice(0, 4).toUpperCase().padStart(4, '0')}`,
      full_name: u.full_name || u.username,
      email: u.email || u.username,
      designation: u.role,
      department_name: u.role === 'IT Support' ? 'IT Infrastructure & Security' : 'Management & Administration',
      location: u.branch_name ? `${u.branch_name}` : 'BLR-CENTRAL - BENGALURU',
    });
  }

  return combined;
}

export function resolveStaffPayslip(
  staff: {
    staffKey?: string;
    id: number | string;
    staff_id: string;
    name: string;
    email: string;
    role: string;
    department: string;
    location?: string;
    defaultBasicPay?: number;
    defaultAllowances?: number;
    date_of_joining?: string;
    aadhaar_no?: string;
    pan_no?: string;
  },
  month: string,
  idx = 0
): ResolvedStaffPayslip {
  const staffKey = normalizeStaffKey({
    staffKey: staff.staffKey,
    email: staff.email,
    staff_id: staff.staff_id,
    id: staff.id,
    name: staff.name,
  });

  const empInfo = getEmployeePayrollInfo(staffKey);
  const defaultBasic = staff.defaultBasicPay ?? (staff.role === 'Specialist' ? 65000 : 55000);
  const defaultAllow = staff.defaultAllowances ?? 5000;
  const salData = getMonthlySalaryData(staffKey, month, {
    monthly_salary: defaultBasic,
    allowances: defaultAllow,
    deduct_pt: true,
  });

  const attAdj = getAttendanceAdjustment(staffKey, month);
  const profileOverrides = lookupMyProfileOverrides({ id: staff.id, email: staff.email, full_name: staff.name });

  const defaultPresent = 26;
  const defaultPaidLeave = 2;
  const defaultAbsent = 0;

  const isAdjusted = Boolean(
    attAdj && (attAdj.present_days !== null || attAdj.absent_days !== null || attAdj.paid_leave_days !== null)
  );

  const present_days = attAdj?.present_days !== null && attAdj?.present_days !== undefined ? attAdj.present_days : defaultPresent;
  const paid_leave_days = attAdj?.paid_leave_days !== null && attAdj?.paid_leave_days !== undefined ? attAdj.paid_leave_days : defaultPaidLeave;
  const absent_days = attAdj?.absent_days !== null && attAdj?.absent_days !== undefined ? attAdj.absent_days : defaultAbsent;
  const deduction_days = absent_days;

  const calendarDays = getCalendarDaysInMonth(month);
  const dailyRate = calendarDays > 0 ? salData.monthly_salary / calendarDays : 0;
  const leaveDeduction = Number((dailyRate * deduction_days).toFixed(2));
  const professionalTax = salData.deduct_pt ? 200 : 0;
  const tds = Number(empInfo.tds_amount ?? 0);
  const totalDeductions = Number((professionalTax + tds + leaveDeduction).toFixed(2));
  const netPay = Number((salData.monthly_salary + salData.allowances - totalDeductions).toFixed(2));

  const formatDoj = (val?: string) => {
    if (!val) return '01-Nov-2026';
    if (/^\d{4}-\d{2}-\d{2}$/.test(val)) {
      const d = new Date(val + 'T00:00:00');
      if (!isNaN(d.getTime())) {
        return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).replace(/ /g, '-');
      }
    }
    return val;
  };

  return {
    staffKey,
    id: staff.id,
    staff_id: staff.staff_id,
    name: staff.name,
    email: staff.email,
    role: staff.role,
    department: staff.department,
    employee_number: empInfo.employee_number || staff.staff_id,
    function_dept: empInfo.function_dept || staff.department || 'Sports Science & Medicine',
    designation: empInfo.designation || staff.role || 'Specialist',
    location: empInfo.location || staff.location || 'BLR-CENTRAL - BENGALURU',
    bank_name: empInfo.bank_name || 'HDFC Bank',
    account_number: empInfo.account_number || '50100492817263',
    ifsc_code: empInfo.ifsc_code || '',
    date_of_joining: formatDoj(profileOverrides.date_of_joining || staff.date_of_joining),
    tax_regime: empInfo.tax_regime || 'Regular Tax Regime',
    aadhaar_no: profileOverrides.aadhaar_number || staff.aadhaar_no || 'XXXX XXXX XXXX',
    pan_no: profileOverrides.pan_number || staff.pan_no || 'ABCDE1234F',
    present_days,
    paid_leave_days,
    absent_days,
    deduction_days,
    isAdjusted,
    adjustmentNote: attAdj?.note || '',
    basicPay: salData.monthly_salary,
    allowances: salData.allowances,
    deductPT: salData.deduct_pt,
    professionalTax,
    tds,
    leaveDeduction,
    totalDeductions,
    netPay,
    month,
    paymentStatus: idx === 0 ? 'Disbursed' : 'Processed',
  };
}
