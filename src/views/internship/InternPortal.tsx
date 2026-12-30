import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Award, BookOpen, CalendarCheck, Clock, FileText, GraduationCap, MapPin, Timer, Upload, User } from 'lucide-react';
import {
  AssessmentDetailModal,
  Badge,
  Card,
  Loading,
  Notice,
  Table,
  WEEKLY_TITLES,
  btn,
  fileToBase64,
  fmtDate,
  fmtTime,
  input,
  internApi,
  label,
  openHtmlWindow,
  useInternData,
} from './shared';

/**
 * Intern login (legacy intern_dashboard.php, intern_attendance.php, intern_internship_program.php,
 * intern_pre_evaluation.php, intern_final_assessment.php, intern_feedback_view.php, intern_my_certificate.php,
 * intern_edit_profile.php, intern_upload_documents.php). All data comes from /api/intern/*.
 */
export const InternPortal: React.FC<{ tab: 'dashboard' | 'attendance' | 'program' }> = ({ tab }) => {
  const me = useInternData<any>('me');
  if (me.loading && !me.data) return <Loading />;
  if (me.error) return <Notice kind="error">{me.error}</Notice>;
  const d = me.data;
  return (
    <div className="space-y-5">
      <div className="flex items-center gap-2">
        <GraduationCap className="w-6 h-6 text-amber-600" />
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            {tab === 'attendance' ? 'My Attendance' : tab === 'program' ? 'Internship Program' : `Welcome, ${d.intern.full_name}`}
          </h2>
          <p className="text-2xs text-slate-500">
            {d.intern.athlete_uid} · Batch {d.intern.batch_code || '—'} · {d.intern.college || '—'}
          </p>
        </div>
      </div>
      {tab === 'dashboard' && <Dashboard d={d} reload={me.reload} />}
      {tab === 'attendance' && <Attendance d={d} reload={me.reload} />}
      {tab === 'program' && <Program d={d} reload={me.reload} />}
    </div>
  );
};

// ---------------------------------------------------------------------------------------------------------
const Dashboard: React.FC<{ d: any; reload: () => void }> = ({ d, reload }) => {
  const pct = Math.min(100, Math.round((d.progress.days_elapsed / d.progress.total_days) * 100));
  return (
    <div className="grid gap-5 lg:grid-cols-3">
      <Card title="Programme progress" className="lg:col-span-2">
        <div className="space-y-3 text-xs">
          <div className="flex flex-wrap gap-4">
            <Stat label="Day" value={`${Math.min(d.progress.days_elapsed, d.progress.total_days)} of ${d.progress.total_days}`} />
            <Stat label="Current week" value={`Week ${d.week.week}`} hint={`Days ${d.week.day_start}–${d.week.day_end}`} />
            <Stat label="Programme ends" value={fmtDate(d.progress.period_end)} />
            <Stat label="Days present" value={String(d.attendance.days_present)} />
          </div>
          <div className="h-2 bg-slate-100 rounded-full overflow-hidden" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100}>
            <div className="h-full bg-amber-500" style={{ width: `${pct}%` }} />
          </div>
          <p className="text-slate-500">24 working days counted from your registration date, Sundays excluded.</p>
        </div>
      </Card>
      <Card title="Milestones">
        <ul className="space-y-2 text-xs">
          <Milestone done={Boolean(d.pre_evaluation)} label="Pre-evaluation" detail={d.pre_evaluation ? `${d.pre_evaluation.total_marks}/${d.pre_evaluation.out_of}` : 'Pending'} />
          {['sports_science', 'sports_physio', 'clinical_physio', 'snc'].map((t, i) => {
            const w = d.weekly_evaluations.find((x: any) => x.eval_type === t);
            return <Milestone key={t} done={Boolean(w)} label={`Weekly ${i + 1} · ${WEEKLY_TITLES[t]}`} detail={w ? `Score ${w.final_score}` : 'Pending'} />;
          })}
          <Milestone done={Boolean(d.final_assessment.submitted_at)} label="Final assessment" detail={d.final_assessment.submitted_at ? `${d.final_assessment.score}/${d.final_assessment.total_questions}` : d.final_assessment.eligible ? 'Open' : 'After day 24'} />
          <Milestone done={d.certificate.issued} label="Certificate" detail={d.certificate.issued ? `Issued ${fmtDate(d.certificate.issued_at)}` : 'Not issued'} />
        </ul>
      </Card>
      <Card title="My mentors" className="lg:col-span-1">
        <ul className="space-y-1.5 text-xs">
          {d.mentors.map((m: any) => (
            <li key={m.week} className={`flex justify-between ${m.week === d.week.week ? 'font-bold text-slate-900' : 'text-slate-600'}`}>
              <span>Week {m.week}</span>
              <span>{m.name || 'Not assigned'}</span>
            </li>
          ))}
        </ul>
      </Card>
      <ProfileCard d={d} reload={reload} />
      <DocumentsCard d={d} reload={reload} />
    </div>
  );
};

