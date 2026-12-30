import React, { useEffect, useMemo, useState } from 'react';
import { Award, Download, FileSpreadsheet, KeyRound, RefreshCw, Settings, Users } from 'lucide-react';
import {
  AssessmentDetailModal,
  Badge,
  Card,
  Loading,
  Modal,
  Notice,
  Table,
  WEEKLY_TITLES,
  btn,
  downloadText,
  fileToBase64,
  fmtDate,
  input,
  internApi,
  label,
  openHtmlWindow,
  useInternData,
} from './shared';

/**
 * Internship coordinator hub (legacy internship_coordinator.php, ajax_save_bulk_mentors.php,
 * ajax_import_mentor_allocation.php, admin_mentor_rotation.php, api_internship_certificate_send.php,
 * issue_certificate.php, update_intern_record.php, it_reset_intern_password.php, it_intern_toggle_active.php,
 * export_intern_*.php).
 */
type Sub = 'interns' | 'past' | 'mentors' | 'certificate' | 'access';

export const CoordinatorHub: React.FC = () => {
  const [month, setMonth] = useState('');
  const [sub, setSub] = useState<Sub>('interns');
  const hub = useInternData<any>('hub', { month });
  const [flash, setFlash] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  useEffect(() => {
    if (!month && hub.data?.month) setMonth(hub.data.month);
  }, [hub.data?.month, month]);

  if (hub.loading && !hub.data) return <Loading />;
  if (hub.error) return <Notice kind="error">{hub.error}</Notice>;
  const d = hub.data;
  const say = (ok: boolean, text?: string) => setFlash({ kind: ok ? 'success' : 'error', text: text || (ok ? 'Saved.' : 'Something went wrong.') });

  const exportCsv = async (type: string) => {
    const r = await internApi('export', { query: { type, month: d.month } });
    if (r.ok) downloadText(r.data.filename, r.data.csv);
    else say(false, r.data.message);
  };

  const tabs: Array<[Sub, string]> = [
    ['interns', `Active interns (${d.active.length})`],
    ['past', `Past interns (${d.past.length})`],
    ...(d.can_administer
      ? ([
          ['mentors', 'Mentor management'],
          ['certificate', 'Certificate settings'],
          ['access', 'College logins & exports'],
        ] as Array<[Sub, string]>)
      : ([['access', 'Exports']] as Array<[Sub, string]>)),
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">{d.can_administer ? 'Internship Coordinator Hub' : 'Interns'}</h2>
          <p className="text-2xs text-slate-500">Cohort = interns registered in the selected month. The active cohort switches on the month's first Monday.</p>
        </div>
        <div className="flex items-end gap-2">
          <div>
            <label className={label} htmlFor="hub-month">Cohort month</label>
            <input id="hub-month" type="month" className={input} value={month} onChange={(e) => setMonth(e.target.value)} />
          </div>
          <button className={btn.secondary} onClick={() => setMonth(d.default_month)}>Active cohort</button>
          <button className={btn.secondary} onClick={hub.reload} aria-label="Refresh"><RefreshCw className="w-3.5 h-3.5" /></button>
        </div>
      </div>
      {flash && <Notice kind={flash.kind} onClose={() => setFlash(null)}>{flash.text}</Notice>}
      <div className="flex flex-wrap gap-2" role="tablist">
        {tabs.map(([id, l]) => (
          <button key={id} role="tab" aria-selected={sub === id} className={sub === id ? btn.primary : btn.secondary} onClick={() => setSub(id)}>{l}</button>
        ))}
      </div>
      {sub === 'interns' && <InternTable rows={d.active} d={d} reload={hub.reload} say={say} />}
      {sub === 'past' && <InternTable rows={d.past} d={d} reload={hub.reload} say={say} past />}
      {sub === 'mentors' && <MentorManagement d={d} reload={hub.reload} say={say} />}
      {sub === 'certificate' && <CertificateSettings d={d} reload={hub.reload} say={say} />}
      {sub === 'access' && <Access d={d} say={say} exportCsv={exportCsv} />}
    </div>
  );
};

