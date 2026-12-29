import {
  apiDeleteRecord,
  apiGetTableResult,
  apiInsertRecord,
  apiLoadAppSetting,
  apiSaveAppSetting,
  apiUpdateRecord,
} from './db';
import {
  AttendanceDay,
  computeLeaveBalances,
  LeaveBalances,
  LeaveRecordLite,
} from './leaveAccrual';

export interface DeclaredHoliday {
  holiday_date: string;
  holiday_name: string;
}

export interface NationalHolidaysConfig {
  republic_day: string;
  independence_day: string;
  gandhi_jayanti: string;
}

export interface WeeklyCutoffSchedule {
  morning: Record<string, string>;
  afternoon: Record<string, string>;
}

export interface AccessDeadlineSettings {
  deadline_time: string;
  afternoon_deadline_time: string;
  restriction_enabled: boolean;
  afternoon_user_ids: string[];
  weekly_schedule: WeeklyCutoffSchedule;
}

export interface OfficeLocationItem {
  id: number;
  location_name: string;
  latitude: number | null;
  longitude: number | null;
  geofence_radius: number;
  is_active: boolean;
}

export interface LeavePolicySettings {
  policy_heading: string;
  policy_description: string;
  annual_entitlement_days: number;
  working_days_per_leave_day: number;
  earned_leave_notice_days: number;
  restricted_holidays_days: number;
  entitlement_note: string;
  max_carryforward_days: number;
  carryforward_note: string;
  restricted_holidays_note: string;
  sick_leave_days: number;
  sick_leave_requirement: string;
  unpaid_leave_text: string;
  unscheduled_note: string;
  /** Leave / attendance year start (legacy leave_cycle_start_month/day, default 1 April). */
  leave_cycle_start_month?: number;
  leave_cycle_start_day?: number;
}

export interface AttendanceRuleItem {
  id: number;
  rule_name: string;
  rule_description: string;
  applicable_to: 'All' | 'Interns' | 'Specialist' | 'Admin';
  applicable_college: string;
  rule_value: string;
  is_active: boolean;
}

const KEYS = {
  declaredHolidays: 'sixs_it_declared_holidays_v1',
  nationalHolidays: 'sixs_it_national_holidays_v1',
  deadlines: 'sixs_it_access_deadlines_v1',
  officeLocations: 'sixs_it_office_locations_v1',
  leavePolicy: 'sixs_it_leave_policy_v1',
  rules: 'sixs_it_attendance_rules_v1',
  superAdminAsStaff: 'sixs_it_super_admin_as_staff_v1',
  accessGrants: 'sixs_it_attendance_access_grants_v1',
  lunchLockClears: 'sixs_it_lunch_lock_clears_v1',
  internDailyStatus: 'sixs_it_intern_daily_status_v1',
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
    console.warn('Could not persist attendance registry setting:', err);
  }
}

const currentYear = new Date().getFullYear();

export const DEFAULT_NATIONAL_HOLIDAYS: NationalHolidaysConfig = {
  republic_day: `${currentYear}-01-26`,
  independence_day: `${currentYear}-08-15`,
  gandhi_jayanti: `${currentYear}-10-02`,
};

export const DEFAULT_WEEKDAYS = [
  'Monday',
  'Tuesday',
  'Wednesday',
  'Thursday',
  'Friday',
  'Saturday',
];

export const DEFAULT_ACCESS_DEADLINES: AccessDeadlineSettings = {
  deadline_time: '09:30',
  afternoon_deadline_time: '14:00',
  restriction_enabled: true,
  afternoon_user_ids: [],
  weekly_schedule: {
    morning: {},
    afternoon: {},
  },
};

