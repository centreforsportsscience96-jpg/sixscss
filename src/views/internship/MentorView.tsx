import React, { useEffect, useState } from 'react';
import { CalendarCheck, ClipboardCheck, GraduationCap } from 'lucide-react';
import { AssessmentDetailModal, Badge, Card, Loading, Modal, Notice, Table, WEEKLY_TITLES, btn, fmtDate, fmtTime, input, internApi, label, useInternData } from './shared';

/**
 * Specialist / mentor intern workspace (legacy specialist_interns.php, save_intern_attendance.php,
 * save_it_intern_attendance.php, save_weekly_*_evaluation.php, specialist_intern_assessments.php).
 */
export const MentorView: React.FC = () => {
  const [date, setDate] = useState('');
  const [month, setMonth] = useState('');
  const sp = useInternData<any>('specialist', { date, month });
  const [flash, setFlash] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  const [statuses, setStatuses] = useState<Record<number, string>>({});
  const [evalFor, setEvalFor] = useState<any>(null);
  const [basisFor, setBasisFor] = useState<any>(null);
  const [detail, setDetail] = useState<{ id: number; type: 'pre' | 'final' | 'weekly'; evalId?: number } | null>(null);
  useEffect(() => {
    if (sp.data) setStatuses(Object.fromEntries(sp.data.attendance.map((a: any) => [a.registration_id, a.status])));
  }, [sp.data]);

  if (sp.loading && !sp.data) return <Loading />;
  if (sp.error) return <Notice kind="error">{sp.error}</Notice>;
  const d = sp.data;
  const say = (ok: boolean, text?: string) => setFlash({ kind: ok ? 'success' : 'error', text: text || '' });
  const canMark = true; // the server enforces Specialist / IT / Super Admin

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2"><GraduationCap className="w-5 h-5 text-amber-600" /> Interns</h2>
          <p className="text-2xs text-slate-500">
            {d.mentor_management_enabled && !d.is_it_access ? 'Showing the interns assigned to you for their current week.' : 'Showing all interns in the cohort.'}
          </p>
        </div>
        <div className="flex gap-2 items-end">
          <div><label className={label} htmlFor="sp-month">Cohort</label><input id="sp-month" type="month" className={input} value={month || d.month} onChange={(e) => setMonth(e.target.value)} /></div>
          <div><label className={label} htmlFor="sp-date">Date</label><input id="sp-date" type="date" className={input} value={date || d.date} onChange={(e) => setDate(e.target.value)} /></div>
        </div>
      </div>
      {flash && <Notice kind={flash.kind} onClose={() => setFlash(null)}>{flash.text}</Notice>}
      {d.mentor_filtered_empty && <Notice>No interns are assigned to you for this week. The internship coordinator manages mentor assignments.</Notice>}

      <Card
        title={<span className="flex items-center gap-1.5"><CalendarCheck className="w-4 h-4" /> Attendance · {fmtDate(d.date)}</span>}
        actions={
          canMark && d.attendance.length > 0 && (
            <button
              className={btn.primary}
              onClick={async () => {
                const r = await internApi('specialist-attendance', { method: 'POST', body: { date: d.date, statuses } });
                say(r.ok, r.data.message);
                if (r.ok) sp.reload();
              }}
            >
              Save attendance
            </button>
          )
        }
      >
        <Table head={['Intern', 'Self check-in', 'Status', ...(d.is_it_access ? ['IT daily status'] : [])]} isEmpty={!d.attendance.length} empty="No interns are in their programme window on this date.">
          {d.attendance.map((a: any) => (
            <tr key={a.registration_id}>
              <td className="px-4 py-2"><p className="font-bold">{a.full_name}</p><p className="text-slate-400">{a.college} · {a.batch_code}</p></td>
              <td className="px-4 py-2">{a.self ? `${a.self.start_type.replace(/_/g, ' ')} ${fmtTime(a.self.start_ts)}${a.self.location ? ` · ${a.self.location}` : ''}` : <span className="text-slate-400">—</span>}</td>
              <td className="px-4 py-2">
                <div className="flex gap-1" role="radiogroup" aria-label={`Attendance for ${a.full_name}`}>
                  {['present', 'absent'].map((s) => (
                    <label key={s} className={`px-2 py-1 rounded-lg border cursor-pointer font-bold capitalize ${statuses[a.registration_id] === s ? (s === 'present' ? 'bg-emerald-50 border-emerald-400 text-emerald-700' : 'bg-red-50 border-red-300 text-red-700') : 'border-slate-200 text-slate-500'}`}>
                      <input type="radio" className="sr-only" name={`att-${a.registration_id}`} checked={statuses[a.registration_id] === s} onChange={() => setStatuses({ ...statuses, [a.registration_id]: s })} />
                      {s}
                    </label>
                  ))}
                  {a.override && <Badge tone="blue">marked</Badge>}
                </div>
              </td>
              {d.is_it_access && (
                <td className="px-4 py-2">
                  <select
                    className={input + ' w-32'}
                    aria-label={`IT daily status for ${a.full_name}`}
                    defaultValue=""
                    onChange={async (e) => {
                      if (!e.target.value) return;
                      const r = await internApi('it-daily-status', { method: 'POST', body: { registration_id: a.registration_id, date: d.date, status: e.target.value } });
                      say(r.ok, r.data.message);
                      e.target.value = '';
                      if (r.ok) sp.reload();
                    }}
                  >
                    <option value="">Set…</option>
                    <option value="present">Present</option>
                    <option value="leave">Leave</option>
                    <option value="absent">Absent</option>
                  </select>
                </td>
              )}
            </tr>
          ))}
        </Table>
      </Card>

      <Card title={<span className="flex items-center gap-1.5"><ClipboardCheck className="w-4 h-4" /> Assessments</span>}>
        <Table head={['Intern', 'Week', 'Mentors (W1–W4)', 'Pre-eval', 'Weekly evaluations', 'Final', '']} isEmpty={!d.interns.length} empty="No interns to show.">
          {d.interns.map((r: any) => (
            <tr key={r.id} className="align-top">
              <td className="px-4 py-2"><p className="font-bold">{r.full_name}</p><p className="text-slate-400">{r.college}</p></td>
              <td className="px-4 py-2">Week {r.week.week}<br /><span className="text-slate-400">Day {Math.min(r.progress.days_elapsed, 24)}/24</span></td>
              <td className="px-4 py-2 text-slate-600">{r.mentors.map((m: string | null, i: number) => <div key={i} className={r.week.week === i + 1 ? 'font-bold text-slate-900' : ''}>W{i + 1}: {m ? d.mentor_names[m] || '—' : '—'}</div>)}</td>
              <td className="px-4 py-2">{r.pre_evaluation ? <button className="text-blue-600 underline" onClick={() => setDetail({ id: r.id, type: 'pre' })}>{r.pre_evaluation.total_marks}/20</button> : '—'}</td>
              <td className="px-4 py-2">
                {r.weekly.length ? r.weekly.map((w: any) => <button key={w.id} className="block text-blue-600 underline text-left" onClick={() => setDetail({ id: r.id, type: 'weekly', evalId: w.id })}>W{w.week_number} {WEEKLY_TITLES[w.eval_type]} ({w.final_score})</button>) : '—'}
              </td>
              <td className="px-4 py-2">{r.final_assessment?.submitted_at ? <button className="text-blue-600 underline" onClick={() => setDetail({ id: r.id, type: 'final' })}>{r.final_assessment.score}/{r.final_assessment.total_questions}</button> : '—'}</td>
              <td className="px-4 py-2 whitespace-nowrap">
                {d.can_evaluate && (
                  <>
                    <button className={btn.primary} onClick={() => setEvalFor(r)}>Evaluate</button>
                    <button className={btn.secondary + ' ml-1'} onClick={() => setBasisFor(r)}>Basis</button>
                  </>
                )}
              </td>
            </tr>
          ))}
        </Table>
      </Card>
      {evalFor && <WeeklyEvaluationModal intern={evalFor} d={d} onClose={() => setEvalFor(null)} onDone={(t) => { setEvalFor(null); say(true, t); sp.reload(); }} />}
      {basisFor && <BasisModal intern={basisFor} onClose={() => setBasisFor(null)} onDone={(ok, t) => { say(ok, t); if (ok) { setBasisFor(null); sp.reload(); } }} />}
      {detail && <AssessmentDetailModal registrationId={detail.id} type={detail.type} id={detail.evalId} onClose={() => setDetail(null)} />}
    </div>
  );
};