const Stat: React.FC<{ label: string; value: string; hint?: string }> = ({ label: l, value, hint }) => (
  <div className="min-w-[110px]">
    <p className="text-2xs font-bold text-slate-500 uppercase tracking-wide">{l}</p>
    <p className="text-lg font-extrabold text-slate-900">{value}</p>
    {hint && <p className="text-2xs text-slate-400">{hint}</p>}
  </div>
);

const Milestone: React.FC<{ done: boolean; label: string; detail: string }> = ({ done, label: l, detail }) => (
  <li className="flex items-center justify-between gap-2">
    <span className="text-slate-700">{l}</span>
    <Badge tone={done ? 'green' : 'slate'}>{detail}</Badge>
  </li>
);

const PROFILE_FIELDS: Array<[string, string, string?]> = [
  ['full_name', 'Full name'],
  ['phone', 'Phone'],
  ['dob', 'Date of birth', 'date'],
  ['gender', 'Gender'],
  ['blood_group', 'Blood group'],
  ['address', 'Address'],
  ['state', 'State'],
  ['postal_code', 'PIN code'],
  ['college', 'College'],
  ['course_type', 'Course'],
  ['degree_year', 'Year'],
];

const ProfileCard: React.FC<{ d: any; reload: () => void }> = ({ d, reload }) => {
  const [edit, setEdit] = useState(false);
  const [form, setForm] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const start = () => {
    setForm(Object.fromEntries(PROFILE_FIELDS.map(([k]) => [k, d.intern[k] ? String(d.intern[k]).slice(0, k === 'dob' ? 10 : 500) : ''])));
    setEdit(true);
  };
  const save = async () => {
    setBusy(true);
    const r = await internApi('profile', { method: 'POST', body: form });
    setBusy(false);
    setMsg({ kind: r.ok ? 'success' : 'error', text: r.data.message || '' });
    if (r.ok) {
      setEdit(false);
      reload();
    }
  };
  return (
    <Card title={<span className="flex items-center gap-1.5"><User className="w-4 h-4" /> My profile</span>} actions={!edit && <button className={btn.secondary} onClick={start}>Edit</button>}>
      <div className="space-y-2 text-xs">
        {msg && <Notice kind={msg.kind} onClose={() => setMsg(null)}>{msg.text}</Notice>}
        {d.intern.photo_url && <img src={d.intern.photo_url} alt="Passport photograph" className="w-20 h-24 object-cover rounded-lg border border-slate-200" />}
        {edit ? (
          <>
            {PROFILE_FIELDS.map(([k, l, type]) => (
              <div key={k}>
                <label className={label} htmlFor={`pf-${k}`}>{l}</label>
                <input id={`pf-${k}`} type={type || 'text'} className={input} value={form[k] || ''} onChange={(e) => setForm({ ...form, [k]: e.target.value })} />
              </div>
            ))}
            <p className="text-slate-500">E-mail ({d.intern.email || '—'}) can only be changed by the front desk.</p>
            <div className="flex gap-2">
              <button className={btn.primary} disabled={busy} onClick={save}>Save</button>
              <button className={btn.secondary} onClick={() => setEdit(false)}>Cancel</button>
            </div>
          </>
        ) : (
          <dl className="grid grid-cols-2 gap-x-3 gap-y-1">
            {[['Email', d.intern.email], ['Phone', d.intern.phone], ['Course', d.intern.course_type], ['Year', d.intern.degree_year], ['Coordinator', d.intern.coord_name], ['Aadhaar', d.intern.aadhaar_number]].map(([k, v]) => (
              <React.Fragment key={k}>
                <dt className="text-slate-500">{k}</dt>
                <dd className="text-slate-800 font-medium break-words">{v || '—'}</dd>
              </React.Fragment>
            ))}
          </dl>
        )}
      </div>
    </Card>
  );
};

