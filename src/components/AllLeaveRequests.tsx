import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { apiGetTableResult } from '../lib/db';
import { filterLeaves, LEAVE_STATUS_STYLES, leaveDepartment, LeaveRow, leaveStatus, leaveTypeLabel } from '../lib/leaveRequests';

const showDate = (value?: string | null) =>
  value
    ? new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' })
    : '—';

const NO_FILTER = { search: '', department: '', status: '', month: '' };
const inputClass = 'mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 outline-none focus:ring-2 focus:ring-blue-500';
const labelClass = 'block text-xs font-bold text-slate-600';

/** Every leave request, to look at only. Approving stays with the Centre Head, Director and Super Admin. */
export const AllLeaveRequests: React.FC = () => {
  const [rows, setRows] = useState<LeaveRow[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [filter, setFilter] = useState(NO_FILTER);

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

  const departments = useMemo(() => [...new Set((rows || []).map(leaveDepartment).filter(Boolean))].sort(), [rows]);
  const shown = useMemo(() => filterLeaves(rows || [], filter), [rows, filter]);
  const set = (key: keyof typeof NO_FILTER) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setFilter((prev) => ({ ...prev, [key]: e.target.value }));
  const filtering = Object.values(filter).some(Boolean);

  return (
    <div className="space-y-4">
      <div className="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs">
        <h1 className="text-xl font-black text-slate-800">All leave requests</h1>
        <p className="mt-1 text-xs text-slate-600">
          View only. The Centre Head, Director or Super Admin approves or rejects them. To apply for your own leave, open My Attendance.
        </p>
      </div>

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
              <option value="pending">Pending</option>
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

        {error && (
          <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">{error}</p>
        )}

        {rows === null ? (
          !error && <p className="py-6 text-center text-xs text-slate-500">Loading…</p>
        ) : (
          <>
            <div className="flex items-center justify-between text-xs text-slate-600">
              <span>{shown.length} of {rows.length} requests</span>
              {filtering && (
                <button type="button" onClick={() => setFilter(NO_FILTER)} className="font-bold text-blue-700 hover:underline">Clear filters</button>
              )}
            </div>
            {shown.length === 0 ? (
              <p className="py-6 text-center text-xs text-slate-500">
                {rows.length === 0 ? 'Nobody has applied for leave yet.' : 'No request matches these filters.'}
              </p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-slate-200 text-slate-600">
                      {['Person', 'Dates', 'Days', 'Type', 'Reason', 'Status', 'Decided by'].map((h) => (
                        <th key={h} className="py-2 pr-4 font-bold whitespace-nowrap">{h}</th>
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
                          <td className="py-3 pr-4 min-w-[12rem] break-words">{r.reason || '—'}</td>
                          <td className="py-3 pr-4">
                            <span className={`inline-block rounded-full border px-2.5 py-0.5 font-bold capitalize ${LEAVE_STATUS_STYLES[status] || LEAVE_STATUS_STYLES.withdrawn}`}>
                              {status}
                            </span>
                          </td>
                          <td className="py-3 whitespace-nowrap">{['approved', 'rejected'].includes(status) ? r.reviewed_by_name || 'Not recorded' : '—'}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            )}
          </>
        )}
      </div>
    </div>
  );
};
