/**
 * What the Staff Attendance page and its CSV files show for one person on one day.
 * Pure functions (no I/O), tested in tests/attendance-report.test.ts.
 */
import { closedDayLabel } from './closedDays';
import { isWorkedAttendanceStatus } from './leaveAccrual';

export interface ReportPerson {
  id: string;
  name: string;
  role: string;
  /** First day the person had an account; earlier days are not counted as absent */
  since?: string | null;
}

export interface ReportAttendance {
  user_id?: string | null;
  staff_name?: string | null;
  date?: string | null;
  status?: string | null;
  clock_in?: string | null;
  clock_out?: string | null;
  start_type?: string | null;
}

export interface ReportLeave {
  user_id?: string | null;
  staff_name?: string | null;
  leave_type?: string | null;
  leave_sub_type?: string | null;
  start_date?: string | null;
  end_date?: string | null;
  status?: string | null;
  half_day?: boolean | null;
}

export type DayKind = 'present' | 'absent' | 'leave' | 'closed' | 'not_marked' | 'none';

export interface DayResult {
  kind: DayKind;
  /** Words for the page and the daily CSV */
  label: string;
  /** Short code for the monthly CSV */
  code: string;
  /** PL, SL, CL, UPL, RH or CMPL when there is approved leave */
  leaveCode: string;
  halfDay: boolean;
}

/** Order of the leave columns in the monthly report. */
export const LEAVE_CODES = ['PL', 'SL', 'CL', 'UPL', 'RH', 'CMPL'] as const;

const day = (v: unknown) => String(v ?? '').slice(0, 10);
const lower = (v: unknown) => String(v ?? '').trim().toLowerCase();

/** The code used in the reports. Sick and casual leave share one balance and are told apart by the sub type. */
export function leaveCode(leave: Pick<ReportLeave, 'leave_type' | 'leave_sub_type'>): string {
  const type = String(leave.leave_type || '').trim().toUpperCase();
  const sub = String(leave.leave_sub_type || '').trim().toUpperCase();
  if (type === 'EL' || type === 'EARNED' || type === 'PL') return 'PL';
  if (type === 'CL' || type === 'CASUAL' || (type === 'SL' && sub === 'CL')) return 'CL';
  if (type === 'SL' || type === 'SICK') return 'SL';
  if (type === 'UPL' || type === 'EMERGENCY') return 'UPL';
  return type || 'UPL';
}

/** Rows are matched by login. The name is used only for old rows saved without one. */
export function belongsTo(person: ReportPerson, row: { user_id?: string | null; staff_name?: string | null }): boolean {
  const uid = String(row.user_id || '').trim();
  if (uid) return uid === person.id;
  return Boolean(lower(row.staff_name)) && lower(row.staff_name) === lower(person.name);
}

export interface DayInput {
  date: string;
  today: string;
  /** Minutes since midnight now, and the time by which attendance must be marked */
  nowMinutes: number;
  deadlineMinutes: number;
  holidays: { holiday_date: string; holiday_name?: string | null }[];
  /** Attendance and leave rows of this person only */
  attendance: ReportAttendance[];
  leaves: ReportLeave[];
  since?: string | null;
}