// ---------------------------------------------------------------------------------------------------------
const InternTable: React.FC<{ rows: any[]; d: any; reload: () => void; say: (ok: boolean, t?: string) => void; past?: boolean }> = ({ rows, d, reload, say, past }) => {
  const [q, setQ] = useState('');
  const [detail, setDetail] = useState<{ id: number; type: 'pre' | 'final' | 'weekly'; evalId?: number } | null>(null);
  const [cert, setCert] = useState<any>(null);
  const [record, setRecord] = useState<any>(null);
  const filtered = rows.filter((r) => !q || `${r.full_name} ${r.college} ${r.batch_code} ${r.phone}`.toLowerCase().includes(q.toLowerCase()));
  return (
    <Card title={past ? 'Past interns (certificate issued)' : 'Interns'} actions={<input className={input + ' w-56'} placeholder="Search name, college, batch" aria-label="Search interns" value={q} onChange={(e) => setQ(e.target.value)} />}>
      <Table head={['Intern', 'Registered', 'Days present', 'Pre-eval', 'Weekly', 'Final', 'Certificate', '']} isEmpty={!filtered.length} empty="No interns in this cohort.">
        {filtered.map((r) => (
          <tr key={r.id} className="align-top">
            <td className="px-4 py-2">
              <p className="font-bold text-slate-900">{r.full_name}</p>
              <p className="text-slate-500">{r.college || '—'} · {r.batch_code || '—'}</p>
              <p className="text-slate-400">{r.phone} · {r.email}</p>
            </td>
            <td className="px-4 py-2 whitespace-nowrap">{fmtDate(r.reg_date)}<br /><span className="text-slate-400">Week {r.week.week}</span></td>
            <td className="px-4 py-2">{r.days_present}</td>
            <td className="px-4 py-2">
              {r.pre_evaluation ? <button className="text-blue-600 font-bold underline" onClick={() => setDetail({ id: r.id, type: 'pre' })}>{r.pre_evaluation.total_marks}/20</button> : <Badge>Pending</Badge>}
            </td>
            <td className="px-4 py-2">
              <div className="flex flex-col gap-0.5">
                {r.weekly.length ? r.weekly.map((w: any) => (
                  <button key={w.id} className="text-left text-blue-600 underline" onClick={() => setDetail({ id: r.id, type: 'weekly', evalId: w.id })}>W{w.week_number} {WEEKLY_TITLES[w.eval_type]} ({w.final_score})</button>
                )) : <span className="text-slate-400">—</span>}
              </div>
            </td>
            <td className="px-4 py-2">
              {r.final_assessment?.submitted_at ? <button className="text-blue-600 font-bold underline" onClick={() => setDetail({ id: r.id, type: 'final' })}>{r.final_assessment.score}/{r.final_assessment.total_questions}</button> : r.final_assessment?.in_progress ? <Badge tone="amber">In progress</Badge> : <Badge>—</Badge>}
            </td>
            <td className="px-4 py-2">
              {r.certificate_issued ? (
                <Badge tone="green">Issued {fmtDate(r.certificate_issued_at)}</Badge>
              ) : r.eligible && d.can_administer ? (
                <button className={btn.success} onClick={() => setCert(r)}><Award className="w-3.5 h-3.5" /> Issue</button>
              ) : (
                <span className="text-slate-500">In Progress (Day {r.progress.days_elapsed} of 24)</span>
              )}
            </td>
            <td className="px-4 py-2 whitespace-nowrap">
              <button className={btn.secondary} onClick={() => setRecord(r)}>Record</button>
              {r.certificate_issued && d.can_administer && <button className={btn.secondary + ' ml-1'} onClick={() => setCert(r)}>Certificate</button>}
            </td>
          </tr>
        ))}
      </Table>
      {detail && <AssessmentDetailModal registrationId={detail.id} type={detail.type} id={detail.evalId} onClose={() => setDetail(null)} />}
      {cert && <CertificateModal intern={cert} onClose={() => setCert(null)} onDone={(t) => { setCert(null); say(true, t); reload(); }} />}
      {record && <RecordModal intern={record} canManageLogins={d.can_manage_settings} onClose={() => setRecord(null)} onDone={(ok, t) => { say(ok, t); if (ok) reload(); }} />}
    </Card>
  );
};

