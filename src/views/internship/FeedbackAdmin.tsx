import React, { useState } from 'react';
import { ArrowDown, ArrowUp, Eye, MessageSquare, Plus, Trash2 } from 'lucide-react';
import { Badge, Card, Loading, Notice, Table, btn, downloadText, fmtDate, input, internApi, label, useInternData } from './shared';

/**
 * Intern feedback forms (legacy it_joining_form.php "Feedback" tab — IT builds and publishes one form at a time;
 * intern_feedback_responses.php — coordinators and mentors read the responses).
 */
type Q = { id: string; type: string; title: string; required: boolean; options?: string[] };
const TYPES: Array<[string, string]> = [
  ['short', 'Short answer'],
  ['paragraph', 'Paragraph'],
  ['multiple_choice', 'Multiple choice'],
  ['checkboxes', 'Checkboxes'],
  ['linear_scale', 'Linear scale (1–5)'],
];
const newId = () => `q_${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;

export const FeedbackAdmin: React.FC<{ canEdit: boolean }> = ({ canEdit }) => {
  const [mode, setMode] = useState<'forms' | 'responses'>(canEdit ? 'forms' : 'responses');
  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h2 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2"><MessageSquare className="w-5 h-5" /> Intern feedback</h2>
        {canEdit && (
          <div className="flex gap-2" role="tablist">
            <button role="tab" aria-selected={mode === 'forms'} className={mode === 'forms' ? btn.primary : btn.secondary} onClick={() => setMode('forms')}>Forms</button>
            <button role="tab" aria-selected={mode === 'responses'} className={mode === 'responses' ? btn.primary : btn.secondary} onClick={() => setMode('responses')}>Responses</button>
          </div>
        )}
      </div>
      {mode === 'forms' && canEdit ? <FormsEditor /> : <Responses />}
    </div>
  );
};

const FormsEditor: React.FC = () => {
  const forms = useInternData<any>('feedback-forms');
  const [edit, setEdit] = useState<{ id: number; title: string; description: string; questions: Q[] } | null>(null);
  const [flash, setFlash] = useState<{ kind: 'error' | 'success'; text: string } | null>(null);
  const act = async (body: any) => {
    const r = await internApi('feedback-forms', { method: 'POST', body });
    setFlash({ kind: r.ok ? 'success' : 'error', text: r.data.message || '' });
    if (r.ok) {
      forms.reload();
      if (body.action === 'save') setEdit(null);
    }
  };
  if (forms.loading && !forms.data) return <Loading />;
  if (forms.error) return <Notice kind="error">{forms.error}</Notice>;
  const setQ = (i: number, patch: Partial<Q>) => edit && setEdit({ ...edit, questions: edit.questions.map((q, j) => (j === i ? { ...q, ...patch } : q)) });
  const move = (i: number, dir: -1 | 1) => {
    if (!edit) return;
    const qs = [...edit.questions];
    const j = i + dir;
    if (j < 0 || j >= qs.length) return;
    [qs[i], qs[j]] = [qs[j], qs[i]];
    setEdit({ ...edit, questions: qs });
  };
  return (
    <div className="space-y-4">
      {flash && <Notice kind={flash.kind} onClose={() => setFlash(null)}>{flash.text}</Notice>}
      {!edit && (
        <Card title="Feedback forms" actions={<button className={btn.primary} onClick={() => setEdit({ id: 0, title: '', description: '', questions: [{ id: newId(), type: 'short', title: '', required: false }] })}><Plus className="w-3.5 h-3.5" /> New form</button>}>
          <p className="text-xs text-slate-500 mb-3">Only one form can be published at a time; interns see the published form in their Internship Program tab and can answer it once.</p>
          <Table head={['Form', 'Questions', 'Responses', 'Status', '']} isEmpty={!forms.data.forms.length} empty="No feedback forms yet.">
            {forms.data.forms.map((f: any) => (
              <tr key={f.id}>
                <td className="px-4 py-2"><p className="font-bold">{f.title}</p><p className="text-slate-400">Updated {fmtDate(f.updated_at)}</p></td>
                <td className="px-4 py-2">{(f.questions_json || []).length}</td>
                <td className="px-4 py-2">{f.submissions}</td>
                <td className="px-4 py-2">{f.is_published ? <Badge tone="green">Published</Badge> : <Badge>Draft</Badge>}</td>
                <td className="px-4 py-2 whitespace-nowrap space-x-1">
                  <button className={btn.secondary} onClick={() => setEdit({ id: f.id, title: f.title, description: f.description || '', questions: f.questions_json || [] })}>Edit</button>
                  <button className={btn.secondary} onClick={() => act({ action: f.is_published ? 'unpublish' : 'publish', id: f.id })}>{f.is_published ? 'Unpublish' : 'Publish'}</button>
                  <button className={btn.secondary + ' text-red-600'} onClick={() => window.confirm(`Delete “${f.title}” and its ${f.submissions} response(s)? This cannot be undone.`) && act({ action: 'delete', id: f.id })}>Delete</button>
                </td>
              </tr>
            ))}
          </Table>
        </Card>
      )}
      {edit && (
        <Card title={edit.id ? 'Edit form' : 'New form'} actions={<><button className={btn.secondary} onClick={() => setEdit(null)}>Cancel</button><button className={btn.primary} onClick={() => act({ action: 'save', ...edit })}>Save form</button></>}>
          <div className="space-y-3 text-xs">
            <div><label className={label} htmlFor="fb-title">Title</label><input id="fb-title" className={input} value={edit.title} onChange={(e) => setEdit({ ...edit, title: e.target.value })} /></div>
            <div><label className={label} htmlFor="fb-desc">Description</label><textarea id="fb-desc" rows={2} className={input} value={edit.description} onChange={(e) => setEdit({ ...edit, description: e.target.value })} /></div>
            {edit.questions.map((q, i) => (
              <div key={q.id} className="p-3 rounded-xl border border-slate-200 space-y-2">
                <div className="flex gap-2 items-center">
                  <span className="font-bold text-slate-500 w-6">{i + 1}.</span>
                  <input className={input} aria-label={`Question ${i + 1}`} placeholder="Question" value={q.title} onChange={(e) => setQ(i, { title: e.target.value })} />
                  <select className={input + ' w-44'} aria-label={`Question ${i + 1} type`} value={q.type} onChange={(e) => setQ(i, { type: e.target.value, options: ['multiple_choice', 'checkboxes'].includes(e.target.value) ? q.options || ['Option 1'] : undefined })}>
                    {TYPES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                  </select>
                  <button className="p-1.5 rounded-lg hover:bg-slate-100" aria-label="Move up" onClick={() => move(i, -1)}><ArrowUp className="w-3.5 h-3.5" /></button>
                  <button className="p-1.5 rounded-lg hover:bg-slate-100" aria-label="Move down" onClick={() => move(i, 1)}><ArrowDown className="w-3.5 h-3.5" /></button>
                  <button className="p-1.5 rounded-lg hover:bg-red-50 text-red-600" aria-label={`Remove question ${i + 1}`} onClick={() => setEdit({ ...edit, questions: edit.questions.filter((_, j) => j !== i) })}><Trash2 className="w-3.5 h-3.5" /></button>
                </div>
                {(q.type === 'multiple_choice' || q.type === 'checkboxes') && (
                  <div className="pl-8 space-y-1">
                    {(q.options || []).map((o, k) => (
                      <div key={k} className="flex gap-2">
                        <input className={input} aria-label={`Question ${i + 1} option ${k + 1}`} value={o} onChange={(e) => setQ(i, { options: (q.options || []).map((x, m) => (m === k ? e.target.value : x)) })} />
                        <button className="p-1.5 text-red-600" aria-label={`Remove option ${k + 1}`} onClick={() => setQ(i, { options: (q.options || []).filter((_, m) => m !== k) })}><Trash2 className="w-3.5 h-3.5" /></button>
                      </div>
                    ))}
                    <button className={btn.secondary} onClick={() => setQ(i, { options: [...(q.options || []), `Option ${(q.options || []).length + 1}`] })}>Add option</button>
                  </div>
                )}
                <label className="pl-8 flex items-center gap-1.5"><input type="checkbox" checked={q.required} onChange={(e) => setQ(i, { required: e.target.checked })} /> Required</label>
              </div>
            ))}
            <button className={btn.secondary} onClick={() => setEdit({ ...edit, questions: [...edit.questions, { id: newId(), type: 'short', title: '', required: false }] })}><Plus className="w-3.5 h-3.5" /> Add question</button>
          </div>
        </Card>
      )}
    </div>
  );
};

const Responses: React.FC = () => {
  const [formId, setFormId] = useState('');
  const res = useInternData<any>('feedback-responses', { form_id: formId });
  const [open, setOpen] = useState<any>(null);
  if (res.loading && !res.data) return <Loading />;
  if (res.error) return <Notice kind="error">{res.error}</Notice>;
  const { form, responses } = res.data;
  if (!form) return <Card title="Responses"><p className="text-xs text-slate-500">No feedback form is published.</p></Card>;
  const questions: Q[] = form.questions_json || [];
  const fmt = (v: any) => (Array.isArray(v) ? v.join(', ') : v ?? '');
  const exportCsv = () => {
    const esc = (v: any) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const head = ['Intern', 'College', 'Batch', 'Submitted', ...questions.map((q) => q.title)];
    const lines = responses.map((r: any) => [r.intern?.full_name, r.intern?.college, r.intern?.batch_code, r.submitted_at, ...questions.map((q) => fmt(r.answers_json?.[q.id]))].map(esc).join(','));
    downloadText(`feedback-${form.id}.csv`, [head.map(esc).join(','), ...lines].join('\r\n'));
  };
  return (
    <Card title={`${form.title} · ${responses.length} response(s)`} actions={<>{formId && <button className={btn.secondary} onClick={() => setFormId('')}>Published form</button>}<button className={btn.secondary} onClick={exportCsv} disabled={!responses.length}>Export CSV</button></>}>
      <Table head={['Intern', 'College', 'Submitted', '']} isEmpty={!responses.length} empty="No responses yet.">
        {responses.map((r: any) => (
          <tr key={r.id}>
            <td className="px-4 py-2 font-bold">{r.intern?.full_name || `#${r.registration_id}`}</td>
            <td className="px-4 py-2">{r.intern?.college || '—'}</td>
            <td className="px-4 py-2">{fmtDate(r.submitted_at)}</td>
            <td className="px-4 py-2"><button className={btn.secondary} onClick={() => setOpen(r)}><Eye className="w-3.5 h-3.5" /> View</button></td>
          </tr>
        ))}
      </Table>
      {open && (
        <div className="mt-4 p-4 rounded-xl border border-slate-200 space-y-2 text-xs">
          <div className="flex justify-between"><p className="font-extrabold">{open.intern?.full_name}</p><button className={btn.secondary} onClick={() => setOpen(null)}>Close</button></div>
          {questions.map((q) => (
            <div key={q.id}><p className="font-bold text-slate-700">{q.title}</p><p className="text-slate-600 whitespace-pre-wrap">{fmt(open.answers_json?.[q.id]) || '—'}</p></div>
          ))}
        </div>
      )}
    </Card>
  );
};
