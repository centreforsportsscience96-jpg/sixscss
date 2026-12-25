import React, { useEffect, useMemo, useState } from 'react';
import { Brain, Plus, Printer, Save, Trash2 } from 'lucide-react';
import {
  PolarAngleAxis,
  PolarGrid,
  PolarRadiusAxis,
  Radar,
  RadarChart,
  ResponsiveContainer,
  Tooltip
} from 'recharts';
import { PsychologyFullReportRecord, ReportEditRequestRecord } from '../../types';
import { readLocalRecords, STORAGE_KEYS, upsertLocalRecord } from '../../lib/departmentHelpers';
import { evaluateReportEditAccess, loadReportEditRequests } from '../../lib/reportEditAccess';
import { findOwnReportForSession, isReportAuthor, resolveReportLink } from '../../lib/reportOwnership';
import { mirrorRows } from '../../lib/recordSync';
import { isSupabaseConfigured, supabase } from '../../lib/supabase';
import { ReportHistorySidebar } from './ReportHistorySidebar';
import { RECORD_SIDE_PANEL } from './RecordTopBar';
import { ReportEditAccessBar } from './ReportEditAccessBar';
import { ClinicalModuleProps } from './types';

const PSYCH_TOGGLE_SECTIONS = [
  { id: 'section-history', label: "Player's History" },
  { id: 'section-stressors', label: 'Psychological Stressors' },
  { id: 'section-social', label: 'Social & Family History' },
  { id: 'section-concerns-detail', label: 'Present Concerns' },
  { id: 'section-brain-training', label: 'Brain Training Assessment' },
  { id: 'section-psych-assessment', label: 'Psychological Assessment' },
  { id: 'section-extra', label: 'Extra Assessments' }
];

const makeEmptyPsychPayload = (athleteName: string, sport: string, specialistName: string) => ({
  athlete_name: athleteName,
  sport,
  report_date: new Date().toISOString().slice(0, 10),
  assessment_phase: 'Pre-Assessment',
  playing_since: '',
  highest_achievement: '',
  current_level: '',
  concerns: ['Pre-match nerves under high-pressure points'],
  stressors: {
    external_focus: 5,
    internal_focus: 6,
    nervousness: 6,
    performance_pressure: 7,
    none: false,
    other: ''
  },
  social: { parents: 'Supportive', siblings: '', friends: '', relatives: '', maternal_history: '', paternal_history: '' },
  present_concerns_history: '',
  brain_training: {
    sensory_visual_clarity: 8,
    sensory_contrast: 7,
    sensory_depth_perception: 8,
    sensory_near_far_quickness: 7,
    sensory_perception_span: 7,
    sensory_mot: 8,
    sensory_reaction_time: 240,
    neuro_activity_pct: 72,
    neuro_controls_sec: 18,
    neuro_oxygenation_p: 97,
    cog_attention: 78,
    cog_spatial: 80,
    cog_decision: 75,
    cog_memory: 82,
    cog_flexibility: 76,
    mot_3d_speed: 1.8,
    reaction_ms: 215,
    hand_eye_cm: 12.5
  },
  psych_assessment: {
    csai_cognitive: 16,
    csai_somatic: 14,
    csai_self_confidence: 28,
    mt_commitment: 18,
    mt_concentration: 17,
    mt_control: 16,
    mt_confidence: 19,
    bf_extroversion: 65,
    bf_agreeableness: 72,
    bf_conscientiousness: 84,
    bf_neuroticism: 38,
    bf_openness: 74
  },
  extra_assessments: '',
  psychologist_name: specialistName,
  hidden_sections: [] as string[]
});

