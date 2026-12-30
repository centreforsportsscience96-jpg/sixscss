import React, { useState } from 'react';
import { LeaveRow, leaveStatus, leaveTypeLabel, withdrawLeave } from '../lib/leaveRequests';
import { ErrorNote, inputClass, plainButton, Shell, showDate } from './AppointmentChangeModals';

interface WithdrawLeaveModalProps {
  leave: LeaveRow;
  onClose: () => void;
  onDone: () => void;
}

export const WithdrawLeaveModal: React.FC<WithdrawLeaveModalProps> = ({ leave, onClose, onDone }) => {
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const start = String(leave.start_date || '');
  const end = String(leave.end_date || '');

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy || reason.trim().length < 3) return;
    setBusy(true);
    setError(null);
    const message = await withdrawLeave(leave.id, reason.trim());
    setBusy(false);
    if (message) setError(message);
    else {
      onDone();
      onClose();
    }
  };

  return (
    <Shell title="Withdraw this leave request?" onClose={onClose} busy={busy}>
      <form onSubmit={handleSubmit} className="space-y-4">
        <div className="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
          <p className="text-sm font-bold text-slate-900">{leave.staff_name || 'Name not saved'}</p>
          <p className="mt-0.5">
            {leaveTypeLabel(leave)}, {showDate(start)}{end && end !== start ? ` to ${showDate(end)}` : ''}
          </p>
        </div>
        <p className="text-xs text-slate-600">
          {leaveStatus(leave) === 'approved' && 'This leave is already approved. People can book this person on these dates again. '}
          The days go back to their balance, and they are told with your reason. This cannot be undone.
        </p>
        <label className="block text-xs font-bold text-slate-700">
          Reason
          <input type="text" autoFocus value={reason} maxLength={300} onChange={(e) => setReason(e.target.value)} placeholder="For example: wrong date" className={inputClass} />
        </label>
        <ErrorNote message={error} />
        <div className="flex justify-end gap-2">
          <button type="button" disabled={busy} onClick={onClose} className={plainButton}>Keep request</button>
          <button type="submit" disabled={busy || reason.trim().length < 3} className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white disabled:opacity-50">
            {busy ? 'Withdrawing…' : 'Withdraw request'}
          </button>
        </div>
      </form>
    </Shell>
  );
};
