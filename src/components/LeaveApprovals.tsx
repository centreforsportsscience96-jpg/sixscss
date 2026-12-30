import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { AvailableLeave, loadAvailableLeave, loadUserLeaveBalances } from '../lib/attendanceRegistryService';
import { apiGetTableResult, apiInsertRecord } from '../lib/db';
import { countLeaveWorkingDays } from '../lib/leaveAccrual';
import {
  daysLeftAfter, decideLeave, LeaveAppointment, leaveDepartment, LeaveRow, leaveStatus, leaveTypeLabel, loadLeaveAppointments
} from '../lib/leaveRequests';
import { useOwnDepartment } from '../lib/useOwnDepartment';
import { LeaveList } from './AllLeaveRequests';
import { ErrorNote, inputClass, plainButton, Shell, showDate } from './AppointmentChangeModals';
import { ApproveLeaveModal } from './ApproveLeaveModal';
import { HandoverSelect } from './HandoverSelect';

const primaryButton = 'px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-xs font-bold text-white disabled:opacity-50';
const days = (n: number) => `${n} day${n === 1 ? '' : 's'}`;
const dateRange = (l: LeaveRow) =>
  `${showDate(String(l.start_date))}${l.end_date && l.end_date !== l.start_date ? ` to ${showDate(String(l.end_date))}` : ''}`;

