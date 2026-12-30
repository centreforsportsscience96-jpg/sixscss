import React, { useEffect, useState } from 'react';
import { CalendarOff, ClipboardList, Copy, Link2, Plus, School, Trash2 } from 'lucide-react';
import { Badge, Card, Loading, Notice, Table, btn, fmtDate, input, internApi, label, useInternData } from './shared';

/**
 * Internship programme settings (legacy internship_batch_link.php, start_batch.php, internship_holidays.php,
 * coordinator_assessment_settings.php, college management in internship_coordinator.php).
 */
export type ProgrammeSection = 'batch_link' | 'assessments' | 'colleges' | 'holidays';

type Flash = { kind: 'error' | 'success'; text: string } | null;

export const ProgrammeSettings: React.FC<{ section: ProgrammeSection }> = ({ section }) => {
  const [flash, setFlash] = useState<Flash>(null);
  const say = (ok: boolean, text?: string) => setFlash({ kind: ok ? 'success' : 'error', text: text || (ok ? 'Saved.' : 'Something went wrong.') });
  return (
    <div className="space-y-4">
      {flash && <Notice kind={flash.kind} onClose={() => setFlash(null)}>{flash.text}</Notice>}
      {section === 'batch_link' && <BatchLink say={say} />}
      {section === 'assessments' && <AssessmentConfig say={say} />}
      {section === 'colleges' && <Colleges say={say} />}
      {section === 'holidays' && <Holidays say={say} />}
    </div>
  );
};

export function registrationLinkFor(slug: string) {
  return `${window.location.origin}/?form=register&batch=${encodeURIComponent(slug)}`;
}

// ---------------------------------------------------------------------------------------------------------
const BatchLink: React.FC<{ say: (ok: boolean, t?: string) => void }> = ({ say }) => {
  const [month, setMonth] = useState('');
  const data = useInternData<any>('batch-link', { month });
  const [startDates, setStartDates] = useState<Record<string, string>>({});
  if (data.loading && !data.data) return <Loading />;
  if (data.error) return <Notice kind="error">{data.error}</Notice>;
  const d = data.data;
  const link = registrationLinkFor(d.slug);
  return (
    <Card title={<span className="flex items-center gap-1.5"><Link2 className="w-4 h-4" /> Internship batch link</span>} actions={<input type="month" className={input + ' w-44'} aria-label="Batch month" value={month || d.month} onChange={(e) => setMonth(e.target.value)} />}>
      <div className="space-y-4 text-xs">
        <p className="text-slate-600">Interns who register through this link join batch <b>NNN/{d.slug}</b>. Each batch takes {d.capacity} interns; the next number opens automatically when it is full. Interns registering without the link get a college batch code instead.</p>
        <div className="flex gap-2">
          <input className={input + ' font-mono'} readOnly value={link} aria-label="Registration link" onFocus={(e) => e.target.select()} />
          <button
            className={btn.primary}
            onClick={async () => {
              try {
                await navigator.clipboard.writeText(link);
                say(true, 'Link copied.');
              } catch {
                say(false, 'Copy failed; select the link and copy it manually.');
              }
            }}
          >
            <Copy className="w-3.5 h-3.5" /> Copy
          </button>
        </div>
        <Table head={['Batch', 'Interns', 'Start date', '']} isEmpty={!d.batches.length} empty="No interns have registered through the link for this month yet.">
          {d.batches.map((b: any) => (
            <tr key={b.batch_code}>
              <td className="px-4 py-2 font-mono font-bold">{b.batch_code}</td>
              <td className="px-4 py-2">{b.count} / {d.capacity}</td>
              <td className="px-4 py-2">{b.start_date ? fmtDate(b.start_date) : <Badge tone="amber">Not started</Badge>}</td>
              <td className="px-4 py-2">
                <div className="flex gap-2 items-center">
                  <input type="date" className={input + ' w-40'} aria-label={`Start date for ${b.batch_code}`} value={startDates[b.batch_code] || b.start_date || ''} onChange={(e) => setStartDates({ ...startDates, [b.batch_code]: e.target.value })} />
                  <button
                    className={btn.secondary}
                    onClick={async () => {
                      const r = await internApi('batch-start', { method: 'POST', body: { batch_code: b.batch_code, start_date: startDates[b.batch_code] || undefined } });
                      say(r.ok, r.data.message);
                      if (r.ok) data.reload();
                    }}
                  >
                    {b.start_date ? 'Change start' : 'Start batch'}
                  </button>
                </div>
              </td>
            </tr>
          ))}
        </Table>
        <p className="text-slate-500">The start date sets Day 1 for weekly mentor rotation. Without it, each intern's week counts from their registration date.</p>
      </div>
    </Card>
  );
};

