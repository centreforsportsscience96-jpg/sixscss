import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { SessionAllocation } from '../types';
import { closedDayLabel, localToday } from '../lib/closedDays';
import { apiGetTableResult } from '../lib/db';
import { hydrateSessionAllocations } from '../lib/sessionHydration';
import { closeBookingDay, openBookingDay, useClosedDays } from '../lib/useClosedDays';

interface BookingDaysPanelProps {
  /** Only IT Support may open or close a day; the database checks this too. */
  canOpen: boolean;
  /** Changes whenever the declared holidays change, so the panel reads them again */
  refreshKey: number;
}

const FINISHED = ['cancelled', 'canceled', 'completed'];

const showDate = (date: string) =>
  new Date(`${date.slice(0, 10)}T00:00:00`).toLocaleDateString('en-GB', {
    weekday: 'short', day: '2-digit', month: 'short', year: 'numeric',
  });
const showTime = (stamp?: string | null) =>
  stamp ? new Date(stamp).toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';

export const BookingDaysPanel: React.FC<BookingDaysPanelProps> = ({ canOpen, refreshKey }) => {
  const { holidays, openDays, openDates, reload } = useClosedDays();
  const [sessions, setSessions] = useState<SessionAllocation[]>([]);
  const [date, setDate] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ ok: boolean; text: string } | null>(null);
  const today = localToday();

  const loadSessions = useCallback(async () => {
    const [sess, registrations, staff, departments] = await Promise.all([
      apiGetTableResult<any>('session_allocations', { orderBy: 'scheduled_date', ascending: true }),
      apiGetTableResult<any>('registrations'),
      apiGetTableResult<any>('staff'),
      apiGetTableResult<any>('departments'),
    ]);
    if (!sess.success) return;
    setSessions(
      hydrateSessionAllocations(sess.data, {
        registrations: registrations.data,
        staff: staff.data,
        departments: departments.data,
      })
    );
  }, []);

  useEffect(() => {
    void reload();
    void loadSessions();
  }, [reload, loadSessions, refreshKey]);

  const affected = useMemo(
    () =>
      sessions
        .filter((s) => s.scheduled_date >= today && !FINISHED.includes(String(s.status || '').toLowerCase()))
        .map((s) => ({ session: s, label: closedDayLabel(s.scheduled_date, holidays, openDates) }))
        .filter((row) => row.label),
    [sessions, holidays, openDates, today]
  );

  const upcomingOpen = openDays.filter((d) => !d.closed_at && String(d.open_date).slice(0, 10) >= today);
  const history = openDays.filter((d) => !upcomingOpen.includes(d)).slice(0, 10);
  const label = date ? closedDayLabel(date, holidays, openDates) : null;

  const run = async (action: () => Promise<string | null>, success: string) => {
    setBusy(true);
    setMessage(null);
    const error = await action();
    setMessage(error ? { ok: false, text: error } : { ok: true, text: success });
    await Promise.all([reload(), loadSessions()]);
    setBusy(false);
    return !error;
  };

  const handleOpen = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!date || !label || reason.trim().length < 3) return;
    const saved = await run(() => openBookingDay(date, reason.trim()), `${showDate(date)} is now open for bookings.`);
    if (saved) {
      setDate('');
      setReason('');
    }
  };

  return (
    <div className="border border-slate-200 rounded-xl overflow-hidden">
      <div className="px-4 py-3 bg-slate-50 border-b border-slate-200">
        <h4 className="text-sm font-black text-slate-700">Booking on closed days</h4>
        <p className="text-xs text-slate-500 mt-0.5">
          No one can book on Sundays or holidays. {canOpen ? 'You can open one date at a time.' : 'Only IT Support can open a date.'}
        </p>
      </div>

      <div className="p-4 space-y-5 bg-white">
        {message && (
          <p
            role="status"
            className={`rounded-lg border px-3 py-2 text-xs font-semibold ${
              message.ok ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-red-50 border-red-200 text-red-700'
            }`}
          >
            {message.text}
          </p>
        )}

        {canOpen && (
          <form onSubmit={handleOpen} className="space-y-2">
            <div className="flex flex-wrap items-end gap-3">
              <label className="text-xs font-semibold text-slate-600">
                Closed date
                <input
                  type="date"
                  min={today}
                  value={date}
                  onChange={(e) => setDate(e.target.value)}
                  className="mt-1 block px-3 py-2 text-xs border border-slate-200 rounded-lg text-slate-700 bg-white"
                />
              </label>
              <label className="flex-1 min-w-[200px] text-xs font-semibold text-slate-600">
                Reason
                <input
                  type="text"
                  value={reason}
                  maxLength={300}
                  onChange={(e) => setReason(e.target.value)}
                  placeholder="Why is the centre taking bookings on this day?"
                  className="mt-1 block w-full px-3 py-2 text-xs border border-slate-200 rounded-lg text-slate-700 bg-white"
                />
              </label>
              <button
                type="submit"
                disabled={busy || !label || reason.trim().length < 3}
                className="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed"
              >
                {busy ? 'Saving…' : 'Open this day for bookings'}
              </button>
            </div>
            {date && (
              <p className="text-xs text-slate-500">
                {label ? `${showDate(date)} is closed: ${label}.` : `${showDate(date)} is already open for bookings.`}
              </p>
            )}
          </form>
        )}

        <div>
          <h5 className="text-xs font-black text-slate-600 mb-2">Opened days</h5>
          {upcomingOpen.length === 0 ? (
            <p className="text-xs text-slate-500">No closed day is open for bookings.</p>
          ) : (
            <ul className="divide-y divide-slate-100">
              {upcomingOpen.map((d) => (
                <li key={d.id} className="py-2 flex flex-wrap items-center justify-between gap-3 text-xs">
                  <span className="text-slate-600">
                    <strong className="text-slate-800">{showDate(d.open_date)}</strong> · {d.reason} · opened by{' '}
                    {d.opened_by_name || 'IT Support'}, {showTime(d.opened_at)}
                  </span>
                  {canOpen && (
                    <button
                      type="button"
                      disabled={busy}
                      onClick={() =>
                        void run(
                          () => closeBookingDay(String(d.open_date).slice(0, 10)),
                          `${showDate(d.open_date)} is closed again. Appointments already booked on it are listed below.`
                        )
                      }
                      className="px-3 py-1.5 rounded-lg border border-red-200 bg-red-50 text-red-600 hover:bg-red-100 font-semibold transition disabled:opacity-50"
                    >
                      Close again
                    </button>
                  )}
                </li>
              ))}
            </ul>
          )}
        </div>

        <div>
          <h5 className="text-xs font-black text-slate-600 mb-2">Appointments on closed days ({affected.length})</h5>
          {affected.length === 0 ? (
            <p className="text-xs text-slate-500">None. No upcoming appointment falls on a closed day.</p>
          ) : (
            <>
              <p className="text-xs text-amber-700 mb-2">
                These were booked before the day was closed. They are not cancelled automatically: please contact the
                patients and move them.
              </p>
              <ul className="divide-y divide-slate-100 max-h-72 overflow-y-auto">
                {affected.map(({ session, label: why }) => (
                  <li key={session.id} className="py-2 text-xs text-slate-600">
                    <strong className="text-slate-800">{session.athlete_name}</strong> · {showDate(session.scheduled_date)},{' '}
                    {session.scheduled_time} · {session.specialist_name} · {session.department_name}{' '}
                    <span className="text-red-600 font-semibold">({why})</span>
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>

        {history.length > 0 && (
          <details className="text-xs text-slate-600">
            <summary className="cursor-pointer font-black">Earlier opened days</summary>
            <ul className="mt-2 divide-y divide-slate-100">
              {history.map((d) => (
                <li key={d.id} className="py-2">
                  <strong className="text-slate-800">{showDate(d.open_date)}</strong> · {d.reason} · opened by{' '}
                  {d.opened_by_name || 'IT Support'}, {showTime(d.opened_at)}
                  {d.closed_at ? ` · closed by ${d.closed_by_name || 'IT Support'}, ${showTime(d.closed_at)}` : ''}
                </li>
              ))}
            </ul>
          </details>
        )}
      </div>
    </div>
  );
};
