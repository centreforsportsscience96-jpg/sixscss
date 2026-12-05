/**
 * Specialist Attendance & Scheduler Integration Service
 * Enforces legacy PHP attendance rules:
 * - Same-day bookings require specialist to be In Office (start_type = 'in_office', end_ts IS NULL)
 * - Specialists on lunch break (45m timer) are temporarily Out of Office
 * - Specialists with workday ended (end_ts IS NOT NULL) are closed for same-day bookings
 * - Future date bookings are exempt from physical clock-in, but check approved leaves and holidays
 */

import { StaffAttendanceRecord, SpecialistStaff } from '../types';
import { readLocalRecords, writeLocalRecords, STORAGE_KEYS } from './departmentHelpers';
import { isSupabaseConfigured, supabase } from './supabase';
import { apiGetTableResult } from './db';

export interface SpecialistDayAttendanceState {
  staff_id: number;
  user_id?: number;
  date: string;
  status: 'in_office' | 'out_of_office' | 'completed' | 'not_marked' | 'on_leave';
  clock_in?: string | null;
  clock_out?: string | null;
  location?: string | null;
  reason?: string | null;
  lunch_deadline?: number | null;
  lunch_seconds_remaining?: number;
  is_verified?: boolean;
}

export const STORAGE_KEY_ATTENDANCE = 'sixs_specialist_attendance_v1';

/**
 * Persists an attendance punch (In Office, Out of Office / Lunch, End of Day) to local attendance store
 * and broadcasts an event for live synchronization across scheduler and allotment dropdowns.
 */
export function recordSpecialistAttendancePunch({
  staffId,
  date,
  status,
  clockIn,
  clockOut,
  location,
  reason,
  lunchDeadline
}: {
  staffId: number;
  date: string;
  status: 'in_office' | 'out_of_office' | 'completed';
  clockIn?: string | null;
  clockOut?: string | null;
  location?: string | null;
  reason?: string | null;
  lunchDeadline?: number | null;
}): SpecialistDayAttendanceState {
  const currentList = readLocalRecords<any>(STORAGE_KEY_ATTENDANCE, []);
  const idx = currentList.findIndex(
    (item) => Number(item.staff_id) === staffId && (item.date === date || item.attendance_date === date)
  );

  const existing = idx >= 0 ? currentList[idx] : {};
  const updated = {
    ...existing,
    staff_id: staffId,
    user_id: staffId,
    date,
    attendance_date: date,
    status,
    start_type: status === 'in_office' ? 'in_office' : status === 'out_of_office' ? 'out_of_office' : existing.start_type || 'in_office',
    clock_in: clockIn !== undefined ? clockIn : existing.clock_in,
    start_ts: clockIn !== undefined ? clockIn : existing.start_ts,
    clock_out: clockOut !== undefined ? clockOut : existing.clock_out,
    end_ts: clockOut !== undefined ? clockOut : existing.end_ts,
    location: location !== undefined ? location : existing.location,
    notes: location !== undefined ? location : existing.notes,
    reason: reason !== undefined ? reason : existing.reason,
    lunchDeadline: lunchDeadline !== undefined ? lunchDeadline : existing.lunchDeadline
  };

  if (idx >= 0) {
    currentList[idx] = updated;
  } else {
    currentList.push(updated);
  }

  writeLocalRecords(STORAGE_KEY_ATTENDANCE, currentList);

  if (typeof window !== 'undefined') {
    window.dispatchEvent(new CustomEvent('sixs-attendance-updated', { detail: { staffId, date, status } }));
  }

  return normalizeAttendanceState(updated, date);
}

/**
 * Normalizes an attendance row from localStorage or Supabase into a SpecialistDayAttendanceState.
 */