export const DEFAULT_OFFICE_LOCATIONS: OfficeLocationItem[] = [
  {
    id: 1,
    location_name: 'Bengaluru - Main High Performance Centre',
    latitude: 12.9716,
    longitude: 77.5946,
    geofence_radius: 100,
    is_active: true,
  },
  {
    id: 2,
    location_name: 'Kanteerava Stadium Assessment Bay',
    latitude: 12.9698,
    longitude: 77.5936,
    geofence_radius: 150,
    is_active: true,
  },
  {
    id: 3,
    location_name: 'Padukone-Dravid Centre for Sports Excellence',
    latitude: null,
    longitude: null,
    geofence_radius: 100,
    is_active: true,
  },
];

export const DEFAULT_LEAVE_POLICY: LeavePolicySettings = {
  policy_heading: 'Earned Leave, Restricted Holidays & Sick/Casual Leave Policy',
  policy_description:
    'Standard annual leave entitlement, accrual ratio, carry-forward cap, restricted holidays, and sick/casual leave rules enforced across Centre for Sports Science.',
  annual_entitlement_days: 12,
  working_days_per_leave_day: 20,
  earned_leave_notice_days: 7,
  restricted_holidays_days: 2,
  entitlement_note: '1 Earned Leave (EL) day is accrued for every 20 days worked during the active leave year.',
  max_carryforward_days: 30,
  carryforward_note: 'Unused Earned Leave up to 30 days may be carried forward to the next leave year.',
  restricted_holidays_note: '2 Restricted Holidays (RH) allowed per leave year with advance intimation.',
  sick_leave_days: 8,
  sick_leave_requirement: 'medical certificate mandatory for >2 consecutive days',
  unpaid_leave_text: 'otherwise UPL',
  unscheduled_note: 'Unapproved absences after the cutoff deadline are treated as Leave Without Pay (UPL) unless regularized.',
  leave_cycle_start_month: 4,
  leave_cycle_start_day: 1,
};

export const DEFAULT_ATTENDANCE_RULES: AttendanceRuleItem[] = [
  {
    id: 1,
    rule_name: 'Attendance page visible from',
    rule_description:
      'My attendance page is visible only after 8:55 AM. Before that, users see a message that marking opens at 8:55 AM.',
    applicable_to: 'All',
    applicable_college: '',
    rule_value: '08:55',
    is_active: true,
  },
  {
    id: 2,
    rule_name: 'Mark attendance window',
    rule_description:
      'Users can mark start of day only between 8:55 AM and 9:30 AM. After 9:30 AM they cannot mark start.',
    applicable_to: 'All',
    applicable_college: '',
    rule_value: '08:55 – 09:30',
    is_active: true,
  },
  {
    id: 3,
    rule_name: 'Absent after deadline',
    rule_description:
      'If a user fails to mark attendance (start) before 9:30 AM, they are marked absent for that day.',
    applicable_to: 'All',
    applicable_college: '',
    rule_value: '09:30',
    is_active: true,
  },
  {
    id: 4,
    rule_name: 'Default end time',
    rule_description:
      'Default end-of-day time is 7:00 PM. If a user does not mark end of day, the system uses 7:00 PM as their end time.',
    applicable_to: 'All',
    applicable_college: '',
    rule_value: '19:00',
    is_active: true,
  },
];

export function loadDeclaredHolidays(initial: DeclaredHoliday[] = []): DeclaredHoliday[] {
  return readJson<DeclaredHoliday[]>(KEYS.declaredHolidays, initial);
}

export function saveDeclaredHolidays(rows: DeclaredHoliday[]): void {
  writeJson(KEYS.declaredHolidays, rows);
}

export function loadNationalHolidays(): NationalHolidaysConfig {
  return readJson<NationalHolidaysConfig>(KEYS.nationalHolidays, DEFAULT_NATIONAL_HOLIDAYS);
}

export function saveNationalHolidays(cfg: NationalHolidaysConfig): Promise<{ success: boolean; error?: string }> {
  writeJson(KEYS.nationalHolidays, cfg);
  return apiSaveAppSetting(SETTING_KEYS.nationalHolidays, cfg);
}