const DocumentsCard: React.FC<{ d: any; reload: () => void }> = ({ d, reload }) => {
  const [msg, setMsg] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const upload = async (file?: File | null) => {
    if (!file) return;
    if (file.size > 50 * 1024) {
      setMsg({ kind: 'error', text: `The file is ${(file.size / 1024).toFixed(1)} KB; the limit is 50 KB.` });
      return;
    }
    setBusy(true);
    const r = await internApi('noc', { method: 'POST', body: { file_base64: await fileToBase64(file) } });
    setBusy(false);
    setMsg({ kind: r.ok ? 'success' : 'error', text: r.data.message || '' });
    if (r.ok) reload();
  };
  return (
    <Card title={<span className="flex items-center gap-1.5"><Upload className="w-4 h-4" /> Documents</span>}>
      <div className="space-y-2 text-xs">
        {msg && <Notice kind={msg.kind} onClose={() => setMsg(null)}>{msg.text}</Notice>}
        <p>
          NOC from college:{' '}
          {d.intern.noc_url ? (
            <a className="text-blue-600 font-bold underline" href={d.intern.noc_url} target="_blank" rel="noreferrer">View uploaded NOC</a>
          ) : (
            <Badge tone="amber">Not uploaded</Badge>
          )}{' '}
          {d.intern.noc_verified && <Badge tone="green">Verified</Badge>}
        </p>
        <label className={btn.secondary + ' cursor-pointer'}>
          {busy ? 'Uploading…' : d.intern.noc_url ? 'Replace NOC' : 'Upload NOC'}
          <input type="file" accept=".jpg,.jpeg,.pdf,image/jpeg,application/pdf" className="hidden" disabled={busy} onChange={(e) => upload(e.target.files?.[0])} />
        </label>
        <p className="text-slate-500">JPG or PDF, up to 50 KB.</p>
      </div>
    </Card>
  );
};

// ---------------------------------------------------------------------------------------------------------
function getPosition(): Promise<{ lat?: number; lng?: number }> {
  return new Promise((resolve) => {
    if (!navigator.geolocation) return resolve({});
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ lat: p.coords.latitude, lng: p.coords.longitude }),
      () => resolve({}),
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
    );
  });
}