const CertificateModal: React.FC<{ intern: any; onClose: () => void; onDone: (text: string) => void }> = ({ intern, onClose, onDone }) => {
  const draft = useInternData<any>('certificate-draft', { registration_id: intern.id });
  const [form, setForm] = useState<any>(null);
  const [busy, setBusy] = useState('');
  const [err, setErr] = useState('');
  useEffect(() => {
    if (draft.data && !form) setForm(draft.data.data);
  }, [draft.data, form]);
  if (draft.loading || !form) return <Modal title="Certificate" onClose={onClose}><Loading /></Modal>;
  const issued = draft.data.issued;
  const run = async (action: 'save' | 'issue' | 'send') => {
    if (action !== 'save' && !window.confirm(action === 'send' ? `E-mail the certificate to ${draft.data.email} and mark it issued? This can be done only once.` : 'Mark the certificate as issued without e-mailing it? This can be done only once.')) return;
    setBusy(action);
    setErr('');
    const r = await internApi('certificate', { method: 'POST', body: { registration_id: intern.id, action, data: form } });
    setBusy('');
    if (!r.ok) return setErr(r.data.message || 'Failed.');
    if (action === 'save') setErr('');
    onDone(r.data.message);
  };
  const preview = async () => {
    const r = await internApi('certificate', { query: { registration_id: intern.id } });
    if (r.ok) openHtmlWindow(r.data.html);
    else setErr(r.data.message || 'Could not render.');
  };
  const field = (k: string, l: string) => (
    <div>
      <label className={label} htmlFor={`cert-${k}`}>{l}</label>
      <input id={`cert-${k}`} className={input} value={form[k] || ''} disabled={issued} onChange={(e) => setForm({ ...form, [k]: e.target.value })} />
    </div>
  );
  return (
    <Modal title={`Certificate · ${intern.full_name}`} onClose={onClose} wide>
      <div className="space-y-3 text-xs">
        {!draft.data.eligible && <Notice kind="error">Not eligible yet: day {draft.data.progress.days_elapsed} of 24.</Notice>}
        {issued && <Notice kind="success">Already issued. Details are locked.</Notice>}
        <div className="grid sm:grid-cols-2 gap-3">
          {field('full_name', 'Name on certificate')}
          <div>
            <label className={label} htmlFor="cert-program">Programme</label>
            <select id="cert-program" className={input} disabled={issued} value={form.program_title} onChange={(e) => setForm({ ...form, program_title: e.target.value })}>
              {draft.data.settings.program_options.map((p: string) => <option key={p}>{p}</option>)}
            </select>
          </div>
          {field('date_from', 'Held from')}
          {field('date_to', 'To')}
          {field('issued_on', 'Issued on')}
          {field('coordinator_name', 'Coordinator')}
          {field('director_name', 'Director')}
        </div>
        <fieldset>
          <legend className={label}>Assessment milestones (from records; tick to override)</legend>
          <div className="flex flex-wrap gap-3">
            {[['m_pre', 'Pre-evaluation'], ['m_w1', 'Weekly 1'], ['m_w2', 'Weekly 2'], ['m_w3', 'Weekly 3'], ['m_w4', 'Weekly 4'], ['m_final', 'Final']].map(([k, l]) => (
              <label key={k} className="flex items-center gap-1.5">
                <input type="checkbox" disabled={issued} checked={Boolean(form[k])} onChange={(e) => setForm({ ...form, [k]: e.target.checked })} /> {l}
              </label>
            ))}
          </div>
        </fieldset>
        {err && <Notice kind="error">{err}</Notice>}
        <div className="flex flex-wrap gap-2">
          <button className={btn.secondary} onClick={preview}>Preview</button>
          {!issued && (
            <>
              <button className={btn.secondary} disabled={!!busy} onClick={() => run('save')}>{busy === 'save' ? 'Saving…' : 'Save details'}</button>
              <button className={btn.success} disabled={!!busy || !draft.data.eligible} onClick={() => run('send')}>{busy === 'send' ? 'Sending…' : 'E-mail certificate & issue'}</button>
              <button className={btn.primary} disabled={!!busy || !draft.data.eligible} onClick={() => run('issue')}>{busy === 'issue' ? 'Issuing…' : 'Issue without e-mail'}</button>
            </>
          )}
        </div>
      </div>
    </Modal>
  );
};