// ---- Complimentary leave (legacy consultant_leave_quotas.cmpl_balance / cmpl_balance_expires_at) ----
/** One app_settings row; readable by every signed-in user, writable by IT Support / Super Admin only (RLS). */
export const CMPL_BALANCES_SETTING_KEY = 'attendance_cmpl_balances';
/** Legacy it_leave_management.php: these roles get complimentary leave. */
export const CMPL_ELIGIBLE_ROLES = ['IT Support', 'Specialist', 'Centre Head', 'Department Head'];

export interface CmplBalanceEntry {
  balance: number;
  /** When IT last saved this allocation; only CMPL leave applied on/after it is deducted. */
  allocated_at: string;
  /** One month after allocation (legacy leave_policy_cmpl_set_allocation). */
  expires_at: string | null;
}

export async function loadCmplBalances(): Promise<Record<string, CmplBalanceEntry>> {
  const res = await apiLoadAppSetting<Record<string, CmplBalanceEntry>>(CMPL_BALANCES_SETTING_KEY);
  return res.success && res.value && typeof res.value === 'object' ? res.value : {};
}

/** Legacy ajax_it_save_complimentary_leave.php: clamp 0–99; a positive balance gets a fresh 1-month expiry. */
export function buildCmplAllocation(days: number, now: Date = new Date()): CmplBalanceEntry {
  const balance = Math.min(99, Math.max(0, Number(days) || 0));
  if (balance <= 0) return { balance: 0, allocated_at: now.toISOString(), expires_at: null };
  const expires = new Date(now);
  expires.setMonth(expires.getMonth() + 1);
  return { balance, allocated_at: now.toISOString(), expires_at: expires.toISOString() };
}

export async function saveCmplBalances(
  balances: Record<string, CmplBalanceEntry>
): Promise<{ success: boolean; error?: string }> {
  return apiSaveAppSetting(CMPL_BALANCES_SETTING_KEY, balances);
}

/**
 * Available complimentary days (legacy leave_policy_cmpl_effective_balance): 0 once expired; pending/approved
 * CMPL leave applied since the allocation is deducted (legacy deducts on apply and restores on rejection).
 */
export function effectiveCmplBalance(
  entry: CmplBalanceEntry | undefined,
  leaves: {
    leave_type?: string | null;
    status?: string | null;
    no_of_days?: number | string | null;
    total_days?: number | string | null;
    applied_at?: string | null;
    created_at?: string | null;
  }[],
  now: Date = new Date()
): number {
  if (!entry || !(entry.balance > 0)) return 0;
  if (entry.expires_at && new Date(entry.expires_at).getTime() <= now.getTime()) return 0;
  const since = new Date(entry.allocated_at || 0).getTime();
  let used = 0;
  for (const l of leaves) {
    if ((l.leave_type || '').toUpperCase() !== 'CMPL') continue;
    const st = (l.status || 'pending').trim().toLowerCase();
    if (st !== 'pending' && st !== 'approved') continue;
    const at = new Date(l.applied_at || l.created_at || 0).getTime();
    if (at < since) continue;
    used += Number(l.no_of_days ?? l.total_days ?? 0) || 0;
  }
  return Math.max(0, entry.balance - used);
}

// ---- Earned-leave accrual (legacy consultant_leave_quotas el_acc_start_override / leave_policy_sync_earned_leave_balance) ----
/** Personal (probation / reset) EL cycle starts; IT Support / Super Admin write only (RLS), every user reads. */
export const EL_CYCLES_SETTING_KEY = 'attendance_el_cycles';
/**
 * Staff roles managed in the EL tools. Legacy list (it_leave_management.php): Super Admin, IT Support, Centre Head,
 * Department Head, Specialist, Admin, Frontdesk. Director, Accountant and Intern Coordinator are staff roles that
 * only exist in this app; they apply for leave too, so they are included.
 */
export const EL_ELIGIBLE_ROLES = [
  'Super Admin', 'IT Support', 'Director', 'Centre Head', 'Department Head', 'Specialist', 'Admin',
  'Accountant', 'Intern Coordinator', 'Frontdesk', 'Front Desk',
];