const WeeklyEvaluationModal: React.FC<{ intern: any; d: any; onClose: () => void; onDone: (t: string) => void }> = ({ intern, d, onClose, onDone }) => {
  const done = new Set(intern.weekly.map((w: any) => `${w.eval_type}:${w.week_number}`));
  const firstOpen = Object.values(d.weekly_types as Record<string, string>).find((t) => !done.has(`${t}:${intern.week.week}`)) || 'sports_science';
  const [evalType, setEvalType] = useState<string>(firstOpen);
  const [week, setWeek] = useState<number>(intern.week.week);
  const [evalDate, setEvalDate] = useState<string>(d.today);
  const [mentor, setMentor] = useState<string>(d.my_name);
  const [ratings, setRatings] = useState<Record<string, number>>({});
  const [comments, setComments] = useState<Record<string, string>>({});
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const weeklyKey = Object.keys(d.weekly_types).find((k) => d.weekly_types[k] === evalType) as string;
  const rubric = d.weekly_config[weeklyKey];
  const total = Object.values(ratings).reduce((a, b) => a + b, 0);
  return (
    <Modal title={`Weekly evaluation · ${intern.full_name}`} onClose={onClose} wide>
      <form
        className="space-y-4 text-xs"
        onSubmit={async (e) => {
          e.preventDefault();
          setBusy(true);
          setErr('');
          const r = await internApi('weekly-evaluation', { method: 'POST', body: { registration_id: intern.id, eval_type: evalType, week_number: week, eval_date: evalDate, mentor_name: mentor, ratings, comments } });
          setBusy(false);
          if (r.ok) onDone(`${r.data.message} Score ${r.data.final_score}.`);
          else setErr(r.data.message || 'Could not save.');
        }}
      >
        <div className="grid sm:grid-cols-4 gap-2">
          <div>
            <label className={label} htmlFor="we-type">Evaluation</label>
            <select id="we-type" className={input} value={evalType} onChange={(e) => { setEvalType(e.target.value); setRatings({}); setComments({}); }}>
              {Object.entries(d.weekly_types as Record<string, string>).map(([k, t]) => <option key={t} value={t}>{d.weekly_config[k]?.display_title || WEEKLY_TITLES[t]}</option>)}
            </select>
          </div>
          <div><label className={label} htmlFor="we-week">Week</label><select id="we-week" className={input} value={week} onChange={(e) => setWeek(Number(e.target.value))}>{[1, 2, 3, 4].map((w) => <option key={w} value={w}>Week {w}</option>)}</select></div>
          <div><label className={label} htmlFor="we-date">Date</label><input id="we-date" type="date" className={input} value={evalDate} onChange={(e) => setEvalDate(e.target.value)} /></div>
          <div><label className={label} htmlFor="we-mentor">Mentor</label><input id="we-mentor" className={input} value={mentor} onChange={(e) => setMentor(e.target.value)} /></div>
        </div>
        {done.has(`${evalType}:${week}`) ? (
          <Notice kind="error">This week's evaluation is already completed and cannot be edited.</Notice>
        ) : (
          <>
            {(rubric?.groups || []).map((g: any) => (
              <fieldset key={g.title} className="space-y-1">
                <legend className="font-extrabold text-slate-900 mb-1">{g.title}</legend>
                {g.items.map((it: any) => (
                  <div key={it.field} className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 py-1">
                    <span className="text-slate-700">{it.label}</span>
                    <div className="flex gap-1" role="radiogroup" aria-label={it.label}>
                      {[1, 2, 3, 4, 5].map((n) => (
                        <label key={n} className={`w-7 h-7 flex items-center justify-center rounded-lg border cursor-pointer font-bold ${ratings[it.field] === n ? 'bg-blue-600 border-blue-600 text-white' : 'border-slate-200'}`}>
                          <input type="radio" className="sr-only" name={it.field} required checked={ratings[it.field] === n} onChange={() => setRatings({ ...ratings, [it.field]: n })} />
                          {n}
                        </label>
                      ))}
                    </div>
                  </div>
                ))}
              </fieldset>
            ))}
            {(d.comment_fields[evalType] || []).map(([f, l]: [string, string]) => (
              <div key={f}><label className={label} htmlFor={`wc-${f}`}>{l}</label><textarea id={`wc-${f}`} rows={2} className={input} value={comments[f] || ''} onChange={(e) => setComments({ ...comments, [f]: e.target.value })} /></div>
            ))}
            <p className="font-bold text-slate-800">Total: {total}</p>
            {err && <Notice kind="error">{err}</Notice>}
            <button type="submit" className={btn.primary} disabled={busy}>{busy ? 'Saving…' : 'Submit evaluation'}</button>
            <p className="text-slate-500">Evaluations cannot be edited after submission.</p>
          </>
        )}
      </form>
    </Modal>
  );
};