const RecordModal: React.FC<{ intern: any; canManageLogins: boolean; onClose: () => void; onDone: (ok: boolean, text?: string) => void }> = ({ intern, canManageLogins, onClose, onDone }) => {
  const [f, setF] = useState({
    photo_verified: Boolean(intern.photo_verified),
    noc_verified: Boolean(intern.noc_verified),
    pre_paid: Boolean(intern.pre_paid),
    amount_paid: intern.amount_paid ?? '',
    payment_bank: intern.payment_bank ?? '',
  });
  const [busy, setBusy] = useState(false);
  const [creds, setCreds] = useState<any>(null);
  const [msg, setMsg] = useState('');
  const openDoc = async (kind: 'photo' | 'noc') => {
    const r = await internApi('document', { query: { registration_id: intern.id, kind } });
    if (r.ok) window.open(r.data.url, '_blank', 'noopener');
    else setMsg(r.data.message || 'No document.');
  };
  const login = async (action: string, active?: boolean) => {
    const r = await internApi('intern-login', { method: 'POST', body: { registration_id: intern.id, action, active } });
    if (r.ok && r.data.password) setCreds(r.data);
    setMsg(r.data.message || '');
  };
  return (
    <Modal title={`Intern record · ${intern.full_name}`} onClose={onClose}>
      <div className="space-y-3 text-xs">
        <div className="flex gap-2">
          <button className={btn.secondary} onClick={() => openDoc('photo')}>Photo</button>
          <button className={btn.secondary} onClick={() => openDoc('noc')}>NOC</button>
        </div>
        <p className="text-slate-600">Payment: {intern.payment_mode || '—'}{intern.utr_no ? ` · UTR ${intern.utr_no}` : ''} · NOC to be brought: {intern.noc_brought ? 'yes' : 'no'}</p>
        {[['photo_verified', 'Photo verified'], ['noc_verified', 'NOC verified'], ['pre_paid', 'Pre-paid']].map(([k, l]) => (
          <label key={k} className="flex items-center gap-2">
            <input type="checkbox" checked={(f as any)[k]} onChange={(e) => setF({ ...f, [k]: e.target.checked })} /> {l}
          </label>
        ))}
        <div className="grid grid-cols-2 gap-2">
          <div><label className={label} htmlFor="rec-amt">Amount paid</label><input id="rec-amt" className={input} value={f.amount_paid} onChange={(e) => setF({ ...f, amount_paid: e.target.value })} /></div>
          <div><label className={label} htmlFor="rec-bank">Bank</label><input id="rec-bank" className={input} value={f.payment_bank} onChange={(e) => setF({ ...f, payment_bank: e.target.value })} /></div>
        </div>
        <button
          className={btn.primary}
          disabled={busy}
          onClick={async () => {
            setBusy(true);
            const r = await internApi('intern-record', { method: 'POST', body: { registration_id: intern.id, ...f } });
            setBusy(false);
            onDone(r.ok, r.data.message);
            if (r.ok) onClose();
          }}
        >
          Save record
        </button>
        <div className="border-t border-slate-100 pt-3 space-y-2">
          <p className="font-bold text-slate-800 flex items-center gap-1"><KeyRound className="w-3.5 h-3.5" /> Intern login ({intern.athlete_uid})</p>
          <div className="flex flex-wrap gap-2">
            {canManageLogins && <button className={btn.secondary} onClick={() => login('reset-password')}>Reset password</button>}
            {intern.certificate_issued && <><button className={btn.secondary} onClick={() => login('toggle', true)}>Activate</button><button className={btn.secondary} onClick={() => login('toggle', false)}>Deactivate</button></>}
          </div>
          {creds && <Notice kind="success">Username <b>{creds.username}</b> · Password <b className="font-mono">{creds.password}</b> — share it with the intern now; it is not shown again here.</Notice>}
          {msg && !creds && <Notice>{msg}</Notice>}
        </div>
      </div>
    </Modal>
  );
};