export const PsychologyClinicalModule: React.FC<ClinicalModuleProps> = ({
  athlete,
  specialistId,
  specialistName,
  departmentId,
  sessionAllocationId,
  initialReportId,
  isReadOnly: propReadOnly = false,
  onSessionCompleted,
  onNotify
}) => {
  const [reports, setReports] = useState<PsychologyFullReportRecord[]>([]);
  const [selectedId, setSelectedId] = useState<number | null>(initialReportId || null);
  const [payload, setPayload] = useState<Record<string, any>>(() =>
    makeEmptyPsychPayload(athlete.full_name, athlete.sport_type, specialistName)
  );
  const [editRequests, setEditRequests] = useState<ReportEditRequestRecord[]>([]);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    let mounted = true;
    const loadAll = async () => {
      let local = readLocalRecords<PsychologyFullReportRecord>(STORAGE_KEYS.PSYCH_REPORTS, []).filter(
        (r) => Number(r.athlete_id) === athlete.id
      );

      if (isSupabaseConfigured) {
        try {
          const { data, error } = await supabase
            .from('psychology_session_reports')
            .select('*')
            .eq('athlete_id', athlete.id)
            .order('created_at', { ascending: false });
          if (!error && Array.isArray(data)) {
            local = mirrorRows(data as PsychologyFullReportRecord[], local);
          }
        } catch {
          // Fallback to local
        }
      }

      const reqs = await loadReportEditRequests();
      if (!mounted) return;
      setReports(local);
      setEditRequests(reqs);

      // Opened from an appointment: only this appointment's own report, otherwise a new one.
      const initialMatch = initialReportId
        ? local.find((r) => r.id === initialReportId)
        : sessionAllocationId
        ? findOwnReportForSession(local, sessionAllocationId, specialistId)
        : local[0];
      if (initialMatch) {
        setSelectedId(initialMatch.id || null);
        setPayload({
          ...makeEmptyPsychPayload(athlete.full_name, athlete.sport_type, specialistName),
          ...(initialMatch.report_payload || {})
        });
      } else {
        setSelectedId(null);
        setPayload(makeEmptyPsychPayload(athlete.full_name, athlete.sport_type, specialistName));
      }
    };
    loadAll();
    return () => {
      mounted = false;
    };
  }, [athlete.id, athlete.full_name, athlete.sport_type, specialistName, specialistId, sessionAllocationId, initialReportId]);

  const selectedReport = useMemo(
    () => reports.find((r) => r.id === selectedId) || null,
    [reports, selectedId]
  );

  const rawEditAccess = evaluateReportEditAccess(
    selectedReport?.id,
    isReportAuthor(selectedReport, specialistId),
    Boolean(selectedReport?.specialist_free_edit_used),
    editRequests,
    'psychology_report'
  );
  const editAccess = {
    ...rawEditAccess,
    canEdit: !propReadOnly && rawEditAccess.canEdit
  };

  // Live Mental Toughness total sum (Commitment + Concentration + Control + Confidence)
  const mentalToughnessTotal = useMemo(() => {
    const p = payload.psych_assessment || {};
    return (
      (Number(p.mt_commitment) || 0) +
      (Number(p.mt_concentration) || 0) +
      (Number(p.mt_control) || 0) +
      (Number(p.mt_confidence) || 0)
    );
  }, [payload.psych_assessment]);

  const cognitiveRadarData = useMemo(() => {
    const bt = payload.brain_training || {};
    return [
      { metric: 'Attention', value: Number(bt.cog_attention) || 0 },
      { metric: 'Spatial', value: Number(bt.cog_spatial) || 0 },
      { metric: 'Decision', value: Number(bt.cog_decision) || 0 },
      { metric: 'Memory', value: Number(bt.cog_memory) || 0 },
      { metric: 'Flexibility', value: Number(bt.cog_flexibility) || 0 }
    ];
  }, [payload.brain_training]);

  const isSectionVisible = (id: string) => !(payload.hidden_sections || []).includes(id);

  const toggleSection = (id: string) => {
    const hidden: string[] = payload.hidden_sections || [];
    setPayload({
      ...payload,
      hidden_sections: hidden.includes(id) ? hidden.filter((x) => x !== id) : [...hidden, id]
    });
  };

  const saveReport = async (completeSession = false) => {
    if (!editAccess.canEdit) {
      onNotify?.('Psychology report is locked. Request IT edit access.', 'warning');
      return;
    }
    setSaving(true);
    const isUpdating = Boolean(selectedReport?.id);
    const link = resolveReportLink(selectedReport, { sessionAllocationId, departmentId });
    const finalPayload = {
      ...payload,
      mental_toughness_total: mentalToughnessTotal
    };
    const record: PsychologyFullReportRecord = {
      id: selectedReport?.id || Date.now(),
      athlete_id: athlete.id,
      specialist_id: specialistId,
      specialist_name: specialistName,
      department_id: link.departmentId,
      appointment_id: link.appointmentId,
      report_payload: finalPayload,
      specialist_free_edit_used: isUpdating ? true : false,
      created_at: selectedReport?.created_at || new Date().toISOString()
    };

    if (isSupabaseConfigured) {
      try {
        const dbRow = {
          athlete_id: athlete.id,
          specialist_id: specialistId,
          department_id: link.departmentId,
          appointment_id: link.appointmentId,
          report_payload: finalPayload,
          specialist_free_edit_used: record.specialist_free_edit_used
        };
        if (isUpdating && selectedReport?.id) {
          const { error } = await supabase.from('psychology_session_reports').update(dbRow).eq('id', selectedReport.id);
          if (error) throw error;
        } else {
          const { data, error } = await supabase.from('psychology_session_reports').insert([dbRow]).select();
          if (error) throw error;
          if (data?.[0]?.id) record.id = data[0].id;
        }
        if (completeSession && sessionAllocationId) {
          await supabase.from('session_allocations').update({ status: 'completed' }).eq('id', sessionAllocationId);
        }
      } catch (err: any) {
        onNotify?.(`Psychology report was not saved: ${err?.message || 'please try again'}`, 'warning');
        setSaving(false);
        return;
      }
    }

    upsertLocalRecord(STORAGE_KEYS.PSYCH_REPORTS, record);
    setReports((prev) => (isUpdating ? prev.map((r) => (r.id === record.id ? record : r)) : [record, ...prev]));
    setSelectedId(record.id || null);

    if (completeSession) onSessionCompleted?.();
    onNotify?.('Psychology assessment report saved.', 'success');
    setSaving(false);
  };

  const bt = payload.brain_training || {};
  const pa = payload.psych_assessment || {};

  return (
    <div className="space-y-4">
      <div className="bg-white/95 border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-3 no-print">
        <div>
          <p className="text-[10px] font-black uppercase tracking-widest text-violet-600">
            Sports Psychology &amp; Brain Training Assessment
          </p>
          <h3 className="text-base font-black text-slate-900">
            {athlete.full_name} · <span className="text-xs font-semibold text-slate-500">Mental Toughness Total: {mentalToughnessTotal}</span>
          </h3>
        </div>
        <div className="flex items-center gap-2">
          <select
            disabled={!editAccess.canEdit}
            value={payload.assessment_phase}
            onChange={(e) => setPayload({ ...payload, assessment_phase: e.target.value })}
            className="px-3 py-1.5 rounded-xl border border-violet-200 bg-violet-50 text-violet-800 text-xs font-bold"
          >
            <option>Pre-Assessment</option>
            <option>Post-Assessment</option>
            <option>Follow-up Session</option>
          </select>
          <button type="button" onClick={() => window.print()} className="px-3.5 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold flex items-center gap-1.5">
            <Printer className="w-3.5 h-3.5" /> Print Report
          </button>
        </div>
      </div>

      <ReportEditAccessBar
        access={editAccess}
        contextType="psychology_report"
        contextId={selectedReport?.id}
        requesterStaffId={specialistId}
        requesterName={specialistName}
        onRequestSubmitted={() => loadReportEditRequests().then(setEditRequests)}
      />

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <div className={`lg:col-span-3 ${RECORD_SIDE_PANEL}`}>
          <ReportHistorySidebar
            sameDeptTitle="Psych Reports"
            sameDeptEntries={reports.map((r) => ({
              id: r.id || 0,
              title: `${r.report_payload?.assessment_phase || 'Session Report'}`,
              subtitle: `Toughness: ${r.report_payload?.mental_toughness_total || '-'}`,
              date: r.report_payload?.report_date || r.created_at || '',
              specialistName: r.specialist_name
            }))}
            selectedSameDeptId={selectedId}
            onSelectSameDept={(id) => {
              const found = reports.find((r) => r.id === id);
              if (found) {
                setSelectedId(found.id || null);
                setPayload({
                  ...makeEmptyPsychPayload(athlete.full_name, athlete.sport_type, specialistName),
                  ...(found.report_payload || {})
                });
              }
            }}
            onCreateNew={() => {
              setSelectedId(null);
              setPayload(makeEmptyPsychPayload(athlete.full_name, athlete.sport_type, specialistName));
            }}
          />
        </div>

        <div className="lg:col-span-9 space-y-4">
          {/* Section Visibility Checklist */}
          <div className="bg-white border border-slate-200 rounded-2xl p-3 flex flex-wrap gap-3 text-xs no-print">
            <span className="text-[10px] font-black uppercase tracking-wider text-slate-400 my-auto">Sections:</span>
            {PSYCH_TOGGLE_SECTIONS.map((s) => (
              <label key={s.id} className="inline-flex items-center gap-1.5 font-semibold text-slate-700 cursor-pointer">
                <input type="checkbox" checked={isSectionVisible(s.id)} onChange={() => toggleSection(s.id)} className="rounded text-violet-600" />
                {s.label}
              </label>
            ))}
          </div>

          {isSectionVisible('section-history') && (
            <div className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
              <h4 className="text-xs font-black uppercase tracking-wider text-violet-900">Player's History &amp; Current Concerns</h4>
              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <input type="text" disabled={!editAccess.canEdit} placeholder="Playing since (Month/Year)" value={payload.playing_since || ''} onChange={(e) => setPayload({ ...payload, playing_since: e.target.value })} className="px-3 py-2 rounded-xl border border-slate-200" />
                <input type="text" disabled={!editAccess.canEdit} placeholder="Highest achievement" value={payload.highest_achievement || ''} onChange={(e) => setPayload({ ...payload, highest_achievement: e.target.value })} className="px-3 py-2 rounded-xl border border-slate-200" />
                <input type="text" disabled={!editAccess.canEdit} placeholder="Current level of playing" value={payload.current_level || ''} onChange={(e) => setPayload({ ...payload, current_level: e.target.value })} className="px-3 py-2 rounded-xl border border-slate-200" />
              </div>
              <div className="space-y-1.5">
                <div className="flex items-center justify-between">
                  <span className="text-[11px] font-bold text-slate-600">Current Concerns</span>
                  <button type="button" disabled={!editAccess.canEdit} onClick={() => setPayload({ ...payload, concerns: [...(payload.concerns || []), ''] })} className="text-xs font-bold text-violet-700 flex items-center gap-1">
                    <Plus className="w-3.5 h-3.5" /> Add Concern
                  </button>
                </div>
                {(payload.concerns || []).map((c: string, i: number) => (
                  <div key={i} className="flex gap-2">
                    <input type="text" disabled={!editAccess.canEdit} value={c} onChange={(e) => {
                      const next = [...(payload.concerns || [])];
                      next[i] = e.target.value;
                      setPayload({ ...payload, concerns: next });
                    }} className="flex-1 px-3 py-1.5 rounded-xl border border-slate-200 text-xs" />
                    <button type="button" disabled={!editAccess.canEdit} onClick={() => setPayload({ ...payload, concerns: (payload.concerns || []).filter((_: any, idx: number) => idx !== i) })} className="text-slate-400 hover:text-rose-500">
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}

          {isSectionVisible('section-stressors') && (
            <div className="bg-white border border-slate-200 rounded-2xl p-5 space-y-3">
              <h4 className="text-xs font-black uppercase tracking-wider text-violet-900">Current Psychological Stressors (Intensity 1–10)</h4>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                {[
                  ['external_focus', 'Lack of Focus (External factors)'],
                  ['internal_focus', 'Lack of Focus (Internal factors)'],
                  ['nervousness', 'Nervousness'],
                  ['performance_pressure', 'Performance Pressure']
                ].map(([key, label]) => (
                  <div key={key} className="flex items-center justify-between p-2.5 rounded-xl bg-slate-50 border border-slate-100">
                    <span className="font-semibold text-slate-700">{label}</span>
                    <input
                      type="number"
                      min={1}
                      max={10}
                      disabled={!editAccess.canEdit}
                      value={payload.stressors?.[key] ?? 5}
                      onChange={(e) =>
                        setPayload({
                          ...payload,
                          stressors: { ...payload.stressors, [key]: Number(e.target.value) }
                        })
                      }
                      className="w-16 px-2 py-1 rounded-lg border border-slate-200 text-center font-bold bg-white"
                    />
                  </div>
                ))}
              </div>
            </div>
          )}

          {isSectionVisible('section-brain-training') && (
            <div className="bg-white border-t-4 border-t-indigo-500 border border-slate-200 rounded-2xl p-5 space-y-4">
              <h4 className="text-xs font-black uppercase tracking-wider text-indigo-900 flex items-center gap-1.5">
                <Brain className="w-4 h-4 text-indigo-600" />
                Brain Training Assessment (Modules 1–5)
              </h4>
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <div className="space-y-2">
                  <p className="font-black text-slate-700">1. Sensory Station &amp; 4/5. Speed</p>
                  {[
                    ['sensory_visual_clarity', 'Visual Clarity'],
                    ['sensory_contrast', 'Contrast Sensitivity'],
                    ['sensory_depth_perception', 'Depth Perception'],
                    ['mot_3d_speed', '3D MOT Tracking Speed'],
                    ['reaction_ms', 'Reaction Time (ms)'],
                    ['hand_eye_cm', 'Hand-Eye Coord (cm)']
                  ].map(([k, l]) => (
                    <div key={k} className="flex items-center justify-between">
                      <span className="text-slate-600">{l}</span>
                      <input type="number" step="0.1" disabled={!editAccess.canEdit} value={bt[k] ?? 0} onChange={(e) => setPayload({ ...payload, brain_training: { ...bt, [k]: Number(e.target.value) } })} className="w-20 px-2 py-1 rounded border border-slate-200 text-right font-bold" />
                    </div>
                  ))}
                </div>
                <div className="space-y-2">
                  <p className="font-black text-slate-700">2. Neurofeedback &amp; 3. Cognitive</p>
                  {[
                    ['neuro_activity_pct', 'Neural Activity (%)'],
                    ['neuro_oxygenation_p', 'Oxygenation (P)'],
                    ['cog_attention', 'Attention'],
                    ['cog_spatial', 'Spatial Ability'],
                    ['cog_decision', 'Decision Making'],
                    ['cog_memory', 'Memory'],
                    ['cog_flexibility', 'Cognitive Flexibility']
                  ].map(([k, l]) => (
                    <div key={k} className="flex items-center justify-between">
                      <span className="text-slate-600">{l}</span>
                      <input type="number" disabled={!editAccess.canEdit} value={bt[k] ?? 0} onChange={(e) => setPayload({ ...payload, brain_training: { ...bt, [k]: Number(e.target.value) } })} className="w-20 px-2 py-1 rounded border border-slate-200 text-right font-bold" />
                    </div>
                  ))}
                </div>
                <div className="p-2 rounded-xl bg-slate-50 border border-slate-100 h-56">
                  <p className="text-[10px] font-black uppercase text-center text-slate-500">Cognitive Profile Radar</p>
                  <ResponsiveContainer width="100%" height="90%">
                    <RadarChart data={cognitiveRadarData}>
                      <PolarGrid />
                      <PolarAngleAxis dataKey="metric" tick={{ fontSize: 10 }} />
                      <PolarRadiusAxis domain={[0, 100]} tick={false} />
                      <Tooltip />
                      <Radar dataKey="value" stroke="#6366f1" fill="#6366f1" fillOpacity={0.35} />
                    </RadarChart>
                  </ResponsiveContainer>
                </div>
              </div>
            </div>
          )}

          {isSectionVisible('section-psych-assessment') && (
            <div className="bg-white border-t-4 border-t-teal-500 border border-slate-200 rounded-2xl p-5 space-y-4">
              <h4 className="text-xs font-black uppercase tracking-wider text-teal-900">
                Psychological Assessment (Modules 6–8)
              </h4>
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                <div className="space-y-2 p-3 rounded-xl bg-slate-50">
                  <p className="font-black text-slate-700">6. Competitive State Anxiety</p>
                  {[
                    ['csai_cognitive', 'Cognitive State Anxiety'],
                    ['csai_somatic', 'Somatic State Anxiety'],
                    ['csai_self_confidence', 'Self-Confidence']
                  ].map(([k, l]) => (
                    <div key={k} className="flex items-center justify-between">
                      <span>{l}</span>
                      <input type="number" disabled={!editAccess.canEdit} value={pa[k] ?? 0} onChange={(e) => setPayload({ ...payload, psych_assessment: { ...pa, [k]: Number(e.target.value) } })} className="w-16 px-2 py-1 rounded border border-slate-200 text-right font-bold bg-white" />
                    </div>
                  ))}
                </div>
                <div className="space-y-2 p-3 rounded-xl bg-teal-50/50 border border-teal-100">
                  <p className="font-black text-teal-900">7. Mental Toughness Test</p>
                  {[
                    ['mt_commitment', 'Commitment'],
                    ['mt_concentration', 'Concentration'],
                    ['mt_control', 'Control Under Pressure'],
                    ['mt_confidence', 'Confidence']
                  ].map(([k, l]) => (
                    <div key={k} className="flex items-center justify-between">
                      <span>{l}</span>
                      <input type="number" disabled={!editAccess.canEdit} value={pa[k] ?? 0} onChange={(e) => setPayload({ ...payload, psych_assessment: { ...pa, [k]: Number(e.target.value) } })} className="w-16 px-2 py-1 rounded border border-teal-200 text-right font-bold bg-white" />
                    </div>
                  ))}
                  <div className="flex items-center justify-between pt-2 border-t border-teal-200 font-black text-teal-900">
                    <span>Total Score</span>
                    <span>{mentalToughnessTotal}</span>
                  </div>
                </div>
                <div className="space-y-2 p-3 rounded-xl bg-slate-50">
                  <p className="font-black text-slate-700">8. Big Five Personality</p>
                  {[
                    ['bf_extroversion', 'Extroversion'],
                    ['bf_agreeableness', 'Agreeableness'],
                    ['bf_conscientiousness', 'Conscientiousness'],
                    ['bf_neuroticism', 'Neuroticism'],
                    ['bf_openness', 'Openness']
                  ].map(([k, l]) => (
                    <div key={k} className="flex items-center justify-between">
                      <span>{l}</span>
                      <input type="number" disabled={!editAccess.canEdit} value={pa[k] ?? 0} onChange={(e) => setPayload({ ...payload, psych_assessment: { ...pa, [k]: Number(e.target.value) } })} className="w-16 px-2 py-1 rounded border border-slate-200 text-right font-bold bg-white" />
                    </div>
                  ))}
                </div>
              </div>
            </div>
          )}

          {isSectionVisible('section-extra') && (
            <div className="bg-white border border-slate-200 rounded-2xl p-5 space-y-2">
              <label className="block text-[10px] font-black uppercase text-slate-400">Extra Assessments &amp; Intervention Plan</label>
              <textarea rows={3} disabled={!editAccess.canEdit} value={payload.extra_assessments || ''} onChange={(e) => setPayload({ ...payload, extra_assessments: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs" />
            </div>
          )}

          <div className="flex justify-end gap-3 no-print">
            <button type="button" disabled={saving || !editAccess.canEdit} onClick={() => saveReport(false)} className="px-5 py-2.5 rounded-xl bg-violet-600 hover:bg-violet-700 text-white text-xs font-black flex items-center gap-1.5 disabled:opacity-50">
              <Save className="w-4 h-4" /> Save Psychology Report
            </button>
            <button type="button" disabled={saving || !editAccess.canEdit} onClick={() => saveReport(true)} className="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black disabled:opacity-50">
              Finalize &amp; Mark Session Completed
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};