export interface ElCycleEntry {
  /** Personal cycle start (YYYY-MM-DD); carry-forward from before it is dropped. */
  start_date: string;
  set_at: string;
  /** 'probation' (IT-set date) or 'reset' (EL accrual reset from today). */
  reason?: 'probation' | 'reset';
}

export async function loadElCycles(): Promise<Record<string, ElCycleEntry>> {
  const res = await apiLoadAppSetting<Record<string, ElCycleEntry>>(EL_CYCLES_SETTING_KEY);
  return res.success && res.value && typeof res.value === 'object' ? res.value : {};
}

export async function saveElCycles(map: Record<string, ElCycleEntry>): Promise<{ success: boolean; error?: string }> {
  return apiSaveAppSetting(EL_CYCLES_SETTING_KEY, map);
}

/** Leave policy straight from Supabase (falls back to the cached copy, then defaults). */
export async function loadLeavePolicyFromDb(): Promise<LeavePolicySettings> {
  const res = await apiLoadAppSetting<LeavePolicySettings>(SETTING_KEYS.leavePolicy);
  if (res.success && res.value && typeof res.value === 'object') {
    writeJson(KEYS.leavePolicy, res.value);
    return { ...DEFAULT_LEAVE_POLICY, ...res.value };
  }
  return { ...DEFAULT_LEAVE_POLICY, ...loadLeavePolicy() };
}

/** Attendance + leave rows of one user, as the accrual engine needs them. */
export async function loadUserLeaveInputs(userId: string): Promise<{
  success: boolean;
  attendance: AttendanceDay[];
  leaves: LeaveRecordLite[];
  error?: string;
}> {
  const uid = String(userId || '').trim();
  if (!uid) return { success: false, attendance: [], leaves: [], error: 'No user' };
  const [att, lv] = await Promise.all([
    apiGetTableResult<any>('staff_attendance', { eq: { user_id: uid } }),
    apiGetTableResult<any>('leave_requests', { eq: { user_id: uid } }),
  ]);
  return {
    success: att.success && lv.success,
    attendance: att.success ? att.data.map((r: any) => ({ date: r.date, status: r.status })) : [],
    leaves: lv.success
      ? lv.data.map((r: any) => ({
          leave_type: r.leave_type,
          status: r.status,
          start_date: r.start_date,
          no_of_days: r.no_of_days,
          created_at: r.created_at,
        }))
      : [],
    error: att.success ? lv.error : att.error,
  };
}

/** Current-leave-year EL / SL / RH balances for one user, computed from Supabase rows. */
export async function loadUserLeaveBalances(
  userId: string,
  preloaded?: { policy?: LeavePolicySettings; cycles?: Record<string, ElCycleEntry> }
): Promise<(LeaveBalances & { success: boolean }) | null> {
  const [policy, cycles, inputs] = await Promise.all([
    preloaded?.policy ? Promise.resolve(preloaded.policy) : loadLeavePolicyFromDb(),
    preloaded?.cycles ? Promise.resolve(preloaded.cycles) : loadElCycles(),
    loadUserLeaveInputs(userId),
  ]);
  if (!inputs.success) return null;
  const balances = computeLeaveBalances({
    policy,
    personalStart: cycles[String(userId)]?.start_date || null,
    attendance: inputs.attendance,
    leaves: inputs.leaves,
  });
  return { ...balances, success: true };
}

export type AvailableLeave = Record<'el' | 'sl' | 'rh' | 'cmpl', number>;

/** Days this person can still apply for, by type. null: could not be loaded. */
export async function loadAvailableLeave(userId: string): Promise<AvailableLeave | null> {
  const [policy, cycles, cmpl, inputs] = await Promise.all([
    loadLeavePolicyFromDb(),
    loadElCycles(),
    loadCmplBalances(),
    loadUserLeaveInputs(userId),
  ]);
  if (!inputs.success) return null;
  const b = computeLeaveBalances({
    policy,
    personalStart: cycles[userId]?.start_date || null,
    attendance: inputs.attendance,
    leaves: inputs.leaves,
  });
  return { el: b.el.balance, sl: b.sl.balance, rh: b.rh.balance, cmpl: effectiveCmplBalance(cmpl[userId], inputs.leaves) };
}