// ---------------------------------------------------------------------------------------------------------
type MentorOption = { id: string; name: string; departments: string[] };
const MentorSelect: React.FC<{ mentors: MentorOption[]; value: string | null; onChange: (v: string | null) => void; aria: string }> = ({ mentors, value, onChange, aria }) => (
  <select className={input + ' min-w-[140px]'} aria-label={aria} value={value || ''} onChange={(e) => onChange(e.target.value || null)}>
    <option value="">—</option>
    {mentors.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
  </select>
);

const MentorManagement: React.FC<{ d: any; reload: () => void; say: (ok: boolean, t?: string) => void }> = ({ d, reload, say }) => {
  const initial = useMemo(() => Object.fromEntries(d.active.map((r: any) => [r.id, [...r.mentors]])), [d.active]);
  const [plan, setPlan] = useState<Record<number, (string | null)[]>>(initial);
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [globalWeeks, setGlobalWeeks] = useState<(string | null)[]>([null, null, null, null]);
  const [preview, setPreview] = useState<any>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => setPlan(initial), [initial]);
  const mentors = d.mentor_directory as MentorOption[];
  const setWeek = (id: number, w: number, v: string | null) => setPlan((p) => ({ ...p, [id]: p[id].map((x, i) => (i === w ? v : x)) }));

  const save = async (ids: number[]) => {
    if (!ids.length) return say(false, 'Select at least one intern.');
    setBusy(true);
    const r = await internApi('mentors', { method: 'POST', body: { rows: ids.map((id) => ({ registration_id: id, ...Object.fromEntries([0, 1, 2, 3].map((w) => [`week_${w + 1}_mentor_id`, plan[id][w] || null])) })) } });
    setBusy(false);
    say(r.ok, r.data.message);
    if (r.ok) reload();
  };
  // Legacy per-row "Auto-Rotate": consecutive mentors from the active rotation list for weeks 1–4.
  const autoRotate = (ids: number[]) => {
    const pool = d.active_mentors as Array<{ id: string }>;
    if (!pool.length) return say(false, 'No active Physio / S&C mentors with the mentor permission.');
    setPlan((p) => {
      const next = { ...p };
      ids.forEach((id, n) => {
        next[id] = [0, 1, 2, 3].map((w) => pool[(n + w) % pool.length].id);
      });
      return next;
    });
  };
  const importFile = async (file?: File | null) => {
    if (!file) return;
    setBusy(true);
    const r = await internApi('mentors-import', { method: 'POST', body: { file_name: file.name, content_base64: await fileToBase64(file), month: d.month } });
    setBusy(false);
    if (!r.ok) return say(false, r.data.message);
    setPreview(r.data);
    setPlan((p) => {
      const next = { ...p };
      for (const row of r.data.preview_rows) {
        if (!row.matched || !next[row.intern_id]) continue;
        next[row.intern_id] = [1, 2, 3, 4].map((w) => row.weeks[w].mentor_id || next[row.intern_id][w - 1]);
      }
      return next;
    });
    setSelected(new Set(r.data.preview_rows.filter((x: any) => x.matched).map((x: any) => x.intern_id)));
  };

  return (
    <div className="space-y-4">
      <Card title="Settings & rotation">
        <div className="space-y-2 text-xs">
          <p>
            Mentor management is <b>{d.mentor_management_enabled ? 'on' : 'off'}</b>: when on, specialists see only the interns assigned to them for the current week.
            {d.can_manage_settings && (
              <button className={btn.secondary + ' ml-2'} onClick={async () => { const r = await internApi('mentor-management', { method: 'POST', body: { enabled: !d.mentor_management_enabled } }); say(r.ok, r.data.message); reload(); }}>
                Turn {d.mentor_management_enabled ? 'off' : 'on'}
              </button>
            )}
          </p>
          <p>New interns are auto-allocated round-robin among {d.active_mentors.length} active Physio / S&C mentor(s). Next after: <b>{d.rotation.pointer_name || 'start of list'}</b>.</p>
          {d.can_manage_settings && (
            <div className="flex flex-wrap gap-2">
              <button className={btn.secondary} onClick={async () => { const r = await internApi('rotation', { method: 'POST', body: { action: 'rebuild' } }); say(r.ok, r.ok ? r.data.actions.join(' ') : r.data.message); reload(); }}>Rebuild rotation state</button>
              <select className={input + ' w-56'} aria-label="Reset rotation pointer" defaultValue="" onChange={async (e) => { const r = await internApi('rotation', { method: 'POST', body: { action: 'reset', mentor_id: e.target.value || null } }); say(r.ok, r.data.message); reload(); }}>
                <option value="">Reset pointer to…</option>
                {d.active_mentors.map((m: any) => <option key={m.id} value={m.id}>{m.name}</option>)}
              </select>
            </div>
          )}
        </div>
      </Card>
      <Card
        title="Week 1–4 mentor schedule"
        actions={
          <>
            <label className={btn.secondary + ' cursor-pointer'}>
              <FileSpreadsheet className="w-3.5 h-3.5" /> Import .xlsx / .csv
              <input type="file" accept=".xlsx,.csv" className="hidden" onChange={(e) => { void importFile(e.target.files?.[0]); e.target.value = ''; }} />
            </label>
            <button className={btn.secondary} disabled={busy} onClick={() => autoRotate([...selected])}>Auto-rotate selected</button>
            <button className={btn.primary} disabled={busy} onClick={() => save([...selected])}>Save selected</button>
          </>
        }
      >
        <div className="space-y-3">
          <div className="flex flex-wrap items-end gap-2 text-xs p-3 rounded-xl bg-slate-50 border border-slate-200">
            {[0, 1, 2, 3].map((w) => (
              <div key={w}>
                <span className={label}>Week {w + 1}</span>
                <MentorSelect mentors={mentors} aria={`Global week ${w + 1}`} value={globalWeeks[w]} onChange={(v) => setGlobalWeeks(globalWeeks.map((x, i) => (i === w ? v : x)))} />
              </div>
            ))}
            <button className={btn.secondary} onClick={() => setPlan((p) => { const n = { ...p }; selected.forEach((id) => { n[id] = n[id].map((x, i) => globalWeeks[i] ?? x); }); return n; })}>Apply to selected</button>
          </div>
          {preview && (
            <Notice onClose={() => setPreview(null)}>
              Import: {preview.rows_processed} rows, {preview.matched_rows} matched, {preview.successful_assignments} mentor cells resolved. Review the schedule below, then “Save selected”.
              {preview.unmatched_interns.length > 0 && <span className="block mt-1">Unmatched: {preview.unmatched_interns.map((u: any) => `row ${u.row_number} ${u.intern_name} (${u.message})`).join('; ')}</span>}
              {preview.invalid_mentors.length > 0 && <span className="block mt-1">Mentor problems: {preview.invalid_mentors.map((u: any) => `row ${u.row_number} week ${u.week} “${u.mentor_name}”`).join('; ')}</span>}
              {preview.preview_rows.some((r: any) => Object.values(r.weeks).some((w: any) => w.status === 'department_choice')) && <span className="block mt-1">Some cells matched several mentors; choose them in the table.</span>}
            </Notice>
          )}
          <Table head={[<input key="all" type="checkbox" aria-label="Select all" checked={selected.size === d.active.length && d.active.length > 0} onChange={(e) => setSelected(e.target.checked ? new Set(d.active.map((r: any) => r.id)) : new Set())} />, 'Intern', 'Week 1 (Days 1-6)', 'Week 2 (7-12)', 'Week 3 (13-18)', 'Week 4 (19-24)', '']} isEmpty={!d.active.length} empty="No active interns in this cohort.">
            {d.active.map((r: any) => (
              <tr key={r.id}>
                <td className="px-4 py-2"><input type="checkbox" aria-label={`Select ${r.full_name}`} checked={selected.has(r.id)} onChange={(e) => { const s = new Set(selected); if (e.target.checked) s.add(r.id); else s.delete(r.id); setSelected(s); }} /></td>
                <td className="px-4 py-2"><p className="font-bold">{r.full_name}</p><p className="text-slate-400">{r.college}</p></td>
                {[0, 1, 2, 3].map((w) => (
                  <td key={w} className={`px-2 py-2 ${r.week.week === w + 1 ? 'bg-amber-50' : ''}`}>
                    <MentorSelect mentors={mentors} aria={`${r.full_name} week ${w + 1}`} value={plan[r.id]?.[w] || null} onChange={(v) => setWeek(r.id, w, v)} />
                  </td>
                ))}
                <td className="px-4 py-2 whitespace-nowrap">
                  <button className={btn.secondary} onClick={() => autoRotate([r.id])}>Auto</button>
                  <button className={btn.primary + ' ml-1'} disabled={busy} onClick={() => save([r.id])}>Save</button>
                </td>
              </tr>
            ))}
          </Table>
        </div>
      </Card>
    </div>
  );
};

