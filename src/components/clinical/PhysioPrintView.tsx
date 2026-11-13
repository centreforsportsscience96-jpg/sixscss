import React, { useMemo, useState } from 'react';
import { Printer, X } from 'lucide-react';
import {
  CartesianGrid,
  Legend,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis
} from 'recharts';
import { ALL_PAIN_REGION_NAMES } from '../../lib/physioConstants';
import { ExtendedRegistration, PhysioReportPayload } from '../../types';
import { PhysioBodyPainMap } from './PhysioBodyPainMap';

interface PhysioPrintViewProps {
  open: boolean;
  onClose: () => void;
  athlete: ExtendedRegistration;
  report: PhysioReportPayload;
  history: PhysioReportPayload[];
}

function calcAge(dob?: string): string {
  if (!dob) return '';
  const dt = new Date(dob);
  if (Number.isNaN(dt.getTime())) return '';
  const diff = Date.now() - dt.getTime();
  const age = Math.floor(diff / (365.25 * 24 * 60 * 60 * 1000));
  return age >= 0 ? `${age} yrs` : '';
}

function hasText(v?: unknown): boolean {
  return String(v ?? '').trim() !== '';
}

export const PhysioPrintView: React.FC<PhysioPrintViewProps> = ({
  open,
  onClose,
  athlete,
  report,
  history
}) => {
  const [showOptionsModal, setShowOptionsModal] = useState(true);
  const [chkPrintPainTrend, setChkPrintPainTrend] = useState(true);
  const [chkPrintPainMap, setChkPrintPainMap] = useState(true);
  const [chkPrintStrength, setChkPrintStrength] = useState(true);
  const [chkPrintMobility, setChkPrintMobility] = useState(true);

  const chronologicalHistory = useMemo(() => {
    const list = [...history];
    if (report && !list.some((r) => r.id && r.id === report.id)) {
      list.push(report);
    }
    return list.sort((a, b) => (a.report_date || '').localeCompare(b.report_date || ''));
  }, [history, report]);

  const painTrendSeries = useMemo(
    () =>
      chronologicalHistory.map((r, i) => ({
        date: r.report_date || `Session ${i + 1}`,
        vas: Number(r.vas_score || 0)
      })),
    [chronologicalHistory]
  );

  const firstMmtTarget = useMemo(() => {
    const src = report.mmt_tables?.[0];
    if (src?.rows?.length) return { joint: src.joint, movement: src.rows[0].movement };
    const flat = report.mmt_data?.[0];
    if (flat) return { joint: flat.muscle, movement: flat.movement || 'Strength' };
    return null;
  }, [report]);

  const mmtSeries = useMemo(() => {
    if (!firstMmtTarget) return [];
    return chronologicalHistory.map((r, i) => {
      const tbl = r.mmt_tables?.find((t) => t.joint === firstMmtTarget.joint);
      const tblRow = tbl?.rows?.find((rw) => rw.movement === firstMmtTarget.movement) || tbl?.rows?.[0];
      const flat = r.mmt_data?.find(
        (m) => m.muscle === firstMmtTarget.joint && (!m.movement || m.movement === firstMmtTarget.movement)
      );
      const l = Number(tblRow?.left ?? tblRow?.value ?? flat?.left ?? NaN);
      const right = Number(tblRow?.right ?? flat?.right ?? NaN);
      return {
        date: r.report_date || `Session ${i + 1}`,
        left: Number.isNaN(l) ? null : l,
        right: Number.isNaN(right) ? null : right
      };
    });
  }, [chronologicalHistory, firstMmtTarget]);

  const firstRomTarget = useMemo(() => {
    const src = report.rom_tables?.[0];
    if (src?.rows?.length) return { joint: src.joint, movement: src.rows[0].movement };
    const flat = report.rom_data?.[0];
    if (flat) return { joint: flat.joint, movement: flat.movement };
    return null;
  }, [report]);

  const romSeries = useMemo(() => {
    if (!firstRomTarget) return [];
    return chronologicalHistory.map((r, i) => {
      const tbl = r.rom_tables?.find((t) => t.joint === firstRomTarget.joint);
      const tblRow = tbl?.rows?.find((rw) => rw.movement === firstRomTarget.movement) || tbl?.rows?.[0];
      const flat = r.rom_data?.find(
        (m) => m.joint === firstRomTarget.joint && m.movement === firstRomTarget.movement
      );
      const parseNum = (s?: string) => {
        const m = String(s || '').match(/-?\d+(\.\d+)?/);
        return m ? Number(m[0]) : null;
      };
      return {
        date: r.report_date || `Session ${i + 1}`,
        left: parseNum(tblRow?.left ?? tblRow?.value ?? flat?.left),
        right: parseNum(tblRow?.right ?? flat?.right)
      };
    });
  }, [chronologicalHistory, firstRomTarget]);

  if (!open) return null;

  const painScores = report.pain_map_scores || {};
  const painEntries = Object.entries(painScores).filter(([, s]) => Number(s) > 0);
  const painMapText = painEntries
    .map(([id, sev]) => `${ALL_PAIN_REGION_NAMES[id] || id}: ${sev}/10`)
    .join(' · ');

  const chiefComplaintText =
    (report.chief_complaints_list?.filter(hasText) || []).join(', ') ||
    String(report.chief_complaints?.primary || '');

  const reflexSummary = report.neuro_reflexes
    ? [
        ...(['btr', 'ttr', 'ktr', 'atr'] as const).map((k) => {
          const row = report.neuro_reflexes![k];
          if (!row.r && !row.l && !row.c) return '';
          return `${k.toUpperCase()}: R=${row.r || '-'} L=${row.l || '-'}${row.c ? ` (${row.c})` : ''}`;
        }),
        report.neuro_reflexes.babinsky.r ||
        report.neuro_reflexes.babinsky.l ||
        report.neuro_reflexes.babinsky.c
          ? `Babinsky: R=${report.neuro_reflexes.babinsky.r || '-'} L=${report.neuro_reflexes.babinsky.l || '-'}${
              report.neuro_reflexes.babinsky.c ? ` (${report.neuro_reflexes.babinsky.c})` : ''
            }`
          : ''
      ]
        .filter(Boolean)
        .join(' | ')
    : report.neuro_data?.reflexes || '';

  const neuroDynSummary = report.neuro_dynamics
    ? (['slr', 'slump', 'pkb', 'ulnt1', 'ulnt2', 'ulnt3'] as const)
        .map((k) => {
          const row = report.neuro_dynamics![k];
          if (!row.r && !row.l && !row.c) return '';
          return `${k.toUpperCase()}: R=${row.r || '-'} L=${row.l || '-'}${row.c ? ` (${row.c})` : ''}`;
        })
        .filter(Boolean)
        .join(' | ')
    : report.neuro_data?.neuro_dynamics || '';

  const toneSummary =
    report.muscle_tone_data && report.muscle_tone_data.length > 0
      ? report.muscle_tone_data
          .map(
            (j) =>
              `${j.joint}: ${j.rows
                .filter((r) => r.l || r.r)
                .map((r) => `${r.movement} (L:${r.l || '-'}, R:${r.r || '-'})`)
                .join(', ')}`
          )
          .filter((s) => !s.endsWith(': '))
          .join(' | ')
      : report.neuro_data?.muscle_tone || '';

  const balanceSummary = report.neuro_balance
    ? [
        report.neuro_balance.sitting ? `Sitting: ${report.neuro_balance.sitting}` : '',
        report.neuro_balance.standing ? `Standing: ${report.neuro_balance.standing}` : ''
      ]
        .filter(Boolean)
        .join(' | ')
    : report.neuro_data?.balance || '';

  const coordSummary = report.neuro_coordination
    ? [
        report.neuro_coordination.ul_l || report.neuro_coordination.ul_r
          ? `UL: L=${report.neuro_coordination.ul_l || '-'}, R=${report.neuro_coordination.ul_r || '-'}`
          : '',
        report.neuro_coordination.ll_l || report.neuro_coordination.ll_r
          ? `LL: L=${report.neuro_coordination.ll_l || '-'}, R=${report.neuro_coordination.ll_r || '-'}`
          : '',
        report.neuro_coordination.comments ? `Notes: ${report.neuro_coordination.comments}` : ''
      ]
        .filter(Boolean)
        .join(' | ')
    : report.neuro_data?.coordination || '';

  const localObsText =
    (report.observation_local?.filter(hasText) || []).join('; ') ||
    String(report.observation?.notes || '');
  const tendernessText = (report.palpation_tenderness?.filter(hasText) || []).join('; ');
  const obsPalpLines = [
    localObsText ? `Local Observation: ${localObsText}` : '',
    report.posture ? `Posture: ${report.posture}` : '',
    report.gait ? `Gait: ${report.gait}` : '',
    tendernessText ? `Tenderness: ${tendernessText}` : '',
    report.palpation_temperature ? `Temperature: ${report.palpation_temperature}` : '',
    report.palpation_edema ? `ADIMA / Edema: ${report.palpation_edema}` : ''
  ].filter(Boolean);

  const educationText = [
    ...(report.patient_education || []),
    report.patient_education_others ? `Others: ${report.patient_education_others}` : ''
  ]
    .filter(hasText)
    .join(', ');

  // 5 Legacy Flow Blocks
  const subjectiveRows = [
    { label: 'Referred By', val: report.referred_by },
    { label: 'Chief Complaint', val: chiefComplaintText },
    { label: 'History (HOPI)', val: report.hopi },
    { label: 'Ongoing Medications', val: report.ongoing_medications },
    { label: 'Uploaded Document', val: report.history_document_name },
    { label: 'Interactive Pain Map', val: painMapText },
    { label: 'Pain Location', val: report.pain_location },
    { label: 'VAS Score', val: Number(report.vas_score) > 0 ? `${report.vas_score}/10` : '' },
    { label: 'Pain Type', val: report.pain_type },
    { label: 'Aggravating Factors', val: report.aggravating_factors },
    { label: 'Relieving Factors', val: report.relieving_factors }
  ].filter((r) => hasText(r.val));

  const medicalHistoryRows = [
    { label: 'Past Medical History', val: report.past_medical_history },
    { label: 'Past Trauma / Surgical History', val: report.past_surgical_history },
    { label: 'Relevant History', val: report.relevant_history }
  ].filter((r) => hasText(r.val));

  const diagnosisRows = [
    {
      label: 'Special Tests',
      val:
        report.special_tests_notes ||
        report.special_tests?.map((t) => `${t.test_name}: ${t.result}`).join(', ')
    },
    { label: 'Differential Diagnosis', val: report.differential_diagnosis },
    { label: 'Assessment of Investigation', val: report.investigation_assessment },
    { label: 'Final Diagnosis', val: report.final_diagnosis || report.provisional_diagnosis }
  ].filter((r) => hasText(r.val));

  const managementRows = [
    { label: 'Patient Education', val: educationText },
    { label: 'Short Term Goals', val: report.short_term_goals },
    { label: 'Treatment Given', val: report.treatment_given },
    { label: 'Total Sessions Required', val: report.total_sessions_required },
    { label: 'Exercise / Treatment Plan', val: report.exercises_notes || report.treatment_plan },
    { label: 'Long Term Goals', val: report.long_term_goals },
    { label: 'Home Advice', val: report.home_advice }
  ].filter((r) => hasText(r.val));

  const hasObjectiveBlock =
    obsPalpLines.length > 0 ||
    hasText(reflexSummary) ||
    hasText(neuroDynSummary) ||
    hasText(toneSummary) ||
    hasText(balanceSummary) ||
    hasText(coordSummary) ||
    (report.rom_tables && report.rom_tables.length > 0) ||
    (report.mmt_tables && report.mmt_tables.length > 0) ||
    hasText(report.joint_play_movement) ||
    hasText(report.accessory_joint_movement) ||
    hasText(report.additional_exam_notes) ||
    hasText(report.other_assessment_details);

  const renderJointPrintTable = (
    title: string,
    tables: NonNullable<PhysioReportPayload['rom_tables']>
  ) => (
    <div className="space-y-2">
      <p className="text-[11px] font-black uppercase tracking-wider text-slate-700">{title}</p>
      <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
        {tables.map((t) => (
          <table key={t.joint} className="w-full border border-slate-300 text-xs">
            <thead className="bg-slate-100">
              <tr>
                <th className="px-2 py-1 border border-slate-300 text-left font-bold">
                  {t.joint}
                </th>
                {t.hasSide ? (
                  <>
                    <th className="px-2 py-1 border border-slate-300 text-center font-bold">Left</th>
                    <th className="px-2 py-1 border border-slate-300 text-center font-bold">Right</th>
                  </>
                ) : (
                  <th className="px-2 py-1 border border-slate-300 text-center font-bold">Value</th>
                )}
              </tr>
            </thead>
            <tbody>
              {t.rows.map((r) => (
                <tr key={r.movement}>
                  <td className="px-2 py-1 border border-slate-300 font-medium">{r.movement}</td>
                  {t.hasSide ? (
                    <>
                      <td className="px-2 py-1 border border-slate-300 text-center">{r.left || '—'}</td>
                      <td className="px-2 py-1 border border-slate-300 text-center">{r.right || '—'}</td>
                    </>
                  ) : (
                    <td className="px-2 py-1 border border-slate-300 text-center">
                      {r.value || r.left || '—'}
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        ))}
      </div>
    </div>
  );

  return (
    <div className="fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-sm overflow-y-auto p-4 print:p-0 print:bg-white print:static">
      {/* Print Options Modal */}
      {showOptionsModal && (
        <div className="max-w-md mx-auto mt-16 bg-white rounded-3xl border border-slate-200 shadow-2xl p-6 space-y-4 no-print">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-[10px] font-black uppercase tracking-widest text-sky-600">
                Legacy #physio-print-options
              </p>
              <h3 className="text-lg font-black text-slate-900">Print Report Options</h3>
            </div>
            <button
              type="button"
              onClick={onClose}
              className="p-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600"
            >
              <X className="w-4 h-4" />
            </button>
          </div>
          <p className="text-xs text-slate-500">
            Select which visual telemetry sections to include on the official A4 Physiotherapy report:
          </p>
          <div className="space-y-2.5 bg-slate-50 p-4 rounded-2xl border border-slate-200 text-xs font-bold text-slate-700">
            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={chkPrintPainTrend}
                onChange={(e) => setChkPrintPainTrend(e.target.checked)}
                className="rounded border-slate-300 text-sky-600"
              />
              Pain Trend Graph
            </label>
            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={chkPrintPainMap}
                onChange={(e) => setChkPrintPainMap(e.target.checked)}
                className="rounded border-slate-300 text-sky-600"
              />
              Interactive Pain Map
            </label>
            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={chkPrintStrength}
                onChange={(e) => setChkPrintStrength(e.target.checked)}
                className="rounded border-slate-300 text-sky-600"
              />
              Strength Progress (MMT)
            </label>
            <label className="flex items-center gap-2.5 cursor-pointer">
              <input
                type="checkbox"
                checked={chkPrintMobility}
                onChange={(e) => setChkPrintMobility(e.target.checked)}
                className="rounded border-slate-300 text-sky-600"
              />
              Mobility Comparison (ROM)
            </label>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-black"
            >
              Cancel
            </button>
            <button
              type="button"
              onClick={() => setShowOptionsModal(false)}
              className="px-4 py-2 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black flex items-center gap-1.5"
            >
              <Printer className="w-3.5 h-3.5" /> Open Print Preview
            </button>
          </div>
        </div>
      )}

      {/* A4 Printable Sheet */}
      {!showOptionsModal && (
        <div className="max-w-[210mm] mx-auto bg-white rounded-2xl print:rounded-none shadow-2xl print:shadow-none border border-slate-200 print:border-0 p-6 sm:p-10 print:p-4 space-y-6">
          {/* Toolbar (no-print) */}
          <div className="flex flex-wrap items-center justify-between gap-2 pb-4 border-b border-slate-200 no-print">
            <button
              type="button"
              onClick={() => setShowOptionsModal(true)}
              className="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-black"
            >
              Change Print Options
            </button>
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => window.print()}
                className="px-4 py-2 rounded-xl bg-[#005af5] hover:bg-blue-700 text-white text-xs font-black flex items-center gap-1.5"
              >
                <Printer className="w-4 h-4" /> Print Official A4
              </button>
              <button
                type="button"
                onClick={onClose}
                className="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-black"
              >
                Close
              </button>
            </div>
          </div>

          {/* Branding Header */}
          <div className="text-center border-b-2 border-[#0a192f] pb-4">
            <p className="text-xs font-black uppercase tracking-widest text-sky-700">
              Centre for Sports Science
            </p>
            <p className="text-[11px] font-semibold text-slate-500">
              (In Association with Department of Youth Empowerment and Sports — Govt of Karnataka)
            </p>
            <h1 className="text-xl font-black text-slate-900 mt-2 uppercase tracking-wide">
              Physiotherapy Consultation Report
            </h1>
          </div>

          {/* Patient & Case Metadata Summary Table */}
          <table className="w-full border border-slate-300 text-xs">
            <tbody>
              <tr>
                <th className="bg-slate-100 px-3 py-1.5 border border-slate-300 text-left w-36">
                  Name
                </th>
                <td className="px-3 py-1.5 border border-slate-300 font-bold">{athlete.full_name}</td>
                <th className="bg-slate-100 px-3 py-1.5 border border-slate-300 text-left w-36">
                  Demographics
                </th>
                <td className="px-3 py-1.5 border border-slate-300">
                  {[athlete.gender, report.dob || athlete.dob, calcAge(report.dob || athlete.dob)]
                    .filter(Boolean)
                    .join(' | ') || '—'}
                </td>
              </tr>
              <tr>
                <th className="bg-slate-100 px-3 py-1.5 border border-slate-300 text-left">Contact</th>
                <td className="px-3 py-1.5 border border-slate-300">
                  {[athlete.phone, athlete.email].filter(Boolean).join(' | ') || '—'}
                </td>
                <th className="bg-slate-100 px-3 py-1.5 border border-slate-300 text-left">
                  Case Information
                </th>
                <td className="px-3 py-1.5 border border-slate-300">
                  Case #{report.case_id || 1} | Reg #{athlete.id}
                </td>
              </tr>
              <tr>
                <th className="bg-slate-100 px-3 py-1.5 border border-slate-300 text-left">
                  Primary Complaint
                </th>
                <td className="px-3 py-1.5 border border-slate-300">
                  {chiefComplaintText || athlete.sport_type || '—'}
                </td>
                <th className="bg-slate-100 px-3 py-1.5 border border-slate-300 text-left">
                  Report Date
                </th>
                <td className="px-3 py-1.5 border border-slate-300 font-semibold">
                  {report.report_date}
                </td>
              </tr>
            </tbody>
          </table>

          {/* Flow Block 1: Subjective Assessment */}
          {subjectiveRows.length > 0 && (
            <div className="space-y-1.5">
              <h2 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
                1. Subjective Assessment
              </h2>
              <table className="w-full border border-slate-300 text-xs">
                <tbody>
                  {subjectiveRows.map((row) => (
                    <tr key={row.label}>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left w-48 align-top">
                        {row.label}
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {String(row.val)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {/* Flow Block 2: Medical History */}
          {medicalHistoryRows.length > 0 && (
            <div className="space-y-1.5">
              <h2 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
                2. Medical History
              </h2>
              <table className="w-full border border-slate-300 text-xs">
                <tbody>
                  {medicalHistoryRows.map((row) => (
                    <tr key={row.label}>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left w-48 align-top">
                        {row.label}
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {String(row.val)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {/* Flow Block 3: Objective Assessment */}
          {hasObjectiveBlock && (
            <div className="space-y-3">
              <h2 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
                3. Objective Assessment
              </h2>
              <table className="w-full border border-slate-300 text-xs">
                <tbody>
                  {obsPalpLines.length > 0 && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left w-48 align-top">
                        Observation &amp; Palpation
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {obsPalpLines.join('\n')}
                      </td>
                    </tr>
                  )}
                  {hasText(reflexSummary) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Reflexes
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300">{reflexSummary}</td>
                    </tr>
                  )}
                  {hasText(neuroDynSummary) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Neurodynamics
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300">{neuroDynSummary}</td>
                    </tr>
                  )}
                  {hasText(toneSummary) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Muscle Tone (Ashworth)
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300">{toneSummary}</td>
                    </tr>
                  )}
                  {hasText(balanceSummary) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Balance
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300">{balanceSummary}</td>
                    </tr>
                  )}
                  {hasText(coordSummary) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Coordination
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300">{coordSummary}</td>
                    </tr>
                  )}
                  {(hasText(report.joint_play_movement) ||
                    hasText(report.accessory_joint_movement) ||
                    hasText(report.additional_exam_notes)) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Exam Notes
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {[
                          report.joint_play_movement
                            ? `Joint Play: ${report.joint_play_movement}`
                            : '',
                          report.accessory_joint_movement
                            ? `Accessory Joint Movement: ${report.accessory_joint_movement}`
                            : '',
                          report.additional_exam_notes
                            ? `Notes: ${report.additional_exam_notes}`
                            : ''
                        ]
                          .filter(Boolean)
                          .join('\n')}
                      </td>
                    </tr>
                  )}
                  {hasText(report.other_assessment_details) && (
                    <tr>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left align-top">
                        Other Assessment Details
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {report.other_assessment_details}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>

              {report.rom_tables &&
                report.rom_tables.length > 0 &&
                renderJointPrintTable('Range of Motion (ROM)', report.rom_tables)}
              {report.mmt_tables &&
                report.mmt_tables.length > 0 &&
                renderJointPrintTable('Manual Muscle Testing (MMT)', report.mmt_tables)}
            </div>
          )}

          {/* Flow Block 4: Diagnosis & Investigation */}
          {diagnosisRows.length > 0 && (
            <div className="space-y-1.5">
              <h2 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
                4. Diagnosis &amp; Investigation
              </h2>
              <table className="w-full border border-slate-300 text-xs">
                <tbody>
                  {diagnosisRows.map((row) => (
                    <tr key={row.label}>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left w-48 align-top">
                        {row.label}
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {String(row.val)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {/* Flow Block 5: Management Plan */}
          {managementRows.length > 0 && (
            <div className="space-y-1.5">
              <h2 className="text-xs font-black uppercase tracking-wider bg-[#0a192f] text-white px-3 py-1.5 rounded">
                5. Management Plan
              </h2>
              <table className="w-full border border-slate-300 text-xs">
                <tbody>
                  {managementRows.map((row) => (
                    <tr key={row.label}>
                      <th className="bg-slate-50 px-3 py-1.5 border border-slate-300 text-left w-48 align-top">
                        {row.label}
                      </th>
                      <td className="px-3 py-1.5 border border-slate-300 whitespace-pre-wrap">
                        {String(row.val)}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {/* Optional Pain Map SVG Visual */}
          {chkPrintPainMap && painEntries.length > 0 && (
            <div className="space-y-2 break-inside-avoid">
              <h3 className="text-xs font-black uppercase tracking-wider text-slate-700 border-b border-slate-300 pb-1">
                Interactive Body Pain Map
              </h3>
              <PhysioBodyPainMap scores={painScores} readOnly compactForPrint />
            </div>
          )}

          {/* Optional Telemetry Charts */}
          {chkPrintPainTrend && painTrendSeries.length > 0 && (
            <div className="space-y-1.5 break-inside-avoid">
              <h3 className="text-xs font-black uppercase tracking-wider text-slate-700 border-b border-slate-300 pb-1">
                Pain Trend Graph (VAS 0–10)
              </h3>
              <div className="h-52 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={painTrendSeries}>
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="date" tick={{ fontSize: 10 }} />
                    <YAxis domain={[0, 10]} tick={{ fontSize: 10 }} />
                    <Tooltip />
                    <Line
                      type="monotone"
                      dataKey="vas"
                      name="VAS Pain"
                      stroke="#e11d48"
                      strokeWidth={2}
                      isAnimationActive={false}
                    />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          )}

          {chkPrintStrength && firstMmtTarget && mmtSeries.length > 0 && (
            <div className="space-y-1.5 break-inside-avoid">
              <h3 className="text-xs font-black uppercase tracking-wider text-slate-700 border-b border-slate-300 pb-1">
                Strength Progress (MMT) — {firstMmtTarget.joint}: {firstMmtTarget.movement}
              </h3>
              <div className="h-52 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={mmtSeries}>
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="date" tick={{ fontSize: 10 }} />
                    <YAxis domain={[0, 5]} tick={{ fontSize: 10 }} />
                    <Tooltip />
                    <Legend />
                    <Line
                      type="stepAfter"
                      dataKey="left"
                      name="Left"
                      stroke="#0ea5e9"
                      strokeWidth={2}
                      isAnimationActive={false}
                    />
                    <Line
                      type="stepAfter"
                      dataKey="right"
                      name="Right"
                      stroke="#f43f5e"
                      strokeWidth={2}
                      isAnimationActive={false}
                    />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          )}

          {chkPrintMobility && firstRomTarget && romSeries.length > 0 && (
            <div className="space-y-1.5 break-inside-avoid">
              <h3 className="text-xs font-black uppercase tracking-wider text-slate-700 border-b border-slate-300 pb-1">
                Mobility Comparison (ROM) — {firstRomTarget.joint}: {firstRomTarget.movement}
              </h3>
              <div className="h-52 w-full">
                <ResponsiveContainer width="100%" height="100%">
                  <LineChart data={romSeries}>
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="date" tick={{ fontSize: 10 }} />
                    <YAxis tick={{ fontSize: 10 }} />
                    <Tooltip />
                    <Legend />
                    <Line
                      type="monotone"
                      dataKey="left"
                      name="Left"
                      stroke="#0ea5e9"
                      strokeWidth={2}
                      isAnimationActive={false}
                    />
                    <Line
                      type="monotone"
                      dataKey="right"
                      name="Right"
                      stroke="#e11d48"
                      strokeWidth={2}
                      isAnimationActive={false}
                    />
                  </LineChart>
                </ResponsiveContainer>
              </div>
            </div>
          )}

          {/* Footer Signature */}
          <div className="pt-8 mt-6 border-t border-slate-300 flex items-end justify-between text-xs">
            <div>
              <p className="text-[11px] text-slate-500">
                Sports Science Engine — Clinical Physiotherapy · Report Date: {report.report_date}
              </p>
            </div>
            <div className="text-right">
              <p className="font-black text-slate-900">
                {report.specialist_signature || report.specialist_name || 'Physiotherapist'}
              </p>
              <p className="text-[11px] text-slate-500">
                Physiotherapist &amp; Dept Seal · Department of Physiotherapy
              </p>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};

