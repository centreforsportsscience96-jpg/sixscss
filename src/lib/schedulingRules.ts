import {
  LeaveRequest,
  SchedulerActivityRecord,
  SessionAllocation,
  SessionExtensionRecord,
  StaffAttendanceRecord,
  StaffHoliday
} from '../types';
import {
  deptSessionDefaultDurationMinutes,
  deptSessionKindMatchesName
} from './departmentHelpers';

/**
 * Exact constants ported from `legacy-php/includes/scheduling_buffer_rules.php`
 * and `legacy-php/get_hod_assign_slots.php` / `stop_specialist_session.php`.
 */
export const SCHEDULING_CONSTANTS = {
  BOOKING_BUFFER_MINUTES: 10,
  BOOKING_BUFFER_MINUTES_PHYSIO: 5,
  CANCELLATION_BUFFER_MINUTES: 20,
  CANCELLATION_CUTOFF_MINS_BEFORE_START: 120,
  BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START: 41,
  STOP_SESSION_WINDOW_MINS: 15,
  WORKDAY_START_MINS: 9 * 60, // 09:00 AM
  WORKDAY_END_MINS: 21 * 60   // 09:00 PM
} as const;

export const NATIONAL_HOLIDAYS_DEFAULT: string[] = [
  '2026-01-26',
  '2026-08-15',
  '2026-10-02',
  '2026-12-25'
];

export interface TimeSlotCandidate {
  time24: string; // HH:MM
  label: string;  // e.g. "10:00 AM"
  startMins: number;
  endMins: number;
  available: boolean;
  blockedReason?: string;
}

export function getBookingBufferMinutesForDepartment(deptName?: string | null): number {
  return deptSessionKindMatchesName('physio', deptName)
    ? SCHEDULING_CONSTANTS.BOOKING_BUFFER_MINUTES_PHYSIO
    : SCHEDULING_CONSTANTS.BOOKING_BUFFER_MINUTES;
}

/**
 * Parse "11:00 AM", "14:30", "09:15:00" into minutes since midnight.
 */
export function parseTimeToMinutes(raw: string): number {
  const s = (raw || '').trim().toUpperCase();
  if (!s) return -1;
  const ampmMatch = s.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)$/);
  if (ampmMatch) {
    let h = parseInt(ampmMatch[1], 10);
    const m = parseInt(ampmMatch[2], 10);
    const meridiem = ampmMatch[3];
    if (meridiem === 'PM' && h < 12) h += 12;
    if (meridiem === 'AM' && h === 12) h = 0;
    return h * 60 + m;
  }
  const h24Match = s.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);
  if (h24Match) {
    return parseInt(h24Match[1], 10) * 60 + parseInt(h24Match[2], 10);
  }
  return -1;
}