// ---------------------------------------------------------------------------------------------------------
const TEXT_LABELS: Record<string, string> = {
  institution_title: 'Institution title',
  association_line: 'Association line',
  address_line: 'Address line',
  certificate_title: 'Certificate title',
  certificate_subtitle: 'Subtitle',
  certify_line: 'Certify line',
  completion_line: 'Completion line',
  held_from_prefix: '“Held from” text',
  held_to_connector: '“To” text',
  milestone_heading: 'Milestone heading',
  milestone_status_heading: 'Milestone status heading',
  milestone_pre_label: 'Pre-evaluation label',
  milestone_w1_label: 'Weekly 1 label',
  milestone_w2_label: 'Weekly 2 label',
  milestone_w3_label: 'Weekly 3 label',
  milestone_w4_label: 'Weekly 4 label',
  milestone_final_label: 'Final label',
  coordinator_designation: 'Coordinator designation',
  director_designation: 'Director designation',
  seal_text: 'Seal text',
  issued_on_prefix: '“Issued on” text',
  watermark_text: 'Watermark',
};

const CertificateSettings: React.FC<{ d: any; reload: () => void; say: (ok: boolean, t?: string) => void }> = ({ d, reload, say }) => {
  const s = d.certificate_settings;
  const [programs, setPrograms] = useState(s.program_options.join('\n'));
  const [general, setGeneral] = useState(s.general);
  const [texts, setTexts] = useState(s.texts);
  const [busy, setBusy] = useState(false);
  return (
    <Card title={<span className="flex items-center gap-1.5"><Settings className="w-4 h-4" /> Certificate settings</span>}>
      <form
        className="space-y-4 text-xs"
        onSubmit={async (e) => {
          e.preventDefault();
          setBusy(true);
          const r = await internApi('certificate-settings', { method: 'POST', body: { program_options: programs, general, texts } });
          setBusy(false);
          say(r.ok, r.data.message);
          if (r.ok) reload();
        }}
      >
        <div>
          <label className={label} htmlFor="cs-programs">Programme titles (one per line; the first is the default)</label>
          <textarea id="cs-programs" rows={3} className={input} value={programs} onChange={(e) => setPrograms(e.target.value)} />
        </div>
        <div className="grid sm:grid-cols-2 gap-3">
          <div><label className={label} htmlFor="cs-coord">Default coordinator name</label><input id="cs-coord" className={input} value={general.coordinator_name} onChange={(e) => setGeneral({ ...general, coordinator_name: e.target.value })} /></div>
          <div><label className={label} htmlFor="cs-dir">Default director name</label><input id="cs-dir" className={input} value={general.director_name} onChange={(e) => setGeneral({ ...general, director_name: e.target.value })} /></div>
        </div>
        <div className="grid sm:grid-cols-2 gap-3">
          {Object.keys(TEXT_LABELS).map((k) => (
            <div key={k}><label className={label} htmlFor={`cs-${k}`}>{TEXT_LABELS[k]}</label><input id={`cs-${k}`} className={input} value={texts[k] || ''} onChange={(e) => setTexts({ ...texts, [k]: e.target.value })} /></div>
          ))}
        </div>
        <button type="submit" className={btn.primary} disabled={busy}>Save certificate settings</button>
      </form>
    </Card>
  );
};

