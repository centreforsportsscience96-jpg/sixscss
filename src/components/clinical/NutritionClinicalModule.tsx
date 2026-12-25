import React, { useEffect, useMemo, useState } from 'react';
import { Apple, CheckCircle2, ClipboardList, Printer, QrCode, Save, X } from 'lucide-react';
import { QRCodeCanvas } from 'qrcode.react';
import {
  NutritionFullReportRecord,
  NutritionRecallTokenRecord,
  ReportEditRequestRecord
} from '../../types';
import {
  calculateNutritionHeiScore,
  readLocalRecords,
  STORAGE_KEYS,
  upsertLocalRecord,
  writeLocalRecords
} from '../../lib/departmentHelpers';
import { evaluateReportEditAccess, loadReportEditRequests } from '../../lib/reportEditAccess';
import { findOwnReportForSession, isReportAuthor, resolveReportLink } from '../../lib/reportOwnership';
import { mirrorRows } from '../../lib/recordSync';
import { isSupabaseConfigured, supabase } from '../../lib/supabase';
import { ReportHistorySidebar } from './ReportHistorySidebar';
import { RECORD_SIDE_PANEL } from './RecordTopBar';
import { ReportEditAccessBar } from './ReportEditAccessBar';
import { ClinicalModuleProps } from './types';

const ANTHRO_ROWS: [string, string, string][] = [
  ['height', 'Height (Standing)', 'cm'],
  ['sitting_height', 'Sitting Height / Est. Leg Length', 'cm'],
  ['weight', 'Weight', 'kg'],
  ['bmi', 'BMI', 'kg/m²'],
  ['muac', 'Mid-Upper Arm Circumference (MUAC)', 'cm'],
  ['waist', 'Waist Circumference', 'cm'],
  ['body_fat', 'Body Fat % (age-appropriate)', '%'],
  ['fat_mass', 'Fat Mass', 'kg'],
  ['ffm', 'Fat-Free Mass (FFM)', 'kg'],
  ['body_water', 'Body Water %', '%'],
  ['bone_mass', 'Bone Mass', 'kg'],
  ['muscle_mass', 'Muscle Mass', 'kg'],
  ['body_type', 'Body Type', ''],
  ['skinfolds', 'Sum of Skinfolds (ISAK)', 'mm']
];

const RECALL_MEAL_SLOTS: [string, string][] = [
  ['early_morning', 'Early Morning'],
  ['breakfast', 'Breakfast'],
  ['mid_morning_snack', 'Mid-Morning Snack'],
  ['lunch', 'Lunch'],
  ['evening_snack', 'Evening Snack'],
  ['dinner', 'Dinner'],
  ['total_fluid_intake', 'Total fluid intake throughout the day'],
  ['training_sessions', 'Training Sessions']
];

const makeEmptyNutritionPayload = (athleteName: string, sport: string, specialistName: string) => ({
  full_name: athleteName,
  date_of_assessment: new Date().toISOString().slice(0, 10),
  age: '16',
  gender: 'Male',
  school_grade: '',
  sport_event: sport,
  competitive_level: 'State / National',
  training_phase: 'In-Season',
  parent_guardian_name: '',
  relationship_to_child: '',
  contact_number: '',
  email: '',
  consent_assessment: 'Yes',
  consent_data_sharing: 'Yes',
  growth_trajectory: '',
  pubertal_stage: 'Mid-pubertal',
  menarche_history: '',
  growth_spurt_timing: 'On-time maturer',
  medical_history: '',
  injury_history: '',
  gi_tolerance: '',
  sleep_quality: '',
  training_volume: '',
  screen_time: '',
  academic_load: '',
  food_diary_notes: '3-day dietary recall balanced across training & rest days',
  hei_score: 74,
  estimated_energy_intake: '2450',
  eer: '2700 kcal/day',
  eee: '650 kcal',
  growth_energy_allowance: '150 kcal',
  meal_pattern: '5 meals/snacks aligned around training',
  hydration_habits: '2.8L water + electrolytes during sessions',
  iron_status: '',
  calcium_vitamin_d: '',
  b12_protein: '',
  zinc_folate: '',
  supplements_used: '',
  food_relationship: 'Non-Veg',
  stress_impact: '',
  family_mealtime: '',
  disordered_eating_screen: 'No restrictive signs observed',
  key_findings: '',
  nutrition_goals: '',
  plan_summary: '',
  parent_education: '',
  next_review_date: '',
  signoff_nutritionist: specialistName,
  signoff_parent: '',
  anthro_height_value: '174',
  anthro_weight_value: '66'
});

