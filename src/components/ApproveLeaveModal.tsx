import React, { useState } from 'react';
import { LeaveAppointment } from '../lib/leaveRequests';
import { ErrorNote, plainButton, Shell, showDate } from './AppointmentChangeModals';

interface ApproveLeaveModalProps {
  name: string;
  /** null: they could not be checked */
  appointments: LeaveAppointment[] | null;
  /** Approves and returns an error message, or null when it worked */
  onConfirm: () => Promise<string | null>;
  onClose: () => void;
}

/** Shown before leave is approved for someone who still has patients booked on those days. */
export const ApproveLeaveModal: React.FC<ApproveLeaveModalProps> = ({ name, appointments, onConfirm, onClose }) => {
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const count = appointments?.length ?? 0;

  const handleApprove = async () => {
    setBusy(true);
    setError(null);
    const message = await onConfirm();
    setBusy(false);
    if (message) setError(message);
    else onClose();
  };

  return (
    <Shell title="Approve this leave?" onClose={onClose} busy={busy}>
      {appointments ? (
        <>
          <p className="text-sm font-bold text-slate-900">
            {name} has {count} appointment{count === 1 ? '' : 's'} on these dates.
          </p>
          <ul className="max-h-48 overflow-y-auto divide-y divide-slate-100 rounded-xl border border-slate-200 text-xs text-slate-700">
            {appointments.map((a) => (
              <li key={a.id} className="px-4 py-2">{showDate(a.scheduled_date)}, {a.scheduled_time}</li>
            ))}
          </ul>
          <p className="text-xs text-slate-600">
            Approving does not move or cancel them. Ask IT Support to change the specialist or cancel them in Booked Appointments.
          </p>
        </>
      ) : (
        <p className="text-xs text-slate-700">
          The appointments of {name} could not be checked. Some patients may be booked on these dates.
        </p>
      )}
      <ErrorNote message={error} />
      <div className="flex justify-end gap-2">
        <button type="button" autoFocus disabled={busy} onClick={onClose} className={plainButton}>Go back</button>
        <button type="button" disabled={busy} onClick={() => void handleApprove()} className="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-xs font-bold text-white disabled:opacity-50">
          {busy ? 'Approving…' : 'Approve anyway'}
        </button>
      </div>
    </Shell>
  );
};
