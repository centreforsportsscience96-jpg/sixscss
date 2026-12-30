/**
 * Earned-leave (EL) accrual and leave-year balances, ported from legacy includes/leave_policy_settings.php:
 *   leave_policy_cycle_anchor_date, leave_policy_leave_year_bounds, leave_policy_user_leave_year_bounds,
 *   leave_policy_sync_earned_leave_balance (and the SL check in save_leave_application.php).
 *
 * Pure functions (no I/O) so the rules are unit-tested; inputs come from Supabase:
 *   - policy: app_settings attendance_leave_policy
 *   - personal cycle starts: app_settings attendance_el_cycles (legacy consultant_leave_quotas.el_acc_start_override)
 *   - attendance: staff_attendance rows of the user;  leaves: leave_requests rows of the user.
 *
 * Legacy stored the result in consultant_leave_quotas.el_balance and re-synced it on every view/apply; here the
 * balance is always computed from the same source rows, so it cannot drift.
 *
 * Deliberate deviation: legacy counted EL/RH requests only up to today, so pending leave booked for future dates
 * was not deducted and could be booked again. All pending/approved leave starting inside the current leave year
 * is deducted here (as legacy's own deduct-on-apply step intended).
 */

export interface LeaveAccrualPolicy {
  annual_entitlement_days?: number;
  working_days_per_leave_day?: number;
  max_carryforward_days?: number;
  restricted_holidays_days?: number;
  sick_leave_days?: number;
  /** Leave / attendance year start (legacy default 1 April). */
  leave_cycle_start_month?: number;
  leave_cycle_start_day?: number;
}

export interface LeaveYearBounds {
  cycle_start: string;
  cycle_end: string;
  prev_cycle_start: string;
  prev_cycle_end: string;
  /** Year in which the current cycle starts (legacy april_start_year). */
  anchor_year: number;
  /** Personal (probation / reset) cycle start, or null when the global leave year applies. */
  personal_start: string | null;
}

export interface AttendanceDay {
  date?: string | null;
  status?: string | null;
}

export interface LeaveRecordLite {
  leave_type?: string | null;
  status?: string | null;
  start_date?: string | null;
  no_of_days?: number | string | null;
  created_at?: string | null;
}

export interface LeaveBalances {
  bounds: LeaveYearBounds;
  el: {
    working_days: number;
    earned: number;
    carry_forward: number;
    used: number;
    balance: number;
    prev_working_days: number;
    prev_earned: number;
    prev_used: number;
  };
  sl: { entitlement: number; used: number; balance: number };
  rh: { entitlement: number; used: number; balance: number };
}

const YMD = /^(\d{4})-(\d{2})-(\d{2})$/;

export function isYmd(value: unknown): value is string {
  if (typeof value !== 'string') return false;
  const m = YMD.exec(value);
  if (!m) return false;
  const y = Number(m[1]);
  const mo = Number(m[2]);
  const d = Number(m[3]);
  return mo >= 1 && mo <= 12 && d >= 1 && d <= daysInMonth(y, mo);
}

export function daysInMonth(year: number, month: number): number {
  return new Date(Date.UTC(year, month, 0)).getUTCDate();
}

function pad(n: number): string {
  return String(n).padStart(2, '0');
}

