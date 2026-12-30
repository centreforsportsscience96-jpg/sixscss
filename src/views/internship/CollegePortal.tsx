import React, { useState } from 'react';
import { GraduationCap } from 'lucide-react';
import { AssessmentDetailModal, Badge, Card, Loading, Notice, Table, WEEKLY_TITLES, fmtDate, input, internApi, openHtmlWindow, useInternData } from './shared';

/**
 * College / company coordinator portal (legacy coach_dashboard.php coordinator mode + coach_intern_hub.php):
 * read-only progress of the interns whose registration lists this coordinator's e-mail.
 */
export const CollegePortal: React.FC = () => {
  const data = useInternData<any>('college');
  const [q, setQ] = useState('');
  const [detail, setDetail] = useState<{ id: number; type: 'pre' | 'final' | 'weekly'; evalId?: number } | null>(null);
  const [err, setErr] = useState('');
  if (data.loading && !data.data) return <Loading />;
  if (data.error) return <Notice kind="error">{data.error}</Notice>;
  const d = data.data;
  const rows = d.interns.filter((r: any) => !q || `${r.full_name} ${r.college} ${r.batch_code}`.toLowerCase().includes(q.toLowerCase()));
  const viewCert = async (id: number) => {
    const r = await internApi('certificate', { query: { registration_id: id } });
    if (r.ok) openHtmlWindow(r.data.html);
    else setErr(r.data.message || 'Certificate not available.');
  };
  return (
    <div className="space-y-4">
      <div>
        <h2 className="text-xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2"><GraduationCap className="w-5 h-5 text-amber-600" /> My interns</h2>
        <p className="text-2xs text-slate-500">{d.colleges.join(' · ') || 'No interns are linked to your e-mail yet.'}</p>
      </div>
      {err && <Notice kind="error" onClose={() => setErr('')}>{err}</Notice>}
      <Card title={`${d.interns.length} intern(s)`} actions={<input className={input + ' w-56'} placeholder="Search" aria-label="Search interns" value={q} onChange={(e) => setQ(e.target.value)} />}>
        <Table head={['Intern', 'Registered', 'Progress', 'Days present', 'Mentors', 'Pre-eval', 'Weekly', 'Final', 'Certificate']} isEmpty={!rows.length} empty="No interns found.">
          {rows.map((r: any) => (
            <tr key={r.id} className="align-top">
              <td className="px-4 py-2"><p className="font-bold">{r.full_name}</p><p className="text-slate-400">{r.college} · {r.batch_code}</p></td>
              <td className="px-4 py-2">{fmtDate(r.reg_date)}</td>
              <td className="px-4 py-2">Day {Math.min(r.progress.days_elapsed, 24)} / 24<br /><span className="text-slate-400">Week {r.week.week}</span></td>
              <td className="px-4 py-2">{r.days_present}</td>
              <td className="px-4 py-2 text-slate-600">{r.mentors.map((m: string | null, i: number) => <div key={i}>W{i + 1}: {m ? d.mentor_names[m] || '—' : '—'}</div>)}</td>
              <td className="px-4 py-2">{r.pre_evaluation ? <button className="text-blue-600 underline" onClick={() => setDetail({ id: r.id, type: 'pre' })}>{r.pre_evaluation.total_marks}/20</button> : '—'}</td>
              <td className="px-4 py-2">{r.weekly.length ? r.weekly.map((w: any) => <button key={w.id} className="block text-left text-blue-600 underline" onClick={() => setDetail({ id: r.id, type: 'weekly', evalId: w.id })}>W{w.week_number} {WEEKLY_TITLES[w.eval_type]} ({w.final_score})</button>) : '—'}</td>
              <td className="px-4 py-2">{r.final_assessment?.submitted_at ? <button className="text-blue-600 underline" onClick={() => setDetail({ id: r.id, type: 'final' })}>{r.final_assessment.score}/{r.final_assessment.total_questions}</button> : '—'}</td>
              <td className="px-4 py-2">{r.certificate_issued ? <button onClick={() => viewCert(r.id)}><Badge tone="green">Issued · view</Badge></button> : <Badge>Pending</Badge>}</td>
            </tr>
          ))}
        </Table>
      </Card>
      {detail && <AssessmentDetailModal registrationId={detail.id} type={detail.type} id={detail.evalId} onClose={() => setDetail(null)} />}
    </div>
  );
};