const BasisModal: React.FC<{ intern: any; onClose: () => void; onDone: (ok: boolean, t?: string) => void }> = ({ intern, onClose, onDone }) => {
  const [type, setType] = useState('weekly_1');
  const [basis, setBasis] = useState('');
  const history = (intern.specialist_assessments || []).filter((a: any) => a.assessment_type === type);
  const send = async (action: 'basis' | 'complete') => {
    const r = await internApi('specialist-assessment', { method: 'POST', body: { registration_id: intern.id, assessment_type: type, action, basis } });
    onDone(r.ok, r.data.message);
  };
  return (
    <Modal title={`Assessment basis · ${intern.full_name}`} onClose={onClose}>
      <div className="space-y-3 text-xs">
        <div>
          <label className={label} htmlFor="ba-type">Assessment</label>
          <select id="ba-type" className={input} value={type} onChange={(e) => setType(e.target.value)}>
            {['weekly_1', 'weekly_2', 'weekly_3', 'weekly_4', 'final'].map((t) => <option key={t} value={t}>{t.replace('_', ' ')}</option>)}
          </select>
        </div>
        {history.length > 0 && (
          <ul className="space-y-1">
            {history.map((h: any, i: number) => <li key={i} className="p-2 rounded-lg bg-slate-50">{h.basis || '(marked complete)'} <span className="text-slate-400">· {fmtDate(h.created_at)}{h.completed_at ? ' · completed' : ''}</span></li>)}
          </ul>
        )}
        <textarea rows={4} className={input} aria-label="Basis of assessment" placeholder="Basis of the assessment" value={basis} onChange={(e) => setBasis(e.target.value)} />
        <div className="flex gap-2">
          <button className={btn.primary} onClick={() => send('basis')}>Save basis</button>
          <button className={btn.success} onClick={() => send('complete')}>Mark complete</button>
        </div>
      </div>
    </Modal>
  );
};