const Attendance: React.FC<{ d: any; reload: () => void }> = ({ d, reload }) => {
  const history = useInternData<any>('attendance');
  const today = d.attendance.today;
  const [startType, setStartType] = useState('in_office');
  const [loc, setLoc] = useState(d.attendance.locations[0] || 'Other');
  const [otherLoc, setOtherLoc] = useState('');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  const location = loc === 'Other' ? otherLoc.trim() || 'Other' : loc;

  const send = async (action: string, extra: Record<string, any> = {}) => {
    setBusy(true);
    setMsg(null);
    const needsGps = action === 'switch_in_office' || (action === 'start' && extra.start_type === 'in_office');
    const pos = needsGps ? await getPosition() : {};
    const r = await internApi('attendance', { method: 'POST', body: { action, ...extra, ...pos } });
    setBusy(false);
    setMsg({ kind: r.ok ? 'success' : 'error', text: r.data.message || '' });
    if (r.ok) {
      setReason('');
      reload();
      history.reload();
    }
  };

  const LocationPicker = (
    <div className="grid sm:grid-cols-2 gap-2">
      <div>
        <label className={label} htmlFor="att-loc">Location</label>
        <select id="att-loc" className={input} value={loc} onChange={(e) => setLoc(e.target.value)}>
          {d.attendance.locations.map((l: string) => <option key={l}>{l}</option>)}
          <option>Other</option>
        </select>
      </div>
      {loc === 'Other' && (
        <div>
          <label className={label} htmlFor="att-other">Where are you?</label>
          <input id="att-other" className={input} value={otherLoc} onChange={(e) => setOtherLoc(e.target.value)} />
        </div>
      )}
    </div>
  );

  return (
    <div className="grid gap-5 lg:grid-cols-2">
      <Card title={<span className="flex items-center gap-1.5"><CalendarCheck className="w-4 h-4" /> Today · {fmtDate(d.today)}</span>}>
        <div className="space-y-3 text-xs">
          {msg && <Notice kind={msg.kind} onClose={() => setMsg(null)}>{msg.text}</Notice>}
          <p className="text-slate-600">
            Mark attendance between <b>{d.attendance.window.open_display}</b> and <b>{d.attendance.window.close_display}</b>. In Office at a configured centre needs your device location.
          </p>
          {!today ? (
            <>
              <div>
                <span className={label}>I am</span>
                <div className="flex flex-wrap gap-2">
                  {[['in_office', 'In Office'], ['out_of_office', 'Out of Office'], ['leave', 'On Leave']].map(([v, l]) => (
                    <label key={v} className={`px-3 py-1.5 rounded-xl border cursor-pointer font-bold ${startType === v ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-600'}`}>
                      <input type="radio" name="start_type" value={v} className="sr-only" checked={startType === v} onChange={() => setStartType(v)} />
                      {l}
                    </label>
                  ))}
                </div>
              </div>
              {startType !== 'leave' && LocationPicker}
              {startType === 'out_of_office' && (
                <div>
                  <label className={label} htmlFor="att-reason">Reason</label>
                  <textarea id="att-reason" rows={2} className={input} value={reason} onChange={(e) => setReason(e.target.value)} />
                </div>
              )}
              <button className={btn.primary} disabled={busy} onClick={() => send('start', { start_type: startType, location: startType === 'leave' ? '' : location, reason })}>
                <MapPin className="w-3.5 h-3.5" /> {busy ? 'Saving…' : 'Mark start of day'}
              </button>
            </>
          ) : (
            <div className="space-y-3">
              <p>
                Status: <Badge tone={today.start_type === 'leave' ? 'amber' : 'green'}>{today.start_type.replace(/_/g, ' ')}</Badge> since {fmtTime(today.start_ts)}
                {today.location ? ` · ${today.location}` : ''}
                {today.end_ts ? ` · day ended ${fmtTime(today.end_ts)}` : ''}
              </p>
              {!today.end_ts && today.start_type !== 'leave' && (
                <>
                  {today.start_type === 'in_office' ? (
                    <div className="space-y-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                      <p className="font-bold text-slate-700">Going out of office?</p>
                      {LocationPicker}
                      <textarea rows={2} className={input} placeholder="Reason" aria-label="Reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                      <button className={btn.secondary} disabled={busy} onClick={() => send('switch_out_of_office', { location, reason })}>Switch to Out of Office</button>
                    </div>
                  ) : (
                    <div className="space-y-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
                      <p className="font-bold text-slate-700">Back in the office?</p>
                      {LocationPicker}
                      <button className={btn.secondary} disabled={busy} onClick={() => send('switch_in_office', { location })}>Switch to In Office</button>
                    </div>
                  )}
                  <button className={btn.danger} disabled={busy} onClick={() => send('end')}>Mark End of Day</button>
                </>
              )}
            </div>
          )}
        </div>
      </Card>
      <Card title={<span className="flex items-center gap-1.5"><Clock className="w-4 h-4" /> History</span>}>
        {history.loading ? (
          <Loading />
        ) : (
          <Table head={['Date', 'Status', 'Start', 'Location', 'End']} isEmpty={!history.data?.rows?.length} empty="No attendance yet.">
            {(history.data?.rows || []).map((r: any) => (
              <tr key={r.attendance_date}>
                <td className="px-4 py-2">{fmtDate(r.attendance_date)}</td>
                <td className="px-4 py-2">{r.start_type.replace(/_/g, ' ')}</td>
                <td className="px-4 py-2">{fmtTime(r.start_ts)}</td>
                <td className="px-4 py-2">{r.location || '—'}</td>
                <td className="px-4 py-2">{fmtTime(r.end_ts)}</td>
              </tr>
            ))}
          </Table>
        )}
      </Card>
    </div>
  );
};