// ---------------------------------------------------------------------------------------------------------
type McqRow = { section: string; question: string; A: string; B: string; C: string; D: string; answer: string; marks?: number };

const AssessmentConfig: React.FC<{ say: (ok: boolean, t?: string) => void }> = ({ say }) => {
  const cfg = useInternData<any>('assessment-config');
  const [which, setWhich] = useState<'pre_evaluation' | 'final_assessment' | 'weekly_assessments'>('pre_evaluation');
  const [pre, setPre] = useState<McqRow[]>([]);
  const [sub21, setSub21] = useState('');
  const [sub22, setSub22] = useState('');
  const [fin, setFin] = useState<McqRow[]>([]);
  const [weekly, setWeekly] = useState<any>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (!cfg.data) return;
    setPre(cfg.data.pre_evaluation.rows);
    setSub21(cfg.data.pre_evaluation.subjective?.[21] || '');
    setSub22(cfg.data.pre_evaluation.subjective?.[22] || '');
    setFin(cfg.data.final_assessment.rows);
    setWeekly(cfg.data.weekly_assessments);
  }, [cfg.data]);
  if (cfg.loading && !cfg.data) return <Loading />;
  if (cfg.error) return <Notice kind="error">{cfg.error}</Notice>;

  const save = async () => {
    setBusy(true);
    const body =
      which === 'pre_evaluation'
        ? { type: which, rows: pre, subjective_21: sub21, subjective_22: sub22 }
        : which === 'final_assessment'
          ? { type: which, rows: fin }
          : { type: which, weekly };
    const r = await internApi('assessment-config', { method: 'POST', body });
    setBusy(false);
    say(r.ok, r.data.message);
    if (r.ok) cfg.reload();
  };

  const McqEditor: React.ReactNode = (() => {
    const rows = which === 'pre_evaluation' ? pre : fin;
    const set = which === 'pre_evaluation' ? setPre : setFin;
    const update = (i: number, k: keyof McqRow, v: string) => set(rows.map((r, j) => (j === i ? { ...r, [k]: v } : r)));
    return (
      <div className="space-y-3">
        {which === 'pre_evaluation' && (
          <p className={`text-xs font-bold ${pre.filter((r) => r.question.trim()).length === 20 ? 'text-emerald-700' : 'text-red-600'}`}>
            {pre.filter((r) => r.question.trim()).length} of exactly 20 multiple-choice questions.
          </p>
        )}
        {rows.map((r, i) => (
          <div key={i} className="p-3 rounded-xl border border-slate-200 space-y-2">
            <div className="flex gap-2 items-start">
              <span className="font-bold text-slate-500 pt-2 w-6">{i + 1}.</span>
              <div className="flex-1 grid sm:grid-cols-[180px_1fr] gap-2">
                <input className={input} aria-label={`Question ${i + 1} section`} placeholder="Section" value={r.section} onChange={(e) => update(i, 'section', e.target.value)} />
                <input className={input} aria-label={`Question ${i + 1} text`} placeholder="Question" value={r.question} onChange={(e) => update(i, 'question', e.target.value)} />
              </div>
              <button className="p-2 text-red-600 hover:bg-red-50 rounded-lg" aria-label={`Remove question ${i + 1}`} onClick={() => set(rows.filter((_, j) => j !== i))}><Trash2 className="w-3.5 h-3.5" /></button>
            </div>
            <div className="grid sm:grid-cols-2 gap-2 pl-8">
              {(['A', 'B', 'C', 'D'] as const).map((o) => (
                <input key={o} className={input} aria-label={`Question ${i + 1} option ${o}`} placeholder={`Option ${o}`} value={r[o]} onChange={(e) => update(i, o, e.target.value)} />
              ))}
            </div>
            <div className="flex gap-3 pl-8 items-center text-xs">
              <label className="flex items-center gap-1.5">Correct
                <select className={input + ' w-16'} value={r.answer} onChange={(e) => update(i, 'answer', e.target.value)}>
                  {['A', 'B', 'C', 'D'].map((o) => <option key={o}>{o}</option>)}
                </select>
              </label>
            </div>
          </div>
        ))}
        <button className={btn.secondary} onClick={() => set([...rows, { section: rows[rows.length - 1]?.section || '', question: '', A: '', B: '', C: '', D: '', answer: 'A', marks: 1 }])}><Plus className="w-3.5 h-3.5" /> Add question</button>
        {which === 'pre_evaluation' && (
          <div className="grid gap-2">
            <div><label className={label} htmlFor="sub21">Written question 21</label><input id="sub21" className={input} value={sub21} onChange={(e) => setSub21(e.target.value)} /></div>
            <div><label className={label} htmlFor="sub22">Written question 22</label><input id="sub22" className={input} value={sub22} onChange={(e) => setSub22(e.target.value)} /></div>
          </div>
        )}
      </div>
    );
  })();

  return (
    <Card
      title={<span className="flex items-center gap-1.5"><ClipboardList className="w-4 h-4" /> Assessment settings</span>}
      actions={
        <>
          <select className={input + ' w-52'} aria-label="Assessment" value={which} onChange={(e) => setWhich(e.target.value as any)}>
            <option value="pre_evaluation">Pre-evaluation</option>
            <option value="final_assessment">Final assessment</option>
            <option value="weekly_assessments">Weekly evaluation rubrics</option>
          </select>
          <button className={btn.primary} disabled={busy} onClick={save}>{busy ? 'Saving…' : 'Save'}</button>
        </>
      }
    >
      <div className="text-xs">
        {which !== 'weekly_assessments' ? (
          McqEditor
        ) : (
          weekly && (
            <div className="space-y-5">
              <p className="text-slate-500">Rename the rubric titles and items. The rated fields themselves are fixed so past evaluations stay comparable.</p>
              {Object.keys(weekly).map((wk) => (
                <div key={wk} className="p-3 rounded-xl border border-slate-200 space-y-2">
                  <div>
                    <label className={label} htmlFor={`wt-${wk}`}>{wk.replace('_', ' ')} title</label>
                    <input id={`wt-${wk}`} className={input} value={weekly[wk].display_title} onChange={(e) => setWeekly({ ...weekly, [wk]: { ...weekly[wk], display_title: e.target.value } })} />
                  </div>
                  {weekly[wk].groups.map((g: any, gi: number) => (
                    <div key={gi} className="pl-3 border-l-2 border-slate-100 space-y-1">
                      <input
                        className={input + ' font-bold'}
                        aria-label={`${wk} group ${gi + 1} title`}
                        value={g.title}
                        onChange={(e) => setWeekly({ ...weekly, [wk]: { ...weekly[wk], groups: weekly[wk].groups.map((x: any, j: number) => (j === gi ? { ...x, title: e.target.value } : x)) } })}
                      />
                      {g.items.map((it: any, ii: number) => (
                        <input
                          key={it.field}
                          className={input}
                          aria-label={`${wk} ${it.field} label`}
                          value={it.label}
                          onChange={(e) =>
                            setWeekly({
                              ...weekly,
                              [wk]: {
                                ...weekly[wk],
                                groups: weekly[wk].groups.map((x: any, j: number) => (j === gi ? { ...x, items: x.items.map((y: any, k: number) => (k === ii ? { ...y, label: e.target.value } : y)) } : x)),
                              },
                            })
                          }
                        />
                      ))}
                    </div>
                  ))}
                </div>
              ))}
            </div>
          )
        )}
      </div>
    </Card>
  );
};

