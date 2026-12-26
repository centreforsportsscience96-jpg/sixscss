import React, { useCallback, useEffect, useState } from 'react';
import { apiGetTableResult, apiUpdateRecord } from '../lib/db';
import { canWithdrawLeave } from '../lib/leaveAccrual';

interface MyLeaveRequestsProps {
  userId: string;
  /** Changes after a new application, so the list is read again */
  refreshKey: number;
  /** Called after a withdrawal, so the balances can be recalculated */
  onChanged: () => void;
}

interface LeaveRow {
  id: number;
  leave_type?: string | null;
  leave_sub_type?: string | null;
  start_date?: string | null;
  end_date?: string | null;
  no_of_days?: number | string | null;
  status?: string | null;
  reason?: string | null;
  handover_name?: string | null;
  reviewed_by_name?: string | null;
}

const TYPE_LABELS: Record<string, string> = {
  EL: 'Paid (Earned) Leave',
  SL: 'Sick Leave',
  CL: 'Casual Leave',
  RH: 'Restricted Holiday',
  CMPL: 'Complimentary Leave',
  UPL: 'Unpaid / Unscheduled Leave',
};

const STATUS_STYLES: Record<string, string> = {
  pending: 'bg-amber-50 text-amber-700 border-amber-200',
  approved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
  rejected: 'bg-rose-50 text-rose-700 border-rose-200',
  withdrawn: 'bg-slate-100 text-slate-500 border-slate-200',
};

const statusOf = (row: LeaveRow) => String(row.status || 'pending').trim().toLowerCase();

const showDate = (value?: string | null) =>
  value
    ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('en-GB', {
        day: '2-digit', month: 'short', year: 'numeric',
      })
    : '—';

/** The signed-in person's own leave requests, with their status. */
export const MyLeaveRequests: React.FC<MyLeaveRequestsProps> = ({ userId, refreshKey, onChanged }) => {
  const [rows, setRows] = useState<LeaveRow[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const load = useCallback(async (): Promise<LeaveRow[] | null> => {
    if (!userId) return null;
    const res = await apiGetTableResult<LeaveRow>('leave_requests', {
      eq: { user_id: userId },
      orderBy: 'id',
      ascending: false,
    });
    if (!res.success) {
      setError(`Could not load your leave requests: ${res.error || 'database error'}`);
      return null;
    }
    setError(null);
    setRows(res.data);
    return res.data;
  }, [userId]);

  useEffect(() => {
    void load();
  }, [load, refreshKey]);

  const handleWithdraw = async (id: number) => {
    if (!window.confirm('Withdraw this leave request? The days go back to your balance.')) return;
    setBusyId(id);
    // It may have been approved or rejected since the page was opened
    const latest = (await load())?.find((r) => r.id === id);
    if (latest && statusOf(latest) !== 'pending') {
      setError(`This request is already ${statusOf(latest)}, so it cannot be withdrawn.`);
    } else if (latest && !canWithdrawLeave(latest)) {
      setError('A request can be withdrawn only until 9:30 AM on its first leave day.');
    } else if (latest) {
      const res = await apiUpdateRecord('leave_requests', id, { status: 'Withdrawn' });
      if (!res.success || res.updatedCount === 0) {
        setError(`The request was not withdrawn: ${res.error || 'please try again'}`);
      } else {
        await load();
        onChanged();
      }
    }
    setBusyId(null);
  };

  return (
    <div className="bg-white/95 border border-slate-200/80 rounded-[1.25rem] p-5 md:p-6 shadow-xs">
      <h2 className="text-sm font-black text-slate-800">My Leave Requests</h2>
      <p className="text-xs text-slate-500 mt-0.5">Your leave applications and their status. You can withdraw a pending request until 9:30 AM on its first leave day.</p>

      {error && (
        <p role="alert" className="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">
          {error}
        </p>
      )}

      {rows === null ? (
        !error && <p className="mt-4 text-xs text-slate-500">Loading…</p>
      ) : rows.length === 0 ? (
        <p className="mt-4 text-xs text-slate-500">You have not applied for leave yet.</p>
      ) : (
        <div className="mt-4 overflow-auto max-h-80">
          <table className="w-full text-left text-xs">
            <thead>
              <tr className="text-slate-500 border-b border-slate-200">
                {['Type', 'Dates', 'Days', 'Handover', 'Reason', 'Status', ''].map((h, i) => (
                  <th key={i} className="py-2 pr-4 font-bold whitespace-nowrap">{h}</th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 text-slate-600">
              {rows.map((r) => {
                const status = statusOf(r);
                const type = r.leave_sub_type === 'CL' ? 'CL' : String(r.leave_type || '');
                return (
                  <tr key={r.id}>
                    <td className="py-2.5 pr-4 font-bold text-slate-800 whitespace-nowrap">{TYPE_LABELS[type] || type || '—'}</td>
                    <td className="py-2.5 pr-4 whitespace-nowrap">
                      {showDate(r.start_date)}
                      {r.end_date && r.end_date !== r.start_date ? ` to ${showDate(r.end_date)}` : ''}
                    </td>
                    <td className="py-2.5 pr-4">{Number(r.no_of_days ?? 1)}</td>
                    <td className="py-2.5 pr-4 whitespace-nowrap">{r.handover_name || '—'}</td>
                    <td className="py-2.5 pr-4 min-w-[10rem] max-w-xs break-words">{r.reason || '—'}</td>
                    <td className="py-2.5 pr-4">
                      <span className={`inline-block px-2.5 py-0.5 rounded-full border font-bold capitalize ${STATUS_STYLES[status] || STATUS_STYLES.pending}`}>
                        {status}
                      </span>
                      {r.reviewed_by_name && <span className="block mt-1 text-slate-500">by {r.reviewed_by_name}</span>}
                    </td>
                    <td className="py-2.5 text-right">
                      {canWithdrawLeave(r) && (
                        <button
                          type="button"
                          disabled={busyId !== null}
                          onClick={() => void handleWithdraw(r.id)}
                          className="px-3 py-1.5 rounded-lg border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-100 font-bold transition disabled:opacity-50"
                        >
                          {busyId === r.id ? 'Withdrawing…' : 'Withdraw'}
                        </button>
                      )}
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
};