export const NutritionClinicalModule: React.FC<ClinicalModuleProps> = ({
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
  const [reports, setReports] = useState<NutritionFullReportRecord[]>([]);
  const [selectedId, setSelectedId] = useState<number | null>(initialReportId || null);
  const [payload, setPayload] = useState<Record<string, any>>(() =>
    makeEmptyNutritionPayload(athlete.full_name, athlete.sport_type, specialistName)
  );
  const [recalls, setRecalls] = useState<NutritionRecallTokenRecord[]>([]);
  const [showRecallModal, setShowRecallModal] = useState(false);
  const [activeRecall, setActiveRecall] = useState<NutritionRecallTokenRecord | null>(null);
  const [showPrintPreview, setShowPrintPreview] = useState(false);
  const [editRequests, setEditRequests] = useState<ReportEditRequestRecord[]>([]);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    let mounted = true;
    const loadAll = async () => {
      let localReports = readLocalRecords<NutritionFullReportRecord>(STORAGE_KEYS.NUTRITION_REPORTS, []).filter(
        (r) => Number(r.athlete_id) === athlete.id
      );
      let localRecalls = readLocalRecords<NutritionRecallTokenRecord>(STORAGE_KEYS.NUTRITION_RECALLS, []).filter(
        (r) => Number(r.registration_id) === athlete.id
      );

      if (isSupabaseConfigured) {
        try {
          const { data: rData, error: rError } = await supabase
            .from('nutrition_session_reports')
            .select('*')
            .eq('athlete_id', athlete.id)
            .order('created_at', { ascending: false });
          if (!rError && Array.isArray(rData)) {
            localReports = mirrorRows(rData as NutritionFullReportRecord[], localReports);
          }
          const { data: recData, error: recError } = await supabase
            .from('nutrition_dietary_recalls')
            .select('*')
            .eq('registration_id', athlete.id)
            .order('created_at', { ascending: false });
          if (!recError && Array.isArray(recData)) {
            localRecalls = mirrorRows(recData as NutritionRecallTokenRecord[], localRecalls);
          }
        } catch {
          // Local fallback
        }
      }

      const reqs = await loadReportEditRequests();
      if (!mounted) return;
      setReports(localReports);
      setRecalls(localRecalls);
      setEditRequests(reqs);

      // Opened from an appointment: only this appointment's own report, otherwise a new one.
      const initialMatch = initialReportId
        ? localReports.find((r) => r.id === initialReportId)
        : sessionAllocationId
        ? findOwnReportForSession(localReports, sessionAllocationId, specialistId)
        : localReports[0];
      if (initialMatch) {
        setSelectedId(initialMatch.id || null);
        setPayload({
          ...makeEmptyNutritionPayload(athlete.full_name, athlete.sport_type, specialistName),
          ...(initialMatch.report_payload || {})
        });
      } else {
        setSelectedId(null);
        setPayload(makeEmptyNutritionPayload(athlete.full_name, athlete.sport_type, specialistName));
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
    'nutrition_report'
  );
  const editAccess = {
    ...rawEditAccess,
    canEdit: !propReadOnly && rawEditAccess.canEdit
  };

  const heiMeta = useMemo(() => calculateNutritionHeiScore(payload), [payload]);

  // SVG Donut Needle Angle matching nutrition_print_preview.php lines 275-282
  const needleCoords = useMemo(() => {
    const score = heiMeta.score;
    let angleDeg = 90;
    if (score <= 50) angleDeg = 90 + (score / 50) * 180;
    else if (score <= 80) angleDeg = 270 + ((score - 50) / 30) * 108;
    else angleDeg = 378 + ((score - 80) / 20) * 72;
    const rad = (angleDeg * Math.PI) / 180;
    return {
      x2: Number((50 + 30 * Math.cos(rad)).toFixed(1)),
      y2: Number((50 + 30 * Math.sin(rad)).toFixed(1))
    };
  }, [heiMeta.score]);

  const bmrAndBmi = useMemo(() => {
    const h = parseFloat(payload.anthro_height_value || '174') || 174;
    const w = parseFloat(payload.anthro_weight_value || '66') || 66;
    const age = parseFloat(payload.age || '16') || 16;
    const bmi = (w / ((h / 100) ** 2)).toFixed(1);
    const bmr =
      String(payload.gender).toLowerCase() === 'female'
        ? Math.round(10 * w + 6.25 * h - 5 * age - 161)
        : Math.round(10 * w + 6.25 * h - 5 * age + 5);
    return { bmi, bmr };
  }, [payload.anthro_height_value, payload.anthro_weight_value, payload.age, payload.gender]);

  const handleGenerateRecallToken = async () => {
    const token = `NUT-${athlete.id}-${Math.random().toString(36).slice(2, 8).toUpperCase()}`;
    const meals: Record<string, { time: string; items: string }> = {};
    RECALL_MEAL_SLOTS.forEach(([k]) => {
      meals[k] = { time: '', items: '' };
    });
    const newRec: NutritionRecallTokenRecord = {
      id: Date.now(),
      registration_id: athlete.id,
      specialist_id: specialistId,
      token,
      status: 'Sent',
      recall_date: new Date().toISOString().slice(0, 10),
      client_name: athlete.full_name,
      sport_reason: athlete.sport_type,
      meals_payload: meals,
      specialist_comments: {},
      created_at: new Date().toISOString()
    };

    if (isSupabaseConfigured) {
      // id comes from the table's sequence: a Date.now() id overflows INTEGER and the insert is rejected.
      const { id: _tempId, ...row } = newRec;
      const { data, error } = await supabase.from('nutrition_dietary_recalls').insert(row).select('id').single();
      if (error) {
        onNotify?.(`Could not save the dietary recall: ${error.message}`, 'warning');
        return;
      }
      if (data?.id) newRec.id = Number(data.id);
    }

    const all = readLocalRecords<NutritionRecallTokenRecord>(STORAGE_KEYS.NUTRITION_RECALLS, []);
    writeLocalRecords(STORAGE_KEYS.NUTRITION_RECALLS, [newRec, ...all]);
    setRecalls([newRec, ...recalls]);
    setActiveRecall(newRec);
    setShowRecallModal(true);
    onNotify?.('24-Hour Dietary Recall QR & shareable link generated.', 'success');
  };

  const handleSaveRecallModal = async (markSubmitted: boolean) => {
    if (!activeRecall) return;
    const updated: NutritionRecallTokenRecord = {
      ...activeRecall,
      status: markSubmitted ? 'Submitted' : activeRecall.status,
      submitted_at: markSubmitted ? new Date().toISOString() : activeRecall.submitted_at
    };
    if (isSupabaseConfigured && Number(updated.id) > 0 && Number(updated.id) <= 2147483647) {
      const { error } = await supabase
        .from('nutrition_dietary_recalls')
        .update({
          status: updated.status,
          submitted_at: updated.submitted_at ?? null,
          meals_payload: updated.meals_payload,
          specialist_comments: updated.specialist_comments,
          updated_at: new Date().toISOString(),
        })
        .eq('id', Number(updated.id));
      if (error) {
        onNotify?.(`Could not save the dietary recall: ${error.message}`, 'warning');
        return;
      }
    }
    const nextList = recalls.map((r) => (r.id === updated.id ? updated : r));
    setRecalls(nextList);
    const all = readLocalRecords<NutritionRecallTokenRecord>(STORAGE_KEYS.NUTRITION_RECALLS, []);
    writeLocalRecords(
      STORAGE_KEYS.NUTRITION_RECALLS,
      all.map((r) => (r.id === updated.id ? updated : r))
    );
    setActiveRecall(updated);
    setShowRecallModal(false);
    onNotify?.(markSubmitted ? 'Dietary recall submitted & reviewed.' : 'Dietary recall comments saved.', 'success');
  };

  const handleSaveReport = async (completeSession = false) => {
    if (!editAccess.canEdit) {
      onNotify?.('Nutrition report is locked. Request IT edit access.', 'warning');
      return;
    }
    setSaving(true);
    const isUpdating = Boolean(selectedReport?.id);
    const link = resolveReportLink(selectedReport, { sessionAllocationId, departmentId });
    const record: NutritionFullReportRecord = {
      id: selectedReport?.id || Date.now(),
      athlete_id: athlete.id,
      specialist_id: specialistId,
      specialist_name: specialistName,
      department_id: link.departmentId,
      appointment_id: link.appointmentId,
      hei_score: heiMeta.score,
      report_payload: { ...payload, hei_score: heiMeta.score },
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
          hei_score: record.hei_score,
          report_payload: record.report_payload,
          specialist_free_edit_used: record.specialist_free_edit_used
        };
        if (isUpdating && selectedReport?.id) {
          const { error } = await supabase.from('nutrition_session_reports').update(dbRow).eq('id', selectedReport.id);
          if (error) throw error;
        } else {
          const { data, error } = await supabase.from('nutrition_session_reports').insert([dbRow]).select();
          if (error) throw error;
          if (data?.[0]?.id) record.id = data[0].id;
        }
        if (completeSession && sessionAllocationId) {
          await supabase.from('session_allocations').update({ status: 'completed' }).eq('id', sessionAllocationId);
        }
      } catch (err: any) {
        onNotify?.(`Nutrition report was not saved: ${err?.message || 'please try again'}`, 'warning');
        setSaving(false);
        return;
      }
    }

    upsertLocalRecord(STORAGE_KEYS.NUTRITION_REPORTS, record);
    setReports((prev) => (isUpdating ? prev.map((r) => (r.id === record.id ? record : r)) : [record, ...prev]));
    setSelectedId(record.id || null);

    if (completeSession) onSessionCompleted?.();
    onNotify?.('Youth Athlete Nutritional Assessment saved.', 'success');
    setSaving(false);
  };

  const latestRecall = recalls[0] || null;
  const recallUrl = latestRecall
    ? `${window.location.origin}/?form=nutrition-recall&token=${encodeURIComponent(latestRecall.token)}`
    : '';

  return (
    <div className="space-y-4">
      <div className="bg-white/95 border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-wrap items-center justify-between gap-3 no-print">
        <div>
          <p className="text-[10px] font-black uppercase tracking-widest text-emerald-600">
            Youth Athlete Nutritional Assessment &amp; Dietary Recall
          </p>
          <h3 className="text-base font-black text-slate-900">
            {athlete.full_name} · <span className={`text-xs font-black ${heiMeta.colorClass}`}>HEI {heiMeta.score}/100 ({heiMeta.title})</span>
          </h3>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <button type="button" onClick={handleGenerateRecallToken} className="px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold flex items-center gap-1.5">
            <QrCode className="w-3.5 h-3.5" /> Generate 24h Dietary Recall QR
          </button>
          <button type="button" onClick={() => setShowPrintPreview(true)} className="px-3.5 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold flex items-center gap-1.5">
            <Printer className="w-3.5 h-3.5" /> A4 One-Page Preview
          </button>
        </div>
      </div>

      <ReportEditAccessBar
        access={editAccess}
        contextType="nutrition_report"
        contextId={selectedReport?.id}
        requesterStaffId={specialistId}
        requesterName={specialistName}
        onRequestSubmitted={() => loadReportEditRequests().then(setEditRequests)}
      />

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <div className={`lg:col-span-3 ${RECORD_SIDE_PANEL}`}>
          <ReportHistorySidebar
            sameDeptTitle="Previous Reports"
            sameDeptEntries={reports.map((r) => ({
              id: r.id || 0,
              title: `HEI ${r.hei_score}/100 Assessment`,
              subtitle: r.report_payload?.training_phase || 'Nutrition Plan',
              date: r.report_payload?.date_of_assessment || r.created_at || '',
              specialistName: r.specialist_name
            }))}
            selectedSameDeptId={selectedId}
            onSelectSameDept={(id) => {
              const found = reports.find((r) => r.id === id);
              if (found) {
                setSelectedId(found.id || null);
                setPayload({
                  ...makeEmptyNutritionPayload(athlete.full_name, athlete.sport_type, specialistName),
                  ...(found.report_payload || {})
                });
              }
            }}
            onCreateNew={() => {
              setSelectedId(null);
              setPayload(makeEmptyNutritionPayload(athlete.full_name, athlete.sport_type, specialistName));
            }}
          />
        </div>

        <div className="lg:col-span-9 space-y-4">
          {/* Pre-Visit 24-Hour Dietary Recall QR Panel */}
          {latestRecall && (
            <div className="bg-white border border-slate-200 rounded-2xl p-4 flex flex-wrap items-center justify-between gap-4 no-print">
              <div className="flex items-center gap-4">
                <div className="p-2 bg-white border border-slate-200 rounded-xl">
                  <QRCodeCanvas value={recallUrl} size={76} />
                </div>
                <div className="space-y-1 text-xs">
                  <span className="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                    24h Recall · {latestRecall.status}
                  </span>
                  <p className="font-bold text-slate-800">Token: {latestRecall.token}</p>
                  <p className="text-[11px] text-slate-500 max-w-md truncate">{recallUrl}</p>
                </div>
              </div>
              <button
                type="button"
                onClick={() => {
                  setActiveRecall(latestRecall);
                  setShowRecallModal(true);
                }}
                className="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold flex items-center gap-1.5"
              >
                <ClipboardList className="w-3.5 h-3.5" /> View &amp; Comment Recall
              </button>
            </div>
          )}

          {/* Sections A, B, C + Section D Anthropometry + Section E HEI Slider + F, G, I */}
          <div className="bg-white/95 border border-slate-200 rounded-2xl p-5 space-y-5 shadow-sm text-xs">
            {/* Section A & Parent Consent */}
            <div>
              <h4 className="font-black text-slate-900 border-b-2 border-slate-900 pb-1.5 mb-3">
                Section A — Administrative Details &amp; Guardian Consent
              </h4>
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Assessment Date</label>
                  <input type="date" disabled={!editAccess.canEdit} value={payload.date_of_assessment || ''} onChange={(e) => setPayload({ ...payload, date_of_assessment: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Age (yrs)</label>
                  <input type="text" disabled={!editAccess.canEdit} value={payload.age || ''} onChange={(e) => setPayload({ ...payload, age: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Gender</label>
                  <select disabled={!editAccess.canEdit} value={payload.gender || 'Male'} onChange={(e) => setPayload({ ...payload, gender: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200">
                    <option>Male</option>
                    <option>Female</option>
                  </select>
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Training Phase</label>
                  <input type="text" disabled={!editAccess.canEdit} value={payload.training_phase || ''} onChange={(e) => setPayload({ ...payload, training_phase: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
                </div>
              </div>
            </div>

            {/* Section D: ISAK Anthropometry 14-Row Table */}
            <div>
              <h4 className="font-black text-slate-900 border-b-2 border-slate-900 pb-1.5 mb-3">
                Section D — Anthropometry (ISAK Protocol)
              </h4>
              <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5">
                {ANTHRO_ROWS.map(([key, label, unit]) => (
                  <div key={key} className="p-2 rounded-xl bg-slate-50 border border-slate-200/80">
                    <label className="block text-[10px] font-bold text-slate-500 truncate" title={label}>{label}</label>
                    <div className="flex items-center gap-1 mt-1">
                      <input
                        type="text"
                        disabled={!editAccess.canEdit}
                        value={payload[`anthro_${key}_value`] || ''}
                        onChange={(e) => setPayload({ ...payload, [`anthro_${key}_value`]: e.target.value })}
                        className="w-full px-2 py-1 rounded-lg border border-slate-200 bg-white font-bold text-xs"
                      />
                      {unit && <span className="text-[10px] text-slate-400 font-bold shrink-0">{unit}</span>}
                    </div>
                  </div>
                ))}
              </div>
            </div>

            {/* Section E: Energy & Dynamic HEI Slider */}
            <div className="space-y-3">
              <h4 className="font-black text-slate-900 border-b-2 border-slate-900 pb-1.5">
                Section E — Energy Availability &amp; Healthy Eating Index (HEI)
              </h4>
              <div className="p-3 rounded-2xl bg-amber-50/70 border border-amber-200 space-y-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <span className="font-black text-amber-950">Healthy Eating Index (HEI) Score: {heiMeta.score} / 100</span>
                  <div className="flex items-center gap-2">
                    <button
                      type="button"
                      onClick={() => {
                        const auto = calculateNutritionHeiScore({ ...payload, hei_score: '' });
                        setPayload({ ...payload, hei_score: auto.score });
                      }}
                      className="px-3 py-1 rounded-lg bg-slate-900 text-white font-bold text-[11px]"
                    >
                      Auto-Calculate HEI
                    </button>
                    <span className={`px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-white border ${heiMeta.colorClass}`}>
                      {heiMeta.title}
                    </span>
                  </div>
                </div>
                <input
                  type="range"
                  min={0}
                  max={100}
                  disabled={!editAccess.canEdit}
                  value={heiMeta.score}
                  onChange={(e) => setPayload({ ...payload, hei_score: Number(e.target.value) })}
                  className="w-full accent-amber-500"
                />
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Est. Energy Intake (kcal/day)</label>
                  <input type="text" disabled={!editAccess.canEdit} value={payload.estimated_energy_intake || ''} onChange={(e) => setPayload({ ...payload, estimated_energy_intake: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">EER (ICMR-NIN 2020)</label>
                  <input type="text" disabled={!editAccess.canEdit} value={payload.eer || ''} onChange={(e) => setPayload({ ...payload, eer: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
                </div>
                <div>
                  <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Hydration Habits</label>
                  <input type="text" disabled={!editAccess.canEdit} value={payload.hydration_habits || ''} onChange={(e) => setPayload({ ...payload, hydration_habits: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
                </div>
              </div>
            </div>

            {/* Sections F, G, I Summary */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
              <div>
                <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Section F — Micronutrient &amp; Supplement Screen (Iron / Vit D / B12)</label>
                <textarea rows={2} disabled={!editAccess.canEdit} value={payload.iron_status || ''} onChange={(e) => setPayload({ ...payload, iron_status: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
              </div>
              <div>
                <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Section G — Food Preferences &amp; Behavioural Screen</label>
                <textarea rows={2} disabled={!editAccess.canEdit} value={payload.disordered_eating_screen || ''} onChange={(e) => setPayload({ ...payload, disordered_eating_screen: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
              </div>
              <div>
                <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Section I — Key Findings &amp; Nutrition Goals</label>
                <textarea rows={2} disabled={!editAccess.canEdit} value={payload.key_findings || ''} onChange={(e) => setPayload({ ...payload, key_findings: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
              </div>
              <div>
                <label className="block text-[10px] font-bold text-slate-400 uppercase mb-1">Section I — Plan Summary &amp; Next Review Date</label>
                <textarea rows={2} disabled={!editAccess.canEdit} value={payload.plan_summary || ''} onChange={(e) => setPayload({ ...payload, plan_summary: e.target.value })} className="w-full px-3 py-1.5 rounded-xl border border-slate-200" />
              </div>
            </div>

            <div className="flex flex-wrap justify-end gap-3 pt-2 border-t border-slate-100 no-print">
              <button type="button" disabled={saving || !editAccess.canEdit} onClick={() => handleSaveReport(false)} className="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black flex items-center gap-1.5 disabled:opacity-50">
                <Save className="w-4 h-4" /> Save Nutrition Report
              </button>
              <button type="button" disabled={saving || !editAccess.canEdit} onClick={() => handleSaveReport(true)} className="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-black flex items-center gap-1.5 disabled:opacity-50">
                <CheckCircle2 className="w-4 h-4" /> Finalize &amp; Complete Session
              </button>
            </div>
          </div>
        </div>
      </div>

      {/* 24-Hour Dietary Recall Review & Comment Modal */}
      {showRecallModal && activeRecall && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
          <div className="bg-white rounded-2xl max-w-2xl w-full max-h-[85vh] overflow-y-auto p-6 space-y-4 shadow-2xl text-xs">
            <div className="flex items-center justify-between border-b pb-2">
              <h4 className="font-black text-slate-900 text-sm">24-Hour Dietary Recall ({activeRecall.token})</h4>
              <button type="button" onClick={() => setShowRecallModal(false)}><X className="w-4 h-4 text-slate-400" /></button>
            </div>
            <div className="space-y-3">
              {RECALL_MEAL_SLOTS.map(([slotKey, label]) => {
                const entry = activeRecall.meals_payload[slotKey] || { time: '', items: '' };
                const comment = activeRecall.specialist_comments[slotKey] || '';
                return (
                  <div key={slotKey} className="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                    <div className="flex items-center justify-between gap-2">
                      <span className="font-black text-slate-800">{label}</span>
                      <input
                        type="text"
                        placeholder="Time (e.g. 08:30 AM)"
                        value={entry.time}
                        onChange={(e) =>
                          setActiveRecall({
                            ...activeRecall,
                            meals_payload: {
                              ...activeRecall.meals_payload,
                              [slotKey]: { ...entry, time: e.target.value }
                            }
                          })
                        }
                        className="w-36 px-2 py-1 rounded-lg border border-slate-200 bg-white"
                      />
                    </div>
                    <input
                      type="text"
                      placeholder="Food / fluid items & portions..."
                      value={entry.items}
                      onChange={(e) =>
                        setActiveRecall({
                          ...activeRecall,
                          meals_payload: {
                            ...activeRecall.meals_payload,
                            [slotKey]: { ...entry, items: e.target.value }
                          }
                        })
                      }
                      className="w-full px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white"
                    />
                    <input
                      type="text"
                      placeholder="Nutritionist clinical comment on this meal..."
                      value={comment}
                      onChange={(e) =>
                        setActiveRecall({
                          ...activeRecall,
                          specialist_comments: { ...activeRecall.specialist_comments, [slotKey]: e.target.value }
                        })
                      }
                      className="w-full px-2.5 py-1 rounded-lg border border-emerald-200 bg-emerald-50/40 text-emerald-900"
                    />
                  </div>
                );
              })}
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <button type="button" onClick={() => handleSaveRecallModal(false)} className="px-4 py-2 rounded-xl border border-slate-200 font-bold">Save Comments</button>
              <button type="button" onClick={() => handleSaveRecallModal(true)} className="px-4 py-2 rounded-xl bg-emerald-600 text-white font-black">Mark Client Recall Submitted</button>
            </div>
          </div>
        </div>
      )}

      {/* One-Page A4 Print Preview with SVG HEI Donut Gauge */}
      {showPrintPreview && (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-sm">
          <div className="bg-white rounded-2xl max-w-3xl w-full max-h-[92vh] overflow-y-auto p-6 space-y-4 shadow-2xl">
            <div className="flex items-center justify-between border-b pb-3 no-print">
              <span className="font-black text-slate-900 text-sm flex items-center gap-2">
                <Apple className="w-4 h-4 text-emerald-600" /> Youth Athlete Nutritional Assessment — One-Page A4 Preview
              </span>
              <div className="flex gap-2">
                <button type="button" onClick={() => window.print()} className="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-bold">Print / PDF</button>
                <button type="button" onClick={() => setShowPrintPreview(false)} className="p-1.5 rounded-lg hover:bg-slate-100"><X className="w-4 h-4" /></button>
              </div>
            </div>

            <div className="border-2 border-slate-900 rounded-xl p-5 space-y-4 text-xs">
              <div className="flex justify-between items-start border-b-2 border-slate-900 pb-2">
                <div>
                  <h2 className="text-sm font-black uppercase text-slate-900">Centre for Sports Science (CSS)</h2>
                  <p className="text-[11px] font-bold text-blue-800 uppercase">Youth Athlete Nutritional Assessment Report</p>
                </div>
                <div className="text-right">
                  <p className="font-bold">Date: {payload.date_of_assessment}</p>
                  <p className="text-slate-500">BMI: {bmrAndBmi.bmi} kg/m² · BMR: {bmrAndBmi.bmr} kcal</p>
                </div>
              </div>

              {/* HEI SVG Donut Gauge Card */}
              <div className="border border-slate-200 rounded-xl p-3 flex items-center gap-4">
                <div className="w-28 shrink-0 flex flex-col items-center">
                  <div className="relative w-24 h-24">
                    <svg viewBox="0 0 100 100" className="w-full h-full -rotate-90">
                      <circle cx="50" cy="50" r="36" fill="none" stroke="#f1f5f9" strokeWidth="9" />
                      <path d="M 50 86 A 36 36 0 0 1 50 14" fill="none" stroke="#dc2626" strokeWidth="9" />
                      <path d="M 50 14 A 36 36 0 0 1 84.2 61.1" fill="none" stroke="#f59e0b" strokeWidth="9" />
                      <path d="M 84.2 61.1 A 36 36 0 0 1 50 86" fill="none" stroke="#84cc16" strokeWidth="9" />
                      <line x1="50" y1="50" x2={needleCoords.x2} y2={needleCoords.y2} stroke="#334155" strokeWidth="2.5" strokeLinecap="round" />
                      <circle cx="50" cy="50" r="3.5" fill="#0f172a" />
                    </svg>
                    <div className="absolute inset-0 flex items-center justify-center">
                      <span className="text-xl font-black text-slate-900">{heiMeta.score}</span>
                    </div>
                  </div>
                  <span className="text-[10px] font-black uppercase text-slate-800">HEI SCORE</span>
                </div>
                <div className="flex-1 space-y-1 border-l border-slate-100 pl-3">
                  <p className={`text-base font-black ${heiMeta.colorClass}`}>{heiMeta.title}</p>
                  <p className="text-[11px] text-slate-700">{heiMeta.description}</p>
                  <div className="flex gap-2 pt-1 text-[10px] font-bold">
                    <span className="px-2 py-0.5 rounded-full bg-rose-50 text-rose-800">≤ 50 Poor</span>
                    <span className="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800">51–80 Improve</span>
                    <span className="px-2 py-0.5 rounded-full bg-lime-50 text-lime-800">&gt; 80 Good</span>
                  </div>
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div><span className="font-black uppercase text-slate-400 block">Key Findings</span><p>{payload.key_findings || '—'}</p></div>
                <div><span className="font-black uppercase text-slate-400 block">Nutrition Plan</span><p>{payload.plan_summary || '—'}</p></div>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