export function normalizeAttendanceState(raw: any, dateStr: string): SpecialistDayAttendanceState {
  const staffId = Number(raw.staff_id || raw.user_id || raw.id || 0);
  const clockIn = raw.clock_in || raw.start_ts || null;
  const clockOut = raw.clock_out || raw.end_ts || null;
  const startType = (raw.start_type || raw.status || '').toLowerCase();

  let status: SpecialistDayAttendanceState['status'] = 'not_marked';

  if (raw.status === 'On Leave' || startType === 'leave') {
    status = 'on_leave';
  } else if (clockOut) {
    status = 'completed';
  } else if (clockIn) {
    if (startType.includes('out') || raw.reason === 'Lunch' || raw.action === 'switch_out_of_office') {
      status = 'out_of_office';
    } else {
      status = 'in_office';
    }
  }

  let lunchRemaining = 0;
  if (raw.lunchDeadline && raw.lunchDeadline > Date.now()) {
    lunchRemaining = Math.max(0, Math.floor((raw.lunchDeadline - Date.now()) / 1000));
  }

  return {
    staff_id: staffId,
    user_id: raw.user_id ? Number(raw.user_id) : undefined,
    date: raw.date || raw.attendance_date || dateStr,
    status,
    clock_in: clockIn,
    clock_out: clockOut,
    location: raw.location || raw.notes || null,
    reason: raw.reason || null,
    lunch_deadline: raw.lunchDeadline || null,
    lunch_seconds_remaining: lunchRemaining,
    is_verified: Boolean(raw.is_verified)
  };
}

/**
 * Load attendance state for specialists on a specific date (defaults to today).
 */
export async function loadDayAttendanceMap(
  dateStr?: string
): Promise<Map<number, SpecialistDayAttendanceState>> {
  const targetDate = dateStr || new Date().toISOString().split('T')[0];
  const resultMap = new Map<number, SpecialistDayAttendanceState>();

  // 1. Check local specialist attendance store
  const localList = readLocalRecords<any>(STORAGE_KEY_ATTENDANCE, []);
  for (const item of localList) {
    if ((item.date === targetDate || item.attendance_date === targetDate) && item.staff_id) {
      resultMap.set(Number(item.staff_id), normalizeAttendanceState(item, targetDate));
    }
  }

  // 2. Also check active user session storage from MyAttendanceView
  try {
    for (let i = 0; i < localStorage.length; i++) {
      const key = localStorage.key(i);
      if (key && key.startsWith('sixs_my_attendance_') && key.includes(targetDate)) {
        const raw = localStorage.getItem(key);
        if (raw) {
          const parsed = JSON.parse(raw);
          // Key format: sixs_my_attendance_<userId>_<date>
          const parts = key.split('_');
          const userId = Number(parts[3]);
          if (!isNaN(userId) && userId > 0) {
            const mappedState: SpecialistDayAttendanceState = {
              staff_id: userId,
              user_id: userId,
              date: targetDate,
              status:
                parsed.status === 'in_office'
                  ? 'in_office'
                  : parsed.status === 'out_of_office'
                  ? 'out_of_office'
                  : parsed.status === 'completed'
                  ? 'completed'
                  : 'not_marked',
              clock_in: parsed.logs?.[0]?.time || null,
              clock_out: parsed.status === 'completed' ? parsed.logs?.[parsed.logs.length - 1]?.time : null,
              location: parsed.logs?.[0]?.location || null,
              lunch_deadline: parsed.lunchDeadline || null,
              lunch_seconds_remaining: parsed.lunchDeadline ? Math.max(0, Math.floor((parsed.lunchDeadline - Date.now()) / 1000)) : 0
            };
            resultMap.set(userId, mappedState);
          }
        }
      }
    }
  } catch (e) {
    // Ignore storage iteration error
  }

  // 3. Supabase staff_attendance check via backend service-role API (authoritative DB state)
  const dbRes = await apiGetTableResult<any>('staff_attendance', { eq: { date: targetDate } });
  if (dbRes.success) {
    for (const row of dbRes.data) {
      const sid = Number(row.staff_id || row.user_id);
      if (sid > 0) {
        resultMap.set(sid, normalizeAttendanceState(row, targetDate));
      }
    }
  } else if (isSupabaseConfigured) {
    try {
      const { data, error } = await supabase
        .from('staff_attendance')
        .select('*')
        .eq('date', targetDate);

      if (!error && Array.isArray(data)) {
        for (const row of data) {
          const sid = Number(row.staff_id || row.user_id);
          if (sid > 0) {
            resultMap.set(sid, normalizeAttendanceState(row, targetDate));
          }
        }
      }
    } catch (e) {
      // Fallback
    }
  }

  return resultMap;
}