export function formatMinutesTo24h(mins: number): string {
  const h = Math.floor(mins / 60);
  const m = mins % 60;
  return `${String(h).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

export function formatMinutesTo12h(mins: number): string {
  const h24 = Math.floor(mins / 60);
  const m = mins % 60;
  const meridiem = h24 >= 12 ? 'PM' : 'AM';
  const h12 = h24 % 12 === 0 ? 12 : h24 % 12;
  return `${String(h12).padStart(2, '0')}:${String(m).padStart(2, '0')} ${meridiem}`;
}

export function isSundayDate(dateStr: string): boolean {
  const dt = new Date(`${dateStr}T00:00:00`);
  return !Number.isNaN(dt.getTime()) && dt.getDay() === 0;
}

export interface CheckDateBlockingOptions {
  dateStr: string;
  staffId?: number;
  specialistId?: number;
  holidays?: StaffHoliday[];
  leaves?: LeaveRequest[];
  attendance?: StaffAttendanceRecord[];
  attendanceRecords?: StaffAttendanceRecord[];
  requireActiveAttendance?: boolean;
}

export function checkDateBlockingReasons(
  dateOrOptions: string | CheckDateBlockingOptions,
  staffIdArg?: number,
  holidaysArg: StaffHoliday[] = [],
  leavesArg: LeaveRequest[] = [],
  attendanceArg: StaffAttendanceRecord[] = [],
  requireActiveAttendanceArg = true
): string | null {
  let dateStr: string;
  let staffId: number;
  let holidays: StaffHoliday[];
  let leaves: LeaveRequest[];
  let attendance: StaffAttendanceRecord[];
  let requireActiveAttendance: boolean;

  if (typeof dateOrOptions === 'string') {
    dateStr = dateOrOptions;
    staffId = Number(staffIdArg || 0);
    holidays = holidaysArg;
    leaves = leavesArg;
    attendance = attendanceArg;
    requireActiveAttendance = requireActiveAttendanceArg;
  } else {
    dateStr = dateOrOptions.dateStr;
    staffId = Number(dateOrOptions.staffId ?? dateOrOptions.specialistId ?? 0);
    holidays = dateOrOptions.holidays || [];
    leaves = dateOrOptions.leaves || [];
    attendance = dateOrOptions.attendance || dateOrOptions.attendanceRecords || [];
    requireActiveAttendance = dateOrOptions.requireActiveAttendance ?? true;
  }
  if (!dateStr) return 'Invalid date selected.';
  if (isSundayDate(dateStr)) return 'Centre is closed on Sundays.';
  if (NATIONAL_HOLIDAYS_DEFAULT.includes(dateStr)) return 'National Holiday — no slots available.';

  const staffHol = holidays.find((h) => h.holiday_date === dateStr);
  if (staffHol) return `Holiday: ${staffHol.holiday_name}`;

  const approvedLeave = leaves.find(
    (l) =>
      Number(l.staff_id) === staffId &&
      l.status === 'Approved' &&
      dateStr >= l.start_date &&
      dateStr <= l.end_date
  );
  if (approvedLeave) return `Specialist on approved ${approvedLeave.leave_type} leave.`;

  if (requireActiveAttendance) {
    const todayStr = new Date().toISOString().slice(0, 10);
    if (dateStr === todayStr) {
      const activeShift = attendance.find(
        (a) => Number(a.staff_id) === staffId && a.date === dateStr
      );
      if (!activeShift || !activeShift.clock_in) {
        return "Specialist hasn't marked attendance (Mark In Office under My Attendance to see same-day slots).";
      }
      if (activeShift.clock_out) {
        return "Specialist has completed their workday for today (End of Day logged).";
      }
      const st = String(activeShift.status || '').toLowerCase();
      const notes = String(activeShift.notes || '').toLowerCase();
      if (st.includes('out') || notes.includes('lunch') || notes.includes('out of office')) {
        return "Specialist is Out of Office on this date.";
      }
    }
  }

  return null;
}

export interface SlotGenerationContext {
  dateStr: string;
  staffId: number;
  departmentName: string;
  sessionDurationMins?: number;
  sessions: SessionAllocation[];
  extensions?: SessionExtensionRecord[];
  activities?: SchedulerActivityRecord[];
  holidays?: StaffHoliday[];
  leaves?: LeaveRequest[];
  attendance?: StaffAttendanceRecord[];
  overrideSameDayCutoff?: boolean;
  requireActiveAttendance?: boolean;
  now?: Date;
}

/**
 * Generates candidate time slots from 09:00 AM - 09:00 PM enforcing:
 * - Dept duration + buffer gap (5m Physio, 10m others)
 * - Existing non-cancelled bookings + session extensions + scheduler activities
 * - Same-day 41-minute booking deadline unless `overrideSameDayCutoff` is enabled
 */
export function generateAvailableSlots(ctx: SlotGenerationContext): {
  dateBlockedReason: string | null;
  slots: TimeSlotCandidate[];
} {
  const dateBlockedReason = checkDateBlockingReasons(
    ctx.dateStr,
    ctx.staffId,
    ctx.holidays || [],
    ctx.leaves || [],
    ctx.attendance || [],
    Boolean(ctx.requireActiveAttendance)
  );
  if (dateBlockedReason) {
    return { dateBlockedReason, slots: [] };
  }

  const duration =
    ctx.sessionDurationMins || deptSessionDefaultDurationMinutes(ctx.departmentName);
  const buffer = getBookingBufferMinutesForDepartment(ctx.departmentName);
  const step = duration + buffer;

  const now = ctx.now || new Date();
  const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(
    now.getDate()
  ).padStart(2, '0')}`;
  const isToday = ctx.dateStr === todayStr;
  const nowMins = now.getHours() * 60 + now.getMinutes();

  // Build busy intervals [start, end + buffer]
  const busyIntervals: { start: number; end: number; reason: string }[] = [];

  for (const s of ctx.sessions) {
    if (s.scheduled_date !== ctx.dateStr) continue;
    if (Number(s.staff_id) !== Number(ctx.staffId)) continue;
    if (s.status === 'cancelled') continue;
    const sStart = parseTimeToMinutes(s.scheduled_time);
    if (sStart < 0) continue;
    const sDur = deptSessionDefaultDurationMinutes(s.department_name || ctx.departmentName);
    const sBuf = getBookingBufferMinutesForDepartment(s.department_name || ctx.departmentName);
    busyIntervals.push({
      start: sStart,
      end: sStart + sDur + sBuf,
      reason: `Booked (${s.athlete_name})`
    });
  }

  for (const ext of ctx.extensions || []) {
    if (Number(ext.staff_id) !== Number(ctx.staffId) || !ext.active_block) continue;
    if (!ext.extended_start.startsWith(ctx.dateStr)) continue;
    const st = parseTimeToMinutes(ext.extended_start.slice(11, 16));
    const en = parseTimeToMinutes(ext.extended_end.slice(11, 16));
    if (st >= 0 && en > st) {
      busyIntervals.push({ start: st, end: en + buffer, reason: 'Extended session block' });
    }
  }

  for (const act of ctx.activities || []) {
    if (Number(act.staff_id) !== Number(ctx.staffId) || act.activity_date !== ctx.dateStr) continue;
    const st = parseTimeToMinutes(act.start_time);
    const en = parseTimeToMinutes(act.end_time);
    if (st >= 0 && en > st) {
      busyIntervals.push({ start: st, end: en, reason: `${act.activity_type}: ${act.title}` });
    }
  }

  const slots: TimeSlotCandidate[] = [];
  for (
    let start = SCHEDULING_CONSTANTS.WORKDAY_START_MINS;
    start + duration <= SCHEDULING_CONSTANTS.WORKDAY_END_MINS;
    start += step
  ) {
    const end = start + duration;
    let available = true;
    let blockedReason: string | undefined;

    if (
      isToday &&
      !ctx.overrideSameDayCutoff &&
      start - nowMins < SCHEDULING_CONSTANTS.BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START
    ) {
      available = false;
      blockedReason = `Closed (< ${SCHEDULING_CONSTANTS.BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START}m cutoff)`;
    }

    if (available) {
      const collision = busyIntervals.find((b) => start < b.end && end + buffer > b.start);
      if (collision) {
        available = false;
        blockedReason = collision.reason;
      }
    }

    slots.push({
      time24: formatMinutesTo24h(start),
      label: formatMinutesTo12h(start),
      startMins: start,
      endMins: end,
      available,
      blockedReason
    });
  }

  return { dateBlockedReason: null, slots };
}