/** Leave approvals for the Centre Head, Director and Super Admin, and their own applications. */
export const LeaveApprovals: React.FC = () => {
  const { user, role } = useAuth();
  const myId = String(user?.id || '');
  const canApprove = ['Centre Head', 'Director', 'Super Admin'].includes(role);
  const [applying, setApplying] = useState(false);
  const [leaves, setLeaves] = useState<LeaveRow[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);
  /** Days left of the asked type, by request */
  const [daysLeft, setDaysLeft] = useState<Record<number, number>>({});
  /** Leave that needs a second look, because patients are booked on those days */
  const [toApprove, setToApprove] = useState<{ leave: LeaveRow; appointments: LeaveAppointment[] | null } | null>(null);
  const [toReject, setToReject] = useState<LeaveRow | null>(null);

  const load = useCallback(async () => {
    const res = await apiGetTableResult<LeaveRow>('leave_requests', { orderBy: 'id', ascending: false });
    if (res.success) setLeaves(res.data);
    setError(res.success ? null : `The leave requests could not be loaded: ${res.error || 'please refresh and try again'}`);
  }, []);

  useEffect(() => {
    const refresh = () => void load();
    refresh();
    window.addEventListener('focus', refresh);
    return () => window.removeEventListener('focus', refresh);
  }, [load]);

  const pending = useMemo(() => (leaves || []).filter((l) => leaveStatus(l) === 'pending'), [leaves]);
  const past = useMemo(() => (leaves || []).filter((l) => leaveStatus(l) !== 'pending'), [leaves]);

  useEffect(() => {
    let mounted = true;
    const people = [...new Set(pending.map((l) => l.user_id).filter(Boolean))] as string[];
    void Promise.all(people.map(async (id) => [id, await loadUserLeaveBalances(id)] as const)).then((loaded) => {
      if (!mounted) return;
      const balances = new Map(loaded);
      const next: Record<number, number> = {};
      for (const l of pending) {
        const own = balances.get(String(l.user_id));
        const left = own ? daysLeftAfter(l, own) : null;
        if (left !== null) next[l.id] = left;
      }
      setDaysLeft(next);
    });
    return () => {
      mounted = false;
    };
  }, [pending]);

  /** Returns an error message, or null when saved. */
  const decide = async (leave: LeaveRow, decision: 'Approved' | 'Rejected', reason?: string): Promise<string | null> => {
    setBusyId(leave.id);
    const message = await decideLeave(leave.id, decision, reason);
    setBusyId(null);
    if (message) return message;
    setNotice(`Leave of ${leave.staff_name || 'this person'} ${decision.toLowerCase()}.`);
    void load();
    return null;
  };

  const approve = async (leave: LeaveRow) => {
    setNotice(null);
    setError(null);
    setBusyId(leave.id);
    const appointments = await loadLeaveAppointments(leave);
    setBusyId(null);
    if (appointments?.length === 0) setError(await decide(leave, 'Approved'));
    else setToApprove({ leave, appointments });
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-black text-slate-900">Leave requests</h1>
        <button
          type="button"
          onClick={() => {
            setApplying(!applying);
            setNotice(null);
          }}
          className={applying ? `${plainButton} bg-white` : primaryButton}
        >
          {applying ? 'Back to leave requests' : 'Apply for leave'}
        </button>
      </div>

      <ErrorNote message={error} />
      {notice && (
        <p role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800">{notice}</p>
      )}
      {!leaves && !error && !applying && <p className="py-6 text-center text-xs text-slate-600">Loading…</p>}

      {!applying && leaves && (
        <div className="space-y-3">
          <h2 className="text-sm font-bold text-slate-900">Waiting ({pending.length})</h2>
          {pending.length === 0 && (
            <p className="rounded-2xl border border-slate-200 bg-white py-8 text-center text-xs text-slate-600">No leave requests are waiting.</p>
          )}
          {pending.map((l) => {
            const left = daysLeft[l.id];
            return (
              <div key={l.id} className="flex flex-col justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm md:flex-row md:items-center">
                <div className="min-w-0 space-y-1 text-xs text-slate-700">
                  <p className="text-sm font-bold text-slate-900">
                    {l.staff_name || 'Name not saved'} <span className="text-xs font-normal text-slate-600">{leaveDepartment(l)}</span>
                  </p>
                  <p>
                    <b>{leaveTypeLabel(l)}</b>, {dateRange(l)} ({days(Number(l.no_of_days ?? 1))})
                  </p>
                  {left !== undefined && (
                    <p className={left < 0 ? 'font-bold text-rose-700' : ''}>
                      {left < 0 ? `${days(-left)} more than their balance` : `${days(left)} left after this leave`}
                    </p>
                  )}
                  <p>Handover to: {l.handover_name || l.substitute_staff || 'nobody chosen'}</p>
                  <p className="break-words">Reason: {l.reason || 'not given'}</p>
                </div>
                {canApprove &&
                  (l.user_id === myId ? (
                    <p className="shrink-0 text-xs text-slate-600">Your own request: someone else must review it.</p>
                  ) : (
                    <div className="flex shrink-0 gap-2">
                      <button type="button" disabled={busyId !== null} onClick={() => void approve(l)} className={primaryButton}>
                        {busyId === l.id ? 'Please wait…' : 'Approve'}
                      </button>
                      <button
                        type="button"
                        disabled={busyId !== null}
                        onClick={() => {
                          setNotice(null);
                          setToReject(l);
                        }}
                        className={plainButton}
                      >
                        Reject
                      </button>
                    </div>
                  ))}
              </div>
            );
          })}
        </div>
      )}

      {!applying && past.length > 0 && (
        <div className="space-y-3 pt-2">
          <h2 className="text-sm font-bold text-slate-900">Already decided</h2>
          <LeaveList rows={past} emptyText="" />
        </div>
      )}

      {applying && (
        <ApplyLeaveForm
          onSent={() => {
            setNotice('Your leave request was sent.');
            setApplying(false);
            void load();
          }}
        />
      )}

      {toApprove && (
        <ApproveLeaveModal
          name={toApprove.leave.staff_name || 'This person'}
          appointments={toApprove.appointments}
          onConfirm={() => decide(toApprove.leave, 'Approved')}
          onClose={() => setToApprove(null)}
        />
      )}
      {toReject && (
        <RejectLeaveModal leave={toReject} onReject={(reason) => decide(toReject, 'Rejected', reason)} onClose={() => setToReject(null)} />
      )}
    </div>
  );
};

const RejectLeaveModal: React.FC<{
  leave: LeaveRow;
  onReject: (reason: string) => Promise<string | null>;
  onClose: () => void;
}> = ({ leave, onReject, onClose }) => {
  const [reason, setReason] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const ready = reason.trim().length >= 3;

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy || !ready) return;
    setBusy(true);
    const message = await onReject(reason.trim());
    setBusy(false);
    if (message) setError(message);
    else onClose();
  };

  return (
    <Shell title="Reject this leave?" onClose={onClose} busy={busy}>
      <form onSubmit={submit} className="space-y-4">
        <p className="text-xs text-slate-700">
          <b>{leave.staff_name}</b>: {leaveTypeLabel(leave)}, {dateRange(leave)}. They will see your reason. This cannot be undone.
        </p>
        <label className="block text-xs font-bold text-slate-700">
          Reason
          <input type="text" autoFocus maxLength={300} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="For example: two others are away that week" className={inputClass} />
        </label>
        <ErrorNote message={error} />
        <div className="flex justify-end gap-2">
          <button type="button" disabled={busy} onClick={onClose} className={plainButton}>Go back</button>
          <button type="submit" disabled={busy || !ready} className="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-xs font-bold text-white disabled:opacity-50">
            {busy ? 'Rejecting…' : 'Reject'}
          </button>
        </div>
      </form>
    </Shell>
  );
};