export function dayResult(input: DayInput): DayResult {
  const { date, today } = input;
  const result = (kind: DayKind, label: string, code: string, leave = '', halfDay = false): DayResult => ({
    kind, label, code, leaveCode: leave, halfDay,
  });

  const record = input.attendance.find((r) => day(r.date) === date);
  const worked = Boolean(record && isWorkedAttendanceStatus(record.status));
  const covering = (status: string) =>
    input.leaves.find((l) => lower(l.status || 'pending') === status && day(l.start_date) <= date && day(l.end_date || l.start_date) >= date);
  const approved = covering('approved');
  const code = approved ? leaveCode(approved) : '';
  const half = Boolean(approved?.half_day);

  // Someone who came in is present, also on a Sunday or a holiday
  if (worked) return half ? result('present', `Present (half day ${code})`, `P/${code}`, code, true) : result('present', 'Present', 'P');

  const closed = closedDayLabel(date, input.holidays);
  if (closed) return result('closed', closed === 'Sunday' ? 'Sunday' : `Holiday: ${closed}`, closed === 'Sunday' ? 'S' : 'H');

  if (approved && !half) return result('leave', 'On Leave', code, code);
  if (lower(record?.status) === 'on leave') return result('leave', 'On Leave', 'L', 'L');
  if (date > today) return result('none', '', '');
  if (input.since && date < day(input.since)) return result('none', 'Not joined yet', 'N/A');
  if (date === today && !record && input.nowMinutes < input.deadlineMinutes) return result('not_marked', 'Not marked yet', '');
  if (half) return result('absent', `Absent (half day ${code})`, `A/${code}`, code, true);
  return covering('pending') ? result('absent', 'Absent (leave pending)', 'A*') : result('absent', 'Absent', 'A');
}

/** One CSV cell. Text starting with = + - @ would run as a formula in Excel, so it gets a leading quote mark. */
export function csvCell(value: unknown): string {
  let text = String(value ?? '');
  if (typeof value !== 'number' && /^[=+\-@\t\r]/.test(text)) text = `'${text}`;
  return `"${text.replace(/"/g, '""')}"`;
}

/** The byte-order mark makes Excel read names with accents correctly. */
export function toCsv(rows: unknown[][]): string {
  return `\uFEFF${rows.map((r) => r.map(csvCell).join(',')).join('\r\n')}`;
}

export function monthDates(month: string): string[] {
  const [y, m] = month.split('-').map(Number);
  const count = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return Array.from({ length: count }, (_, i) => `${month}-${String(i + 1).padStart(2, '0')}`);
}

/** One row per person: a code for every day, then the totals. */
export function monthlyReportRows(month: string, people: { person: ReportPerson; days: DayResult[] }[]): unknown[][] {
  const dates = monthDates(month);
  const header = [
    'Staff Name', 'Role', 'UID',
    ...dates.map((d) => `${d.slice(8)} ${new Date(`${d}T00:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', timeZone: 'UTC' })}`),
    'Present', 'Absent', ...LEAVE_CODES, 'Other Leave', 'Holidays', 'Sundays',
  ];
  const rows = people.map(({ person, days }) => {
    const total = { present: 0, absent: 0, holidays: 0, sundays: 0, other: 0 };
    const leave: Record<string, number> = Object.fromEntries(LEAVE_CODES.map((c) => [c, 0]));
    for (const d of days) {
      const share = d.halfDay ? 0.5 : 1;
      if (d.kind === 'present') total.present += share;
      if (d.kind === 'absent') total.absent += share;
      if (d.kind === 'closed') total[d.code === 'S' ? 'sundays' : 'holidays'] += 1;
      if (d.leaveCode) {
        if (d.leaveCode in leave) leave[d.leaveCode] += share;
        else total.other += share;
      }
    }
    return [
      person.name, person.role, person.id, ...days.map((d) => d.code),
      total.present, total.absent, ...LEAVE_CODES.map((c) => leave[c]), total.other, total.holidays, total.sundays,
    ];
  });
  return [
    [`Staff attendance ${month}`],
    header,
    ...rows,
    [],
    ['P = Present', 'A = Absent', 'A* = Absent, leave still pending', 'S = Sunday', 'H = Holiday', 'N/A = Not joined yet'],
    ['PL = Paid (Earned) Leave', 'SL = Sick Leave', 'CL = Casual Leave', 'UPL = Unpaid / Unscheduled Leave', 'RH = Restricted Holiday', 'CMPL = Complimentary Leave'],
    ['P/PL = half day present and half day leave', 'A/PL = half day leave and absent the other half'],
  ];
}