/** Local calendar date as YYYY-MM-DD (legacy used Asia/Kolkata server time). */
export function todayYmd(now: Date = new Date()): string {
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

export function addDays(ymd: string, days: number): string {
  const [y, m, d] = ymd.split('-').map(Number);
  const t = new Date(Date.UTC(y, m - 1, d + days));
  return `${t.getUTCFullYear()}-${pad(t.getUTCMonth() + 1)}-${pad(t.getUTCDate())}`;
}

/** legacy leave_policy_cycle_anchor_date: day clamped to the month's length. */
export function cycleAnchorDate(year: number, month: number, day: number): string {
  const mo = Math.max(1, Math.min(12, Math.trunc(month) || 4));
  const d = Math.max(1, Math.min(daysInMonth(year, mo), Math.trunc(day) || 1));
  return `${year}-${pad(mo)}-${pad(d)}`;
}

function cycleStartOf(policy?: LeaveAccrualPolicy | null): { month: number; day: number } {
  const month = Math.max(1, Math.min(12, Math.trunc(Number(policy?.leave_cycle_start_month ?? 4)) || 4));
  const day = Math.max(1, Math.min(31, Math.trunc(Number(policy?.leave_cycle_start_day ?? 1)) || 1));
  return { month, day };
}

function boundsFromAnchor(ymd: string, month: number, day: number) {
  const y = Number(ymd.slice(0, 4));
  const anchorYear = ymd < cycleAnchorDate(y, month, day) ? y - 1 : y;
  const cycleStart = cycleAnchorDate(anchorYear, month, day);
  return {
    anchorYear,
    cycleStart,
    cycleEnd: addDays(cycleAnchorDate(anchorYear + 1, month, day), -1),
    prevStart: cycleAnchorDate(anchorYear - 1, month, day),
    prevEnd: addDays(cycleStart, -1),
  };
}

/** legacy leave_policy_leave_year_bounds: the global leave year containing `ymd`. */
export function leaveYearBounds(ymd: string, policy?: LeaveAccrualPolicy | null): LeaveYearBounds {
  const { month, day } = cycleStartOf(policy);
  const b = boundsFromAnchor(isYmd(ymd) ? ymd : todayYmd(), month, day);
  return {
    cycle_start: b.cycleStart,
    cycle_end: b.cycleEnd,
    prev_cycle_start: b.prevStart,
    prev_cycle_end: b.prevEnd,
    anchor_year: b.anchorYear,
    personal_start: null,
  };
}

/**
 * legacy leave_policy_user_leave_year_bounds: staff with a personal (probation / reset) start date use a yearly
 * cycle anchored on that date's month/day, never starting before the personal start itself.
 */
export function userLeaveYearBounds(
  ymd: string,
  policy?: LeaveAccrualPolicy | null,
  personalStart?: string | null
): LeaveYearBounds {
  if (!isYmd(personalStart)) return leaveYearBounds(ymd, policy);
  const date = isYmd(ymd) ? ymd : todayYmd();
  const month = Number(personalStart.slice(5, 7));
  const day = Number(personalStart.slice(8, 10));
  const b = boundsFromAnchor(date, month, day);
  const cycleStart = personalStart > b.cycleStart ? personalStart : b.cycleStart;
  const prevStart = personalStart > b.prevStart ? personalStart : b.prevStart;
  return {
    cycle_start: cycleStart,
    cycle_end: b.cycleEnd,
    prev_cycle_start: prevStart,
    prev_cycle_end: addDays(cycleStart, -1),
    anchor_year: b.anchorYear,
    personal_start: personalStart,
  };
}

/**
 * A day counts as worked when the staff member attended. Legacy stored 'Present' for the whole day; this app moves
 * the same row through Present -> Out of Office -> Completed during the day, so all three mean "attended".
 * Absent / On Leave / not marked do not count.
 */
export function isWorkedAttendanceStatus(status?: string | null): boolean {
  const s = String(status || '').trim().toLowerCase().replace(/[\s-]+/g, '_');
  return s === 'present' || s === 'in_office' || s === 'out_of_office' || s === 'completed';
}

function countWorkedDays(attendance: AttendanceDay[], from: string, to: string): number {
  if (from > to) return 0;
  const days = new Set<string>();
  for (const row of attendance) {
    const d = String(row?.date || '').slice(0, 10);
    if (d >= from && d <= to && isWorkedAttendanceStatus(row?.status)) days.add(d);
  }
  return days.size;
}

const EL_TYPES = new Set(['EL', 'EARNED']);
const SL_TYPES = new Set(['SL', 'SICK', 'CASUAL', 'CL']);
const RH_TYPES = new Set(['RH']);

/** legacy: SUM(COALESCE(no_of_days, 1)) of pending/approved requests starting in [from, to]. */
function sumLeaveDays(leaves: LeaveRecordLite[], types: Set<string>, from: string, to: string): number {
  let total = 0;
  for (const l of leaves) {
    if (!types.has(String(l?.leave_type || '').trim().toUpperCase())) continue;
    const st = String(l?.status || 'pending').trim().toLowerCase();
    if (st !== 'pending' && st !== 'approved') continue;
    const start = String(l?.start_date || '').slice(0, 10);
    if (!start || start < from || start > to) continue;
    const n = l?.no_of_days === null || l?.no_of_days === undefined || l?.no_of_days === '' ? 1 : Number(l.no_of_days);
    total += Number.isFinite(n) ? n : 1;
  }
  return total;
}

function earnedFor(workingDays: number, perDay: number, annual: number): number {
  let earned = Math.floor(workingDays / perDay);
  if (annual > 0) earned = Math.min(earned, Math.floor(annual));
  return earned;
}

/** legacy leave_policy_sync_earned_leave_balance + SL/RH balances for the user's current leave year. */
export function computeLeaveBalances(input: {
  today?: string;
  policy?: LeaveAccrualPolicy | null;
  personalStart?: string | null;
  attendance: AttendanceDay[];
  leaves: LeaveRecordLite[];
}): LeaveBalances {
  const policy = input.policy || {};
  const today = isYmd(input.today) ? input.today : todayYmd();
  const perDay = Math.max(1, Math.trunc(Number(policy.working_days_per_leave_day ?? 20)) || 1);
  const annual = Math.max(0, Number(policy.annual_entitlement_days ?? 12) || 0);
  const rhDays = Math.max(0, Number(policy.restricted_holidays_days ?? 2) || 0);
  const maxCarry = Math.max(0, Number(policy.max_carryforward_days ?? 30) || 0);
  const slDays = Math.max(8, Number(policy.sick_leave_days ?? 8) || 0);

  const bounds = userLeaveYearBounds(today, policy, input.personalStart);
  const periodEnd = today > bounds.cycle_end ? bounds.cycle_end : today;
  const attendanceFrom =
    bounds.personal_start && bounds.personal_start > bounds.cycle_start ? bounds.personal_start : bounds.cycle_start;

  const workingDays = countWorkedDays(input.attendance, attendanceFrom, periodEnd);
  const earned = earnedFor(workingDays, perDay, annual);

  const prevWorkingDays = countWorkedDays(input.attendance, bounds.prev_cycle_start, bounds.prev_cycle_end);
  const prevEarned = earnedFor(prevWorkingDays, perDay, annual);
  const prevUsed = sumLeaveDays(input.leaves, EL_TYPES, bounds.prev_cycle_start, bounds.prev_cycle_end);

  // Legacy: a personal (probation / reset) cycle always sets el_skip_carryforward; clearing it restores carry-forward.
  let carry = 0;
  if (!bounds.personal_start) {
    carry = Math.max(0, prevEarned - prevUsed);
    if (maxCarry > 0) carry = Math.min(carry, maxCarry);
  }

  const used = sumLeaveDays(input.leaves, EL_TYPES, bounds.cycle_start, bounds.cycle_end);
  const slUsed = sumLeaveDays(input.leaves, SL_TYPES, bounds.cycle_start, bounds.cycle_end);
  const rhUsed = sumLeaveDays(input.leaves, RH_TYPES, bounds.cycle_start, bounds.cycle_end);

  return {
    bounds,
    el: {
      working_days: workingDays,
      earned,
      carry_forward: carry,
      used,
      balance: Math.max(0, carry + earned - used),
      prev_working_days: prevWorkingDays,
      prev_earned: prevEarned,
      prev_used: prevUsed,
    },
    sl: { entitlement: slDays, used: slUsed, balance: Math.max(0, slDays - slUsed) },
    rh: { entitlement: rhDays, used: rhUsed, balance: Math.max(0, rhDays - rhUsed) },
  };
}

/**
 * IT Support may withdraw someone's pending request at any time, and approved leave until 9:30 AM (the attendance
 * deadline) on its first day.
 * The same rule is in the database: supabase/migrations/20261228000100_leave_withdraw_by_it.sql
 */
export function canWithdrawLeave(
  leave: { status?: string | null; start_date?: string | null },
  now: Date = new Date()
): boolean {
  const status = String(leave.status || 'pending').trim().toLowerCase();
  if (status === 'pending') return true;
  const start = String(leave.start_date || '').slice(0, 10);
  const today = todayYmd(now);
  const beforeDeadline = now.getHours() * 60 + now.getMinutes() < 9 * 60 + 30;
  return status === 'approved' && isYmd(start) && (start > today || (start === today && beforeDeadline));
}

/** Leave days between two dates inclusive; Sundays are not counted (leave application rule). */
export function countLeaveWorkingDays(startYmd: string, endYmd: string): number {
  if (!isYmd(startYmd) || !isYmd(endYmd) || endYmd < startYmd) return 0;
  let count = 0;
  for (let d = startYmd; d <= endYmd; d = addDays(d, 1)) {
    const [y, m, day] = d.split('-').map(Number);
    if (new Date(Date.UTC(y, m - 1, day)).getUTCDay() !== 0) count += 1;
  }
  return count;
}

/** legacy leave_policy_format_leave_cycle_range: "1 Apr 2026 – 31 Mar 2027". */
export function formatLeaveCycleRange(bounds: Pick<LeaveYearBounds, 'cycle_start' | 'cycle_end'>): string {
  const fmt = (ymd: string) => {
    if (!isYmd(ymd)) return ymd;
    const [y, m, d] = ymd.split('-').map(Number);
    const mon = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][m - 1];
    return `${d} ${mon} ${y}`;
  };
  return `${fmt(bounds.cycle_start)} – ${fmt(bounds.cycle_end)}`;
}

/** legacy leave_policy_parse_date_input: YYYY-MM-DD or DD-MM-YYYY. */
export function parseDateInput(raw: string): string | null {
  const s = String(raw || '').trim();
  if (isYmd(s)) return s;
  const m = /^(\d{1,2})-(\d{1,2})-(\d{4})$/.exec(s);
  if (!m) return null;
  const ymd = `${m[3]}-${pad(Number(m[2]))}-${pad(Number(m[1]))}`;
  return isYmd(ymd) ? ymd : null;
}
