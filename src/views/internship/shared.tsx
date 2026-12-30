import React, { useEffect, useState } from 'react';
import { Loader2, X } from 'lucide-react';
import { authFetch } from '../../lib/db';

/** Call /api/intern/<action>. Resolves { ok, status, data } and never throws. */
export async function internApi<T = any>(
  action: string,
  opts: { method?: 'GET' | 'POST'; body?: any; query?: Record<string, string | number | undefined | null> } = {}
): Promise<{ ok: boolean; status: number; data: T & { success?: boolean; message?: string } }> {
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(opts.query || {})) if (v !== undefined && v !== null && v !== '') params.set(k, String(v));
  const qs = params.toString();
  try {
    const res = await authFetch(`/api/intern/${action}${qs ? `?${qs}` : ''}`, {
      method: opts.method || 'GET',
      headers: opts.body !== undefined ? { 'Content-Type': 'application/json' } : undefined,
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
    });
    const data = await res.json().catch(() => ({ success: false, message: `Server returned ${res.status}.` }));
    return { ok: res.ok && data?.success !== false, status: res.status, data };
  } catch (err: any) {
    return { ok: false, status: 0, data: { success: false, message: err?.message || 'Could not reach the server.' } as any };
  }
}

/** Data loader hook for a GET action; `reload()` refetches. */
export function useInternData<T = any>(action: string, query: Record<string, any> = {}, enabled = true) {
  const key = JSON.stringify(query);
  const [state, setState] = useState<{ loading: boolean; data: T | null; error: string; status: number }>({ loading: true, data: null, error: '', status: 0 });
  const [tick, setTick] = useState(0);
  useEffect(() => {
    if (!enabled) return;
    let active = true;
    setState((s) => ({ ...s, loading: true, error: '' }));
    internApi<T>(action, { query: JSON.parse(key) }).then((r) => {
      if (!active) return;
      setState({ loading: false, data: r.ok ? r.data : null, error: r.ok ? '' : r.data?.message || 'Could not load.', status: r.status });
    });
    return () => {
      active = false;
    };
  }, [action, key, tick, enabled]);
  return { ...state, reload: () => setTick((t) => t + 1) };
}

export const fileToBase64 = (file: File): Promise<string> =>
  new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result || '').replace(/^data:[^;]+;base64,/, ''));
    reader.onerror = () => reject(new Error('Could not read the file.'));
    reader.readAsDataURL(file);
  });