export function loadAccessDeadlines(): AccessDeadlineSettings {
  return readJson<AccessDeadlineSettings>(KEYS.deadlines, DEFAULT_ACCESS_DEADLINES);
}

export function saveAccessDeadlines(cfg: AccessDeadlineSettings): Promise<{ success: boolean; error?: string }> {
  writeJson(KEYS.deadlines, cfg);
  return apiSaveAppSetting(SETTING_KEYS.deadlines, cfg);
}

export const OFFICE_LOCATIONS_UPDATED_EVENT = 'sixs:office-locations-updated';
export const OFFICE_LOCATIONS_STORAGE_KEY = KEYS.officeLocations;
export const ATTENDANCE_SETTINGS_UPDATED_EVENT = 'sixs:attendance-settings-updated';

const SETTING_KEYS = {
  nationalHolidays: 'attendance_national_holidays',
  deadlines: 'attendance_access_deadlines',
  leavePolicy: 'attendance_leave_policy',
  rules: 'attendance_rules',
  superAdminAsStaff: 'attendance_super_admin_as_staff',
  accessGrants: 'attendance_access_grants',
  lunchLockClears: 'attendance_lunch_lock_clears',
  internDailyStatus: 'attendance_intern_daily_status',
};

export function loadOfficeLocations(): OfficeLocationItem[] {
  return readJson<OfficeLocationItem[]>(KEYS.officeLocations, DEFAULT_OFFICE_LOCATIONS);
}

export function saveOfficeLocations(items: OfficeLocationItem[]): void {
  writeJson(KEYS.officeLocations, items);
  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent(OFFICE_LOCATIONS_UPDATED_EVENT, { detail: items }));
  }
}

export async function fetchOfficeLocationsFromDb(): Promise<OfficeLocationItem[] | null> {
  const res = await apiGetTableResult<any>('office_locations', { orderBy: 'id', ascending: true });
  if (!res.success) return null;
  const normalized: OfficeLocationItem[] = res.data.map((r) => ({
    id: Number(r.id),
    location_name: String(r.location_name || ''),
    latitude: r.latitude !== null && r.latitude !== undefined ? Number(r.latitude) : null,
    longitude: r.longitude !== null && r.longitude !== undefined ? Number(r.longitude) : null,
    geofence_radius: Number(r.geofence_radius || 100),
    is_active: r.is_active !== false,
  }));
  saveOfficeLocations(normalized);
  return normalized;
}

export async function createOfficeLocationInDb(
  loc: Omit<OfficeLocationItem, 'id'>
): Promise<OfficeLocationItem | null> {
  const res = await apiInsertRecord<any>('office_locations', {
    location_name: loc.location_name,
    latitude: loc.latitude,
    longitude: loc.longitude,
    geofence_radius: loc.geofence_radius,
    is_active: loc.is_active,
  });
  if (res.success && res.data) {
    return {
      id: Number(res.data.id),
      location_name: String(res.data.location_name),
      latitude: res.data.latitude !== null ? Number(res.data.latitude) : null,
      longitude: res.data.longitude !== null ? Number(res.data.longitude) : null,
      geofence_radius: Number(res.data.geofence_radius || 100),
      is_active: res.data.is_active !== false,
    };
  }
  return null;
}

