import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { apiGetTableResult } from '../lib/db';
import { canWithdrawLeave } from '../lib/leaveAccrual';
import { filterLeaves, LEAVE_STATUS_STYLES, leaveDepartment, LeaveRow, leaveStatus, leaveTypeLabel } from '../lib/leaveRequests';
import { WithdrawLeaveModal } from './WithdrawLeaveModal';

const showDate = (value?: string | null) =>
  value
    ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
    : '—';

const NO_FILTER = { search: '', department: '', status: '', month: '' };
const inputClass = 'mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 outline-none focus:ring-2 focus:ring-blue-500';
const labelClass = 'block text-xs font-bold text-slate-600';

interface LeaveListProps {
  rows: LeaveRow[];
  emptyText: string;
  /** What can be done with a request, in the last column */
  action?: (leave: LeaveRow) => React.ReactNode;
}

/** Leave requests with every detail, and filters. */
export const LeaveList: React.FC<LeaveListProps> = ({ rows, emptyText, action }) => {
  const [filter, setFilter] = useState(NO_FILTER);
  const departments = useMemo(() => [...new Set(rows.map(leaveDepartment).filter(Boolean))].sort(), [rows]);
  const shown = useMemo(() => filterLeaves(rows, filter), [rows, filter]);
  const set = (key: keyof typeof NO_FILTER) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setFilter((prev) => ({ ...prev, [key]: e.target.value }));
  const filtering = Object.values(filter).some(Boolean);

  return (
      <div className="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <label className={labelClass}>
            Name
            <input type="search" value={filter.search} onChange={set('search')} placeholder="Search by name" className={inputClass} />
          </label>
          <label className={labelClass}>
            Department
            <select value={filter.department} onChange={set('department')} className={inputClass}>
              <option value="">All departments</option>
              {departments.map((d) => <option key={d}>{d}</option>)}
            </select>
          </label>
          <label className={labelClass}>
            Status
            <select value={filter.status} onChange={set('status')} className={inputClass}>
              <option value="">All statuses</option>
              {rows.some((r) => leaveStatus(r) === 'pending') && <option value="pending">Pending</option>}
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
              <option value="withdrawn">Withdrawn</option>
            </select>
          </label>
          <label className={labelClass}>
            Month
            <input type="month" value={filter.month} onChange={set('month')} className={inputClass} />
          </label>
        </div>

            <div className="flex items-center justify-between text-xs text-slate-600">
              <span>{shown.length} of {rows.length} requests</span>
              {filtering && (
                <button type="button" onClick={() => setFilter(NO_FILTER)} className="font-bold text-blue-700 hover:underline">Clear filters</button>
              )}
            </div>
            {shown.length === 0 ? (
              <p className="py-6 text-center text-xs text-slate-500">
                {rows.length === 0 ? emptyText : 'No request matches these filters.'}
              </p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-200 text-slate-600">
                      {['Person', 'Dates', 'Days', 'Type', 'Handover to', 'Reason', 'Status', 'Decided by', ...(action ? [''] : [])].map((h) => (
                        <th key={h || 'action'} className="py-2 pr-4 font-bold whitespace-nowrap">{h}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {shown.map((r) => {
                      const status = leaveStatus(r);
                      return (
                        <tr key={r.id} className="align-top text-slate-700">
                          <td className="py-3 pr-4">
                            <p className="font-bold text-slate-900">{r.staff_name || 'Name not saved'}</p>
                            <p className="text-slate-500">{leaveDepartment(r)}</p>
                          </td>
                          <td className="py-3 pr-4 whitespace-nowrap">
                            {showDate(r.start_date)}
                            {r.end_date && r.end_date !== r.start_date && ` – ${showDate(r.end_date)}`}
                          </td>
                          <td className="py-3 pr-4">{r.no_of_days != null ? Number(r.no_of_days) : '—'}</td>
                          <td className="py-3 pr-4">{leaveTypeLabel(r)}</td>
                          <td className="py-3 pr-4">{r.handover_name || r.substitute_staff || '—'}</td>
                          <td className="py-3 pr-4 min-w-[12rem] break-words">{r.reason || '—'}
                            {r.withdrawal_reason && <span className="mt-1 block text-slate-500">Withdrawn: {r.withdrawal_reason}</span>}
                            {r.rejection_reason && <span className="mt-1 block text-slate-600">Rejected: {r.rejection_reason}</span>}
                          </td>
                          <td className="py-3 pr-4">
                            <span className={`inline-block rounded-full border px-2.5 py-0.5 font-bold capitalize ${LEAVE_STATUS_STYLES[status] || LEAVE_STATUS_STYLES.withdrawn}`}>
                              {status}
                            </span>
                          </td>
                          <td className="py-3 whitespace-nowrap">{
                            status === 'withdrawn'
                              ? r.withdrawn_by_name || 'Not recorded'
                              : ['approved', 'rejected'].includes(status) ? r.reviewed_by_name || 'Not recorded' : '—'
                          }</td>
                          {action && <td className="py-3 pl-4 text-right">{action(r)}</td>}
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

/** Every leave request, for IT Support: they may withdraw one. Approving stays with the Centre Head, Director and Super Admin. */
export const AllLeaveRequests: React.FC = () => {
  const [rows, setRows] = useState<LeaveRow[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const { user } = useAuth();
  const [toWithdraw, setToWithdraw] = useState<LeaveRow | null>(null);

  const load = useCallback(async () => {
    const res = await apiGetTableResult<LeaveRow>('leave_requests', { orderBy: 'id', ascending: false });
    if (res.success) setRows(res.data);
    setError(res.success ? null : `The leave requests could not be loaded: ${res.error || 'please try again'}`);
  }, []);

  useEffect(() => {
    const refresh = () => void load();
    refresh();
    window.addEventListener('focus', refresh);
    return () => window.removeEventListener('focus', refresh);
  }, [load]);

  return (
    <div className="space-y-4">
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs">
        <h1 className="text-xl font-black text-slate-800">All leave requests</h1>
        <p className="mt-1 text-xs text-slate-600">
          The Centre Head, Director or Super Admin approves or rejects them. You can withdraw a pending request at any time, and approved leave until 9:30 AM on its first day. To apply for your own leave, open My Attendance.
        </p>
      </div>

      {error && (
        <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">{error}</p>
      )}
      {rows ? (
        <LeaveList
          rows={rows}
          emptyText="Nobody has applied for leave yet."
          action={(r) =>
            canWithdrawLeave(r) &&
            (r.user_id && r.user_id === String(user?.id || '') ? (
              <span className="text-slate-500">Yours: ask another IT person</span>
            ) : (
              <button
                type="button"
                onClick={() => setToWithdraw(r)}
                className="px-3 py-1.5 rounded-lg border border-rose-200 text-rose-700 font-bold hover:bg-rose-50"
              >
                Withdraw
              </button>
            ))
          }
        />
      ) : (
        !error && <p className="py-6 text-center text-xs text-slate-600">Loading…</p>
      )}
      {toWithdraw && <WithdrawLeaveModal leave={toWithdraw} onClose={() => setToWithdraw(null)} onDone={() => void load()} />}
    </div>
  );
};