/** Leave types a person can choose; `balance` is what they are checked against. */
const LEAVE_CHOICES: { id: string; label: string; type: string; sub: string; balance: keyof AvailableLeave | null }[] = [
  { id: 'CL', label: 'Casual Leave', type: 'SL', sub: 'CL', balance: 'sl' },
  { id: 'SL', label: 'Sick Leave', type: 'SL', sub: 'SL', balance: 'sl' },
  { id: 'EL', label: 'Paid (Earned) Leave', type: 'EL', sub: '', balance: 'el' },
  { id: 'RH', label: 'Restricted Holiday', type: 'RH', sub: '', balance: 'rh' },
  { id: 'CMPL', label: 'Complimentary Leave', type: 'CMPL', sub: '', balance: 'cmpl' },
  { id: 'UPL', label: 'Unpaid Leave', type: 'UPL', sub: '', balance: null }
];

const ApplyLeaveForm: React.FC<{ onSent: () => void }> = ({ onSent }) => {
  const { user, role, activeBranch } = useAuth();
  const myId = String(user?.id || '');
  const department = useOwnDepartment();
  const [available, setAvailable] = useState<AvailableLeave | null>(null);
  const [form, setForm] = useState({ choice: 'CL', start: '', end: '', handover: '', reason: '' });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (key: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm((prev) => ({ ...prev, [key]: e.target.value }));

  useEffect(() => {
    void loadAvailableLeave(myId).then(setAvailable);
  }, [myId]);

  /** Returns an error message, or null when the request was sent. */
  const send = async (): Promise<string | null> => {
    const choice = LEAVE_CHOICES.find((c) => c.id === form.choice) || LEAVE_CHOICES[0];
    const count = countLeaveWorkingDays(form.start, form.end);
    if (count <= 0) return 'Choose dates with at least one working day. Sundays are not counted as leave.';
    if (choice.balance) {
      const latest = await loadAvailableLeave(myId);
      if (!latest) return 'Your leave balance could not be loaded. Please try again.';
      setAvailable(latest);
      const left = latest[choice.balance];
      if (left < count) return `You have ${days(left)} of ${choice.label} left, and asked for ${days(count)}.`;
    }
    const res = await apiInsertRecord('leave_requests', {
      user_id: myId,
      staff_name: user?.full_name || user?.name || 'Staff User',
      applicant_role: role,
      department,
      leave_type: choice.type,
      leave_sub_type: choice.sub,
      start_date: form.start,
      end_date: form.end,
      no_of_days: count,
      handover_name: form.handover,
      substitute_staff: form.handover,
      reason: form.reason.trim(),
      status: 'pending',
      branch_name: activeBranch?.name || ''
    });
    return res.success ? null : `The request was not sent: ${res.error || 'please try again'}`;
  };

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    setError(null);
    const message = await send();
    setBusy(false);
    if (message) setError(message);
    else onSent();
  };

  const label = 'block text-xs font-bold text-slate-700';
  return (
    <form onSubmit={submit} className="max-w-xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
      <label className={label}>
        Leave type
        <select value={form.choice} onChange={set('choice')} className={inputClass}>
          {LEAVE_CHOICES.map((c) => (
            <option key={c.id} value={c.id}>
              {c.label}{c.balance && available ? ` (${days(available[c.balance])} left)` : ''}
            </option>
          ))}
        </select>
      </label>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <label className={label}>
          From
          <input type="date" required value={form.start} onChange={set('start')} className={inputClass} />
        </label>
        <label className={label}>
          To
          <input type="date" required min={form.start} value={form.end} onChange={set('end')} className={inputClass} />
        </label>
      </div>
      <label className={label}>
        Handover to
        <HandoverSelect value={form.handover} onChange={(handover) => setForm((prev) => ({ ...prev, handover }))} className={inputClass} />
      </label>
      <label className={label}>
        Reason
        <input type="text" required maxLength={500} value={form.reason} onChange={set('reason')} className={inputClass} />
      </label>
      <ErrorNote message={error} />
      <button type="submit" disabled={busy} className={primaryButton}>{busy ? 'Sending…' : 'Send request'}</button>
    </form>
  );
};