// ---------------------------------------------------------------------------------------------------------
const Program: React.FC<{ d: any; reload: () => void }> = ({ d, reload }) => {
  const [section, setSection] = useState<'pre' | 'final' | 'feedback' | 'certificate'>('pre');
  const tabs: Array<[typeof section, string, React.ElementType]> = [
    ['pre', 'Pre-evaluation', BookOpen],
    ['final', 'Final assessment', FileText],
    ['feedback', 'Feedback', Award],
    ['certificate', 'Certificate', GraduationCap],
  ];
  return (
    <div className="space-y-4">
      <div className="flex flex-wrap gap-2" role="tablist">
        {tabs.map(([id, l, Icon]) => (
          <button key={id} role="tab" aria-selected={section === id} onClick={() => setSection(id)} className={section === id ? btn.primary : btn.secondary}>
            <Icon className="w-3.5 h-3.5" /> {l}
          </button>
        ))}
      </div>
      {section === 'pre' && <PreEvaluation onDone={reload} />}
      {section === 'final' && <FinalAssessment d={d} onDone={reload} />}
      {section === 'feedback' && <Feedback d={d} onDone={reload} />}
      {section === 'certificate' && <Certificate d={d} />}
    </div>
  );
};

function useCountdown(seconds: number | null, onExpire: () => void) {
  const [left, setLeft] = useState<number | null>(seconds);
  const fired = useRef(false);
  useEffect(() => {
    setLeft(seconds);
    fired.current = false;
  }, [seconds]);
  useEffect(() => {
    if (left === null) return;
    if (left <= 0) {
      if (!fired.current) {
        fired.current = true;
        onExpire();
      }
      return;
    }
    const t = window.setTimeout(() => setLeft((s) => (s === null ? null : s - 1)), 1000);
    return () => window.clearTimeout(t);
  }, [left, onExpire]);
  return left;
}

const Clockface: React.FC<{ left: number | null }> = ({ left }) =>
  left === null ? null : (
    <span className={`inline-flex items-center gap-1 font-mono font-bold text-sm ${left < 120 ? 'text-red-600' : 'text-slate-800'}`} aria-live="polite">
      <Timer className="w-4 h-4" /> {String(Math.floor(left / 60)).padStart(2, '0')}:{String(left % 60).padStart(2, '0')}
    </span>
  );