export function validateSlotBooking(
  ctx: SlotGenerationContext,
  requestedTime: string
): { ok: boolean; message?: string } {
  const reqMins = parseTimeToMinutes(requestedTime);
  if (reqMins < 0) return { ok: false, message: 'Invalid appointment time format.' };

  const { dateBlockedReason, slots } = generateAvailableSlots(ctx);
  if (dateBlockedReason) return { ok: false, message: dateBlockedReason };

  const duration =
    ctx.sessionDurationMins || deptSessionDefaultDurationMinutes(ctx.departmentName);
  const buffer = getBookingBufferMinutesForDepartment(ctx.departmentName);
  const reqEnd = reqMins + duration;

  if (
    reqMins < SCHEDULING_CONSTANTS.WORKDAY_START_MINS ||
    reqEnd > SCHEDULING_CONSTANTS.WORKDAY_END_MINS
  ) {
    return { ok: false, message: 'Slot must be within clinic hours (09:00 AM – 09:00 PM).' };
  }

  const now = ctx.now || new Date();
  const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(
    now.getDate()
  ).padStart(2, '0')}`;
  if (ctx.dateStr === todayStr && !ctx.overrideSameDayCutoff) {
    const nowMins = now.getHours() * 60 + now.getMinutes();
    if (reqMins - nowMins < SCHEDULING_CONSTANTS.BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START) {
      return {
        ok: false,
        message: `Same-day booking cutoff (${SCHEDULING_CONSTANTS.BOOKING_SAME_DAY_DEADLINE_MINS_BEFORE_START} mins before start) has passed. HOD override is required.`
      };
    }
  }

  // Also check custom time collisions directly (in case custom time does not land on exact slot step)
  const matchingBusy = ctx.sessions.find((s) => {
    if (s.scheduled_date !== ctx.dateStr || Number(s.staff_id) !== Number(ctx.staffId) || s.status === 'cancelled') {
      return false;
    }
    const sStart = parseTimeToMinutes(s.scheduled_time);
    const sDur = deptSessionDefaultDurationMinutes(s.department_name || ctx.departmentName);
    const sBuf = getBookingBufferMinutesForDepartment(s.department_name || ctx.departmentName);
    return reqMins < sStart + sDur + sBuf && reqEnd + buffer > sStart;
  });
  if (matchingBusy) {
    return {
      ok: false,
      message: `Conflicts with ${matchingBusy.athlete_name} (${matchingBusy.scheduled_time}) + ${buffer}m department buffer.`
    };
  }

  const slot = slots.find((sl) => sl.startMins === reqMins);
  if (slot && !slot.available) {
    return { ok: false, message: slot.blockedReason || 'Selected slot is unavailable.' };
  }

  return { ok: true };
}

/**
 * Legacy PHP `stop_specialist_session.php`: only permitted in the first 15 minutes from session start.
 */
export function canStopSession(
  scheduledDate: string,
  scheduledTime: string,
  status: string,
  now: Date = new Date()
): { allowed: boolean; reason?: string } {
  const norm = (status || '').toLowerCase();
  if (norm === 'completed' || norm === 'cancelled' || norm === 'stopped') {
    return { allowed: false, reason: 'Only allotted/scheduled sessions can be stopped.' };
  }
  const mins = parseTimeToMinutes(scheduledTime);
  if (!scheduledDate || mins < 0) return { allowed: false, reason: 'Missing session schedule.' };
  const start = new Date(`${scheduledDate}T${formatMinutesTo24h(mins)}:00`);
  const diffMins = (now.getTime() - start.getTime()) / 60000;
  if (diffMins < 0) {
    return { allowed: false, reason: 'Session has not started yet.' };
  }
  if (diffMins > SCHEDULING_CONSTANTS.STOP_SESSION_WINDOW_MINS) {
    return {
      allowed: false,
      reason: `Stop Session is only allowed within the first ${SCHEDULING_CONSTANTS.STOP_SESSION_WINDOW_MINS} minutes from start.`
    };
  }
  return { allowed: true };
}

/**
 * Legacy PHP `scheduling_buffer_rules.php`: cancellation requires 120 mins lead time.
 */
export function canCancelSession(
  scheduledDate: string,
  scheduledTime: string,
  now: Date = new Date()
): { allowed: boolean; reason?: string } {
  const mins = parseTimeToMinutes(scheduledTime);
  if (!scheduledDate || mins < 0) return { allowed: false, reason: 'Invalid session time.' };
  const start = new Date(`${scheduledDate}T${formatMinutesTo24h(mins)}:00`);
  const leadMins = (start.getTime() - now.getTime()) / 60000;
  if (leadMins < SCHEDULING_CONSTANTS.CANCELLATION_CUTOFF_MINS_BEFORE_START) {
    return {
      allowed: false,
      reason: `Cancellation cutoff (${SCHEDULING_CONSTANTS.CANCELLATION_CUTOFF_MINS_BEFORE_START} mins before start) has passed.`
    };
  }
  return { allowed: true };
}

/**
 * Check if extending the current session overlaps with the specialist's next scheduled session.
 */
export function canExtendSession(
  currentSession: SessionAllocation,
  extensionMinutes: number,
  allSessions: SessionAllocation[]
): { allowed: boolean; reason?: string } {
  const curStart = parseTimeToMinutes(currentSession.scheduled_time);
  if (curStart < 0) return { allowed: false, reason: 'Invalid start time.' };
  const curDur = deptSessionDefaultDurationMinutes(currentSession.department_name);
  const newEnd = curStart + curDur + extensionMinutes;
  const buf = getBookingBufferMinutesForDepartment(currentSession.department_name);

  const nextCollision = allSessions.find((other) => {
    if (other.id === currentSession.id) return false;
    if (other.scheduled_date !== currentSession.scheduled_date) return false;
    if (Number(other.staff_id) !== Number(currentSession.staff_id)) return false;
    if (other.status === 'cancelled') return false;
    const otherStart = parseTimeToMinutes(other.scheduled_time);
    return otherStart >= curStart && newEnd + buf > otherStart;
  });

  if (nextCollision) {
    return {
      allowed: false,
      reason: `Extension overlaps next patient (${nextCollision.athlete_name} at ${nextCollision.scheduled_time}).`
    };
  }
  return { allowed: true };
}


const pad2 = (n: number) => String(n).padStart(2, '0');
function minutesToLocalDateTime(date: string, minutes: number): string {
  // Times are clinic-local wall clock values, stored without a zone (legacy DATETIME).
  const dayOffset = Math.floor(minutes / 1440);
  const m = ((minutes % 1440) + 1440) % 1440;
  let d = date;
  if (dayOffset !== 0) {
    const base = new Date(`${date}T00:00:00Z`);
    base.setUTCDate(base.getUTCDate() + dayOffset);
    d = base.toISOString().slice(0, 10);
  }
  return `${d}T${pad2(Math.floor(m / 60))}:${pad2(m % 60)}:00`;
}
function localDateTimeToMinutes(value: string | undefined | null, date: string): number {
  const v = String(value || '');
  if (!v.startsWith(date)) return -1;
  return parseTimeToMinutes(v.slice(11, 16));
}

/**
 * Build a session extension exactly like legacy extend_specialist_session.php:
 *   - the extension starts where the session currently ends: the latest pending/approved active extension of
 *     the same session (same registration, staff and original start), or the session's own end;
 *   - it lasts `incrementMinutes`;
 *   - it must not run into the specialist's next booking (plus the department's buffer);
 *   - it is created as 'pending' until the athlete confirms it (respond_session_extension.php).
 */
export function buildSessionExtension(
  session: SessionAllocation,
  incrementMinutes: number,
  existingExtensions: SessionExtensionRecord[],
  allSessions: SessionAllocation[],
  now: Date = new Date()
): { ok: true; record: SessionExtensionRecord } | { ok: false; reason: string } {
  const date = String(session.scheduled_date || '').slice(0, 10);
  const start = parseTimeToMinutes(session.scheduled_time);
  if (!date || start < 0) return { ok: false, reason: 'Invalid session start time.' };
  if (!(incrementMinutes > 0)) return { ok: false, reason: 'Invalid extension length.' };

  const sessionEnd = start + deptSessionDefaultDurationMinutes(session.department_name);
  const originalStart = minutesToLocalDateTime(date, start);
  let currentEnd = sessionEnd;
  for (const ext of existingExtensions) {
    if (Number(ext.registration_id) !== Number(session.registration_id)) continue;
    if (Number(ext.staff_id) !== Number(session.staff_id)) continue;
    if (String(ext.original_start || '').slice(0, 16) !== originalStart.slice(0, 16)) continue;
    const status = String(ext.extension_status || 'pending').toLowerCase();
    if (status !== 'pending' && status !== 'approved') continue;
    if (ext.active_block === false) continue;
    const end = localDateTimeToMinutes(ext.extended_end, date);
    if (end > currentEnd) currentEnd = end;
  }
  const extendedEnd = currentEnd + incrementMinutes;

  const buf = getBookingBufferMinutesForDepartment(session.department_name);
  const collision = allSessions.find((other) => {
    if (other.id === session.id) return false;
    if (String(other.scheduled_date || '').slice(0, 10) !== date) return false;
    if (Number(other.staff_id) !== Number(session.staff_id)) return false;
    if (String(other.status || '').toLowerCase() === 'cancelled') return false;
    const otherStart = parseTimeToMinutes(other.scheduled_time);
    return otherStart >= start && otherStart < extendedEnd + buf;
  });
  if (collision) {
    return {
      ok: false,
      reason: `Cannot extend: next appointment overlaps this extension (${collision.athlete_name || 'booking'} at ${collision.scheduled_time}).`,
    };
  }

  return {
    ok: true,
    record: {
      id: now.getTime(),
      registration_id: Number(session.registration_id),
      staff_id: Number(session.staff_id),
      original_start: originalStart,
      original_end: minutesToLocalDateTime(date, currentEnd),
      extended_start: minutesToLocalDateTime(date, currentEnd),
      extended_end: minutesToLocalDateTime(date, extendedEnd),
      department_name: session.department_name,
      extension_status: 'pending',
      active_block: true,
      created_at: now.toISOString(),
    },
  };
}