const Access: React.FC<{ d: any; say: (ok: boolean, t?: string) => void; exportCsv: (t: string) => void }> = ({ d, say, exportCsv }) => {
  const emails = useMemo(() => {
    const m = new Map<string, { email: string; name: string; college: string; count: number }>();
    for (const r of [...d.active, ...d.past]) {
      const e = String(r.coord_email || '').trim().toLowerCase();
      if (!e) continue;
      const cur = m.get(e) || { email: e, name: r.coord_name || '', college: r.college || '', count: 0 };
      cur.count += 1;
      m.set(e, cur);
    }
    for (const c of d.colleges) {
      const e = String(c.coordinator_email || '').trim().toLowerCase();
      if (e && !m.has(e)) m.set(e, { email: e, name: c.coordinator_name, college: c.college_name, count: 0 });
    }
    return [...m.values()];
  }, [d]);
  const [creds, setCreds] = useState<any>(null);
  const [sendMail, setSendMail] = useState(false);
  const create = async (email: string) => {
    const r = await internApi('college-login', { method: 'POST', body: { email, send_email: sendMail, login_url: `${window.location.origin}/#/login` } });
    if (r.ok) setCreds(r.data);
    else say(false, r.data.message);
  };
  return (
    <div className="space-y-4">
      <Card title={<span className="flex items-center gap-1.5"><Download className="w-4 h-4" /> Exports ({d.month})</span>}>
        <div className="flex flex-wrap gap-2">
          <button className={btn.secondary} onClick={() => exportCsv('names')}>Intern names</button>
          <button className={btn.secondary} onClick={() => exportCsv('mentor-schedule')}>Mentor schedule</button>
          <button className={btn.secondary} onClick={() => exportCsv('attendance')}>Attendance</button>
        </div>
      </Card>
      {d.can_administer && (
      <Card title={<span className="flex items-center gap-1.5"><Users className="w-4 h-4" /> College / company coordinator logins</span>} actions={<label className="text-xs flex items-center gap-1.5"><input type="checkbox" checked={sendMail} onChange={(e) => setSendMail(e.target.checked)} /> E-mail the credentials</label>}>
        <p className="text-xs text-slate-500 mb-3">A coordinator signs in with “College / Company” and sees only the interns whose registration lists their e-mail.</p>
        {creds && (
          <Notice kind="success" onClose={() => setCreds(null)}>
            {creds.message} Username <b>{creds.username}</b> · Password <b className="font-mono">{creds.password}</b>
            {creds.mail ? (creds.mail.sent ? ' · e-mailed.' : ' · e-mail not sent (mail not configured).') : ''}
          </Notice>
        )}
        <Table head={['Coordinator', 'College', 'Interns', '']} isEmpty={!emails.length} empty="No coordinator e-mails on intern registrations.">
          {emails.map((c) => (
            <tr key={c.email}>
              <td className="px-4 py-2"><p className="font-bold">{c.name || '—'}</p><p className="text-slate-400">{c.email}</p></td>
              <td className="px-4 py-2">{c.college}</td>
              <td className="px-4 py-2">{c.count}</td>
              <td className="px-4 py-2"><button className={btn.secondary} onClick={() => create(c.email)}>Create / reset login</button></td>
            </tr>
          ))}
        </Table>
      </Card>
      )}
    </div>
  );
};