export async function updateOfficeLocationInDb(
  id: number,
  updates: Partial<OfficeLocationItem>,
  fallbackFullLocation?: Omit<OfficeLocationItem, 'id'>
): Promise<{ success: boolean; location?: OfficeLocationItem; error?: string }> {
  const cleanUpdates: Record<string, any> = {
    updated_at: new Date().toISOString(),
  };
  if (updates.location_name !== undefined) cleanUpdates.location_name = updates.location_name;
  if (updates.latitude !== undefined) cleanUpdates.latitude = updates.latitude;
  if (updates.longitude !== undefined) cleanUpdates.longitude = updates.longitude;
  if (updates.geofence_radius !== undefined) cleanUpdates.geofence_radius = updates.geofence_radius;
  if (updates.is_active !== undefined) cleanUpdates.is_active = updates.is_active;

  const res = await apiUpdateRecord<any>('office_locations', id, cleanUpdates);
  if (!res.success) {
    return { success: false, error: res.error };
  }

  if ((res.updatedCount ?? 0) > 0 && res.data) {
    return {
      success: true,
      location: {
        id: Number(res.data.id),
        location_name: String(res.data.location_name || ''),
        latitude: res.data.latitude !== null && res.data.latitude !== undefined ? Number(res.data.latitude) : null,
        longitude: res.data.longitude !== null && res.data.longitude !== undefined ? Number(res.data.longitude) : null,
        geofence_radius: Number(res.data.geofence_radius || 100),
        is_active: res.data.is_active !== false,
      },
    };
  }

  // Row ID didn't exist yet in public.office_locations (e.g. unseeded default or local item): upsert by location_name
  if (fallbackFullLocation?.location_name) {
    const upsertRes = await apiInsertRecord<any>(
      'office_locations',
      {
        location_name: updates.location_name ?? fallbackFullLocation.location_name,
        latitude: updates.latitude !== undefined ? updates.latitude : fallbackFullLocation.latitude,
        longitude: updates.longitude !== undefined ? updates.longitude : fallbackFullLocation.longitude,
        geofence_radius: updates.geofence_radius ?? fallbackFullLocation.geofence_radius ?? 100,
        is_active: updates.is_active !== undefined ? updates.is_active : fallbackFullLocation.is_active,
        updated_at: new Date().toISOString(),
      },
      { onConflict: 'location_name' }
    );
    if (upsertRes.success && upsertRes.data) {
      return {
        success: true,
        location: {
          id: Number(upsertRes.data.id),
          location_name: String(upsertRes.data.location_name || ''),
          latitude: upsertRes.data.latitude !== null && upsertRes.data.latitude !== undefined ? Number(upsertRes.data.latitude) : null,
          longitude: upsertRes.data.longitude !== null && upsertRes.data.longitude !== undefined ? Number(upsertRes.data.longitude) : null,
          geofence_radius: Number(upsertRes.data.geofence_radius || 100),
          is_active: upsertRes.data.is_active !== false,
        },
      };
    }
    return { success: false, error: upsertRes.error || 'Could not update office location in database.' };
  }

  return { success: false, error: 'Office location record not found in database.' };
}

export async function deleteOfficeLocationInDb(id: number): Promise<boolean> {
  const res = await apiDeleteRecord('office_locations', id);
  return res.success;
}

