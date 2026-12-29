import { leaveCode } from './attendanceReport';
import { callDatabase } from './appointmentChanges';
import { apiGetTableResult, apiUpdateRecord } from './db';
import { LeaveBalances } from './leaveAccrual';
import { parseTimeToMinutes } from './schedulingRules';

export interface LeaveRow {
  id: number;
  user_id?: string | null;
  staff_id?: number | null;
  staff_name?: string | null;
  applicant_role?: string | null;
  department?: string | null;
  leave_type?: string | null;
  leave_sub_type?: string | null;
  start_date?: string | null;
  end_date?: string | null;
  no_of_days?: number | string | null;
  status?: string | null;
  reason?: string | null;
  handover_name?: string | null;
  substitute_staff?: string | null;
  reviewed_by_name?: string | null;
  created_at?: string | null;
  withdrawn_by_name?: string | null;
  withdrawal_reason?: string | null;
  rejection_reason?: string | null;
}

/** IT Support only. Returns an error message, or null when it worked. */
export async function withdrawLeave(id: number, reason: string): Promise<string | null> {
  const { error } = await callDatabase('app_withdraw_leave', { p_leave_id: id, p_reason: reason }, '20261228000100_leave_withdraw_by_it.sql');
  return error;
}

/** Centre Head, Director and Super Admin. Returns an error message, or null when saved. */
export async function decideLeave(id: number, decision: 'Approved' | 'Rejected', reason?: string): Promise<string | null> {
  const res = await apiUpdateRecord('leave_requests', id, { status: decision, ...(reason ? { rejection_reason: reason } : {}) });
  if (res.success && res.updatedCount !== 0) return null;
  if (/rejection_reason/.test(res.error || '')) return 'The database is not updated yet. Run 20261229000200_leave_decisions.sql first.';
  return `The request was not ${decision.toLowerCase()}: ${res.error || 'please refresh and try again'}`;
}

/**
 * Days left of this leave type once the request is counted; below zero when it is more than they have.
 * Balances already include pending requests. null: this type has no balance, or the leave is in another leave year.
 */
export function daysLeftAfter(
  leave: Pick<LeaveRow, 'leave_type' | 'leave_sub_type' | 'start_date'>,
  balances: LeaveBalances
): number | null {
  const start = day(leave.start_date);
  if (start < balances.bounds.cycle_start || start > balances.bounds.cycle_end) return null;
  const code = leaveCode(leave);
  if (code === 'PL') return balances.el.carry_forward + balances.el.earned - balances.el.used;
  if (code === 'SL' || code === 'CL') return balances.sl.entitlement - balances.sl.used;
  if (code === 'RH') return balances.rh.entitlement - balances.rh.used;
  return null;
}

export type LeaveStatus = 'pending' | 'approved' | 'rejected' | 'withdrawn';

const TYPE_LABELS: Record<string, string> = {
  PL: 'Paid (Earned) Leave',
  SL: 'Sick Leave',
  CL: 'Casual Leave',
  RH: 'Restricted Holiday',
  CMPL: 'Complimentary Leave',
  UPL: 'Unpaid / Unscheduled Leave',
};

export const LEAVE_STATUS_STYLES: Record<string, string> = {
  pending: 'bg-amber-50 text-amber-700 border-amber-200',
  approved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  rejected: 'bg-rose-50 text-rose-700 border-rose-200',
  withdrawn: 'bg-slate-100 text-slate-600 border-slate-200',
};

export const leaveStatus = (row: Pick<LeaveRow, 'status'>): string => String(row.status || 'pending').trim().toLowerCase();

export function leaveTypeLabel(row: Pick<LeaveRow, 'leave_type' | 'leave_sub_type'>): string {
  const code = leaveCode(row);
  return TYPE_LABELS[code] || String(row.leave_type || '').trim() || code;
}

const day = (value: unknown) => String(value ?? '').slice(0, 10);

export function leaveDepartment(row: Pick<LeaveRow, 'department' | 'applicant_role'>): string {
  return String(row.department || row.applicant_role || '').trim();
}

export interface LeaveFilter {
  search: string;
  department: string;
  status: string;
  /** YYYY-MM: leave with at least one day in this month */
  month: string;
}

export function filterLeaves(rows: LeaveRow[], f: LeaveFilter): LeaveRow[] {
  const q = f.search.trim().toLowerCase();
  return rows.filter(
    (r) =>
      (!q || String(r.staff_name || '').toLowerCase().includes(q)) &&
      (!f.department || leaveDepartment(r) === f.department) &&
      (!f.status || leaveStatus(r) === f.status) &&
      (!f.month || (day(r.start_date).slice(0, 7) <= f.month && day(r.end_date).slice(0, 7) >= f.month))
  );
}

export interface LeaveAppointment {
  id: number;
  scheduled_date: string;
  scheduled_time: string;
}

/** Appointments of this specialist that still have to happen inside the leave dates, earliest first. */
export function appointmentsDuring(rows: any[], startDate: unknown, endDate: unknown): LeaveAppointment[] {
  return rows
    .filter((a) => !['cancelled', 'canceled', 'completed'].includes(String(a.status || '').toLowerCase()))
    .filter((a) => day(a.scheduled_date) >= day(startDate) && day(a.scheduled_date) <= day(endDate))
    .map((a) => ({ id: Number(a.id), scheduled_date: day(a.scheduled_date), scheduled_time: String(a.scheduled_time || '').slice(0, 5) }))
    .sort((a, b) => a.scheduled_date.localeCompare(b.scheduled_date) || parseTimeToMinutes(a.scheduled_time) - parseTimeToMinutes(b.scheduled_time));
}

/** null means the appointments could not be checked. */
export async function loadLeaveAppointments(
  leave: Pick<LeaveRow, 'user_id' | 'staff_id' | 'start_date' | 'end_date'>
): Promise<LeaveAppointment[] | null> {
  // The login decides who is on leave; the staff number is only for older requests without one
  let staffIds: number[] = [];
  if (leave.user_id) {
    const staff = await apiGetTableResult<any>('staff', { eq: { user_id: leave.user_id } });
    if (!staff.success) return null;
    staffIds = staff.data.map((s) => Number(s.id));
  }
  if (staffIds.length === 0 && Number(leave.staff_id) > 0) staffIds = [Number(leave.staff_id)];
  const results = await Promise.all(
    staffIds.map((id) => apiGetTableResult<any>('session_allocations', { eq: { staff_id: id }, orderBy: 'scheduled_date', ascending: false }))
  );
  if (results.some((r) => !r.success)) return null;
  return appointmentsDuring(results.flatMap((r) => r.data), leave.start_date, leave.end_date);
}