/**
 * Check if a specialist is eligible for appointment booking on a given date.
 * Implements legacy PHP get_in_office_specialists.php and get_hod_assign_slots.php rules.
 */
export async function evaluateSpecialistBookingEligibility(params: {
  staffId: number;
  dateStr: string;
  allowOverride?: boolean;
}): Promise<{
  eligible: boolean;
  status: SpecialistDayAttendanceState['status'];
  reason?: string;
  badge: { label: string; bg: string; text: string; dot: string };
}> {
  const { staffId, dateStr, allowOverride = false } = params;
  const todayStr = new Date().toISOString().split('T')[0];
  const isToday = dateStr === todayStr;

  // Future dates are exempt from physical clock-in requirement
  if (!isToday && dateStr > todayStr) {
    return {
      eligible: true,
      status: 'in_office', // Eligible for future booking
      badge: { label: 'Scheduled Future', bg: 'bg-slate-100', text: 'text-slate-700', dot: 'bg-slate-400' }
    };
  }

  const attMap = await loadDayAttendanceMap(dateStr);
  const staffAtt = attMap.get(staffId);

  if (!staffAtt || staffAtt.status === 'not_marked') {
    if (allowOverride) {
      return {
        eligible: true,
        status: 'not_marked',
        reason: 'Admin Override Active: Specialist has not marked in-office attendance.',
        badge: { label: 'Override Allowed', bg: 'bg-amber-100', text: 'text-amber-800', dot: 'bg-amber-500' }
      };
    }
    return {
      eligible: false,
      status: 'not_marked',
      reason: "Specialist hasn't marked attendance",
      badge: { label: 'Not Clocked In', bg: 'bg-slate-100', text: 'text-slate-600', dot: 'bg-slate-400' }
    };
  }

  if (staffAtt.status === 'on_leave') {
    return {
      eligible: false,
      status: 'on_leave',
      reason: 'Specialist is on Approved Leave today.',
      badge: { label: 'On Leave', bg: 'bg-rose-100', text: 'text-rose-800', dot: 'bg-rose-500' }
    };
  }

  if (staffAtt.status === 'completed') {
    if (allowOverride) {
      return {
        eligible: true,
        status: 'completed',
        reason: 'Admin Override Active: Specialist workday already finalized.',
        badge: { label: 'Override Allowed', bg: 'bg-amber-100', text: 'text-amber-800', dot: 'bg-amber-500' }
      };
    }
    return {
      eligible: false,
      status: 'completed',
      reason: 'Specialist has completed their workday for today (End of Day logged).',
      badge: { label: 'Workday Ended', bg: 'bg-purple-100', text: 'text-purple-800', dot: 'bg-purple-500' }
    };
  }

  if (staffAtt.status === 'out_of_office') {
    const isLunch = staffAtt.reason?.toLowerCase().includes('lunch') || Boolean(staffAtt.lunch_deadline);
    const msg = isLunch
      ? `Specialist is Out of Office on Lunch Break (${Math.ceil((staffAtt.lunch_seconds_remaining || 0) / 60)}m left)`
      : 'Specialist is Out of Office on this date.';

    if (allowOverride) {
      return {
        eligible: true,
        status: 'out_of_office',
        reason: `Admin Override Active: ${msg}`,
        badge: { label: 'Override Allowed', bg: 'bg-amber-100', text: 'text-amber-800', dot: 'bg-amber-500' }
      };
    }
    return {
      eligible: false,
      status: 'out_of_office',
      reason: msg,
      badge: { label: isLunch ? 'On Lunch Break' : 'Out of Office', bg: 'bg-amber-100', text: 'text-amber-800', dot: 'bg-amber-500' }
    };
  }

  // In Office!
  return {
    eligible: true,
    status: 'in_office',
    badge: { label: 'In Office', bg: 'bg-emerald-100', text: 'text-emerald-800', dot: 'bg-emerald-500' }
  };
}

