/**
 * The closed-day rule: no bookings on Sundays or holidays, unless IT Support has opened that date.
 * The database enforces the same rule (public.app_closed_day_reason); this copy lets the screens explain it first.
 */
export interface BookingOpenDay {
  id: number;
  open_date: string;
  reason: string;
  opened_by_name?: string | null;
  opened_at?: string | null;
  closed_by_name?: string | null;
  closed_at?: string | null;
}

type HolidayLike = { holiday_date: string; holiday_name?: string | null };

/** Holidays on the same date every year, closed even when nobody has declared them. */
const YEARLY_HOLIDAYS: Record<string, string> = {
  '01-26': 'Republic Day',
  '08-15': 'Independence Day',
  '10-02': 'Gandhi Jayanti',
  '12-25': 'Christmas',
};

const day = (value: unknown): string => String(value ?? '').slice(0, 10);

export function isSundayDate(dateStr: string): boolean {
  const dt = new Date(`${dateStr}T00:00:00`);
  return !Number.isNaN(dt.getTime()) && dt.getDay() === 0;
}

/** Today in the browser's own time zone (toISOString would still give yesterday before 5:30 AM in India). */
export function localToday(now = new Date()): string {
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
}

export function openDatesFrom(rows: BookingOpenDay[]): string[] {
  return rows.filter((r) => !r.closed_at).map((r) => day(r.open_date));
}

/** Why the date is closed ("Sunday" or the holiday's name), or null when it can be booked. */
export function closedDayLabel(dateStr: string, holidays: HolidayLike[] = [], openDates: string[] = []): string | null {
  if (!dateStr || openDates.includes(dateStr)) return null;
  const declared = holidays.find((h) => day(h.holiday_date) === dateStr);
  if (declared) return String(declared.holiday_name || '').trim() || 'Holiday';
  return YEARLY_HOLIDAYS[dateStr.slice(5)] || (isSundayDate(dateStr) ? 'Sunday' : null);
}

export function closedDayMessage(label: string): string {
  return `The centre is closed on this day (${label}). IT Support can open it for bookings.`;
}