export function downloadText(filename: string, text: string, type = 'text/csv;charset=utf-8') {
  const blob = new Blob([text], { type });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Opens server-rendered certificate HTML in a new window for viewing / printing. */
export function openHtmlWindow(html: string) {
  const blob = new Blob([html], { type: 'text/html' });
  const url = URL.createObjectURL(blob);
  const w = window.open(url, '_blank', 'noopener');
  if (!w) downloadText('certificate.html', html, 'text/html');
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}

export const fmtDate = (v?: string | null) => (v ? String(v).slice(0, 10) : '—');
export const fmtTime = (iso?: string | null) =>
  iso ? new Date(iso).toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Kolkata' }) : '—';

export const Card: React.FC<{ title?: React.ReactNode; actions?: React.ReactNode; children: React.ReactNode; className?: string }> = ({ title, actions, children, className = '' }) => (
  <section className={`bg-white rounded-2xl border border-slate-200/80 shadow-xs ${className}`}>
    {(title || actions) && (
      <div className="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
        <h3 className="font-extrabold text-slate-900 text-sm">{title}</h3>
        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
      </div>
    )}
    <div className="p-4">{children}</div>
  </section>
);

export const Notice: React.FC<{ kind?: 'error' | 'success' | 'info'; children: React.ReactNode; onClose?: () => void }> = ({ kind = 'info', children, onClose }) => {
  const cls =
    kind === 'error'
      ? 'bg-red-50 border-red-200 text-red-700'
      : kind === 'success'
        ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
        : 'bg-blue-50 border-blue-200 text-blue-800';
  return (
    <div className={`text-xs font-medium border rounded-xl px-3 py-2 flex items-start justify-between gap-2 ${cls}`} role={kind === 'error' ? 'alert' : 'status'}>
      <div>{children}</div>
      {onClose && (
        <button type="button" onClick={onClose} aria-label="Dismiss" className="opacity-60 hover:opacity-100">
          <X className="w-3.5 h-3.5" />
        </button>
      )}
    </div>
  );
};

export const Loading: React.FC<{ label?: string }> = ({ label = 'Loading…' }) => (
  <p className="text-sm text-slate-500 flex items-center gap-2 py-6">
    <Loader2 className="w-4 h-4 animate-spin" /> {label}
  </p>
);

export const Badge: React.FC<{ tone?: 'green' | 'amber' | 'slate' | 'blue' | 'red'; children: React.ReactNode }> = ({ tone = 'slate', children }) => {
  const map = {
    green: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    amber: 'bg-amber-50 text-amber-700 border-amber-200',
    slate: 'bg-slate-50 text-slate-600 border-slate-200',
    blue: 'bg-blue-50 text-blue-700 border-blue-200',
    red: 'bg-red-50 text-red-700 border-red-200',
  };
  return <span className={`inline-flex items-center px-2 py-0.5 rounded-full border text-2xs font-bold whitespace-nowrap ${map[tone]}`}>{children}</span>;
};

export const Modal: React.FC<{ title: string; onClose: () => void; children: React.ReactNode; wide?: boolean }> = ({ title, onClose, children, wide }) => (
  <div className="fixed inset-0 z-50 bg-slate-900/40 flex items-start sm:items-center justify-center p-4 overflow-y-auto" role="dialog" aria-modal="true" aria-label={title}>
    <div className={`bg-white rounded-2xl shadow-2xl w-full ${wide ? 'max-w-4xl' : 'max-w-lg'} max-h-[90vh] overflow-y-auto`}>
      <div className="px-5 py-3 border-b border-slate-100 flex items-center justify-between sticky top-0 bg-white z-10">
        <h3 className="font-extrabold text-slate-900 text-sm">{title}</h3>
        <button type="button" onClick={onClose} aria-label="Close" className="p-1 rounded-lg hover:bg-slate-100">
          <X className="w-4 h-4" />
        </button>
      </div>
      <div className="p-5">{children}</div>
    </div>
  </div>
);

export const btn = {
  primary: 'inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-700 text-white disabled:opacity-50 disabled:cursor-not-allowed',
  secondary: 'inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 disabled:opacity-50',
  danger: 'inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-red-600 hover:bg-red-700 text-white disabled:opacity-50',
  success: 'inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white disabled:opacity-50',
};
export const input = 'w-full text-xs px-3 py-2 bg-white border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500 outline-none';
export const label = 'block text-2xs font-bold text-slate-500 uppercase tracking-wide mb-1';

export const Table: React.FC<{ head: React.ReactNode[]; children: React.ReactNode; empty?: string; isEmpty?: boolean }> = ({ head, children, empty = 'Nothing to show.', isEmpty }) => (
  <div className="overflow-x-auto -mx-4">
    <table className="w-full text-left text-xs">
      <thead className="bg-slate-50 text-slate-500 font-semibold border-y border-slate-200">
        <tr>
          {head.map((h, i) => (
            <th key={i} className="px-4 py-2.5 whitespace-nowrap">
              {h}
            </th>
          ))}
        </tr>
      </thead>
      <tbody className="divide-y divide-slate-100">
        {isEmpty ? (
          <tr>
            <td colSpan={head.length} className="px-4 py-8 text-center text-slate-400">
              {empty}
            </td>
          </tr>
        ) : (
          children
        )}
      </tbody>
    </table>
  </div>
);

export const WEEKLY_TITLES: Record<string, string> = {
  sports_science: 'Sports Science',
  sports_physio: 'Sports Physio',
  clinical_physio: 'Clinical Physio',
  snc: 'Strength & Conditioning',
};

/** Pre / final / weekly answers for one intern (legacy coordinator / coach / specialist detail views). */
export const AssessmentDetailModal: React.FC<{ registrationId: number; type: 'pre' | 'final' | 'weekly'; id?: number; onClose: () => void }> = ({ registrationId, type, id, onClose }) => {
  const { loading, data, error } = useInternData<any>('assessment-detail', { registration_id: registrationId, type, id });
  const title = type === 'pre' ? 'Pre-evaluation' : type === 'final' ? 'Final assessment' : 'Weekly evaluation';
  return (
    <Modal title={`${title}${data?.intern ? ` · ${data.intern.full_name}` : ''}`} onClose={onClose} wide>
      {loading ? (
        <Loading />
      ) : error ? (
        <Notice kind="error">{error}</Notice>
      ) : type === 'weekly' ? (
        <div className="space-y-4 text-xs">
          <p className="text-slate-600">
            Week {data.evaluation.week_number} · {data.rubric?.display_title} · {fmtDate(data.evaluation.eval_date)} · Mentor {data.evaluation.mentor_name} · Score{' '}
            <b>{data.evaluation.final_score}</b>
          </p>
          {(data.rubric?.groups || []).map((g: any) => (
            <div key={g.title}>
              <p className="font-bold text-slate-800 mb-1">{g.title}</p>
              <ul className="space-y-1">
                {g.items.map((it: any) => (
                  <li key={it.field} className="flex justify-between gap-3 border-b border-slate-100 pb-1">
                    <span>{it.label}</span>
                    <b>{data.evaluation.ratings?.[it.field] ?? '—'} / 5</b>
                  </li>
                ))}
              </ul>
            </div>
          ))}
          {(data.comment_fields || []).map(([f, l]: [string, string]) => (
            <div key={f}>
              <p className="font-bold text-slate-800">{l}</p>
              <p className="text-slate-600 whitespace-pre-wrap">{data.evaluation.comments?.[f] || '—'}</p>
            </div>
          ))}
        </div>
      ) : (
        <div className="space-y-3 text-xs">
          <p className="text-slate-600">
            Score <b>{type === 'pre' ? data.total_marks : data.score}</b> / {type === 'pre' ? data.out_of : data.total_questions} · submitted {fmtDate(data.submitted_at)}
            {data.auto_submitted ? ' · auto-submitted when time ran out' : ''}
          </p>
          <ol className="space-y-2">
            {(type === 'pre' ? data.breakdown : data.items).map((q: any) => (
              <li key={q.number} className={`p-2 rounded-lg border ${q.correct ? 'border-emerald-200 bg-emerald-50/50' : 'border-red-200 bg-red-50/40'}`}>
                <p className="font-semibold text-slate-800">
                  {q.number}. {q.text || q.question}
                </p>
                <p className="text-slate-600 mt-0.5">
                  Answer: {q.given ? `${q.given}. ${q.given_text}` : 'not answered'} · {q.correct ? 'Correct' : 'Wrong'}
                  {q.correct_option && !q.correct ? ` · correct option ${q.correct_option}` : ''}
                </p>
              </li>
            ))}
          </ol>
          {type === 'pre' && (
            <div className="space-y-2">
              <p className="font-bold text-slate-800">21. {data.subjective?.[21]}</p>
              <p className="text-slate-600 whitespace-pre-wrap">{data.q21_text}</p>
              <p className="font-bold text-slate-800">22. {data.subjective?.[22]}</p>
              <p className="text-slate-600 whitespace-pre-wrap">{data.q22_text}</p>
            </div>
          )}
        </div>
      )}
    </Modal>
  );
};
