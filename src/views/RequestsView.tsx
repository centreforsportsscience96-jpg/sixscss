import React, { useCallback, useEffect, useState } from 'react';
import { useAuth } from '../context/AuthContext';
import { ErrorNote, inputClass, plainButton, Shell } from '../components/AppointmentChangeModals';
import { loadReportEditRequests, reviewReportEdit } from '../lib/reportEditAccess';
import { ReportEditRequestRecord } from '../types';

const DEPARTMENT: Record<ReportEditRequestRecord['context_type'], string> = {
  physio_report: 'Physiotherapy',
  snc_report: 'Strength & Conditioning',
  biomech_case: 'Biomechanics',
  psychology_report: 'Psychology',
  nutrition_report: 'Nutrition'
};

const FILTERS = [
  { id: 'Pending', label: 'Waiting' },
  { id: 'answered', label: 'Answered' },
  { id: 'all', label: 'All' }
] as const;

const showTime = (value: string) =>
  new Date(value).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

/** What happened to a request, in words. */
function outcome(r: ReportEditRequestRecord): { label: string; tone: string } {
  if (r.status === 'Pending') return { label: 'Waiting', tone: 'bg-amber-50 text-amber-800 border-amber-200' };
  if (r.status === 'Rejected') return { label: 'Declined', tone: 'bg-rose-50 text-rose-700 border-rose-200' };
  if (r.status === 'Used') return { label: 'Approved and used', tone: 'bg-slate-50 text-slate-700 border-slate-200' };
  if (!r.expires_at || new Date(r.expires_at) <= new Date()) {
    return { label: 'Approval expired', tone: 'bg-slate-50 text-slate-700 border-slate-200' };
  }
  return { label: `Approved until ${showTime(r.expires_at)}`, tone: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
}

/** IT Support answers requests to edit a finished report. Nothing from the report itself is shown here. */
export const RequestsView: React.FC = () => {
  const { role } = useAuth();
  const canReview = role === 'IT Support';
  const [requests, setRequests] = useState<ReportEditRequestRecord[] | null>(null);
  const [filter, setFilter] = useState<(typeof FILTERS)[number]['id']>('Pending');
  const [search, setSearch] = useState('');
  const [answering, setAnswering] = useState<{ request: ReportEditRequestRecord; approve: boolean } | null>(null);
  const [note, setNote] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => setRequests(await loadReportEditRequests()), []);
  useEffect(() => {
    void load();
  }, [load]);

  const term = search.trim().toLowerCase();
  const shown = (requests || []).filter(
    (r) =>
      (filter === 'all' || (filter === 'Pending') === (r.status === 'Pending')) &&
      (!term || `${r.athlete_name} ${r.athlete_uid} ${r.requester_name}`.toLowerCase().includes(term))
  );
  const waiting = (requests || []).filter((r) => r.status === 'Pending').length;

  const open = (request: ReportEditRequestRecord, approve: boolean) => {
    setAnswering({ request, approve });
    setNote('');
    setError(null);
  };

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!answering || busy) return;
    setBusy(true);
    const message = await reviewReportEdit(answering.request.id, answering.approve, note.trim());
    setBusy(false);
    if (message) return setError(message);
    setAnswering(null);
    void load();
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-lg font-black text-slate-900">Report edit requests</h2>
          <p className="text-xs text-slate-600">
            {waiting} waiting. An approval lets the specialist save the report once within 24 hours.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <input
            type="search"
            aria-label="Search patient or specialist"
            placeholder="Search patient or specialist"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            className="w-56 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700"
          />
          {FILTERS.map((f) => (
            <button
              key={f.id}
              type="button"
              aria-pressed={filter === f.id}
              onClick={() => setFilter(f.id)}
              className={filter === f.id ? 'px-4 py-2 rounded-xl border border-blue-600 bg-blue-600 text-xs font-bold text-white' : `${plainButton} bg-white`}
            >
              {f.label}
            </button>
          ))}
        </div>
      </div>

      <div className="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
        <table className="w-full text-left text-xs text-slate-700">
          <thead className="bg-slate-50 text-slate-600">
            <tr>
              {['Patient', 'Department', 'Specialist', 'Report date', 'Reason', 'Asked', 'Status', ''].map((h, i) => (
                <th key={i} className="px-4 py-3 font-bold whitespace-nowrap">{h}</th>
              ))}
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {shown.map((r) => {
              const result = outcome(r);
              return (
                <tr key={r.id} className="align-top">
                  <td className="px-4 py-3">
                    <p className="font-bold text-slate-900">{r.athlete_name || 'Not recorded'}</p>
                    <p>{r.athlete_uid}</p>
                  </td>
                  <td className="px-4 py-3">{r.department || DEPARTMENT[r.context_type] || ''}</td>
                  <td className="px-4 py-3">{r.requester_name}</td>
                  <td className="px-4 py-3 whitespace-nowrap">
                    {r.report_date ? new Date(`${r.report_date}T00:00:00`).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : ''}
                  </td>
                  <td className="px-4 py-3 max-w-xs break-words">{r.description}</td>
                  <td className="px-4 py-3 whitespace-nowrap">{showTime(r.created_at)}</td>
                  <td className="px-4 py-3">
                    <span className={`inline-block rounded-lg border px-2 py-1 font-bold ${result.tone}`}>{result.label}</span>
                    {r.reviewed_by && <p className="mt-1">by {r.reviewed_by}</p>}
                    {r.decline_reason && <p className="mt-1 break-words">{r.decline_reason}</p>}
                  </td>
                  <td className="px-4 py-3">
                    {canReview && r.status === 'Pending' && (
                      <div className="flex gap-2">
                        <button type="button" onClick={() => open(r, true)} className="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">Approve</button>
                        <button type="button" onClick={() => open(r, false)} className={plainButton}>Decline</button>
                      </div>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
        {shown.length === 0 && (
          <p className="px-4 py-8 text-center text-xs text-slate-600">
            {!requests ? 'Loading…' : filter === 'Pending' && !term ? 'No requests are waiting.' : 'No requests found.'}
          </p>
        )}
      </div>

      {answering && (
        <Shell title={answering.approve ? 'Approve this edit?' : 'Decline this request'} busy={busy} onClose={() => setAnswering(null)}>
          <form onSubmit={submit} className="space-y-4">
            <p className="text-xs text-slate-600">
              {answering.request.requester_name} {answering.approve ? 'can save' : 'cannot change'} the report of{' '}
              {answering.request.athlete_name || 'this patient'}
              {answering.approve ? ' once in the next 24 hours. The report as it is now is kept.' : '. They will see your reason.'}
            </p>
            {!answering.approve && (
              <label className="block text-xs font-bold text-slate-700">
                Reason
                <input type="text" autoFocus maxLength={300} value={note} onChange={(e) => setNote(e.target.value)} className={inputClass} />
              </label>
            )}
            <ErrorNote message={error} />
            <div className="flex justify-end gap-2">
              <button type="button" disabled={busy} onClick={() => setAnswering(null)} className={plainButton}>Go back</button>
              <button
                type="submit"
                disabled={busy || (!answering.approve && note.trim().length < 3)}
                className={`px-4 py-2 rounded-xl text-white text-xs font-bold disabled:opacity-50 ${answering.approve ? 'bg-blue-600 hover:bg-blue-700' : 'bg-rose-600 hover:bg-rose-700'}`}
              >
                {busy ? 'Saving…' : answering.approve ? 'Approve' : 'Decline'}
              </button>
            </div>
          </form>
        </Shell>
      )}
    </div>
  );
};