const PreEvaluation: React.FC<{ onDone: () => void }> = ({ onDone }) => {
  const pe = useInternData<any>('pre-evaluation');
  const [started, setStarted] = useState(false);
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const answersRef = useRef(answers);
  answersRef.current = answers;

  const submit = useCallback(
    async (auto: boolean) => {
      setBusy(true);
      setMsg('');
      const r = await internApi('pre-evaluation', { method: 'POST', body: { ...answersRef.current, auto_submit: auto } });
      setBusy(false);
      if (!r.ok) {
        setMsg(r.data.message || 'Could not submit.');
        return;
      }
      pe.reload();
      onDone();
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    []
  );
  const left = useCountdown(started ? pe.data?.duration_seconds ?? 900 : null, () => void submit(true));

  if (pe.loading) return <Loading />;
  if (pe.error) return <Notice kind="error">{pe.error}</Notice>;
  const data = pe.data;
  if (data.submitted) {
    return (
      <Card title="Pre-evaluation result">
        <div className="space-y-3 text-xs">
          <p className="text-lg font-extrabold text-slate-900">
            {data.total_marks} / {data.out_of}
          </p>
          {data.auto_submitted && <Notice>Auto-submitted when the 15 minutes ran out.</Notice>}
          <ol className="grid sm:grid-cols-2 gap-1.5">
            {data.breakdown.map((b: any) => (
              <li key={b.number} className={`px-2 py-1 rounded-lg border ${b.correct ? 'border-emerald-200 bg-emerald-50' : 'border-red-200 bg-red-50'}`}>
                Q{b.number}: {b.correct ? 'Correct' : `Wrong — your answer: ${b.given ? `${b.given}. ${b.given_text}` : 'none'}`}
              </li>
            ))}
          </ol>
        </div>
      </Card>
    );
  }
  if (!started) {
    return (
      <Card title="Pre-evaluation">
        <div className="space-y-3 text-xs text-slate-600">
          <p>{data.question_count} multiple-choice questions (1 mark each) and 2 short written answers. You have 15 minutes; when the timer ends your answers are submitted automatically. You can take it once.</p>
          <button className={btn.primary} onClick={() => setStarted(true)}>Start pre-evaluation</button>
        </div>
      </Card>
    );
  }
  return (
    <Card title="Pre-evaluation" actions={<Clockface left={left} />}>
      <form
        className="space-y-5 text-xs"
        onSubmit={(e) => {
          e.preventDefault();
          void submit(false);
        }}
      >
        {data.sections.map((s: any) => (
          <fieldset key={s.title} className="space-y-3">
            <legend className="font-extrabold text-slate-900 mb-2">{s.title}</legend>
            {Object.keys(s.questions).sort((a, b) => Number(a) - Number(b)).map((n) => (
              <div key={n}>
                <p className="font-semibold text-slate-800 mb-1">{n}. {s.questions[n].text}</p>
                <div className="grid sm:grid-cols-2 gap-1">
                  {['A', 'B', 'C', 'D'].map((o) => (
                    <label key={o} className={`flex gap-2 items-start px-2 py-1.5 rounded-lg border cursor-pointer ${answers[`q${n}`] === o ? 'border-blue-500 bg-blue-50' : 'border-slate-200'}`}>
                      <input type="radio" name={`q${n}`} value={o} checked={answers[`q${n}`] === o} onChange={() => setAnswers({ ...answers, [`q${n}`]: o })} />
                      <span><b>{o}.</b> {s.questions[n].options?.[o]}</span>
                    </label>
                  ))}
                </div>
              </div>
            ))}
          </fieldset>
        ))}
        {[21, 22].map((n) => (
          <div key={n}>
            <label className="font-semibold text-slate-800 block mb-1" htmlFor={`q${n}_text`}>{n}. {data.subjective[n]}</label>
            <textarea id={`q${n}_text`} rows={3} className={input} value={answers[`q${n}_text`] || ''} onChange={(e) => setAnswers({ ...answers, [`q${n}_text`]: e.target.value })} />
          </div>
        ))}
        {msg && <Notice kind="error">{msg}</Notice>}
        <button type="submit" className={btn.primary} disabled={busy}>{busy ? 'Submitting…' : 'Submit pre-evaluation'}</button>
      </form>
    </Card>
  );
};

const FinalAssessment: React.FC<{ d: any; onDone: () => void }> = ({ d, onDone }) => {
  const [state, setState] = useState<any>(null);
  const [error, setError] = useState('');
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const answersRef = useRef(answers);
  answersRef.current = answers;

  const load = useCallback(async () => {
    const r = await internApi('final');
    if (r.ok) {
      setState(r.data);
      setAnswers(r.data.answers || {});
    } else setError(r.data.message || 'Could not load.');
  }, []);
  useEffect(() => {
    if (d.final_assessment.eligible) void load();
  }, [d.final_assessment.eligible, load]);

  const submit = useCallback(async () => {
    setBusy(true);
    const r = await internApi('final', { method: 'POST', body: { action: 'submit', answers: answersRef.current } });
    setBusy(false);
    if (r.ok || r.status === 409) {
      setState(r.data);
      onDone();
    } else setError(r.data.message || 'Could not submit.');
  }, [onDone]);
  const left = useCountdown(state?.seconds_left ?? null, () => void submit());

  // Autosave every 30 s so an auto-submit on expiry scores what was answered (legacy saved answers_json).
  useEffect(() => {
    if (!state?.started_at || state?.submitted_at) return;
    const t = window.setInterval(() => void internApi('final', { method: 'POST', body: { action: 'save', answers: answersRef.current } }), 30000);
    return () => window.clearInterval(t);
  }, [state?.started_at, state?.submitted_at]);

  if (!d.final_assessment.eligible) {
    return <Card title="Final assessment"><p className="text-xs text-slate-600">The final assessment opens once you complete 24 working days (currently day {d.progress.days_elapsed}).</p></Card>;
  }
  if (error) return <Notice kind="error">{error}</Notice>;
  if (!state) return <Loading />;
  if (state.submitted_at) {
    return (
      <Card title="Final assessment">
        <p className="text-lg font-extrabold text-slate-900">Submitted. Score: {state.score} / {state.total_questions}</p>
        {state.auto_submitted && <p className="text-xs text-amber-700 mt-1">Auto-submitted after 15 minutes.</p>}
      </Card>
    );
  }
  if (!state.started_at) {
    return (
      <Card title="Final assessment">
        <div className="space-y-3 text-xs text-slate-600">
          <p>{state.total_questions} questions, 15 minutes. The timer runs on the server from the moment you start; leaving the page does not pause it.</p>
          <button
            className={btn.primary}
            disabled={busy}
            onClick={async () => {
              setBusy(true);
              const r = await internApi('final', { method: 'POST', body: { action: 'start' } });
              setBusy(false);
              if (r.ok) setState(r.data);
              else setError(r.data.message || 'Could not start.');
            }}
          >
            Start final assessment
          </button>
        </div>
      </Card>
    );
  }
  let lastSection = '';
  return (
    <Card title="Final assessment" actions={<Clockface left={left} />}>
      <form
        className="space-y-4 text-xs"
        onSubmit={(e) => {
          e.preventDefault();
          void submit();
        }}
      >
        {state.questions.map((q: any) => {
          const header = q.section !== lastSection ? <p className="font-extrabold text-slate-900 mt-2">{q.section}</p> : null;
          lastSection = q.section;
          return (
            <div key={q.number}>
              {header}
              <p className="font-semibold text-slate-800 mb-1">{q.number}. {q.question}</p>
              <div className="grid sm:grid-cols-2 gap-1">
                {['A', 'B', 'C', 'D'].map((o) => (
                  <label key={o} className={`flex gap-2 px-2 py-1.5 rounded-lg border cursor-pointer ${answers[`q${q.number}`] === o ? 'border-blue-500 bg-blue-50' : 'border-slate-200'}`}>
                    <input type="radio" name={`fq${q.number}`} checked={answers[`q${q.number}`] === o} onChange={() => setAnswers({ ...answers, [`q${q.number}`]: o })} />
                    <span><b>{o}.</b> {q.options[o]}</span>
                  </label>
                ))}
              </div>
            </div>
          );
        })}
        <button type="submit" className={btn.primary} disabled={busy}>{busy ? 'Submitting…' : 'Submit final assessment'}</button>
      </form>
    </Card>
  );
};

const Feedback: React.FC<{ d: any; onDone: () => void }> = ({ d, onDone }) => {
  const [answers, setAnswers] = useState<Record<string, any>>({});
  const [msg, setMsg] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const fb = d.feedback;
  if (!fb) return <Card title="Feedback"><p className="text-xs text-slate-500">No feedback form is open right now.</p></Card>;
  if (fb.submitted_at) return <Card title={fb.form.title}><p className="text-xs text-emerald-700 font-bold">Thank you! You submitted this feedback on {fmtDate(fb.submitted_at)}.</p></Card>;
  const set = (id: string, v: any) => setAnswers((a) => ({ ...a, [id]: v }));
  return (
    <Card title={fb.form.title}>
      <form
        className="space-y-4 text-xs"
        onSubmit={async (e) => {
          e.preventDefault();
          setBusy(true);
          const r = await internApi('feedback', { method: 'POST', body: { form_id: fb.form.id, answers } });
          setBusy(false);
          setMsg({ kind: r.ok ? 'success' : 'error', text: r.data.message || '' });
          if (r.ok) onDone();
        }}
      >
        {fb.form.description && <p className="text-slate-600 whitespace-pre-wrap">{fb.form.description}</p>}
        {fb.form.questions.map((q: any) => (
          <fieldset key={q.id}>
            <legend className="font-semibold text-slate-800 mb-1">
              {q.title} {q.required && <span className="text-red-600">*</span>}
            </legend>
            {q.type === 'short' && <input className={input} required={q.required} value={answers[q.id] || ''} onChange={(e) => set(q.id, e.target.value)} />}
            {q.type === 'paragraph' && <textarea rows={3} className={input} required={q.required} value={answers[q.id] || ''} onChange={(e) => set(q.id, e.target.value)} />}
            {q.type === 'multiple_choice' &&
              q.options.map((o: string) => (
                <label key={o} className="flex items-center gap-2 py-0.5">
                  <input type="radio" name={q.id} required={q.required} checked={answers[q.id] === o} onChange={() => set(q.id, o)} /> {o}
                </label>
              ))}
            {q.type === 'checkboxes' &&
              q.options.map((o: string) => (
                <label key={o} className="flex items-center gap-2 py-0.5">
                  <input
                    type="checkbox"
                    checked={(answers[q.id] || []).includes(o)}
                    onChange={(e) => set(q.id, e.target.checked ? [...(answers[q.id] || []), o] : (answers[q.id] || []).filter((x: string) => x !== o))}
                  />{' '}
                  {o}
                </label>
              ))}
            {q.type === 'linear_scale' && (
              <div className="flex gap-2">
                {[1, 2, 3, 4, 5].map((n) => (
                  <label key={n} className={`w-9 h-9 flex items-center justify-center rounded-lg border cursor-pointer font-bold ${String(answers[q.id]) === String(n) ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200'}`}>
                    <input type="radio" className="sr-only" name={q.id} required={q.required} checked={String(answers[q.id]) === String(n)} onChange={() => set(q.id, String(n))} />
                    {n}
                  </label>
                ))}
              </div>
            )}
          </fieldset>
        ))}
        {msg && <Notice kind={msg.kind}>{msg.text}</Notice>}
        <button type="submit" className={btn.primary} disabled={busy}>Submit feedback</button>
      </form>
    </Card>
  );
};

const Certificate: React.FC<{ d: any }> = ({ d }) => {
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState('');
  const [detail, setDetail] = useState<null | 'pre' | 'final'>(null);
  const reviewable = useMemo(() => ({ pre: Boolean(d.pre_evaluation), final: Boolean(d.final_assessment.submitted_at) }), [d]);
  return (
    <Card title="Completion certificate">
      <div className="space-y-3 text-xs">
        {!d.certificate.issued ? (
          <p className="text-slate-600">Your certificate will be available here once the internship coordinator has issued it (after 24 working days and your assessments).</p>
        ) : (
          <>
            <p className="text-slate-700">Issued on {fmtDate(d.certificate.issued_at)}.</p>
            <button
              className={btn.primary}
              disabled={busy}
              onClick={async () => {
                setBusy(true);
                const r = await internApi('certificate');
                setBusy(false);
                if (r.ok) openHtmlWindow(r.data.html);
                else setMsg(r.data.message || 'Could not open the certificate.');
              }}
            >
              View / print certificate
            </button>
          </>
        )}
        {msg && <Notice kind="error">{msg}</Notice>}
        <div className="flex gap-2">
          {reviewable.pre && <button className={btn.secondary} onClick={() => setDetail('pre')}>Review pre-evaluation</button>}
          {reviewable.final && <button className={btn.secondary} onClick={() => setDetail('final')}>Review final assessment</button>}
        </div>
      </div>
      {detail && <AssessmentDetailModal registrationId={d.intern.id} type={detail} onClose={() => setDetail(null)} />}
    </Card>
  );
};
