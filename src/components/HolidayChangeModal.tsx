import React, { useState } from 'react';
import { closedDayLabel, localToday } from '../lib/closedDays';
import { ErrorNote, plainButton, Shell, showDate } from './AppointmentChangeModals';

interface HolidayChangeModalProps {
  holiday: { holiday_date: string; holiday_name: string };
  /** Given when the holiday moves to another date; otherwise it is deleted */
  newDate?: string;
  /** Makes the change and returns an error message, or null when it worked */
  onConfirm: () => Promise<string | null>;
  onClose: () => void;
}

/** Asked before a holiday's date is freed, because people can then book on it. */
export const HolidayChangeModal: React.FC<HolidayChangeModalProps> = ({ holiday, newDate, onConfirm, onClose }) => {
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const name = holiday.holiday_name || 'Declared Holiday';
  const stillClosed = closedDayLabel(holiday.holiday_date);
  const isPast = holiday.holiday_date < localToday();

  const handleConfirm = async () => {
    setBusy(true);
    setError(null);
    const message = await onConfirm();
    setBusy(false);
    if (message) setError(message);
    else onClose();
  };

  return (
    <Shell title={newDate ? 'Move this holiday?' : 'Delete this holiday?'} onClose={onClose} busy={busy}>
      <div className="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
        <p className="text-sm font-bold text-slate-900">{name}</p>
        <p className="mt-0.5">
          {showDate(holiday.holiday_date)}
          {newDate && <> → <strong className="text-slate-900">{showDate(newDate)}</strong></>}
        </p>
      </div>
      <ul className="list-disc space-y-1 pl-5 text-xs text-slate-700">
        {!isPast && !stillClosed && <li>People will be able to book appointments on {showDate(holiday.holiday_date)}.</li>}
        {!isPast && stillClosed && <li>{showDate(holiday.holiday_date)} stays closed for bookings ({stillClosed}).</li>}
        <li>Attendance for {showDate(holiday.holiday_date)} will no longer show as a holiday.</li>
        {newDate && <li>No one can book on {showDate(newDate)}.</li>}
      </ul>
      <ErrorNote message={error} />
      <div className="flex justify-end gap-2">
        <button type="button" autoFocus disabled={busy} onClick={onClose} className={plainButton}>Keep holiday</button>
        <button type="button" disabled={busy} onClick={() => void handleConfirm()} className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white disabled:opacity-50">
          {busy ? 'Saving…' : newDate ? 'Yes, move holiday' : 'Yes, delete holiday'}
        </button>
      </div>
    </Shell>
  );
};
