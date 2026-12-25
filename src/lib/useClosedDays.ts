import { useCallback, useEffect, useState } from 'react';
import { StaffHoliday } from '../types';
import { BookingOpenDay, closedDayLabel, closedDayMessage, openDatesFrom } from './closedDays';
import { apiGetTableResult } from './db';
import { isSupabaseConfigured, supabase } from './supabase';

interface ClosedDays {
  holidays: StaffHoliday[];
  openDays: BookingOpenDay[];
  openDates: string[];
}

const NONE: ClosedDays = { holidays: [], openDays: [], openDates: [] };

export async function loadClosedDays(): Promise<ClosedDays & { failed: boolean }> {
  const [holidays, open] = await Promise.all([
    apiGetTableResult<StaffHoliday>('staff_holidays', { orderBy: 'holiday_date', ascending: true }),
    apiGetTableResult<BookingOpenDay>('booking_open_days', { orderBy: 'open_date', ascending: false }),
  ]);
  // If the opened dates cannot be read, those days simply stay closed
  const openDays = open.success ? open.data : [];
  return {
    holidays: holidays.success ? holidays.data : [],
    openDays,
    openDates: openDatesFrom(openDays),
    failed: isSupabaseConfigured && !holidays.success,
  };
}

/** Fresh check just before saving a booking. Returns the message to show, or null when the day is open. */
export async function closedDayError(dateStr: string): Promise<string | null> {
  const days = await loadClosedDays();
  if (days.failed) return 'The holiday list could not be checked. Please try again.';
  const label = closedDayLabel(dateStr, days.holidays, days.openDates);
  return label ? closedDayMessage(label) : null;
}

/** Holidays and opened dates for booking screens. */
export function useClosedDays() {
  const [days, setDays] = useState<ClosedDays>(NONE);

  const reload = useCallback(async () => {
    const { failed, ...next } = await loadClosedDays();
    if (!failed) setDays(next);
  }, []);

  useEffect(() => {
    void reload();
  }, [reload]);

  const closedMessage = useCallback(
    (dateStr: string): string | null => {
      const label = closedDayLabel(dateStr, days.holidays, days.openDates);
      return label ? closedDayMessage(label) : null;
    },
    [days]
  );

  return { ...days, closedMessage, reload };
}

async function callDayFunction(name: string, args: Record<string, string>): Promise<string | null> {
  const { error } = await supabase.rpc(name, args);
  if (!error) return null;
  return error.code === 'PGRST202'
    ? 'The database is not updated yet. Run 20261225000100_closed_days.sql first.'
    : error.message;
}

/** Both return an error message, or null when saved. The database accepts them from IT Support only. */
export const openBookingDay = (date: string, reason: string) =>
  callDayFunction('app_open_booking_day', { p_date: date, p_reason: reason });
export const closeBookingDay = (date: string) => callDayFunction('app_close_booking_day', { p_date: date });