export async function fetchAllAttendanceSettingsFromDb(): Promise<Partial<{
  nationalHolidays: NationalHolidaysConfig;
  deadlines: AccessDeadlineSettings;
  leavePolicy: LeavePolicySettings;
  rules: AttendanceRuleItem[];
  superAdminAsStaff: boolean;
  accessGrants: Record<string, boolean>;
  lunchLockClears: Record<string, boolean>;
  internDailyStatus: Record<string, string>;
}> | null> {
  const res = await apiGetTableResult<{ setting_key: string; setting_value: any }>('app_settings');
  if (!res.success) return null;
  const byKey = new Map(res.data.map((r) => [r.setting_key, r.setting_value]));
  const out: any = {};
  if (byKey.has(SETTING_KEYS.nationalHolidays)) {
    out.nationalHolidays = byKey.get(SETTING_KEYS.nationalHolidays);
    writeJson(KEYS.nationalHolidays, out.nationalHolidays);
  }
  if (byKey.has(SETTING_KEYS.deadlines)) {
    out.deadlines = byKey.get(SETTING_KEYS.deadlines);
    writeJson(KEYS.deadlines, out.deadlines);
  }
  if (byKey.has(SETTING_KEYS.leavePolicy)) {
    out.leavePolicy = byKey.get(SETTING_KEYS.leavePolicy);
    writeJson(KEYS.leavePolicy, out.leavePolicy);
  }
  if (byKey.has(SETTING_KEYS.rules)) {
    out.rules = byKey.get(SETTING_KEYS.rules);
    writeJson(KEYS.rules, out.rules);
  }
  if (byKey.has(SETTING_KEYS.superAdminAsStaff)) {
    out.superAdminAsStaff = Boolean(byKey.get(SETTING_KEYS.superAdminAsStaff));
    writeJson(KEYS.superAdminAsStaff, out.superAdminAsStaff);
  }
  if (byKey.has(SETTING_KEYS.accessGrants)) {
    out.accessGrants = byKey.get(SETTING_KEYS.accessGrants);
    writeJson(KEYS.accessGrants, out.accessGrants);
  }
  if (byKey.has(SETTING_KEYS.lunchLockClears)) {
    out.lunchLockClears = byKey.get(SETTING_KEYS.lunchLockClears);
    writeJson(KEYS.lunchLockClears, out.lunchLockClears);
  }
  if (byKey.has(SETTING_KEYS.internDailyStatus)) {
    out.internDailyStatus = byKey.get(SETTING_KEYS.internDailyStatus);
    writeJson(KEYS.internDailyStatus, out.internDailyStatus);
  }
  return out;
}

export function loadLeavePolicy(): LeavePolicySettings {
  return readJson<LeavePolicySettings>(KEYS.leavePolicy, DEFAULT_LEAVE_POLICY);
}

export function saveLeavePolicy(policy: LeavePolicySettings): Promise<{ success: boolean; error?: string }> {
  writeJson(KEYS.leavePolicy, policy);
  return apiSaveAppSetting(SETTING_KEYS.leavePolicy, policy);
}

export function loadAttendanceRules(): AttendanceRuleItem[] {
  return readJson<AttendanceRuleItem[]>(KEYS.rules, DEFAULT_ATTENDANCE_RULES);
}

export function saveAttendanceRules(rules: AttendanceRuleItem[]): void {
  writeJson(KEYS.rules, rules);
  void apiSaveAppSetting(SETTING_KEYS.rules, rules);
}

export function loadSuperAdminAsStaff(): boolean {
  return readJson<boolean>(KEYS.superAdminAsStaff, false);
}

export function saveSuperAdminAsStaff(enabled: boolean): void {
  writeJson(KEYS.superAdminAsStaff, enabled);
  void apiSaveAppSetting(SETTING_KEYS.superAdminAsStaff, enabled);
}

export function loadAttendanceGrants(): Record<string, boolean> {
  return readJson<Record<string, boolean>>(KEYS.accessGrants, {});
}

export function saveAttendanceGrants(grants: Record<string, boolean>): void {
  writeJson(KEYS.accessGrants, grants);
  void apiSaveAppSetting(SETTING_KEYS.accessGrants, grants);
}

export function loadLunchLockClears(): Record<string, boolean> {
  return readJson<Record<string, boolean>>(KEYS.lunchLockClears, {});
}

export function saveLunchLockClears(clears: Record<string, boolean>): void {
  writeJson(KEYS.lunchLockClears, clears);
  void apiSaveAppSetting(SETTING_KEYS.lunchLockClears, clears);
}

export function loadInternDailyStatusMap(): Record<string, string> {
  return readJson<Record<string, string>>(KEYS.internDailyStatus, {});
}

export function saveInternDailyStatusMap(map: Record<string, string>): void {
  writeJson(KEYS.internDailyStatus, map);
  void apiSaveAppSetting(SETTING_KEYS.internDailyStatus, map);
}