// ---------------------------------------------------------------------------------------------------------
const emptyCollege = { id: 0, college_name: '', coordinator_name: '', coordinator_phone: '', coordinator_email: '' };

const Colleges: React.FC<{ say: (ok: boolean, t?: string) => void }> = ({ say }) => {
  const list = useInternData<any>('colleges');
  const [form, setForm] = useState<typeof emptyCollege>(emptyCollege);
  const send = async (body: any) => {
    const r = await internApi('colleges-admin', { method: 'POST', body });
    say(r.ok, r.data.message);
    if (r.ok) {
      setForm(emptyCollege);
      list.reload();
    }
  };
  return (
    <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
      <Card title={<span className="flex items-center gap-1.5"><School className="w-4 h-4" /> Colleges</span>}>
        {list.loading ? (
          <Loading />
        ) : (
          <Table head={['College', 'Coordinator', 'Phone', 'E-mail', '']} isEmpty={!list.data?.colleges?.length} empty="No colleges yet.">
            {(list.data?.colleges || []).map((c: any) => (
              <tr key={c.id}>
                <td className="px-4 py-2 font-bold">{c.college_name}</td>
                <td className="px-4 py-2">{c.coordinator_name || '—'}</td>
                <td className="px-4 py-2">{c.coordinator_phone || '—'}</td>
                <td className="px-4 py-2">{c.coordinator_email || '—'}</td>
                <td className="px-4 py-2 whitespace-nowrap">
                  <button className={btn.secondary} onClick={() => setForm({ ...emptyCollege, ...c })}>Edit</button>
                  <button className={btn.secondary + ' ml-1 text-red-600'} onClick={() => window.confirm(`Remove ${c.college_name}? Existing intern registrations keep their college text.`) && send({ action: 'delete', id: c.id })}>Remove</button>
                </td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
      <Card title={form.id ? 'Edit college' : 'Add college'}>
        <form className="space-y-2 text-xs" onSubmit={(e) => { e.preventDefault(); void send({ action: 'save', ...form }); }}>
          {([['college_name', 'College name'], ['coordinator_name', 'Coordinator name'], ['coordinator_phone', 'Coordinator phone'], ['coordinator_email', 'Coordinator e-mail']] as const).map(([k, l]) => (
            <div key={k}>
              <label className={label} htmlFor={`col-${k}`}>{l}</label>
              <input id={`col-${k}`} className={input} required={k === 'college_name'} type={k === 'coordinator_email' ? 'email' : 'text'} value={(form as any)[k] || ''} onChange={(e) => setForm({ ...form, [k]: e.target.value })} />
            </div>
          ))}
          <div className="flex gap-2">
            <button type="submit" className={btn.primary}>{form.id ? 'Update' : 'Add'}</button>
            {form.id > 0 && <button type="button" className={btn.secondary} onClick={() => setForm(emptyCollege)}>Cancel</button>}
          </div>
        </form>
      </Card>
    </div>
  );
};

// ---------------------------------------------------------------------------------------------------------
const Holidays: React.FC<{ say: (ok: boolean, t?: string) => void }> = ({ say }) => {
  const [month, setMonth] = useState('');
  const hub = useInternData<any>('hub', { month });
  const [batch, setBatch] = useState<number>(0);
  const [dates, setDates] = useState<string[]>([]);
  const [newDate, setNewDate] = useState('');
  const batches: any[] = hub.data?.batches || [];
  const current = batches.find((b) => b.batch_number === batch);
  useEffect(() => {
    if (current) setDates(current.holidays);
  }, [current]);
  if (hub.loading && !hub.data) return <Loading />;
  if (hub.error) return <Notice kind="error">{hub.error}</Notice>;
  return (
    <Card title={<span className="flex items-center gap-1.5"><CalendarOff className="w-4 h-4" /> Internship holidays</span>} actions={<input type="month" className={input + ' w-44'} aria-label="Cohort month" value={month || hub.data.month} onChange={(e) => { setMonth(e.target.value); setBatch(0); }} />}>
      <div className="space-y-3 text-xs">
        <p className="text-slate-600">Holidays push the weekly mentor rotation forward for a batch. Only dates inside the batch's 24-day window are kept; Sundays are already excluded.</p>
        <div>
          <label className={label} htmlFor="hol-batch">Batch</label>
          <select id="hol-batch" className={input + ' w-72'} value={batch} onChange={(e) => setBatch(Number(e.target.value))}>
            <option value={0}>Choose a batch…</option>
            {batches.map((b) => <option key={b.batch_number} value={b.batch_number}>Batch {b.batch_number} · {fmtDate(b.period_start)} → {fmtDate(b.window_end)} · {b.count} intern(s)</option>)}
          </select>
        </div>
        {current && (
          <>
            <div className="flex flex-wrap gap-2">
              {dates.length ? dates.map((d) => (
                <span key={d} className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-100 font-bold">
                  {d}
                  <button aria-label={`Remove ${d}`} onClick={() => setDates(dates.filter((x) => x !== d))}><Trash2 className="w-3 h-3 text-red-600" /></button>
                </span>
              )) : <span className="text-slate-400">No holidays.</span>}
            </div>
            <div className="flex gap-2 items-end">
              <div><label className={label} htmlFor="hol-new">Add date</label><input id="hol-new" type="date" min={current.period_start} max={current.window_end} className={input} value={newDate} onChange={(e) => setNewDate(e.target.value)} /></div>
              <button className={btn.secondary} onClick={() => { if (newDate && !dates.includes(newDate)) setDates([...dates, newDate].sort()); setNewDate(''); }}>Add</button>
              <button
                className={btn.primary}
                onClick={async () => {
                  const r = await internApi('holidays', { method: 'POST', body: { batch_number: batch, dates } });
                  say(r.ok, r.data.message);
                  if (r.ok) hub.reload();
                }}
              >
                Save holidays
              </button>
            </div>
          </>
        )}
      </div>
    </Card>
  );
};

